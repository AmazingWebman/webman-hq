<?php
/**
 * Small shared helpers.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Request statuses: key => [client label, CSS modifier].
 */
function whq_statuses() {
	return array(
		'received'    => array( 'label' => __( 'Received', 'webman-hq' ), 'tone' => 'grey' ),
		'waiting'     => array( 'label' => __( 'Waiting on you', 'webman-hq' ), 'tone' => 'amber' ),
		'in_progress' => array( 'label' => __( 'In progress', 'webman-hq' ), 'tone' => 'blue' ),
		'ready'       => array( 'label' => __( 'Ready to check', 'webman-hq' ), 'tone' => 'purple' ),
		'done'        => array( 'label' => __( 'Done', 'webman-hq' ), 'tone' => 'green' ),
	);
}

function whq_status_label( $status ) {
	$all = whq_statuses();
	return isset( $all[ $status ] ) ? $all[ $status ]['label'] : $status;
}

function whq_status_badge( $status ) {
	$all  = whq_statuses();
	$tone = isset( $all[ $status ] ) ? $all[ $status ]['tone'] : 'grey';
	return '<span class="whq-badge whq-badge--' . esc_attr( $tone ) . '">' . esc_html( whq_status_label( $status ) ) . '</span>';
}

/** Open (not finished) statuses. */
function whq_open_statuses() {
	return array( 'received', 'waiting', 'in_progress', 'ready' );
}

function whq_request_types() {
	return array(
		'change' => __( 'Change something', 'webman-hq' ),
		'fix'    => __( 'Fix something', 'webman-hq' ),
		'new'    => __( 'Add something new', 'webman-hq' ),
		'other'  => __( 'Something else', 'webman-hq' ),
	);
}

function whq_urgencies() {
	return array(
		'no_rush'   => __( 'No rush', 'webman-hq' ),
		'this_week' => __( 'This week', 'webman-hq' ),
		'urgent'    => __( 'Urgent: my site is broken', 'webman-hq' ),
	);
}

/** Format a money amount in pounds. */
function whq_money( $amount ) {
	return '£' . number_format( (float) $amount, 2 );
}

/** Human friendly date: "2h ago", "Yesterday", "28 Nov". */
function whq_when( $mysql_gmt ) {
	$ts   = strtotime( $mysql_gmt . ' UTC' );
	$diff = time() - $ts;
	if ( $diff < 60 ) {
		return __( 'Just now', 'webman-hq' );
	}
	if ( $diff < HOUR_IN_SECONDS ) {
		/* translators: %d minutes */
		return sprintf( __( '%dm ago', 'webman-hq' ), floor( $diff / 60 ) );
	}
	if ( $diff < DAY_IN_SECONDS ) {
		/* translators: %d hours */
		return sprintf( __( '%dh ago', 'webman-hq' ), floor( $diff / HOUR_IN_SECONDS ) );
	}
	if ( $diff < 2 * DAY_IN_SECONDS ) {
		return __( 'Yesterday', 'webman-hq' );
	}
	return wp_date( 'j M', $ts );
}

/** Make a short title from free text. */
function whq_title_from_text( $text ) {
	$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $text ) ) );
	if ( '' === $text ) {
		return __( 'New request', 'webman-hq' );
	}
	$first = preg_split( '/(?<=[.!?])\s/', $text )[0];
	if ( mb_strlen( $first ) > 70 ) {
		$first = rtrim( mb_substr( $first, 0, 67 ), " ,.;:-" ) . '…';
	}
	return ucfirst( rtrim( $first, '.' ) );
}

/** Format message text for display: escape, keep line breaks, link URLs. */
function whq_format_text( $text ) {
	return wpautop( make_clickable( esc_html( $text ) ) );
}

/** Is the current user a portal client? */
function whq_is_client( $user_id = 0 ) {
	$user = $user_id ? get_userdata( $user_id ) : wp_get_current_user();
	return $user && in_array( 'hq_client', (array) $user->roles, true );
}

/** Client record ID for a user (0 if none). */
function whq_user_client_id( $user_id = 0 ) {
	$user_id = $user_id ? $user_id : get_current_user_id();
	return (int) get_user_meta( $user_id, 'whq_client_id', true );
}

/** Can the current user manage HQ (admin side)? */
function whq_can_manage() {
	return current_user_can( 'whq_manage' );
}

/** A safe http(s) link, or ''. */
function whq_clean_url( $url ) {
	$url = trim( (string) $url );
	if ( '' === $url ) {
		return '';
	}
	if ( ! preg_match( '#^https?://#i', $url ) ) {
		$url = 'https://' . $url;
	}
	$url = esc_url_raw( $url, array( 'http', 'https' ) );
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	return ( $url && false !== strpos( $host, '.' ) && strlen( $url ) <= 500 ) ? $url : '';
}

/** Ways you can log a request for a client yourself (source => label). */
function whq_admin_sources() {
	return array(
		'phone'          => __( 'Phone call', 'webman-hq' ),
		'meeting'        => __( 'Meeting', 'webman-hq' ),
		'admin_whatsapp' => __( 'WhatsApp', 'webman-hq' ),
		'admin_email'    => __( 'Email', 'webman-hq' ),
		'admin'          => __( 'Other', 'webman-hq' ),
	);
}

/** True when you added the request (not the client). */
function whq_is_admin_source( $source ) {
	return array_key_exists( (string) $source, whq_admin_sources() );
}

/** Short "how it came in" text, e.g. "phone call", or '' for the portal. */
function whq_source_note( $source ) {
	$notes = array(
		'email'          => __( 'by email', 'webman-hq' ),
		'phone'          => __( 'from a phone call', 'webman-hq' ),
		'meeting'        => __( 'from a meeting', 'webman-hq' ),
		'admin_whatsapp' => __( 'from WhatsApp', 'webman-hq' ),
		'admin_email'    => __( 'from an email', 'webman-hq' ),
	);
	return $notes[ (string) $source ] ?? '';
}
