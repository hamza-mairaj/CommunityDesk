<?php
/**
 * Reads raw emails.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a raw email into its sender, subject, text and files.
 */
class Mail_Parser {

	const MAX_DEPTH = 10;
	const MAX_PARTS = 100;
	const MAX_TEXT  = 50000;

	/**
	 * Parts read so far.
	 *
	 * @var int
	 */
	private $count = 0;

	/**
	 * Texts found, plain and html.
	 *
	 * @var array
	 */
	private $texts = array(
		'plain' => array(),
		'html'  => array(),
	);

	/**
	 * Files found.
	 *
	 * @var array
	 */
	private $files = array();

	/**
	 * Read an email.
	 *
	 * @param string $raw Raw email.
	 * @return array headers (lists keyed by lowercase name), from_email, from_name, subject, text, html and files.
	 */
	public static function parse( $raw ) {
		$parser = new self();
		list( $headers, $body ) = self::split( (string) $raw );
		$parser->part( $headers, $body, 0 );

		$from  = $headers['from'][0] ?? '';
		$email = preg_match( '/<([^<>\s]+@[^<>\s]+)>/', $from, $m ) ? $m[1] : ( preg_match( '/[^\s<>",;]+@[^\s<>",;]+/', $from, $m ) ? $m[0] : '' );
		$name  = false !== strpos( $from, '<' ) ? trim( self::decode_header( strstr( $from, '<', true ) ), " \t\"'" ) : '';
		$html  = implode( "\n", $parser->texts['html'] );
		$text  = trim( implode( "\n", $parser->texts['plain'] ) );

		return array(
			'headers'    => $headers,
			'from_email' => sanitize_email( $email ),
			'from_name'  => sanitize_text_field( $name ),
			'subject'    => sanitize_text_field( self::decode_header( $headers['subject'][0] ?? '' ) ),
			'text'       => mb_substr( '' !== $text ? $text : self::html_to_text( $html ), 0, self::MAX_TEXT ),
			'html'       => $html,
			'files'      => $parser->files,
		);
	}

	/**
	 * Separate a new reply from the older conversation below it.
	 *
	 * @param string $text Text of an email.
	 * @return array The reply, and the quoted rest.
	 */
	public static function split_reply( $text ) {
		$lines = explode( "\n", $text );
		$cut   = null;
		foreach ( $lines as $i => $line ) {
			$plain = trim( ltrim( trim( $line ), '> ' ) );
			$next  = trim( $lines[ $i + 1 ] ?? '' );
			if (
				preg_match( '/^##\s.+\s##$/u', $plain ) // Our own line, see Emails::reply_line().
				|| preg_match( '/^-{2,}\s?(Original Message|Original-Nachricht|Ursprüngliche Nachricht|Message d\'origine|Mensaje original)\s?-{2,}$/iu', $plain )
				|| ( preg_match( '/^\*?From:\*?\s.+/', $plain ) && preg_match( '/^\*?(Sent|Date|To):/', ltrim( $next, '> ' ) ) )
				|| ( 0 === strpos( ltrim( $line ), '>' ) )
			) {
				$cut = $i;
				break;
			}
		}
		if ( null === $cut ) {
			return array( trim( $text ), '' );
		}
		// People also answer between or below the quoted lines. Then nothing can be left out.
		if ( 0 === strpos( ltrim( $lines[ $cut ] ), '>' ) ) {
			foreach ( array_slice( $lines, $cut ) as $line ) {
				if ( '' !== trim( $line ) && 0 !== strpos( ltrim( $line ), '>' ) ) {
					return array( trim( $text ), '' );
				}
			}
		}
		// The line above the quote, such as "On Monday, Support wrote:", can be broken in two.
		$start = $cut;
		while ( $start > 0 && ( '' === trim( $lines[ $start - 1 ] ) || preg_match( '/^[_-]{5,}$/', trim( $lines[ $start - 1 ] ) ) ) ) {
			--$start;
		}
		for ( $back = 1; $back <= 3 && $start - $back >= 0; $back++ ) {
			$intro = trim( implode( ' ', array_map( 'trim', array_slice( $lines, $start - $back, $back ) ) ) );
			if ( '' === trim( $lines[ $start - $back ] ) || ':' !== substr( $intro, -1 ) ) {
				break;
			}
			// Broken inside or right before the address, the line above belongs to it.
			if ( '<' === $intro[0] || substr_count( $intro, '>' ) > substr_count( $intro, '<' ) ) {
				continue;
			}
			if ( preg_match( '/@|\d{1,2}[:.]\d{2}|\d{4}/', $intro ) ) {
				$start -= $back;
				break;
			}
		}
		$reply = trim( implode( "\n", array_slice( $lines, 0, $start ) ) );
		return '' === $reply ? array( '', trim( $text ) ) : array( $reply, trim( implode( "\n", array_slice( $lines, $start ) ) ) );
	}

