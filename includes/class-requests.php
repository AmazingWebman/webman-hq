<?php
/**
 * Request actions shared by the portal and the admin screens.
 * Each action updates data, logs activity and sends the right emails.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Requests {

	/**
	 * Client creates a request.
	 *
	 * @return int|WP_Error Request ID.
	 */
	/** Was a voice note recorded in HQ sent with this form? */
	private static function has_voice_note() {
		foreach ( (array) ( $_FILES['whq_files']['name'] ?? array() ) as $name ) { // phpcs:ignore WordPress.Security
			if ( preg_match( '/^voice-note/i', (string) $name ) ) {
				return true;
			}
		}
		return false;
	}

	public static function client_create( $user_id, array $input, array $extra = array() ) {
		$channel = $extra['channel'] ?? 'portal';
		$client_id = whq_user_client_id( $user_id );
		if ( ! $client_id ) {
			return new WP_Error( 'no_client', __( 'Your account is not linked to a client yet.', 'webman-hq' ) );
		}
		$description = trim( (string) ( $input['description'] ?? '' ) );
		if ( '' === $description && self::has_voice_note() ) {
			$description = __( 'Voice note (have a listen below).', 'webman-hq' );
			$input['title'] = $input['title'] ?? __( 'Voice note request', 'webman-hq' );
		}
		if ( '' === $description ) {
			return new WP_Error( 'empty', __( 'Please tell us what you need.', 'webman-hq' ) );
		}
		$types     = whq_request_types();
		$urgencies = whq_urgencies();
		$type      = isset( $types[ $input['type'] ?? '' ] ) ? $input['type'] : 'other';
		$urgency   = isset( $urgencies[ $input['urgency'] ?? '' ] ) ? $input['urgency'] : 'no_rush';

		// Only allow a site that belongs to this client.
		$site_id = 0;
		$sites   = WHQ_DB::get_sites( $client_id );
		foreach ( $sites as $site ) {
			if ( (int) $site->id === (int) ( $input['site_id'] ?? 0 ) ) {
				$site_id = (int) $site->id;
			}
		}
		if ( ! $site_id && 1 === count( $sites ) ) {
			$site_id = (int) $sites[0]->id;
		}

		$id = WHQ_DB::insert_request( array(
			'client_id'   => $client_id,
			'site_id'     => $site_id,
			'user_id'     => $user_id,
			'title'       => ! empty( $input['title'] ) ? mb_substr( sanitize_text_field( $input['title'] ), 0, 190 ) : whq_title_from_text( $description ),
			'type'        => $type,
			'description' => $description,
			'urgency'     => $urgency,
			'source'      => 'email' === $channel ? 'email' : 'portal',
			'last_actor'  => 'client',
		) );
		if ( ! $id ) {
			return new WP_Error( 'db', __( 'Something went wrong saving your request. Please try again.', 'webman-hq' ) );
		}

		$files = WHQ_Files::attach( $extra, $client_id, $id, 0, $user_id );
		$links = WHQ_Files::add_links( $input['links'] ?? '', $client_id, $id );
		// A voice-only request: use what they said as the request text and title.
		if ( __( 'Voice note (have a listen below).', 'webman-hq' ) === $description ) {
			$said = implode( "\n\n", WHQ_Transcribe::for_message( $id, 0 ) );
			if ( '' !== trim( $said ) ) {
				WHQ_DB::update_request( $id, array(
					'description' => $said,
					'title'       => mb_substr( whq_title_from_text( $said ), 0, 190 ),
				) );
			}
		}
		$req   = WHQ_DB::get_request( $id );
		/* translators: %s request title */
		WHQ_DB::log( $client_id, $id, 'created', sprintf( __( 'You asked for: %s', 'webman-hq' ), $req->title ) );
		WHQ_Mailer::request_received( $req, $user_id );
		WHQ_Mailer::admin_new_request( $req );

		return array( 'id' => $id, 'file_errors' => array_merge( $files['errors'], $links['errors'] ) );
	}

	/** Client adds a message to their request. */
	public static function client_reply( $req, $user_id, $body, $links = '', array $extra = array() ) {
		$body      = trim( (string) $body );
		$links     = trim( (string) $links );
		$channel   = $extra['channel'] ?? 'portal';
		$has_files = ! empty( $extra['attachments'] ) || ! empty( $_FILES['whq_files']['name'][0] ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by caller.
		if ( '' === $body && ! $has_files && '' === $links ) {
			return new WP_Error( 'empty', __( 'Please write a message, add a file or share a link.', 'webman-hq' ) );
		}
		$msg_id = WHQ_DB::add_message( $req->id, $user_id, 'client', $body, false, $channel );
		$files  = WHQ_Files::attach( $extra, $req->client_id, $req->id, $msg_id, $user_id );
		$linked = WHQ_Files::add_links( $links, $req->client_id, $req->id, $msg_id );
		$files['errors'] = array_merge( $files['errors'], $linked['errors'] );

		$fields = array( 'last_actor' => 'client' );
		// A client reply on a finished or "waiting on you" request puts it back with us.
		if ( in_array( $req->status, array( 'waiting', 'ready', 'done' ), true ) && 'pending' !== $req->quote_status ) {
			$fields['status']    = 'in_progress';
			$fields['closed_at'] = null;
		}
		WHQ_DB::update_request( $req->id, $fields );
		/* translators: %s request title */
		WHQ_DB::log( $req->client_id, $req->id, 'client_reply', sprintf( __( 'You replied on: %s', 'webman-hq' ), $req->title ) );
		WHQ_Mailer::admin_client_reply( WHQ_DB::get_request( $req->id ), $body, $msg_id, $channel );
		return array( 'file_errors' => $files['errors'] );
	}

	/** Client approves a quote. */
	public static function client_approve_quote( $req, $user_id ) {
		if ( 'pending' !== $req->quote_status ) {
			return new WP_Error( 'no_quote', __( 'There is no quote waiting for approval.', 'webman-hq' ) );
		}
		WHQ_DB::update_request( $req->id, array(
			'quote_status' => 'approved',
			'status'       => 'in_progress',
			'last_actor'   => 'client',
		) );
		/* translators: %s amount */
		WHQ_DB::add_message( $req->id, $user_id, 'system', sprintf( __( 'Quote of %s approved.', 'webman-hq' ), whq_money( $req->quote_amount ) ) );
		/* translators: 1: amount, 2: request title */
		WHQ_DB::log( $req->client_id, $req->id, 'quote_approved', sprintf( __( 'You approved the %1$s quote for: %2$s', 'webman-hq' ), whq_money( $req->quote_amount ), $req->title ) );
		WHQ_Mailer::admin_quote_approved( WHQ_DB::get_request( $req->id ) );
		return true;
	}

	/** Client confirms finished work ("Looks good"). */
	public static function client_close( $req, $user_id ) {
		if ( 'ready' !== $req->status ) {
			return new WP_Error( 'not_ready', __( 'This request is not ready to check yet.', 'webman-hq' ) );
		}
		WHQ_DB::update_request( $req->id, array(
			'status'     => 'done',
			'closed_at'  => WHQ_DB::now(),
			'last_actor' => 'client',
		) );
		global $wpdb;
		$wpdb->update( WHQ_DB::table( 'checks' ), array( 'status' => 'ok', 'updated_at' => WHQ_DB::now() ), array( 'request_id' => (int) $req->id, 'status' => 'pending' ) );
		WHQ_DB::add_message( $req->id, $user_id, 'system', __( 'Marked as done.', 'webman-hq' ) );
		/* translators: %s request title */
		WHQ_DB::log( $req->client_id, $req->id, 'closed', sprintf( __( 'Done: %s', 'webman-hq' ), $req->title ) );
		WHQ_Mailer::admin_client_closed( WHQ_DB::get_request( $req->id ) );
		return true;
	}

	/**
	 * Admin replies and/or changes status.
	 *
	 * @param string $new_status '' to keep the current status.
	 */
	public static function admin_reply( $req, $user_id, $body, $internal, $new_status, $links = '', array $extra = array() ) {
		$body     = trim( (string) $body );
		$links    = trim( (string) $links );
		$statuses = whq_statuses();
		$changed  = $new_status && isset( $statuses[ $new_status ] ) && ( $new_status !== $req->status || ( 'ready' === $new_status && isset( $extra['check_list'] ) ) );
		$has_files = ! empty( $extra['attachments'] ) || ! empty( $_FILES['whq_files']['name'][0] ); // phpcs:ignore WordPress.Security.NonceVerification -- checked by caller.

		$msg_id = 0;
		$errors = array();
		if ( '' !== $body || $has_files || '' !== $links ) {
			$msg_id = WHQ_DB::add_message( $req->id, $user_id, 'admin', $body, $internal, $extra['channel'] ?? 'portal' );
			$files  = WHQ_Files::attach( $extra, $req->client_id, $req->id, $msg_id, $user_id, $internal );
			$linked = WHQ_Files::add_links( $links, $req->client_id, $req->id, $msg_id, $internal );
			$errors = array_merge( $files['errors'], $linked['errors'] );
		}

		$fields = array();
		if ( $msg_id && ! $internal ) {
			$fields['last_actor'] = 'admin';
		}
		if ( 'ready' === $new_status && isset( $extra['check_list'] ) ) {
			$items = WHQ_Checks::parse( $extra['check_list'] );
			WHQ_Checks::set_list( $req->id, $items );
			$fields['check_url'] = 1 === count( $items ) ? $items[0]['url'] : '';
		}
		if ( $changed ) {
			$fields['status']    = $new_status;
			$fields['closed_at'] = 'done' === $new_status ? WHQ_DB::now() : null;
			$fields['last_actor'] = 'admin';
		}
		if ( $fields ) {
			WHQ_DB::update_request( $req->id, $fields );
		}

		$fresh = WHQ_DB::get_request( $req->id );
		if ( $changed ) {
			/* translators: 1: request title, 2: status */
			WHQ_DB::log( $req->client_id, $req->id, 'status', sprintf( __( '%1$s is now: %2$s', 'webman-hq' ), $req->title, whq_status_label( $new_status ) ) );
		} elseif ( $msg_id && ! $internal ) {
			/* translators: %s request title */
			WHQ_DB::log( $req->client_id, $req->id, 'admin_reply', sprintf( __( 'New reply on: %s', 'webman-hq' ), $req->title ) );
		}

		if ( ( $msg_id && ! $internal ) || $changed ) {
			WHQ_Mailer::client_update( $fresh, $internal ? '' : $body, $changed ? $new_status : '' );
		}
		return array( 'file_errors' => $errors );
	}

	/** Admin sends a quote. */
	public static function admin_send_quote( $req, $user_id, $amount, $text ) {
		$amount = round( (float) $amount, 2 );
		if ( $amount <= 0 ) {
			return new WP_Error( 'amount', __( 'Enter a quote amount above zero.', 'webman-hq' ) );
		}
		WHQ_DB::update_request( $req->id, array(
			'quote_amount' => $amount,
			'quote_text'   => sanitize_textarea_field( $text ),
			'quote_status' => 'pending',
			'status'       => 'waiting',
			'last_actor'   => 'admin',
		) );
		/* translators: %s amount */
		WHQ_DB::add_message( $req->id, $user_id, 'system', sprintf( __( 'Quote sent: %s', 'webman-hq' ), whq_money( $amount ) ) );
		/* translators: 1: amount, 2: request title */
		WHQ_DB::log( $req->client_id, $req->id, 'quote', sprintf( __( 'Quote ready (%1$s): %2$s', 'webman-hq' ), whq_money( $amount ), $req->title ) );
		WHQ_Mailer::client_quote( WHQ_DB::get_request( $req->id ) );
		return true;
	}

	/** Admin creates a request on a client's behalf (e.g. from a phone call). */
	/**
	 * A request you add for a client (from a call, meeting, WhatsApp or email).
	 *
	 * @return array{id:int,notified:bool,file_errors:string[]}
	 */
	public static function admin_create( $client_id, $site_id, $title, $description, $urgency, array $opts = array() ) {
		$source = $opts['source'] ?? 'admin';
		$source = whq_is_admin_source( $source ) ? $source : 'admin';
		$type   = $opts['type'] ?? 'other';
		$type   = array_key_exists( $type, whq_request_types() ) ? $type : 'other';
		$status = in_array( $opts['status'] ?? '', array( 'received', 'in_progress' ), true ) ? $opts['status'] : 'received';
		$id     = WHQ_DB::insert_request( array(
			'client_id'   => $client_id,
			'site_id'     => $site_id,
			'user_id'     => get_current_user_id(),
			'title'       => $title ? $title : whq_title_from_text( $description ),
			'type'        => $type,
			'description' => $description,
			'urgency'     => $urgency,
			'status'      => $status,
			'source'      => $source,
			'last_actor'  => 'admin',
		) );
		$out = array( 'id' => (int) $id, 'notified' => false, 'file_errors' => array() );
		if ( ! $id ) {
			return $out;
		}
		$files              = WHQ_Files::handle_uploads( 'whq_files', $client_id, $id );
		$out['file_errors'] = $files['errors'];
		WHQ_Files::add_links( $opts['links'] ?? '', $client_id, $id );
		$req = WHQ_DB::get_request( $id );
		/* translators: %s request title */
		WHQ_DB::log( $client_id, $id, 'created', sprintf( __( 'New request added: %s', 'webman-hq' ), $req->title ) );
		if ( ! empty( $opts['notify'] ) ) {
			$out['notified'] = (bool) WHQ_Mailer::request_added_for_client( $req );
		}
		return $out;
	}


	/** Requests that need the client to act. */
	public static function needs_attention( $client_id ) {
		return WHQ_DB::get_requests( array(
			'client_id' => $client_id,
			'statuses'  => array( 'waiting', 'ready' ),
		) );
	}
}
