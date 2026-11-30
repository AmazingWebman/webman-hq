<?php
/**
 * My account.
 *
 * @var WP_User     $user
 * @var object|null $client
 * @var array       $sites
 * @var array       $contacts
 * @var string      $pref
 * @var string      $phone
 * @var array       $settings
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="whq-page whq-stack-lg">
	<div class="whq-pagehead"><h1><?php esc_html_e( 'My account', 'webman-hq' ); ?></h1></div>

	<form class="whq-stack-lg" method="post" action="<?php echo esc_url( WHQ_Portal::url( 'account' ) ); ?>" data-whq-once>
		<?php wp_nonce_field( 'whq_account', '_whqnonce' ); ?>
		<input type="hidden" name="whq_action" value="account">

		<section class="whq-card whq-stack">
			<h2 class="whq-h2"><?php esc_html_e( 'Your details', 'webman-hq' ); ?></h2>
			<div class="whq-grid2">
				<div class="whq-field">
					<label class="whq-label" for="whq-fn"><?php esc_html_e( 'First name', 'webman-hq' ); ?></label>
					<input class="whq-input" id="whq-fn" name="first_name" autocomplete="given-name" value="<?php echo esc_attr( $user->first_name ); ?>">
				</div>
				<div class="whq-field">
					<label class="whq-label" for="whq-ln"><?php esc_html_e( 'Last name', 'webman-hq' ); ?></label>
					<input class="whq-input" id="whq-ln" name="last_name" autocomplete="family-name" value="<?php echo esc_attr( $user->last_name ); ?>">
				</div>
			</div>
			<div class="whq-field">
				<label class="whq-label" for="whq-phone"><?php esc_html_e( 'Mobile', 'webman-hq' ); ?></label>
				<input class="whq-input" id="whq-phone" name="phone" type="tel" autocomplete="tel" value="<?php echo esc_attr( $phone ); ?>">
			</div>
			<div class="whq-field">
				<span class="whq-label"><?php esc_html_e( 'Email', 'webman-hq' ); ?></span>
				<p class="whq-body"><?php echo esc_html( $user->user_email ); ?></p>
				<p class="whq-hint"><?php
					/* translators: %s support email */
					printf( esc_html__( 'Need to change it? Email us at %s.', 'webman-hq' ), '<a href="mailto:' . esc_attr( $settings['support_email'] ) . '">' . esc_html( $settings['support_email'] ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput
				?></p>
			</div>
		</section>

		<fieldset class="whq-card whq-stack">
			<legend class="whq-h2"><?php esc_html_e( 'Emails from us', 'webman-hq' ); ?></legend>
			<label class="whq-choice whq-choice--row">
				<input type="radio" name="email_pref" value="all" <?php checked( $pref, 'all' ); ?>>
				<span><?php esc_html_e( 'Every update', 'webman-hq' ); ?></span>
			</label>
			<label class="whq-choice whq-choice--row">
				<input type="radio" name="email_pref" value="action" <?php checked( $pref, 'action' ); ?>>
				<span><?php esc_html_e( 'Only when something needs me', 'webman-hq' ); ?></span>
			</label>
		</fieldset>

		<section class="whq-card whq-stack">
			<h2 class="whq-h2"><?php esc_html_e( 'Password (optional)', 'webman-hq' ); ?></h2>
			<p class="whq-hint"><?php esc_html_e( 'You don\'t need one: you can always log in with an email link. Set one if you prefer.', 'webman-hq' ); ?></p>
			<label class="whq-sr" for="whq-pw"><?php esc_html_e( 'New password', 'webman-hq' ); ?></label>
			<input class="whq-input" id="whq-pw" name="new_password" type="password" autocomplete="new-password" minlength="10" placeholder="<?php esc_attr_e( 'New password (10+ characters)', 'webman-hq' ); ?>">
		</section>

		<button class="whq-btn whq-btn--primary whq-btn--lg" type="submit"><?php esc_html_e( 'Save', 'webman-hq' ); ?></button>
	</form>

	<?php if ( $client ) : ?>
		<section class="whq-card whq-stack">
			<h2 class="whq-h2"><?php echo esc_html( $client->business_name ); ?></h2>
			<?php if ( $sites ) : ?>
				<ul class="whq-list">
					<?php foreach ( $sites as $site ) : ?>
						<li><?php echo esc_html( WHQ_DB::site_label( $site ) ); ?><?php if ( $site->url ) : ?> <a class="whq-meta" href="<?php echo esc_url( $site->url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Visit', 'webman-hq' ); ?></a><?php endif; ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( count( $contacts ) > 1 ) : ?>
				<p class="whq-label"><?php esc_html_e( 'People who can log in', 'webman-hq' ); ?></p>
				<ul class="whq-list">
					<?php foreach ( $contacts as $contact ) : ?>
						<li><?php echo esc_html( $contact->display_name ); ?> <span class="whq-meta"><?php echo esc_html( $contact->user_email ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<p class="whq-hint"><?php esc_html_e( 'To add a website or another person, just ask us.', 'webman-hq' ); ?></p>
		</section>
	<?php endif; ?>

	<a class="whq-btn whq-btn--outline" href="<?php echo esc_url( wp_logout_url( WHQ_Portal::url( 'login' ) ) ); ?>"><?php esc_html_e( 'Log out', 'webman-hq' ); ?></a>
</div>
