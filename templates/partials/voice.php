<?php
/**
 * "Record a voice note" (shown only when the browser can record).
 *
 * @var string $whq_voice_label Button text.
 */
defined( 'ABSPATH' ) || exit;
?>
<div class="whq-voice" data-whq-voice data-max-seconds="300" hidden>
	<button type="button" class="whq-btn whq-btn--outline whq-voice__start" data-voice-start>
		<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="2" width="6" height="12" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v4"/></svg>
		<span><?php echo esc_html( $whq_voice_label ?? __( 'Record a voice note', 'webman-hq' ) ); ?></span>
	</button>
	<div class="whq-voice__rec" data-voice-recording hidden>
		<span class="whq-voice__dot" aria-hidden="true"></span>
		<span class="whq-voice__time" data-voice-time>0:00</span>
		<span class="whq-voice__label"><?php esc_html_e( 'Recording…', 'webman-hq' ); ?></span>
		<button type="button" class="whq-btn whq-btn--primary whq-btn--sm" data-voice-stop><?php esc_html_e( 'Stop', 'webman-hq' ); ?></button>
	</div>
	<div class="whq-voice__done" data-voice-done hidden>
		<audio controls preload="metadata" data-voice-audio></audio>
		<div class="whq-row">
			<button type="button" class="whq-btn whq-btn--outline whq-btn--sm" data-voice-again><?php esc_html_e( 'Record again', 'webman-hq' ); ?></button>
			<button type="button" class="whq-btn whq-btn--outline whq-btn--sm" data-voice-delete><?php esc_html_e( 'Delete', 'webman-hq' ); ?></button>
		</div>
		<p class="whq-hint"><?php esc_html_e( 'Your voice note will be sent with this message.', 'webman-hq' ); ?></p>
	</div>
	<p class="whq-hint whq-voice__status" data-voice-status aria-live="polite"></p>
</div>
