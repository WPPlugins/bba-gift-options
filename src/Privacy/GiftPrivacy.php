<?php
/**
 * Personal data export, erasure and anonymisation for gift data.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Privacy;

use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Repositories\OrderGiftRepository;
use WC_Order;
use WP_User;

/**
 * The gift recipient name and gift message are personal data. The is-gift flag is not,
 * so it is exported with neither and kept on erasure.
 *
 * Erasure follows WooCommerce: gift text is removed only when "Remove personal data from
 * orders on request" is on, or when the `woocommerce_privacy_erase_order_personal_data`
 * filter allows it for that order. When WooCommerce anonymises an order (its eraser or the
 * admin tool), the gift text is cleared too.
 */
final class GiftPrivacy implements Registrable {

	public const ID = 'giftwell';

	private const PER_PAGE = 10;

	/**
	 * Gift repository.
	 *
	 * @var OrderGiftRepository
	 */
	private OrderGiftRepository $gifts;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->gifts = new OrderGiftRepository();
	}

	/**
	 * Adds hooks.
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( $this, 'anonymise_order' ) );
		add_action( 'admin_init', array( $this, 'add_policy_content' ) );
	}

	/**
	 * Adds the exporter.
	 *
	 * @param mixed $exporters Registered exporters.
	 * @return array<string, mixed>
	 */
	public function register_exporter( $exporters ): array {
		$exporters             = is_array( $exporters ) ? $exporters : array();
		$exporters[ self::ID ] = array(
			'exporter_friendly_name' => __( 'BBA Gift Options', 'bba-gift-options' ),
			'callback'               => array( $this, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Adds the eraser.
	 *
	 * @param mixed $erasers Registered erasers.
	 * @return array<string, mixed>
	 */
	public function register_eraser( $erasers ): array {
		$erasers             = is_array( $erasers ) ? $erasers : array();
		$erasers[ self::ID ] = array(
			'eraser_friendly_name' => __( 'BBA Gift Options', 'bba-gift-options' ),
			'callback'             => array( $this, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Exports recipient and message of the customer's gift orders, ten orders per page.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page, from 1.
	 * @return array{data: array<int, array<string, mixed>>, done: bool}
	 */
	public function export( $email_address, $page = 1 ): array {
		$orders = $this->orders( (string) $email_address, (int) $page );
		$data   = array();

		foreach ( $orders as $order ) {
			$text = $this->gifts->personal_text( $order );
			if ( ! $this->has_text( $order ) ) {
				continue;
			}

			$data[] = array(
				'group_id'          => 'giftwell_gift_options',
				'group_label'       => __( 'Gift options', 'bba-gift-options' ),
				'group_description' => __( 'Gift recipient names and gift messages entered at checkout.', 'bba-gift-options' ),
				'item_id'           => 'giftwell-order-' . $order->get_id(),
				'data'              => array(
					array(
						'name'  => __( 'Order number', 'bba-gift-options' ),
						'value' => $order->get_order_number(),
					),
					array(
						'name'  => __( 'Recipient name', 'bba-gift-options' ),
						'value' => $text['recipient'],
					),
					array(
						'name'  => __( 'Gift message', 'bba-gift-options' ),
						'value' => $text['message'],
					),
				),
			);
		}

		return array(
			'data' => $data,
			'done' => count( $orders ) < self::PER_PAGE,
		);
	}

	/**
	 * Erases recipient and message of the customer's orders when WooCommerce allows it.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page, from 1.
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( $email_address, $page = 1 ): array {
		$orders   = $this->orders( (string) $email_address, (int) $page );
		$enabled  = wc_string_to_bool( get_option( 'woocommerce_erasure_request_removes_order_data', 'no' ) );
		$response = array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $orders ) < self::PER_PAGE,
		);

		foreach ( $orders as $order ) {
			if ( ! $this->has_text( $order ) ) {
				continue;
			}

			// Same filter and default as WooCommerce's own order eraser.
			if ( apply_filters( 'woocommerce_privacy_erase_order_personal_data', $enabled, $order ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce hook.
				$this->clear( $order );
				$response['items_removed'] = true;
				/* translators: %s: order number. */
				$response['messages'][] = sprintf( __( 'Removed the gift recipient and gift message from order %s.', 'bba-gift-options' ), $order->get_order_number() );
			} else {
				$response['items_retained'] = true;
				/* translators: %s: order number. */
				$response['messages'][] = sprintf( __( 'Gift recipient and gift message in order %s have been retained.', 'bba-gift-options' ), $order->get_order_number() );
			}
		}

		return $response;
	}

	/**
	 * Clears gift text when WooCommerce anonymises an order.
	 *
	 * @param mixed $order Order being anonymised.
	 */
	public function anonymise_order( $order ): void {
		if ( $order instanceof WC_Order && $this->has_text( $order ) ) {
			$this->clear( $order );
		}
	}

	/**
	 * Adds suggested text for the site's privacy policy (Settings → Privacy).
	 */
	public function add_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p class="privacy-policy-tutorial">' . esc_html__( 'BBA Gift Options adds gift fields to checkout. Copy or adapt the text below.', 'bba-gift-options' ) . '</p>'
			. '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'bba-gift-options' ) . '</strong> '
			. esc_html__( 'When you mark an order as a gift, we store the recipient name and gift message you enter with the order. We use them to prepare and deliver the gift, for example on the packing slip or gift receipt, and show them to you in your account and order emails. We keep them as long as we keep the order. If you ask us to erase your personal data, the recipient name and gift message are removed when we remove personal data from your orders.', 'bba-gift-options' )
			. '</p>';

		wp_add_privacy_policy_content( 'BBA Gift Options for WooCommerce', wp_kses_post( $content ) );
	}

	/**
	 * One page of orders of a customer, by billing email and, for a registered user, user id.
	 *
	 * @param string $email_address Email address.
	 * @param int    $page          Page, from 1.
	 * @return WC_Order[]
	 */
	private function orders( string $email_address, int $page ): array {
		$customer = array( $email_address );
		$user     = get_user_by( 'email', $email_address );
		if ( $user instanceof WP_User ) {
			$customer[] = (int) $user->ID;
		}

		$orders = wc_get_orders(
			array(
				'limit'    => self::PER_PAGE,
				'page'     => max( 1, $page ),
				'customer' => $customer,
				'orderby'  => 'ID',
				'order'    => 'ASC',
			)
		);

		// With the default query arguments wc_get_orders() returns a list of orders.
		return is_array( $orders ) ? array_values( $orders ) : array();
	}

	/**
	 * Whether the order holds any personal gift text.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	private function has_text( WC_Order $order ): bool {
		return array( '', '' ) !== array_values( $this->gifts->personal_text( $order ) );
	}

	/**
	 * Removes recipient and message, keeps the is-gift flag, and saves the order.
	 *
	 * @param WC_Order $order Order.
	 */
	private function clear( WC_Order $order ): void {
		$this->gifts->clear_personal_text( $order );
		$order->save();
	}
}
