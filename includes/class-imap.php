<?php
/**
 * A small IMAP client over a plain socket, so HQ doesn't depend on PHP's
 * optional imap extension (removed from PHP 8.4). Only what HQ needs:
 * log in, open the inbox, list new UIDs, fetch a raw message, mark it read.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Imap {

	private $fp;
	private $n = 0;
	public $error = '';

	/**
	 * @param string $security 'ssl' (port 993), 'starttls' (port 143) or 'none'.
	 * @return bool
	 */
	public function connect( $host, $port, $security, $user, $pass, $verify = true ) {
		$ctx = stream_context_create( array( 'ssl' => array(
			'verify_peer'      => (bool) $verify,
			'verify_peer_name' => (bool) $verify,
			'SNI_enabled'      => true,
			'peer_name'        => $host,
		) ) );
		$scheme   = 'ssl' === $security ? 'ssl://' : 'tcp://';
		$errno    = 0;
		$errstr   = '';
		$this->fp = @stream_socket_client( $scheme . $host . ':' . (int) $port, $errno, $errstr, 20, STREAM_CLIENT_CONNECT, $ctx ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $this->fp ) {
			$this->error = sprintf( 'Could not connect to %s:%d (%s)', $host, $port, $errstr ? $errstr : 'no response' );
			return false;
		}
		stream_set_timeout( $this->fp, 60 );
		$greeting = $this->line();
		if ( 0 !== strpos( $greeting, '* OK' ) && 0 !== strpos( $greeting, '* PREAUTH' ) ) {
			$this->error = 'Unexpected greeting from the mail server.';
			return false;
		}
		if ( 'starttls' === $security ) {
			if ( ! $this->ok( $this->cmd( 'STARTTLS' ) ) ) {
				$this->error = 'The mail server refused STARTTLS.';
				return false;
			}
			if ( ! @stream_socket_enable_crypto( $this->fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
				$this->error = 'Could not start a secure connection.';
				return false;
			}
		}
		$res = $this->cmd( 'LOGIN ' . $this->quote( $user ) . ' ' . $this->quote( $pass ) );
		if ( ! $this->ok( $res ) ) {
			$this->error = 'The mailbox rejected the username or password.';
			return false;
		}
		return true;
	}

	/** Open the inbox. Returns array( uidvalidity, uidnext ) or false. */
	public function select_inbox() {
		return $this->select( 'INBOX' );
	}

	/** The Sent folder's name, or '' if there isn't one. */
	public function sent_folder() {
		$res     = $this->cmd( 'LIST "" "*"' );
		$folders = array();
		foreach ( $res['lines'] as $line ) {
			if ( ! preg_match( '/^\* LIST \(([^)]*)\) (?:"[^"]*"|NIL) (.+)$/i', $line, $m ) ) {
				continue;
			}
			$name = trim( $m[2] );
			if ( '"' === $name[0] ) {
				$name = stripslashes( substr( $name, 1, -1 ) );
			}
			if ( false !== stripos( $m[1], '\\Sent' ) ) {
				return $name;
			}
			$folders[] = $name;
		}
		foreach ( array( 'INBOX.Sent', 'Sent', 'INBOX/Sent', 'Sent Items', 'INBOX.Sent Items', 'Sent Messages', 'INBOX.Sent Messages' ) as $guess ) {
			foreach ( $folders as $f ) {
				if ( 0 === strcasecmp( $f, $guess ) ) {
					return $f;
				}
			}
		}
		return '';
	}

	/** Open a folder. Returns array( uidvalidity, uidnext ) or false. */
	public function select( $folder ) {
		$res = $this->cmd( 'SELECT ' . $this->quote( $folder ) );
		if ( ! $this->ok( $res ) ) {
			$this->error = 'Could not open the folder ' . $folder . '.';
			return false;
		}
		$text = implode( "\n", $res['lines'] );
		$v    = preg_match( '/UIDVALIDITY (\d+)/', $text, $m ) ? (int) $m[1] : 0;
		$next = preg_match( '/UIDNEXT (\d+)/', $text, $m ) ? (int) $m[1] : 0;
		if ( ! $next ) {
			$st   = $this->cmd( 'STATUS ' . $this->quote( $folder ) . ' (UIDNEXT)' );
			$next = preg_match( '/UIDNEXT (\d+)/', implode( "\n", $st['lines'] ), $m ) ? (int) $m[1] : 0;
		}
		return array( $v, $next );
	}

	/** UIDs above $after, oldest first. */
	public function uids_after( $after ) {
		$res  = $this->cmd( 'UID SEARCH UID ' . ( (int) $after + 1 ) . ':*' );
		$uids = array();
		foreach ( $res['lines'] as $line ) {
			if ( 0 === strpos( $line, '* SEARCH' ) ) {
				foreach ( preg_split( '/\s+/', trim( substr( $line, 8 ) ) ) as $u ) {
					if ( ctype_digit( $u ) && (int) $u > $after ) {
						$uids[] = (int) $u;
					}
				}
			}
		}
		sort( $uids );
		return $uids;
	}

	public function size( $uid ) {
		$res = $this->cmd( 'UID FETCH ' . (int) $uid . ' (RFC822.SIZE)' );
		return preg_match( '/RFC822\.SIZE (\d+)/', implode( "\n", $res['lines'] ), $m ) ? (int) $m[1] : 0;
	}

	/** The full raw message, without marking it read. */
	public function fetch( $uid ) {
		$res = $this->cmd( 'UID FETCH ' . (int) $uid . ' (BODY.PEEK[])' );
		return $this->ok( $res ) && $res['literals'] ? $res['literals'][0] : false;
	}

	public function mark_seen( $uid ) {
		$this->cmd( 'UID STORE ' . (int) $uid . ' +FLAGS.SILENT (\\Seen)' );
	}

	public function logout() {
		if ( $this->fp ) {
			$this->cmd( 'LOGOUT' );
			fclose( $this->fp ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$this->fp = null;
		}
	}

	/* ---------- Protocol ---------- */

	private function quote( $s ) {
		return '"' . str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), (string) $s ) . '"';
	}

	private function ok( $res ) {
		return isset( $res['status'] ) && 'OK' === $res['status'];
	}

	private function line() {
		$line = fgets( $this->fp );
		return false === $line ? '' : $line;
	}

	/**
	 * Send a command and read to its tagged reply, collecting literals ({n} blocks).
	 *
	 * @return array{status:string,lines:string[],literals:string[]}
	 */
	private function cmd( $command ) {
		$tag = 'W' . ( ++$this->n );
		$out = array( 'status' => 'NO', 'lines' => array(), 'literals' => array() );
		if ( ! $this->fp || false === fwrite( $this->fp, $tag . ' ' . $command . "\r\n" ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			return $out;
		}
		while ( true ) {
			$line = $this->line();
			if ( '' === $line ) {
				$meta = stream_get_meta_data( $this->fp );
				$this->error = ! empty( $meta['timed_out'] ) ? 'The mail server timed out.' : 'The mail server closed the connection.';
				return $out;
			}
			if ( preg_match( '/\{(\d+)\}\r\n$/', $line, $m ) ) {
				$len  = (int) $m[1];
				$data = '';
				while ( strlen( $data ) < $len ) {
					$chunk = fread( $this->fp, min( 65536, $len - strlen( $data ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
					if ( false === $chunk || '' === $chunk ) {
						$this->error = 'The download from the mail server was cut off.';
						return $out;
					}
					$data .= $chunk;
				}
				$out['literals'][] = $data;
				$out['lines'][]    = rtrim( $line );
				continue;
			}
			if ( 0 === strpos( $line, $tag . ' ' ) ) {
				$out['status'] = strtoupper( strtok( substr( $line, strlen( $tag ) + 1 ), ' ' ) );
				$out['lines'][] = rtrim( $line );
				return $out;
			}
			$out['lines'][] = rtrim( $line );
		}
	}
}
