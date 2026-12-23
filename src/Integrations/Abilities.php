<?php
/**
 * Giftwell abilities for the WordPress Abilities API.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Integrations;

use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Domain\Settings;
use BuiltByAmit\Giftwell\Domain\SettingsEdit;
use BuiltByAmit\Giftwell\Domain\SettingsEditError;
use BuiltByAmit\Giftwell\Domain\SettingsEditor;
use BuiltByAmit\Giftwell\Domain\WrapStyle;
use BuiltByAmit\Giftwell\Repositories\SettingsRepository;
use WP_Error;

/**
 * Registers the abilities that read and change Giftwell settings (D-014), so AI agents and
 * MCP clients can configure the plugin.
 *
 * Security:
 * - Off by default. Until a person ticks "Allow AI tools" on the settings page, the abilities
 *   are not shown to REST, MCP or AI clients and every permission check fails.
 * - Every run needs the manage_woocommerce capability, the one WooCommerce asks for on its
 *   settings screens, and so the one the Gift options tab already needs.
 * - Settings only: no ability reads or changes orders, gift messages or recipients.
 * - The AI switch and the uninstall switch can only be changed by a person.
 * - Each change fires `giftwell_ability_executed` and is written to the WooCommerce log
 *   (source giftwell-abilities) with the user id and the changed keys, never the values.
 */
final class Abilities implements Registrable {

	public const CATEGORY = 'giftwell';

	public const CAPABILITY = 'manage_woocommerce';

	public const LOG_SOURCE = 'giftwell-abilities';

