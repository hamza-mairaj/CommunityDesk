<?php
/**
 * Stored options and fixed labels.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes every plugin option and sanitizes what is saved.
 */
class Settings {

	/**
	 * Default general settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'brand_name'         => get_bloginfo( 'name' ),
			'from_name'          => get_bloginfo( 'name' ),
			'from_email'         => get_option( 'admin_email' ),
			'portal_page'        => 0,
			'notify_agents'      => 1,
			'default_team'       => 't1',
			// Priority of new tickets keyed by user role.
			'role_priorities'    => array(),
			'per_page'           => 25,
			'max_upload_mb'      => 5,
			'portal_uploads'     => 1,
			'portal_file_types'  => '',
			'portal_max_files'   => 10,
			'portal_max_mb'      => 5,
			'delete_data'        => 0,
			// White label.
			'product_name'       => '',
			'menu_label'         => '',
			'menu_icon'          => '',
			'logo_id'            => 0,
			'accent_color'       => '',
			'portal_logo'        => 0,
			'email_footer'       => '',
			'plugin_name'        => '',
			'plugin_description' => '',
			'hide_author'        => 0,
		);
	}

	/**
	 * Store defaults for every option that does not exist yet.
	 */
	public static function install_defaults() {
		add_option( 'cdesk_settings', self::defaults() );
		add_option(
			'cdesk_views',
			array(
				array(
					'id'      => 'v1',
					'name'    => __( 'My tickets in last 7 days', 'communitydesk' ),
					'filters' => array(
						array(
							'field' => 'agent',
							'value' => 'me',
						),
						array(
							'field' => 'created',
							'value' => '7',
						),
					),
				),
			)
		);
		add_option(
			'cdesk_canned',
			array(
				array(
					'id'    => 'c1',
					'title' => __( 'Ask for more details', 'communitydesk' ),
					'body'  => __( '<p>Hi {requester_name},</p><p>Thanks for reaching out. Could you share a few more details so we can look into this? A screenshot or the exact steps to reproduce the issue would help a lot.</p>', 'communitydesk' ),
				),
			)
		);
		add_option(
			'cdesk_teams',
			array(
				array(
					'id'      => 't1',
					'name'    => __( 'Support', 'communitydesk' ),
					'email'   => get_option( 'admin_email' ),
					'members' => array(),
				),
			)
		);
		add_option( 'cdesk_custom_fields', array() );
		add_option( 'cdesk_email_templates', array() );
	}

	/* ---------------------------------------------------------------- */
	/* Getters                                                          */
	/* ---------------------------------------------------------------- */

