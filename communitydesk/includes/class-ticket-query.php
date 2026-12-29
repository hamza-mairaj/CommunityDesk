<?php
/**
 * Ticket listing, filters and counts.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Builds list queries from sidebar views, filters and search.
 * WHERE fragments are always built with $wpdb->prepare() or fixed strings.
 */
class Ticket_Query {

	const FILTER_FIELDS = array( 'agent', 'assignment', 'attachments', 'created', 'followers', 'language', 'last_activity', 'last_message', 'priority', 'rating', 'status', 'tag', 'team' );

	const ORDERS = array( 'desc', 'asc', 'priority' );

	/**
	 * Run a list query.
	 *
	 * @param array $args view, filters, search, page, per_page, order.
	 * @return array
	 */
	public static function run( $args ) {
		global $wpdb;
		$args = wp_parse_args(
			$args,
			array(
				'view'     => 'all',
				'filters'  => array(),
				'search'   => '',
				'page'     => 1,
				'per_page' => 25,
				'order'    => 'desc',
			)
		);

		/**
		 * Filters the arguments of the admin ticket list query.
		 *
		 * @param array $args view, filters, search, page, per_page, order.
		 */
		$args     = apply_filters( 'communitydesk_ticket_query_args', $args );
		$table    = Tickets::table();
		$where    = array_merge( self::view_where( $args['view'] ), self::filter_where( $args['filters'] ) );
		$search   = trim( (string) $args['search'] );
		$messages = Tickets::messages_table();

		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = $wpdb->prepare(
				"(t.subject LIKE %s OR t.requester_name LIKE %s OR t.requester_email LIKE %s OR t.ticket_key LIKE %s OR EXISTS (SELECT 1 FROM $messages m WHERE m.ticket_id = t.id AND m.type IN ('customer','agent','note') AND m.body LIKE %s))",
				$like,
				$like,
				$like,
				$like,
				$like
			);
		}

		/**
		 * Filters the SQL conditions of the ticket list. The tickets table is aliased as t.
		 * Every value you add must go through $wpdb->prepare().
		 *
		 * @param string[] $where Conditions joined with AND.
		 * @param array    $args  Query arguments.
		 */
		$where     = (array) apply_filters( 'communitydesk_ticket_query_where', $where, $args );
		$sql_where = $where ? 'WHERE ' . implode( ' AND ', $where ) : '';
		$per_page  = max( 1, min( 100, absint( $args['per_page'] ) ) );
		$page      = max( 1, absint( $args['page'] ) );
		$offset    = ( $page - 1 ) * $per_page;
		$dir       = 'asc' === $args['order'] ? 'ASC' : 'DESC';
		$order     = "t.last_message_at $dir, t.id $dir";
		if ( 'priority' === $args['order'] ) {
			$keys  = array_map( 'strval', array_keys( Settings::priorities() ) );
			$order = $wpdb->prepare( 'FIELD(t.priority, ' . implode( ', ', array_fill( 0, count( $keys ), '%s' ) ) . ') DESC, ', $keys ) . $order;
		}

		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table t $sql_where" );
		$rows  = $wpdb->get_results( "SELECT t.* FROM $table t $sql_where ORDER BY $order LIMIT " . (int) $offset . ', ' . (int) $per_page );

		// Ids of the whole result so the ticket screen can step to the previous and next ticket.
		$ids = array_map( 'intval', $wpdb->get_col( "SELECT t.id FROM $table t $sql_where ORDER BY $order LIMIT 1000" ) );

