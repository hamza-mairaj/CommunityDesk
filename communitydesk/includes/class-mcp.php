<?php
/**
 * MCP server for AI agents.
 *
 * @package CommunityDesk
 */

namespace CommunityDesk;

defined( 'ABSPATH' ) || exit;

/**
 * A Model Context Protocol server over Streamable HTTP, at communitydesk/v1/mcp.
 *
 * Every help desk member can create one personal connection. Its token is shown once and
 * stored hashed. Requests run as that member, so the AI agent can do exactly what they can.
 * Tools call the plugin's own REST routes internally, so permissions and logic are shared.
 */
class Mcp {

	const META      = 'cdesk_mcp';
	const ROUTE     = '/mcp';
	const VERSIONS  = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );
	const TOKEN_PRE = 'cdmcp_';

	/**
	 * Name of the AI agent behind the current request, empty outside MCP requests.
	 *
	 * @var string
	 */
	private static $client = '';

	/**
	 * Name of the AI agent making the current request, used to label its messages.
	 *
	 * @return string Empty when the request does not come from an AI agent.
	 */
	public static function current_client() {
		return self::$client;
	}

	/**
	 * Hook into WordPress.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_filter( 'rest_pre_serve_request', array( $this, 'serve_accepted' ), 10, 3 );
	}

	/**
	 * Register the endpoint.
	 */
	public function routes() {
		register_rest_route(
			Rest_Admin::NS,
			self::ROUTE,
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle' ),
					'permission_callback' => array( $this, 'authenticate' ),
				),
				// This server does not stream, so there is nothing to GET.
				array(
					'methods'             => 'GET, DELETE',
					'callback'            => function () {
						return new \WP_REST_Response( null, 405, array( 'Allow' => 'POST' ) );
					},
					'permission_callback' => array( $this, 'authenticate' ),
				),
			)
		);
	}

	/* ---------------------------------------------------------------- */
	/* Connections                                                      */
	/* ---------------------------------------------------------------- */

	/**
	 * Create a connection for a member, replacing any earlier one.
	 *
	 * @param int $user_id User id.
	 * @return string The token. It is not stored and cannot be shown again.
	 */
	public static function connect( $user_id ) {
		$token = self::TOKEN_PRE . $user_id . '_' . wp_generate_password( 40, false );
		update_user_meta(
			$user_id,
			self::META,
			array(
				'hash'      => self::hash( $token ),
				'hint'      => substr( $token, -4 ),
				'created'   => time(),
				'last_used' => 0,
				'client'    => '',
			)
		);

		/**
		 * Fires when a member creates an AI agent connection.
		 *
		 * @param int $user_id User id.
		 */
		do_action( 'communitydesk_mcp_connected', $user_id );
		return $token;
	}

	/**
	 * Revoke a member's connection. The AI agent loses access on its next request.
	 *
	 * @param int $user_id User id.
	 */
	public static function revoke( $user_id ) {
		if ( get_user_meta( $user_id, self::META, true ) ) {
			delete_user_meta( $user_id, self::META );

			/**
			 * Fires when an AI agent connection is revoked.
			 *
			 * @param int $user_id User id.
			 */
			do_action( 'communitydesk_mcp_revoked', $user_id );
		}
	}

	/**
	 * What the Team screen shows about a connection.
	 *
	 * @param int $user_id User id.
	 * @return array|null Null when not connected.
	 */
	public static function summary( $user_id ) {
		$data = get_user_meta( $user_id, self::META, true );
		if ( ! is_array( $data ) || empty( $data['hash'] ) ) {
			return null;
		}
		return array(
			'hint'      => $data['hint'],
			'client'    => $data['client'],
			'created'   => gmdate( 'c', (int) $data['created'] ),
			'last_used' => $data['last_used'] ? gmdate( 'c', (int) $data['last_used'] ) : null,
		);
	}

	/**
	 * The MCP endpoint URL.
	 *
	 * @return string
	 */
	public static function url() {
		return rest_url( Rest_Admin::NS . self::ROUTE );
	}

	/**
	 * Keyed hash of a token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function hash( $token ) {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	/**
	 * Check the bearer token and run the request as its owner.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public function authenticate( $request ) {
		$header = (string) $request->get_header( 'authorization' );
		$token  = preg_match( '/^Bearer\s+(\S+)$/i', $header, $m ) ? $m[1] : '';
		$parts  = preg_match( '/^' . self::TOKEN_PRE . '(\d+)_[A-Za-z0-9]+$/', $token, $id ) ? (int) $id[1] : 0;
		$data   = $parts ? get_user_meta( $parts, self::META, true ) : null;

		if ( ! is_array( $data ) || empty( $data['hash'] ) || ! hash_equals( $data['hash'], self::hash( $token ) ) || ! user_can( $parts, Team::CAP_AGENT ) ) {
			return new \WP_Error(
				'cdesk_mcp_auth',
				__( 'This AI agent connection is not valid or was revoked. Create a new one in the help desk.', 'communitydesk' ),
				array( 'status' => 401 )
			);
		}
		wp_set_current_user( $parts );
		self::$client = '' !== $data['client'] ? $data['client'] : __( 'AI agent', 'communitydesk' );

		// Record use at most once a minute to keep writes low.
		if ( time() - (int) $data['last_used'] > MINUTE_IN_SECONDS ) {
			$data['last_used'] = time();
			update_user_meta( $parts, self::META, $data );
		}
		return true;
	}

	/* ---------------------------------------------------------------- */
	/* Protocol                                                         */
	/* ---------------------------------------------------------------- */

	/**
	 * Handle one JSON-RPC message.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle( $request ) {
		$message = json_decode( $request->get_body(), true );
		if ( ! is_array( $message ) || ! isset( $message['jsonrpc'], $message['method'] ) ) {
			return $this->error( null, -32600, 'Invalid request' );
		}

		// Notifications and responses from the client need no answer.
		if ( ! array_key_exists( 'id', $message ) ) {
			return new \WP_REST_Response( null, 202 );
		}

		$id     = $message['id'];
		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();

		switch ( $message['method'] ) {
			case 'initialize':
				return $this->result( $id, $this->initialize( $params ) );
			case 'ping':
				return $this->result( $id, new \stdClass() );
			case 'tools/list':
				return $this->result( $id, array( 'tools' => array_values( array_map( array( $this, 'public_tool' ), $this->tools() ) ) ) );
			case 'tools/call':
				return $this->call_tool( $id, $params );
			default:
				return $this->error( $id, -32601, 'Method not found' );
		}
	}

	/**
	 * Answer initialize and remember which client connected.
	 *
	 * @param array $params Params.
	 * @return array
	 */
	private function initialize( $params ) {
		$asked   = (string) ( $params['protocolVersion'] ?? '' );
		$version = in_array( $asked, self::VERSIONS, true ) ? $asked : self::VERSIONS[0];

		$info = $params['clientInfo'] ?? array();
		$name = trim( sanitize_text_field( ( $info['title'] ?? $info['name'] ?? '' ) . ' ' . ( $info['version'] ?? '' ) ) );
		$data = get_user_meta( get_current_user_id(), self::META, true );
		if ( is_array( $data ) && $name && $data['client'] !== $name ) {
			$data['client'] = substr( $name, 0, 80 );
			update_user_meta( get_current_user_id(), self::META, $data );
		}

		$user = wp_get_current_user();
		return array(
			'protocolVersion' => $version,
			'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
			'serverInfo'      => array(
				'name'    => 'communitydesk',
				'title'   => Branding::product_name(),
				'version' => CDESK_VERSION,
			),
			'instructions'    => sprintf(
				/* translators: 1: product name, 2: member name, 3: role */
				__( 'You are connected to %1$s, a CommunityDesk help desk, as %2$s (%3$s). Call get_help_desk_info first to learn the statuses, priorities, teams and agents. Tickets are referenced by id or by their six character key. Replies with type reply are emailed to the customer, notes are private to the team. Never send a message to a customer before the user has seen the draft and approved it.', 'communitydesk' ),
				Branding::product_name(),
				$user->display_name,
				current_user_can( Team::CAP_ADMIN ) ? __( 'help desk admin', 'communitydesk' ) : __( 'agent', 'communitydesk' )
			),
		);
	}

	/**
	 * JSON-RPC result.
	 *
	 * @param mixed $id     Request id.
	 * @param mixed $result Result.
	 * @return \WP_REST_Response
	 */
	private function result( $id, $result ) {
		return new \WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => $result,
			)
		);
	}

	/**
	 * JSON-RPC error.
	 *
	 * @param mixed  $id      Request id.
	 * @param int    $code    Code.
	 * @param string $message Message.
	 * @return \WP_REST_Response
	 */
	private function error( $id, $code, $message ) {
		return new \WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => array(
					'code'    => $code,
					'message' => $message,
				),
			)
		);
	}

	/**
	 * Send 202 Accepted without a body, as the transport requires for notifications.
	 *
	 * @param bool              $served  Whether the request was served.
	 * @param \WP_HTTP_Response $result  Response.
	 * @param \WP_REST_Request  $request Request.
	 * @return bool
	 */
	public function serve_accepted( $served, $result, $request ) {
		if ( ! $served && 202 === $result->get_status() && '/' . Rest_Admin::NS . self::ROUTE === $request->get_route() ) {
			return true;
		}
		return $served;
	}

	/* ---------------------------------------------------------------- */
	/* Tools                                                            */
	/* ---------------------------------------------------------------- */

	/**
	 * Tool definitions. Each has name, description, inputSchema and a handler
	 * that receives the arguments and returns data or a WP_Error.
	 *
	 * @return array
	 */
	private function tools() {
		$ticket = array(
			'type'        => array( 'integer', 'string' ),
			'description' => 'Ticket id, or its six character key such as X8BVXN.',
		);
		$code   = array(
			'type'        => 'string',
			'description' => 'The code you got with the draft. Only pass it after the user saw this exact text and approved it.',
		);
		$tools  = array(
			array(
				'name'        => 'get_help_desk_info',
				'description' => 'Who you are, the agents, teams, statuses, priorities, saved views, canned replies, custom fields and ticket counts. Call this first.',
				'inputSchema' => array( 'type' => 'object' ),
				'handler'     => function () {
					$data = $this->api( 'GET', '/bootstrap' );
					if ( is_wp_error( $data ) ) {
						return $data;
					}
					unset( $data['pages'], $data['placeholders'], $data['branding'], $data['roles'] );
					return $data;
				},
			),
			array(
				'name'        => 'list_tickets',
				'description' => 'Search and list tickets, newest activity first unless you set order.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'view'     => array(
							'type'        => 'string',
							'description' => 'all (default), handle (tickets to handle), mine, status:{status}, folder:{inbox|archive|spam|trash} or view:{saved view id}.',
						),
						'search'   => array(
							'type'        => 'string',
							'description' => 'Words to find in subject, requester or messages.',
						),
						'filters'  => array(
							'type'        => 'array',
							'description' => 'Extra filters. Fields: agent (user id, me, none), assignment (assigned, unassigned), priority, status, team, tag, language, rating (good, bad, none), attachments (yes, no), created or last_message (days ago).',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'field' => array( 'type' => 'string' ),
									'value' => array( 'type' => 'string' ),
								),
								'required'   => array( 'field', 'value' ),
							),
						),
						'order'    => array(
							'type'        => 'string',
							'enum'        => Ticket_Query::ORDERS,
							'description' => 'desc (default) newest activity first, asc oldest first, priority most urgent first.',
						),
						'page'     => array( 'type' => 'integer' ),
						'per_page' => array(
							'type'        => 'integer',
							'description' => 'Default 25, at most 100.',
						),
					),
				),
				'handler'     => function ( $args ) {
					$data = $this->api(
						'GET',
						'/tickets',
						array(
							'view'     => $args['view'] ?? 'all',
							'search'   => $args['search'] ?? '',
							'filters'  => wp_json_encode( $args['filters'] ?? array() ),
							'order'    => $args['order'] ?? 'desc',
							'page'     => $args['page'] ?? 1,
							'per_page' => $args['per_page'] ?? 25,
						)
					);
					if ( is_wp_error( $data ) ) {
						return $data;
					}
					unset( $data['ids'] );
					return $data;
				},
			),
			array(
				'name'        => 'get_ticket',
				'description' => 'A ticket with its whole conversation, private notes and history, plus other tickets from the same requester.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array( 'ticket' => $ticket ),
					'required'   => array( 'ticket' ),
				),
				'handler'     => function ( $args ) {
					$id = $this->ticket_id( $args );
					if ( is_wp_error( $id ) ) {
						return $id;
					}
					$data = $this->api( 'GET', '/tickets/' . $id );
					if ( is_wp_error( $data ) ) {
						return $data;
					}
					// Plain text is easier to read and much shorter than HTML.
					foreach ( $data['messages'] as &$message ) {
						unset( $message['quoted'] );
						$message['body'] = trim( html_entity_decode( wp_strip_all_tags( str_replace( array( '</p>', '<br>', '<br />', '</li>' ), "\n", $message['body'] ) ), ENT_QUOTES ) );
					}
					unset( $message );
					return $data;
				},
			),
			array(
				'name'        => 'reply_to_ticket',
				'description' => 'Reply to the customer (emailed to them) or add a private note for the team. Body is HTML or plain text. A reply is not sent on the first call, you get a draft and a draft_code. Show the draft to the user, and call again with the draft_code only after they approve it. Notes are saved at once.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'ticket' => $ticket,
						'body'   => array( 'type' => 'string' ),
						'type'   => array(
							'type' => 'string',
							'enum' => array( 'reply', 'note' ),
						),
						'status' => array(
							'type'        => 'string',
							'description' => 'Status to set afterwards, for example pending to wait for the customer or solved.',
						),
						'draft_code' => $code,
					),
					'required'   => array( 'ticket', 'body', 'type' ),
				),
				'handler'     => function ( $args ) {
					$id = $this->ticket_id( $args );
					if ( is_wp_error( $id ) ) {
						return $id;
					}
					$body = (string) ( $args['body'] ?? '' );
					if ( 'note' !== ( $args['type'] ?? '' ) ) {
						$draft = $this->draft( $args, array( 'ticket' => $id, 'body' => $body, 'status' => (string) ( $args['status'] ?? '' ) ) );
						if ( $draft ) {
							return $draft;
						}
					}
					if ( wp_strip_all_tags( $body ) === $body ) {
						$body = Util::text_to_html( $body );
					}
					$data = $this->api(
						'POST',
						'/tickets/' . $id . '/messages',
						array(
							'body'   => $body,
							'type'   => 'note' === ( $args['type'] ?? '' ) ? 'note' : 'agent',
							'status' => $args['status'] ?? '',
						)
					);
					return is_wp_error( $data ) ? $data : array( 'ticket' => $data['ticket'] );
				},
			),
			array(
				'name'        => 'update_ticket',
				'description' => 'Change ticket fields. Changes are logged in the ticket history and trigger the usual emails, for example the solved email.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'ticket'  => $ticket,
						'changes' => array(
							'type'        => 'object',
							'description' => 'Any of: subject, status, priority, folder (inbox, archive, spam, trash), agent_id (0 to unassign), team_id, language, tags (array, replaces all), followers (user ids), cc (emails), custom_fields (object, replaces all), requester_name, requester_email.',
						),
					),
					'required'   => array( 'ticket', 'changes' ),
				),
				'handler'     => function ( $args ) {
					$id = $this->ticket_id( $args );
					if ( is_wp_error( $id ) ) {
						return $id;
					}
					$data = $this->api( 'POST', '/tickets/' . $id, (array) ( $args['changes'] ?? array() ) );
					return is_wp_error( $data ) ? $data : array( 'ticket' => $data['ticket'] );
				},
			),
			array(
				'name'        => 'create_ticket',
				'description' => 'Open a ticket for a customer. With as_agent true, the message is sent to the customer as your first reply. Then nothing is created on the first call, you get a draft and a draft_code. Show the draft to the user, and call again with the draft_code only after they approve it.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'email'    => array( 'type' => 'string' ),
						'name'     => array( 'type' => 'string' ),
						'subject'  => array( 'type' => 'string' ),
						'message'  => array( 'type' => 'string' ),
						'priority' => array( 'type' => 'string' ),
						'status'   => array( 'type' => 'string' ),
						'agent_id' => array( 'type' => 'integer' ),
						'team_id'  => array( 'type' => 'string' ),
						'as_agent' => array( 'type' => 'boolean' ),
						'draft_code' => $code,
					),
					'required'   => array( 'email', 'subject', 'message' ),
				),
				'handler'     => function ( $args ) {
					if ( ! empty( $args['as_agent'] ) ) {
						$draft = $this->draft(
							$args,
							array(
								'email'   => (string) ( $args['email'] ?? '' ),
								'subject' => (string) ( $args['subject'] ?? '' ),
								'body'    => (string) ( $args['message'] ?? '' ),
							)
						);
						if ( $draft ) {
							return $draft;
						}
					}
					return $this->api( 'POST', '/tickets', $args );
				},
			),
			array(
				'name'        => 'merge_tickets',
				'description' => 'Merge one ticket into another. The merged ticket moves to the trash.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'ticket' => array_merge( $ticket, array( 'description' => 'The ticket to keep.' ) ),
						'merge'  => array_merge( $ticket, array( 'description' => 'The ticket merged into it.' ) ),
					),
					'required'   => array( 'ticket', 'merge' ),
				),
				'handler'     => function ( $args ) {
					$keep  = $this->ticket_id( $args );
					$merge = $this->ticket_id( array( 'ticket' => $args['merge'] ?? '' ) );
					if ( is_wp_error( $keep ) || is_wp_error( $merge ) ) {
						return is_wp_error( $keep ) ? $keep : $merge;
					}
					// The route merges its own ticket into the target.
					return $this->api( 'POST', '/tickets/' . $merge . '/merge', array( 'target' => $keep ) );
				},
			),
			array(
				'name'        => 'api_request',
				'description' => 'Ticket routes the other tools do not cover: GET /counts, GET /activity, '
					. 'POST /tickets/bulk {ids, action: status|folder|agent|priority|delete, value} and DELETE /tickets/{id} (trash or spam only). '
					. 'Managing members, teams, settings, email templates or custom fields is not available to AI agents.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'method' => array(
							'type' => 'string',
							'enum' => array( 'GET', 'POST', 'DELETE' ),
						),
						'path'   => array(
							'type'        => 'string',
							'description' => 'Route path such as /tickets/42.',
						),
						'body'   => array(
							'type'        => 'object',
							'description' => 'Query parameters for GET, JSON body otherwise.',
						),
					),
					'required'   => array( 'method', 'path' ),
				),
				'handler'     => function ( $args ) {
					// AI agents work on tickets only. Everything else, such as members, teams, settings
					// and connections, is managed by people in the help desk. Routes match in any letter
					// case, so the allowlist is anchored and case insensitive.
					$path = '/' . ltrim( (string) ( $args['path'] ?? '' ), '/' );
					if ( ! preg_match( '#^/(counts|activity|tickets|tickets/bulk|tickets/\d+)$#i', $path ) ) {
						return new \WP_Error( 'cdesk_mcp_path', 'This route is not available to AI agents.' );
					}
					$method = strtoupper( (string) ( $args['method'] ?? 'GET' ) );
					if ( 'GET' !== $method && 0 === strcasecmp( '/tickets', $path ) ) {
						return new \WP_Error( 'cdesk_mcp_path', 'Use the create_ticket tool to open a ticket.' );
					}
					return $this->api( $method, $path, (array) ( $args['body'] ?? array() ) );
				},
			),
		);

		/**
		 * Filters the MCP tools. Add your own with name, description, inputSchema (JSON Schema)
		 * and handler, a callable that receives the arguments and returns data or a WP_Error.
		 * Handlers run as the connected member, so check capabilities as usual.
		 *
		 * @param array $tools Tools.
		 */
		return (array) apply_filters( 'communitydesk_mcp_tools', $tools );
	}

	/**
	 * Messages to customers are sent in two steps. The first call returns a draft for the user
	 * to approve. The second call sends it, with a code that only fits this exact message.
	 *
	 * @param array $args    Tool arguments, draft_code confirms a draft.
	 * @param array $message Everything the user approves.
	 * @return array|null The draft, null when it is confirmed.
	 */
	private function draft( $args, $message ) {
		$code = substr( self::hash( 'draft|' . get_current_user_id() . '|' . wp_json_encode( $message ) ), 0, 16 );
		if ( hash_equals( $code, (string) ( $args['draft_code'] ?? '' ) ) ) {
			return null;
		}
		return array(
			'sent'       => false,
			'draft'      => $message,
			'draft_code' => $code,
			'next'       => 'Nothing was sent. Show this draft to the user and ask if it can be sent. If they approve, call the tool again with the same arguments and this draft_code. If they want changes, call it with the new text to get a new draft.',
		);
	}

	/**
	 * A tool without its handler, as sent to the client.
	 *
	 * @param array $tool Tool.
	 * @return array
	 */
	private function public_tool( $tool ) {
		unset( $tool['handler'] );
		return $tool;
	}

	/**
	 * Run a tool. Tool failures are results with isError, so the AI agent can read them.
	 *
	 * @param mixed $id     Request id.
	 * @param array $params name and arguments.
	 * @return \WP_REST_Response
	 */
	private function call_tool( $id, $params ) {
		$name = (string) ( $params['name'] ?? '' );
		$tool = wp_list_filter( $this->tools(), array( 'name' => $name ) );
		$tool = reset( $tool );
		if ( ! $tool || ! is_callable( $tool['handler'] ) ) {
			return $this->error( $id, -32602, 'Unknown tool: ' . $name );
		}
		$result = call_user_func( $tool['handler'], (array) ( $params['arguments'] ?? array() ) );
		if ( is_wp_error( $result ) ) {
			return $this->result(
				$id,
				array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => $result->get_error_message(),
						),
					),
					'isError' => true,
				)
			);
		}
		return $this->result(
			$id,
			array(
				'content' => array(
					array(
						'type' => 'text',
						'text' => (string) wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
					),
				),
			)
		);
	}

	/**
	 * Call a CommunityDesk route internally as the current user.
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Path inside the namespace.
	 * @param array  $data   Query or body parameters.
	 * @return array|\WP_Error
	 */
	private function api( $method, $path, $data = array() ) {
		$request = new \WP_REST_Request( $method, '/' . Rest_Admin::NS . $path );
		if ( 'GET' === $method ) {
			$request->set_query_params( $data );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $data ) );
		}
		$response = rest_do_request( $request );
		$body     = rest_get_server()->response_to_data( $response, false );
		if ( $response->is_error() ) {
			return new \WP_Error( 'cdesk_mcp_api', is_array( $body ) && isset( $body['message'] ) ? $body['message'] : 'Request failed.' );
		}
		return $body;
	}

	/**
	 * Ticket id from an id or a key.
	 *
	 * @param array $args Arguments holding ticket.
	 * @return int|\WP_Error
	 */
	private function ticket_id( $args ) {
		$ref = $args['ticket'] ?? '';
		$row = is_int( $ref ) || ( is_string( $ref ) && ctype_digit( $ref ) && ! Tickets::get_by_key( $ref ) )
			? Tickets::get( (int) $ref )
			: Tickets::get_by_key( strtoupper( (string) $ref ) );
		return $row ? (int) $row->id : new \WP_Error( 'cdesk_mcp_ticket', 'Ticket not found: ' . $ref );
	}
}
