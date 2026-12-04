<?php
/**
 * Pages to check: when work is "Ready to check", you can list one or many pages
 * (grouped under headings like "Blogs"). The client marks each one "Looks good"
 * or "Needs changes" with a note, then taps Send: all good closes the request;
 * any changes come to you and put it back In progress. Nothing is sent before Send.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Checks {

	/**
	 * Turn pasted text into items. Lines with a link are pages; other lines are
	 * headings for the pages below them. "Title - https://..." keeps the title.
	 *
	 * @return array<int,array{group:string,title:string,url:string}>
	 */
	public static function parse( $text ) {
		$items = array();
		$group = '';
		$seen  = array();
		foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( preg_match( '#((?:https?://|www\.)[^\s<>"\']+|[a-z0-9-]+(?:\.[a-z0-9-]+)+/[^\s<>"\']*)#i', $line, $m ) ) {
				$url = whq_clean_url( rtrim( $m[1], '.,;:)' ) );
				if ( ! $url || isset( $seen[ $url ] ) ) {
					continue;
				}
				$seen[ $url ] = true;
				$label        = trim( str_replace( $m[1], '', $line ) );
				$label        = trim( preg_replace( '/^(\d+[.)]|[-*•–])\s*/u', '', $label ), " \t-–:|" );
				$items[]      = array(
					'group' => $group,
					'title' => '' !== $label ? mb_substr( $label, 0, 190 ) : self::title_from_url( $url ),
					'url'   => $url,
				);
			} else {
				// A heading line: drop list markers and stray brackets/colons, e.g. "Blogs (" -> "Blogs".
				$h = trim( preg_replace( '/^(\d+[.)]|[-*•–])\s*/u', '', $line ) );
				$h = trim( preg_replace( '/[\s(\[:]+$/u', '', $h ) );
				$group = mb_substr( $h, 0, 100 );
			}
			if ( count( $items ) >= 100 ) {
				break;
			}
		}
		return $items;
	}

	/** "…/blog/why-hire-an-event-producer" -> "Why hire an event producer". */
	public static function title_from_url( $url ) {
		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		if ( '' === $path ) {
			return __( 'Home page', 'webman-hq' );
		}
		$slug = basename( $path );
		$slug = preg_replace( '/\.(html?|php)$/i', '', $slug );
		$text = trim( str_replace( array( '-', '_' ), ' ', urldecode( $slug ) ) );
		return '' === $text ? $url : ucfirst( $text );
	}

	/**
	 * Save the list for a request. Pages already marked "Looks good" with the same
	 * link stay approved; everything else goes back to "to check".
	 */
	public static function set_list( $request_id, array $items ) {
		global $wpdb;
		$t   = WHQ_DB::table( 'checks' );
		$old = array();
		foreach ( self::get( $request_id ) as $row ) {
			$old[ $row->url ] = $row;
		}
		$wpdb->delete( $t, array( 'request_id' => (int) $request_id ) );
		foreach ( array_values( $items ) as $i => $item ) {
			$keep = isset( $old[ $item['url'] ] ) && 'ok' === $old[ $item['url'] ]->status;
			$wpdb->insert( $t, array(
				'request_id' => (int) $request_id,
				'sort'       => $i,
				'grp'        => $item['group'],
				'title'      => $item['title'],
				'url'        => $item['url'],
				'status'     => $keep ? 'ok' : 'pending',
				'comment'    => '',
				'updated_at' => WHQ_DB::now(),
			) );
		}
	}

	public static function get( $request_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . WHQ_DB::table( 'checks' ) . ' WHERE request_id = %d ORDER BY sort ASC', $request_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	public static function get_item( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . WHQ_DB::table( 'checks' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/** @return array{total:int,ok:int,changes:int,pending:int} */
	public static function counts( $items ) {
		$c = array( 'total' => count( $items ), 'ok' => 0, 'changes' => 0, 'pending' => 0 );
		foreach ( $items as $it ) {
			$c[ $it->status ] = ( $c[ $it->status ] ?? 0 ) + 1;
		}
		return $c;
	}

	/** Items grouped by heading, keeping order. */
	public static function grouped( $items ) {
		$out = array();
		foreach ( $items as $it ) {
			$out[ $it->grp ][] = $it;
		}
		return $out;
	}

	/**
	 * The client marks one page.
	 *
	 * @param string $verdict 'ok' or 'changes'.
	 * @return array|WP_Error
	 */
	public static function client_mark( $req, $user_id, $item_id, $verdict, $comment ) {
		$item = self::get_item( $item_id );
		if ( ! $item || (int) $item->request_id !== (int) $req->id ) {
			return new WP_Error( 'no_item', __( 'That page isn\'t part of this request.', 'webman-hq' ) );
		}
		if ( 'ready' !== $req->status ) {
			return new WP_Error( 'not_ready', __( 'This request isn\'t waiting for you to check it any more.', 'webman-hq' ) );
		}
		$comment = trim( sanitize_textarea_field( $comment ) );
		if ( 'changes' === $verdict && '' === $comment ) {
			return new WP_Error( 'empty', __( 'Please tell us what needs changing on this page.', 'webman-hq' ) );
		}
		global $wpdb;
		$wpdb->update( WHQ_DB::table( 'checks' ), array(
			'status'     => 'changes' === $verdict ? 'changes' : 'ok',
			'comment'    => 'changes' === $verdict ? $comment : '',
			'updated_at' => WHQ_DB::now(),
		), array( 'id' => (int) $item->id ) );
		return array( 'finished' => false, 'result' => 'saved' ); // Nothing is sent until they tap Send.
	}

	/** "Everything else looks good": approve every page still to check. */
	public static function client_all_ok( $req, $user_id ) {
		if ( 'ready' !== $req->status ) {
			return new WP_Error( 'not_ready', __( 'This request isn\'t waiting for you to check it any more.', 'webman-hq' ) );
		}
		global $wpdb;
		$wpdb->update( WHQ_DB::table( 'checks' ), array( 'status' => 'ok', 'updated_at' => WHQ_DB::now() ), array( 'request_id' => (int) $req->id, 'status' => 'pending' ) );
		return array( 'finished' => false, 'result' => 'all_marked' );
	}

	/**
	 * When nothing is left to check: all good -> done; otherwise the change notes go
	 * to us in one message and the request goes back to In progress.
	 * $send_now sends the notes so far even if some pages are still to check.
	 *
	 * @return array{finished:bool,result:string}
	 */
	public static function maybe_finish( $req, $user_id, $send_now = false ) {
		$items = self::get( $req->id );
		$c     = self::counts( $items );
		if ( $c['pending'] > 0 && ! $send_now ) {
			return array( 'finished' => false, 'result' => 'saved' );
		}
		if ( 0 === $c['changes'] ) {
			if ( $c['pending'] > 0 ) {
				return array( 'finished' => false, 'result' => 'nothing_to_send' );
			}
			WHQ_Requests::client_close( WHQ_DB::get_request( $req->id ), $user_id );
			return array( 'finished' => true, 'result' => 'done' );
		}

		// One message with every change note, so it reads well in the thread and email.
		$lines = array();
		foreach ( $items as $it ) {
			if ( 'changes' === $it->status ) {
				$lines[] = '• ' . $it->title . ' (' . $it->url . ")\n  " . str_replace( "\n", "\n  ", $it->comment );
			}
		}
		$intro = sprintf(
			/* translators: 1: pages needing changes, 2: pages approved, 3: total */
			_n( 'Checked the pages: %1$d needs changes, %2$d of %3$d look good.', 'Checked the pages: %1$d need changes, %2$d of %3$d look good.', $c['changes'], 'webman-hq' ),
			$c['changes'],
			$c['ok'],
			$c['total']
		);
		if ( $c['pending'] ) {
			/* translators: %d pages not checked yet */
			$intro .= ' ' . sprintf( _n( '%d still to check.', '%d still to check.', $c['pending'], 'webman-hq' ), $c['pending'] );
		}
		$body   = $intro . "\n\n" . implode( "\n\n", $lines );
		$msg_id = WHQ_DB::add_message( $req->id, $user_id, 'client', $body );
		WHQ_DB::update_request( $req->id, array( 'status' => 'in_progress', 'last_actor' => 'client' ) );
		/* translators: %s request title */
		WHQ_DB::log( $req->client_id, $req->id, 'check_feedback', sprintf( __( 'You sent changes for: %s', 'webman-hq' ), $req->title ) );
		WHQ_Mailer::admin_client_reply( WHQ_DB::get_request( $req->id ), $body, $msg_id );
		return array( 'finished' => true, 'result' => 'feedback_sent' );
	}
}
