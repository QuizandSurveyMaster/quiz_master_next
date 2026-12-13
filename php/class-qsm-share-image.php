<?php
/**
 * Generates the "shared result" image used as og:image when a quiz result is shared.
 *
 * Facebook builds its preview from the Open Graph tags of the shared URL, so the
 * message a respondent shares (the quiz's "Facebook Sharing Text" with the result
 * variables filled in) is drawn on a 1200x630 PNG that is stored in the uploads
 * folder and referenced from og:image.
 *
 * @package QSM
 * @since   11.3.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class QSM_Share_Image {

	const WIDTH  = 1200;
	const HEIGHT = 630;

	/**
	 * Whether the server can draw the image.
	 *
	 * @return bool
	 */
	public static function is_supported() {
		return function_exists( 'imagecreatetruecolor' ) && function_exists( 'imagettftext' ) && function_exists( 'imagepng' ) && is_readable( self::font_path() );
	}

	/**
	 * Path to the bundled font (DejaVu Sans Bold, covers Estonian and other Latin-extended letters).
	 *
	 * @return string
	 */
	public static function font_path() {
		return (string) apply_filters( 'qsm_share_image_font', QSM_PLUGIN_PATH . 'assets/fonts/DejaVuSans-Bold.ttf' );
	}

	/**
	 * Returns the URL of the image for a result, creating it when needed.
	 *
	 * @param string $unique_id Public unique id of the result.
	 * @param string $message   Share message (may contain HTML).
	 * @param string $quiz_name Quiz name, shown small above the message.
	 * @param string $color     Background colour as hex (#rrggbb). Empty = default.
	 * @return string URL of the PNG or an empty string when it cannot be made.
	 */
	public static function get_url( $unique_id, $message, $quiz_name = '', $color = '' ) {
		if ( ! self::is_supported() ) {
			return '';
		}
		$message = self::plain_text( $message );
		if ( '' === $message ) {
			return '';
		}
		$color     = self::sanitize_color( $color );
		$site_name = self::plain_text( get_bloginfo( 'name' ) );
		$quiz_name = self::plain_text( $quiz_name );

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return '';
		}
		$dir  = trailingslashit( $upload['basedir'] ) . 'qsm-share-images/';
		$hash = substr( md5( wp_json_encode( array( $message, $quiz_name, $site_name, $color ) ) ), 0, 10 );
		$name = preg_replace( '/[^A-Za-z0-9]/', '', (string) $unique_id ) . '-' . $hash . '.png';
		$path = $dir . $name;
		$url  = trailingslashit( $upload['baseurl'] ) . 'qsm-share-images/' . $name;

		if ( file_exists( $path ) ) {
			return $url;
		}
		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		if ( ! file_exists( $dir . 'index.php' ) ) {
			// phpcs:ignore WordPress.WP_SystemFileFunctions.file_system_operations_file_put_contents
			file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" );
		}
		return self::render( $path, $message, $quiz_name, $site_name, $color ) ? $url : '';
	}

	/**
	 * Converts the share message to plain text, keeping line breaks.
	 *
	 * @param string $text Text with optional HTML.
	 * @return string
	 */
	public static function plain_text( $text ) {
		$text = preg_replace( '#<br\s*/?>|</p>|</div>#i', "\n", (string) $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t]+/u", ' ', $text );
		$text = preg_replace( "/\s*\n\s*/u", "\n", $text );
		return trim( $text );
	}

	/**
	 * Valid #rrggbb colour or the default blue.
	 *
	 * @param string $color Colour.
	 * @return string
	 */
	public static function sanitize_color( $color ) {
		$color = trim( (string) $color );
		if ( preg_match( '/^#?([0-9a-fA-F]{6})$/', $color, $m ) ) {
			return '#' . strtolower( $m[1] );
		}
		return '#007cba';
	}

	/**
	 * Draws the PNG.
	 *
	 * @return bool
	 */
	private static function render( $path, $message, $quiz_name, $site_name, $color ) {
		$font = self::font_path();
		$w    = self::WIDTH;
		$h    = self::HEIGHT;
		$img  = imagecreatetruecolor( $w, $h );
		if ( ! $img ) {
			return false;
		}
		$rgb  = sscanf( $color, '#%02x%02x%02x' );
		$bg   = imagecolorallocate( $img, $rgb[0], $rgb[1], $rgb[2] );
		// Light text on dark backgrounds, dark text on light ones.
		$lum  = ( 0.299 * $rgb[0] + 0.587 * $rgb[1] + 0.114 * $rgb[2] ) / 255;
		$fg   = $lum > 0.6 ? imagecolorallocate( $img, 20, 24, 28 ) : imagecolorallocate( $img, 255, 255, 255 );
		$soft = $lum > 0.6 ? imagecolorallocate( $img, 70, 76, 84 ) : imagecolorallocate( $img, 214, 232, 242 );
		imagefilledrectangle( $img, 0, 0, $w, $h, $bg );
		// Accent bar on the left edge.
		imagefilledrectangle( $img, 0, 0, 18, $h, $fg );

		$pad_x    = 90;
		$max_w    = $w - 2 * $pad_x;
		$top      = 70;
		$bottom   = $h - 70;
		$small    = 30;

		// Quiz name on top.
		$y = $top;
		if ( '' !== $quiz_name ) {
			$quiz_line = self::fit_single_line( $quiz_name, $font, $small, $max_w );
			imagettftext( $img, $small, 0, $pad_x, $y + $small, $soft, $font, $quiz_line );
			$y += $small + 40;
		}

		// Site name at the bottom.
		$footer_h = 0;
		if ( '' !== $site_name ) {
			$site_line = self::fit_single_line( $site_name, $font, $small, $max_w );
			imagettftext( $img, $small, 0, $pad_x, $bottom, $soft, $font, $site_line );
			$footer_h = $small + 40;
		}

		// Message: largest font size whose wrapped text fits the free area.
		$area_h = ( $bottom - $footer_h ) - $y;
		$size   = 84;
		$lines  = array();
		$line_h = 0;
		for ( ; $size >= 30; $size -= 4 ) {
			$lines  = self::wrap( $message, $font, $size, $max_w );
			$line_h = (int) round( $size * 1.3 );
			if ( count( $lines ) * $line_h <= $area_h ) {
				break;
			}
		}
		// Still too long at the smallest size: cut and add an ellipsis.
		$max_lines = max( 1, (int) floor( $area_h / $line_h ) );
		if ( count( $lines ) > $max_lines ) {
			$lines                  = array_slice( $lines, 0, $max_lines );
			$lines[ $max_lines - 1 ] = rtrim( $lines[ $max_lines - 1 ], " .,;:" ) . '…';
		}
		$block_h = count( $lines ) * $line_h;
		$ty      = $y + (int) max( 0, ( $area_h - $block_h ) / 2 ) + $size;
		foreach ( $lines as $line ) {
			imagettftext( $img, $size, 0, $pad_x, $ty, $fg, $font, $line );
			$ty += $line_h;
		}

		$ok = imagepng( $img, $path, 6 );
		imagedestroy( $img );
		return (bool) $ok;
	}

	/**
	 * Width in pixels of a text.
	 */
	private static function text_width( $text, $font, $size ) {
		$box = imagettfbbox( $size, 0, $font, $text );
		return $box ? abs( $box[2] - $box[0] ) : 0;
	}

	/**
	 * Shortens a one-line text with an ellipsis so it fits.
	 */
	private static function fit_single_line( $text, $font, $size, $max_w ) {
		$text = str_replace( "\n", ' ', $text );
		if ( self::text_width( $text, $font, $size ) <= $max_w ) {
			return $text;
		}
		while ( mb_strlen( $text ) > 1 && self::text_width( $text . '…', $font, $size ) > $max_w ) {
			$text = mb_substr( $text, 0, -1 );
		}
		return rtrim( $text ) . '…';
	}

	/**
	 * Word-wraps a text (explicit line breaks are kept, over-long words are split).
	 *
	 * @return string[]
	 */
	private static function wrap( $text, $font, $size, $max_w ) {
		$out = array();
		foreach ( explode( "\n", $text ) as $paragraph ) {
			$line = '';
			foreach ( preg_split( '/\s+/u', $paragraph, -1, PREG_SPLIT_NO_EMPTY ) as $word ) {
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( self::text_width( $try, $font, $size ) <= $max_w ) {
					$line = $try;
					continue;
				}
				if ( '' !== $line ) {
					$out[] = $line;
				}
				// Split a single word that is wider than the line.
				while ( self::text_width( $word, $font, $size ) > $max_w && mb_strlen( $word ) > 1 ) {
					$cut = mb_strlen( $word ) - 1;
					while ( $cut > 1 && self::text_width( mb_substr( $word, 0, $cut ), $font, $size ) > $max_w ) {
						--$cut;
					}
					$out[] = mb_substr( $word, 0, $cut );
					$word  = mb_substr( $word, $cut );
				}
				$line = $word;
			}
			$out[] = $line;
		}
		return $out;
	}
}
