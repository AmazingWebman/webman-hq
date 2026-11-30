<?php
/**
 * One-tap confirm page for a login link.
 *
 * @var array  $settings
 * @var int    $u
 * @var string $t
 * @var string $r
 * @var string $name
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="whq-login">
	<div class="whq-wordmark whq-wordmark--lg"><span class="whq-caret" aria-hidden="true">&gt;</span> <?php echo esc_html( $settings['wordmark'] ); ?></div>
	<div class="whq-login__intro">
		<h1><?php
		if ( $name ) {
			/* translators: %s first name */
			printf( esc_html__( 'Hi %s', 'webman-hq' ), esc_html( $name ) );
		} else {
			esc_html_e( 'Welcome back', 'webman-hq' );
		}
		?></h1>
		<p><?php esc_html_e( 'Tap the button to log in to your account.', 'webman-hq' ); ?></p>
	</div>
	<form class="whq-stack" method="post" action="<?php echo esc_url( WHQ_Portal::url( 'login/verify' ) ); ?>" data-whq-once>
		<input type="hidden" name="whq_action" value="verify">
		<input type="hidden" name="u" value="<?php echo esc_attr( $u ); ?>">
		<input type="hidden" name="t" value="<?php echo esc_attr( $t ); ?>">
		<input type="hidden" name="r" value="<?php echo esc_attr( $r ); ?>">
		<button class="whq-btn whq-btn--primary" type="submit"><?php esc_html_e( 'Log me in', 'webman-hq' ); ?></button>
	</form>
</div>
