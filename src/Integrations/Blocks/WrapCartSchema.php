<?php
/**
 * Wrap data in the Store API cart, for the Checkout block.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Integrations\Blocks;

use Automattic\WooCommerce\StoreApi\Schemas\ExtendSchema;
use Automattic\WooCommerce\StoreApi\Schemas\V1\CartSchema;
use Automattic\WooCommerce\StoreApi\StoreApi;
use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Integrations\WrapPrice;
use BuiltByAmit\Giftwell\Integrations\WrapSelection;
use BuiltByAmit\Giftwell\Integrations\WrapStyleImage;
use BuiltByAmit\Giftwell\Repositories\SettingsRepository;
use BuiltByAmit\Giftwell\Services\WrapChoice;

/**
 * Adds `extensions.giftwell` to the cart: the current choice, the gift flag, the
 * "gift orders only" setting and the enabled styles with prices in minor units (like
 * other Store API prices; shown with tax where the cart shows prices with tax, see
 * WrapPrice) and currency fields. Read-only: changes go through the
 * update callback in WrapSelection.
 */
final class WrapCartSchema implements Registrable {

	/**
	 * Settings.
	 *
	 * @var SettingsRepository
	 */
	private SettingsRepository $settings;

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings Settings repository.
	 */
	public function __construct( SettingsRepository $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Adds hooks.
	 */
	public function register(): void {
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			$this->register_endpoint_data();
		} else {
			add_action( 'woocommerce_blocks_loaded', array( $this, 'register_endpoint_data' ) );
		}
	}

	/**
	 * Registers the data with the Store API.
	 */
	public function register_endpoint_data(): void {
		if ( ! class_exists( StoreApi::class ) ) {
			return;
		}

		StoreApi::container()->get( ExtendSchema::class )->register_endpoint_data(
			array(
				'endpoint'        => CartSchema::IDENTIFIER,
				'namespace'       => WrapSelection::NAMESPACE,
				'data_callback'   => array( $this, 'data' ),
				'schema_callback' => array( $this, 'schema' ),
				'schema_type'     => ARRAY_A,
			)
		);
	}

	/**
	 * Cart data.
	 *
	 * @return array<string, mixed>
	 */
	public function data(): array {
		$settings = $this->settings->get();
		$extend   = StoreApi::container()->get( ExtendSchema::class );
		$money    = $extend->get_formatter( 'money' );

		$choice = null !== WC()->session ? WC()->session->get( WrapSelection::SESSION_WRAP ) : '';
		$choice = is_string( $choice ) && null === ( new WrapChoice() )->validate( $settings, $choice ) ? $choice : '';

		$styles = array();
		foreach ( $settings->enabled_wrap_styles() as $style ) {
			$display  = WrapPrice::display( $style );
			$styles[] = array(
				'id'               => $style->id(),
				'name'             => $style->name(),
				'price'            => $money->format( $display['amount'] ),
				'price_before_tax' => $money->format( $style->price() ),
				'price_suffix'     => $display['suffix'],
				'image'            => WrapStyleImage::data( $style ),
			);
		}

		return $extend->get_formatter( 'currency' )->format(
			array(
				'wrap'      => $choice,
				'is_gift'   => null !== WC()->session && true === WC()->session->get( WrapSelection::SESSION_IS_GIFT ),
				'gift_only' => $settings->is_wrap_gift_only(),
				'styles'    => $styles,
			)
		);
	}

	/**
	 * Schema of the cart data.
	 *
	 * @return array<string, mixed>
	 */
	public function schema(): array {
		return array(
			'wrap'      => array(
				'description' => __( 'Chosen wrap style id, empty for no wrap.', 'bba-gift-options' ),
				'type'        => 'string',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'is_gift'   => array(
				'description' => __( 'Whether the order is marked as a gift.', 'bba-gift-options' ),
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'gift_only' => array(
				'description' => __( 'Whether wrap is offered only for gift orders.', 'bba-gift-options' ),
				'type'        => 'boolean',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
			),
			'styles'    => array(
				'description' => __( 'Wrap styles the shopper can choose.', 'bba-gift-options' ),
				'type'        => 'array',
				'context'     => array( 'view', 'edit' ),
				'readonly'    => true,
				'items'       => array(
					'type'       => 'object',
					'properties' => array(
						'id'               => array(
							'description' => __( 'Wrap style id.', 'bba-gift-options' ),
							'type'        => 'string',
						),
						'name'             => array(
							'description' => __( 'Wrap style name.', 'bba-gift-options' ),
							'type'        => 'string',
						),
						'price'            => array(
							'description' => __( 'Price to show, including tax when the cart shows prices including tax, in the currency minor unit.', 'bba-gift-options' ),
							'type'        => 'string',
						),
						'price_before_tax' => array(
							'description' => __( 'Price before tax, in the currency minor unit.', 'bba-gift-options' ),
							'type'        => 'string',
						),
						'price_suffix'     => array(
							'description' => __( 'Text to show after the price, such as "(incl. tax)", or empty.', 'bba-gift-options' ),
							'type'        => 'string',
						),
						'image'            => array(
							'description' => __( 'Image, or null.', 'bba-gift-options' ),
							'type'        => array( 'object', 'null' ),
							'properties'  => array(
								'id'  => array( 'type' => 'integer' ),
								'src' => array( 'type' => 'string' ),
								'alt' => array( 'type' => 'string' ),
							),
						),
					),
				),
			),
		);
	}
}
