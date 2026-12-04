<?php
/**
 * Data access for clients, sites, requests, messages and activity.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_DB {

	public static function table( $name ) {
		global $wpdb;
		return $wpdb->prefix . 'whq_' . $name;
	}

	public static function now() {
		return current_time( 'mysql', true );
	}

	/* ---------- Clients ---------- */

	public static function create_client( array $data ) {
		global $wpdb;
		$wpdb->insert( self::table( 'clients' ), array(
			'business_name' => sanitize_text_field( $data['business_name'] ?? '' ),
			'phone'         => sanitize_text_field( $data['phone'] ?? '' ),
			'address'       => sanitize_textarea_field( $data['address'] ?? '' ),
			'notes'         => sanitize_textarea_field( $data['notes'] ?? '' ),
			'created_at'    => self::now(),
		) );
		return (int) $wpdb->insert_id;
	}

	public static function update_client( $id, array $data ) {
		global $wpdb;
		$fields = array();
		foreach ( array( 'business_name', 'phone' ) as $f ) {
			if ( isset( $data[ $f ] ) ) {
				$fields[ $f ] = sanitize_text_field( $data[ $f ] );
			}
		}
		foreach ( array( 'address', 'notes' ) as $f ) {
			if ( isset( $data[ $f ] ) ) {
				$fields[ $f ] = sanitize_textarea_field( $data[ $f ] );
			}
		}
		if ( $fields ) {
			$wpdb->update( self::table( 'clients' ), $fields, array( 'id' => (int) $id ) );
		}
	}

	public static function get_client( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'clients' ) . ' WHERE id = %d', $id ) );
	}

	public static function get_clients() {
		global $wpdb;
		return $wpdb->get_results( 'SELECT * FROM ' . self::table( 'clients' ) . ' ORDER BY business_name ASC' );
	}

	/** WordPress users linked to a client. */
	public static function get_client_users( $client_id ) {
		return get_users( array(
			'meta_key'   => 'whq_client_id',
			'meta_value' => (int) $client_id,
			'orderby'    => 'registered',
		) );
	}

	/* ---------- Sites ---------- */

	public static function add_site( $client_id, $name, $url ) {
		global $wpdb;
		$wpdb->insert( self::table( 'sites' ), array(
			'client_id'  => (int) $client_id,
			'name'       => sanitize_text_field( $name ),
			'url'        => esc_url_raw( $url ),
			'created_at' => self::now(),
		) );
		return (int) $wpdb->insert_id;
	}

	public static function get_sites( $client_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'sites' ) . ' WHERE client_id = %d ORDER BY id ASC', $client_id ) );
	}

	public static function get_site( $id ) {
		global $wpdb;
		static $cache = array();
		$id = (int) $id;
		if ( ! array_key_exists( $id, $cache ) ) {
			$cache[ $id ] = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'sites' ) . ' WHERE id = %d', $id ) );
		}
		return $cache[ $id ];
	}

	public static function delete_site( $id ) {
		global $wpdb;
		// Note: get_site() caches per request; deletes redirect straight away, so no stale reads.
		$wpdb->delete( self::table( 'sites' ), array( 'id' => (int) $id ) );
	}

	/** Display label for a site: its name, else its domain. */
	public static function site_label( $site ) {
		if ( ! $site ) {
			return '';
		}
		if ( $site->name ) {
			return $site->name;
		}
		$host = wp_parse_url( $site->url, PHP_URL_HOST );
		return $host ? preg_replace( '/^www\./', '', $host ) : $site->url;
	}

	/* ---------- Requests ---------- */

	public static function insert_request( array $data ) {
		global $wpdb;
		$now = self::now();
		$wpdb->insert( self::table( 'requests' ), array(
			'client_id'   => (int) $data['client_id'],
			'site_id'     => (int) ( $data['site_id'] ?? 0 ),
			'user_id'     => (int) ( $data['user_id'] ?? 0 ),
			'title'       => mb_substr( sanitize_text_field( $data['title'] ?? '' ), 0, 190 ),
			'type'        => sanitize_key( $data['type'] ?? 'other' ),
			'description' => sanitize_textarea_field( $data['description'] ?? '' ),
			'urgency'     => sanitize_key( $data['urgency'] ?? 'no_rush' ),
			'status'      => sanitize_key( $data['status'] ?? 'received' ),
			'source'      => sanitize_key( $data['source'] ?? 'portal' ),
			'last_actor'  => sanitize_key( $data['last_actor'] ?? 'client' ),
			'created_at'  => $now,
			'updated_at'  => $now,
		) );
		return (int) $wpdb->insert_id;
	}

	public static function update_request( $id, array $fields ) {
		global $wpdb;
		$fields['updated_at'] = self::now();
		return $wpdb->update( self::table( 'requests' ), $fields, array( 'id' => (int) $id ) );
	}

	public static function get_request( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::table( 'requests' ) . ' WHERE id = %d', $id ) );
	}

	/**
	 * Query requests.
	 *
	 * @param array $args client_id, statuses (array), orderby, limit.
	 */
	public static function get_requests( array $args = array() ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $args['client_id'] ) ) {
			$where[]  = 'client_id = %d';
			$params[] = (int) $args['client_id'];
		}
		if ( ! empty( $args['statuses'] ) ) {
			$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $args['statuses'] ), '%s' ) ) . ')';
			$params  = array_merge( $params, array_values( $args['statuses'] ) );
		}
		if ( ! empty( $args['site_id'] ) ) {
			$where[]  = 'site_id = %d';
			$params[] = (int) $args['site_id'];
		}
		if ( ! empty( $args['last_actor'] ) ) {
			$where[]  = 'last_actor = %s';
			$params[] = $args['last_actor'];
		}
		$order = 'updated_at DESC';
		if ( ! empty( $args['urgent_first'] ) ) {
			$order = "CASE urgency WHEN 'urgent' THEN 0 WHEN 'this_week' THEN 1 ELSE 2 END ASC, updated_at DESC";
		}
		$limit = ! empty( $args['limit'] ) ? ' LIMIT ' . (int) $args['limit'] : '';
		$sql   = 'SELECT * FROM ' . self::table( 'requests' ) . ' WHERE ' . implode( ' AND ', $where ) . " ORDER BY $order" . $limit;
		return $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql );
	}

	public static function count_requests( array $args = array() ) {
		return count( self::get_requests( $args ) );
	}

	/* ---------- Messages ---------- */

	public static function add_message( $request_id, $user_id, $author_type, $body, $internal = false, $channel = 'portal' ) {
		global $wpdb;
		$wpdb->insert( self::table( 'messages' ), array(
			'request_id'  => (int) $request_id,
			'user_id'     => (int) $user_id,
			'author_type' => sanitize_key( $author_type ),
			'body'        => sanitize_textarea_field( $body ),
			'is_internal' => $internal ? 1 : 0,
			'channel'     => sanitize_key( $channel ),
			'created_at'  => self::now(),
		) );
		return (int) $wpdb->insert_id;
	}

	public static function get_messages( $request_id, $include_internal = false ) {
		global $wpdb;
		$sql = 'SELECT * FROM ' . self::table( 'messages' ) . ' WHERE request_id = %d' . ( $include_internal ? '' : ' AND is_internal = 0' ) . ' ORDER BY id ASC';
		return $wpdb->get_results( $wpdb->prepare( $sql, $request_id ) );
	}

	/* ---------- Activity ---------- */

	public static function log( $client_id, $request_id, $type, $summary, $client_visible = true ) {
		global $wpdb;
		$wpdb->insert( self::table( 'activity' ), array(
			'client_id'      => (int) $client_id,
			'request_id'     => (int) $request_id,
			'user_id'        => get_current_user_id(),
			'type'           => sanitize_key( $type ),
			'summary'        => mb_substr( sanitize_text_field( $summary ), 0, 255 ),
			'client_visible' => $client_visible ? 1 : 0,
			'created_at'     => self::now(),
		) );
	}

	public static function get_activity( $client_id, $limit = 5 ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM ' . self::table( 'activity' ) . ' WHERE client_id = %d AND client_visible = 1 ORDER BY id DESC LIMIT %d',
			$client_id,
			$limit
		) );
	}
}
