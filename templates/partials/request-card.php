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
<a class="whq-card whq-card--link whq-reqcard" href="<?php echo esc_url( WHQ_Portal::url( 'requests/' . $req->id ) ); ?>">
	<span class="whq-reqcard__top">
		<span class="whq-reqcard__title"><?php echo esc_html( $req->title ); ?></span>
		<?php echo whq_status_badge( $req->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
	</span>
	<span class="whq-meta"><?php echo esc_html( $whq_meta ); ?></span>
</a>
