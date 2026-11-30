<?php
/**
 * Passwordless (magic link) login and client access rules.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Auth {

	const LINK_MINUTES    = 15;
	const WELCOME_DAYS    = 7;
	const MAX_PER_EMAIL   = 5;  // Link emails per address per hour.
	const MAX_PER_IP      = 20; // Link emails per IP per hour.
	const SESSION_DAYS    = 30;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'keep_clients_out_of_admin' ) );
		add_filter( 'show_admin_bar', array( __CLASS__, 'hide_admin_bar' ) );
		add_filter( 'auth_cookie_expiration', array( __CLASS__, 'session_length' ), 10, 3 );
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
	}

	public static function keep_clients_out_of_admin() {
		if ( whq_is_client() && ! wp_doing_ajax() && ! current_user_can( 'whq_manage' ) ) {
			wp_safe_redirect( WHQ_Portal::url() );
			exit;
		}
	}

	public static function hide_admin_bar( $show ) {
		return whq_is_client() ? false : $show;
	}

	public static function session_length( $length, $user_id, $remember ) {
		return ( $remember && whq_is_client( $user_id ) ) ? self::SESSION_DAYS * DAY_IN_SECONDS : $length;
	}

	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( $user instanceof WP_User && in_array( 'hq_client', (array) $user->roles, true ) ) {
			return WHQ_Portal::url();
		}
		return $redirect_to;
	}

	private static function hash( $token ) {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}

	private static function client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	/**
	 * Create a one-time login token for a user. Returns the login URL.
	 */
	public static function create_link( $user_id, $minutes = self::LINK_MINUTES, $return_path = '' ) {
		global $wpdb;
		$table = WHQ_DB::table( 'tokens' );

		// Tidy: drop this user's unused tokens and anything expired over a day ago.
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE (user_id = %d AND used_at IS NULL) OR expires_at < %s", $user_id, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) );

		$token = bin2hex( random_bytes( 32 ) );
		$wpdb->insert( $table, array(
			'user_id'    => (int) $user_id,
			'token_hash' => self::hash( $token ),
			'expires_at' => gmdate( 'Y-m-d H:i:s', time() + $minutes * MINUTE_IN_SECONDS ),
			'created_at' => WHQ_DB::now(),
		) );

		$args = array( 'u' => (int) $user_id, 't' => $token );
		if ( $return_path && '/' === $return_path[0] ) {
			$args['r'] = rawurlencode( $return_path );
		}
		return add_query_arg( $args, WHQ_Portal::url( 'login/verify' ) );
	}

	/**
	 * Handle a "send me a login link" request. Always behaves the same whether
	 * or not the email is registered, so the form can't be used to find clients.
	 *
	 * @return true|WP_Error
	 */
	public static function request_link( $email, $return_path = '' ) {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'bad_email', __( 'Please enter a valid email address.', 'webman-hq' ) );
		}

		$email_key = 'whq_rl_e_' . md5( strtolower( $email ) );
		$ip_key    = 'whq_rl_i_' . md5( self::client_ip() );
		$by_email  = (int) get_transient( $email_key );
		$by_ip     = (int) get_transient( $ip_key );
		if ( $by_email >= self::MAX_PER_EMAIL || $by_ip >= self::MAX_PER_IP ) {
			return new WP_Error( 'rate', __( 'Too many login links requested. Please wait a while and try again.', 'webman-hq' ) );
		}
		set_transient( $email_key, $by_email + 1, HOUR_IN_SECONDS );
		set_transient( $ip_key, $by_ip + 1, HOUR_IN_SECONDS );

		$user = get_user_by( 'email', $email );
		if ( $user && in_array( 'hq_client', (array) $user->roles, true ) ) {
			WHQ_Mailer::login_link( $user, self::create_link( $user->ID, self::LINK_MINUTES, $return_path ) );
		}
		return true;
	}

	/**
	 * Check a token without using it up (for the confirm page).
	 */
	public static function find_token( $user_id, $token ) {
		global $wpdb;
		if ( ! $user_id || ! preg_match( '/^[a-f0-9]{64}$/', (string) $token ) ) {
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare(
			'SELECT * FROM ' . WHQ_DB::table( 'tokens' ) . ' WHERE user_id = %d AND token_hash = %s AND used_at IS NULL AND expires_at > %s',
			$user_id,
			self::hash( $token ),
			WHQ_DB::now()
		) );
	}

	/**
	 * Use a token and log the user in.
	 */
	public static function consume_token( $user_id, $token ) {
		global $wpdb;
		$row = self::find_token( $user_id, $token );
		if ( ! $row || ! whq_is_client( $user_id ) ) {
			return false;
		}
		$updated = $wpdb->update(
			WHQ_DB::table( 'tokens' ),
			array( 'used_at' => WHQ_DB::now() ),
			array( 'id' => $row->id, 'used_at' => null )
		);
		if ( ! $updated ) {
			return false;
		}
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, true, is_ssl() );
		update_user_meta( $user_id, 'whq_last_login', WHQ_DB::now() );
		return true;
	}
}
