<?php
/**
 * Portal page shell.
 *
 * @var string $title
 * @var string $whq_view Template file to include.
 * @var string $layout   'app' or 'bare'.
 * @var array  $settings
 * @var array  $flashes
 * @var string $nav      Active nav item (app layout).
 */
defined( 'ABSPATH' ) || exit;
$nav  = $nav ?? '';
$user = wp_get_current_user();
?><!doctype html>
<html lang="en-GB">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#111827">
<title><?php echo esc_html( $title . ( $title === $settings['portal_name'] ? '' : ' · ' . $settings['portal_name'] ) ); ?></title>
<link rel="stylesheet" href="<?php echo esc_url( WHQ_URL . 'assets/portal.css?v=' . WHQ_VERSION ); ?>">
<style>:root{--whq-accent:<?php echo esc_html( sanitize_hex_color( $settings['accent'] ) ? $settings['accent'] : '#4D7C0F' ); ?>}</style>
</head>
<body class="whq whq--<?php echo esc_attr( $layout ); ?>">
<a class="whq-skip" href="#whq-main"><?php esc_html_e( 'Skip to content', 'webman-hq' ); ?></a>
<div class="whq-app">
<?php if ( 'app' === $layout ) : ?>
	<header class="whq-topbar">
		<a class="whq-wordmark" href="<?php echo esc_url( WHQ_Portal::url() ); ?>">
			<?php if ( $settings['logo_url'] ) : ?>
				<img src="<?php echo esc_url( $settings['logo_url'] ); ?>" alt="<?php echo esc_attr( $settings['portal_name'] ); ?>">
			<?php else : ?>
				<span class="whq-caret" aria-hidden="true">&gt;</span> <?php echo esc_html( $settings['wordmark'] ); ?>
			<?php endif; ?>
		</a>
		<a class="whq-avatar" href="<?php echo esc_url( WHQ_Portal::url( 'account' ) ); ?>" aria-label="<?php esc_attr_e( 'My account', 'webman-hq' ); ?>"><?php echo esc_html( WHQ_Portal::initials( $user ) ); ?></a>
	</header>

	<?php
	$whq_client_id = whq_user_client_id();
	$whq_client    = $whq_client_id ? WHQ_DB::get_client( $whq_client_id ) : null;
	$whq_waiting   = $whq_client_id ? count( WHQ_Requests::needs_attention( $whq_client_id ) ) : 0;
	?>
	<aside class="whq-sidebar" aria-label="<?php esc_attr_e( 'Sidebar', 'webman-hq' ); ?>">
		<a class="whq-sidebar__brand" href="<?php echo esc_url( WHQ_Portal::url() ); ?>">
			<?php if ( $settings['logo_url'] ) : ?>
				<img src="<?php echo esc_url( $settings['logo_url'] ); ?>" alt="<?php echo esc_attr( $settings['portal_name'] ); ?>">
			<?php else : ?>
				&gt; <?php echo esc_html( $settings['wordmark'] ); ?>
			<?php endif; ?>
		</a>
		<a class="whq-sidebar__cta" href="<?php echo esc_url( WHQ_Portal::url( 'ask' ) ); ?>">
			<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
			<?php esc_html_e( 'Ask for something', 'webman-hq' ); ?>
		</a>
		<nav class="whq-sidebar__nav" aria-label="<?php esc_attr_e( 'Main', 'webman-hq' ); ?>">
			<a href="<?php echo esc_url( WHQ_Portal::url() ); ?>" <?php echo 'home' === $nav ? 'aria-current="page"' : ''; ?>>
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/></svg>
				<?php esc_html_e( 'Home', 'webman-hq' ); ?>
			</a>
			<a href="<?php echo esc_url( WHQ_Portal::url( 'requests' ) ); ?>" <?php echo 'requests' === $nav ? 'aria-current="page"' : ''; ?>>
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>
				<?php esc_html_e( 'Requests', 'webman-hq' ); ?>
				<?php if ( $whq_waiting ) : ?>
					<span class="whq-sidebar__count"><?php echo (int) $whq_waiting; ?><span class="whq-sr"> <?php esc_html_e( 'need you', 'webman-hq' ); ?></span></span>
				<?php endif; ?>
			</a>
			<a href="<?php echo esc_url( WHQ_Portal::url( 'account' ) ); ?>" <?php echo 'account' === $nav ? 'aria-current="page"' : ''; ?>>
				<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>
				<?php esc_html_e( 'Account', 'webman-hq' ); ?>
			</a>
		</nav>
		<a class="whq-sidebar__me" href="<?php echo esc_url( WHQ_Portal::url( 'account' ) ); ?>">
			<span class="whq-sidebar__avatar" aria-hidden="true"><?php echo esc_html( WHQ_Portal::initials( $user ) ); ?></span>
			<span class="whq-sidebar__who">
				<span class="whq-sidebar__name"><?php echo esc_html( $user->display_name ); ?></span>
				<?php if ( $whq_client ) : ?><span class="whq-sidebar__biz"><?php echo esc_html( $whq_client->business_name ); ?></span><?php endif; ?>
			</span>
		</a>
	</aside>
<?php endif; ?>

	<main id="whq-main" class="whq-main">
		<?php foreach ( $flashes as $flash ) : ?>
			<div class="whq-flash whq-flash--<?php echo esc_attr( $flash['type'] ); ?>" role="<?php echo 'error' === $flash['type'] ? 'alert' : 'status'; ?>">
				<?php if ( 'success' === $flash['type'] ) : ?>
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>
				<?php endif; ?>
				<span><?php echo esc_html( $flash['text'] ); ?></span>
			</div>
		<?php endforeach; ?>
		<?php include $whq_view; ?>
	</main>

<?php if ( 'app' === $layout ) : ?>
	<nav class="whq-tabbar" aria-label="<?php esc_attr_e( 'Main', 'webman-hq' ); ?>">
		<a href="<?php echo esc_url( WHQ_Portal::url() ); ?>" <?php echo 'home' === $nav ? 'aria-current="page"' : ''; ?>>
			<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/></svg>
			<?php esc_html_e( 'Home', 'webman-hq' ); ?>
		</a>
		<a href="<?php echo esc_url( WHQ_Portal::url( 'requests' ) ); ?>" <?php echo 'requests' === $nav ? 'aria-current="page"' : ''; ?>>
			<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg>
			<?php esc_html_e( 'Requests', 'webman-hq' ); ?>
		</a>
		<a href="<?php echo esc_url( WHQ_Portal::url( 'account' ) ); ?>" <?php echo 'account' === $nav ? 'aria-current="page"' : ''; ?>>
			<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/></svg>
			<?php esc_html_e( 'Account', 'webman-hq' ); ?>
		</a>
	</nav>
<?php endif; ?>
</div>
<script src="<?php echo esc_url( WHQ_URL . 'assets/portal.js?v=' . WHQ_VERSION ); ?>" defer></script>
</body>
</html>
