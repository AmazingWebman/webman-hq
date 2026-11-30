<?php
/**
 * Shown after a login link is requested.
 *
 * @var array  $settings
 * @var string $email
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="whq-login">
	<div class="whq-wordmark whq-wordmark--lg"><span class="whq-caret" aria-hidden="true">&gt;</span> <?php echo esc_html( $settings['wordmark'] ); ?></div>
	<div class="whq-login__intro">
		<div class="whq-icon-circle" aria-hidden="true">
			<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
		</div>
		<h1><?php esc_html_e( 'Check your email', 'webman-hq' ); ?></h1>
		<p><?php
			/* translators: %s email address */
			printf( esc_html__( 'If %s has an account, we\'ve sent it a login link. It works once and lasts 15 minutes.', 'webman-hq' ), '<strong>' . esc_html( $email ) . '</strong>' ); // phpcs:ignore WordPress.Security.EscapeOutput
		?></p>
		<p class="whq-hint"><?php esc_html_e( 'Can\'t see it? Check your spam folder, or try again in a minute.', 'webman-hq' ); ?></p>
	</div>
	<p class="whq-login__switch"><a href="<?php echo esc_url( WHQ_Portal::url( 'login' ) ); ?>"><?php esc_html_e( 'Back to log in', 'webman-hq' ); ?></a></p>
</div>
