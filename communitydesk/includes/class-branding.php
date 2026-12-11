<?php
/**
 * White label branding.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Applies the branding settings: product name, menu, logo, accent color and plugin name.
 */
class Branding {

	const DEFAULT_ACCENT = '#2563eb';

	/**
	 * Hook into WordPress.
	 */
	public function register() {
		add_filter( 'all_plugins', array( $this, 'plugin_list_name' ) );
	}

	/**
	 * Product name shown in the admin app.
	 *
	 * @return string
	 */
	public static function product_name() {
		$name = Settings::get()['product_name'];
		return '' !== $name ? $name : __( 'Help desk', 'communitydesk' );
	}

	/**
	 * Admin menu label.
	 *
	 * @return string
	 */
	public static function menu_label() {
		$label = Settings::get()['menu_label'];
		return '' !== $label ? $label : __( 'Tickets', 'communitydesk' );
	}

	/**
	 * Admin menu icon, a dashicon class or an image URL.
	 *
	 * @return string
	 */
	public static function menu_icon() {
		$icon = Settings::get()['menu_icon'];
		return '' !== $icon ? $icon : 'dashicons-tickets-alt';
	}

	/**
	 * Accent color as a hex value.
	 *
	 * @return string
	 */
	public static function accent() {
		$color = sanitize_hex_color( Settings::get()['accent_color'] );
		return $color ? $color : self::DEFAULT_ACCENT;
	}

	/**
	 * Logo URL, empty when no logo is set.
	 *
	 * @return string
	 */
	public static function logo_url() {
		$id  = absint( Settings::get()['logo_id'] );
		$url = $id ? wp_get_attachment_image_url( $id, 'medium' ) : '';

		/**
		 * Filters the logo used in the admin app, the support portal and emails.
		 *
		 * @param string $url Logo URL, empty for none.
		 */
		return (string) apply_filters( 'communitydesk_logo_url', $url ? $url : '' );
	}

	/**
	 * CSS that applies the accent color. Light tints are derived from it in the stylesheets.
	 *
	 * @param string $selector Element holding the CSS variables.
	 * @param string $variable Accent variable name.
	 * @return string
	 */
	public static function accent_css( $selector, $variable ) {
		$accent = self::accent();
		return self::DEFAULT_ACCENT === $accent ? '' : $selector . '{' . $variable . ':' . $accent . ';}';
	}

	/**
	 * Rename the plugin in the plugins list.
	 *
	 * @param array $plugins Installed plugins.
	 * @return array
	 */
	public function plugin_list_name( $plugins ) {
		$settings = Settings::get();
		$file     = plugin_basename( CDESK_FILE );
		if ( '' === $settings['plugin_name'] || ! isset( $plugins[ $file ] ) ) {
			return $plugins;
		}
		$plugins[ $file ]['Name']  = $settings['plugin_name'];
		$plugins[ $file ]['Title'] = $settings['plugin_name'];
		if ( '' !== $settings['plugin_description'] ) {
			$plugins[ $file ]['Description'] = $settings['plugin_description'];
		}
		if ( $settings['hide_author'] ) {
			$plugins[ $file ]['Author']     = '';
			$plugins[ $file ]['AuthorName'] = '';
			$plugins[ $file ]['AuthorURI']  = '';
			$plugins[ $file ]['PluginURI']  = '';
		}
		return $plugins;
	}
}
