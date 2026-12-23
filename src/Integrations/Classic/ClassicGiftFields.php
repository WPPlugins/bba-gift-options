<?php
/**
 * Gift fields on the classic [woocommerce_checkout] shortcode checkout.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Integrations\Classic;

use BuiltByAmit\Giftwell\Contracts\Registrable;
use BuiltByAmit\Giftwell\Domain\GiftOptions;
use BuiltByAmit\Giftwell\Domain\GiftOptionsResult;
use BuiltByAmit\Giftwell\Domain\WrapStyle;
use BuiltByAmit\Giftwell\Integrations\Blocks\WrapBlock;
use BuiltByAmit\Giftwell\Integrations\GiftFieldText;
use BuiltByAmit\Giftwell\Integrations\WrapPrice;
use BuiltByAmit\Giftwell\Integrations\WrapSelection;
use BuiltByAmit\Giftwell\Integrations\WrapStyleImage;
use BuiltByAmit\Giftwell\Repositories\OrderGiftRepository;
use BuiltByAmit\Giftwell\Repositories\SettingsRepository;
use BuiltByAmit\Giftwell\Services\GiftMessageSanitizer;
use WC_Checkout;
use WC_Order;

/**
 * Renders, validates and saves the gift fields on the classic checkout, writing the same
 * order data as the Checkout block (D-007, spike 0.5).
 *
 * Progressive enhancement: without JavaScript all fields are visible and recipient and
 * message are ignored unless "This is a gift" is ticked.
 */
final class ClassicGiftFields implements Registrable {

	public const SCRIPT_HANDLE = 'giftwell-classic-checkout';

	private const DETAILS_ID = 'giftwell-gift-details';

	/**
	 * Settings storage.
	 *
	 * @var SettingsRepository
	 */
	private SettingsRepository $settings;

	/**
	 * Plugin main file, for asset URLs.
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
	 * @param SettingsRepository $settings    Settings storage.
	 * @param string             $plugin_file Plugin main file.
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
		add_action( 'woocommerce_after_order_notes', array( $this, 'render' ) );
		add_action( 'woocommerce_checkout_process', array( $this, 'validate' ) );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'woocommerce_update_order_review_fragments', array( $this, 'price_fragments' ) );
	}

	/**
	 * Refreshes the wrap prices when WooCommerce updates the order review (`update_checkout`),
	 * so a price shown with tax follows the shopper's new address. Only the price text is
	 * replaced, never the radios, so keyboard focus and the choice stay where they are.
	 *
	 * @param mixed $fragments Fragments keyed by selector.
	 * @return mixed Fragments with one entry per enabled wrap style.
	 */
	public function price_fragments( $fragments ) {
		$settings = $this->settings->get();
		if ( ! is_array( $fragments ) || ! $settings->is_enabled() ) {
			return $fragments;
		}

		foreach ( $settings->enabled_wrap_styles() as $style ) {
			$fragments[ 'span.giftwell-wrap__price[data-giftwell-style="' . $style->id() . '"]' ] = self::price_span( $style );
		}

		return $fragments;
	}

