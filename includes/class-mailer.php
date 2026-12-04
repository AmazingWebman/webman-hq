<?php
/**
 * Branded HTML emails: one short message and one button each.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Mailer {

	/**
	 * Send an email.
	 *
	 * @param string|string[] $to
	 * @param string          $subject
	 * @param string          $heading
	 * @param string          $body_html Already escaped HTML paragraphs.
	 * @param string          $button_text
	 * @param string          $button_url
	 */
	public static function send( $to, $subject, $heading, $body_html, $button_text = '', $button_url = '', $req = null, $audience = 'client', $allow_reply = true, $html_after = '' ) {
		$s       = WHQ_Settings::all();
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( $s['from_email'] && is_email( $s['from_email'] ) ) {
			$headers[] = sprintf( 'From: %s <%s>', wp_specialchars_decode( $s['from_name'], ENT_QUOTES ), $s['from_email'] );
		}
		if ( $s['support_email'] && is_email( $s['support_email'] ) ) {
			$headers[] = 'Reply-To: ' . $s['support_email'];
		}
		$reply_note = '';
		if ( $allow_reply && WHQ_Inbound::decorate( $subject, $headers, $req, $audience ) ) {
			if ( 'admin' === $audience ) {
				$reply_note = $req ? __( 'Reply to this email to answer the client. They\'ll see your reply in HQ.', 'webman-hq' ) : '';
			} else {
				$reply_note = $req ? __( 'You can reply to this email to add a message.', 'webman-hq' ) : __( 'You can reply to this email to ask us for something.', 'webman-hq' );
			}
		}
		$html = self::render( $heading, $body_html, $button_text, $button_url, $reply_note, $html_after );
		return wp_mail( $to, $subject, $html, $headers );
	}

	public static function render( $heading, $body_html, $button_text, $button_url, $reply_note = '', $html_after = '' ) {
		ob_start();
		$s = WHQ_Settings::all();
		include WHQ_DIR . 'templates/email.php';
		return ob_get_clean();
	}

	private static function p( $text ) {
		return '<p style="margin:0 0 16px">' . esc_html( $text ) . '</p>';
	}

	private static function quote_block( $text ) {
		return '<div style="margin:0 0 16px;padding:12px 16px;background:#F3F4F6;border-radius:8px;color:#374151">' . nl2br( esc_html( wp_trim_words( $text, 80 ) ) ) . '</div>';
	}

	private static function first_name( $user ) {
		$name = $user->first_name ? $user->first_name : $user->display_name;
		return $name ? $name : __( 'there', 'webman-hq' );
	}

	/** Emails of all contacts on a client, filtered by their preference. */
	private static function client_recipients( $client_id, $action_needed ) {
		$to = array();
		foreach ( WHQ_DB::get_client_users( $client_id ) as $user ) {
			$pref = get_user_meta( $user->ID, 'whq_email_pref', true );
			if ( 'action' === $pref && ! $action_needed ) {
				continue;
			}
			$to[] = $user->user_email;
		}
		return $to;
	}

	private static function request_url( $req ) {
		return WHQ_Portal::url( 'requests/' . (int) $req->id );
	}

	/* ---------- Client emails ---------- */

	public static function welcome( WP_User $user, $login_url ) {
		$s = WHQ_Settings::all();
		/* translators: %s portal name */
		$subject = sprintf( __( 'Welcome to %s', 'webman-hq' ), $s['portal_name'] );
		$body    = self::p( sprintf(
			/* translators: 1: name, 2: portal name */
			__( 'Hi %1$s, your %2$s account is ready.', 'webman-hq' ),
			self::first_name( $user ),
			$s['portal_name']
		) );
		$body .= self::p( __( 'It\'s where you can ask for work on your website, check progress and reply to us, all in one place.', 'webman-hq' ) );
		$body .= self::p( __( 'Tap the button to log in. This link works once and lasts 7 days. After that, just enter your email on the login page and we\'ll send you a new link. No password needed.', 'webman-hq' ) );
		return self::send( $user->user_email, $subject, $subject, $body, __( 'Log in', 'webman-hq' ), $login_url );
	}

	public static function login_link( WP_User $user, $url ) {
		$s = WHQ_Settings::all();
		/* translators: %s portal name */
		$subject = sprintf( __( 'Your %s login link', 'webman-hq' ), $s['portal_name'] );
		$body    = self::p( sprintf(
			/* translators: %s name */
			__( 'Hi %s, tap the button below to log in.', 'webman-hq' ),
			self::first_name( $user )
		) );
		$body   .= self::p( __( 'The link works once and expires in 15 minutes. If you didn\'t ask for it, you can ignore this email.', 'webman-hq' ) );
		return self::send( $user->user_email, $subject, __( 'Log in to your account', 'webman-hq' ), $body, __( 'Log me in', 'webman-hq' ), $url, null, 'client', false );
	}

	/** "Voice note: ..." blocks for audio on a request or message, so emails carry the words. */
	private static function transcripts( $request_id, $message_id, $skip_if_in ) {
		$out = '';
		foreach ( WHQ_Transcribe::for_message( $request_id, $message_id ) as $t ) {
			if ( $skip_if_in && false !== strpos( (string) $skip_if_in, $t ) ) {
				continue;
			}
			$out .= '<p style="margin:0 0 6px;font-size:13px;font-weight:700;color:#6B7280">' . esc_html__( 'Voice note (transcript)', 'webman-hq' ) . '</p>' . self::quote_block( $t );
		}
		return $out;
	}

	/** You added a request for the client (after a call or meeting). */
	public static function request_added_for_client( $req ) {
		$to = self::client_recipients( $req->client_id, true );
		if ( ! $to ) {
			return false;
		}
		$s     = WHQ_Settings::all();
		$how   = array(
			'phone'          => __( 'Thanks for the call. We\'ve added this to HQ for you:', 'webman-hq' ),
			'meeting'        => __( 'Thanks for meeting with us. We\'ve added this to HQ for you:', 'webman-hq' ),
			'admin_whatsapp' => __( 'Thanks for your WhatsApp message. We\'ve added this to HQ for you:', 'webman-hq' ),
			'admin_email'    => __( 'Thanks for your email. We\'ve added this to HQ for you:', 'webman-hq' ),
		);
		$body  = self::p( $how[ $req->source ] ?? __( 'We\'ve added this request to HQ for you:', 'webman-hq' ) );
		$body .= self::quote_block( $req->description );
		$body .= self::transcripts( $req->id, 0, $req->description );
		$body .= self::p( __( 'If anything\'s missing, add it to the request, along with any files.', 'webman-hq' ) );
		/* translators: %s request title */
		$subject = sprintf( __( 'Added to HQ: %s', 'webman-hq' ), $req->title );
		return self::send( $to, $subject, __( 'We\'ve added your request', 'webman-hq' ), $body, __( 'View request', 'webman-hq' ), self::request_url( $req ), $req );
	}

	public static function request_received( $req, $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return;
		}
		$s     = WHQ_Settings::all();
		$body  = self::p( sprintf(
			/* translators: %s name */
			__( 'Thanks %s, we\'ve got your request:', 'webman-hq' ),
			self::first_name( $user )
		) );
		$body .= self::quote_block( $req->description );
		/* translators: %s reply time, e.g. "1 working day" */
		$body .= self::p( sprintf( __( 'We\'ll reply within %s.', 'webman-hq' ), $s['reply_time'] ) );
		$to    = self::client_recipients( $req->client_id, true );
		if ( ! in_array( $user->user_email, $to, true ) ) {
			$to[] = $user->user_email;
		}
		self::send( $to, __( 'We\'ve got your request', 'webman-hq' ), __( 'We\'ve got your request', 'webman-hq' ), $body, __( 'View request', 'webman-hq' ), self::request_url( $req ), $req );
	}

	/** Reply and/or status change from us. */
	public static function client_update( $req, $message, $new_status ) {
		$action_needed = in_array( $new_status ? $new_status : $req->status, array( 'waiting', 'ready' ), true );
		$to            = self::client_recipients( $req->client_id, $action_needed );
		if ( ! $to ) {
			return;
		}
		$button_url = self::request_url( $req );
		if ( 'ready' === $new_status ) {
			$subject = __( 'Ready for you to check', 'webman-hq' );
			/* translators: %s request title */
			$body    = self::p( sprintf( __( 'We\'ve finished "%s".', 'webman-hq' ), $req->title ) );
			$checks = WHQ_Checks::get( $req->id );
			if ( count( $checks ) > 1 ) {
				$todo  = array_filter( $checks, function ( $it ) {
					return 'ok' !== $it->status;
				} );
				$body .= self::p( sprintf(
					/* translators: %d number of pages */
					_n( 'There\'s %d page for you to check:', 'There are %d pages for you to check:', count( $todo ), 'webman-hq' ),
					count( $todo )
				) );
				$list = '';
				foreach ( WHQ_Checks::grouped( $todo ) as $grp => $its ) {
					if ( '' !== $grp ) {
						$list .= '<p style="margin:12px 0 4px;font-weight:700">' . esc_html( $grp ) . '</p>';
					}
					$list .= '<ul style="margin:0 0 8px;padding-left:20px">';
					foreach ( $its as $it ) {
						$list .= '<li style="margin:0 0 4px"><a href="' . esc_url( $it->url ) . '" style="color:#111827">' . esc_html( $it->title ) . '</a></li>';
					}
					$list .= '</ul>';
				}
				$body  .= '<div style="margin:0 0 16px">' . $list . '</div>';
				$body  .= self::p( __( 'Open each page, then tap "Looks good" or "Needs changes" next to it in HQ. You can do a few at a time.', 'webman-hq' ) );
				$button = __( 'Check and sign off', 'webman-hq' );
			} elseif ( $req->check_url ) {
				$body      .= self::p( __( 'Tap the button to see it. When you\'ve had a look, let us know if it\'s all good or what to change.', 'webman-hq' ) );
				$button     = __( 'Take a look', 'webman-hq' );
				$button_url = $req->check_url;
				$tail       = '<p style="margin:0 0 16px;font-size:14px;color:#6B7280">' . esc_html__( 'Link:', 'webman-hq' ) . ' <a href="' . esc_url( $req->check_url ) . '" style="color:#374151">' . esc_html( $req->check_url ) . '</a><br>'
					. esc_html__( 'All good, or need changes?', 'webman-hq' ) . ' <a href="' . esc_url( self::request_url( $req ) ) . '" style="color:#111827;font-weight:600">' . esc_html__( 'Let us know in HQ', 'webman-hq' ) . '</a></p>';
			} else {
				$body  .= self::p( __( 'Please take a look and let us know if it\'s all good or what to change.', 'webman-hq' ) );
				$button = __( 'Let us know', 'webman-hq' );
			}
		} elseif ( 'done' === $new_status ) {
			$subject = __( 'Request done', 'webman-hq' );
			/* translators: %s request title */
			$body    = self::p( sprintf( __( '"%s" is done and closed. Just reply if anything else is needed.', 'webman-hq' ), $req->title ) );
			$button  = __( 'View request', 'webman-hq' );
		} else {
			$subject = __( 'Update on your request', 'webman-hq' );
			/* translators: %s request title */
			$body    = self::p( sprintf( __( 'There\'s an update on "%s".', 'webman-hq' ), $req->title ) );
			if ( $new_status ) {
				/* translators: %s status label */
				$body .= self::p( sprintf( __( 'Status: %s', 'webman-hq' ), whq_status_label( $new_status ) ) );
			}
			$button = __( 'View update', 'webman-hq' );
		}
		if ( $message ) {
			$body .= self::quote_block( $message );
		}
		$html_after = isset( $tail ) ? $tail : '';
		self::send( $to, $subject, $subject, $body, $button, $button_url, $req, 'client', true, $html_after );
	}

	public static function client_quote( $req ) {
		$to = self::client_recipients( $req->client_id, true );
		if ( ! $to ) {
			return;
		}
		/* translators: 1: request title, 2: amount */
		$body = self::p( sprintf( __( 'Your quote for "%1$s" is %2$s.', 'webman-hq' ), $req->title, whq_money( $req->quote_amount ) ) );
		if ( $req->quote_text ) {
			$body .= self::quote_block( $req->quote_text );
		}
		$body .= self::p( __( 'Tap the button to approve it or ask a question.', 'webman-hq' ) );
		self::send( $to, __( 'Your quote is ready', 'webman-hq' ), __( 'Your quote is ready', 'webman-hq' ), $body, __( 'Review quote', 'webman-hq' ), self::request_url( $req ), $req );
	}

	/* ---------- Emails to us ---------- */

	private static function admin_to() {
		$email = WHQ_Settings::get( 'notify_email' );
		return is_email( $email ) ? $email : get_option( 'admin_email' );
	}

	private static function admin_url_for( $req ) {
		return admin_url( 'admin.php?page=whq-inbox&id=' . (int) $req->id );
	}

	private static function client_name( $req ) {
		$client = WHQ_DB::get_client( $req->client_id );
		return $client ? $client->business_name : __( 'A client', 'webman-hq' );
	}

	/** Links the client shared, for emails to us (with a WeTransfer expiry warning). */
	private static function links_block( $request_id, $message_id ) {
		$grouped = WHQ_Files::for_request( $request_id );
		$links   = array_filter( $grouped[ (int) $message_id ] ?? array(), array( 'WHQ_Files', 'is_link' ) );
		if ( ! $links ) {
			return '';
		}
		$html = '<p style="margin:0 0 8px"><strong>' . esc_html__( 'Shared links:', 'webman-hq' ) . '</strong></p><ul style="margin:0 0 16px;padding-left:20px">';
		$wt   = false;
		foreach ( $links as $link ) {
			$html .= '<li><a href="' . esc_url( $link->link_url ) . '">' . esc_html( $link->original_name ) . '</a></li>';
			$wt    = $wt || WHQ_Files::is_wetransfer( $link );
		}
		$html .= '</ul>';
		if ( $wt ) {
			$html .= '<p style="margin:0 0 16px;padding:10px 14px;background:#FEF3C7;color:#92400E;border-radius:8px">' . esc_html__( 'WeTransfer links expire after a few days. Download the files soon.', 'webman-hq' ) . '</p>';
		}
		return $html;
	}

	public static function admin_new_request( $req ) {
		$urg   = whq_urgencies();
		$body  = self::p( sprintf(
			/* translators: 1: client, 2: urgency */
			'email' === $req->source ? __( '%1$s sent a new request by email (%2$s):', 'webman-hq' ) : __( '%1$s sent a new request (%2$s):', 'webman-hq' ),
			self::client_name( $req ),
			$urg[ $req->urgency ] ?? $req->urgency
		) );
		$body .= self::quote_block( $req->description );
		$body .= self::links_block( $req->id, 0 );
		$prefix = 'urgent' === $req->urgency ? '[URGENT] ' : '';
		/* translators: 1: client, 2: title */
		self::send( self::admin_to(), $prefix . sprintf( __( 'New request from %1$s: %2$s', 'webman-hq' ), self::client_name( $req ), $req->title ), __( 'New request', 'webman-hq' ), $body, __( 'Open in HQ', 'webman-hq' ), self::admin_url_for( $req ), $req, 'admin' );
	}

	public static function admin_client_reply( $req, $message, $message_id = 0, $channel = 'portal' ) {
		$body = self::p( sprintf(
			/* translators: 1: client, 2: title */
			'email' === $channel ? __( '%1$s replied by email on "%2$s":', 'webman-hq' ) : __( '%1$s replied on "%2$s":', 'webman-hq' ),
			self::client_name( $req ),
			$req->title
		) );
		if ( $message ) {
			$body .= self::quote_block( $message );
		}
		$body .= self::transcripts( $req->id, (int) $message_id, '' );
		if ( $message_id ) {
			$body .= self::links_block( $req->id, $message_id );
		}
		/* translators: %s client */
		self::send( self::admin_to(), sprintf( __( 'Reply from %s', 'webman-hq' ), self::client_name( $req ) ), __( 'New reply', 'webman-hq' ), $body, __( 'Open in HQ', 'webman-hq' ), self::admin_url_for( $req ), $req, 'admin' );
	}

	public static function admin_quote_approved( $req ) {
		/* translators: 1: client, 2: amount, 3: title */
		$body = self::p( sprintf( __( '%1$s approved your %2$s quote for "%3$s". It\'s now In progress.', 'webman-hq' ), self::client_name( $req ), whq_money( $req->quote_amount ), $req->title ) );
		/* translators: %s client */
		self::send( self::admin_to(), sprintf( __( 'Quote approved by %s', 'webman-hq' ), self::client_name( $req ) ), __( 'Quote approved', 'webman-hq' ), $body, __( 'Open in HQ', 'webman-hq' ), self::admin_url_for( $req ), $req, 'admin' );
	}

	public static function admin_client_closed( $req ) {
		/* translators: 1: client, 2: title */
		$body = self::p( sprintf( __( '%1$s checked "%2$s" and marked it done.', 'webman-hq' ), self::client_name( $req ), $req->title ) );
		/* translators: %s title */
		self::send( self::admin_to(), sprintf( __( 'Signed off: %s', 'webman-hq' ), $req->title ), __( 'Request signed off', 'webman-hq' ), $body, __( 'Open in HQ', 'webman-hq' ), self::admin_url_for( $req ), $req, 'admin' );
	}
}
