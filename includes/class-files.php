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
		);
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
		$max   = (int) WHQ_Settings::get( 'max_upload_mb' ) * MB_IN_BYTES;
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
		}
		return $result;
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

	public static function is_image( $file ) {
		return 0 === strpos( $file->mime, 'image/' ) && 'image/heic' !== $file->mime;
	}

	public static function url( $file ) {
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
		$inline = self::is_image( $file ) || 'application/pdf' === $file->mime;
		nocache_headers();
		header( 'Content-Type: ' . $file->mime );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox" );
		header( 'Content-Disposition: ' . ( $inline ? 'inline' : 'attachment' ) . '; filename="' . str_replace( '"', '', $file->original_name ) . '"' );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	public static function human_size( $bytes ) {
		return size_format( (int) $bytes, $bytes >= MB_IN_BYTES ? 1 : 0 );
	}
}
