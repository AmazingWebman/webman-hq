<?php
/**
 * Plugin settings with defaults.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Settings {

	const OPTION = 'whq_settings';

	public static function defaults() {
		return array(
			'business_name'   => 'The Amazing Webman',
			'portal_name'     => 'Webman HQ',
			'wordmark'        => 'webman_hq',
			'logo_url'        => '',
			'portal_path'     => '', // '' = portal is the whole site (recommended on hq. subdomain).
			'reply_time'      => '1 working day',
			'notify_email'    => get_option( 'admin_email' ),
			'from_name'       => 'The Amazing Webman',
			'from_email'      => get_option( 'admin_email' ),
			'support_email'   => get_option( 'admin_email' ),
			'accent'          => '#4D7C0F',
			'max_upload_mb'   => 100,
			'stt_provider'    => '',
			'stt_model'       => '',
			'inbound_enabled' => 0,
			'inbound_address' => '',
			'imap_host'       => '',
			'imap_port'       => 993,
			'imap_security'   => 'ssl',
			'imap_user'       => '',
			'imap_verify'     => 1,
		);
	}

	public static function all() {
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function update( array $values ) {
		$current = self::all();
		foreach ( $values as $key => $value ) {
			if ( array_key_exists( $key, $current ) ) {
				$current[ $key ] = $value;
			}
		}
		update_option( self::OPTION, $current );
	}
}
