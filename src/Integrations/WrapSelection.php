<?php
/**
 * The shopper's wrap choice and the wrap fee, for both checkouts.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Integrations;

use Automattic\WooCommerce\StoreApi\Exceptions\RouteException;
use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Repositories\OrderGiftRepository;
use BuiltByAmit\Giftwell\Repositories\OrderWrapRepository;
use BuiltByAmit\Giftwell\Repositories\SettingsRepository;
use BuiltByAmit\Giftwell\Services\WrapChoice;
use WC_Cart;
use WC_Order;
use WP_REST_Request;

/**
 * One service for the Checkout block and the classic checkout (D-008).
 *
 * The chosen style id and whether the order is a gift live in the WooCommerce session.
 * The fee is added in `woocommerce_cart_calculate_fees` from settings, never from the
 * request. Where the gift flag comes from at fee time:
 *
 * - Block: the Store API update callback (`is_gift`, sent by the wrap block), every draft
 *   order update (`woocommerce_store_api_checkout_update_order_from_request`, read from the
 *   order), and placing the order (`woocommerce_store_api_checkout_update_customer_from_request`,
 *   read from the request's additional fields, which runs before the Store API calculates totals).
 * - Classic: the posted form on `update_checkout` (`woocommerce_checkout_update_order_review`)
 *   and on submit (`woocommerce_checkout_process`, before totals are calculated).
 *
 * The chosen style is kept on the order as a snapshot (`_giftwell_wrap`, task 2.5): on every
 * block draft order update, after the gift flag is read from the order, and when the classic
 * checkout creates the order.
 */
final class WrapSelection implements Registrable {

	public const SESSION_WRAP = 'giftwell_wrap';

	public const SESSION_IS_GIFT = 'giftwell_is_gift';

	public const NAMESPACE = 'giftwell';

	public const FIELD_WRAP = 'giftwell_wrap';

	public const FIELD_IS_GIFT = 'giftwell_is_gift';

	public const ERROR_CODE = 'giftwell_wrap_unavailable';

	private const TRUTHY = array( true, 1, '1', 'on', 'yes', 'true' );

	/**
	 * Settings.
	 *
	 * @var SettingsRepository
	 */
	private SettingsRepository $settings;

	/**
	 * Rules.
	 *
	 * @var WrapChoice
	 */
	private WrapChoice $choice;

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings Settings repository.
	 */
	public function __construct( SettingsRepository $settings ) {
		$this->settings = $settings;
		$this->choice   = new WrapChoice();
	}

