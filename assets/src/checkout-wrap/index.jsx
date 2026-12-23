/**
 * Registers the wrap block in the editor, as an inner block of the Checkout fields.
 */
import { registerBlockType } from '@wordpress/blocks';
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';
import metadata from '../../blocks/checkout-wrap/block.json';
import './style.css';

/**
 * Editor preview: the shopper's choice depends on the cart, so only a description here.
 *
 * @return {Object} Element.
 */
function Edit() {
	return (
		<div { ...useBlockProps() }>
			<fieldset className="giftwell-wrap" disabled>
				<legend className="giftwell-wrap__legend">
					{ __( 'Gift wrap', 'bba-gift-options' ) }
				</legend>
				<p>
					{ __(
						'Shoppers choose a wrap style here. Set up styles in WooCommerce → Settings → Gift options.',
						'bba-gift-options'
					) }
				</p>
			</fieldset>
		</div>
	);
}

registerBlockType( metadata, {
	edit: Edit,
	save: () => (
		<div { ...useBlockProps.save() } data-block-name={ metadata.name } />
	),
} );
