<?php
/**
 * Small shared helpers.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Stateless helper methods.
 */
class Util {

	/**
	 * Current UTC time in MySQL format.
	 *
	 * @return string
	 */
	public static function now() {
		return current_time( 'mysql', true );
	}

	/**
	 * UTC MySQL datetime to ISO 8601.
	 *
	 * @param string $mysql Datetime.
	 * @return string|null
	 */
	public static function iso( $mysql ) {
		if ( ! $mysql || '0000-00-00 00:00:00' === $mysql ) {
			return null;
		}
		return str_replace( ' ', 'T', $mysql ) . 'Z';
	}

	/**
	 * Up to two initials from a name.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function initials( $name ) {
		$parts = preg_split( '/\s+/', trim( (string) $name ) );
		$out   = '';
		foreach ( array_slice( $parts, 0, 2 ) as $part ) {
			$out .= mb_substr( $part, 0, 1 );
		}
		return strtoupper( '' !== $out ? $out : '?' );
	}

	/**
	 * A stable avatar color for a seed string.
	 *
	 * @param string $seed Seed.
	 * @return string
	 */
	public static function color( $seed ) {
		$colors = array( '#3b82f6', '#ef4444', '#10b981', '#8b5cf6', '#f97316', '#0ea5e9', '#d946ef', '#14b8a6', '#ca8a04', '#6366f1' );
		return $colors[ absint( crc32( strtolower( (string) $seed ) ) ) % count( $colors ) ];
	}

	/**
	 * Pack a list as ",a,b," so single items can be matched with LIKE.
	 *
	 * @param array $items Items.
	 * @return string
	 */
	public static function pack_list( $items ) {
		$items = array_map( 'strval', (array) $items );
		$items = array_map( 'trim', str_replace( ',', ' ', $items ) );
		$items = array_values( array_unique( array_filter( $items, 'strlen' ) ) );
		return $items ? ',' . implode( ',', $items ) . ',' : '';
	}

	/**
	 * Reverse of pack_list().
	 *
	 * @param string $packed Packed list.
	 * @return array
	 */
	public static function unpack_list( $packed ) {
		return array_values( array_filter( explode( ',', (string) $packed ), 'strlen' ) );
	}

	/**
	 * Allowed HTML for agent written messages.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function clean_html( $html ) {
		return wp_kses_post( (string) $html );
	}

	/**
	 * Turn customer plain text into safe paragraphs.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function text_to_html( $text ) {
		return wpautop( make_clickable( esc_html( sanitize_textarea_field( (string) $text ) ) ) );
	}

	/**
	 * Visitor IP hash, used only for rate limiting. An IPv6 connection owns a whole /64 network,
	 * so all its addresses count as one visitor.
	 *
	 * @return string
	 */
	public static function visitor_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$bin = filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? inet_pton( $ip ) : '';
		if ( $bin && 0 !== strpos( $bin, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
			$ip = bin2hex( substr( $bin, 0, 8 ) );
		}
		return md5( $ip . wp_salt( 'nonce' ) );
	}
}
