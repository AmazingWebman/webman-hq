<?php
/**
 * Turns a raw email into what HQ needs: headers, plain text and attachments.
 * Handles multipart, base64, quoted-printable, charsets and encoded headers.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Mime {

	/**
	 * @return array{headers:array,from:string,from_name:string,subject:string,message_id:string,refs:string,text:string,html:string,attachments:array}
	 */
	public static function parse( $raw ) {
		$out = array(
			'headers'     => array(),
			'raw_headers' => '',
			'to'          => array(),
			'from'        => '',
			'from_name'   => '',
			'subject'     => '',
			'message_id'  => '',
			'refs'        => '',
			'text'        => '',
			'html'        => '',
			'attachments' => array(),
		);
		$raw = str_replace( "\r\n", "\n", (string) $raw );
		list( $head, $body ) = self::split( $raw );
		$headers            = self::headers( $head );
		$out['headers']     = $headers;
		$out['raw_headers'] = preg_replace( "/\n[ \t]+/", ' ', $head );
		preg_match_all( '/[A-Z0-9._%+\'-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', self::decode_header( ( $headers['to'] ?? '' ) . ', ' . ( $headers['cc'] ?? '' ) ), $m );
		$out['to'] = array_values( array_unique( array_map( 'strtolower', $m[0] ) ) );

		list( $out['from'], $out['from_name'] ) = self::address( $headers['from'] ?? '' );
		$out['subject']    = trim( self::decode_header( $headers['subject'] ?? '' ) );
		$out['message_id'] = trim( $headers['message-id'] ?? '', " <>\t" );
		$out['refs']       = trim( ( $headers['in-reply-to'] ?? '' ) . ' ' . ( $headers['references'] ?? '' ) );

		self::walk( $headers, $body, $out, 0 );
		return $out;
	}

	private static function split( $raw ) {
		$pos = strpos( $raw, "\n\n" );
		if ( false === $pos ) {
			return array( $raw, '' );
		}
		return array( substr( $raw, 0, $pos ), substr( $raw, $pos + 2 ) );
	}

	/** Unfolded, lower-case keyed headers (first value wins). */
	public static function headers( $head ) {
		$head = preg_replace( "/\n[ \t]+/", ' ', $head );
		$out  = array();
		foreach ( explode( "\n", $head ) as $line ) {
			$p = strpos( $line, ':' );
			if ( false === $p ) {
				continue;
			}
			$k = strtolower( trim( substr( $line, 0, $p ) ) );
			if ( ! isset( $out[ $k ] ) ) {
				$out[ $k ] = trim( substr( $line, $p + 1 ) );
			}
		}
		return $out;
	}

	public static function decode_header( $value ) {
		if ( false === strpos( $value, '=?' ) ) {
			return $value;
		}
		$value   = preg_replace( '/\?=\s+=\?/', '?==?', $value ); // Adjacent encoded words join without the space.
		$decoded = function_exists( 'iconv_mime_decode' ) ? @iconv_mime_decode( $value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8' ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( false === $decoded && function_exists( 'mb_decode_mimeheader' ) ) {
			$decoded = mb_decode_mimeheader( $value );
		}
		return false === $decoded ? $value : $decoded;
	}

	/** array( email, name ) from a From header. */
	public static function address( $value ) {
		$value = self::decode_header( $value );
		if ( preg_match( '/^(.*)<([^>]+)>/', $value, $m ) ) {
			return array( strtolower( trim( $m[2] ) ), trim( $m[1], " \"'" ) );
		}
		return array( strtolower( trim( $value ) ), '' );
	}

	/** Value and parameters of a header like Content-Type. */
	private static function params( $value ) {
		$parts  = preg_split( '/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', (string) $value );
		$main   = strtolower( trim( array_shift( $parts ) ) );
		$params = array();
		foreach ( $parts as $p ) {
			$eq = strpos( $p, '=' );
			if ( false === $eq ) {
				continue;
			}
			$k = strtolower( trim( substr( $p, 0, $eq ) ) );
			$v = trim( trim( substr( $p, $eq + 1 ) ), '"' );
			// RFC 2231: filename*=UTF-8''name%20here, or split filename*0*=...
			if ( preg_match( '/^([a-z]+)\*(\d+)?\*?$/', $k, $m ) ) {
				$k = $m[1];
				if ( preg_match( "/^([^']*)'[^']*'(.*)$/", $v, $mm ) ) {
					$v = self::to_utf8( rawurldecode( $mm[2] ), $mm[1] );
				} else {
					$v = rawurldecode( $v );
				}
				$params[ $k ] = ( isset( $m[2] ) && '' !== $m[2] && '0' !== $m[2] && isset( $params[ $k ] ) ) ? $params[ $k ] . $v : $v;
				continue;
			}
			$params[ $k ] = self::decode_header( $v );
		}
		return array( $main, $params );
	}

	private static function to_utf8( $text, $charset ) {
		$charset = strtolower( trim( (string) $charset ) );
		if ( '' === $charset || 'utf-8' === $charset || 'utf8' === $charset || 'us-ascii' === $charset ) {
			return $text;
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			$encodings = array_map( 'strtolower', mb_list_encodings() );
			if ( in_array( $charset, $encodings, true ) ) {
				return mb_convert_encoding( $text, 'UTF-8', $charset );
			}
		}
		$conv = function_exists( 'iconv' ) ? @iconv( $charset, 'UTF-8//TRANSLIT', $text ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return false === $conv ? $text : $conv;
	}

	private static function decode_body( $body, $encoding ) {
		switch ( strtolower( trim( (string) $encoding ) ) ) {
			case 'base64':
				return (string) base64_decode( preg_replace( '/\s+/', '', $body ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions
			case 'quoted-printable':
				return quoted_printable_decode( $body );
			default:
				return $body;
		}
	}

	private static function walk( $headers, $body, &$out, $depth ) {
		if ( $depth > 8 ) {
			return;
		}
		list( $type, $tp ) = self::params( $headers['content-type'] ?? 'text/plain' );
		list( $disp, $dp ) = self::params( $headers['content-disposition'] ?? '' );

		if ( 0 === strpos( $type, 'multipart/' ) && ! empty( $tp['boundary'] ) ) {
			$b     = '--' . $tp['boundary'];
			$parts = explode( "\n" . $b, "\n" . $body );
			array_shift( $parts ); // Preamble.
			foreach ( $parts as $part ) {
				if ( 0 === strpos( $part, '--' ) ) {
					break; // Closing boundary.
				}
				$part = preg_replace( '/^[ \t]*\n/', '', $part, 1 );
				list( $ph, $pb ) = self::split( $part );
				self::walk( self::headers( $ph ), $pb, $out, $depth + 1 );
			}
			return;
		}

		$data     = self::decode_body( $body, $headers['content-transfer-encoding'] ?? '' );
		$filename = $dp['filename'] ?? ( $tp['name'] ?? '' );
		$is_file  = 'attachment' === $disp || ( '' !== $filename && 0 !== strpos( $type, 'text/' ) ) || ( '' !== $filename && 'inline' !== $disp );

		if ( ! $is_file && 'text/plain' === $type && '' === $out['text'] ) {
			$out['text'] = self::to_utf8( $data, $tp['charset'] ?? '' );
			return;
		}
		if ( ! $is_file && 'text/html' === $type && '' === $out['html'] ) {
			$out['html'] = self::to_utf8( $data, $tp['charset'] ?? '' );
			return;
		}
		if ( 'message/rfc822' === $type && ! $filename ) {
			$filename = 'forwarded-email.eml';
		}
		if ( '' === $filename ) {
			if ( 0 === strpos( $type, 'text/' ) ) {
				return; // Extra text parts (e.g. a second body) are skipped.
			}
			$ext      = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'application/pdf' => 'pdf' );
			$filename = 'attachment.' . ( $ext[ $type ] ?? 'bin' );
		}
		$out['attachments'][] = array(
			'name'       => $filename,
			'type'       => $type,
			'data'       => $data,
			'inline'     => 'inline' === $disp || ! empty( $headers['content-id'] ),
			'content_id' => trim( $headers['content-id'] ?? '', '<> ' ),
		);
	}

	/** Readable text from an HTML email body. */
	public static function html_to_text( $html ) {
		$html = preg_replace( '#<(script|style|head)[^>]*>.*?</\1>#is', '', $html );
		// Gmail and Apple Mail put the quoted reply in these; keep a marker so it can be cut.
		$html = preg_replace( '#<(div|blockquote)[^>]*class="[^"]*(gmail_quote|gmail_attr)[^"]*"[^>]*>#i', "\n[[WHQ_QUOTE]]\n", $html );
		$html = preg_replace( '#<blockquote[^>]*type="cite"[^>]*>#i', "\n[[WHQ_QUOTE]]\n", $html );
		$html = preg_replace( '#<div[^>]*id="(appendonsend|divRplyFwdMsg)"[^>]*>#i', "\n[[WHQ_QUOTE]]\n", $html );
		$html = preg_replace( '#<a [^>]*href="(https?://[^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $html );
		$html = preg_replace( '#<br\s*/?>#i', "\n", $html );
		$html = preg_replace( '#</(p|div|li|h[1-6]|tr|blockquote)>#i', "\n", $html );
		$html = preg_replace( '#<li[^>]*>#i', '- ', $html );
		$text = html_entity_decode( wp_strip_all_tags( $html, false ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = str_replace( "\xC2\xA0", ' ', $text );
		// Links whose text is already the address: "https://x (https://x)" -> "https://x".
		$text = preg_replace( '#(https?://\S+) \(\1\)#', '$1', $text );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}
}
