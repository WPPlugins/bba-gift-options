<?php
/**
 * Image data of a wrap style, for both checkouts.
 *
 * @package Giftwell
 */

declare(strict_types=1);

namespace BuiltByAmit\Giftwell\Integrations;

use BuiltByAmit\Giftwell\Domain\WrapStyle;

/**
 * The thumbnail of a wrap style with the attachment's own alt text.
 */
final class WrapStyleImage {

	/**
	 * Image data, or null when the style has no usable image.
	 *
	 * @param WrapStyle $style Style.
	 * @return array{id: int, src: string, alt: string}|null
	 */
	public static function data( WrapStyle $style ): ?array {
		if ( $style->image_id() <= 0 ) {
			return null;
		}

		$src = wp_get_attachment_image_src( $style->image_id(), 'thumbnail' );
		if ( ! is_array( $src ) ) {
			return null;
		}

		$alt = get_post_meta( $style->image_id(), '_wp_attachment_image_alt', true );

		return array(
			'id'  => $style->image_id(),
			'src' => (string) $src[0],
			'alt' => is_string( $alt ) ? $alt : '',
		);
	}
}