	/**
	 * General settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		/**
		 * Filters the general settings after they are read. Useful to force values, for example
		 * a fixed brand for every site of a network.
		 *
		 * @param array $settings Settings.
		 */
		return apply_filters( 'communitydesk_settings', wp_parse_args( (array) get_option( 'cdesk_settings', array() ), self::defaults() ) );
	}

	/**
	 * Save general settings.
	 *
	 * @param array $settings Settings.
	 */
	public static function update( $settings ) {
		update_option( 'cdesk_settings', $settings );
	}

	/**
	 * Teams.
	 *
	 * @return array
	 */
	public static function teams() {
		return self::list_option( 'cdesk_teams' );
	}

	/**
	 * Find a team by id.
	 *
	 * @param string $id Team id.
	 * @return array|null
	 */
	public static function team( $id ) {
		foreach ( self::teams() as $team ) {
			if ( $team['id'] === $id ) {
				return $team;
			}
		}
		return null;
	}

	/**
	 * Saved ticket views.
	 *
	 * @return array
	 */
	public static function views() {
		return self::list_option( 'cdesk_views' );
	}

	/**
	 * Canned replies.
	 *
	 * @return array
	 */
	public static function canned() {
		return self::list_option( 'cdesk_canned' );
	}

	/**
	 * Custom field definitions.
	 *
	 * @return array
	 */
	public static function custom_fields() {
		return self::list_option( 'cdesk_custom_fields' );
	}

	/**
	 * Read an option that holds a list.
	 *
	 * @param string $name Option name.
	 * @return array
	 */
	private static function list_option( $name ) {
		$value = get_option( $name, array() );
		return is_array( $value ) ? array_values( $value ) : array();
	}

	/* ---------------------------------------------------------------- */
	/* Labels                                                           */
	/* ---------------------------------------------------------------- */

	/**
	 * Ticket statuses.
	 *
	 * @return array
	 */
	public static function statuses() {
		/**
		 * Filters ticket statuses. Rename labels or add statuses. Added statuses count as active,
		 * only solved and closed count as resolved.
		 *
		 * @param array $statuses Labels keyed by status.
		 */
		return apply_filters( 'communitydesk_statuses', array(
			'open'    => __( 'Open', 'communitydesk' ),
			'pending' => __( 'Pending', 'communitydesk' ),
			'on_hold' => __( 'On hold', 'communitydesk' ),
			'solved'  => __( 'Solved', 'communitydesk' ),
			'closed'  => __( 'Closed', 'communitydesk' ),
		) );
	}

	/**
	 * Ticket priorities.
	 *
	 * @return array
	 */
	public static function priorities() {
		/**
		 * Filters ticket priorities, from lowest to highest.
		 *
		 * @param array $priorities Labels keyed by priority.
		 */
		return apply_filters( 'communitydesk_priorities', array(
			'low'    => __( 'Low', 'communitydesk' ),
			'medium' => __( 'Medium', 'communitydesk' ),
			'high'   => __( 'High', 'communitydesk' ),
			'urgent' => __( 'Urgent', 'communitydesk' ),
		) );
	}

	/**
	 * WordPress user roles.
	 *
	 * @return array Translated names keyed by role.
	 */
	public static function roles() {
		return array_map( 'translate_user_role', wp_roles()->get_names() );
	}

	/**
	 * Ticket sources.
	 *
	 * @return array
	 */
	public static function sources() {
		/**
		 * Filters ticket sources. Register a source before creating tickets with it,
		 * for example from an integration.
		 *
		 * @param array $sources Labels keyed by source.
		 */
		return apply_filters( 'communitydesk_sources', array(
			'portal' => __( 'Support portal', 'communitydesk' ),
			'admin'  => __( 'Created by agent', 'communitydesk' ),
			'email'  => __( 'Email', 'communitydesk' ),
		) );
	}

	/**
	 * Folders. Inbox holds every ticket not moved elsewhere.
	 *
	 * @return array
	 */
	public static function folders() {
		return array(
			'inbox'   => __( 'Inbox', 'communitydesk' ),
			'archive' => __( 'Archive', 'communitydesk' ),
			'spam'    => __( 'Spam', 'communitydesk' ),
			'trash'   => __( 'Trash', 'communitydesk' ),
		);
	}

	/* ---------------------------------------------------------------- */
	/* Sanitizers used when saving from the admin screens               */
	/* ---------------------------------------------------------------- */

	/**
	 * Sanitize general settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$current     = self::get();
		$input       = (array) $input;
		$can_plugins = current_user_can( 'activate_plugins' );
		return array(
			'brand_name'         => sanitize_text_field( $input['brand_name'] ?? $current['brand_name'] ),
			'from_name'          => sanitize_text_field( $input['from_name'] ?? $current['from_name'] ),
			'from_email'         => is_email( $input['from_email'] ?? '' ) ? sanitize_email( $input['from_email'] ) : $current['from_email'],
			'portal_page'        => absint( $input['portal_page'] ?? $current['portal_page'] ),
			'notify_agents'      => empty( $input['notify_agents'] ) ? 0 : 1,
			'default_team'       => sanitize_key( $input['default_team'] ?? $current['default_team'] ),
			'role_priorities'    => self::sanitize_role_priorities( $input['role_priorities'] ?? $current['role_priorities'] ),
			'per_page'           => min( 100, max( 5, absint( $input['per_page'] ?? 25 ) ) ),
			'max_upload_mb'      => min( 50, max( 1, absint( $input['max_upload_mb'] ?? 5 ) ) ),
			'portal_uploads'     => empty( $input['portal_uploads'] ) ? 0 : 1,
			'portal_file_types'  => Uploads::sanitize_types( $input['portal_file_types'] ?? $current['portal_file_types'] ),
			'portal_max_files'   => min( 10, max( 1, absint( $input['portal_max_files'] ?? 10 ) ) ),
			'portal_max_mb'      => min( 50, max( 1, absint( $input['portal_max_mb'] ?? 5 ) ) ),
			'delete_data'        => empty( $input['delete_data'] ) ? 0 : 1,
			'product_name'       => sanitize_text_field( $input['product_name'] ?? $current['product_name'] ),
			'menu_label'         => sanitize_text_field( $input['menu_label'] ?? $current['menu_label'] ),
			'menu_icon'          => self::sanitize_icon( $input['menu_icon'] ?? $current['menu_icon'] ),
			'logo_id'            => absint( $input['logo_id'] ?? $current['logo_id'] ),
			'accent_color'       => (string) sanitize_hex_color( $input['accent_color'] ?? $current['accent_color'] ),
			'portal_logo'        => empty( $input['portal_logo'] ) ? 0 : 1,
			'email_footer'       => sanitize_textarea_field( $input['email_footer'] ?? $current['email_footer'] ),
			// Only users who manage plugins may change how this plugin appears in the plugins list.
			'plugin_name'        => $can_plugins ? sanitize_text_field( $input['plugin_name'] ?? $current['plugin_name'] ) : $current['plugin_name'],
			'plugin_description' => $can_plugins ? sanitize_text_field( $input['plugin_description'] ?? $current['plugin_description'] ) : $current['plugin_description'],
			'hide_author'        => $can_plugins ? ( empty( $input['hide_author'] ) ? 0 : 1 ) : $current['hide_author'],
		);
	}

	/**
	 * Keep existing roles with a known priority.
	 *
	 * @param array $rules Priorities keyed by role.
	 * @return array
	 */
	private static function sanitize_role_priorities( $rules ) {
		return array_filter(
			array_intersect_key( (array) $rules, self::roles() ),
			function ( $priority ) {
				return is_string( $priority ) && isset( self::priorities()[ $priority ] );
			}
		);
	}

	/**
	 * A menu icon is a dashicon class or an image URL.
	 *
	 * @param string $icon Raw value.
	 * @return string
	 */
	private static function sanitize_icon( $icon ) {
		$icon = trim( (string) $icon );
		if ( 0 === strpos( $icon, 'dashicons-' ) ) {
			return sanitize_html_class( $icon );
		}
		return esc_url_raw( $icon );
	}

	/**
	 * Sanitize the team list.
	 *
	 * @param array $teams Raw input.
	 * @return array
	 */
	public static function sanitize_teams( $teams ) {
		$out = array();
		foreach ( (array) $teams as $team ) {
			$name = sanitize_text_field( $team['name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$out[] = array(
				'id'      => self::sanitize_id( $team['id'] ?? '', 't' ),
				'name'    => $name,
				'email'   => sanitize_email( $team['email'] ?? '' ),
				'members' => array_values( array_filter( array_map( 'absint', (array) ( $team['members'] ?? array() ) ) ) ),
			);
		}
		return $out;
	}

	/**
	 * Sanitize saved views.
	 *
	 * @param array $views Raw input.
	 * @return array
	 */
	public static function sanitize_views( $views ) {
		$out = array();
		foreach ( (array) $views as $view ) {
			$name = sanitize_text_field( $view['name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$base  = sanitize_text_field( $view['base'] ?? '' );
			$out[] = array(
				'id'      => self::sanitize_id( $view['id'] ?? '', 'v' ),
				'name'    => $name,
				// The sidebar item the view was saved from. Never another saved view.
				'base'    => preg_match( '/^(handle|mine|status:.+|folder:.+)$/', $base ) ? $base : 'all',
				'order'   => in_array( $view['order'] ?? '', Ticket_Query::ORDERS, true ) ? $view['order'] : 'desc',
				'filters' => self::sanitize_filters( $view['filters'] ?? array() ),
			);
		}
		return $out;
	}

	/**
	 * Sanitize a filter list.
	 *
	 * @param array $filters Raw filters.
	 * @return array
	 */
	public static function sanitize_filters( $filters ) {
		$out = array();
		foreach ( (array) $filters as $filter ) {
			$field = sanitize_key( $filter['field'] ?? '' );
			if ( in_array( $field, Ticket_Query::FILTER_FIELDS, true ) ) {
				$out[] = array(
					'field' => $field,
					'value' => sanitize_text_field( (string) ( $filter['value'] ?? '' ) ),
				);
			}
		}
		return $out;
	}

	/**
	 * Sanitize canned replies.
	 *
	 * @param array $items Raw input.
	 * @return array
	 */
	public static function sanitize_canned( $items ) {
		$out = array();
		foreach ( (array) $items as $item ) {
			$title = sanitize_text_field( $item['title'] ?? '' );
			if ( '' === $title ) {
				continue;
			}
			$out[] = array(
				'id'    => self::sanitize_id( $item['id'] ?? '', 'c' ),
				'title' => $title,
				'body'  => wp_kses_post( $item['body'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * Sanitize custom field definitions.
	 *
	 * @param array $fields Raw input.
	 * @return array
	 */
	public static function sanitize_custom_fields( $fields ) {
		$out  = array();
		$keys = array();
		foreach ( (array) $fields as $field ) {
			$label = sanitize_text_field( $field['label'] ?? '' );
			if ( '' === $label ) {
				continue;
			}
			$key = sanitize_key( $field['key'] ?? '' );
			$key = $key ? $key : sanitize_key( str_replace( ' ', '_', $label ) );
			if ( isset( $keys[ $key ] ) ) {
				$key .= '_' . count( $keys );
			}
			$keys[ $key ] = true;
			$type         = in_array( $field['type'] ?? '', array( 'text', 'textarea', 'select', 'url' ), true ) ? $field['type'] : 'text';
			$options      = array_values( array_filter( array_map( 'sanitize_text_field', (array) ( $field['options'] ?? array() ) ), 'strlen' ) );
			$out[]        = array(
				'key'      => $key,
				'label'    => $label,
				'type'     => $type,
				'options'  => $options,
				'on_form'  => empty( $field['on_form'] ) ? 0 : 1,
				'required' => empty( $field['required'] ) ? 0 : 1,
			);
		}
		return $out;
	}

	/**
	 * Keep an existing short id or create a new one.
	 *
	 * @param string $id     Id.
	 * @param string $prefix Prefix letter.
	 * @return string
	 */
	private static function sanitize_id( $id, $prefix ) {
		$id = sanitize_key( $id );
		return $id ? $id : $prefix . strtolower( wp_generate_password( 8, false ) );
	}
}
