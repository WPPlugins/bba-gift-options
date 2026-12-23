/**
 * The wrap radio group. Presentational only: no WooCommerce or network calls.
 */
import { __ } from '@wordpress/i18n';
import { useId } from 'react';

/**
 * One option: a native radio inside its label, so the whole row is the target.
 *
 * @param {Object}                  props          Props.
 * @param {string}                  props.name     Radio group name.
 * @param {string}                  props.value    Style id, '' for no wrap.
 * @param {boolean}                 props.checked  Whether selected.
 * @param {(value: string) => void} props.onChange Called with the value.
 * @param {Object}                  props.children Label content.
 * @return {Object} Element.
 */
function Option( { name, value, checked, onChange, children } ) {
	const id = `${ name }-${ value || 'none' }`;
	return (
		<label className="giftwell-wrap__option" htmlFor={ id }>
			<input
				id={ id }
				className="giftwell-wrap__radio"
				type="radio"
				name={ name }
				value={ value }
				checked={ checked }
				onChange={ () => onChange( value ) }
			/>
			{ children }
		</label>
	);
}

/**
 * Gift wrap choice.
 *
 * @param {Object}                    props             Props.
 * @param {Array}                     props.styles      Styles from the cart: id, name, price (minor units, with tax where the cart shows it), price_suffix, image.
 * @param {string}                    props.selected    Selected style id, '' for no wrap.
 * @param {(id: string) => void}      props.onChange    Called with the chosen id.
 * @param {string}                    props.error       Error message to announce, or ''.
 * @param {(price: string) => string} props.formatPrice Formats a price in minor units.
 * @return {Object} Element.
 */
export default function WrapSelector( {
	styles,
	selected,
	onChange,
	error,
	formatPrice,
} ) {
	const name = `giftwell-wrap-${ useId() }`;

	return (
		<fieldset className="giftwell-wrap">
			<legend className="giftwell-wrap__legend">
				{ __( 'Gift wrap', 'bba-gift-options' ) }
			</legend>
			<Option
				name={ name }
				value=""
				checked={ '' === selected }
				onChange={ onChange }
			>
				<span className="giftwell-wrap__name">
					{ __( 'No wrap', 'bba-gift-options' ) }
				</span>
			</Option>
			{ styles.map( ( style ) => (
				<Option
					key={ style.id }
					name={ name }
					value={ style.id }
					checked={ style.id === selected }
					onChange={ onChange }
				>
					{ /* Name and price first, so screen readers say them first; CSS shows the picture first. */ }
					<span className="giftwell-wrap__name">{ style.name }</span>{ ' ' }
					<span className="giftwell-wrap__price">
						{ '0' === style.price
							? __( 'Free', 'bba-gift-options' )
							: formatPrice( style.price ) }
						{ '0' !== style.price && style.price_suffix ? (
							<>
								{ ' ' }
								<small className="tax_label">
									{ style.price_suffix }
								</small>
							</>
						) : null }
					</span>
					{ style.image && (
						<>
							{ ' ' }
							<img
								className="giftwell-wrap__image"
								src={ style.image.src }
								alt={ style.image.alt }
								width="48"
								height="48"
								loading="lazy"
							/>
						</>
					) }
				</Option>
			) ) }
			<p className="giftwell-wrap__error" aria-live="polite">
				{ error }
			</p>
		</fieldset>
	);
}
