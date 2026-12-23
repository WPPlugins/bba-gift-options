<?php
/**
 * Gift receipt: a standalone, print-friendly page without prices.
 *
 * Override it by copying it to yourtheme/giftwell/gift-receipt.php. Keep it free of prices,
 * totals, payment and billing details: the receipt goes to the person receiving the gift.
 *
 * @package Giftwell
 * @version 1.0.1
 *
 * @var \BuiltByAmit\Giftwell\Domain\GiftReceipt $receipt Receipt.
 */

defined( 'ABSPATH' ) || exit;

/* translators: %s: order number */
$giftwell_order_label = sprintf( __( 'Order %s', 'bba-gift-options' ), $receipt->order_number() );
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( __( 'Gift receipt', 'bba-gift-options' ) . ' – ' . $giftwell_order_label . ' – ' . $receipt->store_name() ); ?></title>
<?php wp_print_styles( 'giftwell-receipt' ); ?>
</head>
<body class="giftwell-receipt-page">
<main class="giftwell-receipt">
	<header>
		<?php if ( '' !== $receipt->logo_url() ) : ?>
			<img class="giftwell-receipt__logo" src="<?php echo esc_url( $receipt->logo_url() ); ?>" alt="<?php echo esc_attr( $receipt->store_name() ); ?>">
		<?php elseif ( '' !== $receipt->store_name() ) : ?>
			<p class="giftwell-receipt__store"><?php echo esc_html( $receipt->store_name() ); ?></p>
		<?php endif; ?>
		<h1><?php esc_html_e( 'Gift receipt', 'bba-gift-options' ); ?></h1>
		<p class="giftwell-receipt__order">
			<?php echo esc_html( $giftwell_order_label ); ?>
			<?php if ( '' !== $receipt->order_date() ) : ?>
				· <?php echo esc_html( $receipt->order_date() ); ?>
			<?php endif; ?>
		</p>
	</header>

	<?php if ( '' !== $receipt->recipient() ) : ?>
		<h2><?php esc_html_e( 'For', 'bba-gift-options' ); ?></h2>
		<p><?php echo esc_html( $receipt->recipient() ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== $receipt->message() ) : ?>
		<h2><?php esc_html_e( 'Gift message', 'bba-gift-options' ); ?></h2>
		<p class="giftwell-receipt__message"><?php echo esc_html( $receipt->message() ); ?></p>
	<?php endif; ?>

	<h2 id="giftwell-receipt-items"><?php esc_html_e( 'Items', 'bba-gift-options' ); ?></h2>
	<table aria-labelledby="giftwell-receipt-items">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Item', 'bba-gift-options' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Quantity', 'bba-gift-options' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $receipt->items() as $giftwell_item ) : ?>
				<tr>
					<td>
						<?php echo esc_html( $giftwell_item['name'] ); ?>
						<?php if ( array() !== $giftwell_item['meta'] ) : ?>
							<dl>
								<?php foreach ( $giftwell_item['meta'] as $giftwell_meta ) : ?>
									<dt><?php echo esc_html( $giftwell_meta['label'] ); ?>:</dt>
									<dd><?php echo esc_html( $giftwell_meta['value'] ); ?></dd>
								<?php endforeach; ?>
							</dl>
						<?php endif; ?>
					</td>
					<td><?php echo esc_html( number_format_i18n( $giftwell_item['quantity'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>

	<?php if ( '' !== $receipt->wrap_name() ) : ?>
		<h2><?php esc_html_e( 'Gift wrap', 'bba-gift-options' ); ?></h2>
		<p><?php echo esc_html( $receipt->wrap_name() ); ?></p>
	<?php endif; ?>

	<p class="giftwell-receipt__actions">
		<button type="button" class="giftwell-receipt__print" data-giftwell-print><?php esc_html_e( 'Print this receipt', 'bba-gift-options' ); ?></button>
	</p>
</main>
<?php wp_print_scripts( 'giftwell-receipt' ); ?>
</body>
</html>
