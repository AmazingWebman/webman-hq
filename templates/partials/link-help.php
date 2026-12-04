<?php
/**
 * "How do I share a link?" help for big files: Google Drive, WeTransfer, Dropbox.
 */
defined( 'ABSPATH' ) || exit;
?>
<details class="whq-help">
	<summary>
		<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17h.01"/></svg>
		<?php esc_html_e( 'How do I share a link?', 'webman-hq' ); ?>
	</summary>
	<div class="whq-help__body">
		<details class="whq-help__item" open>
			<summary><?php esc_html_e( 'Google Drive', 'webman-hq' ); ?></summary>
			<video class="whq-help__video" controls playsinline preload="none" poster="<?php echo esc_url( WHQ_URL . 'assets/video/share-google-drive-poster.jpg' ); ?>" aria-label="<?php esc_attr_e( 'Video: how to share a Google Drive folder', 'webman-hq' ); ?>">
				<source src="<?php echo esc_url( WHQ_URL . 'assets/video/share-google-drive.mp4?v=' . WHQ_VERSION ); ?>" type="video/mp4">
			</video>
			<p class="whq-hint"><?php esc_html_e( '25-second video, no sound. Or follow these steps:', 'webman-hq' ); ?></p>
			<ol>
				<li><?php esc_html_e( 'Open Google Drive and find your file or folder.', 'webman-hq' ); ?></li>
				<li><?php esc_html_e( 'On a computer, right-click it and choose Share. On a phone, tap the three dots ⋮ next to it, then Share.', 'webman-hq' ); ?></li>
				<li><?php esc_html_e( 'Under "General access", change "Restricted" to "Anyone with the link".', 'webman-hq' ); ?> <strong><?php esc_html_e( 'This step matters: without it we can\'t open your files.', 'webman-hq' ); ?></strong></li>
				<li><?php esc_html_e( 'Tap "Copy link", then paste it in the box here.', 'webman-hq' ); ?></li>
			</ol>
			<p><a href="https://support.google.com/drive/answer/2494822" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Google\'s own guide to sharing (opens in a new tab)', 'webman-hq' ); ?></a></p>
		</details>
		<details class="whq-help__item">
			<summary><?php esc_html_e( 'WeTransfer', 'webman-hq' ); ?></summary>
			<ol>
				<li><?php esc_html_e( 'Go to wetransfer.com and add your files.', 'webman-hq' ); ?></li>
				<li><?php esc_html_e( 'Choose to get a transfer link instead of sending an email.', 'webman-hq' ); ?></li>
				<li><?php esc_html_e( 'Click Transfer, wait for the upload to finish, then copy the link and paste it here.', 'webman-hq' ); ?></li>
			</ol>
			<p><?php esc_html_e( 'Free WeTransfer links expire after a few days, so send it to us as soon as it\'s ready.', 'webman-hq' ); ?></p>
		</details>
		<details class="whq-help__item">
			<summary><?php esc_html_e( 'Dropbox', 'webman-hq' ); ?></summary>
			<ol>
				<li><?php esc_html_e( 'Find your file or folder in Dropbox and click or tap Share.', 'webman-hq' ); ?></li>
				<li><?php esc_html_e( 'Check it says anyone with the link can view, then click "Copy link".', 'webman-hq' ); ?></li>
				<li><?php esc_html_e( 'Paste the link in the box here.', 'webman-hq' ); ?></li>
			</ol>
		</details>
		<p class="whq-hint"><?php esc_html_e( 'Stuck? Just send us a message and we\'ll help.', 'webman-hq' ); ?></p>
	</div>
</details>
