<?php
/**
 * One request in a list.
 *
 * @var object $req
 */
defined( 'ABSPATH' ) || exit;

if ( 'waiting' === $req->status && 'pending' === $req->quote_status ) {
	/* translators: %s amount */
	$whq_meta = sprintf( __( 'Quote ready: %s', 'webman-hq' ), whq_money( $req->quote_amount ) );
} elseif ( 'done' === $req->status && $req->closed_at ) {
	/* translators: %s date */
	$whq_meta = sprintf( __( 'Done %s', 'webman-hq' ), strtolower( whq_when( $req->closed_at ) ) );
} elseif ( $req->created_at === $req->updated_at ) {
	/* translators: %s time ago */
	$whq_meta = sprintf( __( 'Sent %s', 'webman-hq' ), strtolower( whq_when( $req->created_at ) ) );
} else {
	/* translators: %s time ago */
	$whq_meta = sprintf( __( 'Updated %s', 'webman-hq' ), strtolower( whq_when( $req->updated_at ) ) );
}
if ( 'whatsapp' === $req->source ) {
	$whq_meta .= ' ' . __( 'via WhatsApp', 'webman-hq' );
}
?>
<?php
$whq_site = $req->site_id ? WHQ_DB::get_site( $req->site_id ) : null;
$whq_site_prefix = ( $whq_site && ! empty( $whq_multi ) ) ? WHQ_DB::site_label( $whq_site ) . ' · ' : '';
?>
<a class="whq-card whq-card--link whq-reqcard" href="<?php echo esc_url( WHQ_Portal::url( 'requests/' . $req->id ) ); ?>">
	<span class="whq-reqcard__main">
		<span class="whq-reqcard__title"><?php echo esc_html( $req->title ); ?></span>
		<span class="whq-meta whq-reqcard__meta"><?php if ( $whq_site_prefix ) : ?><span class="whq-reqcard__siteprefix"><?php echo esc_html( $whq_site_prefix ); ?></span><?php endif; ?><?php echo esc_html( $whq_meta ); ?></span>
	</span>
	<span class="whq-reqcard__site"><?php echo esc_html( WHQ_DB::site_label( $whq_site ) ); ?></span>
	<span class="whq-reqcard__status"><?php echo whq_status_badge( $req->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?></span>
	<span class="whq-reqcard__when"><?php echo esc_html( whq_when( $req->updated_at ) ); ?></span>
</a>
