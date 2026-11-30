<?php
/**
 * Login link used or expired.
 *
 * @var array $settings
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="whq-login">
	<div class="whq-wordmark whq-wordmark--lg"><span class="whq-caret" aria-hidden="true">&gt;</span> <?php echo esc_html( $settings['wordmark'] ); ?></div>
	<div class="whq-login__intro">
		<h1><?php esc_html_e( 'This link has expired', 'webman-hq' ); ?></h1>
		<p><?php esc_html_e( 'Login links work once and only for a short time. No problem, we\'ll send you a fresh one.', 'webman-hq' ); ?></p>
	</div>
	<a class="whq-btn whq-btn--primary" href="<?php echo esc_url( WHQ_Portal::url( 'login' ) ); ?>"><?php esc_html_e( 'Get a new login link', 'webman-hq' ); ?></a>
</div>