	/**
	 * Prints the fields after the order notes.
	 *
	 * @param mixed $checkout WooCommerce checkout.
	 */
	public function render( $checkout ): void {
		$settings = $this->settings->get();
		if ( ! $settings->is_enabled() || ! $checkout instanceof WC_Checkout ) {
			return;
		}

		$text   = new GiftFieldText( $settings );
		$styles = $settings->enabled_wrap_styles();

		echo '<fieldset class="giftwell-classic-fields">';
		echo '<legend>' . esc_html__( 'Gift options', 'bba-gift-options' ) . '</legend>';

		woocommerce_form_field(
			'giftwell_is_gift',
			array(
				'type'              => 'checkbox',
				'label'             => $text->checkbox_label(),
				// With wrap offered, the gift flag can change the wrap fee: WooCommerce refreshes the totals.
				'class'             => array() === $styles ? array( 'form-row-wide' ) : array( 'form-row-wide', 'update_totals_on_change' ),
				'custom_attributes' => array( 'aria-controls' => self::DETAILS_ID ),
			),
			$checkout->get_value( 'giftwell_is_gift' )
		);

		echo '<div id="' . esc_attr( self::DETAILS_ID ) . '">';

		woocommerce_form_field(
			'giftwell_recipient',
			array(
				'type'         => 'text',
				'label'        => $text->recipient_label(),
				'class'        => array( 'form-row-wide' ),
				'autocomplete' => 'off',
			),
			$checkout->get_value( 'giftwell_recipient' )
		);

		woocommerce_form_field(
			'giftwell_message',
			array(
				'type'         => 'text',
				'label'        => $text->message_label(),
				// Required for a gift, and shown only while the box is ticked: WooCommerce marks it
				// required (asterisk, aria-required, its own check). The server checks gifts only.
				'required'     => true,
				'class'        => array( 'form-row-wide' ),
				'autocomplete' => 'off',
				'description'  => sprintf(
					/* translators: %d: maximum number of characters. */
					_n( 'Required when this is a gift. Up to %d character.', 'Required when this is a gift. Up to %d characters.', $settings->message_max_length(), 'bba-gift-options' ),
					$settings->message_max_length()
				),
			),
			$checkout->get_value( 'giftwell_message' )
		);

		// Gift orders only: part of the gift details, shown while the box is ticked.
		if ( $settings->is_wrap_gift_only() ) {
			$this->render_wrap( $styles );
		}

		echo '</div>';

		if ( ! $settings->is_wrap_gift_only() ) {
			$this->render_wrap( $styles );
		}

		echo '</fieldset>';
	}

	/**
	 * Prints the wrap choice: a native radio group named `giftwell_wrap`, "No wrap" first,
	 * with the Checkout block's markup and stylesheet. WrapSelection reads the posted value
	 * on `update_checkout` and on submit; the fee is never taken from the form.
	 *
	 * @param array<int, WrapStyle> $styles Enabled styles.
	 */
	private function render_wrap( array $styles ): void {
		if ( array() === $styles ) {
			return;
		}

		$session = function_exists( 'WC' ) && null !== WC()->session ? WC()->session->get( WrapSelection::SESSION_WRAP ) : '';
		$chosen  = '';
		foreach ( $styles as $style ) {
			if ( $style->id() === $session ) {
				$chosen = $style->id();
			}
		}

		echo '<fieldset class="giftwell-wrap giftwell-classic-wrap">';
		echo '<legend class="giftwell-wrap__legend">' . esc_html__( 'Gift wrap', 'bba-gift-options' ) . '</legend>';

		$this->render_wrap_option( '', $chosen, '<span class="giftwell-wrap__name">' . esc_html__( 'No wrap', 'bba-gift-options' ) . '</span>' );

		foreach ( $styles as $style ) {
			// Name and price first, so screen readers say them first; CSS shows the picture first.
			$image  = WrapStyleImage::data( $style );
			$label  = '<span class="giftwell-wrap__name">' . esc_html( $style->name() ) . '</span> ';
			$label .= self::price_span( $style );
			$label .= null === $image ? '' : sprintf(
				' <img class="giftwell-wrap__image" src="%1$s" alt="%2$s" width="48" height="48" loading="lazy" />',
				esc_url( $image['src'] ),
				esc_attr( $image['alt'] )
			);

			$this->render_wrap_option( $style->id(), $chosen, $label );
		}

		echo '</fieldset>';
	}

	/**
	 * The price element of a wrap option, with the style id the order review fragment targets.
	 *
	 * @param WrapStyle $style Wrap style.
	 * @return string Safe HTML.
	 */
	private static function price_span( WrapStyle $style ): string {
		return '<span class="giftwell-wrap__price" data-giftwell-style="' . esc_attr( $style->id() ) . '">' . self::price_html( $style ) . '</span>';
	}

