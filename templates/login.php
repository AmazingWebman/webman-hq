<?php
/**
 * Login: email link (default) or password.
 *
 * @var array  $settings
 * @var string $mode
 * @var string $error
 * @var string $email
 * @var string $redirect
 */
defined( 'ABSPATH' ) || exit;
$form_url = WHQ_Portal::url( 'login' );
?>
<div class="whq-login">
	<div class="whq-wordmark whq-wordmark--lg">
		<?php if ( $settings['logo_url'] ) : ?>
			<img src="<?php echo esc_url( $settings['logo_url'] ); ?>" alt="<?php echo esc_attr( $settings['portal_name'] ); ?>">
		<?php else : ?>
			<span class="whq-caret" aria-hidden="true">&gt;</span> <?php echo esc_html( $settings['wordmark'] ); ?>
		<?php endif; ?>
	</div>

	<div class="whq-login__intro">
		<h1><?php
			/* translators: %s portal name */
			printf( esc_html__( 'Welcome to %s', 'webman-hq' ), '<br>' . esc_html( $settings['portal_name'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		?></h1>
		<p><?php esc_html_e( 'Ask for work, check progress and reply to us. All in one place.', 'webman-hq' ); ?></p>
	</div>

	<?php if ( $error ) : ?>
		<div class="whq-flash whq-flash--error" role="alert"><span><?php echo esc_html( $error ); ?></span></div>
	<?php endif; ?>

	<form class="whq-stack" method="post" action="<?php echo esc_url( $form_url ); ?>" data-whq-once>
		<?php wp_nonce_field( 'whq_login', '_whqnonce' ); ?>
		<input type="hidden" name="redirect_to" value="<?php echo esc_attr( $redirect ); ?>">
		<label class="whq-label" for="whq-email"><?php esc_html_e( 'Your email', 'webman-hq' ); ?></label>
		<input class="whq-input" id="whq-email" type="email" name="email" autocomplete="email" required value="<?php echo esc_attr( $email ); ?>" placeholder="you@yourbusiness.co.uk">

		<?php if ( 'password' === $mode ) : ?>
			<input type="hidden" name="whq_action" value="password">
			<label class="whq-label" for="whq-password"><?php esc_html_e( 'Password', 'webman-hq' ); ?></label>
			<input class="whq-input" id="whq-password" type="password" name="password" autocomplete="current-password" required>
			<button class="whq-btn whq-btn--primary" type="submit"><?php esc_html_e( 'Log in', 'webman-hq' ); ?></button>
		<?php else : ?>
			<input type="hidden" name="whq_action" value="send_link">
			<button class="whq-btn whq-btn--primary" type="submit"><?php esc_html_e( 'Send me a login link', 'webman-hq' ); ?></button>
			<p class="whq-hint whq-center"><?php esc_html_e( 'We\'ll email you a link. Tap it and you\'re in. No password to remember.', 'webman-hq' ); ?></p>
		<?php endif; ?>
	</form>

	<p class="whq-login__switch">
		<?php if ( 'password' === $mode ) : ?>
			<a href="<?php echo esc_url( remove_query_arg( 'mode', add_query_arg( 'redirect_to', rawurlencode( $redirect ), $form_url ) ) ); ?>"><?php esc_html_e( 'Email me a login link instead', 'webman-hq' ); ?></a>
		<?php else : ?>
			<a href="<?php echo esc_url( add_query_arg( array( 'mode' => 'password', 'redirect_to' => rawurlencode( $redirect ) ), $form_url ) ); ?>"><?php esc_html_e( 'Use a password instead', 'webman-hq' ); ?></a>
		<?php endif; ?>
	</p>
</div>
