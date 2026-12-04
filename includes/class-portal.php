<?php
/**
 * Client-facing portal: URLs, form handling and page rendering.
 * Pages are full HTML documents, so the site's theme doesn't matter.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Portal {

	const CLIENT_PAGES = array( 'home', 'ask', 'requests', 'request', 'account' );

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite_rules' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_filter( 'request', array( __CLASS__, 'root_is_home' ) );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 1 );
	}

	/* ---------- URLs ---------- */

	public static function base() {
		return trim( (string) WHQ_Settings::get( 'portal_path' ), '/' );
	}

	/** Portal URL, e.g. url( 'requests/12' ). */
	public static function url( $path = '' ) {
		$parts = array_filter( array( self::base(), trim( $path, '/' ) ), 'strlen' );
		$rel   = $parts ? '/' . implode( '/', $parts ) . '/' : '/';
		return home_url( $rel );
	}

	public static function add_rewrite_rules() {
		$base = self::base();
		$b    = $base ? preg_quote( $base, '#' ) . '/' : '';
		add_rewrite_rule( '^' . $b . 'login/verify/?$', 'index.php?whq_page=verify', 'top' );
		add_rewrite_rule( '^' . $b . 'login/?$', 'index.php?whq_page=login', 'top' );
		add_rewrite_rule( '^' . $b . 'ask/?$', 'index.php?whq_page=ask', 'top' );
		add_rewrite_rule( '^' . $b . 'requests/([0-9]+)/?$', 'index.php?whq_page=request&whq_id=$matches[1]', 'top' );
		add_rewrite_rule( '^' . $b . 'requests/?$', 'index.php?whq_page=requests', 'top' );
		add_rewrite_rule( '^' . $b . 'account/?$', 'index.php?whq_page=account', 'top' );
		add_rewrite_rule( '^' . $b . 'file/([0-9]+)/?$', 'index.php?whq_page=file&whq_id=$matches[1]', 'top' );
		if ( $base ) {
			add_rewrite_rule( '^' . $b . '?$', 'index.php?whq_page=home', 'top' );
		}
	}

	public static function query_vars( $vars ) {
		$vars[] = 'whq_page';
		$vars[] = 'whq_id';
		return $vars;
	}

	/** When the portal is the whole site, the front page is the portal home. */
	public static function root_is_home( $vars ) {
		if ( '' === self::base() && empty( $vars ) && ! is_admin() ) {
			$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
			if ( $path === $home ) {
				$vars['whq_page'] = 'home';
			}
		}
		return $vars;
	}

	/* ---------- Flash messages (shown once after a redirect) ---------- */

	public static function flash( $type, $text ) {
		$key   = 'whq_flash_' . get_current_user_id();
		$items = get_transient( $key );
		$items = is_array( $items ) ? $items : array();
		$items[] = array( 'type' => $type, 'text' => $text );
		set_transient( $key, $items, 5 * MINUTE_IN_SECONDS );
	}

	public static function take_flashes() {
		$key   = 'whq_flash_' . get_current_user_id();
		$items = get_transient( $key );
		delete_transient( $key );
		return is_array( $items ) ? $items : array();
	}

	/* ---------- Routing ---------- */

	public static function route() {
		$page = get_query_var( 'whq_page' );

		if ( ! $page ) {
			// On a dedicated portal install, send every other front-end URL to the portal.
			if ( '' === self::base() && ! is_robots() && ! is_favicon() && ! is_admin() ) {
				wp_safe_redirect( self::url() );
				exit;
			}
			return;
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( 'Referrer-Policy: same-origin' );

		switch ( $page ) {
			case 'login':
				self::page_login();
				break;
			case 'verify':
				self::page_verify();
				break;
			case 'file':
				if ( ! is_user_logged_in() ) {
					self::redirect_to_login();
				}
				WHQ_Files::serve( (int) get_query_var( 'whq_id' ) );
				break;
			default:
				if ( in_array( $page, self::CLIENT_PAGES, true ) ) {
					self::require_client();
					call_user_func( array( __CLASS__, 'page_' . $page ) );
				}
		}
		status_header( 404 );
		self::render( 'not-found', array( 'title' => __( 'Page not found', 'webman-hq' ) ), whq_is_client() ? 'app' : 'bare' );
	}

	private static function current_path() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return (string) wp_parse_url( $uri, PHP_URL_PATH );
	}

	private static function redirect_to_login() {
		$target = self::current_path();
		$url    = self::url( 'login' );
		if ( $target && untrailingslashit( home_url( $target ) ) !== untrailingslashit( self::url() ) ) {
			$url = add_query_arg( 'redirect_to', rawurlencode( $target ), $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/** Only accept redirects that stay inside the portal. */
	public static function safe_return( $path ) {
		$path = (string) $path;
		if ( '' === $path || '/' !== $path[0] || 0 === strpos( $path, '//' ) ) {
			return self::url();
		}
		$url = home_url( $path );
		return 0 === strpos( $url, self::url() ) ? $url : self::url();
	}

	private static function require_client() {
		if ( ! is_user_logged_in() ) {
			self::redirect_to_login();
		}
		if ( ! whq_is_client() ) {
			if ( whq_can_manage() ) {
				wp_safe_redirect( admin_url( 'admin.php?page=whq-inbox' ) );
				exit;
			}
			wp_die( esc_html__( 'This account does not have access to the client portal.', 'webman-hq' ), '', array( 'response' => 403 ) );
		}
		if ( ! whq_user_client_id() ) {
			wp_die( esc_html__( 'Your account is not linked to a business yet. Please contact us.', 'webman-hq' ), '', array( 'response' => 403 ) );
		}
	}

	private static function is_post( $action ) {
		return 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['whq_action'] ) && $action === $_POST['whq_action']; // phpcs:ignore WordPress.Security
	}

	private static function check_nonce( $action ) {
		$length = isset( $_SERVER['CONTENT_LENGTH'] ) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
		if ( empty( $_POST ) && $length > 0 && is_user_logged_in() ) {
			/* translators: %d MB */
			self::flash( 'error', sprintf( __( 'Those files are too big to upload together (max %d MB each). Try fewer files, or share a Google Drive or WeTransfer link instead.', 'webman-hq' ), WHQ_Files::max_mb() ) );
			wp_safe_redirect( wp_get_referer() ? wp_get_referer() : self::url() );
			exit;
		}
		if ( ! isset( $_POST['_whqnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_whqnonce'] ) ), $action ) ) {
			wp_die( esc_html__( 'This form has expired. Please go back, refresh the page and try again.', 'webman-hq' ), '', array( 'response' => 403, 'back_link' => true ) );
		}
	}

	private static function post( $key ) {
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security
	}

	/* ---------- Pages: login ---------- */

	private static function page_login() {
		if ( is_user_logged_in() && whq_is_client() ) {
			wp_safe_redirect( self::url() );
			exit;
		}
		$redirect = isset( $_REQUEST['redirect_to'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$mode     = isset( $_GET['mode'] ) && 'password' === $_GET['mode'] ? 'password' : 'link'; // phpcs:ignore WordPress.Security.NonceVerification
		$data     = array( 'title' => __( 'Log in', 'webman-hq' ), 'redirect' => $redirect, 'mode' => $mode, 'error' => '', 'email' => '' );

		if ( self::is_post( 'send_link' ) ) {
			self::check_nonce( 'whq_login' );
			$email  = sanitize_email( self::post( 'email' ) );
			$result = WHQ_Auth::request_link( $email, $redirect );
			if ( is_wp_error( $result ) ) {
				$data['error'] = $result->get_error_message();
				$data['email'] = $email;
			} else {
				self::render( 'login-sent', array( 'title' => __( 'Check your email', 'webman-hq' ), 'email' => $email ), 'bare' );
			}
		}

		if ( self::is_post( 'password' ) ) {
			self::check_nonce( 'whq_login' );
			$data['mode']  = 'password';
			$data['email'] = sanitize_email( self::post( 'email' ) );
			$ip_key        = 'whq_pw_' . md5( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
			$tries         = (int) get_transient( $ip_key );
			if ( $tries >= 10 ) {
				$data['error'] = __( 'Too many attempts. Please wait 15 minutes, or use a login link instead.', 'webman-hq' );
				self::render( 'login', $data, 'bare' );
			}
			// Check the password without logging in yet, so only client accounts can use this form.
			$user = wp_authenticate( sanitize_text_field( self::post( 'email' ) ), self::post( 'password' ) );
			if ( is_wp_error( $user ) || ! in_array( 'hq_client', (array) $user->roles, true ) ) {
				set_transient( $ip_key, $tries + 1, 15 * MINUTE_IN_SECONDS );
				$data['error'] = __( 'That email and password don\'t match. Try again, or use a login link instead.', 'webman-hq' );
			} else {
				wp_set_auth_cookie( $user->ID, true, is_ssl() );
				do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
				update_user_meta( $user->ID, 'whq_last_login', WHQ_DB::now() );
				wp_safe_redirect( self::safe_return( $redirect ) );
				exit;
			}
		}

		self::render( 'login', $data, 'bare' );
	}

	/**
	 * The link in the email opens a page with a "Log me in" button. Logging in
	 * needs the button press, so email security scanners that open links
	 * automatically can't use up the one-time link.
	 */
	private static function page_verify() {
		$uid   = absint( $_REQUEST['u'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
		$token = sanitize_text_field( wp_unslash( $_REQUEST['t'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
		$ret   = sanitize_text_field( wp_unslash( $_REQUEST['r'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification

		if ( self::is_post( 'verify' ) ) {
			// No nonce: the user isn't logged in yet and the secret token itself proves the request.
			if ( WHQ_Auth::consume_token( $uid, $token ) ) {
				wp_safe_redirect( self::safe_return( $ret ) );
				exit;
			}
		} elseif ( WHQ_Auth::find_token( $uid, $token ) ) {
			$user = get_userdata( $uid );
			self::render( 'login-confirm', array(
				'title' => __( 'Log in', 'webman-hq' ),
				'u'     => $uid,
				't'     => $token,
				'r'     => $ret,
				'name'  => $user && $user->first_name ? $user->first_name : '',
			), 'bare' );
		}

		self::render( 'login-expired', array( 'title' => __( 'Link expired', 'webman-hq' ) ), 'bare' );
	}

	/* ---------- Pages: client ---------- */

	private static function page_home() {
		$client_id = whq_user_client_id();
		$attention = WHQ_Requests::needs_attention( $client_id );
		$working   = WHQ_DB::get_requests( array(
			'client_id' => $client_id,
			'statuses'  => array( 'received', 'in_progress' ),
			'limit'     => 3,
		) );
		self::render( 'home', array(
			'title'     => WHQ_Settings::get( 'portal_name' ),
			'nav'       => 'home',
			'client'    => WHQ_DB::get_client( $client_id ),
			'sites'     => WHQ_DB::get_sites( $client_id ),
			'attention' => $attention,
			'working'   => $working,
			'activity'  => WHQ_DB::get_activity( $client_id, 5 ),
		) );
	}

	private static function page_ask() {
		$client_id = whq_user_client_id();
		$data      = array(
			'title'  => __( 'Ask for something', 'webman-hq' ),
			'nav'    => 'requests',
			'sites'  => WHQ_DB::get_sites( $client_id ),
			'old'    => array( 'type' => 'change', 'urgency' => 'no_rush', 'description' => '', 'links' => '', 'site_id' => isset( $_GET['site'] ) ? absint( $_GET['site'] ) : 0 ), // phpcs:ignore WordPress.Security.NonceVerification
			'error'  => '',
		);

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && empty( $_POST ) ) {
			self::check_nonce( 'whq_ask' ); // Shows the "too big" message.
		}
		if ( self::is_post( 'ask' ) ) {
			self::check_nonce( 'whq_ask' );
			$input  = array(
				'type'        => sanitize_key( self::post( 'type' ) ),
				'urgency'     => sanitize_key( self::post( 'urgency' ) ),
				'description' => sanitize_textarea_field( self::post( 'description' ) ),
				'site_id'     => absint( self::post( 'site_id' ) ),
				'links'       => sanitize_textarea_field( self::post( 'links' ) ),
			);
			$result = WHQ_Requests::client_create( get_current_user_id(), $input );
			if ( is_wp_error( $result ) ) {
				$data['error'] = $result->get_error_message();
				$data['old']   = $input;
			} else {
				/* translators: %s reply time */
				self::flash( 'success', sprintf( __( 'Got it. We\'ll reply within %s.', 'webman-hq' ), WHQ_Settings::get( 'reply_time' ) ) );
				foreach ( $result['file_errors'] as $err ) {
					self::flash( 'error', $err );
				}
				wp_safe_redirect( self::url( 'requests/' . $result['id'] ) );
				exit;
			}
		}
		self::render( 'ask', $data );
	}

	private static function page_requests() {
		$client_id = whq_user_client_id();
		$view      = isset( $_GET['view'] ) && 'done' === $_GET['view'] ? 'done' : 'open'; // phpcs:ignore WordPress.Security.NonceVerification
		$sites     = WHQ_DB::get_sites( $client_id );
		$site_id   = isset( $_GET['site'] ) ? absint( $_GET['site'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( $site_id && ! in_array( $site_id, array_map( 'intval', wp_list_pluck( $sites, 'id' ) ), true ) ) {
			$site_id = 0; // Not one of this client's websites.
		}
		$base = array( 'client_id' => $client_id, 'site_id' => $site_id );
		$open = WHQ_DB::get_requests( $base + array( 'statuses' => whq_open_statuses() ) );
		$done = WHQ_DB::get_requests( $base + array( 'statuses' => array( 'done' ) ) );
		self::render( 'requests', array(
			'title'   => __( 'Requests', 'webman-hq' ),
			'nav'     => 'requests',
			'view'    => $view,
			'open'    => $open,
			'done'    => $done,
			'list'    => 'done' === $view ? $done : $open,
			'sites'   => $sites,
			'site_id' => $site_id,
		) );
	}

	private static function page_request() {
		$req = WHQ_DB::get_request( (int) get_query_var( 'whq_id' ) );
		if ( ! $req || (int) $req->client_id !== whq_user_client_id() ) {
			status_header( 404 );
			self::render( 'not-found', array( 'title' => __( 'Request not found', 'webman-hq' ), 'nav' => 'requests' ) );
		}
		$uid  = get_current_user_id();
		$self = self::url( 'requests/' . $req->id );

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			self::check_nonce( 'whq_request_' . $req->id );
			$result = null;
			if ( self::is_post( 'reply' ) ) {
				$result = WHQ_Requests::client_reply( $req, $uid, sanitize_textarea_field( self::post( 'message' ) ), sanitize_textarea_field( self::post( 'links' ) ) );
				if ( ! is_wp_error( $result ) ) {
					self::flash( 'success', __( 'Message sent.', 'webman-hq' ) );
				}
			} elseif ( self::is_post( 'approve_quote' ) ) {
				$result = WHQ_Requests::client_approve_quote( $req, $uid );
				if ( ! is_wp_error( $result ) ) {
					self::flash( 'success', __( 'Thanks, quote approved. We\'ll get started.', 'webman-hq' ) );
				}
			} elseif ( self::is_post( 'check_item' ) || self::is_post( 'check_all_ok' ) || self::is_post( 'check_send' ) ) {
				if ( self::is_post( 'check_item' ) ) {
					$item_id = absint( self::post( 'item' ) );
					$result  = WHQ_Checks::client_mark( $req, $uid, $item_id, sanitize_key( self::post( 'verdict' ) ), self::post( 'comment' ) );
					$self   .= '#check-' . $item_id;
				} elseif ( self::is_post( 'check_all_ok' ) ) {
					$result = WHQ_Checks::client_all_ok( $req, $uid );
				} else {
					$result = 'ready' === $req->status ? WHQ_Checks::maybe_finish( $req, $uid, true ) : new WP_Error( 'not_ready', __( 'This request isn\'t waiting for you to check it any more.', 'webman-hq' ) );
				}
				if ( ! is_wp_error( $result ) ) {
					$messages = array(
						'saved'           => __( 'Saved. Tap Send at the bottom of the list when you\'re done.', 'webman-hq' ),
						'all_marked'      => __( 'Marked as looking good. Check the list, then tap Send.', 'webman-hq' ),
						'done'            => __( 'Everything looks good, so we\'ve marked it as done. Thanks!', 'webman-hq' ),
						'feedback_sent'   => __( 'Thanks, we\'ve got your notes and we\'re on it.', 'webman-hq' ),
						'nothing_to_send' => __( 'No changes noted yet, so there\'s nothing to send.', 'webman-hq' ),
					);
					self::flash( 'nothing_to_send' === $result['result'] ? 'info' : 'success', $messages[ $result['result'] ] ?? __( 'Saved.', 'webman-hq' ) );
					if ( $result['finished'] ) {
						$self = self::url( 'requests/' . $req->id );
					}
					$result = null;
				}
			} elseif ( self::is_post( 'close' ) ) {
				$result = WHQ_Requests::client_close( $req, $uid );
				if ( ! is_wp_error( $result ) ) {
					self::flash( 'success', __( 'Great, marked as done. Thanks!', 'webman-hq' ) );
				}
			}
			if ( is_wp_error( $result ) ) {
				self::flash( 'error', $result->get_error_message() );
			} elseif ( is_array( $result ) ) {
				foreach ( $result['file_errors'] as $err ) {
					self::flash( 'error', $err );
				}
			}
			wp_safe_redirect( $self );
			exit;
		}

		self::render( 'request', array(
			'title'    => $req->title,
			'nav'      => 'requests',
			'req'      => $req,
			'site'     => $req->site_id ? WHQ_DB::get_site( $req->site_id ) : null,
			'messages' => WHQ_DB::get_messages( $req->id ),
			'files'    => WHQ_Files::for_request( $req->id ),
			'checks'   => WHQ_Checks::get( $req->id ),
			'self'     => $self,
		) );
	}

	private static function page_account() {
		$user      = wp_get_current_user();
		$client_id = whq_user_client_id();

		if ( self::is_post( 'account' ) ) {
			self::check_nonce( 'whq_account' );
			wp_update_user( array(
				'ID'           => $user->ID,
				'first_name'   => sanitize_text_field( self::post( 'first_name' ) ),
				'last_name'    => sanitize_text_field( self::post( 'last_name' ) ),
				'display_name' => trim( sanitize_text_field( self::post( 'first_name' ) ) . ' ' . sanitize_text_field( self::post( 'last_name' ) ) ),
			) );
			update_user_meta( $user->ID, 'whq_email_pref', 'action' === self::post( 'email_pref' ) ? 'action' : 'all' );
			update_user_meta( $user->ID, 'whq_phone', sanitize_text_field( self::post( 'phone' ) ) );

			$password = (string) self::post( 'new_password' );
			if ( '' !== $password ) {
				if ( strlen( $password ) < 10 ) {
					self::flash( 'error', __( 'Passwords need at least 10 characters. Your other changes were saved.', 'webman-hq' ) );
				} else {
					wp_set_password( $password, $user->ID );
					wp_set_auth_cookie( $user->ID, true, is_ssl() ); // Setting a password logs out; log back in.
					self::flash( 'success', __( 'Password set.', 'webman-hq' ) );
				}
			}
			self::flash( 'success', __( 'Your details are saved.', 'webman-hq' ) );
			wp_safe_redirect( self::url( 'account' ) );
			exit;
		}

		self::render( 'account', array(
			'title'    => __( 'My account', 'webman-hq' ),
			'nav'      => 'account',
			'user'     => $user,
			'client'   => WHQ_DB::get_client( $client_id ),
			'sites'    => WHQ_DB::get_sites( $client_id ),
			'contacts' => WHQ_DB::get_client_users( $client_id ),
			'pref'     => get_user_meta( $user->ID, 'whq_email_pref', true ) === 'action' ? 'action' : 'all',
			'phone'    => get_user_meta( $user->ID, 'whq_phone', true ),
		) );
	}

	/* ---------- Rendering ---------- */

	/**
	 * Render a template inside the portal layout and stop.
	 *
	 * @param string $template File in templates/ (without .php).
	 * @param array  $data     Variables for the template.
	 * @param string $layout   'app' (header + nav) or 'bare' (login screens).
	 */
	public static function render( $template, array $data = array(), $layout = 'app' ) {
		$data['settings'] = WHQ_Settings::all();
		$data['flashes']  = is_user_logged_in() ? self::take_flashes() : array();
		$data['layout']   = $layout;
		$data['whq_view'] = WHQ_DIR . 'templates/' . $template . '.php';
		extract( $data, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
		include WHQ_DIR . 'templates/layout.php';
		exit;
	}

	/** Two-letter initials for the account button. */
	public static function initials( WP_User $user ) {
		$name  = trim( $user->first_name . ' ' . $user->last_name );
		$name  = $name ? $name : $user->display_name;
		$parts = preg_split( '/\s+/', trim( $name ) );
		$out   = mb_substr( $parts[0] ?? '', 0, 1 ) . ( count( $parts ) > 1 ? mb_substr( end( $parts ), 0, 1 ) : '' );
		return mb_strtoupper( $out ? $out : '?' );
	}
}
