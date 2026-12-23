<?php
/**
 * Gift details where WooCommerce does not show them (WooCommerce before 11.3).
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Integrations;

use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields;
use Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFieldsAdmin;
use Automattic\WooCommerce\Blocks\Package;
use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Domain\GiftOptions;
use BuiltByAmit\Giftwell\Integrations\Blocks\GiftCheckoutFields;
use BuiltByAmit\Giftwell\Repositories\OrderGiftRepository;
use WC_Order;

/**
 * WooCommerce prints the gift fields itself (D-007), but before 11.3 only for orders placed
 * through the Checkout block, and before 11.2 it reads an empty checkbox as "No". This class
 * fills both gaps (D-012):
 *
 * - For a gift order WooCommerce does not list the gift fields for, Giftwell lists them
 *   itself in the admin order screen, order emails, order details and thank-you page.
 * - In the admin order screen, non-gift orders never show the gift fields, and the block
 *   order confirmation shows no empty "Additional information" section for them.
 *
 * It asks WooCommerce for each order whether it shows the fields, rather than comparing
 * version numbers, so it never prints them twice.
 */
final class GiftDetailsFallback implements Registrable {

	/**
	 * Ids of orders whose details were printed on the current page.
	 *
	 * @var array<int, true>
	 */
	private array $printed = array();

	/**
	 * Adds hooks.
	 */
	public function register(): void {
		add_filter( 'woocommerce_admin_shipping_fields', array( $this, 'admin_fields' ), 20, 3 );
		add_action( 'woocommerce_email_customer_details', array( $this, 'email' ), 31, 3 );
		add_action( 'woocommerce_order_details_after_customer_details', array( $this, 'order_details' ), 20 );
		// The block order confirmation runs woocommerce_thankyou without the order details table.
		add_action( 'woocommerce_thankyou', array( $this, 'thank_you' ), 20 );
		add_filter( 'render_block_woocommerce/order-confirmation-additional-fields-wrapper', array( $this, 'drop_empty_section' ) );
	}

	/**
	 * Block order confirmation: drops the "Additional information" section when it lists no
	 * field. WooCommerce decides to print it from unfiltered values, and before 11.2 counts a
	 * non-gift flag as one, so the heading would stand alone. Later versions print no such
	 * section, so this changes nothing there.
	 *
	 * @param mixed $html Rendered block.
	 * @return mixed
	 */
	public function drop_empty_section( $html ) {
		if ( ! is_string( $html ) || false !== strpos( $html, 'wc-block-components-additional-fields-list' ) ) {
			return $html;
		}

		return '';
	}

	/**
	 * WooCommerce checkout fields service.
	 *
	 * @return CheckoutFields
	 */
	private function fields(): CheckoutFields {
		return Package::container()->get( CheckoutFields::class );
	}

	/**
	 * Gift fields with values that Giftwell must show itself: none unless the order is a gift
	 * and WooCommerce lists no gift field for it.
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $context 'view' for display values, 'edit' for raw values.
	 * @return array<string, array<string, mixed>> Field definitions with a 'value', keyed by id.
	 */
	private function missing_fields( WC_Order $order, string $context = 'view' ): array {
		$options = ( new OrderGiftRepository() )->get( $order );
		if ( ! $options->is_gift() ) {
			return array();
		}

		$fields = $this->fields();
		$shown  = $fields->get_order_additional_fields_with_values( $order, 'order', 'other', $context );
		if ( array() !== array_intersect_key( $shown, array_flip( GiftCheckoutFields::FIELD_IDS ) ) ) {
			return array();
		}

		$values  = self::values( $options );
		$missing = array();
		foreach ( $fields->get_fields_for_location( 'order' ) as $id => $field ) {
			if ( ! isset( $values[ $id ] ) || '' === $values[ $id ] ) {
				continue;
			}
			$field['value'] = 'view' === $context ? $fields->format_additional_field_value( $values[ $id ], $field ) : $values[ $id ];
			$missing[ $id ] = $field;
		}

		return $missing;
	}

