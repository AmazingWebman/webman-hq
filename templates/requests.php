<?php
/**
 * Request list with Open / Done tabs.
 *
 * @var string $view
 * @var array  $open
 * @var array  $done
 * @var array  $list
 * @var array  $sites
 * @var int    $site_id
 */
defined( 'ABSPATH' ) || exit;
$whq_base  = WHQ_Portal::url( 'requests' );
$whq_multi = count( $sites ) > 1;
if ( $site_id ) {
	$whq_base = add_query_arg( 'site', $site_id, $whq_base );
}
?>
<div class="whq-page whq-stack">
	<div class="whq-pagehead whq-pagehead--split">
		<h1><?php esc_html_e( 'Requests', 'webman-hq' ); ?></h1>
		<a class="whq-btn whq-btn--primary whq-btn--pill whq-mobile-only" href="<?php echo esc_url( WHQ_Portal::url( 'ask' ) ); ?>">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
			<?php esc_html_e( 'Ask', 'webman-hq' ); ?>
		</a>
	</div>

	<nav class="whq-tabs" aria-label="<?php esc_attr_e( 'Filter requests', 'webman-hq' ); ?>">
		<a href="<?php echo esc_url( $whq_base ); ?>" <?php echo 'open' === $view ? 'aria-current="page"' : ''; ?>><?php
			/* translators: %d count */
			printf( esc_html__( 'Open (%d)', 'webman-hq' ), count( $open ) );
		?></a>
		<a href="<?php echo esc_url( add_query_arg( 'view', 'done', $whq_base ) ); ?>" <?php echo 'done' === $view ? 'aria-current="page"' : ''; ?>><?php
			/* translators: %d count */
			printf( esc_html__( 'Done (%d)', 'webman-hq' ), count( $done ) );
		?></a>
	</nav>

	<?php if ( $whq_multi ) : ?>
		<form class="whq-sitefilter" method="get" action="<?php echo esc_url( WHQ_Portal::url( 'requests' ) ); ?>">
			<label class="whq-label" for="whq-site-filter"><?php esc_html_e( 'Website', 'webman-hq' ); ?></label>
			<?php if ( 'done' === $view ) : ?><input type="hidden" name="view" value="done"><?php endif; ?>
			<select class="whq-input" id="whq-site-filter" name="site" data-whq-autosubmit>
				<option value="0"><?php esc_html_e( 'All websites', 'webman-hq' ); ?></option>
				<?php foreach ( $sites as $site ) : ?>
					<option value="<?php echo (int) $site->id; ?>" <?php selected( $site_id, (int) $site->id ); ?>><?php echo esc_html( WHQ_DB::site_label( $site ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<noscript><button class="whq-btn whq-btn--outline whq-btn--sm" type="submit"><?php esc_html_e( 'Show', 'webman-hq' ); ?></button></noscript>
		</form>
	<?php endif; ?>

	<?php if ( $list ) : ?>
		<div class="whq-reqlist">
			<div class="whq-reqlist__head" aria-hidden="true">
				<span><?php esc_html_e( 'Request', 'webman-hq' ); ?></span>
				<span><?php esc_html_e( 'Website', 'webman-hq' ); ?></span>
				<span><?php esc_html_e( 'Status', 'webman-hq' ); ?></span>
				<span><?php esc_html_e( 'Updated', 'webman-hq' ); ?></span>
			</div>
			<?php foreach ( $list as $req ) : ?>
				<?php include WHQ_DIR . 'templates/partials/request-card.php'; ?>
			<?php endforeach; ?>
		</div>
	<?php else : ?>
		<div class="whq-empty">
			<p><?php echo 'done' === $view ? esc_html__( 'Nothing finished yet.', 'webman-hq' ) : esc_html__( 'No open requests. Need something done?', 'webman-hq' ); ?></p>
			<?php if ( 'open' === $view ) : ?>
				<a class="whq-btn whq-btn--outline" href="<?php echo esc_url( WHQ_Portal::url( 'ask' ) ); ?>"><?php esc_html_e( 'Ask for something', 'webman-hq' ); ?></a>
			<?php endif; ?>
		</div>
	<?php endif; ?>
</div>