	/**
	 * Read one part and the parts inside it.
	 *
	 * @param array  $headers Headers.
	 * @param string $body    Body.
	 * @param int    $depth   Nesting level.
	 */
	private function part( $headers, $body, $depth ) {
		if ( $depth > self::MAX_DEPTH || ++$this->count > self::MAX_PARTS ) {
			return;
		}
		list( $type, $params ) = self::parameters( $headers['content-type'][0] ?? 'text/plain' );
		$type                  = strtolower( $type );

		if ( 0 === strpos( $type, 'multipart/' ) ) {
			if ( empty( $params['boundary'] ) ) {
				return;
			}
			$pieces = preg_split( '/^--' . preg_quote( $params['boundary'], '/' ) . '(--)?[ \t]*\r?$\n?/m', $body );
			// Text before the first and after the last boundary is not part of the message.
			foreach ( array_slice( (array) $pieces, 1 ) as $piece ) {
				if ( '' !== trim( $piece ) ) {
					list( $sub_headers, $sub_body ) = self::split( $piece );
					$this->part( $sub_headers, $sub_body, $depth + 1 );
				}
			}
			return;
		}

		$encoding = strtolower( trim( $headers['content-transfer-encoding'][0] ?? '' ) );
		if ( 'base64' === $encoding ) {
			$body = (string) base64_decode( $body ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Email encoding.
		} elseif ( 'quoted-printable' === $encoding ) {
			$body = quoted_printable_decode( $body );
		}

		list( $disposition, $file ) = self::parameters( $headers['content-disposition'][0] ?? '' );
		$name                       = self::decode_header( $file['filename'] ?? $params['name'] ?? '' );
		$is_text                    = in_array( $type, array( 'text/plain', 'text/html' ), true );
		if ( $is_text && 'attachment' !== strtolower( $disposition ) && '' === $name ) {
			$text = self::to_utf8( $body, $params['charset'] ?? '' );
			if ( 'text/plain' === $type ) {
				$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
				if ( 'flowed' === strtolower( $params['format'] ?? '' ) ) {
					// A space at the end means the line goes on. "-- " starts a signature.
					$text = preg_replace( '/(?<!^--)(?<!\n--) \n(?!>)/', ' ', $text );
				}
				$this->texts['plain'][] = $text;
			} else {
				$this->texts['html'][] = $text;
			}
			return;
		}
		if ( '' !== $body && '' !== $name ) {
			$this->files[] = array(
				'name'    => $name,
				'content' => $body,
				// Images placed in the text, often a logo of the signature.
				'inline'  => isset( $headers['content-id'] ) && 'attachment' !== strtolower( $disposition ),
			);
		}
	}

	/**
	 * Split headers and body.
	 *
	 * @param string $raw Raw part.
	 * @return array Headers as lists keyed by lowercase name, and the body.
	 */
	private static function split( $raw ) {
		$raw     = preg_match( '/^\r?\n/', $raw ) ? "\n" . $raw : $raw;
		$pieces  = preg_split( '/\r?\n\r?\n/', $raw, 2 );
		$headers = array();
		// A header can go on in the next line, which then starts with a space.
		foreach ( preg_split( '/\r?\n/', preg_replace( '/\r?\n[ \t]+/', ' ', $pieces[0] ) ) as $line ) {
			$pair = explode( ':', $line, 2 );
			if ( 2 === count( $pair ) ) {
				$headers[ strtolower( trim( $pair[0] ) ) ][] = trim( $pair[1] );
			}
		}
		return array( $headers, $pieces[1] ?? '' );
	}

	/**
	 * Split a header such as "text/plain; charset=utf-8".
	 *
	 * @param string $value Header.
	 * @return array The value, and its parameters.
	 */
	private static function parameters( $value ) {
		$params = array();
		$parts  = array();
		preg_match_all( '/;\s*([^=;\s]+)\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^;]*))/', $value, $found, PREG_SET_ORDER );
		foreach ( $found as $m ) {
			$key  = strtolower( $m[1] );
			$text = isset( $m[3] ) ? trim( $m[3] ) : stripslashes( $m[2] );
			// Long or international names come as filename*0*=utf-8''..., filename*1*=...
			if ( preg_match( '/^([^*]+)\*(\d+)?\*?$/', $key, $k ) ) {
				$parts[ $k[1] ][ (int) ( $k[2] ?? 0 ) ] = array( $text, '*' === substr( $key, -1 ) );
			} else {
				$params[ $key ] = $text;
			}
		}
		foreach ( $parts as $key => $list ) {
			ksort( $list );
			$charset = '';
			$joined  = '';
			foreach ( $list as $i => $piece ) {
				list( $text, $encoded ) = $piece;
				if ( $encoded ) {
					if ( 0 === $i && preg_match( "/^([^']*)'[^']*'(.*)$/s", $text, $m ) ) {
						$charset = $m[1];
						$text    = $m[2];
					}
					$text = rawurldecode( $text );
				}
				$joined .= $text;
			}
			$params[ $key ] = self::to_utf8( $joined, $charset );
		}
		return array( trim( strtok( $value, ';' ) ), $params );
	}

	/**
	 * Decode a header with encoded words such as =?utf-8?q?Caf=C3=A9?=.
	 *
	 * @param string $value Header.
	 * @return string
	 */
	private static function decode_header( $value ) {
		// Spaces between two encoded words do not count.
		$value = preg_replace( '/(\?=)\s+(=\?)/', '$1$2', (string) $value );
		$value = preg_replace_callback(
			'/=\?([^?*]+)(?:\*[^?]*)?\?([bq])\?([^?]*)\?=/i',
			function ( $m ) {
				$text = 'b' === strtolower( $m[2] ) ? base64_decode( $m[3] ) : quoted_printable_decode( str_replace( '_', ' ', $m[3] ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Email encoding.
				return self::to_utf8( $text, $m[1] );
			},
			$value
		);
		return self::to_utf8( $value, '' );
	}

	/**
	 * Convert text to UTF-8.
	 *
	 * @param string $text    Text.
	 * @param string $charset Its character set.
	 * @return string
	 */
	private static function to_utf8( $text, $charset ) {
		$charset = strtolower( trim( $charset ) );
		if ( 1 === preg_match( '//u', $text ) && in_array( $charset, array( '', 'utf-8', 'utf8', 'us-ascii' ), true ) ) {
			return $text;
		}
		if ( function_exists( 'iconv' ) ) {
			$out = @iconv( in_array( $charset, array( '', 'utf-8', 'utf8', 'us-ascii', 'iso-8859-1' ), true ) ? 'windows-1252' : $charset, 'UTF-8//IGNORE', $text ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Unknown sets are handled below.
			if ( is_string( $out ) && '' !== $out ) {
				return $out;
			}
		}
		return wp_check_invalid_utf8( $text, true );
	}

	/**
	 * Text of an HTML email. Quoted parts get a > in front, as in plain text emails.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function html_to_text( $html ) {
		if ( '' === trim( $html ) ) {
			return '';
		}
		$html = preg_replace( '#<(script|style|head|title)\b.*?</\1\s*>#is', '', $html );
		$html = preg_replace( '/\s+/u', ' ', $html );
		// Mark quotes with characters no email uses, then prefix the lines between them.
		$html = preg_replace( array( '#<blockquote\b[^>]*>#i', '#</blockquote\s*>#i' ), array( "\n\x01\n", "\n\x02\n" ), $html );
		$html = preg_replace( '#<li\b[^>]*>#i', "\n* ", $html );
		$html = preg_replace( '#<(br|hr)\b[^>]*>|</(p|div|h[1-6]|tr|ul|ol|table)\s*>#i', "\n", $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		$out  = array();
		$deep = 0;
		foreach ( explode( "\n", $text ) as $line ) {
			$line = trim( str_replace( "\xc2\xa0", ' ', $line ) );
			if ( "\x01" === $line ) {
				++$deep;
			} elseif ( "\x02" === $line ) {
				$deep = max( 0, $deep - 1 );
			} elseif ( '' !== $line || '' !== end( $out ) ) {
				$out[] = $deep && '' !== $line ? '> ' . $line : $line;
			}
		}
		return trim( implode( "\n", $out ) );
	}
}
