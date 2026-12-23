/**
 * Giftwell – wrap styles on WooCommerce → Settings → Gift options.
 *
 * - "Add wrap style" and "Remove wrap style": any number of styles (D-013). New styles
 *   are built from a template; styles are renumbered "Wrap style 1, 2, …" after each
 *   change. Focus moves to the new style's name, or after a removal to the next style
 *   (else the previous one, else "Add wrap style"), and a status message is announced.
 * - Image picker: uses the WordPress media library. The preview uses the attachment's own
 *   alt text. Focus stays on a visible button after each action, and a status message is
 *   announced.
 *
 * Without this script every saved style and one empty style are shown; a style is
 * deleted by clearing its name.
 */
( function () {
	'use strict';

	const text = window.giftwellWrapStyles || {};

	function format( template, value ) {
		return String( template || '' ).replace( /%[sd]/, value );
	}

	function setupImage( box ) {
		const input = box.querySelector( '[data-giftwell-image-id]' );
		const preview = box.querySelector( '[data-giftwell-preview]' );
		const choose = box.querySelector( '[data-giftwell-choose]' );
		const remove = box.querySelector( '[data-giftwell-remove]' );
		let frame = null;

		if (
			! input ||
			! preview ||
			! choose ||
			! remove ||
			! window.wp ||
			! window.wp.media
		) {
			return;
		}

		const status = box.querySelector( '[data-giftwell-status]' );

		function hasImage() {
			return parseInt( input.value, 10 ) > 0;
		}

		function sync() {
			choose.hidden = false;
			remove.hidden = ! hasImage();
		}

		function showNone() {
			const p = document.createElement( 'p' );
			p.textContent = text.noImage || '';
			preview.replaceChildren( p );
		}

		function markChanged() {
			// WooCommerce enables "Save changes" on change events.
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}

		choose.addEventListener( 'click', function () {
			if ( ! frame ) {
				frame = window.wp.media( {
					title: text.frameTitle,
					button: { text: text.frameButton },
					library: { type: 'image' },
					multiple: false,
				} );
				frame.on( 'select', function () {
					const attachment = frame
						.state()
						.get( 'selection' )
						.first()
						.toJSON();
					const sizes = attachment.sizes || {};
					const size = sizes.thumbnail ||
						sizes.medium ||
						sizes.full || { url: attachment.url };
					const img = document.createElement( 'img' );
					img.src = size.url;
					img.alt = attachment.alt || '';
					img.className = 'giftwell-wrap-image-preview';
					img.style.maxWidth = '150px';
					img.style.height = 'auto';
					preview.replaceChildren( img );
					input.value = String( attachment.id );
					sync();
					markChanged();
					status.textContent = format(
						text.selected,
						attachment.alt ||
							attachment.filename ||
							attachment.title ||
							''
					);
				} );
				frame.on( 'close', function () {
					choose.focus();
				} );
			}
			frame.open();
		} );

		remove.addEventListener( 'click', function () {
			input.value = '0';
			showNone();
			sync();
			markChanged();
			status.textContent = text.removed || '';
			choose.focus();
		} );

		sync();
	}

	function setupList( field ) {
		const list = field.querySelector( '[data-giftwell-wrap-list]' );
		const template = field.querySelector( '[data-giftwell-template]' );
		const add = field.querySelector( '[data-giftwell-add]' );
		const status = field.querySelector( '[data-giftwell-list-status]' );
		if ( ! list || ! template || ! add || ! status ) {
			return;
		}
		const dirty = field.querySelector( '[data-giftwell-dirty]' );

		function rows() {
			return Array.prototype.slice.call(
				list.querySelectorAll( '.giftwell-wrap-style' )
			);
		}

		function nameField( row ) {
			return row.querySelector( 'input[type="text"]' );
		}

		function setLabel( row, selector, label, n ) {
			const el = row.querySelector( selector );
			if ( el ) {
				el.setAttribute( 'aria-label', format( label, n ) );
			}
		}

		function renumber() {
			rows().forEach( function ( row, i ) {
				const n = i + 1;
				const legend = row.querySelector( '[data-giftwell-legend]' );
				if ( legend ) {
					legend.textContent = format( text.legend, n );
				}
				setLabel( row, '[data-giftwell-choose]', text.chooseLabel, n );
				setLabel( row, '[data-giftwell-remove]', text.removeImage, n );
				setLabel(
					row,
					'[data-giftwell-remove-style]',
					text.removeStyle,
					n
				);
			} );
		}

		function markChanged() {
			if ( dirty ) {
				dirty.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}

		function announce( message ) {
			// A new text node each time, so the same message is announced again.
			status.textContent = '';
			window.setTimeout( function () {
				status.textContent = message;
			}, 50 );
		}

		let next = 0;
		rows().forEach( function ( row ) {
			const match = /\[wrap_styles\]\[(\d+)\]/.exec(
				( nameField( row ) || {} ).name || ''
			);
			if ( match ) {
				next = Math.max( next, parseInt( match[ 1 ], 10 ) + 1 );
			}
		} );

		function setupRow( row ) {
			const button = row.querySelector( '[data-giftwell-remove-style]' );
			if ( button ) {
				button.hidden = false;
				button.addEventListener( 'click', function () {
					remove( row );
				} );
			}
			const image = row.querySelector( '[data-giftwell-wrap-image]' );
			if ( image ) {
				setupImage( image );
			}
		}

		function remove( row ) {
			const all = rows();
			const index = all.indexOf( row );
			row.remove();
			renumber();
			markChanged();

			const left = rows();
			const target = left[ index ] || left[ index - 1 ];
			if ( target && nameField( target ) ) {
				nameField( target ).focus();
			} else {
				add.focus();
			}
			announce( format( text.styleGone, index + 1 ) );
		}

		add.addEventListener( 'click', function () {
			const source = template.content.querySelector(
				'.giftwell-wrap-style'
			);
			if ( ! source ) {
				return;
			}
			const row = source.cloneNode( true );
			const key = String( next++ );
			row.querySelectorAll( '*' ).forEach( function ( el ) {
				Array.prototype.forEach.call( el.attributes, function ( attr ) {
					if ( attr.value.indexOf( '__INDEX__' ) !== -1 ) {
						el.setAttribute(
							attr.name,
							attr.value.split( '__INDEX__' ).join( key )
						);
					}
				} );
			} );
			list.appendChild( row );
			setupRow( row );
			renumber();
			markChanged();
			nameField( row ).focus();
			announce( format( text.added, rows().length ) );
		} );

		// The empty style is for adding without JavaScript; "Add wrap style" does that here.
		const saved = list.querySelectorAll(
			'.giftwell-wrap-style:not([data-giftwell-blank])'
		);
		if ( saved.length ) {
			list.querySelectorAll( '[data-giftwell-blank]' ).forEach(
				function ( row ) {
					row.remove();
				}
			);
		}

		rows().forEach( setupRow );
		renumber();
		add.hidden = false;
	}

	function init() {
		document
			.querySelectorAll( '[data-giftwell-wrap-styles]' )
			.forEach( setupList );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