	/**
	 * Price of a wrap style as shown in the cart (with tax where the cart shows it), or "Free".
	 *
	 * @param WrapStyle $style Wrap style.
	 * @return string Safe HTML.
	 */
	private static function price_html( WrapStyle $style ): string {
		if ( (float) $style->price() <= 0.0 ) {
			return esc_html__( 'Free', 'bba-gift-options' );
		}

		$price = WrapPrice::display( $style );
		$html  = wp_kses_post( wc_price( $price['amount'] ) );
		if ( '' !== $price['suffix'] ) {
			$html .= ' <small class="tax_label">' . esc_html( $price['suffix'] ) . '</small>';
		}

		return $html;
	}

	/**
	 * Prints one wrap option: a native radio inside its label, so the whole row is the target.
	 *
	 * @param string $value  Style id, '' for no wrap.
	 * @param string $chosen Chosen style id.
	 * @param string $label  Label HTML, already escaped.
	 */
	private function render_wrap_option( string $value, string $chosen, string $label ): void {
		$id = 'giftwell_wrap_' . ( '' === $value ? 'none' : $value );

		printf(
			'<label class="giftwell-wrap__option" for="%1$s"><input id="%1$s" class="giftwell-wrap__radio" type="radio" name="%2$s" value="%3$s"%4$s /> %5$s</label>',
			esc_attr( $id ),
			esc_attr( WrapSelection::FIELD_WRAP ),
			esc_attr( $value ),
			checked( $chosen, $value, false ),
			$label // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by render_wrap().
		);
	}

	/**
	 * Blocks the order and shows an error for each invalid field.
	 */
	public function validate(): void {
		$settings = $this->settings->get();
		if ( ! $settings->is_enabled() ) {
			return;
		}

		$text = new GiftFieldText( $settings );
		foreach ( $this->posted()->errors() as $field => $codes ) {
			foreach ( $codes as $code ) {
				wc_add_notice( $text->error( $field, $code ), 'error', array( 'id' => 'giftwell_' . $field ) );
			}
		}
	}

	/**
	 * Writes the gift options to the new order. WooCommerce saves the order afterwards.
	 *
	 * @param mixed $order Order being created.
	 */
	public function save( $order ): void {
		if ( ! $order instanceof WC_Order || ! $this->settings->get()->is_enabled() ) {
			return;
		}

		( new OrderGiftRepository() )->set( $order, $this->posted()->options() );
	}

	/**
	 * Loads the show/hide script on the classic checkout only.
	 */
	public function enqueue(): void {
		if ( ! $this->settings->get()->is_enabled() || ! function_exists( 'is_checkout' ) || ! is_checkout() || has_block( 'woocommerce/checkout' ) || is_wc_endpoint_url( 'order-received' ) ) {
			return;
		}

		// The wrap choice shares the Checkout block's stylesheet (registered when built).
		wp_enqueue_style( WrapBlock::STYLE );

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			plugins_url( 'assets/js/classic-checkout.js', $this->plugin_file ),
			array(),
			$this->version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Gift options from the posted checkout form.
	 *
	 * @return GiftOptionsResult
	 */
	private function posted(): GiftOptionsResult {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WC_Checkout::process_checkout() verifies the woocommerce-process-checkout nonce before these hooks run.
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized by GiftOptions::from_input() with GiftMessageSanitizer.
		$input = array(
			'is_gift'   => isset( $_POST['giftwell_is_gift'] ) ? wp_unslash( $_POST['giftwell_is_gift'] ) : '',
			'recipient' => isset( $_POST['giftwell_recipient'] ) ? wp_unslash( $_POST['giftwell_recipient'] ) : '',
			'message'   => isset( $_POST['giftwell_message'] ) ? wp_unslash( $_POST['giftwell_message'] ) : '',
		);
		// phpcs:enable

		return GiftOptions::from_input( $input, new GiftMessageSanitizer( $this->settings->get()->message_max_length() ) );
	}
}
