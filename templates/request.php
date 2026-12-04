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
		} elseif ( WHQ_Files::is_audio( $file ) ) {
			echo '<div class="whq-file whq-file--audio"><span class="whq-file__voice">' . esc_html( WHQ_Files::is_voice_note( $file ) ? __( 'Voice note', 'webman-hq' ) : $file->original_name ) . '</span><audio controls preload="metadata" src="' . esc_url( $url ) . '"></audio>';
			if ( ! empty( $file->transcript ) ) {
				echo '<details class="whq-transcript"><summary>' . esc_html__( 'Show what was said', 'webman-hq' ) . '</summary><p>' . esc_html( $file->transcript ) . '</p></details>';
			}
			echo '</div>';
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
	<?php elseif ( 'ready' === $req->status && count( $checks ) > 1 ) : ?>
		<?php $whq_c = WHQ_Checks::counts( $checks ); $whq_done = $whq_c['ok'] + $whq_c['changes']; ?>
		<section class="whq-card whq-card--strong whq-stack" aria-labelledby="whq-check-sum">
			<h2 id="whq-check-sum" class="whq-h2"><?php esc_html_e( 'Ready for you to check', 'webman-hq' ); ?></h2>
			<p class="whq-body"><?php
				/* translators: 1: checked, 2: total */
				printf( esc_html__( '%1$d of %2$d pages checked.', 'webman-hq' ), (int) $whq_done, (int) $whq_c['total'] );
			?></p>
			<div class="whq-progress" aria-hidden="true"><span style="width:<?php echo esc_attr( (string) round( 100 * $whq_done / max( 1, $whq_c['total'] ) ) ); ?>%"></span></div>
			<a class="whq-btn whq-btn--primary" href="#whq-check"><?php esc_html_e( 'Go to the list', 'webman-hq' ); ?></a>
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
		<li class="whq-msg <?php echo whq_is_admin_source( $req->source ) ? 'whq-msg--theirs' : 'whq-msg--mine'; ?>">
			<div class="whq-bubble">
				<?php echo whq_format_text( $req->description ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php $whq_files_html( $files[0] ?? array() ); ?>
			</div>
			<span class="whq-meta"><?php
				$whq_author = get_userdata( $req->user_id );
				echo esc_html( ( whq_is_admin_source( $req->source ) ? $whq_us_name : ( (int) $req->user_id === $whq_me ? __( 'You', 'webman-hq' ) : ( $whq_author ? $whq_author->display_name : $whq_us_name ) ) ) . ' · ' . whq_when( $req->created_at ) . ( whq_source_note( $req->source ) ? ' · ' . whq_source_note( $req->source ) : '' ) );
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

	<?php if ( 'ready' === $req->status && count( $checks ) > 1 ) : ?>
		<?php $whq_c = WHQ_Checks::counts( $checks ); $whq_done = $whq_c['ok'] + $whq_c['changes']; ?>
		<section class="whq-card whq-card--strong whq-stack whq-checklist whq-checklist--inthread" aria-labelledby="whq-check">
			<h2 id="whq-check" class="whq-h2"><?php
				/* translators: %d number of pages */
				printf( esc_html( _n( '%d page to check', '%d pages to check', $whq_c['total'], 'webman-hq' ) ), (int) $whq_c['total'] );
			?></h2>
			<p class="whq-body"><?php esc_html_e( 'Open each page, then tap "Looks good" or "Needs changes". You can do a few at a time and come back. Nothing is sent until you tap Send at the bottom.', 'webman-hq' ); ?></p>
			<div class="whq-progress" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo (int) $whq_c['total']; ?>" aria-valuenow="<?php echo (int) $whq_done; ?>" aria-label="<?php esc_attr_e( 'Pages checked', 'webman-hq' ); ?>">
				<span style="width:<?php echo esc_attr( (string) round( 100 * $whq_done / max( 1, $whq_c['total'] ) ) ); ?>%"></span>
			</div>
			<p class="whq-meta"><?php
				/* translators: 1: checked, 2: total, 3: need changes */
				printf( esc_html__( '%1$d of %2$d checked · %3$d need changes', 'webman-hq' ), (int) $whq_done, (int) $whq_c['total'], (int) $whq_c['changes'] );
			?></p>

			<?php foreach ( WHQ_Checks::grouped( $checks ) as $whq_grp => $whq_items ) : ?>
				<?php if ( '' !== $whq_grp ) : ?><h3 class="whq-checklist__group"><?php echo esc_html( $whq_grp ); ?></h3><?php endif; ?>
				<ol class="whq-checklist__items">
					<?php foreach ( $whq_items as $it ) : ?>
						<li class="whq-checkitem whq-checkitem--<?php echo esc_attr( $it->status ); ?>" id="check-<?php echo (int) $it->id; ?>">
							<div class="whq-checkitem__head">
								<a class="whq-checkitem__link" href="<?php echo esc_url( $it->url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $it->title ); ?> <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9"/></svg><span class="whq-sr"><?php esc_html_e( '(opens in a new tab)', 'webman-hq' ); ?></span></a>
								<span class="whq-badge whq-badge--<?php echo esc_attr( 'ok' === $it->status ? 'green' : ( 'changes' === $it->status ? 'amber' : 'grey' ) ); ?>"><?php echo esc_html( 'ok' === $it->status ? __( 'Looks good', 'webman-hq' ) : ( 'changes' === $it->status ? __( 'Needs changes', 'webman-hq' ) : __( 'To check', 'webman-hq' ) ) ); ?></span>
							</div>
							<?php if ( 'changes' === $it->status ) : ?><p class="whq-checkitem__note"><?php echo esc_html( $it->comment ); ?></p><?php endif; ?>
							<div class="whq-checkitem__actions">
								<?php if ( 'ok' !== $it->status ) : ?>
									<form method="post" action="<?php echo esc_url( $self ); ?>">
										<?php wp_nonce_field( $whq_nonce, '_whqnonce' ); ?>
										<input type="hidden" name="whq_action" value="check_item">
										<input type="hidden" name="item" value="<?php echo (int) $it->id; ?>">
										<input type="hidden" name="verdict" value="ok">
										<button class="whq-btn whq-btn--primary whq-btn--sm" type="submit"><?php esc_html_e( 'Looks good', 'webman-hq' ); ?><span class="whq-sr">: <?php echo esc_html( $it->title ); ?></span></button>
									</form>
								<?php endif; ?>
								<details class="whq-checkitem__changes">
									<summary class="whq-btn whq-btn--outline whq-btn--sm"><?php echo 'changes' === $it->status ? esc_html__( 'Edit note', 'webman-hq' ) : esc_html__( 'Needs changes', 'webman-hq' ); ?><span class="whq-sr">: <?php echo esc_html( $it->title ); ?></span></summary>
								</details>
							</div>
							<form method="post" action="<?php echo esc_url( $self ); ?>" class="whq-stack-sm whq-checkitem__noteform">
								<?php wp_nonce_field( $whq_nonce, '_whqnonce' ); ?>
								<input type="hidden" name="whq_action" value="check_item">
								<input type="hidden" name="item" value="<?php echo (int) $it->id; ?>">
								<input type="hidden" name="verdict" value="changes">
								<label class="whq-sr" for="whq-note-<?php echo (int) $it->id; ?>"><?php esc_html_e( 'What needs changing?', 'webman-hq' ); ?></label>
								<textarea class="whq-input" id="whq-note-<?php echo (int) $it->id; ?>" name="comment" rows="3" required placeholder="<?php esc_attr_e( 'What needs changing on this page?', 'webman-hq' ); ?>"><?php echo esc_textarea( (string) $it->comment ); ?></textarea>
								<button class="whq-btn whq-btn--primary whq-btn--sm" type="submit"><?php esc_html_e( 'Save note', 'webman-hq' ); ?></button>
							</form>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endforeach; ?>

			<div class="whq-checklist__footer whq-stack-sm" id="whq-check-send">
				<?php if ( $whq_c['pending'] > 0 ) : ?>
					<form method="post" action="<?php echo esc_url( $self ); ?>#whq-check-send" data-whq-once>
						<?php wp_nonce_field( $whq_nonce, '_whqnonce' ); ?>
						<input type="hidden" name="whq_action" value="check_all_ok">
						<button class="whq-btn whq-btn--outline" type="submit"><?php
							/* translators: %d pages */
							printf( esc_html( _n( 'Mark the other %d page as looking good', 'Mark the other %d pages as looking good', $whq_c['pending'], 'webman-hq' ) ), (int) $whq_c['pending'] );
						?></button>
					</form>
				<?php endif; ?>
				<p class="whq-strong"><?php
					if ( 0 === $whq_c['pending'] && 0 === $whq_c['changes'] ) {
						/* translators: %d pages */
						printf( esc_html( _n( 'All %d page looks good.', 'All %d pages look good.', $whq_c['total'], 'webman-hq' ) ), (int) $whq_c['total'] );
					} elseif ( 0 === $whq_c['pending'] ) {
						/* translators: 1: pages with notes, 2: pages that look good */
						printf( esc_html__( 'All checked: %1$d with notes, %2$d look good.', 'webman-hq' ), (int) $whq_c['changes'], (int) $whq_c['ok'] );
					} else {
						/* translators: 1: checked, 2: total */
						printf( esc_html__( '%1$d of %2$d checked so far.', 'webman-hq' ), (int) ( $whq_c['ok'] + $whq_c['changes'] ), (int) $whq_c['total'] );
					}
				?></p>
				<?php if ( 0 === $whq_c['pending'] || $whq_c['changes'] > 0 ) : ?>
					<form method="post" action="<?php echo esc_url( $self ); ?>" data-whq-once>
						<?php wp_nonce_field( $whq_nonce, '_whqnonce' ); ?>
						<input type="hidden" name="whq_action" value="check_send">
						<button class="whq-btn whq-btn--primary whq-btn--lg" type="submit"><?php
							if ( $whq_c['changes'] > 0 ) {
								echo 0 === $whq_c['pending'] ? esc_html__( 'Send my notes', 'webman-hq' ) : esc_html__( 'Send my notes so far', 'webman-hq' );
							} else {
								esc_html_e( 'Send: all looks good', 'webman-hq' );
							}
						?></button>
					</form>
					<p class="whq-hint"><?php
						if ( $whq_c['changes'] > 0 && $whq_c['pending'] > 0 ) {
							esc_html_e( 'We\'ll start on your notes now. You can check the rest when we send it back.', 'webman-hq' );
						} elseif ( $whq_c['changes'] > 0 ) {
							esc_html_e( 'We\'ll get your notes and start on the changes.', 'webman-hq' );
						} else {
							esc_html_e( 'We\'ll mark the request as done.', 'webman-hq' );
						}
					?></p>
				<?php else : ?>
					<p class="whq-hint"><?php esc_html_e( 'When you\'ve checked every page, a Send button appears here.', 'webman-hq' ); ?></p>
				<?php endif; ?>
			</div>
		</section>
	<?php endif; ?>

	<form id="whq-reply" class="whq-reply" method="post" enctype="multipart/form-data" action="<?php echo esc_url( $self ); ?>" data-whq-once>
		<?php wp_nonce_field( $whq_nonce, '_whqnonce' ); ?>
		<input type="hidden" name="whq_action" value="reply">
		<label class="whq-sr" for="whq-message"><?php esc_html_e( 'Your message', 'webman-hq' ); ?></label>
		<textarea class="whq-input" id="whq-message" name="message" rows="3" placeholder="<?php esc_attr_e( 'Write a message…', 'webman-hq' ); ?>"></textarea>
		<?php $whq_voice_label = __( 'Record a voice note', 'webman-hq' ); include WHQ_DIR . 'templates/partials/voice.php'; ?>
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