	/**
	 * Raw field values for gift options.
	 *
	 * @param GiftOptions $options Gift options.
	 * @return array<string, bool|string>
	 */
	private static function values( GiftOptions $options ): array {
		return array(
			OrderGiftRepository::IS_GIFT   => true,
			OrderGiftRepository::RECIPIENT => $options->recipient(),
			OrderGiftRepository::MESSAGE   => $options->message(),
		);
	}

	/**
	 * Admin order screen: adds the gift fields WooCommerce left out, in WooCommerce's own
	 * format so they can be edited the same way, and removes them from non-gift orders.
	 *
	 * @param mixed  $fields  Fields shown below the shipping address.
	 * @param mixed  $order   Order, when WooCommerce passes one.
	 * @param string $context 'view' or 'edit'.
	 * @return mixed
	 */
	public function admin_fields( $fields, $order = null, $context = 'edit' ) {
		if ( ! is_array( $fields ) || ! $order instanceof WC_Order ) {
			return $fields;
		}

		if ( ! ( new OrderGiftRepository() )->get( $order )->is_gift() ) {
			return array_diff_key( $fields, array_flip( GiftCheckoutFields::FIELD_IDS ) );
		}

		$admin = Package::container()->get( CheckoutFieldsAdmin::class );
		foreach ( $this->missing_fields( $order, 'view' === $context ? 'view' : 'edit' ) as $id => $field ) {
			$fields[ $id ] = array(
				'id'              => CheckoutFields::get_group_key( 'other' ) . $id,
				'label'           => $field['label'],
				'value'           => $field['value'],
				'type'            => $field['type'],
				'update_callback' => array( $admin, 'update_callback' ),
				'show'            => true,
				'wrapper_class'   => 'form-field-wide',
			);
			if ( 'checkbox' === $field['type'] ) {
				$fields[ $id ]['checked_value']   = '1';
				$fields[ $id ]['unchecked_value'] = '0';
			}
		}

		return $fields;
	}

	/**
	 * Order emails, after WooCommerce's own additional fields.
	 *
	 * @param mixed $order         Order.
	 * @param mixed $sent_to_admin Whether the email goes to the store.
	 * @param mixed $plain_text    Whether the email is plain text.
	 */
	public function email( $order, $sent_to_admin = false, $plain_text = false ): void {
		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$fields = $this->missing_fields( $order );
		if ( array() === $fields ) {
			return;
		}

		if ( $plain_text ) {
			echo "\n" . esc_html( wc_strtoupper( __( 'Gift details', 'bba-gift-options' ) ) ) . "\n\n";
			foreach ( $fields as $field ) {
				echo esc_html( $field['label'] . ': ' . $field['value'] ) . "\n";
			}
			return;
		}

		echo '<h2>' . esc_html__( 'Gift details', 'bba-gift-options' ) . '</h2>';
		echo '<ul class="giftwell-gift-details" style="margin-bottom: 40px;">';
		foreach ( $fields as $field ) {
			printf( '<li><strong>%s</strong>: %s</li>', esc_html( $field['label'] ), esc_html( $field['value'] ) );
		}
		echo '</ul>';
	}

	/**
	 * Order details (My Account, classic thank-you page), after the customer details.
	 *
	 * @param mixed $order Order.
	 */
	public function order_details( $order ): void {
		if ( ! $order instanceof WC_Order || isset( $this->printed[ $order->get_id() ] ) ) {
			return;
		}

		$fields = $this->missing_fields( $order );
		if ( array() === $fields ) {
			return;
		}

		$this->printed[ $order->get_id() ] = true;

		echo '<section class="giftwell-gift-details">';
		echo '<h2>' . esc_html__( 'Gift details', 'bba-gift-options' ) . '</h2>';
		echo '<dl>';
		foreach ( $fields as $field ) {
			printf( '<dt>%s</dt><dd>%s</dd>', esc_html( $field['label'] ), esc_html( $field['value'] ) );
		}
		echo '</dl>';
		echo '</section>';
	}

	/**
	 * Thank-you page. Prints nothing when the order details table already did.
	 *
	 * @param mixed $order_id Order id.
	 */
	public function thank_you( $order_id ): void {
		$order = is_numeric( $order_id ) ? wc_get_order( (int) $order_id ) : null;
		if ( $order instanceof WC_Order ) {
			$this->order_details( $order );
		}
	}
}
