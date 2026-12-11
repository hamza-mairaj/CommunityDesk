<?php
/**
 * Admin screen.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the menu page and loads the admin app.
 */
class Admin {

	const PAGE = 'communitydesk';

	/**
	 * Page hook suffix.
	 *
	 * @var string
	 */
	private $hook = '';

	/**
	 * Hook into WordPress.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CDESK_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Add the menu page.
	 */
	public function menu() {
		$this->hook = add_menu_page(
			Branding::product_name(),
			Branding::menu_label(),
			Team::CAP_AGENT,
			self::PAGE,
			array( $this, 'render' ),
			Branding::menu_icon(),
			26
		);
	}

	/**
	 * Load the app on our page only.
	 *
	 * @param string $hook Current page hook.
	 */
	public function assets( $hook ) {
		if ( $hook !== $this->hook ) {
			return;
		}
		wp_enqueue_style( 'cdesk-admin', CDESK_URL . 'assets/css/admin.css', array(), CDESK_VERSION );
		wp_add_inline_style( 'cdesk-admin', Branding::accent_css( '.cdesk', '--accent' ) );
		if ( current_user_can( Team::CAP_ADMIN ) ) {
			wp_enqueue_media();
		}
		wp_enqueue_script( 'cdesk-admin', CDESK_URL . 'assets/js/admin.js', array( 'wp-i18n', 'wp-hooks' ), CDESK_VERSION, true );
		wp_set_script_translations( 'cdesk-admin', 'communitydesk' );
		wp_localize_script(
			'cdesk-admin',
			'cdeskConfig',
			array(
				'root'  => esc_url_raw( rest_url( 'communitydesk/v1' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
			)
		);

		/**
		 * Fires after the admin app assets are enqueued. Enqueue add-on scripts here with
		 * cdesk-admin as a dependency, then use the JavaScript hooks.
		 */
		do_action( 'communitydesk_admin_enqueue_scripts' );
	}

	/**
	 * App container.
	 */
	public function render() {
		if ( ! current_user_can( Team::CAP_AGENT ) ) {
			wp_die( esc_html__( 'You do not have access to the help desk.', 'communitydesk' ) );
		}
		echo '<div id="cdesk-app" class="cdesk"><div class="cdesk-loading">' . esc_html__( 'Loading', 'communitydesk' ) . '</div></div>';
	}

	/**
	 * Link to the app from the plugins list.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html( Branding::product_name() ) . '</a>' );
		return $links;
	}
}
