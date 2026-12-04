<?php
/**
 * New request form.
 *
 * @var array  $sites
 * @var array  $old
 * @var string $error
 * @var array  $settings
 */
defined( 'ABSPATH' ) || exit;
$whq_max = WHQ_Files::max_mb();
?>
<div class="whq-page">
	<div class="whq-pagehead">
		<a class="whq-back" href="<?php echo esc_url( WHQ_Portal::url() ); ?>" aria-label="<?php esc_attr_e( 'Back', 'webman-hq' ); ?>"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></a>
		<h1><?php esc_html_e( 'Ask for something', 'webman-hq' ); ?></h1>
	</div>

	<?php if ( $error ) : ?>
		<div class="whq-flash whq-flash--error" role="alert"><span><?php echo esc_html( $error ); ?></span></div>
	<?php endif; ?>

	<form class="whq-stack-lg" method="post" enctype="multipart/form-data" action="<?php echo esc_url( WHQ_Portal::url( 'ask' ) ); ?>" data-whq-once>
		<?php wp_nonce_field( 'whq_ask', '_whqnonce' ); ?>
		<input type="hidden" name="whq_action" value="ask">

		<?php if ( count( $sites ) > 1 ) : ?>
			<div class="whq-field">
				<label class="whq-label" for="whq-site"><?php esc_html_e( 'Which website?', 'webman-hq' ); ?></label>
				<select class="whq-input" id="whq-site" name="site_id">
					<?php foreach ( $sites as $site ) : ?>
						<option value="<?php echo esc_attr( $site->id ); ?>" <?php selected( (int) $old['site_id'], (int) $site->id ); ?>><?php echo esc_html( WHQ_DB::site_label( $site ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
		<?php endif; ?>

		<fieldset class="whq-field">
			<legend class="whq-label"><?php esc_html_e( 'What do you need?', 'webman-hq' ); ?></legend>
			<div class="whq-choices whq-choices--grid">
				<?php foreach ( whq_request_types() as $key => $label ) : ?>
					<label class="whq-choice">
						<input type="radio" name="type" value="<?php echo esc_attr( $key ); ?>" <?php checked( $old['type'], $key ); ?>>
						<span><?php echo esc_html( $label ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
		</fieldset>

		<div class="whq-field">
			<label class="whq-label" for="whq-desc"><?php esc_html_e( 'Tell us more', 'webman-hq' ); ?></label>
			<textarea class="whq-input" id="whq-desc" name="description" rows="5" required data-whq-voice-optional placeholder="<?php esc_attr_e( 'e.g. change the phone number on the contact page', 'webman-hq' ); ?>"><?php echo esc_textarea( $old['description'] ); ?></textarea>
			<?php $whq_voice_label = __( 'Or record a voice note instead', 'webman-hq' ); include WHQ_DIR . 'templates/partials/voice.php'; ?>
		</div>

		<div class="whq-field">
			<span class="whq-label" id="whq-files-label"><?php esc_html_e( 'Add a screenshot or file', 'webman-hq' ); ?> <span class="whq-optional"><?php esc_html_e( '(optional)', 'webman-hq' ); ?></span></span>
			<label class="whq-dropzone">
				<input type="file" name="whq_files[]" multiple aria-labelledby="whq-files-label" data-whq-files data-whq-max-bytes="<?php echo (int) WHQ_Files::max_bytes(); ?>">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 16V4M7 9l5-5 5 5M4 20h16"/></svg>
				<span data-whq-files-text><?php
					/* translators: %d MB */
					printf( esc_html__( 'Choose files (up to %d MB each)', 'webman-hq' ), (int) $whq_max );
				?></span>
			</label>
			<p class="whq-hint"><?php
				/* translators: %d MB */
				printf( esc_html__( 'Pictures, videos, PDFs and documents up to %d MB each.', 'webman-hq' ), $whq_max ); // phpcs:ignore WordPress.Security.EscapeOutput
			?></p>
		</div>

		<div class="whq-field">
			<label class="whq-label" for="whq-links"><?php esc_html_e( 'Big files? Share a link', 'webman-hq' ); ?> <span class="whq-optional"><?php esc_html_e( '(optional)', 'webman-hq' ); ?></span></label>
			<input class="whq-input" id="whq-links" name="links" type="text" inputmode="url" autocomplete="off" value="<?php echo esc_attr( $old['links'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Paste a Google Drive, Dropbox or WeTransfer link', 'webman-hq' ); ?>">
			<p class="whq-hint whq-hint--strong"><?php esc_html_e( 'Google Drive: set sharing to "Anyone with the link" first, or we won\'t be able to open it.', 'webman-hq' ); ?></p>
			<?php include WHQ_DIR . 'templates/partials/link-help.php'; ?>
		</div>

		<fieldset class="whq-field">
			<legend class="whq-label"><?php esc_html_e( 'How soon?', 'webman-hq' ); ?></legend>
			<div class="whq-choices">
				<?php foreach ( whq_urgencies() as $key => $label ) : ?>
					<label class="whq-choice whq-choice--row <?php echo 'urgent' === $key ? 'whq-choice--urgent' : ''; ?>">
						<input type="radio" name="urgency" value="<?php echo esc_attr( $key ); ?>" <?php checked( $old['urgency'], $key ); ?>>
						<span><?php echo esc_html( $label ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
		</fieldset>

		<div class="whq-submitbar">
			<button class="whq-btn whq-btn--primary whq-btn--lg" type="submit"><?php esc_html_e( 'Send request', 'webman-hq' ); ?></button>
			<p class="whq-hint whq-center"><?php
				/* translators: %s reply time */
				printf( esc_html__( 'We reply within %s.', 'webman-hq' ), esc_html( $settings['reply_time'] ) );
			?></p>
		</div>
	</form>
</div>
