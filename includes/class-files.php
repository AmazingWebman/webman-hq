<?php
/**
 * Private file uploads: stored outside public view, downloaded only by
 * the client who owns them or by an HQ admin.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Files {

	const MAX_FILES = 10;

	public static function init() {}

	public static function allowed_types() {
		return array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
			'webp'         => 'image/webp',
			'heic'         => 'image/heic',
			'pdf'          => 'application/pdf',
			'doc'          => 'application/msword',
			'docx'         => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
			'xls'          => 'application/vnd.ms-excel',
			'xlsx'         => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'ppt'          => 'application/vnd.ms-powerpoint',
			'pptx'         => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
			'csv'          => 'text/csv',
			'txt'          => 'text/plain',
			'zip'          => 'application/zip',
			'mp4|m4v'      => 'video/mp4',
			'mov|qt'       => 'video/quicktime',
			'webm'         => 'video/webm',
			'mp3'          => 'audio/mpeg',
			'm4a'          => 'audio/mp4',
			'weba'         => 'audio/webm',
			'ogg|oga|opus' => 'audio/ogg',
			'wav'          => 'audio/wav',
		);
	}

	/** Full path of a stored (non-link) file. */
	public static function path( $file ) {
		return $file && $file->stored_name ? self::dir() . '/' . basename( $file->stored_name ) : '';
	}

	public static function dir() {
		$uploads = wp_upload_dir( null, false );
		return trailingslashit( $uploads['basedir'] ) . 'webman-hq-private';
	}

	/** Create the private folder and block direct web access to it. */
	public static function protect_upload_dir() {
		$dir = self::dir();
		if ( ! file_exists( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" );
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php // Silence.\n" );
		}
	}

	/**
	 * Save uploaded files from $_FILES[ $field ] (multiple).
	 *
	 * @return array{saved:int[],errors:string[]}
	 */
	public static function handle_uploads( $field, $client_id, $request_id, $message_id = 0, $internal = false ) {
		$result = array( 'saved' => array(), 'errors' => array() );
		if ( empty( $_FILES[ $field ] ) || empty( $_FILES[ $field ]['name'] ) ) {
			return $result;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- validated per file below.
		$files = $_FILES[ $field ];
		$names = (array) $files['name'];
		$max   = self::max_bytes();
		self::protect_upload_dir();

		$count = 0;
		foreach ( $names as $i => $name ) {
			if ( '' === $name ) {
				continue;
			}
			if ( ++$count > self::MAX_FILES ) {
				/* translators: %d max number of files */
				$result['errors'][] = sprintf( __( 'Only %d files can be added at once.', 'webman-hq' ), self::MAX_FILES );
				break;
			}
			$tmp   = ( (array) $files['tmp_name'] )[ $i ];
			$error = ( (array) $files['error'] )[ $i ];
			$size  = (int) ( (array) $files['size'] )[ $i ];
			$name  = sanitize_file_name( wp_unslash( $name ) );

			if ( UPLOAD_ERR_OK !== $error || ! is_uploaded_file( $tmp ) ) {
				/* translators: %s file name */
				$result['errors'][] = sprintf( __( '%s could not be uploaded.', 'webman-hq' ), $name );
				continue;
			}
			if ( $size > $max ) {
				/* translators: 1: file name, 2: size limit in MB */
				$result['errors'][] = sprintf( __( '%1$s is too big (max %2$d MB).', 'webman-hq' ), $name, $max / MB_IN_BYTES );
				continue;
			}
			$check = wp_check_filetype_and_ext( $tmp, $name, self::allowed_types() );
			if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
				/* translators: %s file name */
				$result['errors'][] = sprintf( __( '%s is not a file type we accept.', 'webman-hq' ), $name );
				continue;
			}

			$stored = wp_generate_password( 32, false ) . '.' . $check['ext'];
			if ( ! move_uploaded_file( $tmp, self::dir() . '/' . $stored ) ) {
				/* translators: %s file name */
				$result['errors'][] = sprintf( __( '%s could not be saved.', 'webman-hq' ), $name );
				continue;
			}

			global $wpdb;
			$wpdb->insert( WHQ_DB::table( 'files' ), array(
				'client_id'     => (int) $client_id,
				'request_id'    => (int) $request_id,
				'message_id'    => (int) $message_id,
				'user_id'       => get_current_user_id(),
				'original_name' => $name,
				'stored_name'   => $stored,
				'mime'          => $check['type'],
				'size'          => $size,
				'is_internal'   => $internal ? 1 : 0,
				'created_at'    => WHQ_DB::now(),
			) );
			$result['saved'][] = (int) $wpdb->insert_id;
			WHQ_Transcribe::after_save( (int) $wpdb->insert_id );
		}
		return $result;
	}

	/** Files from a form upload, or from an email ($extra['attachments']). */
	public static function attach( array $extra, $client_id, $request_id, $message_id, $user_id, $internal = false ) {
		if ( empty( $extra['attachments'] ) ) {
			return self::handle_uploads( 'whq_files', $client_id, $request_id, $message_id, $internal );
		}
		$result = array( 'saved' => array(), 'errors' => array() );
		foreach ( array_slice( $extra['attachments'], 0, self::MAX_FILES ) as $a ) {
			$id = self::save_data( $a['name'], $a['data'], $client_id, $request_id, $message_id, $user_id, $internal );
			if ( is_wp_error( $id ) ) {
				$result['errors'][] = $id->get_error_message();
			} else {
				$result['saved'][] = $id;
			}
		}
		return $result;
	}

	/** Save file contents (e.g. an email attachment) with the same checks as uploads. */
	public static function save_data( $name, $data, $client_id, $request_id, $message_id, $user_id, $internal = false ) {
		$name = sanitize_file_name( (string) $name );
		$size = strlen( (string) $data );
		if ( $size > self::max_bytes() ) {
			/* translators: 1: file name, 2: size limit in MB */
			return new WP_Error( 'size', sprintf( __( '%1$s is too big (max %2$d MB).', 'webman-hq' ), $name, self::max_mb() ) );
		}
		self::protect_upload_dir();
		$tmp = wp_tempnam( $name );
		file_put_contents( $tmp, $data ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$check = wp_check_filetype_and_ext( $tmp, $name, self::allowed_types() );
		if ( empty( $check['ext'] ) || empty( $check['type'] ) ) {
			wp_delete_file( $tmp );
			/* translators: %s file name */
			return new WP_Error( 'type', sprintf( __( '%s is not a file type we accept.', 'webman-hq' ), $name ) );
		}
		$stored = wp_generate_password( 32, false ) . '.' . $check['ext'];
		if ( ! @rename( $tmp, self::dir() . '/' . $stored ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
			wp_delete_file( $tmp );
			/* translators: %s file name */
			return new WP_Error( 'save', sprintf( __( '%s could not be saved.', 'webman-hq' ), $name ) );
		}
		global $wpdb;
		$wpdb->insert( WHQ_DB::table( 'files' ), array(
			'client_id'     => (int) $client_id,
			'request_id'    => (int) $request_id,
			'message_id'    => (int) $message_id,
			'user_id'       => (int) $user_id,
			'original_name' => $name,
			'stored_name'   => $stored,
			'mime'          => $check['type'],
			'size'          => $size,
			'is_internal'   => $internal ? 1 : 0,
			'created_at'    => WHQ_DB::now(),
		) );
		$id = (int) $wpdb->insert_id;
		WHQ_Transcribe::after_save( $id );
		return $id;
	}

	public static function get( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . WHQ_DB::table( 'files' ) . ' WHERE id = %d', $id ) );
	}

	/** Files for a request, grouped by message_id (0 = attached to the request itself). */
	public static function for_request( $request_id, $include_internal = false ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM ' . WHQ_DB::table( 'files' ) . ' WHERE request_id = %d' . ( $include_internal ? '' : ' AND is_internal = 0' ) . ' ORDER BY id ASC',
			$request_id
		) );
		$grouped = array();
		foreach ( $rows as $row ) {
			$grouped[ (int) $row->message_id ][] = $row;
		}
		return $grouped;
	}

	public static function can_access( $file ) {
		if ( ! $file || ! is_user_logged_in() ) {
			return false;
		}
		if ( whq_can_manage() ) {
			return true;
		}
		return ! $file->is_internal && (int) $file->client_id === whq_user_client_id() && $file->client_id > 0;
	}

	/** Largest single upload allowed: our setting, capped by the server's PHP limits. */
	public static function max_bytes() {
		$setting = (int) WHQ_Settings::get( 'max_upload_mb' ) * MB_IN_BYTES;
		$server  = (int) wp_max_upload_size();
		return $server > 0 ? min( $setting, $server ) : $setting;
	}

	public static function max_mb() {
		return max( 1, (int) floor( self::max_bytes() / MB_IN_BYTES ) );
	}

	/**
	 * Save shared links (Google Drive, Dropbox, WeTransfer…) for big files.
	 *
	 * @param string $text One or more links, separated by spaces or new lines.
	 * @return array{saved:int[],errors:string[]}
	 */
	public static function add_links( $text, $client_id, $request_id, $message_id = 0, $internal = false ) {
		global $wpdb;
		$result = array( 'saved' => array(), 'errors' => array() );
		$parts  = preg_split( '/\s+/', trim( (string) $text ), -1, PREG_SPLIT_NO_EMPTY );
		foreach ( array_slice( $parts, 0, 5 ) as $part ) {
			$ok   = (bool) preg_match( '#^(https?://|www\.)#i', $part );
			$url  = $ok ? esc_url_raw( $part, array( 'https', 'http' ) ) : '';
			$host = $url ? (string) wp_parse_url( $url, PHP_URL_HOST ) : '';
			if ( ! $host || false === strpos( $host, '.' ) ) {
				/* translators: %s what the client typed */
				$result['errors'][] = sprintf( __( '"%s" doesn\'t look like a web link, so it wasn\'t added.', 'webman-hq' ), mb_substr( $part, 0, 60 ) );
				continue;
			}
			$wpdb->insert( WHQ_DB::table( 'files' ), array(
				'client_id'     => (int) $client_id,
				'request_id'    => (int) $request_id,
				'message_id'    => (int) $message_id,
				'user_id'       => get_current_user_id(),
				'original_name' => self::link_label( $url ),
				'stored_name'   => '',
				'mime'          => 'link',
				'link_url'      => mb_substr( $url, 0, 500 ),
				'size'          => 0,
				'is_internal'   => $internal ? 1 : 0,
				'created_at'    => WHQ_DB::now(),
			) );
			$result['saved'][] = (int) $wpdb->insert_id;
			WHQ_Transcribe::after_save( (int) $wpdb->insert_id );
		}
		return $result;
	}

	/** Friendly name for a shared link, based on where it points. */
	public static function link_label( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$map  = array(
			'drive.google.com' => __( 'Google Drive link', 'webman-hq' ),
			'docs.google.com'  => __( 'Google Docs link', 'webman-hq' ),
			'photos.google.com' => __( 'Google Photos link', 'webman-hq' ),
			'wetransfer.com'   => __( 'WeTransfer link', 'webman-hq' ),
			'we.tl'            => __( 'WeTransfer link', 'webman-hq' ),
			'dropbox.com'      => __( 'Dropbox link', 'webman-hq' ),
			'onedrive.live.com' => __( 'OneDrive link', 'webman-hq' ),
			'1drv.ms'          => __( 'OneDrive link', 'webman-hq' ),
			'icloud.com'       => __( 'iCloud link', 'webman-hq' ),
		);
		foreach ( $map as $domain => $label ) {
			if ( $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) {
				return $label;
			}
		}
		return preg_replace( '/^www\./', '', $host );
	}

	public static function is_link( $file ) {
		return 'link' === $file->mime;
	}

	public static function is_wetransfer( $file ) {
		$host = strtolower( (string) wp_parse_url( (string) $file->link_url, PHP_URL_HOST ) );
		return self::is_link( $file ) && ( 'we.tl' === $host || 'wetransfer.com' === $host || '.wetransfer.com' === substr( $host, -15 ) );
	}

	/** Recorded in HQ with "Record a voice note". */
	public static function is_voice_note( $file ) {
		return (bool) preg_match( '/^voice-note/i', (string) $file->original_name );
	}

	public static function is_audio( $file ) {
		return 0 === strpos( $file->mime, 'audio/' ) || ( self::is_voice_note( $file ) && 0 === strpos( $file->mime, 'video/' ) );
	}

	public static function is_video( $file ) {
		return 0 === strpos( $file->mime, 'video/' );
	}

	public static function is_image( $file ) {
		return 0 === strpos( $file->mime, 'image/' ) && 'image/heic' !== $file->mime;
	}

	public static function url( $file ) {
		if ( self::is_link( $file ) ) {
			return $file->link_url;
		}
		return WHQ_Portal::url( 'file/' . (int) $file->id );
	}

	/** Stream a file to the browser after permission checks. */
	public static function serve( $id ) {
		$file = self::get( $id );
		if ( ! self::can_access( $file ) ) {
			status_header( 404 );
			wp_die( esc_html__( 'File not found.', 'webman-hq' ), '', array( 'response' => 404 ) );
		}
		$path = self::dir() . '/' . basename( $file->stored_name );
		if ( ! is_readable( $path ) ) {
			status_header( 404 );
			wp_die( esc_html__( 'File not found.', 'webman-hq' ), '', array( 'response' => 404 ) );
		}
		$inline = self::is_image( $file ) || self::is_video( $file ) || 0 === strpos( $file->mime, 'audio/' ) || 'application/pdf' === $file->mime;
		$size   = filesize( $path );
		$start  = 0;
		$end    = $size - 1;
		nocache_headers();
		header( 'Content-Type: ' . $file->mime );
		header( 'Accept-Ranges: bytes' );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'; sandbox" );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . str_replace( array( '"', "\r", "\n" ), '', $file->original_name ) . '"' );

		// Videos on iPhones and Safari need byte ranges to play.
		$range = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		if ( $range && preg_match( '/^bytes=(\d*)-(\d*)$/', $range, $m ) ) {
			if ( '' === $m[1] && '' !== $m[2] ) { // Last N bytes.
				$start = max( 0, $size - (int) $m[2] );
			} else {
				$start = (int) $m[1];
				$end   = '' === $m[2] ? $end : min( (int) $m[2], $end );
			}
			if ( $start > $end || $start >= $size ) {
				status_header( 416 );
				header( 'Content-Range: bytes */' . $size );
				exit;
			}
			status_header( 206 );
			header( 'Content-Range: bytes ' . $start . '-' . $end . '/' . $size );
		}
		$length = $end - $start + 1;
		header( 'Content-Length: ' . $length );

		// phpcs:disable WordPress.WP.AlternativeFunctions
		$fh = fopen( $path, 'rb' );
		fseek( $fh, $start );
		$left = $length;
		while ( $left > 0 && ! feof( $fh ) ) {
			$chunk = fread( $fh, (int) min( 1048576, $left ) );
			echo $chunk; // phpcs:ignore WordPress.Security.EscapeOutput
			$left -= strlen( $chunk );
			flush();
		}
		fclose( $fh );
		// phpcs:enable
		exit;
	}

	public static function human_size( $bytes ) {
		return size_format( (int) $bytes, $bytes >= MB_IN_BYTES ? 1 : 0 );
	}
}
