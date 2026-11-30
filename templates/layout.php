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