		return array(
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
			'tickets'  => array_map( array( Tickets::class, 'format' ), $rows ),
			'ids'      => $ids,
		);
	}

	/**
	 * Count of every sidebar view.
	 *
	 * @return array
	 */
	public static function counts() {
		$views = array( 'all', 'handle', 'mine' );
		foreach ( array_keys( Settings::statuses() ) as $status ) {
			$views[] = 'status:' . $status;
		}
		foreach ( array_keys( Settings::folders() ) as $folder ) {
			if ( 'inbox' !== $folder ) {
				$views[] = 'folder:' . $folder;
			}
		}
		foreach ( Settings::views() as $view ) {
			$views[] = 'view:' . $view['id'];
		}
		$out = array();
		foreach ( $views as $view ) {
			$out[ $view ] = self::count( $view );
		}
		return $out;
	}

	/**
	 * Count one view.
	 *
	 * @param string $view View.
	 * @return int
	 */
	private static function count( $view ) {
		global $wpdb;
		$table = Tickets::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table t WHERE " . implode( ' AND ', self::view_where( $view ) ) );
	}

	/**
	 * WHERE fragments for a sidebar view: all, handle, mine, status:x, folder:x or view:id.
	 *
	 * @param string $view View.
	 * @return array
	 */
	public static function view_where( $view ) {
		global $wpdb;
		$me   = get_current_user_id();
		$view = (string) $view;

		if ( 0 === strpos( $view, 'folder:' ) ) {
			$folder = substr( $view, 7 );
			return array( $wpdb->prepare( 't.folder = %s', isset( Settings::folders()[ $folder ] ) ? $folder : 'inbox' ) );
		}

		$where = array( "t.folder = 'inbox'" );
		if ( 'handle' === $view ) {
			$where[] = "t.status = 'open'";
			$where[] = $wpdb->prepare( '(t.agent_id = 0 OR t.agent_id = %d)', $me );
		} elseif ( 'mine' === $view ) {
			$where[] = "t.status = 'open'";
			$where[] = $wpdb->prepare( 't.agent_id = %d', $me );
		} elseif ( 0 === strpos( $view, 'status:' ) ) {
			$where[] = $wpdb->prepare( 't.status = %s', substr( $view, 7 ) );
		} elseif ( 0 === strpos( $view, 'view:' ) ) {
			foreach ( Settings::views() as $saved ) {
				if ( 'view:' . $saved['id'] === $view ) {
					$where = array_merge( self::view_where( $saved['base'] ?? 'all' ), self::filter_where( $saved['filters'] ) );
				}
			}
		}
		return $where;
	}

	/**
	 * WHERE fragments for a list of filters.
	 *
	 * @param array $filters List of array( field, value ).
	 * @return array
	 */
	public static function filter_where( $filters ) {
		global $wpdb;
		$me    = get_current_user_id();
		$where = array();
		foreach ( Settings::sanitize_filters( $filters ) as $filter ) {
			$value = $filter['value'];
			if ( '' === $value ) {
				continue;
			}
			switch ( $filter['field'] ) {
				case 'agent':
					$where[] = 'none' === $value ? 't.agent_id = 0' : $wpdb->prepare( 't.agent_id = %d', 'me' === $value ? $me : absint( $value ) );
					break;
				case 'assignment':
					$where[] = 'assigned' === $value ? 't.agent_id > 0' : 't.agent_id = 0';
					break;
				case 'attachments':
					$where[] = 'yes' === $value ? 't.has_attachments = 1' : 't.has_attachments = 0';
					break;
				case 'created':
					$where[] = $wpdb->prepare( 't.created_at >= %s', self::days_ago( $value ) );
					break;
				case 'last_activity':
					$where[] = $wpdb->prepare( 't.last_activity_at >= %s', self::days_ago( $value ) );
					break;
				case 'last_message':
					$where[] = $wpdb->prepare( 't.last_message_at >= %s', self::days_ago( $value ) );
					break;
				case 'followers':
					$where[] = $wpdb->prepare( 't.followers LIKE %s', '%,' . ( 'me' === $value ? $me : absint( $value ) ) . ',%' );
					break;
				case 'language':
					$where[] = $wpdb->prepare( 't.language = %s', $value );
					break;
				case 'priority':
					$where[] = $wpdb->prepare( 't.priority = %s', $value );
					break;
				case 'rating':
					$where[] = $wpdb->prepare( 't.rating = %s', 'none' === $value ? '' : $value );
					break;
				case 'status':
					$where[] = $wpdb->prepare( 't.status = %s', $value );
					break;
				case 'tag':
					$where[] = $wpdb->prepare( 't.tags LIKE %s', '%,' . $wpdb->esc_like( $value ) . ',%' );
					break;
				case 'team':
					$where[] = $wpdb->prepare( 't.team_id = %s', $value );
					break;
			}
		}
		return $where;
	}

	/**
	 * UTC datetime of N days ago.
	 *
	 * @param string $days Days.
	 * @return string
	 */
	private static function days_ago( $days ) {
		return gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS * max( 0, absint( $days ) ) );
	}

	/**
	 * Other tickets of the same requester.
	 *
	 * @param object $ticket Ticket row.
	 * @return array
	 */
	public static function requester_tickets( $ticket ) {
		global $wpdb;
		$table = Tickets::table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, ticket_key, subject, status, folder FROM $table WHERE requester_email = %s AND id != %d AND folder != 'trash' ORDER BY last_message_at DESC LIMIT 20",
				$ticket->requester_email,
				$ticket->id
			)
		);
		return array_map( array( __CLASS__, 'summary' ), $rows );
	}

	/**
	 * Tickets whose subject shares the longest words of this one.
	 *
	 * @param object $ticket Ticket row.
	 * @return array
	 */
	public static function similar( $ticket ) {
		global $wpdb;
		$words = preg_split( '/[^\p{L}\p{N}]+/u', strtolower( $ticket->subject ) );
		$words = array_unique(
			array_filter(
				$words,
				function ( $word ) {
					return mb_strlen( $word ) > 3;
				}
			)
		);
		usort(
			$words,
			function ( $a, $b ) {
				return mb_strlen( $b ) - mb_strlen( $a );
			}
		);
		$words = array_slice( $words, 0, 4 );
		if ( ! $words ) {
			return array();
		}
		$likes = array();
		foreach ( $words as $word ) {
			$likes[] = $wpdb->prepare( 'subject LIKE %s', '%' . $wpdb->esc_like( $word ) . '%' );
		}
		$table = Tickets::table();
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, ticket_key, subject, status, folder FROM $table WHERE id != %d AND folder IN ('inbox','archive') AND (" . implode( ' OR ', $likes ) . ') ORDER BY last_message_at DESC LIMIT 8', $ticket->id )
		);
		return array_map( array( __CLASS__, 'summary' ), $rows );
	}

	/**
	 * Short ticket summary.
	 *
	 * @param object $row Row.
	 * @return array
	 */
	private static function summary( $row ) {
		return array(
			'id'      => (int) $row->id,
			'key'     => $row->ticket_key,
			'subject' => $row->subject,
			'status'  => $row->status,
			'folder'  => $row->folder,
		);
	}
}
