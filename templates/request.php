<?php
/**
 * One request: quote / sign-off actions, the message thread and a reply box.
 *
 * @var object      $req
 * @var object|null $site
 * @var array       $messages
 * @var array       $files    Grouped by message_id.
 * @var string      $self
 * @var array       $settings
 */
defined( 'ABSPATH' ) || exit;

$whq_nonce   = 'whq_request_' . $req->id;
$whq_me      = get_current_user_id();
$whq_us_name = $settings['business_name'];

$whq_files_html = function ( $list ) {
	if ( empty( $list ) ) {
		return;
	}
	echo '<div class="whq-files">';
	foreach ( $list as $file ) {
		$url = WHQ_Files::url( $file );
		if ( WHQ_Files::is_link( $file ) ) {
			echo '<a class="whq-file whq-file--link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1"/></svg><span>' . esc_html( $file->original_name ) . '</span></a>';
		} elseif ( WHQ_Files::is_video( $file ) ) {
			echo '<div class="whq-file whq-file--video"><video controls playsinline preload="metadata" src="' . esc_url( $url ) . '"></video><a href="' . esc_url( $url ) . '" class="whq-meta">' . esc_html( $file->original_name ) . ' · ' . esc_html( WHQ_Files::human_size( $file->size ) ) . '</a></div>';
		} elseif ( WHQ_Files::is_image( $file ) ) {
			echo '<a class="whq-file whq-file--img" href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $file->original_name ) . '" loading="lazy"></a>';
		} else {
			echo '<a class="whq-file" href="' . esc_url( $url ) . '"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h9l4 4v14H6z"/></svg><span>' . esc_html( $file->original_name ) . '</span><span class="whq-meta">' . esc_html( WHQ_Files::human_size( $file->size ) ) . '</span></a>';
		}
	}
	echo '</div>';
};
?>
<div class="whq-page whq-stack">
	<div class="whq-pagehead whq-pagehead--req">
		<a class="whq-back" href="<?php echo esc_url( WHQ_Portal::url( 'requests' ) ); ?>" aria-label="<?php esc_attr_e( 'Back to requests', 'webman-hq' ); ?>"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg></a>
		<div class="whq-stack-sm">
			<h1><?php echo esc_html( $req->title ); ?></h1>
			<div class="whq-row">
				<?php echo whq_status_badge( $req->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php if ( $site ) : ?><span class="whq-meta"><?php echo esc_html( WHQ_DB::site_label( $site ) ); ?></span><?php endif; ?>
			</div>
		</div>
	</div>

	<div class="whq-reqgrid">
	<div class="whq-reqgrid__side whq-stack">
	<?php if ( 'pending' === $req->quote_status ) : ?>
		<section class="whq-card whq-card--strong whq-stack" aria-labelledby="whq-quote">
			<div class="whq-row whq-row--between">
				<h2 id="whq-quote" class="whq-h2"><?php esc_html_e( 'Your quote', 'webman-hq' ); ?></h2>
				<span class="whq-price"><?php echo esc_html( whq_money( $req->quote_amount ) ); ?></span>
			</div>
			<?php if ( $req->quote_text ) : ?>
				<div class="whq-body"><?php echo whq_format_text( $req->quote_text ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
			<?php endif; ?>
			<div class="whq-row whq-row--fill">
				<form method="post" action="<?php echo esc_url( $self ); ?>" data-whq-once>
					<?php wp_nonce_field( $whq_nonce, '_whqnonce' ); ?>
					<input type="hidden" name="whq_action" value="approve_quote">
					<button class="whq-btn whq-btn--primary" type="submit"><?php esc_html_e( 'Approve', 'webman-hq' ); ?></button>
				</form>
				<a class="whq-btn whq-btn--outline" href="#whq-reply" data-whq-focus="whq-message"><?php esc_html_e( 'Ask a question', 'webman-hq' ); ?></a>
			</div>
			<p class="whq-hint"><?php esc_html_e( 'You\'ll get an invoice once the work is done.', 'webman-hq' ); ?></p>
		</section>
	<?php elseif ( 'ready' === $req->status ) : ?>
		<section class="whq-card whq-card--strong whq-stack" aria-labelledby="whq-check">
			<h2 id="whq-check" class="whq-h2"><?php esc_html_e( 'Ready for you to check', 'webman-hq' ); ?></h2>
			<?php if ( $req->check_url ) : ?>
				<p class="whq-body"><?php esc_html_e( 'Have a look at the finished work. If it\'s all good, tap "Looks good" and we\'ll close it. If not, tell us what to change.', 'webman-hq' ); ?></p>
				<a class="whq-btn whq-btn--outline whq-btn--lg whq-checklink" href="<?php echo esc_url( $req->check_url ); ?>" target="_blank" rel="noopener">
					<?php esc_html_e( 'Take a look', 'webman-hq' ); ?>
					<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9"/></svg>
					<span class="whq-sr"><?php esc_html_e( '(opens in a new tab)', 'webman-hq' ); ?></span>
				</a>
				<p class="whq-meta whq-checklink__url"><?php echo esc_html( preg_replace( '#^https?://#', '', $req->check_url ) ); ?></p>
			<?php else : ?>
				<p class="whq-body"><?php esc_html_e( 'Have a look. If it\'s all good, tap "Looks good" and we\'ll close it. If not, tell us what to change.', 'webman-hq' ); ?></p>
			<?php endif; ?>
			<div class="whq-row whq-row--fill">
				<form method="post" action="<?php echo esc_url( $self ); ?>" data-whq-once>
					<?php wp_nonce_field( $whq_nonce, '_whqnonce' ); ?>
					<input type="hidden" name="whq_action" value="close">
					<button class="whq-btn whq-btn--primary" type="submit"><?php esc_html_e( 'Looks good', 'webman-hq' ); ?></button>
				</form>
				<a class="whq-btn whq-btn--outline" href="#whq-reply" data-whq-focus="whq-message"><?php esc_html_e( 'Needs changes', 'webman-hq' ); ?></a>
			</div>
		</section>
	<?php endif; ?>

	<section class="whq-card whq-desktop-only" aria-labelledby="whq-details">
		<h2 id="whq-details" class="whq-h2"><?php esc_html_e( 'Details', 'webman-hq' ); ?></h2>
		<dl class="whq-dl">
			<?php if ( $site ) : ?>
				<dt><?php esc_html_e( 'Website', 'webman-hq' ); ?></dt><dd><?php echo esc_html( WHQ_DB::site_label( $site ) ); ?></dd>
			<?php endif; ?>
			<dt><?php esc_html_e( 'Type', 'webman-hq' ); ?></dt><dd><?php echo esc_html( whq_request_types()[ $req->type ] ?? __( 'Something else', 'webman-hq' ) ); ?></dd>
			<dt><?php esc_html_e( 'How soon', 'webman-hq' ); ?></dt><dd><?php echo esc_html( whq_urgencies()[ $req->urgency ] ?? '' ); ?></dd>
			<dt><?php esc_html_e( 'Sent', 'webman-hq' ); ?></dt><dd><?php echo esc_html( wp_date( 'j M, H:i', strtotime( $req->created_at . ' UTC' ) ) ); ?></dd>
		</dl>
	</section>
	</div>
	<div class="whq-reqgrid__main whq-stack">
	<ol class="whq-thread" aria-label="<?php esc_attr_e( 'Messages', 'webman-hq' ); ?>">
		<li class="whq-msg <?php echo 'admin' === $req->source ? 'whq-msg--theirs' : 'whq-msg--mine'; ?>">
			<div class="whq-bubble">
				<?php echo whq_format_text( $req->description ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php $whq_files_html( $files[0] ?? array() ); ?>
			</div>
			<span class="whq-meta"><?php
				$whq_author = get_userdata( $req->user_id );
				echo esc_html( ( 'admin' === $req->source ? $whq_us_name : ( (int) $req->user_id === $whq_me ? __( 'You', 'webman-hq' ) : ( $whq_author ? $whq_author->display_name : $whq_us_name ) ) ) . ' · ' . whq_when( $req->created_at ) . ( 'email' === $req->source ? ' · ' . __( 'by email', 'webman-hq' ) : '' ) );
			?></span>
		</li>
		<?php foreach ( $messages as $msg ) : ?>
			<?php if ( 'system' === $msg->author_type ) : ?>
				<li class="whq-msg whq-msg--system"><span><?php echo esc_html( $msg->body ); ?> · <?php echo esc_html( whq_when( $msg->created_at ) ); ?></span></li>
				<?php continue; ?>
			<?php endif; ?>
			<?php
			$whq_mine = 'client' === $msg->author_type;
			if ( $whq_mine ) {
				$whq_u    = get_userdata( $msg->user_id );
				$whq_from = (int) $msg->user_id === $whq_me ? __( 'You', 'webman-hq' ) : ( $whq_u ? $whq_u->display_name : '' );
			} else {
				$whq_from = $whq_us_name;
			}
			?>
			<li class="whq-msg <?php echo $whq_mine ? 'whq-msg--mine' : 'whq-msg--theirs'; ?>">
				<div class="whq-bubble">
					<?php if ( '' !== trim( (string) $msg->body ) ) : ?>
						<?php echo whq_format_text( $msg->body ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<?php endif; ?>
					<?php $whq_files_html( $files[ (int) $msg->id ] ?? array() ); ?>
				</div>
				<span class="whq-meta"><?php echo esc_html( $whq_from . ' · ' . whq_when( $msg->created_at ) . ( 'email' === ( $msg->channel ?? '' ) ? ' · ' . __( 'by email', 'webman-hq' ) : '' ) ); ?></span>
			</li>
		<?php endforeach; ?>
	</ol>

	<form id="whq-reply" class="whq-reply" method="post" enctype="multipart/form-data" action="<?php echo esc_url( $self ); ?>" data-whq-once>
		<?php wp_nonce_field( $whq_nonce, '_whqnonce' ); ?>
		<input type="hidden" name="whq_action" value="reply">
		<label class="whq-sr" for="whq-message"><?php esc_html_e( 'Your message', 'webman-hq' ); ?></label>
		<textarea class="whq-input" id="whq-message" name="message" rows="3" placeholder="<?php esc_attr_e( 'Write a message…', 'webman-hq' ); ?>"></textarea>
		<div class="whq-row whq-row--between">
			<label class="whq-attach">
				<input type="file" name="whq_files[]" multiple data-whq-files data-whq-max-bytes="<?php echo (int) WHQ_Files::max_bytes(); ?>">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M21 11l-8.5 8.5a5 5 0 0 1-7-7L14 4a3.5 3.5 0 0 1 5 5l-8.5 8.5a2 2 0 0 1-3-3L15 7"/></svg>
				<span data-whq-files-text><?php esc_html_e( 'Attach', 'webman-hq' ); ?></span>
			</label>
			<button class="whq-btn whq-btn--primary whq-btn--sm" type="submit"><?php esc_html_e( 'Send', 'webman-hq' ); ?></button>
		</div>
		<p class="whq-hint whq-attach-limit"><?php
			/* translators: %d MB */
			printf( esc_html__( 'Attach pictures, videos or documents up to %d MB each.', 'webman-hq' ), (int) WHQ_Files::max_mb() );
			if ( WHQ_Inbound::enabled() ) {
				echo ' ' . esc_html__( 'You can also just reply to our emails.', 'webman-hq' );
			}
		?></p>
		<details class="whq-linkbox">
			<summary><?php esc_html_e( 'Big files? Share a Google Drive or WeTransfer link', 'webman-hq' ); ?></summary>
			<label class="whq-sr" for="whq-reply-links"><?php esc_html_e( 'Link to your files', 'webman-hq' ); ?></label>
			<input class="whq-input" id="whq-reply-links" name="links" type="text" inputmode="url" autocomplete="off" placeholder="<?php esc_attr_e( 'Paste a Google Drive, Dropbox or WeTransfer link', 'webman-hq' ); ?>">
			<p class="whq-hint whq-hint--strong"><?php esc_html_e( 'Google Drive: set sharing to "Anyone with the link" first, or we won\'t be able to open it.', 'webman-hq' ); ?></p>
			<?php include WHQ_DIR . 'templates/partials/link-help.php'; ?>
		</details>
	</form>
	</div>
	</div>
</div>
