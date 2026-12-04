<?php
/**
 * Voice notes to text. Every audio file (recorded in HQ, or attached to an email)
 * is sent to a speech-to-text service and the words are saved with it, shown under
 * the player and included in HQ's emails, so there's a written record.
 *
 * Providers: ElevenLabs (Scribe) or OpenAI. You add the API key in Settings.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Transcribe {

	const KEY      = 'whq_stt_key';
	const RETRY    = 'whq_transcribe_retry';
	const ATTEMPTS = 3;

	public static function init() {
		add_action( self::RETRY, array( __CLASS__, 'retry' ) );
	}

	public static function providers() {
		return array(
			'elevenlabs' => array( 'ElevenLabs (Scribe)', 'scribe_v2' ),
			'openai'     => array( 'OpenAI', 'whisper-1' ),
		);
	}

	public static function provider() {
		$p = (string) WHQ_Settings::get( 'stt_provider' );
		return isset( self::providers()[ $p ] ) ? $p : '';
	}

	public static function enabled() {
		return '' !== self::provider() && '' !== self::api_key();
	}

	/* ---------- The API key, stored encrypted ---------- */

	private static function cipher_key() {
		return hash( 'sha256', wp_salt( 'auth' ) . 'whq-stt', true );
	}

	public static function save_key( $plain ) {
		$iv  = random_bytes( 16 );
		$enc = openssl_encrypt( (string) $plain, 'aes-256-cbc', self::cipher_key(), OPENSSL_RAW_DATA, $iv );
		update_option( self::KEY, base64_encode( $iv . $enc ), false ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
	}

	public static function api_key() {
		$raw = base64_decode( (string) get_option( self::KEY, '' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
		if ( strlen( $raw ) < 17 ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $raw, 16 ), 'aes-256-cbc', self::cipher_key(), OPENSSL_RAW_DATA, substr( $raw, 0, 16 ) );
		return false === $plain ? '' : $plain;
	}

	/* ---------- Transcribing ---------- */

	/** Called after any file is saved: transcribe it now if it's audio. */
	public static function after_save( $file_id ) {
		if ( ! self::enabled() ) {
			return;
		}
		$file = WHQ_Files::get( $file_id );
		if ( ! $file || ! WHQ_Files::is_audio( $file ) ) {
			return;
		}
		$result = self::transcribe_file( $file );
		if ( is_wp_error( $result ) ) {
			wp_schedule_single_event( time() + 120, self::RETRY, array( (int) $file->id, 1 ) );
		}
	}

	public static function retry( $file_id, $attempt = 1 ) {
		$file = WHQ_Files::get( $file_id );
		if ( ! $file || 'done' === $file->transcript_status ) {
			return;
		}
		$result = self::transcribe_file( $file );
		if ( is_wp_error( $result ) && $attempt < self::ATTEMPTS ) {
			wp_schedule_single_event( time() + 600 * $attempt, self::RETRY, array( (int) $file_id, $attempt + 1 ) );
		}
	}

	/** @return string|WP_Error The words spoken. */
	public static function transcribe_file( $file ) {
		$path = WHQ_Files::path( $file );
		if ( ! $path || ! is_readable( $path ) ) {
			return self::fail( $file, new WP_Error( 'missing', 'The audio file could not be found.' ) );
		}
		self::set( $file->id, array( 'transcript_status' => 'pending' ) );
		$text = self::request( file_get_contents( $path ), self::upload_name( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( is_wp_error( $text ) ) {
			return self::fail( $file, $text );
		}
		$text = trim( preg_replace( '/[ \t]+/', ' ', $text ) );
		self::set( $file->id, array(
			'transcript'        => '' === $text ? '' : $text,
			'transcript_status' => 'done',
		) );
		return $text;
	}

	/** Some services go by the file extension, so give recordings an audio name. */
	private static function upload_name( $file ) {
		$name = $file->original_name ? $file->original_name : 'audio.webm';
		return sanitize_file_name( $name );
	}

	private static function fail( $file, WP_Error $err ) {
		self::set( $file->id, array( 'transcript_status' => 'failed' ) );
		update_option( 'whq_stt_last_error', $err->get_error_message(), false );
		return $err;
	}

	private static function set( $file_id, array $fields ) {
		global $wpdb;
		$wpdb->update( WHQ_DB::table( 'files' ), $fields, array( 'id' => (int) $file_id ) );
	}

	/**
	 * Send audio bytes to the chosen service.
	 *
	 * @return string|WP_Error
	 */
	public static function request( $bytes, $filename, $provider = null, $key = null, $model = null ) {
		$provider = $provider ?? self::provider();
		$key      = $key ?? self::api_key();
		$model    = $model ? $model : ( WHQ_Settings::get( 'stt_model' ) ? WHQ_Settings::get( 'stt_model' ) : self::providers()[ $provider ][1] );
		$boundary = 'whq' . wp_generate_password( 24, false );
		$fields   = array( 'model' => $model );
		if ( 'elevenlabs' === $provider ) {
			$url     = 'https://api.elevenlabs.io/v1/speech-to-text';
			$headers = array( 'xi-api-key' => $key );
			$fields  = array(
				'model_id'         => $model,
				'tag_audio_events' => 'false',
				'language_code'    => 'en',
			);
		} elseif ( 'openai' === $provider ) {
			$url     = 'https://api.openai.com/v1/audio/transcriptions';
			$headers = array( 'Authorization' => 'Bearer ' . $key );
			$fields  = array(
				'model'           => $model,
				'response_format' => 'json',
				'language'        => 'en',
			);
		} else {
			return new WP_Error( 'stt', 'No speech-to-text service is set up.' );
		}
		$body = '';
		foreach ( $fields as $k => $v ) {
			$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$k}\"\r\n\r\n{$v}\r\n";
		}
		$body .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"" . str_replace( '"', '', $filename ) . "\"\r\nContent-Type: application/octet-stream\r\n\r\n" . $bytes . "\r\n--{$boundary}--\r\n";

		$res = wp_remote_post( $url, array(
			'timeout' => 90,
			'headers' => $headers + array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ),
			'body'    => $body,
		) );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'stt', 'Could not reach the speech-to-text service: ' . $res->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $json ) || ! isset( $json['text'] ) ) {
			$msg = '';
			if ( is_array( $json ) ) {
				$detail = $json['detail'] ?? ( $json['error'] ?? '' );
				$msg    = is_array( $detail ) ? ( $detail['message'] ?? wp_json_encode( $detail ) ) : (string) $detail;
			}
			if ( 401 === $code || 403 === $code ) {
				$msg = 'The API key was rejected. ' . $msg;
			}
			return new WP_Error( 'stt', trim( sprintf( 'Speech-to-text failed (HTTP %d). %s', $code, $msg ) ) );
		}
		return (string) $json['text'];
	}

	/** A one-second silent WAV, to check the key works without using real audio. */
	public static function test( $provider, $key ) {
		$rate = 16000;
		$data = str_repeat( "\0\0", $rate );
		$wav  = 'RIFF' . pack( 'V', 36 + strlen( $data ) ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16 ) . 'data' . pack( 'V', strlen( $data ) ) . $data;
		$res  = self::request( $wav, 'test.wav', $provider, $key );
		return is_wp_error( $res ) ? $res : true;
	}

	/** Transcripts for a request's opening (message 0) or one message, as plain text lines. */
	public static function for_message( $request_id, $message_id ) {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare(
			'SELECT transcript FROM ' . WHQ_DB::table( 'files' ) . " WHERE request_id = %d AND message_id = %d AND is_internal = 0 AND transcript <> '' ORDER BY id ASC", // phpcs:ignore WordPress.DB.PreparedSQL
			$request_id,
			$message_id
		) );
	}
}
