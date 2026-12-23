<?php
/**
 * The wrap styles field on the Gift options settings tab.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Admin;

use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Domain\WrapStyle;
use BuiltByAmit\Giftwell\Repositories\SettingsRepository;

/**
 * Renders the wrap styles, each in its own fieldset ("Wrap style N"), as a custom
 * WooCommerce settings field type. There is no limit on how many (D-013): every saved
 * style is shown, then one empty style to fill in. The script adds "Add wrap style" and
 * "Remove wrap style" buttons, built from a template, and drops the empty style while
 * other styles exist. Without JavaScript a store adds one style per save and deletes a
 * style by clearing its name.
 *
 * WooCommerce saves the posted rows; SettingsRepository normalises them. The image picker
 * uses the media library and needs JavaScript; without it the rest of the form still
 * works and the current image is kept.
 */
final class WrapStylesField implements Registrable {

	public const TYPE = 'giftwell_wrap_styles';

	private const SCRIPT = 'giftwell-admin-wrap-styles';

	/**
	 * Absolute path to the main plugin file.
	 *
	 * @var string
	 */
	private string $plugin_file;

	/**
	 * Plugin version, for asset cache busting.
	 *
	 * @var string
	 */
	private string $version;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Absolute path to the main plugin file.
	 * @param string $version     Plugin version.
	 */
	public function __construct( string $plugin_file, string $version ) {
		$this->plugin_file = $plugin_file;
		$this->version     = $version;
	}

	/**
	 * Adds hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_admin_field_' . self::TYPE, array( $this, 'render' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Loads the media library and the picker script on the Gift options tab only.
	 */
	public function enqueue(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only check of which admin page is shown.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'wc-settings' !== $page || 'giftwell' !== $tab || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		wp_enqueue_media();

		// WordPress's .button sets display, which beats the hidden attribute.
		wp_register_style( self::SCRIPT, false, array(), $this->version );
		wp_enqueue_style( self::SCRIPT );
		wp_add_inline_style( self::SCRIPT, '.giftwell-wrap-styles [hidden] { display: none !important; }' );

		wp_enqueue_script(
			self::SCRIPT,
			plugins_url( 'assets/js/admin-wrap-styles.js', $this->plugin_file ),
			array( 'media-editor' ),
			$this->version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			self::SCRIPT,
			'giftwellWrapStyles',
			array(
				'frameTitle'  => __( 'Choose a wrap image', 'bba-gift-options' ),
				'frameButton' => __( 'Use this image', 'bba-gift-options' ),
				'noImage'     => __( 'No image selected.', 'bba-gift-options' ),
				/* translators: %s: image alternative text or file name. */
				'selected'    => __( 'Image selected: %s', 'bba-gift-options' ),
				'removed'     => __( 'Image removed.', 'bba-gift-options' ),
				/* translators: %d: wrap style number. */
				'legend'      => __( 'Wrap style %d', 'bba-gift-options' ),
				/* translators: %d: wrap style number. */
				'chooseLabel' => __( 'Choose image for wrap style %d', 'bba-gift-options' ),
				/* translators: %d: wrap style number. */
				'removeImage' => __( 'Remove image from wrap style %d', 'bba-gift-options' ),
				/* translators: %d: wrap style number. */
				'removeStyle' => __( 'Remove wrap style %d', 'bba-gift-options' ),
				/* translators: %d: wrap style number. */
				'added'       => __( 'Wrap style %d added.', 'bba-gift-options' ),
				/* translators: %d: wrap style number. */
				'styleGone'   => __( 'Wrap style %d removed. Save changes to delete it.', 'bba-gift-options' ),
			)
		);
	}

	/**
	 * Prints the field as a settings table row.
	 *
	 * @param mixed $field WooCommerce field definition.
	 */
	public function render( $field ): void {
		$title    = is_array( $field ) && isset( $field['title'] ) && is_string( $field['title'] ) ? $field['title'] : '';
		$styles   = ( new SettingsRepository() )->get()->wrap_styles();
		$taxes    = wc_get_product_tax_class_options();
		$currency = get_woocommerce_currency_symbol();
		?>
		<tr>
			<th scope="row" class="titledesc">
				<?php echo esc_html( $title ); ?>
			</th>
			<td class="forminp giftwell-wrap-styles" data-giftwell-wrap-styles>
				<div data-giftwell-wrap-list>
					<?php
					foreach ( array_values( $styles ) as $i => $style ) {
						$this->render_slot( (string) $i, $i + 1, $style, $taxes, $currency );
					}
					// One empty style to fill in; the only way to add one without JavaScript.
					$this->render_slot( (string) count( $styles ), count( $styles ) + 1, null, $taxes, $currency );
					?>
				</div>
				<template data-giftwell-template>
					<?php $this->render_slot( '__INDEX__', 0, null, $taxes, $currency ); ?>
				</template>
				<p>
					<button type="button" class="button" data-giftwell-add hidden><?php esc_html_e( 'Add wrap style', 'bba-gift-options' ); ?></button>
				</p>
				<p class="screen-reader-text" role="status" data-giftwell-list-status></p>
				<?php // Not submitted: WooCommerce watches the inputs present on load, so a change here enables "Save changes". ?>
				<input type="hidden" data-giftwell-dirty value="" />
			</td>
		</tr>
		<?php
	}

