/**
 * Registers the wrap block with the Checkout block on the store front.
 */
import metadata from '../../blocks/checkout-wrap/block.json';
import Block from './block.jsx';
import './style.css';

window.wc.blocksCheckout.registerCheckoutBlock( {
	metadata,
	component: Block,
} );