	/**
	 * Settings storage.
	 *
	 * @var SettingsRepository
	 */
	private SettingsRepository $settings;

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings Settings storage.
	 */
	public function __construct( SettingsRepository $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Adds the Abilities API hooks. WordPress 6.9 and later have the API.
	 */
	public function register(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Action callback: registers the Giftwell category.
	 */
	public function register_category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'BBA Gift Options', 'bba-gift-options' ),
				'description' => __( 'Gift options for WooCommerce: gift messages, gift wrap and gift receipts.', 'bba-gift-options' ),
			)
		);
	}

	/**
	 * Action callback: registers every ability.
	 */
	public function register_abilities(): void {
		$shown = $this->settings->get()->are_abilities_enabled();

		foreach ( $this->definitions() as $name => $args ) {
			$args['category']            = self::CATEGORY;
			$args['permission_callback'] = array( $this, 'can_run' );
			$args['meta']                = array(
				'annotations'  => $args['annotations'],
				'public'       => $shown,
				'show_in_rest' => $shown,
				'mcp'          => array(
					'public' => $shown,
					'type'   => 'tool',
				),
			);
			unset( $args['annotations'] );

			wp_register_ability( $name, $args );
		}
	}

	/**
	 * Permission callback: the AI switch is on and the user can manage WooCommerce.
	 *
	 * The switch is read again on every run, so turning it off stops the abilities at once.
	 *
	 * @return bool
	 */
	public function can_run(): bool {
		return current_user_can( self::CAPABILITY ) && $this->settings->get()->are_abilities_enabled();
	}

	/**
	 * Execute callback: current settings.
	 *
	 * @return array<string, mixed>
	 */
	public function get_settings(): array {
		return SettingsEditor::describe( $this->settings->get() );
	}

	/**
	 * Execute callback: every wrap style.
	 *
	 * @return array{wrap_styles: list<array<string, mixed>>}
	 */
	public function list_wrap_styles(): array {
		return array( 'wrap_styles' => SettingsEditor::describe( $this->settings->get() )['wrap_styles'] );
	}

	/**
	 * Execute callback: changes the given settings.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>
	 */
	public function update_settings( array $input ): array {
		$input = $this->sanitize( $input, $this->update_settings_schema() );
		$edit  = SettingsEditor::update( $this->settings->get(), $input );
		$this->save( 'giftwell/update-settings', $edit );

		return array(
			'settings' => SettingsEditor::describe( $this->settings->get() ),
			'changed'  => $edit->changed(),
		);
	}

	/**
	 * Execute callback: adds a wrap style.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function create_wrap_style( array $input ) {
		$input = $this->sanitize( $input, $this->wrap_style_input_schema( false ) );

		return $this->edit_style( 'giftwell/create-wrap-style', $input, fn( Settings $settings ): SettingsEdit => SettingsEditor::add_wrap_style( $settings, $input ) );
	}

	/**
	 * Execute callback: changes a wrap style.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array<string, mixed>|WP_Error
	 */
	public function update_wrap_style( array $input ) {
		$input  = $this->sanitize( $input, $this->wrap_style_input_schema( true ) );
		$id     = (string) $input['id'];
		$fields = $input;
		unset( $fields['id'] );

		return $this->edit_style( 'giftwell/update-wrap-style', $fields, fn( Settings $settings ): SettingsEdit => SettingsEditor::update_wrap_style( $settings, $id, $fields ) );
	}

	/**
	 * Execute callback: deletes a wrap style.
	 *
	 * @param array<string, mixed> $input Validated input.
	 * @return array{deleted: bool, id: string}|WP_Error
	 */
	public function delete_wrap_style( array $input ) {
		$id = (string) $input['id'];
		try {
			$edit = SettingsEditor::delete_wrap_style( $this->settings->get(), $id );
		} catch ( SettingsEditError $error ) {
			return $this->to_wp_error( $error );
		}
		$this->save( 'giftwell/delete-wrap-style', $edit );

		return array(
			'deleted' => true,
			'id'      => $id,
		);
	}

	/**
	 * Converts validated input to the schema's types, as WordPress 7.2 does before the callback.
	 *
	 * WordPress 6.9 to 7.1 only validate ability input, and validation accepts "true",
	 * "false", "1" and "0" as booleans; without this, "false" would be read as "on".
	 *
	 * @param array<string, mixed> $input  Validated input.
	 * @param array<string, mixed> $schema The ability's input schema.
	 * @return array<string, mixed>
	 */
	private function sanitize( array $input, array $schema ): array {
		$sanitized = rest_sanitize_value_from_schema( $input, $schema, 'input' );

		return is_array( $sanitized ) ? $sanitized : $input;
	}

	/**
	 * Checks site-dependent values, runs a wrap style edit and saves it.
	 *
	 * @param string                           $ability Ability name.
	 * @param array<string, mixed>             $fields  Wrap style fields given.
	 * @param callable(Settings): SettingsEdit $edit    The edit.
	 * @return array<string, mixed>|WP_Error
	 */
	private function edit_style( string $ability, array $fields, callable $edit ) {
		$invalid = $this->check_site_values( $fields );
		if ( null !== $invalid ) {
			return $invalid;
		}

		try {
			$result = $edit( $this->settings->get() );
		} catch ( SettingsEditError $error ) {
			return $this->to_wp_error( $error );
		}
		$this->save( $ability, $result );

		$style = $this->settings->get()->find_wrap_style( $result->style() instanceof WrapStyle ? $result->style()->id() : '' );

		return null === $style ? new WP_Error( 'giftwell_wrap_style_not_saved', __( 'The wrap style could not be saved.', 'bba-gift-options' ), array( 'status' => 500 ) ) : SettingsEditor::describe_style( $style );
	}

	/**
	 * Refuses a tax class or image that does not exist on this site, instead of resetting it.
	 *
	 * @param array<string, mixed> $fields Wrap style fields given.
	 * @return WP_Error|null
	 */
	private function check_site_values( array $fields ): ?WP_Error {
		$tax_class = $fields['tax_class'] ?? '';
		if ( '' !== $tax_class && ! in_array( $tax_class, \WC_Tax::get_tax_class_slugs(), true ) ) {
			return new WP_Error(
				'giftwell_invalid_tax_class',
				sprintf(
					/* translators: %s: tax class slugs, comma separated. */
					__( 'Unknown tax class. Use an empty string for the standard rate, or one of: %s.', 'bba-gift-options' ),
					implode( ', ', \WC_Tax::get_tax_class_slugs() )
				),
				array( 'status' => 400 )
			);
		}

		$image_id = (int) ( $fields['image_id'] ?? 0 );
		if ( $image_id > 0 && ! wp_attachment_is_image( $image_id ) ) {
			return new WP_Error(
				'giftwell_invalid_image',
				__( 'The image id must be an image in the media library, or 0 for no image.', 'bba-gift-options' ),
				array( 'status' => 400 )
			);
		}

		return null;
	}

	/**
	 * Saves an edit and records what changed. Nothing is recorded when nothing changed.
	 *
	 * @param string       $ability Ability name.
	 * @param SettingsEdit $edit    The edit.
	 */
	private function save( string $ability, SettingsEdit $edit ): void {
		if ( array() === $edit->changed() ) {
			return;
		}

		$this->settings->save( $edit->settings() );

		$user_id = get_current_user_id();

		/**
		 * Fires after a Giftwell ability changed settings.
		 *
		 * @since 1.0.0
		 *
		 * @param string       $ability Ability name, such as giftwell/update-settings.
		 * @param list<string> $changed Top-level setting keys that changed.
		 * @param int          $user_id User who ran the ability.
		 */
		do_action( 'giftwell_ability_executed', $ability, $edit->changed(), $user_id );

		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->info(
				sprintf( '%s run by user %d. Changed: %s.', $ability, $user_id, implode( ', ', $edit->changed() ) ),
				array( 'source' => self::LOG_SOURCE )
			);
		}
	}

	/**
	 * Turns a refused edit into an error a client can act on.
	 *
	 * @param SettingsEditError $error The refusal.
	 * @return WP_Error
	 */
	private function to_wp_error( SettingsEditError $error ): WP_Error {
		switch ( $error->getCode() ) {
			case SettingsEditError::NOT_FOUND:
				return new WP_Error( 'giftwell_wrap_style_not_found', __( 'No wrap style has this id. Use giftwell/list-wrap-styles to see the ids.', 'bba-gift-options' ), array( 'status' => 404 ) );
			case SettingsEditError::INVALID_PRICE:
				return new WP_Error( 'giftwell_invalid_wrap_style', __( 'The price must be a number of 0 or more, with "." as the decimal separator.', 'bba-gift-options' ), array( 'status' => 400 ) );
			default:
				return new WP_Error( 'giftwell_invalid_wrap_style', __( 'The wrap style name is empty once HTML and extra spaces are removed.', 'bba-gift-options' ), array( 'status' => 400 ) );
		}
	}

	/**
	 * Ability definitions without the parts every ability shares.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function definitions(): array {
		// Objects, not arrays, so the JSON says {} where a schema expects an object.
		$no_input = array(
			'type'                 => 'object',
			'properties'           => (object) array(),
			'additionalProperties' => false,
			'default'              => (object) array(),
		);

		return array(
			'giftwell/get-settings'      => array(
				'label'            => __( 'Get gift settings', 'bba-gift-options' ),
				'description'      => __( 'Returns the BBA Gift Options checkout settings: whether gift options are shown, the field labels (empty means the default translated label), the gift message length limit, whether gift receipts and gift-order-only wrap are on, and every wrap style. Contains no order or customer data.', 'bba-gift-options' ),
				'input_schema'     => $no_input,
				'output_schema'    => $this->settings_schema(),
				'execute_callback' => array( $this, 'get_settings' ),
				'annotations'      => $this->annotations( true, false, true ),
			),
			'giftwell/update-settings'   => array(
				'label'            => __( 'Update gift settings', 'bba-gift-options' ),
				'description'      => __( 'Changes one or more BBA Gift Options checkout settings. Send only the keys to change; others stay as they are. Labels are plain text (HTML is removed); an empty label restores the default. Returns the settings after the change and the keys that changed. Wrap styles have their own abilities.', 'bba-gift-options' ),
				'input_schema'     => $this->update_settings_schema(),
				'output_schema'    => array(
					'type'                 => 'object',
					'properties'           => array(
						'settings' => $this->settings_schema(),
						'changed'  => array(
							'type'        => 'array',
							'description' => __( 'Setting keys whose value changed.', 'bba-gift-options' ),
							'items'       => array(
								'type' => 'string',
								'enum' => SettingsEditor::EDITABLE_KEYS,
							),
						),
					),
					'required'             => array( 'settings', 'changed' ),
					'additionalProperties' => false,
				),
				'execute_callback' => array( $this, 'update_settings' ),
				'annotations'      => $this->annotations( false, true, false ),
			),
			'giftwell/list-wrap-styles'  => array(
				'label'            => __( 'List wrap styles', 'bba-gift-options' ),
				'description'      => __( 'Returns every gift wrap style in the order shoppers see them, including disabled ones, with id, name, image id, price (decimal string, store currency), tax class and whether shoppers can choose it.', 'bba-gift-options' ),
				'input_schema'     => $no_input,
				'output_schema'    => array(
					'type'                 => 'object',
					'properties'           => array( 'wrap_styles' => $this->wrap_styles_schema() ),
					'required'             => array( 'wrap_styles' ),
					'additionalProperties' => false,
				),
				'execute_callback' => array( $this, 'list_wrap_styles' ),
				'annotations'      => $this->annotations( true, false, true ),
			),
			'giftwell/create-wrap-style' => array(
				'label'            => __( 'Create wrap style', 'bba-gift-options' ),
				'description'      => __( 'Adds a gift wrap style at the end of the list. BBA Gift Options chooses its id. The price is a decimal string in the store currency with "." as the separator; an empty or missing price makes it free. Returns the new style.', 'bba-gift-options' ),
				'input_schema'     => $this->wrap_style_input_schema( false ),
				'output_schema'    => $this->wrap_style_schema(),
				'execute_callback' => array( $this, 'create_wrap_style' ),
				'annotations'      => $this->annotations( false, false, false ),
			),
			'giftwell/update-wrap-style' => array(
				'label'            => __( 'Update wrap style', 'bba-gift-options' ),
				'description'      => __( 'Changes one gift wrap style by id. Send only the fields to change. Past orders keep the wrap name and price they were placed with. Returns the style after the change.', 'bba-gift-options' ),
				'input_schema'     => $this->wrap_style_input_schema( true ),
				'output_schema'    => $this->wrap_style_schema(),
				'execute_callback' => array( $this, 'update_wrap_style' ),
				'annotations'      => $this->annotations( false, true, false ),
			),
			'giftwell/delete-wrap-style' => array(
				'label'            => __( 'Delete wrap style', 'bba-gift-options' ),
				'description'      => __( 'Deletes one gift wrap style by id, so shoppers can no longer choose it. This cannot be undone. Past orders keep the wrap name and price they were placed with. To hide a style for a while, update it with enabled false instead.', 'bba-gift-options' ),
				'input_schema'     => array(
					'type'                 => 'object',
					'properties'           => array( 'id' => $this->id_schema() ),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'output_schema'    => array(
					'type'                 => 'object',
					'properties'           => array(
						'deleted' => array( 'type' => 'boolean' ),
						'id'      => array( 'type' => 'string' ),
					),
					'required'             => array( 'deleted', 'id' ),
					'additionalProperties' => false,
				),
				'execute_callback' => array( $this, 'delete_wrap_style' ),
				'annotations'      => $this->annotations( false, true, true ),
			),
		);
	}

	/**
	 * Annotations, all three set so no client has to guess.
	 *
	 * @param bool $read_only    Whether the ability only reads.
	 * @param bool $destructive Whether it can remove data.
	 * @param bool $idempotent  Whether repeating the same call changes nothing more.
	 * @return array{readonly: bool, destructive: bool, idempotent: bool}
	 */
	private function annotations( bool $read_only, bool $destructive, bool $idempotent ): array {
		return array(
			'readonly'    => $read_only,
			'destructive' => $destructive,
			'idempotent'  => $idempotent,
		);
	}

	/**
	 * Input of update-settings.
	 *
	 * @return array<string, mixed>
	 */
	private function update_settings_schema(): array {
		$label = array(
			'type'      => 'string',
			'maxLength' => Settings::LABEL_MAX_LENGTH,
		);

		return array(
			'type'                 => 'object',
			'properties'           => array(
				'enabled'            => array(
					'type'        => 'boolean',
					'description' => __( 'Show gift options at checkout.', 'bba-gift-options' ),
				),
				'checkbox_label'     => $label + array( 'description' => __( 'Label of the "This is a gift" checkbox; empty for the default.', 'bba-gift-options' ) ),
				'recipient_label'    => $label + array( 'description' => __( 'Label of the recipient name field; empty for the default.', 'bba-gift-options' ) ),
				'message_label'      => $label + array( 'description' => __( 'Label of the gift message field; empty for the default.', 'bba-gift-options' ) ),
				'message_max_length' => array(
					'type'        => 'integer',
					'minimum'     => Settings::MESSAGE_MAX_LENGTH_MIN,
					'maximum'     => Settings::MESSAGE_MAX_LENGTH_MAX,
					'description' => __( 'Maximum gift message length in characters.', 'bba-gift-options' ),
				),
				'receipt_enabled'    => array(
					'type'        => 'boolean',
					'description' => __( 'Let customers print a gift receipt without prices.', 'bba-gift-options' ),
				),
				'wrap_gift_only'     => array(
					'type'        => 'boolean',
					'description' => __( 'Offer gift wrap only when the order is marked as a gift.', 'bba-gift-options' ),
				),
			),
			'minProperties'        => 1,
			'additionalProperties' => false,
		);
	}

	/**
	 * Input of create-wrap-style and update-wrap-style.
	 *
	 * @param bool $with_id Whether the style is picked by id (update).
	 * @return array<string, mixed>
	 */
	private function wrap_style_input_schema( bool $with_id ): array {
		$properties = array(
			'name'      => array(
				'type'        => 'string',
				'minLength'   => 1,
				'maxLength'   => WrapStyle::NAME_MAX_LENGTH,
				'description' => __( 'Name shown to shoppers and on the fee line. Plain text.', 'bba-gift-options' ),
			),
			'image_id'  => array(
				'type'        => 'integer',
				'minimum'     => 0,
				'description' => __( 'Media library image id, 0 for no image.', 'bba-gift-options' ),
			),
			'price'     => array(
				'type'        => 'string',
				'maxLength'   => 20,
				'pattern'     => '^(\d+(\.\d+)?)?$',
				'description' => __( 'Price in the store currency, such as "2.50". Empty for free.', 'bba-gift-options' ),
			),
			'tax_class' => array(
				'type'        => 'string',
				'maxLength'   => 200,
				'pattern'     => '^[a-z0-9-]*$',
				'description' => __( 'Tax class slug; empty for the standard rate.', 'bba-gift-options' ),
			),
			'enabled'   => array(
				'type'        => 'boolean',
				'description' => __( 'Whether shoppers can choose it.', 'bba-gift-options' ),
			),
		);

		if ( ! $with_id ) {
			return array(
				'type'                 => 'object',
				'properties'           => $properties,
				'required'             => array( 'name' ),
				'additionalProperties' => false,
			);
		}

		return array(
			'type'                 => 'object',
			'properties'           => array( 'id' => $this->id_schema() ) + $properties,
			'required'             => array( 'id' ),
			'minProperties'        => 2,
			'additionalProperties' => false,
		);
	}

	/**
	 * A wrap style id.
	 *
	 * @return array<string, mixed>
	 */
	private function id_schema(): array {
		return array(
			'type'        => 'string',
			'pattern'     => '^[a-z0-9]{6,32}$',
			'description' => __( 'Wrap style id, from giftwell/list-wrap-styles.', 'bba-gift-options' ),
		);
	}

	/**
	 * Settings as get-settings returns them.
	 *
	 * @return array<string, mixed>
	 */
	private function settings_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'enabled'            => array( 'type' => 'boolean' ),
				'checkbox_label'     => array( 'type' => 'string' ),
				'recipient_label'    => array( 'type' => 'string' ),
				'message_label'      => array( 'type' => 'string' ),
				'message_max_length' => array( 'type' => 'integer' ),
				'receipt_enabled'    => array( 'type' => 'boolean' ),
				'wrap_gift_only'     => array( 'type' => 'boolean' ),
				'wrap_styles'        => $this->wrap_styles_schema(),
			),
			'required'             => array( 'enabled', 'checkbox_label', 'recipient_label', 'message_label', 'message_max_length', 'receipt_enabled', 'wrap_gift_only', 'wrap_styles' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * A list of wrap styles.
	 *
	 * @return array<string, mixed>
	 */
	private function wrap_styles_schema(): array {
		return array(
			'type'  => 'array',
			'items' => $this->wrap_style_schema(),
		);
	}

	/**
	 * One wrap style as the abilities return it.
	 *
	 * @return array<string, mixed>
	 */
	private function wrap_style_schema(): array {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'id'        => array( 'type' => 'string' ),
				'name'      => array( 'type' => 'string' ),
				'image_id'  => array( 'type' => 'integer' ),
				'price'     => array( 'type' => 'string' ),
				'tax_class' => array( 'type' => 'string' ),
				'enabled'   => array( 'type' => 'boolean' ),
			),
			'required'             => array( 'id', 'name', 'image_id', 'price', 'tax_class', 'enabled' ),
			'additionalProperties' => false,
		);
	}
}