	/**
	 * Prints one wrap style.
	 *
	 * @param string                $index    Row key in the posted form (`__INDEX__` in the template).
	 * @param int                   $number   Number shown in the legend and labels (the script renumbers).
	 * @param WrapStyle|null        $style    Saved style, or null for an empty one.
	 * @param array<string, string> $taxes    Tax class options, slug => name.
	 * @param string                $currency Currency symbol (may contain HTML entities).
	 */
	private function render_slot( string $index, int $number, ?WrapStyle $style, array $taxes, string $currency ): void {
		$name     = SettingsRepository::OPTION . '[wrap_styles][' . $index . ']';
		$id       = 'giftwell-wrap-' . $index;
		$image_id = null !== $style ? $style->image_id() : 0;
		$image    = $image_id > 0 ? wp_get_attachment_image( $image_id, 'thumbnail', false, array( 'class' => 'giftwell-wrap-image-preview' ) ) : '';
		$enabled  = null === $style || $style->is_enabled();
		?>
		<fieldset class="giftwell-wrap-style" style="margin:0 0 1.5em;padding:0.75em 1em;border:1px solid #c3c4c7;"<?php echo null === $style ? ' data-giftwell-blank' : ''; ?>>
			<legend data-giftwell-legend><?php echo esc_html( sprintf( /* translators: %d: wrap style number. */ __( 'Wrap style %d', 'bba-gift-options' ), $number ) ); ?></legend>
			<input type="hidden" name="<?php echo esc_attr( $name . '[id]' ); ?>" value="<?php echo esc_attr( null !== $style ? $style->id() : '' ); ?>" />

			<p>
				<label for="<?php echo esc_attr( $id . '-name' ); ?>"><?php esc_html_e( 'Name', 'bba-gift-options' ); ?></label><br />
				<input type="text" id="<?php echo esc_attr( $id . '-name' ); ?>" name="<?php echo esc_attr( $name . '[name]' ); ?>" value="<?php echo esc_attr( null !== $style ? $style->name() : '' ); ?>" maxlength="<?php echo esc_attr( (string) WrapStyle::NAME_MAX_LENGTH ); ?>" class="regular-text" />
			</p>

			<div class="giftwell-wrap-image" data-giftwell-wrap-image>
				<p id="<?php echo esc_attr( $id . '-image-label' ); ?>"><?php esc_html_e( 'Image', 'bba-gift-options' ); ?></p>
				<div class="giftwell-wrap-image-current" data-giftwell-preview>
					<?php
					if ( '' !== $image ) {
						echo wp_kses_post( $image );
					} else {
						echo '<p>' . esc_html__( 'No image selected.', 'bba-gift-options' ) . '</p>';
					}
					?>
				</div>
				<input type="hidden" data-giftwell-image-id name="<?php echo esc_attr( $name . '[image_id]' ); ?>" value="<?php echo esc_attr( (string) $image_id ); ?>" />
				<p>
					<button type="button" class="button" data-giftwell-choose hidden aria-label="<?php echo esc_attr( sprintf( /* translators: %d: wrap style number. */ __( 'Choose image for wrap style %d', 'bba-gift-options' ), $number ) ); ?>"><?php esc_html_e( 'Choose image', 'bba-gift-options' ); ?></button>
					<button type="button" class="button" data-giftwell-remove hidden aria-label="<?php echo esc_attr( sprintf( /* translators: %d: wrap style number. */ __( 'Remove image from wrap style %d', 'bba-gift-options' ), $number ) ); ?>"><?php esc_html_e( 'Remove image', 'bba-gift-options' ); ?></button>
				</p>
				<p class="screen-reader-text" role="status" data-giftwell-status></p>
			</div>

			<p>
				<?php
				$price_label = sprintf(
					/* translators: %s: currency symbol. */
					__( 'Price (%s)', 'bba-gift-options' ),
					html_entity_decode( $currency, ENT_QUOTES, 'UTF-8' )
				);
				?>
				<label for="<?php echo esc_attr( $id . '-price' ); ?>"><?php echo esc_html( $price_label ); ?></label><br />
				<input type="text" inputmode="decimal" id="<?php echo esc_attr( $id . '-price' ); ?>" name="<?php echo esc_attr( $name . '[price]' ); ?>" value="<?php echo esc_attr( null !== $style ? wc_format_localized_price( $style->price() ) : '' ); ?>" class="short wc_input_price" aria-describedby="<?php echo esc_attr( $id . '-price-help' ); ?>" />
				<span id="<?php echo esc_attr( $id . '-price-help' ); ?>" class="description"><?php esc_html_e( 'Before tax. 0 or empty for free wrap.', 'bba-gift-options' ); ?></span>
			</p>

			<p>
				<label for="<?php echo esc_attr( $id . '-tax-class' ); ?>"><?php esc_html_e( 'Tax class', 'bba-gift-options' ); ?></label><br />
				<select id="<?php echo esc_attr( $id . '-tax-class' ); ?>" name="<?php echo esc_attr( $name . '[tax_class]' ); ?>">
					<?php foreach ( $taxes as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( (string) $slug ); ?>"<?php selected( null !== $style ? $style->tax_class() : '', (string) $slug ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>

			<p>
				<input type="hidden" name="<?php echo esc_attr( $name . '[enabled]' ); ?>" value="no" />
				<label>
					<input type="checkbox" name="<?php echo esc_attr( $name . '[enabled]' ); ?>" value="yes"<?php checked( $enabled ); ?> />
					<?php esc_html_e( 'Offer this style at checkout', 'bba-gift-options' ); ?>
				</label>
			</p>

			<p>
				<button type="button" class="button button-link-delete" data-giftwell-remove-style hidden aria-label="<?php echo esc_attr( sprintf( /* translators: %d: wrap style number. */ __( 'Remove wrap style %d', 'bba-gift-options' ), $number ) ); ?>"><?php esc_html_e( 'Remove wrap style', 'bba-gift-options' ); ?></button>
			</p>
		</fieldset>
		<?php
	}
}