	/**
	 * Adds hooks.
	 */
	public function register(): void {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register_store_api_callback();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'register_store_api_callback' ) );
		}

		add_action( 'woocommerce_cart_calculate_fees', array( $this, 'add_fee' ) );

		// Block checkout.
		add_action( 'woocommerce_store_api_checkout_update_customer_from_request', array( $this, 'read_gift_flag_from_request' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'read_gift_flag_from_order' ), 20 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( $this, 'save_to_order' ), 30 );

		// Classic checkout.
		add_action( 'woocommerce_checkout_update_order_review', array( $this, 'read_classic_review' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'read_classic_submit' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_to_order' ) );

		// Clearing.
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'clear' ) );
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'clear' ) );
		add_action( 'woocommerce_cart_emptied', array( $this, 'clear' ) );
	}

	/**
	 * Registers the `extensionCartUpdate( { namespace: 'giftwell' } )` callback.
	 */
	public function register_store_api_callback(): void {
		if ( ! function_exists( 'woocommerce_store_api_register_update_callback' ) ) {
			return;
		}

		woocommerce_store_api_register_update_callback(
			array(
				'namespace' => self::NAMESPACE,
				'callback'  => array( $this, 'update_from_store_api' ),
			)
		);
	}

	/**
	 * Store API update callback. Data: `wrap` (style id or '' for none), optional `is_gift`.
	 * Anything else, such as a price, is ignored.
	 *
	 * @param mixed $data Data sent by the client.
	 * @throws RouteException When the chosen style is not available.
	 */
	public function update_from_store_api( $data ): void {
		$data = is_array( $data ) ? $data : array();

		if ( array_key_exists( 'wrap', $data ) ) {
			if ( null !== $this->choice->validate( $this->settings->get(), $data['wrap'] ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Returned as JSON by the Store API, not printed as HTML; the block escapes it when shown.
				throw new RouteException( self::ERROR_CODE, $this->unavailable_message(), 400 );
			}
			$this->set( self::SESSION_WRAP, $data['wrap'] );
		}

		if ( array_key_exists( 'is_gift', $data ) ) {
			$this->set( self::SESSION_IS_GIFT, $this->truthy( $data['is_gift'] ) );
		}
	}

	/**
	 * Adds the wrap fee to the cart.
	 *
	 * @param mixed $cart Cart.
	 */
	public function add_fee( $cart ): void {
		if ( ! $cart instanceof WC_Cart || ! $this->has_session() ) {
			return;
		}

		$choice = WC()->session->get( self::SESSION_WRAP );
		$style  = $this->choice->style_to_charge(
			$this->settings->get(),
			is_string( $choice ) ? $choice : '',
			true === WC()->session->get( self::SESSION_IS_GIFT )
		);
		if ( null === $style ) {
			return;
		}

		$cart->add_fee( $style->name(), (float) $style->price(), true, $style->tax_class() );
	}

	/**
	 * Block checkout, placing the order: reads the gift flag sent with the request.
	 * Runs before the Store API calculates totals.
	 *
	 * @param mixed $customer Customer (unused).
	 * @param mixed $request  Request.
	 */
	public function read_gift_flag_from_request( $customer, $request ): void {
		unset( $customer );
		if ( ! $request instanceof WP_REST_Request ) {
			return;
		}

		$fields = $request->get_param( 'additional_fields' );
		$this->set( self::SESSION_IS_GIFT, is_array( $fields ) && $this->truthy( $fields[ OrderGiftRepository::IS_GIFT ] ?? false ) );
	}

	/**
	 * Block checkout, every draft order update: reads the gift flag saved on the order.
	 *
	 * @param mixed $order Order.
	 */
	public function read_gift_flag_from_order( $order ): void {
		if ( $order instanceof WC_Order ) {
			$this->set( self::SESSION_IS_GIFT, ( new OrderGiftRepository() )->get( $order )->is_gift() );
		}
	}

	/**
	 * Classic checkout, `update_checkout`: reads the posted form.
	 *
	 * @param mixed $post_data URL-encoded form.
	 */
	public function read_classic_review( $post_data ): void {
		$form = array();
		if ( is_string( $post_data ) ) {
			parse_str( $post_data, $form );
		}
		$this->read_classic_form( $form );
	}

	/**
	 * Classic checkout, submit: reads $_POST before WooCommerce calculates totals.
	 */
	public function read_classic_submit(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WC_Checkout::process_checkout() verifies the checkout nonce before this action.
		$form = array(
			self::FIELD_IS_GIFT => isset( $_POST[ self::FIELD_IS_GIFT ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::FIELD_IS_GIFT ] ) ) : '',
		);
		if ( isset( $_POST[ self::FIELD_WRAP ] ) ) {
			$form[ self::FIELD_WRAP ] = sanitize_text_field( wp_unslash( $_POST[ self::FIELD_WRAP ] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$this->read_classic_form( $form );
	}

	/**
	 * Keeps the chosen style on the order (free styles too), or removes an earlier snapshot
	 * when no wrap applies. Reads the choice and gift flag from the session; the caller saves
	 * the order (WooCommerce does, after both hooks).
	 *
	 * @param mixed $order Order.
	 */
	public function save_to_order( $order ): void {
		if ( ! $order instanceof WC_Order || ! $this->has_session() ) {
			return;
		}

		$choice = WC()->session->get( self::SESSION_WRAP );
		$style  = $this->choice->chosen_style(
			$this->settings->get(),
			is_string( $choice ) ? $choice : '',
			true === WC()->session->get( self::SESSION_IS_GIFT )
		);

		( new OrderWrapRepository() )->set( $order, $style );
	}

	/**
	 * Removes the choice from the session.
	 */
	public function clear(): void {
		if ( $this->has_session() ) {
			WC()->session->set( self::SESSION_WRAP, null );
			WC()->session->set( self::SESSION_IS_GIFT, null );
		}
	}

	/**
	 * Applies a classic form: the gift box always, the wrap field only when the form has one.
	 *
	 * @param array<int|string, mixed> $form Form values.
	 */
	private function read_classic_form( array $form ): void {
		$this->set( self::SESSION_IS_GIFT, $this->truthy( $form[ self::FIELD_IS_GIFT ] ?? '' ) );

		if ( ! array_key_exists( self::FIELD_WRAP, $form ) ) {
			return;
		}

		$wrap = is_string( $form[ self::FIELD_WRAP ] ) ? sanitize_text_field( $form[ self::FIELD_WRAP ] ) : null;
		if ( null !== $this->choice->validate( $this->settings->get(), $wrap ) ) {
			$this->set( self::SESSION_WRAP, '' );
			wc_add_notice( $this->unavailable_message(), 'error' );
			return;
		}

		$this->set( self::SESSION_WRAP, $wrap );
	}

	/**
	 * Translated message for an unavailable style.
	 *
	 * @return string
	 */
	private function unavailable_message(): string {
		return __( 'This gift wrap is not available. Please choose another wrap or no wrap.', 'bba-gift-options' );
	}

	/**
	 * Whether a value means "ticked".
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private function truthy( $value ): bool {
		return in_array( is_string( $value ) ? strtolower( $value ) : $value, self::TRUTHY, true );
	}

	/**
	 * Writes to the session when there is one.
	 *
	 * @param string $key   Key.
	 * @param mixed  $value Value.
	 */
	private function set( string $key, $value ): void {
		if ( $this->has_session() ) {
			WC()->session->set( $key, $value );
		}
	}

	/**
	 * Whether a WooCommerce session is available.
	 *
	 * @return bool
	 */
	private function has_session(): bool {
		return function_exists( 'WC' ) && null !== WC()->session;
	}
}
