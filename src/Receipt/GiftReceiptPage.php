<?php
/**
 * The gift receipt page and the links to it.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Receipt;

use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Repositories\OrderGiftRepository;
use BuiltByAmit\Giftwell\Repositories\SettingsRepository;
use WC_Order;

/**
 * Serves the print-friendly receipt at `/?giftwell-receipt={order id}&_wpnonce={nonce}`
 * and links to it from My Account and the admin order screen. The My Account link is an
 * order action, which WooCommerce shows both in the Orders list and on the view-order
 * page (its order details template lists the account order actions).
 *
 * Access (F3): receipts must be on, the order must be a gift order, and the user must own
 * the order or have `edit_shop_orders`. Anything else is "not found", the same answer as
 * for an order that does not exist, so nothing is revealed. An allowed user with a wrong
 * or expired nonce gets 403. Orders are read with `wc_get_order()`, so HPOS on and off work.
 */
final class GiftReceiptPage implements Registrable {

	public const QUERY_VAR = 'giftwell-receipt';

	public const NONCE_ACTION = 'giftwell-receipt-';

	public const TEMPLATE = 'gift-receipt.php';

	public const TEMPLATE_PATH = 'giftwell/';

	/**
	 * Handle of the receipt page's style sheet and print script.
	 */
	private const ASSET = 'giftwell-receipt';

	/**
	 * Settings.
	 *
	 * @var SettingsRepository
	 */
	private SettingsRepository $settings;

	/**
	 * Main plugin file.
	 *
	 * @var string
	 */
	private string $plugin_file;

	/**
	 * Plugin version, for asset URLs.
	 *
	 * @var string
	 */
	private string $version;

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings    Settings repository.
	 * @param string             $plugin_file Main plugin file.
	 * @param string             $version     Plugin version.
	 */
	public function __construct( SettingsRepository $settings, string $plugin_file, string $version ) {
		$this->settings    = $settings;
		$this->plugin_file = $plugin_file;
		$this->version     = $version;
	}

	/**
	 * Adds hooks.
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'handle_request' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( $this, 'add_my_account_action' ), 10, 2 );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( $this, 'render_admin_button' ) );
	}

	/**
	 * Receipt URL for the current user.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public function url( WC_Order $order ): string {
		return add_query_arg(
			array(
				self::QUERY_VAR => $order->get_id(),
				'_wpnonce'      => wp_create_nonce( self::NONCE_ACTION . $order->get_id() ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Decides the response for a receipt request by the current user.
	 *
	 * @param int    $order_id Requested order id.
	 * @param string $nonce    Nonce from the URL.
	 * @return array{status: int, html: string}
	 */
	public function resolve( int $order_id, string $nonce ): array {
		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;
		if ( ! $order instanceof WC_Order || ! $this->is_available( $order ) || ! $this->can_view( $order ) ) {
			return array(
				'status' => 404,
				'html'   => '',
			);
		}

		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION . $order->get_id() ) ) {
			return array(
				'status' => 403,
				'html'   => '',
			);
		}

		return array(
			'status' => 200,
			'html'   => $this->render( $order ),
		);
	}

	/**
	 * Renders the receipt page with the template (theme override: giftwell/gift-receipt.php).
	 *
	 * @param WC_Order $order Order.
	 * @return string Complete HTML document.
	 */
	public function render( WC_Order $order ): string {
		// The template prints these itself: the receipt is a standalone page without wp_head().
		wp_register_style( self::ASSET, plugins_url( 'assets/css/gift-receipt.css', $this->plugin_file ), array(), $this->version );
		wp_register_script( self::ASSET, plugins_url( 'assets/js/gift-receipt.js', $this->plugin_file ), array(), $this->version, true );

		ob_start();
		wc_get_template(
			self::TEMPLATE,
			array(
				'receipt' => ( new GiftReceiptBuilder() )->build( $order ),
			),
			self::TEMPLATE_PATH,
			plugin_dir_path( $this->plugin_file ) . 'templates/'
		);
		return (string) ob_get_clean();
	}

	/**
	 * `template_redirect`: answers receipt requests.
	 */
	public function handle_request(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The nonce is verified in resolve(), after the access check.
		if ( ! isset( $_GET[ self::QUERY_VAR ] ) ) {
			return;
		}

		$order_id = absint( wp_unslash( $_GET[ self::QUERY_VAR ] ) );
		$nonce    = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$response = $this->resolve( $order_id, $nonce );
		nocache_headers();

		if ( 404 === $response['status'] ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			return;
		}

		if ( 403 === $response['status'] ) {
			wp_die(
				esc_html__( 'This gift receipt link has expired. Please open the receipt again from the order.', 'bba-gift-options' ),
				esc_html__( 'Gift receipt', 'bba-gift-options' ),
				array( 'response' => 403 )
			);
		}

		status_header( 200 );
		header( 'X-Robots-Tag: noindex, nofollow' );
		echo $response['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Complete page from the receipt template, which escapes all output.
		exit;
	}

	/**
	 * My Account → Orders and view order: adds a "Gift receipt" order action.
	 *
	 * @param mixed $actions Actions.
	 * @param mixed $order   Order.
	 * @return mixed
	 */
	public function add_my_account_action( $actions, $order ) {
		if ( ! is_array( $actions ) || ! $order instanceof WC_Order || ! $this->is_available( $order ) || ! $this->can_view( $order ) ) {
			return $actions;
		}

		$actions['giftwell-receipt'] = array(
			'url'        => $this->url( $order ),
			'name'       => __( 'Gift receipt', 'bba-gift-options' ),
			/* translators: %s: order number */
			'aria-label' => sprintf( __( 'Gift receipt for Order %s', 'bba-gift-options' ), $order->get_order_number() ),
		);

		return $actions;
	}

	/**
	 * Admin order screen: a "Gift receipt" button that opens the receipt in a new tab.
	 *
	 * @param mixed $order Order.
	 */
	public function render_admin_button( $order ): void {
		if ( ! $order instanceof WC_Order || ! $this->is_available( $order ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}

		printf(
			'<p class="form-field form-field-wide giftwell-receipt-link"><a class="button" href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a></p>',
			esc_url( $this->url( $order ) ),
			esc_html__( 'Gift receipt', 'bba-gift-options' ),
			esc_html__( '(opens in a new tab)', 'bba-gift-options' )
		);
	}

	/**
	 * Whether the order has a receipt: receipts on and a gift order.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private function is_available( WC_Order $order ): bool {
		return $this->settings->get()->is_receipt_enabled() && ( new OrderGiftRepository() )->get( $order )->is_gift();
	}

	/**
	 * Whether the current user may view the order's receipt.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private function can_view( WC_Order $order ): bool {
		$user = get_current_user_id();
		if ( $user <= 0 ) {
			return false;
		}

		return $order->get_customer_id() === $user || current_user_can( 'edit_shop_orders' );
	}
}
