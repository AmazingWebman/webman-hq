<?php
/**
 * Activation: database tables, client role, private upload folder.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Install {

	public static function activate() {
		self::create_tables();
		self::add_roles();
		WHQ_Files::protect_upload_dir();
		WHQ_Portal::add_rewrite_rules();
		flush_rewrite_rules();
		update_option( 'whq_db_version', WHQ_DB_VERSION );
	}

	public static function deactivate() {
		flush_rewrite_rules();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'whq_db_version' ) !== WHQ_DB_VERSION ) {
			self::create_tables();
			self::add_roles();
			update_option( 'whq_db_version', WHQ_DB_VERSION );
		}
	}

	public static function add_roles() {
		if ( ! get_role( 'hq_client' ) ) {
			add_role( 'hq_client', __( 'HQ Client', 'webman-hq' ), array( 'read' => true ) );
		}
		$admin = get_role( 'administrator' );
		if ( $admin && ! $admin->has_cap( 'whq_manage' ) ) {
			$admin->add_cap( 'whq_manage' );
		}
	}

	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$c = $wpdb->get_charset_collate();
		$p = $wpdb->prefix . 'whq_';

		dbDelta( "CREATE TABLE {$p}clients (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			business_name varchar(190) NOT NULL DEFAULT '',
			phone varchar(50) NOT NULL DEFAULT '',
			address text NULL,
			notes text NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}sites (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			client_id bigint(20) unsigned NOT NULL DEFAULT 0,
			name varchar(190) NOT NULL DEFAULT '',
			url varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY client_id (client_id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}requests (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			client_id bigint(20) unsigned NOT NULL DEFAULT 0,
			site_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			title varchar(190) NOT NULL DEFAULT '',
			type varchar(20) NOT NULL DEFAULT 'other',
			description longtext NULL,
			urgency varchar(20) NOT NULL DEFAULT 'no_rush',
			status varchar(20) NOT NULL DEFAULT 'received',
			quote_amount decimal(10,2) NULL,
			quote_text text NULL,
			quote_status varchar(20) NOT NULL DEFAULT 'none',
			source varchar(20) NOT NULL DEFAULT 'portal',
			check_url varchar(500) NOT NULL DEFAULT '',
			last_actor varchar(10) NOT NULL DEFAULT 'client',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			closed_at datetime NULL,
			PRIMARY KEY  (id),
			KEY client_id (client_id),
			KEY status (status)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}messages (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			request_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			author_type varchar(10) NOT NULL DEFAULT 'client',
			body longtext NULL,
			is_internal tinyint(1) NOT NULL DEFAULT 0,
			channel varchar(20) NOT NULL DEFAULT 'portal',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY request_id (request_id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}files (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			client_id bigint(20) unsigned NOT NULL DEFAULT 0,
			request_id bigint(20) unsigned NOT NULL DEFAULT 0,
			message_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			original_name varchar(255) NOT NULL DEFAULT '',
			stored_name varchar(255) NOT NULL DEFAULT '',
			mime varchar(100) NOT NULL DEFAULT '',
			link_url varchar(500) NOT NULL DEFAULT '',
			size bigint(20) unsigned NOT NULL DEFAULT 0,
			is_internal tinyint(1) NOT NULL DEFAULT 0,
			transcript text NULL,
			transcript_status varchar(10) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY request_id (request_id),
			KEY client_id (client_id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}activity (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			client_id bigint(20) unsigned NOT NULL DEFAULT 0,
			request_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			type varchar(40) NOT NULL DEFAULT '',
			summary varchar(255) NOT NULL DEFAULT '',
			client_visible tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY client_id (client_id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}checks (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			request_id bigint(20) unsigned NOT NULL DEFAULT 0,
			sort int(11) NOT NULL DEFAULT 0,
			grp varchar(100) NOT NULL DEFAULT '',
			title varchar(190) NOT NULL DEFAULT '',
			url varchar(500) NOT NULL DEFAULT '',
			status varchar(10) NOT NULL DEFAULT 'pending',
			comment text NULL,
			updated_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY request_id (request_id)
		) $c;" );

		dbDelta( "CREATE TABLE {$p}tokens (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			token_hash char(64) NOT NULL DEFAULT '',
			expires_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			used_at datetime NULL,
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY token_hash (token_hash)
		) $c;" );
	}
}
