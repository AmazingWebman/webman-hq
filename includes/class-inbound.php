<?php
/**
 * Email replies: HQ checks its own mailbox (e.g. hq@yourdomain) every couple of
 * minutes and files each email in the right place.
 *
 * - A client replies to one of our emails      -> message on that request.
 * - A client sends a new email                 -> new request.
 * - You reply to one of HQ's emails to you     -> your reply goes to the client.
 * - Anyone else, auto-replies, bounces          -> forwarded to you / ignored.
 *
 * Matching uses the [HQ-42] reference in the subject (or the email's thread
 * headers), and the sender must be a contact of that request's client.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Inbound {

	const STATE    = 'whq_inbound_state';
	const PASS     = 'whq_imap_pass';
	const HOOK     = 'whq_check_mail';
	const MAX_MB   = 40;
	const PER_RUN  = 25;

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) );
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'phpmailer_init', array( __CLASS__, 'set_message_id' ), 99 );
	}

	public static function schedules( $s ) {
		$s['whq_two_minutes'] = array( 'interval' => 120, 'display' => 'Every 2 minutes (Webman HQ)' );
		return $s;
	}

	public static function schedule() {
		$next = wp_next_scheduled( self::HOOK );
		if ( self::enabled() && ! $next ) {
			wp_schedule_event( time() + 60, 'whq_two_minutes', self::HOOK );
		} elseif ( ! self::enabled() && $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	/* ---------- Settings ---------- */

	public static function enabled() {
		$s = WHQ_Settings::all();
		return ! empty( $s['inbound_enabled'] ) && is_email( $s['inbound_address'] ) && $s['imap_host'] && $s['imap_user'] && '' !== self::password();
	}

	public static function address() {
		return strtolower( (string) WHQ_Settings::get( 'inbound_address' ) );
	}

	private static function key() {
		return hash( 'sha256', wp_salt( 'auth' ) . 'whq-imap', true );
	}

	public static function save_password( $plain ) {
		$iv  = random_bytes( 16 );
		$enc = openssl_encrypt( (string) $plain, 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, $iv );
		update_option( self::PASS, base64_encode( $iv . $enc ), false ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	public static function password() {
		$raw = base64_decode( (string) get_option( self::PASS, '' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( strlen( $raw ) < 17 ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
		return false === $plain ? '' : $plain;
	}

	public static function state() {
		return wp_parse_args( (array) get_option( self::STATE, array() ), array(
			'uidvalidity' => 0,
			'last_uid'    => 0,
			'last_check'  => 0,
			'last_error'  => '',
			'handled'     => 0,
			'seen_ids'    => array(),
			'sent_folder' => '',
			'sent_validity' => 0,
			'sent_last'   => 0,
		) );
	}

	private static function save_state( $state ) {
		$state['seen_ids'] = array_slice( (array) $state['seen_ids'], -300 );
		update_option( self::STATE, $state, false );
	}

	/* ---------- Outgoing emails: references so replies can be matched ---------- */

	private static $next_message_id = '';

	public static function domain() {
		$addr = self::address();
		return $addr ? substr( strrchr( $addr, '@' ), 1 ) : wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/** Extra headers and subject for an outgoing email about a request. */
	public static function decorate( &$subject, array &$headers, $req = null, $audience = 'client' ) {
		if ( ! self::enabled() ) {
			return false;
		}
		$headers = array_values( array_filter( $headers, function ( $h ) {
			return 0 !== stripos( $h, 'Reply-To:' );
		} ) );
		$headers[] = 'Reply-To: ' . self::address();
		if ( $req ) {
			// Emails to you carry a secret per-request code in their (hidden) thread
			// headers. A reply that has it can only have come from your own inbox, so
			// it's safe to send on to the client. Clients' emails never contain it.
			$key       = 'admin' === $audience ? '-a' . self::admin_token( $req->id ) : '';
			$subject  .= ' [HQ-' . (int) $req->id . ']';
			$thread    = '<whq-thread-' . (int) $req->id . $key . '@' . self::domain() . '>';
			$headers[] = 'References: ' . $thread;
			$headers[] = 'In-Reply-To: ' . $thread;
			self::$next_message_id = '<whq-' . (int) $req->id . $key . '-' . wp_generate_password( 12, false ) . '@' . self::domain() . '>';
		}
		return true;
	}

	public static function admin_token( $request_id ) {
		return substr( hash_hmac( 'sha256', 'admin-reply|' . (int) $request_id, wp_salt( 'auth' ) ), 0, 16 );
	}

	/** Did this email reply to one of HQ's emails to you (about this request)? */
	public static function has_admin_token( array $mail, $request_id ) {
		return false !== strpos( $mail['refs'], '-a' . self::admin_token( $request_id ) );
	}

	/**
	 * True when the receiving mail server says the sender address was faked
	 * (DMARC fail, or SPF fail with no valid DKIM signature).
	 */
	public static function auth_failed( array $mail ) {
		if ( ! preg_match_all( '/^(?:Authentication-Results|ARC-Authentication-Results|Received-SPF):.*$/im', (string) $mail['raw_headers'], $m ) ) {
			return false;
		}
		$text = strtolower( implode( "\n", $m[0] ) );
		if ( preg_match( '/\bdmarc=fail\b/', $text ) ) {
			return true;
		}
		return (bool) preg_match( '/\bspf=fail\b|^received-spf:\s*fail\b/m', $text ) && ! preg_match( '/\bdkim=pass\b/', $text );
	}

	public static function set_message_id( $phpmailer ) {
		if ( self::$next_message_id ) {
			$phpmailer->MessageID   = self::$next_message_id;
			self::$next_message_id = '';
		}
	}

	/* ---------- Checking the mailbox ---------- */

	/**
	 * Connect and (optionally) report what's waiting, without filing anything.
	 *
	 * @return true|WP_Error
	 */
	public static function test( $host = null, $port = null, $security = null, $user = null, $pass = null ) {
		$s    = WHQ_Settings::all();
		$imap = new WHQ_Imap();
		$ok   = $imap->connect( $host ?? $s['imap_host'], (int) ( $port ?? $s['imap_port'] ), $security ?? $s['imap_security'], $user ?? $s['imap_user'], $pass ?? self::password(), ! empty( $s['imap_verify'] ) );
		if ( ! $ok ) {
			return new WP_Error( 'imap', $imap->error );
		}
		$box = $imap->select_inbox();
		$imap->logout();
		return $box ? true : new WP_Error( 'imap', $imap->error );
	}

	/** Cron entry point. Returns a short summary for the admin screen. */
	public static function run() {
		if ( ! self::enabled() ) {
			return __( 'Email replies are turned off.', 'webman-hq' );
		}
		if ( get_transient( 'whq_inbound_lock' ) ) {
			return __( 'Already checking. Try again in a minute.', 'webman-hq' );
		}
		set_transient( 'whq_inbound_lock', 1, 5 * MINUTE_IN_SECONDS );

		$s     = WHQ_Settings::all();
		$state = self::state();
		$state['last_check'] = time();
		$imap  = new WHQ_Imap();
		$done  = 0;

		if ( ! $imap->connect( $s['imap_host'], (int) $s['imap_port'], $s['imap_security'], $s['imap_user'], self::password(), ! empty( $s['imap_verify'] ) ) ) {
			$state['last_error'] = $imap->error;
			self::save_state( $state );
			delete_transient( 'whq_inbound_lock' );
			return $imap->error;
		}
		$box = $imap->select_inbox();
		if ( ! $box ) {
			$state['last_error'] = $imap->error;
			self::save_state( $state );
			$imap->logout();
			delete_transient( 'whq_inbound_lock' );
			return $imap->error;
		}
		list( $validity, $uidnext ) = $box;

		if ( (int) $state['uidvalidity'] !== (int) $validity ) {
			// First run (or the mailbox was rebuilt): start from now, never import old mail.
			$state['uidvalidity'] = $validity;
			$state['last_uid']    = max( 0, $uidnext - 1 );
		} else {
			foreach ( array_slice( $imap->uids_after( (int) $state['last_uid'] ), 0, self::PER_RUN ) as $uid ) {
				$size = $imap->size( $uid );
				if ( $size > self::MAX_MB * MB_IN_BYTES ) {
					self::notify_admin_unhandled( '', '', '', sprintf( /* translators: %d MB */ __( 'An email bigger than %d MB arrived in the HQ mailbox. Open the mailbox to deal with it.', 'webman-hq' ), self::MAX_MB ) );
				} else {
					$raw = $imap->fetch( $uid );
					if ( false === $raw ) {
						$state['last_error'] = $imap->error ? $imap->error : 'Could not download an email.';
						break; // Try this one again next time.
					}
					$id = self::handle_raw( $raw, $state );
					if ( $id ) {
						$state['seen_ids'][] = $id;
					}
					$imap->mark_seen( $uid );
				}
				$state['last_uid'] = $uid;
				$state['handled']  = (int) $state['handled'] + 1;
				++$done;
				self::save_state( $state ); // Save as we go so a timeout never repeats an email.
			}
			if ( ! $imap->error ) {
				$state['last_error'] = '';
			}
		}
		$done += self::run_sent( $imap, $state );
		$imap->logout();
		self::save_state( $state );
		delete_transient( 'whq_inbound_lock' );
		/* translators: %d number of emails */
		return sprintf( _n( 'Checked: %d new email.', 'Checked: %d new emails.', $done, 'webman-hq' ), $done );
	}

	/**
	 * Replies you send from the HQ mailbox itself (webmail, phone) only land in
	 * its Sent folder. Log those on the request too, without emailing the client again.
	 */
	private static function run_sent( WHQ_Imap $imap, array &$state ) {
		$folder = $state['sent_folder'] ? $state['sent_folder'] : $imap->sent_folder();
		if ( ! $folder ) {
			return 0;
		}
		$box = $imap->select( $folder );
		if ( ! $box ) {
			$state['sent_folder'] = '';
			return 0;
		}
		list( $validity, $uidnext ) = $box;
		if ( $state['sent_folder'] !== $folder || (int) $state['sent_validity'] !== (int) $validity ) {
			$state['sent_folder']   = $folder;
			$state['sent_validity'] = $validity;
			$state['sent_last']     = max( 0, $uidnext - 1 );
			self::save_state( $state );
			return 0;
		}
		$done = 0;
		foreach ( array_slice( $imap->uids_after( (int) $state['sent_last'] ), 0, self::PER_RUN ) as $uid ) {
			if ( $imap->size( $uid ) <= self::MAX_MB * MB_IN_BYTES ) {
				$raw = $imap->fetch( $uid );
				if ( false === $raw ) {
					break;
				}
				self::handle_sent( WHQ_Mime::parse( $raw ) );
			}
			$state['sent_last'] = $uid;
			++$done;
			self::save_state( $state );
		}
		return $done;
	}

	/** @return string What happened. */
	public static function handle_sent( array $mail ) {
		if ( $mail['from'] !== self::address() ) {
			return 'not_ours';
		}
		$req = WHQ_DB::get_request( self::find_request_id( $mail ) );
		if ( ! $req ) {
			return 'unmatched';
		}
		$text = '' !== trim( $mail['text'] ) ? $mail['text'] : WHQ_Mime::html_to_text( $mail['html'] );
		$body = self::clean_body( $text, (bool) preg_match( '/^\s*(fwd?|fw)\s*:/i', $mail['subject'] ) );
		$atts = self::useful_attachments( $mail['attachments'] );
		if ( '' === $body && ! $atts ) {
			return 'empty';
		}
		// Only show it to the client if it was actually sent to them. If it went to
		// anyone else (e.g. forwarded to another client), keep it as a private note.
		$contacts = array_map( function ( $u ) {
			return strtolower( $u->user_email );
		}, WHQ_DB::get_client_users( $req->client_id ) );
		$to_them  = (bool) array_intersect( $mail['to'], $contacts );
		$others   = array_diff( $mail['to'], $contacts, array( self::address() ) );
		$private  = ! $to_them || self::sent_to_other_clients( $others, $req->client_id );
		if ( $private ) {
			/* translators: %s email addresses */
			$body = sprintf( __( 'Sent from the HQ mailbox to %s (not only this client), so the client can\'t see this:', 'webman-hq' ), implode( ', ', $mail['to'] ) ) . "\n\n" . $body;
		}
		$admin_id = self::first_admin_id();
		$msg_id   = WHQ_DB::add_message( $req->id, $admin_id, 'admin', $body, $private, 'email' );
		$files    = WHQ_Files::attach( array( 'attachments' => $atts ), $req->client_id, $req->id, $msg_id, $admin_id, $private );
		WHQ_Files::add_links( self::share_links( $body ), $req->client_id, $req->id, $msg_id, $private );
		if ( $private ) {
			return 'logged_private';
		}
		WHQ_DB::update_request( $req->id, array( 'last_actor' => 'admin' ) );
		/* translators: %s request title */
		WHQ_DB::log( $req->client_id, $req->id, 'admin_reply', sprintf( __( 'New reply on: %s', 'webman-hq' ), $req->title ) );
		self::remember( $mail['message_id'], $req->id );
		self::note_skipped( $req->id, $files );
		return 'logged';
	}

	/** Is any of these addresses a contact of a different client? */
	private static function sent_to_other_clients( array $emails, $client_id ) {
		foreach ( $emails as $email ) {
			$u = get_user_by( 'email', $email );
			if ( $u && ( $other = (int) get_user_meta( $u->ID, 'whq_client_id', true ) ) && $other !== (int) $client_id ) {
				return true;
			}
		}
		return false;
	}

	/* ---------- Email IDs -> requests (so replies without [HQ-n] still match) ---------- */

	const MAP = 'whq_inbound_map';

	public static function remember( $message_id, $request_id ) {
		$message_id = trim( (string) $message_id, " <>\t" );
		if ( '' === $message_id || ! $request_id ) {
			return;
		}
		$map                = (array) get_option( self::MAP, array() );
		$map[ $message_id ] = (int) $request_id;
		update_option( self::MAP, array_slice( $map, -2000, null, true ), false );
	}

	/* ---------- Filing one email ---------- */

	/**
	 * @return string The email's Message-ID (for duplicate checks).
	 */
	public static function handle_raw( $raw, array $state = array() ) {
		$mail = WHQ_Mime::parse( $raw );
		if ( $mail['message_id'] && in_array( $mail['message_id'], (array) ( $state['seen_ids'] ?? array() ), true ) ) {
			return $mail['message_id'];
		}
		self::handle( $mail );
		return $mail['message_id'];
	}

	/** @return string What happened, for tests and logs. */
	public static function handle( array $mail ) {
		$from = $mail['from'];
		if ( ! is_email( $from ) || self::is_automatic( $mail ) || $from === self::address() ) {
			return 'ignored';
		}

		$is_forward = (bool) preg_match( '/^\s*(fwd?|fw)\s*:/i', $mail['subject'] );
		$text       = '' !== trim( $mail['text'] ) ? $mail['text'] : WHQ_Mime::html_to_text( $mail['html'] );
		$body       = self::clean_body( $text, $is_forward );
		$atts       = self::useful_attachments( $mail['attachments'] );
		$links      = self::share_links( $body );
		$req_id     = self::find_request_id( $mail );
		$req        = $req_id ? WHQ_DB::get_request( $req_id ) : null;
		$user       = get_user_by( 'email', $from );

		// You (or another HQ admin) replying to one of HQ's emails.
		if ( self::is_admin_sender( $from, $user ) ) {
			if ( ! $req ) {
				self::notify_admin_unhandled( $from, $mail['subject'], $body, __( 'We couldn\'t tell which request this email is about, so nothing was changed. Reply from HQ instead, or keep the [HQ-number] in the subject.', 'webman-hq' ) );
				return 'admin_unmatched';
			}
			if ( '' === $body && ! $atts && '' === $links ) {
				return 'empty';
			}
			$admin_id = ( $user && user_can( $user, WHQ_Admin::CAP ) ) ? $user->ID : self::first_admin_id();
			if ( ! self::has_admin_token( $mail, $req->id ) || self::auth_failed( $mail ) ) {
				// Anyone can type your address in a "From" line. Without proof this is a
				// reply to HQ's email to you, never send it on to the client.
				$r = WHQ_Requests::admin_reply( $req, $admin_id, __( 'Email from your address that HQ couldn\'t confirm came from you. Not sent to the client:', 'webman-hq' ) . "\n\n" . $body, true, '', $links, array( 'attachments' => $atts, 'channel' => 'email' ) );
				self::notify_admin_unhandled( $from, $mail['subject'], $body, __( 'This email used your address, but it wasn\'t a reply to one of HQ\'s emails to you, so HQ saved it as a private note and did NOT send it to the client. To answer a client by email, reply to HQ\'s notification email, or reply from HQ itself.', 'webman-hq' ) );
				return 'admin_unverified';
			}
			$r = WHQ_Requests::admin_reply( $req, $admin_id, $body, false, '', $links, array( 'attachments' => $atts, 'channel' => 'email' ) );
			self::remember( $mail['message_id'], $req->id );
			self::note_skipped( $req->id, $r );
			return 'admin_reply';
		}

		$client_id = $user ? (int) get_user_meta( $user->ID, 'whq_client_id', true ) : 0;
		if ( $client_id && self::auth_failed( $mail ) ) {
			self::notify_admin_unhandled( $from, $mail['subject'], $body, __( 'This email claims to be from one of your clients, but their email provider says it wasn\'t sent by them (it may be faked), so it wasn\'t added to HQ. If it looks genuine, check with the client.', 'webman-hq' ), $mail['from_name'] );
			return 'spoofed';
		}
		if ( ! $client_id ) {
			self::notify_admin_unhandled( $from, $mail['subject'], $body, __( 'This email came from an address that isn\'t a contact in HQ, so it wasn\'t added. If it\'s a client, add this address as a contact and ask them to send it again. Any attachments are still in the HQ mailbox.', 'webman-hq' ), $mail['from_name'] );
			return 'unknown_sender';
		}

		// Reply on one of their requests.
		if ( $req && (int) $req->client_id === $client_id ) {
			if ( '' === $body && ! $atts && '' === $links ) {
				return 'empty';
			}
			$r = WHQ_Requests::client_reply( $req, $user->ID, $body, $links, array( 'attachments' => $atts, 'channel' => 'email' ) );
			self::remember( $mail['message_id'], $req->id );
			self::note_skipped( $req->id, $r );
			return 'client_reply';
		}

		// A new request.
		$subject = trim( preg_replace( '/^\s*((re|fwd?|fw|aw|sv)\s*:\s*)+/i', '', $mail['subject'] ) );
		$subject = trim( preg_replace( '/\[HQ-\d+\]/i', '', $subject ) );
		$desc    = '' !== $body ? $body : ( '' !== $subject ? $subject : __( 'Files sent by email.', 'webman-hq' ) );
		$result  = WHQ_Requests::client_create( $user->ID, array(
			'description' => $desc,
			'title'       => $subject ? whq_title_from_text( $subject ) : '',
			'type'        => 'other',
			'urgency'     => preg_match( '/\b(urgent|asap|emergency|site (is )?down|broken)\b/i', $subject . ' ' . mb_substr( $body, 0, 300 ) ) ? 'urgent' : 'no_rush',
			'site_id'     => self::guess_site( $client_id, $subject . "\n" . $body ),
			'links'       => $links,
		), array( 'attachments' => $atts, 'channel' => 'email' ) );
		if ( is_wp_error( $result ) ) {
			return 'error';
		}
		self::remember( $mail['message_id'], $result['id'] );
		self::note_skipped( $result['id'], $result );
		return 'new_request';
	}

	/** A private note on the request listing attachments that couldn't be added. */
	private static function note_skipped( $request_id, $result ) {
		if ( is_array( $result ) && ! empty( $result['file_errors'] ) ) {
			WHQ_DB::add_message( $request_id, 0, 'admin', __( 'Not added from the email (still in the HQ mailbox):', 'webman-hq' ) . "\n" . implode( "\n", $result['file_errors'] ), true, 'email' );
		}
	}

	/** Out-of-office, bounces, mailing lists. */
	public static function is_automatic( array $mail ) {
		$h = $mail['headers'];
		if ( isset( $h['auto-submitted'] ) && 'no' !== strtolower( trim( $h['auto-submitted'] ) ) ) {
			return true;
		}
		if ( isset( $h['x-autoreply'] ) || isset( $h['x-autorespond'] ) || isset( $h['x-auto-response-suppress'] ) && preg_match( '/all|oof/i', $h['x-auto-response-suppress'] ) && preg_match( '/^(automatic reply|auto|out of office)/i', $mail['subject'] ) ) {
			return true;
		}
		if ( isset( $h['precedence'] ) && preg_match( '/bulk|junk|list|auto_reply/i', $h['precedence'] ) ) {
			return true;
		}
		if ( isset( $h['list-id'] ) || isset( $h['list-unsubscribe'] ) ) {
			return true;
		}
		if ( preg_match( '/^(mailer-daemon|postmaster|no-?reply|do-?not-?reply|bounces?)@/i', $mail['from'] ) ) {
			return true;
		}
		return (bool) preg_match( '/^\s*(automatic reply|auto(matic)?[- ]?reply|out of (the )?office|undeliverable|undelivered mail|delivery status notification|mail delivery failed|returned mail)/i', $mail['subject'] );
	}

	private static function is_admin_sender( $from, $user ) {
		if ( $user && user_can( $user, WHQ_Admin::CAP ) ) {
			return true;
		}
		$notify = strtolower( (string) WHQ_Settings::get( 'notify_email' ) );
		return $notify && $from === $notify;
	}

	private static function first_admin_id() {
		$admins = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		return $admins ? (int) $admins[0] : 0;
	}

	public static function find_request_id( array $mail ) {
		if ( preg_match( '/\[HQ-(\d+)\]/i', $mail['subject'], $m ) ) {
			return (int) $m[1];
		}
		if ( preg_match( '/<whq-(?:thread-)?(\d+)[-@]/i', $mail['refs'], $m ) ) {
			return (int) $m[1];
		}
		if ( preg_match_all( '/<([^<>\s]+)>/', $mail['refs'], $m ) ) {
			$map = (array) get_option( self::MAP, array() );
			foreach ( array_reverse( $m[1] ) as $id ) {
				if ( isset( $map[ $id ] ) ) {
					return (int) $map[ $id ];
				}
			}
		}
		return 0;
	}

	/** The new part of an email: no quoted history, no signatures. */
	public static function clean_body( $text, $keep_forwarded = false ) {
		$text = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		if ( ! $keep_forwarded && false !== ( $p = strpos( $text, '[[WHQ_QUOTE]]' ) ) ) {
			$text = substr( $text, 0, $p );
		}
		$text  = str_replace( '[[WHQ_QUOTE]]', '', $text );
		$lines = explode( "\n", $text );
		$keep  = array();
		$count = count( $lines );
		for ( $i = 0; $i < $count; $i++ ) {
			$line = $lines[ $i ];
			$t    = trim( $line );
			if ( preg_match( '/reply above this line/i', $t ) ) {
				break;
			}
			if ( ! $keep_forwarded ) {
				$two = $t . ' ' . trim( $lines[ $i + 1 ] ?? '' );
				if ( preg_match( '/^On\b.{0,250}\bwrote:$/i', $t ) || ( preg_match( '/^On\b/i', $t ) && preg_match( '/^On\b.{0,250}\bwrote:$/i', $two ) ) ) {
					break;
				}
				if ( preg_match( '/^-{2,}\s*Original Message\s*-{2,}/i', $t ) || preg_match( '/^_{8,}$/', $t ) ) {
					break;
				}
				if ( preg_match( '/^\*?From:\*?\s.+/i', $t ) ) {
					$next = implode( "\n", array_slice( $lines, $i + 1, 4 ) );
					if ( preg_match( '/^\*?(Sent|Date):\*?\s/im', $next ) ) {
						break;
					}
				}
				if ( '' !== $t && '>' === $t[0] ) {
					continue;
				}
			}
			if ( '--' === rtrim( $line ) || '-- ' === $line ) {
				break; // Standard signature separator.
			}
			if ( preg_match( '/^(sent from my (iphone|ipad|android|samsung|mobile)|sent from (mail|outlook) for|get outlook for (ios|android)|sent from yahoo mail)/i', $t ) ) {
				continue;
			}
			$keep[] = rtrim( $line );
		}
		$out = trim( implode( "\n", $keep ) );
		return preg_replace( "/\n{3,}/", "\n\n", $out );
	}

	/** Drop signature logos and calendar junk; keep real attachments. */
	private static function useful_attachments( array $atts ) {
		$out = array();
		foreach ( $atts as $a ) {
			$size = strlen( $a['data'] );
			if ( $a['inline'] && $a['content_id'] && 0 === strpos( $a['type'], 'image/' ) && $size < 100 * KB_IN_BYTES ) {
				continue; // Logos and icons in email signatures.
			}
			if ( in_array( strtolower( $a['name'] ), array( 'winmail.dat', 'smime.p7s', 'signature.asc' ), true ) || 'text/calendar' === $a['type'] ) {
				continue;
			}
			$out[] = $a;
		}
		return $out;
	}

	/** Google Drive, WeTransfer and other share links in the email, one per line. */
	public static function share_links( $text ) {
		preg_match_all( '#https?://[^\s<>()"\']+#i', (string) $text, $m );
		$hosts = '/(^|\.)(drive\.google\.com|docs\.google\.com|photos\.google\.com|photos\.app\.goo\.gl|wetransfer\.com|we\.tl|dropbox\.com|db\.tt|onedrive\.live\.com|1drv\.ms|sharepoint\.com|icloud\.com|box\.com|smash\.gg|fromsmash\.com)$/i';
		$found = array();
		foreach ( array_unique( $m[0] ) as $url ) {
			$url  = rtrim( $url, '.,;:!?' );
			$host = wp_parse_url( $url, PHP_URL_HOST );
			if ( $host && preg_match( $hosts, $host ) ) {
				$found[] = $url;
			}
		}
		return implode( "\n", array_slice( $found, 0, 5 ) );
	}

	private static function guess_site( $client_id, $text ) {
		foreach ( WHQ_DB::get_sites( $client_id ) as $site ) {
			$host = preg_replace( '/^www\./', '', (string) wp_parse_url( $site->url, PHP_URL_HOST ) );
			if ( $host && false !== stripos( $text, $host ) ) {
				return (int) $site->id;
			}
		}
		return 0;
	}

	private static function notify_admin_unhandled( $from, $subject, $body, $note, $from_name = '' ) {
		$html = '<p style="margin:0 0 16px">' . esc_html( $note ) . '</p>';
		if ( $from ) {
			$html .= '<p style="margin:0 0 8px"><strong>' . esc_html__( 'From:', 'webman-hq' ) . '</strong> ' . esc_html( trim( $from_name . ' <' . $from . '>' ) ) . '</p>';
		}
		if ( $subject ) {
			$html .= '<p style="margin:0 0 8px"><strong>' . esc_html__( 'Subject:', 'webman-hq' ) . '</strong> ' . esc_html( $subject ) . '</p>';
		}
		if ( $body ) {
			$html .= '<div style="margin:0 0 16px;padding:12px 16px;background:#F3F4F6;border-radius:8px;color:#374151">' . nl2br( esc_html( wp_trim_words( $body, 120 ) ) ) . '</div>';
		}
		$to = WHQ_Settings::get( 'notify_email' );
		/* translators: %s sender */
		$title = $from ? sprintf( __( 'Email to HQ from %s', 'webman-hq' ), $from ) : __( 'Email to HQ needs a look', 'webman-hq' );
		WHQ_Mailer::send( is_email( $to ) ? $to : get_option( 'admin_email' ), $title, __( 'Email not added to HQ', 'webman-hq' ), $html, __( 'Open HQ', 'webman-hq' ), admin_url( 'admin.php?page=whq-inbox' ), null, 'admin', false );
	}
}
