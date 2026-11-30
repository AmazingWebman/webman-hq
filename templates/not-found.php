<?php
/**
 * 404 inside the portal.
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="whq-page whq-empty">
	<h1><?php esc_html_e( 'We couldn\'t find that page', 'webman-hq' ); ?></h1>
	<p><?php esc_html_e( 'It may have moved, or the link may be wrong.', 'webman-hq' ); ?></p>
	<a class="whq-btn whq-btn--primary" href="<?php echo esc_url( WHQ_Portal::url() ); ?>"><?php esc_html_e( 'Go to home', 'webman-hq' ); ?></a>
</div>
