<?php
/**
 * Gift fields in the Checkout block (Additional Checkout Fields API).
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Integrations\Blocks;

use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Domain\GiftOptions;
use BuiltByAmit\Giftwell\Integrations\GiftFieldText;
use BuiltByAmit\Giftwell\Repositories\OrderGiftRepository;
use BuiltByAmit\Giftwell\Repositories\SettingsRepository;
use BuiltByAmit\Giftwell\Services\GiftMessageSanitizer;
use WC_Order;
use WP_Error;
use WP_REST_Request;

/**
 * Registers the gift checkbox, recipient and message as order-location fields. WooCommerce
 * stores and displays them (spike 0.3); Giftwell sanitizes, validates and clears them.
 */
final class GiftCheckoutFields implements Registrable {

	public const FIELD_IDS = array( OrderGiftRepository::IS_GIFT, OrderGiftRepository::RECIPIENT, OrderGiftRepository::MESSAGE );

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
	 * Adds hooks.
	 */
	public function register(): void {
		add_action( 'woocommerce_init', array( $this, 'register_fields' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'clear_when_not_gift' ), 10, 2 );
		add_filter( 'woocommerce_filter_fields_for_order_confirmation', array( $this, 'show_in_confirmation' ), 10, 4 );
	}

	/**
	 * Hides the gift fields on non-gift orders in the thank-you page, My Account and emails
	 * (WooCommerce 10.1+). Covers orders that still hold the flag as "0".
	 *
	 * @param mixed $show    Whether WooCommerce would show the field.
	 * @param mixed $field   Field definition.
	 * @param mixed $fields  All fields being shown.
	 * @param mixed $context Caller context; holds the order.
	 * @return bool
	 */
	public function show_in_confirmation( $show, $field, $fields = array(), $context = array() ): bool {
		$show = (bool) $show;
		$id   = is_array( $field ) && isset( $field['id'] ) ? $field['id'] : '';
		if ( ! $show || ! in_array( $id, self::FIELD_IDS, true ) ) {
			return $show;
		}

		$order = is_array( $context ) ? ( $context['order'] ?? null ) : null;
		if ( ! $order instanceof WC_Order ) {
			return $show;
		}

		return ( new OrderGiftRepository() )->get( $order )->is_gift();
	}

	/**
	 * Registers the three fields when gift options are enabled.
	 */
	public function register_fields(): void {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		$settings = $this->settings->get();
		if ( ! $settings->is_enabled() ) {
			return;
		}

		$text      = new GiftFieldText( $settings );
		$recipient = new GiftMessageSanitizer( GiftOptions::RECIPIENT_MAX_LENGTH );
		$message   = new GiftMessageSanitizer( $settings->message_max_length() );

		woocommerce_register_additional_checkout_field(
			array(
				'id'            => OrderGiftRepository::IS_GIFT,
				'label'         => $text->checkbox_label(),
				// A tickbox is optional by nature; without this WooCommerce shows "(optional)".
				'optionalLabel' => $text->checkbox_label(),
				'location'      => 'order',
				'type'          => 'checkbox',
			)
		);

		woocommerce_register_additional_checkout_field(
			array(
				'id'                => OrderGiftRepository::RECIPIENT,
				'label'             => $text->recipient_label(),
				'location'          => 'order',
				'type'              => 'text',
				'hidden'            => self::rule( array( 'not' => array( 'const' => true ) ) ),
				'attributes'        => array( 'autocomplete' => 'off' ),
				'sanitize_callback' => static fn( $value ) => self::sanitize( $recipient, $value ),
				'validate_callback' => static fn( $value ) => self::validate( $recipient, $text, 'recipient', $value ),
			)
		);

		woocommerce_register_additional_checkout_field(
			array(
				'id'                => OrderGiftRepository::MESSAGE,
				'label'             => $text->message_label(),
				'location'          => 'order',
				'type'              => 'text',
				'required'          => self::rule( array( 'const' => true ) ),
				'hidden'            => self::rule( array( 'not' => array( 'const' => true ) ) ),
				'attributes'        => array( 'autocomplete' => 'off' ),
				'sanitize_callback' => static fn( $value ) => self::sanitize( $message, $value ),
				'validate_callback' => static fn( $value ) => self::validate( $message, $text, 'message', $value ),
			)
		);
	}

	/**
	 * Clears recipient and message on a non-gift order when it is placed. WooCommerce saves
	 * values sent for hidden fields (spike 0.3). Draft-order updates (PUT, sent while the
	 * shopper types) are left alone: each carries only the fields that changed, and the gift
	 * flag may come in a later or slower request, so clearing there could drop text the
	 * shopper typed (QA review 2026-12-06). Placing the order sends every field. Idempotent,
	 * so a retried payment is fine. The caller saves the order.
	 *
	 * @param mixed $order   Order being updated.
	 * @param mixed $request Store API request.
	 */
	public function clear_when_not_gift( $order, $request = null ): void {
		if ( ! $order instanceof WC_Order || ! $request instanceof WP_REST_Request || 'POST' !== $request->get_method() ) {
			return;
		}

		$repository = new OrderGiftRepository();
		$options    = $repository->get( $order );
		if ( ! $options->is_gift() ) {
			$repository->set( $order, GiftOptions::none() );
		}
	}

	/**
	 * JSON Schema rule on the gift checkbox, in the document shape WooCommerce requires.
	 *
	 * @param array<string, mixed> $condition Condition on the checkbox value.
	 * @return array<string, mixed>
	 */
	private static function rule( array $condition ): array {
		return array(
			'checkout' => array(
				'properties' => array(
					'additional_fields' => array(
						'properties' => array( OrderGiftRepository::IS_GIFT => $condition ),
					),
				),
			),
		);
	}

	/**
	 * Sanitize callback.
	 *
	 * @param GiftMessageSanitizer $sanitizer Sanitizer.
	 * @param mixed                $value     Raw value.
	 * @return string
	 */
	private static function sanitize( GiftMessageSanitizer $sanitizer, $value ): string {
		return is_scalar( $value ) ? $sanitizer->sanitize( (string) $value )->value() : '';
	}

	/**
	 * Validate callback.
	 *
	 * @param GiftMessageSanitizer $sanitizer Sanitizer.
	 * @param GiftFieldText        $text      Text for error messages.
	 * @param string               $field     'recipient' or 'message'.
	 * @param mixed                $value     Sanitized value.
	 * @return WP_Error|null
	 */
	private static function validate( GiftMessageSanitizer $sanitizer, GiftFieldText $text, string $field, $value ): ?WP_Error {
		$result = $sanitizer->sanitize( is_scalar( $value ) ? (string) $value : '' );
		if ( $result->is_valid() ) {
			return null;
		}

		$code = $result->errors()[0];

		return new WP_Error( 'giftwell_' . $code, $text->error( $field, $code ) );
	}
}
