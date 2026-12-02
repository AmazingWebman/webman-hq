<?php
/**
 * Client home.
 *
 * @var object|null $client
 * @var array       $sites
 * @var array       $attention
 * @var array       $working
 * @var array       $activity
 */
defined( 'ABSPATH' ) || exit;
$whq_user = wp_get_current_user();
$whq_name  = $whq_user->first_name ? $whq_user->first_name : $whq_user->display_name;
$whq_multi = count( $sites ) > 1;
?>
<div class="whq-page whq-stack-lg">
	<div class="whq-greeting">
		<h1><?php
			/* translators: %s first name */
			printf( esc_html__( 'Hi %s', 'webman-hq' ), esc_html( $whq_name ) );
		?></h1>
		<?php if ( $client ) : ?>
			<p class="whq-muted">
				<?php echo esc_html( $client->business_name ); ?>
				<?php if ( 1 === count( $sites ) ) : ?>
					· <?php echo esc_html( WHQ_DB::site_label( $sites[0] ) ); ?>
				<?php endif; ?>
			</p>
		<?php endif; ?>
	</div>

	<a class="whq-btn whq-btn--primary whq-btn--lg whq-mobile-only" href="<?php echo esc_url( WHQ_Portal::url( 'ask' ) ); ?>">
		<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
		<?php esc_html_e( 'Ask for something', 'webman-hq' ); ?>
	</a>

	<div class="whq-cols">
	<div class="whq-cols__main whq-stack-lg">
	<?php if ( $attention ) : ?>
		<section class="whq-attention" aria-labelledby="whq-att">
			<h2 id="whq-att"><?php
				/* translators: %d number of items */
				printf( esc_html__( 'Needs your attention (%d)', 'webman-hq' ), count( $attention ) );
			?></h2>
			<?php foreach ( $attention as $req ) : ?>
				<div class="whq-attention__item">
					<div class="whq-attention__text">
						<span class="whq-strong"><?php echo esc_html( $req->title ); ?></span>
						<span class="whq-meta"><?php
						if ( 'pending' === $req->quote_status ) {
							/* translators: %s amount */
							printf( esc_html__( 'Quote %s · waiting for your OK', 'webman-hq' ), esc_html( whq_money( $req->quote_amount ) ) );
						} elseif ( 'ready' === $req->status ) {
							esc_html_e( 'Ready for you to check', 'webman-hq' );
						} else {
							esc_html_e( 'We need a reply from you', 'webman-hq' );
						}
						?></span>
					</div>
					<a class="whq-btn whq-btn--sm <?php echo 'pending' === $req->quote_status ? 'whq-btn--primary' : 'whq-btn--outline'; ?>" href="<?php echo esc_url( WHQ_Portal::url( 'requests/' . $req->id ) ); ?>">
						<?php
						if ( 'pending' === $req->quote_status ) {
							esc_html_e( 'Review', 'webman-hq' );
						} elseif ( 'ready' === $req->status ) {
							esc_html_e( 'Check', 'webman-hq' );
						} else {
							esc_html_e( 'Reply', 'webman-hq' );
						}
						?>
					</a>
				</div>
			<?php endforeach; ?>
		</section>
	<?php else : ?>
		<div class="whq-allclear">
			<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>
			<?php esc_html_e( 'You\'re all caught up. Nothing needs you right now.', 'webman-hq' ); ?>
		</div>
	<?php endif; ?>

	<section class="whq-stack" aria-labelledby="whq-working">
		<h2 id="whq-working" class="whq-h2"><?php esc_html_e( 'What we\'re working on', 'webman-hq' ); ?></h2>
		<?php if ( $working ) : ?>
			<?php foreach ( $working as $req ) : ?>
				<?php include WHQ_DIR . 'templates/partials/request-card.php'; ?>
			<?php endforeach; ?>
		<?php else : ?>
			<p class="whq-muted"><?php esc_html_e( 'Nothing on the go right now. Need something? Tap "Ask for something".', 'webman-hq' ); ?></p>
		<?php endif; ?>
	</section>

	</div>
	<div class="whq-cols__side whq-stack-lg">
	<?php if ( $activity ) : ?>
		<section class="whq-stack" aria-labelledby="whq-recent">
			<h2 id="whq-recent" class="whq-h2"><?php esc_html_e( 'Recent updates', 'webman-hq' ); ?></h2>
			<ul class="whq-activity">
				<?php foreach ( $activity as $item ) : ?>
					<li>
						<?php if ( $item->request_id ) : ?>
							<a href="<?php echo esc_url( WHQ_Portal::url( 'requests/' . $item->request_id ) ); ?>"><?php echo esc_html( $item->summary ); ?></a>
						<?php else : ?>
							<?php echo esc_html( $item->summary ); ?>
						<?php endif; ?>
						<span class="whq-meta">· <?php echo esc_html( whq_when( $item->created_at ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

		<?php if ( $sites ) : ?>
			<section class="whq-card whq-stack-sm whq-desktop-only" aria-labelledby="whq-sites">
				<h2 id="whq-sites" class="whq-h2"><?php echo esc_html( _n( 'Your website', 'Your websites', count( $sites ), 'webman-hq' ) ); ?></h2>
				<ul class="whq-sitelinks">
				<?php foreach ( $sites as $site ) : ?>
					<li>
						<a href="<?php echo esc_url( $site->url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( WHQ_DB::site_label( $site ) ); ?></a>
						<?php if ( $whq_multi ) : ?>
							<a class="whq-meta" href="<?php echo esc_url( add_query_arg( 'site', (int) $site->id, WHQ_Portal::url( 'requests' ) ) ); ?>"><?php esc_html_e( 'Requests', 'webman-hq' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
				</ul>
				<p class="whq-hint"><?php
					/* translators: %s reply time */
					printf( esc_html__( 'We reply within %s.', 'webman-hq' ), esc_html( $settings['reply_time'] ) );
				?></p>
			</section>
		<?php endif; ?>
	</div>
	</div>
</div>
