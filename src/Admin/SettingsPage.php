<?php
/**
 * The Gift options tab under WooCommerce → Settings.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Admin;

use BuiltByAmit\Giftwell\Domain\Settings;
use BuiltByAmit\Giftwell\Domain\WrapStyle;
use BuiltByAmit\Giftwell\Repositories\SettingsRepository;
use WC_Admin_Settings;
use WC_Settings_Page;

/**
 * WooCommerce settings page. WooCommerce renders the form, checks the nonce and the
 * manage_woocommerce capability and saves; SettingsRepository normalises what is stored.
 */
final class SettingsPage extends WC_Settings_Page {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id    = 'giftwell';
		$this->label = __( 'Gift options', 'bba-gift-options' );

		parent::__construct();
	}

	/**
	 * Fields of the only section.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_default_section() {
		$option = SettingsRepository::OPTION;

		return array(
			array(
				'id'    => 'giftwell_options',
				'type'  => 'title',
				'title' => __( 'Gift options', 'bba-gift-options' ),
				'desc'  => __( 'Let customers mark an order as a gift, add a recipient and a message, and print a gift receipt without prices. Leave a label empty to use the default text, which is translated automatically.', 'bba-gift-options' ),
			),
			array(
				'id'       => $option . '[enabled]',
				'type'     => 'checkbox',
				'title'    => __( 'Enable gift options', 'bba-gift-options' ),
				'desc'     => __( 'Show gift options at checkout', 'bba-gift-options' ),
				'default'  => 'yes',
				'autoload' => false,
			),
			array(
				'id'                => $option . '[checkbox_label]',
				'type'              => 'text',
				'title'             => __( 'Gift checkbox label', 'bba-gift-options' ),
				'placeholder'       => __( 'This is a gift', 'bba-gift-options' ),
				'default'           => '',
				'autoload'          => false,
				'custom_attributes' => array( 'maxlength' => Settings::LABEL_MAX_LENGTH ),
			),
			array(
				'id'                => $option . '[recipient_label]',
				'type'              => 'text',
				'title'             => __( 'Recipient field label', 'bba-gift-options' ),
				'placeholder'       => __( 'Recipient name', 'bba-gift-options' ),
				'default'           => '',
				'autoload'          => false,
				'custom_attributes' => array( 'maxlength' => Settings::LABEL_MAX_LENGTH ),
			),
			array(
				'id'                => $option . '[message_label]',
				'type'              => 'text',
				'title'             => __( 'Message field label', 'bba-gift-options' ),
				'placeholder'       => __( 'Gift message', 'bba-gift-options' ),
				'default'           => '',
				'autoload'          => false,
				'custom_attributes' => array( 'maxlength' => Settings::LABEL_MAX_LENGTH ),
			),
			array(
				'id'                => $option . '[message_max_length]',
				'type'              => 'number',
				'title'             => sprintf(
					/* translators: 1: minimum number of characters, 2: maximum number of characters. */
					__( 'Message maximum length (%1$d–%2$d characters)', 'bba-gift-options' ),
					Settings::MESSAGE_MAX_LENGTH_MIN,
					Settings::MESSAGE_MAX_LENGTH_MAX
				),
				'default'           => (string) Settings::defaults()->message_max_length(),
				'autoload'          => false,
				'custom_attributes' => array(
					'min'      => Settings::MESSAGE_MAX_LENGTH_MIN,
					'max'      => Settings::MESSAGE_MAX_LENGTH_MAX,
					'step'     => 1,
					'required' => true,
				),
			),
			array(
				'id'       => $option . '[receipt_enabled]',
				'type'     => 'checkbox',
				'title'    => __( 'Gift receipt', 'bba-gift-options' ),
				'desc'     => __( 'Enable gift receipt', 'bba-gift-options' ),
				'default'  => 'yes',
				'autoload' => false,
			),
			array(
				'id'   => 'giftwell_options',
				'type' => 'sectionend',
			),
			array(
				'id'    => 'giftwell_wrap',
				'type'  => 'title',
				'title' => __( 'Gift wrap', 'bba-gift-options' ),
				'desc'  => __( 'Offer as many wrap styles at checkout as you like. Remove a style, or clear its name, to delete it. Past orders keep the wrap name and price they were placed with.', 'bba-gift-options' ),
			),
			array(
				'id'       => $option . '[wrap_gift_only]',
				'type'     => 'checkbox',
				'title'    => __( 'Gift orders only', 'bba-gift-options' ),
				'desc'     => __( 'Offer gift wrap only when the order is marked as a gift', 'bba-gift-options' ),
				'default'  => 'yes',
				'autoload' => false,
			),
			array(
				'id'       => $option . '[wrap_styles]',
				'type'     => WrapStylesField::TYPE,
				'title'    => __( 'Wrap styles', 'bba-gift-options' ),
				'autoload' => false,
			),
			array(
				'id'   => 'giftwell_wrap',
				'type' => 'sectionend',
			),
			array(
				'id'    => 'giftwell_data',
				'type'  => 'title',
				'title' => __( 'Data', 'bba-gift-options' ),
			),
			array(
				'id'       => $option . '[delete_data_on_uninstall]',
				'type'     => 'checkbox',
				'title'    => __( 'Uninstall', 'bba-gift-options' ),
				'desc'     => __( 'Delete BBA Gift Options settings when the plugin is deleted', 'bba-gift-options' ),
				'desc_tip' => __( 'Orders are never deleted: gift messages, recipients and wrap choices stay on past orders.', 'bba-gift-options' ),
				'default'  => 'no',
				'autoload' => false,
			),
			array(
				'id'   => 'giftwell_data',
				'type' => 'sectionend',
			),
			array(
				'id'    => 'giftwell_ai',
				'type'  => 'title',
				'title' => __( 'AI tools', 'bba-gift-options' ),
				'desc'  => __( 'AI agents and MCP clients, such as Claude, can read and change the gift options and wrap styles above through the WordPress Abilities API. They sign in as a user of this site, so connect them with a dedicated account and an application password, over HTTPS.', 'bba-gift-options' ),
			),
			array(
				'id'       => $option . '[abilities_enabled]',
				'type'     => 'checkbox',
				'title'    => __( 'AI tools', 'bba-gift-options' ),
				'desc'     => __( 'Allow AI tools to read and change BBA Gift Options settings', 'bba-gift-options' ),
				'desc_tip' => __( 'Only for users who can manage WooCommerce. AI tools never see order data, gift messages or recipients, and cannot change this switch or the uninstall setting.', 'bba-gift-options' ),
				'default'  => 'no',
				'autoload' => false,
			),
			array(
				'id'   => 'giftwell_ai',
				'type' => 'sectionend',
			),
		);
	}

	/**
	 * Saves the form, then tells the store manager if the length had to be adjusted.
	 *
	 * @return void
	 */
	public function save() {
		parent::save();

		$this->delete_removed_wrap_styles();

		$this->report_wrap_prices();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WC_Admin_Settings::save() verifies the woocommerce-settings nonce before calling this.
		$posted = isset( $_POST[ SettingsRepository::OPTION ]['message_max_length'] ) ? sanitize_text_field( wp_unslash( $_POST[ SettingsRepository::OPTION ]['message_max_length'] ) ) : '';
		if ( '' === $posted || ! is_numeric( $posted ) ) {
			return;
		}

		$number = (float) $posted;
		if ( $number < Settings::MESSAGE_MAX_LENGTH_MIN || $number > Settings::MESSAGE_MAX_LENGTH_MAX ) {
			WC_Admin_Settings::add_error(
				sprintf(
					/* translators: 1: minimum, 2: maximum, 3: value that was saved instead. */
					__( 'Message maximum length must be between %1$d and %2$d characters. It was saved as %3$d.', 'bba-gift-options' ),
					Settings::MESSAGE_MAX_LENGTH_MIN,
					Settings::MESSAGE_MAX_LENGTH_MAX,
					( new SettingsRepository() )->get()->message_max_length()
				)
			);
		}
	}

	/**
	 * Every wrap style removed in the browser: the form posts no rows at all, and
	 * WooCommerce skips a field it receives nothing for, so the old styles would stay.
	 *
	 * @return void
	 */
	private function delete_removed_wrap_styles(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked by WC_Admin_Settings::save().
		if ( isset( $_POST[ SettingsRepository::OPTION ]['wrap_styles'] ) ) {
			return;
		}

		$repository = new SettingsRepository();
		$settings   = $repository->get()->to_array();
		if ( array() === $settings['wrap_styles'] ) {
			return;
		}
		$settings['wrap_styles'] = array();
		$repository->save( Settings::from_array( $settings ) );
	}

	/**
	 * Tells the store manager about wrap prices that could not be stored as typed.
	 *
	 * @return void
	 */
	private function report_wrap_prices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked by WC_Admin_Settings::save(); each value is sanitized below.
		$rows = isset( $_POST[ SettingsRepository::OPTION ]['wrap_styles'] ) ? wp_unslash( $_POST[ SettingsRepository::OPTION ]['wrap_styles'] ) : array();
		if ( ! is_array( $rows ) ) {
			return;
		}

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['name'], $row['price'] ) || ! is_string( $row['name'] ) || ! is_string( $row['price'] ) ) {
				continue;
			}
			$name = sanitize_text_field( $row['name'] );
			if ( '' === $name || WrapStyle::is_valid_price( SettingsRepository::price_from_input( sanitize_text_field( $row['price'] ) ) ) ) {
				continue;
			}
			WC_Admin_Settings::add_error(
				sprintf(
					/* translators: %s: wrap style name. */
					__( 'The price of wrap style “%s” must be a number of 0 or more. It was saved as 0.', 'bba-gift-options' ),
					$name
				)
			);
		}
	}
}
