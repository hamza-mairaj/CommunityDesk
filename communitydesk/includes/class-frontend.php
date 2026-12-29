<?php
/**
 * Customer portal.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * The [communitydesk] shortcode is the whole customer portal.
 *
 * Logged in customers see a list of their tickets, open new ones and reply.
 * Guests open new tickets and reach a ticket through the private link in
 * their emails, or ask for their links by email.
 */
class Frontend {

	/**
	 * Whether the portal tabs show, from the nav shortcode attribute.
	 *
	 * @var bool
	 */
	private $show_nav = true;

	const PER_PAGE = 20;

	/**
	 * Hook into WordPress.
	 */
	public function register() {
		add_shortcode( 'communitydesk', array( $this, 'shortcode' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
		add_action( 'wp_head', array( $this, 'private_page_meta' ) );
		add_action( 'template_redirect', array( $this, 'private_page_headers' ) );
	}

	/**
	 * Register assets, enqueued only when the shortcode renders.
	 */
	public function register_assets() {
		wp_register_style( 'cdesk-frontend', CDESK_URL . 'assets/css/frontend.css', array(), CDESK_VERSION );
		wp_register_script( 'cdesk-frontend', CDESK_URL . 'assets/js/frontend.js', array( 'wp-i18n' ), CDESK_VERSION, true );
		wp_set_script_translations( 'cdesk-frontend', 'communitydesk' );
		wp_add_inline_style( 'cdesk-frontend', Branding::accent_css( '.cdesk-public', '--cdesk-accent' ) );
		wp_localize_script(
			'cdesk-frontend',
			'cdeskPublic',
			array( 'root' => esc_url_raw( rest_url( 'communitydesk/v1/public' ) ) )
		);
	}

	/**
	 * Keep ticket pages out of search engines and keep the secret link out of referrers.
	 */
	public function private_page_meta() {
		if ( isset( $_GET['cdesk_ticket'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<meta name="robots" content="noindex, nofollow">' . "\n";
			echo '<meta name="referrer" content="no-referrer">' . "\n";
		}
	}

	/**
	 * Keep ticket pages out of caches.
	 */
	public function private_page_headers() {
		if ( '' !== $this->arg( 'cdesk_ticket' ) ) {
			nocache_headers();
		}
	}

	/**
	 * Customer facing status names.
	 *
	 * @return array
	 */
	private function statuses() {
		/**
		 * Filters the status names customers see on the support portal.
		 *
		 * @param array $statuses Labels keyed by status.
		 */
		return apply_filters( 'communitydesk_portal_statuses', array(
			'open'    => __( 'Open', 'communitydesk' ),
			'pending' => __( 'Awaiting your reply', 'communitydesk' ),
			'on_hold' => __( 'On hold', 'communitydesk' ),
			'solved'  => __( 'Solved', 'communitydesk' ),
			'closed'  => __( 'Closed', 'communitydesk' ),
		) + Settings::statuses() );
	}

	/**
	 * Read a query argument. The portal only reads state from the URL,
	 * ticket access is authorized by the secret token or the logged in email.
	 *
	 * @param string $name Argument.
	 * @return string
	 */
	private function arg( $name ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : '';
	}

	/**
	 * URL of the current portal page with arguments.
	 *
	 * @param array $args Query arguments.
	 * @return string
	 */
	private function url( $args = array() ) {
		$base = get_permalink();
		$base = $base ? $base : home_url( '/' );
		return $args ? add_query_arg( $args, $base ) : $base;
	}

	/**
	 * Link to a ticket inside this portal.
	 *
	 * @param object $ticket Ticket row.
	 * @return string
	 */
	private function ticket_url( $ticket ) {
		return $this->url(
			array(
				'cdesk_ticket' => $ticket->ticket_key,
				'cdesk_token'  => $ticket->access_token,
			)
		);
	}

	/**
	 * May the visitor open this ticket.
	 *
	 * @param object|null $ticket Ticket row.
	 * @param string      $token  Token from the link.
	 * @return bool
	 */
	private function can_view( $ticket, $token ) {
		if ( ! $ticket || in_array( $ticket->folder, array( 'trash', 'spam' ), true ) ) {
			return false;
		}
		if ( Tickets::check_token( $ticket, $token ) ) {
			return true;
		}
		$user    = wp_get_current_user();
		$allowed = $user->ID && 0 === strcasecmp( $user->user_email, $ticket->requester_email );

		/**
		 * Filters whether a logged in visitor without the private link may open a ticket on the
		 * support portal, for example to let a company account see its colleagues' tickets.
		 *
		 * @param bool     $allowed Whether the visitor may open it.
		 * @param object   $ticket  Ticket row.
		 * @param \WP_User $user    Current user.
		 */
		return (bool) apply_filters( 'communitydesk_portal_can_view', $allowed, $ticket, $user );
	}

	/**
	 * Render the shortcode.
	 *
	 * @return string
	 */
	public function shortcode( $atts = array() ) {
		wp_enqueue_style( 'cdesk-frontend' );
		wp_enqueue_script( 'cdesk-frontend' );

		$atts = shortcode_atts(
			array(
				'view' => '',
				'nav'  => 'yes',
			),
			$atts,
			'communitydesk'
		);
		$this->show_nav = 'no' !== strtolower( $atts['nav'] );

		$user = wp_get_current_user();
		$key  = $this->arg( 'cdesk_ticket' );
		// The view attribute picks what shows first. Links inside the portal still switch views.
		$view = $this->arg( 'cdesk_view' ) ? $this->arg( 'cdesk_view' ) : sanitize_key( $atts['view'] );
		if ( 'tickets' === $view ) {
			$view = $user->ID ? '' : 'find';
		}

		ob_start();
		echo '<div class="cdesk-public">';
		$this->render_logo();

		/**
		 * Fires at the top of the support portal.
		 */
		do_action( 'communitydesk_portal_before' );
		if ( $key ) {
			$ticket = Tickets::get_by_key( $key );
			if ( $this->can_view( $ticket, $this->arg( 'cdesk_token' ) ) ) {
				$this->render_nav( '' );
				$this->render_ticket( $ticket, sanitize_key( $this->arg( 'cdesk_rate' ) ) );
			} else {
				$this->render_nav( '' );
				echo '<div class="cdesk-notice cdesk-notice-error">' . esc_html__( 'This ticket link is not valid. Please use the link from your latest email, or log in to see your tickets.', 'communitydesk' ) . '</div>';
			}
		} elseif ( 'new' === $view || ( ! $user->ID && 'find' !== $view ) ) {
			$this->render_nav( 'new' );
			$this->render_form();
		} elseif ( 'find' === $view && ! $user->ID ) {
			$this->render_nav( 'find' );
			$this->render_find();
		} else {
			$this->render_nav( 'tickets' );
			$this->render_list();
		}

		/**
		 * Fires at the bottom of the support portal.
		 */
		do_action( 'communitydesk_portal_after' );
		echo '</div>';
		return ob_get_clean();
	}

	/**
	 * Logo above the portal when the setting is on.
	 */
	private function render_logo() {
		$logo = Branding::logo_url();
		if ( $logo && Settings::get()['portal_logo'] ) {
			printf( '<div class="cdesk-portal-logo"><img src="%1$s" alt="%2$s"></div>', esc_url( $logo ), esc_attr( Settings::get()['brand_name'] ) );
		}
	}

	/**
	 * Portal navigation.
	 *
	 * @param string $current Current view.
	 */
	private function render_nav( $current ) {
		if ( ! $this->show_nav ) {
			return;
		}
		$user  = wp_get_current_user();
		$items = $user->ID
			? array(
				'tickets' => array( __( 'My tickets', 'communitydesk' ), $this->url() ),
				'new'     => array( __( 'New ticket', 'communitydesk' ), $this->url( array( 'cdesk_view' => 'new' ) ) ),
			)
			: array(
				'new'  => array( __( 'New ticket', 'communitydesk' ), $this->url() ),
				'find' => array( __( 'Find my tickets', 'communitydesk' ), $this->url( array( 'cdesk_view' => 'find' ) ) ),
			);
		?>
		<nav class="cdesk-portal-nav">
			<div class="cdesk-portal-tabs">
				<?php foreach ( $items as $key => $item ) : ?>
					<a href="<?php echo esc_url( $item[1] ); ?>" class="<?php echo $current === $key ? 'is-active' : ''; ?>"><?php echo esc_html( $item[0] ); ?></a>
				<?php endforeach; ?>
			</div>
			<div class="cdesk-portal-user">
				<?php if ( $user->ID ) : ?>
					<span><?php echo esc_html( $user->display_name ); ?></span>
				<?php else : ?>
					<a href="<?php echo esc_url( wp_login_url( $this->url() ) ); ?>"><?php esc_html_e( 'Log in', 'communitydesk' ); ?></a>
					<?php if ( get_option( 'users_can_register' ) ) : ?>
						<a href="<?php echo esc_url( wp_registration_url() ); ?>"><?php esc_html_e( 'Create account', 'communitydesk' ); ?></a>
					<?php endif; ?>
				<?php endif; ?>
			</div>
		</nav>
		<?php
	}

	/**
	 * Ticket list of the logged in customer.
	 */
	private function render_list() {
		global $wpdb;
		$user   = wp_get_current_user();
		$tab    = $this->arg( 'cdesk_status' );
		$tab    = in_array( $tab, array( 'active', 'resolved', 'all' ), true ) ? $tab : 'active';
		$search = $this->arg( 'cdesk_search' );
		$page   = max( 1, absint( $this->arg( 'cdesk_page' ) ) );
		$table  = Tickets::table();

		$where = $wpdb->prepare( "requester_email = %s AND folder IN ('inbox','archive')", $user->user_email );
		if ( 'active' === $tab ) {
			$where .= " AND status NOT IN ('solved','closed')";
		} elseif ( 'resolved' === $tab ) {
			$where .= " AND status IN ('solved','closed')";
		}
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= $wpdb->prepare( ' AND (subject LIKE %s OR ticket_key LIKE %s)', $like, $like );
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $table WHERE $where" );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table WHERE $where ORDER BY last_message_at DESC LIMIT %d, %d", ( $page - 1 ) * self::PER_PAGE, self::PER_PAGE ) );
		// phpcs:enable

		$tabs     = array(
			'active'   => __( 'Active', 'communitydesk' ),
			'resolved' => __( 'Resolved', 'communitydesk' ),
			'all'      => __( 'All', 'communitydesk' ),
		);
		$statuses = $this->statuses();
		$pages    = (int) ceil( $total / self::PER_PAGE );
		?>
		<div class="cdesk-card">
			<div class="cdesk-list-head">
				<h3 class="cdesk-card-title"><?php esc_html_e( 'My tickets', 'communitydesk' ); ?></h3>
				<a class="cdesk-button" href="<?php echo esc_url( $this->url( array( 'cdesk_view' => 'new' ) ) ); ?>"><?php esc_html_e( 'New ticket', 'communitydesk' ); ?></a>
			</div>
			<div class="cdesk-list-tools">
				<div class="cdesk-pills">
					<?php foreach ( $tabs as $key => $label ) : ?>
						<a href="<?php echo esc_url( $this->url( array( 'cdesk_status' => $key ) ) ); ?>" class="<?php echo $tab === $key ? 'is-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</div>
				<form method="get" action="<?php echo esc_url( $this->url() ); ?>" class="cdesk-search-form">
					<input type="hidden" name="cdesk_status" value="<?php echo esc_attr( $tab ); ?>">
					<?php if ( ! get_option( 'permalink_structure' ) ) : ?>
						<input type="hidden" name="page_id" value="<?php echo esc_attr( get_the_ID() ); ?>">
					<?php endif; ?>
					<input type="search" name="cdesk_search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search your tickets', 'communitydesk' ); ?>">
				</form>
			</div>

			<?php if ( ! $rows ) : ?>
				<div class="cdesk-empty-state">
					<p><?php echo '' !== $search ? esc_html__( 'No tickets match your search.', 'communitydesk' ) : esc_html__( 'You have no tickets here.', 'communitydesk' ); ?></p>
					<a href="<?php echo esc_url( $this->url( array( 'cdesk_view' => 'new' ) ) ); ?>"><?php esc_html_e( 'Open a new ticket', 'communitydesk' ); ?></a>
				</div>
			<?php else : ?>
				<ul class="cdesk-tickets">
					<?php foreach ( $rows as $row ) : ?>
						<li>
							<a href="<?php echo esc_url( $this->ticket_url( $row ) ); ?>">
								<span class="cdesk-tickets-main">
									<span class="cdesk-tickets-subject"><?php echo esc_html( $row->subject ); ?></span>
									<span class="cdesk-muted">
										<?php
										/* translators: 1: ticket id, 2: date */
										printf( esc_html__( '%1$s, updated %2$s', 'communitydesk' ), esc_html( $row->ticket_key ), esc_html( $this->date( $row->last_message_at ) ) );
										?>
									</span>
								</span>
								<span class="cdesk-badge cdesk-status-<?php echo esc_attr( $row->status ); ?>"><?php echo esc_html( $statuses[ $row->status ] ?? $row->status ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $pages > 1 ) : ?>
					<div class="cdesk-pagination">
						<?php for ( $i = 1; $i <= $pages; $i++ ) : ?>
							<a href="<?php echo esc_url( $this->url( array_filter( array( 'cdesk_status' => $tab, 'cdesk_search' => $search, 'cdesk_page' => $i ) ) ) ); ?>" class="<?php echo $i === $page ? 'is-active' : ''; ?>"><?php echo esc_html( $i ); ?></a>
						<?php endfor; ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Guest form to receive ticket links by email.
	 */
	private function render_find() {
		?>
		<form class="cdesk-card cdesk-form" data-cdesk-find novalidate>
			<h3 class="cdesk-card-title"><?php esc_html_e( 'Find my tickets', 'communitydesk' ); ?></h3>
			<p class="cdesk-muted cdesk-intro"><?php esc_html_e( 'Enter the email address you used when you opened your tickets. We will email you a private link to each of them.', 'communitydesk' ); ?></p>
			<label><?php esc_html_e( 'Email address', 'communitydesk' ); ?>
				<input type="email" name="email" required maxlength="190">
			</label>
			<div class="cdesk-hp" aria-hidden="true">
				<label><?php esc_html_e( 'Leave this field empty', 'communitydesk' ); ?><input type="text" name="cdesk_website" tabindex="-1" autocomplete="off"></label>
			</div>
			<div class="cdesk-message" role="status"></div>
			<button type="submit" class="cdesk-button"><?php esc_html_e( 'Email me my ticket links', 'communitydesk' ); ?></button>
			<p class="cdesk-muted cdesk-small">
				<?php esc_html_e( 'Have an account?', 'communitydesk' ); ?>
				<a href="<?php echo esc_url( wp_login_url( $this->url() ) ); ?>"><?php esc_html_e( 'Log in to see all your tickets', 'communitydesk' ); ?></a>
			</p>
		</form>
		<?php
	}

	/**
	 * The new ticket form.
	 */
	private function render_form() {
		$user   = wp_get_current_user();
		$fields = wp_list_filter( Settings::custom_fields(), array( 'on_form' => 1 ) );
		?>
		<form class="cdesk-card cdesk-form" data-cdesk-form data-cdesk-portal="<?php echo $user->ID ? esc_url( $this->url() ) : ''; ?>" novalidate>
			<h3 class="cdesk-card-title"><?php esc_html_e( 'Open a support ticket', 'communitydesk' ); ?></h3>
			<div class="cdesk-row">
				<label><?php esc_html_e( 'Your name', 'communitydesk' ); ?>
					<input type="text" name="name" required maxlength="190" value="<?php echo esc_attr( $user->ID ? $user->display_name : '' ); ?>">
				</label>
				<label><?php esc_html_e( 'Email address', 'communitydesk' ); ?>
					<input type="email" name="email" required maxlength="190" value="<?php echo esc_attr( $user->ID ? $user->user_email : '' ); ?>" <?php echo $user->ID ? 'readonly' : ''; ?>>
				</label>
			</div>
			<label><?php esc_html_e( 'Subject', 'communitydesk' ); ?>
				<input type="text" name="subject" required maxlength="255">
			</label>
			<?php foreach ( $fields as $field ) : ?>
				<label><?php echo esc_html( $field['label'] ); ?>
					<?php if ( $field['required'] ) : ?>
						<span class="cdesk-req">*</span>
					<?php endif; ?>
					<?php $this->render_field( $field ); ?>
				</label>
			<?php endforeach; ?>
			<?php
			/**
			 * Fires before the message box of the new ticket form. Print extra inputs here and read
			 * them with the communitydesk_portal_ticket_data filter.
			 */
			do_action( 'communitydesk_portal_form_fields' );
			?>
			<label><?php esc_html_e( 'How can we help?', 'communitydesk' ); ?>
				<textarea name="message" rows="7" required></textarea>
			</label>
			<?php $this->render_dropzone(); ?>
			<div class="cdesk-hp" aria-hidden="true">
				<label><?php esc_html_e( 'Leave this field empty', 'communitydesk' ); ?><input type="text" name="cdesk_website" tabindex="-1" autocomplete="off"></label>
			</div>
			<div class="cdesk-message" role="status"></div>
			<button type="submit" class="cdesk-button"><?php esc_html_e( 'Submit ticket', 'communitydesk' ); ?></button>
		</form>
		<?php
	}

	/**
	 * Attachment field. Files can be dropped on it or picked by clicking it.
	 */
	private function render_dropzone() {
		$settings = Settings::get();
		if ( ! $settings['portal_uploads'] ) {
			return;
		}
		$max   = (int) $settings['portal_max_mb'];
		$count = (int) $settings['portal_max_files'];
		$exts  = Uploads::portal_extensions();
		?>
		<div class="cdesk-file">
			<span class="cdesk-file-label"><?php esc_html_e( 'Attachments', 'communitydesk' ); ?></span>
			<label class="cdesk-drop" data-cdesk-drop data-max-files="<?php echo esc_attr( $count ); ?>" data-max-bytes="<?php echo esc_attr( $max * MB_IN_BYTES ); ?>" data-types="<?php echo esc_attr( implode( ',', $exts ) ); ?>">
				<input type="file" name="attachments[]" <?php echo $count > 1 ? 'multiple' : ''; ?> class="cdesk-drop-input" accept="<?php echo esc_attr( '.' . implode( ',.', $exts ) ); ?>">
				<span class="cdesk-drop-text">
					<?php esc_html_e( 'Drag files here or', 'communitydesk' ); ?>
					<span class="cdesk-drop-browse"><?php esc_html_e( 'browse', 'communitydesk' ); ?></span>
				</span>
				<span class="cdesk-muted cdesk-drop-hint">
					<?php
					/* translators: 1: number of files, 2: size in MB, 3: list of file types */
					printf( esc_html( _n( '%1$d file, up to %2$d MB. %3$s', 'Up to %1$d files, %2$d MB each. %3$s', $count, 'communitydesk' ) ), (int) $count, (int) $max, esc_html( strtoupper( implode( ', ', $exts ) ) ) );
					?>
				</span>
				<span class="cdesk-drop-error" role="alert"></span>
				<span class="cdesk-drop-list"></span>
			</label>
		</div>
		<?php
	}

	/**
	 * One custom field input.
	 *
	 * @param array $field Field definition.
	 */
	private function render_field( $field ) {
		$name = 'custom_fields[' . $field['key'] . ']';
		if ( 'textarea' === $field['type'] ) {
			printf( '<textarea name="%s" rows="3" %s></textarea>', esc_attr( $name ), $field['required'] ? 'required' : '' );
		} elseif ( 'select' === $field['type'] ) {
			printf( '<select name="%s" %s>', esc_attr( $name ), $field['required'] ? 'required' : '' );
			echo '<option value="">' . esc_html__( 'Choose', 'communitydesk' ) . '</option>';
			foreach ( $field['options'] as $option ) {
				echo '<option value="' . esc_attr( $option ) . '">' . esc_html( $option ) . '</option>';
			}
			echo '</select>';
		} else {
			printf( '<input type="%s" name="%s" %s>', 'url' === $field['type'] ? 'url' : 'text', esc_attr( $name ), $field['required'] ? 'required' : '' );
		}
	}

	/**
	 * Local date and time.
	 *
	 * @param string $mysql UTC datetime.
	 * @return string
	 */
	private function date( $mysql ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $mysql . ' UTC' ) );
	}

	/**
	 * Messages the requester sees: customer and team replies, without automated messages.
	 *
	 * @param object $ticket Ticket row.
	 * @return array
	 */
	private static function visible_messages( $ticket ) {
		return array_values(
			array_filter(
				Tickets::messages( $ticket->id, true ),
				function ( $message ) {
					return 'auto' !== $message['type'];
				}
			)
		);
	}

	/**
	 * Id of the newest message the requester sees, used to check for new replies.
	 *
	 * @param object $ticket Ticket row.
	 * @return int
	 */
	public static function last_message_id( $ticket ) {
		$messages = self::visible_messages( $ticket );
		return $messages ? (int) end( $messages )['id'] : 0;
	}

	/**
	 * HTML of the conversation, also sent to the page when new replies arrive.
	 *
	 * @param object $ticket Ticket row.
	 * @return string
	 */
	public function thread_html( $ticket ) {
		$messages = self::visible_messages( $ticket );
		$brand    = Settings::get()['brand_name'];
		ob_start();
		?>
		<?php foreach ( $messages as $message ) : ?>
			<?php
			$is_team = 'agent' === $message['type'];
			// Members can choose the name customers see. It also applies to their earlier replies.
			$custom  = $is_team ? (string) get_user_meta( $message['author_id'], Team::META_NAME, true ) : '';
			$name    = '' !== $custom ? $custom : $message['author_name'];
			?>
			<div data-cdesk-id="<?php echo esc_attr( $message['id'] ); ?>" class="cdesk-msg <?php echo $is_team ? 'cdesk-msg-team' : 'cdesk-msg-customer'; ?>">
				<div class="cdesk-msg-head">
					<strong><?php echo esc_html( $is_team ? sprintf( '%1$s, %2$s', $name, $brand ) : __( 'You', 'communitydesk' ) ); ?></strong>
					<span class="cdesk-muted"><?php echo esc_html( $this->date( str_replace( array( 'T', 'Z' ), array( ' ', '' ), $message['created_at'] ) ) ); ?></span>
				</div>
				<div class="cdesk-msg-body"><?php echo wp_kses_post( $message['body'] ); ?></div>
				<?php if ( $message['attachments'] ) : ?>
					<ul class="cdesk-attachments">
						<?php foreach ( $message['attachments'] as $file ) : ?>
							<li><a href="<?php echo esc_url( $file['url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $file['name'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
		<?php
		return ob_get_clean();
	}

	/**
	 * A ticket as the requester sees it.
	 *
	 * @param object $ticket Ticket row.
	 * @param string $rate   Rating preselected from an email link.
	 */
	private function render_ticket( $ticket, $rate ) {
		$statuses = $this->statuses();
		$user     = wp_get_current_user();
		$done     = in_array( $ticket->status, array( 'solved', 'closed' ), true );
		?>
		<div class="cdesk-card cdesk-ticket" data-cdesk-ticket="<?php echo esc_attr( $ticket->ticket_key ); ?>" data-cdesk-token="<?php echo esc_attr( $ticket->access_token ); ?>">
			<?php if ( $user->ID ) : ?>
				<a class="cdesk-back" href="<?php echo esc_url( $this->url() ); ?>">&larr; <?php esc_html_e( 'All my tickets', 'communitydesk' ); ?></a>
			<?php endif; ?>
			<div class="cdesk-ticket-head">
				<div>
					<h3 class="cdesk-card-title"><?php echo esc_html( $ticket->subject ); ?></h3>
					<p class="cdesk-muted">
						<?php
						/* translators: 1: ticket id, 2: date */
						printf( esc_html__( 'Ticket %1$s, opened %2$s', 'communitydesk' ), esc_html( $ticket->ticket_key ), esc_html( $this->date( $ticket->created_at ) ) );
						?>
					</p>
				</div>
				<span class="cdesk-badge cdesk-status-<?php echo esc_attr( $ticket->status ); ?>"><?php echo esc_html( $statuses[ $ticket->status ] ?? $ticket->status ); ?></span>
			</div>

			<div class="cdesk-thread" data-cdesk-thread data-cdesk-last="<?php echo esc_attr( self::last_message_id( $ticket ) ); ?>" data-cdesk-status="<?php echo esc_attr( $ticket->status ); ?>" aria-live="polite">
				<?php echo $this->thread_html( $ticket ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts. ?>
			</div>

			<?php
			/**
			 * Fires below the conversation on the customer's ticket page.
			 *
			 * @param object $ticket Ticket row.
			 */
			do_action( 'communitydesk_portal_ticket_after_thread', $ticket );
			?>

			<?php if ( $done ) : ?>
				<div class="cdesk-rate" id="cdesk-rate">
					<p><strong><?php esc_html_e( 'How would you rate the support you received?', 'communitydesk' ); ?></strong></p>
					<div class="cdesk-rate-buttons">
						<?php
						$current = $ticket->rating ? $ticket->rating : $rate;
						foreach ( array(
							'good' => __( 'Good, I am satisfied', 'communitydesk' ),
							'bad'  => __( 'Bad, I am unsatisfied', 'communitydesk' ),
						) as $value => $label ) :
							?>
							<button type="button" class="cdesk-button cdesk-button-light<?php echo $current === $value ? ' is-selected' : ''; ?>" data-cdesk-rate="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></button>
						<?php endforeach; ?>
					</div>
					<?php if ( $rate && ! $ticket->rating ) : ?>
						<p class="cdesk-muted"><?php esc_html_e( 'Click your choice to confirm the rating.', 'communitydesk' ); ?></p>
					<?php endif; ?>
					<div class="cdesk-message" role="status"><?php echo $ticket->rating ? esc_html__( 'Thank you for your feedback.', 'communitydesk' ) : ''; ?></div>
				</div>
			<?php endif; ?>

			<?php if ( 'closed' === $ticket->status ) : ?>
				<p class="cdesk-notice">
					<?php esc_html_e( 'This ticket is closed.', 'communitydesk' ); ?>
					<a href="<?php echo esc_url( $this->url( array( 'cdesk_view' => 'new' ) ) ); ?>"><?php esc_html_e( 'Open a new ticket', 'communitydesk' ); ?></a>
				</p>
			<?php else : ?>
				<form class="cdesk-form cdesk-reply" data-cdesk-reply novalidate>
					<label><?php echo $done ? esc_html__( 'Still need help? Reply to reopen the ticket', 'communitydesk' ) : esc_html__( 'Add a reply', 'communitydesk' ); ?>
						<textarea name="message" rows="5" required></textarea>
					</label>
					<?php $this->render_dropzone(); ?>
					<div class="cdesk-message" role="status"></div>
					<div class="cdesk-reply-actions">
						<button type="submit" class="cdesk-button"><?php esc_html_e( 'Send reply', 'communitydesk' ); ?></button>
						<?php if ( ! $done ) : ?>
							<button type="button" class="cdesk-button cdesk-button-light" data-cdesk-solve><?php esc_html_e( 'My issue is solved', 'communitydesk' ); ?></button>
						<?php endif; ?>
					</div>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
