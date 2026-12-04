<?php
/**
 * HTML email layout.
 *
 * @var string $heading
 * @var string $body_html
 * @var string $button_text
 * @var string $button_url
 * @var string $reply_note
 * @var array  $s Settings.
 */
defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html( $heading ); ?></title></head>
<body style="margin:0;padding:0;background:#F6F7F9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#111827">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F6F7F9;padding:24px 12px">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#FFFFFF;border-radius:16px;border:1px solid #E5E7EB">
<?php if ( ! empty( $reply_note ) ) : ?>
<tr><td style="padding:14px 28px 0;font-size:12px;color:#9CA3AF">## <?php esc_html_e( 'Reply above this line', 'webman-hq' ); ?> ##</td></tr>
<?php endif; ?>
<tr><td style="padding:24px 28px 8px;font-family:Menlo,Consolas,monospace;font-size:15px;font-weight:700">
<?php if ( $s['logo_url'] ) : ?>
<img src="<?php echo esc_url( $s['logo_url'] ); ?>" alt="<?php echo esc_attr( $s['portal_name'] ); ?>" style="max-height:36px">
<?php else : ?>
<span style="color:<?php echo esc_attr( $s['accent'] ); ?>">&gt;</span> <?php echo esc_html( $s['wordmark'] ); ?>
<?php endif; ?>
</td></tr>
<tr><td style="padding:16px 28px 8px">
<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3"><?php echo esc_html( $heading ); ?></h1>
<div style="font-size:16px;line-height:1.55;color:#374151"><?php echo wp_kses_post( $body_html ); ?></div>
<?php if ( $button_text && $button_url ) : ?>
<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 24px"><tr><td style="background:#111827;border-radius:12px">
<a href="<?php echo esc_url( $button_url ); ?>" style="display:inline-block;padding:14px 28px;color:#FFFFFF;font-size:16px;font-weight:600;text-decoration:none"><?php echo esc_html( $button_text ); ?></a>
</td></tr></table>
<?php endif; ?>
<?php if ( ! empty( $html_after ) ) : ?>
<?php echo wp_kses_post( $html_after ); ?>
<?php endif; ?>
<?php if ( ! empty( $reply_note ) ) : ?>
<p style="margin:0 0 16px;font-size:14px;color:#6B7280"><?php echo esc_html( $reply_note ); ?></p>
<?php endif; ?>
</td></tr>
<tr><td style="padding:16px 28px 24px;border-top:1px solid #F3F4F6;font-size:13px;color:#6B7280">
<?php echo esc_html( $s['business_name'] ); ?> · <?php echo esc_html( $s['portal_name'] ); ?>
</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
