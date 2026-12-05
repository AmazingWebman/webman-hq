<?php
/**
 * Admin side: Inbox, request view, Clients and Settings.
 */

defined( 'ABSPATH' ) || exit;

class WHQ_Admin {

	const CAP = 'whq_manage';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );

		$actions = array( 'reply', 'quote', 'edit_request', 'new_request', 'add_client', 'update_client', 'add_contact', 'send_login', 'add_site', 'delete_site', 'save_settings', 'test_email', 'save_inbound', 'check_inbound', 'save_stt', 'transcribe', 'update_site' );
		foreach ( $actions as $action ) {
			add_action( 'admin_post_whq_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
	}

	/* ---------- Menu & assets ---------- */

	public static function menu() {
		$count = count( WHQ_DB::get_requests( array( 'statuses' => whq_open_statuses(), 'last_actor' => 'client' ) ) );
		$badge = $count ? ' <span class="awaiting-mod"><span class="pending-count">' . (int) $count . '</span></span>' : '';

		add_menu_page( __( 'Webman HQ', 'webman-hq' ), __( 'Webman HQ', 'webman-hq' ) . $badge, self::CAP, 'whq-inbox', array( __CLASS__, 'page_inbox' ), 'dashicons-portfolio', 3 );
		add_submenu_page( 'whq-inbox', __( 'Inbox', 'webman-hq' ), __( 'Inbox', 'webman-hq' ), self::CAP, 'whq-inbox', array( __CLASS__, 'page_inbox' ) );
		add_submenu_page( 'whq-inbox', __( 'Clients', 'webman-hq' ), __( 'Clients', 'webman-hq' ), self::CAP, 'whq-clients', array( __CLASS__, 'page_clients' ) );
		add_submenu_page( 'whq-inbox', __( 'Settings', 'webman-hq' ), __( 'Settings', 'webman-hq' ), self::CAP, 'whq-settings', array( __CLASS__, 'page_settings' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'whq-' ) ) {
			return;
		}
		wp_enqueue_style( 'whq-admin', WHQ_URL . 'assets/admin.css', array(), WHQ_VERSION );
		// Voice notes recorded in Chrome don't store their length; let the players work it out.
		wp_register_script( 'whq-admin', false, array(), WHQ_VERSION, true );
		wp_enqueue_script( 'whq-admin' );
		wp_add_inline_script( 'whq-admin', "document.querySelectorAll('.whq-admin audio').forEach(function(a){a.addEventListener('loadedmetadata',function(){if(a.duration===Infinity||isNaN(a.duration)){var b=function(){a.removeEventListener('timeupdate',b);a.currentTime=0;};a.addEventListener('timeupdate',b);a.currentTime=1e101;}});});" );
		if ( false !== strpos( $hook, 'whq-settings' ) ) {
			wp_enqueue_media();
		}
	}

	public static function notices() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( $screen->id, 'whq-' ) ) {
			return;
		}
		foreach ( WHQ_Portal::take_flashes() as $flash ) {
			$class = 'error' === $flash['type'] ? 'notice-error' : 'notice-success';
			echo '<div class="notice ' . esc_attr( $class ) . ' is-dismissible"><p>' . esc_html( $flash['text'] ) . '</p></div>';
		}
	}

	/* ---------- Helpers ---------- */

	private static function guard( $nonce_action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'webman-hq' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $nonce_action );
	}

	private static function back( $url ) {
		wp_safe_redirect( $url );
		exit;
	}

	private static function p( $key ) {
		return isset( $_POST[ $key ] ) ? wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security
	}

	public static function inbox_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=whq-inbox' ) );
	}

	public static function clients_url( $args = array() ) {
		return add_query_arg( $args, admin_url( 'admin.php?page=whq-clients' ) );
	}

	private static function form_open( $action, $extra = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" ' . $extra . '>'; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<input type="hidden" name="action" value="whq_' . esc_attr( $action ) . '">';
		wp_nonce_field( 'whq_' . $action );
	}

	private static function client_name( $client_id ) {
		static $cache = array();
		if ( ! isset( $cache[ $client_id ] ) ) {
			$c                   = WHQ_DB::get_client( $client_id );
			$cache[ $client_id ] = $c ? $c->business_name : __( '(deleted client)', 'webman-hq' );
		}
		return $cache[ $client_id ];
	}

	/* ---------- Inbox ---------- */

	public static function page_inbox() {
		if ( ! empty( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::page_request( absint( $_GET['id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( isset( $_GET['new'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::page_new_request();
			return;
		}

		$filters = array(
			'reply'   => array( __( 'Needs your reply', 'webman-hq' ), array( 'statuses' => whq_open_statuses(), 'last_actor' => 'client', 'urgent_first' => true ) ),
			'open'    => array( __( 'All open', 'webman-hq' ), array( 'statuses' => whq_open_statuses(), 'urgent_first' => true ) ),
			'waiting' => array( __( 'Waiting on clients', 'webman-hq' ), array( 'statuses' => array( 'waiting', 'ready' ) ) ),
			'done'    => array( __( 'Done', 'webman-hq' ), array( 'statuses' => array( 'done' ), 'limit' => 100 ) ),
		);
		$current = isset( $_GET['view'] ) && isset( $filters[ $_GET['view'] ] ) ? sanitize_key( $_GET['view'] ) : 'reply'; // phpcs:ignore WordPress.Security.NonceVerification
		$rows    = WHQ_DB::get_requests( $filters[ $current ][1] );
		$urg     = whq_urgencies();
		?>
		<div class="wrap whq-admin">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Inbox', 'webman-hq' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( self::inbox_url( array( 'new' => 1 ) ) ); ?>"><?php esc_html_e( 'Add request', 'webman-hq' ); ?></a>
			<hr class="wp-header-end">

			<div class="whq-stats">
				<?php foreach ( array( 'reply', 'open', 'waiting', 'done' ) as $key ) : ?>
					<?php $whq_args = $filters[ $key ][1]; unset( $whq_args['limit'] ); ?>
					<a class="whq-stat whq-stat--<?php echo esc_attr( $key ); ?> <?php echo $current === $key ? 'is-current' : ''; ?>" href="<?php echo esc_url( self::inbox_url( array( 'view' => $key ) ) ); ?>" <?php echo $current === $key ? 'aria-current="page"' : ''; ?>>
						<span class="whq-stat__num"><?php echo (int) count( WHQ_DB::get_requests( $whq_args ) ); ?></span>
						<span class="whq-stat__label"><?php echo esc_html( $filters[ $key ][0] ); ?></span>
					</a>
				<?php endforeach; ?>
				<a class="whq-stat whq-stat--add" href="<?php echo esc_url( self::inbox_url( array( 'new' => 1 ) ) ); ?>">
					<span class="whq-stat__num" aria-hidden="true">+</span>
					<span class="whq-stat__label"><?php esc_html_e( 'Add a request', 'webman-hq' ); ?></span>
					<span class="whq-stat__hint"><?php esc_html_e( 'From a call or meeting', 'webman-hq' ); ?></span>
				</a>
			</div>

			<ul class="subsubsub">
				<?php
				$links = array();
				foreach ( $filters as $key => $f ) {
					$links[] = '<li><a href="' . esc_url( self::inbox_url( array( 'view' => $key ) ) ) . '"' . ( $current === $key ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $f[0] ) . '</a>';
				}
				echo implode( ' | </li>', $links ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput
				?>
			</ul>

			<table class="widefat striped whq-table">
				<thead><tr>
					<th><?php esc_html_e( 'Request', 'webman-hq' ); ?></th>
					<th><?php esc_html_e( 'Client', 'webman-hq' ); ?></th>
					<th><?php esc_html_e( 'Website', 'webman-hq' ); ?></th>
					<th><?php esc_html_e( 'Status', 'webman-hq' ); ?></th>
					<th><?php esc_html_e( 'How soon', 'webman-hq' ); ?></th>
					<th><?php esc_html_e( 'Last update', 'webman-hq' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="6"><?php esc_html_e( 'Nothing here. Nice.', 'webman-hq' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<td>
							<a class="row-title" href="<?php echo esc_url( self::inbox_url( array( 'id' => $r->id ) ) ); ?>"><?php echo esc_html( $r->title ); ?></a>
							<?php if ( 'client' === $r->last_actor && 'done' !== $r->status ) : ?>
								<span class="whq-pill whq-pill--reply"><?php esc_html_e( 'Client replied', 'webman-hq' ); ?></span>
							<?php endif; ?>
						</td>
						<td><a href="<?php echo esc_url( self::clients_url( array( 'id' => $r->client_id ) ) ); ?>"><?php echo esc_html( self::client_name( $r->client_id ) ); ?></a></td>
						<td><?php echo esc_html( $r->site_id ? WHQ_DB::site_label( WHQ_DB::get_site( $r->site_id ) ) : '—' ); ?></td>
						<td><?php echo whq_status_badge( $r->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td class="<?php echo 'urgent' === $r->urgency ? 'whq-urgent' : ''; ?>"><?php echo esc_html( 'urgent' === $r->urgency ? __( 'Urgent', 'webman-hq' ) : ( $urg[ $r->urgency ] ?? '' ) ); ?></td>
						<td><?php echo esc_html( whq_when( $r->updated_at ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/* ---------- Request view ---------- */

	private static function page_request( $id ) {
		$req = WHQ_DB::get_request( $id );
		if ( ! $req ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Request not found', 'webman-hq' ) . '</h1></div>';
			return;
		}
		$client   = WHQ_DB::get_client( $req->client_id );
		$site     = $req->site_id ? WHQ_DB::get_site( $req->site_id ) : null;
		$messages = WHQ_DB::get_messages( $req->id, true );
		$files    = WHQ_Files::for_request( $req->id, true );
		$types    = whq_request_types();
		$urg      = whq_urgencies();
		$author   = get_userdata( $req->user_id );

		$files_html = function ( $list ) {
			if ( empty( $list ) ) {
				return;
			}
			echo '<div class="whq-files">';
			foreach ( $list as $f ) {
				$url = WHQ_Files::url( $f );
				if ( WHQ_Files::is_link( $f ) ) {
					echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer" class="whq-file whq-file--link">&#128279; ' . esc_html( $f->original_name ) . '</a>';
					if ( WHQ_Files::is_wetransfer( $f ) ) {
						echo '<span class="whq-pill">' . esc_html__( 'Expires soon: download it', 'webman-hq' ) . '</span>';
					}
				} elseif ( WHQ_Files::is_audio( $f ) ) {
					echo '<span class="whq-file whq-file--audio"><strong>' . esc_html( WHQ_Files::is_voice_note( $f ) ? __( 'Voice note', 'webman-hq' ) : $f->original_name ) . '</strong><audio controls preload="metadata" src="' . esc_url( $url ) . '"></audio>';
					if ( ! empty( $f->transcript ) ) {
						echo '<span class="whq-transcript"><em>' . esc_html__( 'Transcript', 'webman-hq' ) . ':</em> ' . esc_html( $f->transcript ) . '</span>';
					} elseif ( WHQ_Transcribe::enabled() && 'done' !== $f->transcript_status ) {
						$t_url = wp_nonce_url( admin_url( 'admin-post.php?action=whq_transcribe&file=' . (int) $f->id ), 'whq_transcribe_' . (int) $f->id );
						echo '<span class="whq-transcript">' . ( 'failed' === $f->transcript_status ? esc_html__( 'Transcript failed.', 'webman-hq' ) . ' ' : '' ) . '<a href="' . esc_url( $t_url ) . '">' . esc_html__( 'Transcribe now', 'webman-hq' ) . '</a></span>';
					} elseif ( 'done' === $f->transcript_status ) {
						echo '<span class="whq-transcript"><em>' . esc_html__( 'No speech heard.', 'webman-hq' ) . '</em></span>';
					}
					echo '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Download', 'webman-hq' ) . '</a></span>';
				} elseif ( WHQ_Files::is_video( $f ) ) {
					echo '<span class="whq-file whq-file--video"><video controls preload="metadata" src="' . esc_url( $url ) . '"></video><a href="' . esc_url( $url ) . '">' . esc_html( $f->original_name ) . '</a> <span>(' . esc_html( WHQ_Files::human_size( $f->size ) ) . ')</span></span>';
				} elseif ( WHQ_Files::is_image( $f ) ) {
					echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener" class="whq-file whq-file--img"><img src="' . esc_url( $url ) . '" alt="' . esc_attr( $f->original_name ) . '"></a>';
				} else {
					echo '<a href="' . esc_url( $url ) . '" class="whq-file">' . esc_html( $f->original_name ) . ' <span>(' . esc_html( WHQ_Files::human_size( $f->size ) ) . ')</span></a>';
				}
			}
			echo '</div>';
		};
		?>
		<div class="wrap whq-admin">
			<p><a href="<?php echo esc_url( self::inbox_url() ); ?>">&larr; <?php esc_html_e( 'Inbox', 'webman-hq' ); ?></a></p>
			<h1><?php echo esc_html( $req->title ); ?> <?php echo whq_status_badge( $req->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?></h1>

			<div class="whq-cols">
				<div class="whq-col-main">
					<div class="whq-thread">
						<div class="whq-msg whq-msg--client">
							<div class="whq-msg__head"><strong><?php echo esc_html( $author ? $author->display_name : self::client_name( $req->client_id ) ); ?></strong> · <?php echo esc_html( wp_date( 'j M Y, H:i', strtotime( $req->created_at . ' UTC' ) ) ); ?><?php if ( whq_source_note( $req->source ) ) : ?> · <?php echo esc_html( whq_source_note( $req->source ) ); ?><?php endif; ?></div>
							<div class="whq-msg__body"><?php echo whq_format_text( $req->description ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
							<?php $files_html( $files[0] ?? array() ); ?>
						</div>
						<?php foreach ( $messages as $m ) : ?>
							<?php if ( 'system' === $m->author_type ) : ?>
								<div class="whq-msg whq-msg--system"><?php echo esc_html( $m->body ); ?> · <?php echo esc_html( whq_when( $m->created_at ) ); ?></div>
								<?php continue; ?>
							<?php endif; ?>
							<?php $u = get_userdata( $m->user_id ); ?>
							<div class="whq-msg whq-msg--<?php echo esc_attr( $m->is_internal ? 'internal' : $m->author_type ); ?>">
								<div class="whq-msg__head">
									<strong><?php echo esc_html( $u ? $u->display_name : '' ); ?></strong> · <?php echo esc_html( wp_date( 'j M Y, H:i', strtotime( $m->created_at . ' UTC' ) ) ); ?>
									<?php if ( 'email' === ( $m->channel ?? '' ) ) : ?> · <?php esc_html_e( 'by email', 'webman-hq' ); ?><?php endif; ?>
									<?php if ( $m->is_internal ) : ?><span class="whq-pill"><?php esc_html_e( 'Private note', 'webman-hq' ); ?></span><?php endif; ?>
								</div>
								<?php if ( '' !== trim( (string) $m->body ) ) : ?>
									<div class="whq-msg__body"><?php echo whq_format_text( $m->body ); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
								<?php endif; ?>
								<?php $files_html( $files[ (int) $m->id ] ?? array() ); ?>
							</div>
						<?php endforeach; ?>
					</div>

					<?php $whq_items = WHQ_Checks::get( $req->id ); ?>
					<?php if ( count( $whq_items ) > 1 || ( $whq_items && 'ok' !== $whq_items[0]->status && 'pending' !== $whq_items[0]->status ) ) : ?>
						<?php $whq_c = WHQ_Checks::counts( $whq_items ); ?>
						<div class="whq-box whq-checks-admin">
							<h2><?php esc_html_e( 'Pages to check', 'webman-hq' ); ?></h2>
							<p><?php
								/* translators: 1: approved, 2: need changes, 3: to check */
								printf( esc_html__( '%1$d look good · %2$d need changes · %3$d to check', 'webman-hq' ), (int) $whq_c['ok'], (int) $whq_c['changes'], (int) $whq_c['pending'] );
							?></p>
							<?php foreach ( WHQ_Checks::grouped( $whq_items ) as $grp => $its ) : ?>
								<?php if ( '' !== $grp ) : ?><h3><?php echo esc_html( $grp ); ?></h3><?php endif; ?>
								<ul>
									<?php foreach ( $its as $it ) : ?>
										<li class="whq-check--<?php echo esc_attr( $it->status ); ?>">
											<span class="whq-check__mark" aria-hidden="true"><?php echo 'ok' === $it->status ? '✓' : ( 'changes' === $it->status ? '!' : '○' ); ?></span>
											<a href="<?php echo esc_url( $it->url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $it->title ); ?></a>
											<span class="screen-reader-text"><?php echo esc_html( 'ok' === $it->status ? __( 'looks good', 'webman-hq' ) : ( 'changes' === $it->status ? __( 'needs changes', 'webman-hq' ) : __( 'to check', 'webman-hq' ) ) ); ?></span>
											<?php if ( 'changes' === $it->status && $it->comment ) : ?><div class="whq-check__note"><?php echo esc_html( $it->comment ); ?></div><?php endif; ?>
										</li>
									<?php endforeach; ?>
								</ul>
							<?php endforeach; ?>
							<p class="description"><?php esc_html_e( 'After fixing, set the status to Ready to check again: pages that need changes go back to the client, approved ones stay approved.', 'webman-hq' ); ?></p>
						</div>
					<?php endif; ?>
					<div class="whq-box">
						<h2><?php esc_html_e( 'Reply', 'webman-hq' ); ?></h2>
						<?php self::form_open( 'reply', 'enctype="multipart/form-data"' ); ?>
							<input type="hidden" name="request_id" value="<?php echo (int) $req->id; ?>">
							<p><label class="screen-reader-text" for="whq-msg"><?php esc_html_e( 'Message', 'webman-hq' ); ?></label>
							<textarea id="whq-msg" name="message" rows="6" class="large-text" placeholder="<?php esc_attr_e( 'Write to the client, or a private note…', 'webman-hq' ); ?>"></textarea></p>
							<p><input type="file" name="whq_files[]" multiple> <span class="description"><?php
								/* translators: %d MB */
								printf( esc_html__( 'Up to %d MB each.', 'webman-hq' ), (int) WHQ_Files::max_mb() );
							?></span></p>
							<p><label><?php esc_html_e( 'Or share links (Google Drive, Dropbox, WeTransfer)', 'webman-hq' ); ?><br><input type="text" name="links" class="large-text" placeholder="https://"></label></p>
							<p class="whq-inline">
								<label><?php esc_html_e( 'Set status', 'webman-hq' ); ?>
									<select name="status">
										<option value=""><?php esc_html_e( '(keep as is)', 'webman-hq' ); ?></option>
										<?php foreach ( whq_statuses() as $key => $s ) : ?>
											<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $s['label'] ); ?></option>
										<?php endforeach; ?>
									</select>
								</label>
								<label><input type="checkbox" name="internal" value="1"> <?php esc_html_e( 'Private note (client won\'t see it)', 'webman-hq' ); ?></label>
							</p>
							<?php
							$whq_site   = $req->site_id ? WHQ_DB::get_site( $req->site_id ) : null;
							$whq_checks = WHQ_Checks::get( $req->id );
							if ( $whq_checks ) {
								$whq_lines = array();
								$whq_grp   = null;
								foreach ( $whq_checks as $it ) {
									if ( $it->grp !== $whq_grp && '' !== $it->grp ) {
										$whq_lines[] = ( $whq_lines ? "\n" : '' ) . $it->grp;
									}
									$whq_grp     = $it->grp;
									$whq_lines[] = ( WHQ_Checks::title_from_url( $it->url ) === $it->title ? '' : $it->title . ' - ' ) . $it->url;
								}
								$whq_check = implode( "\n", $whq_lines );
							} else {
								$whq_check = $req->check_url ? $req->check_url : ( $whq_site ? $whq_site->url : '' );
							}
							?>
							<div class="whq-checkurl" data-whq-checkurl hidden>
								<p><label for="whq-check-list"><strong><?php esc_html_e( 'Pages to check', 'webman-hq' ); ?></strong></label><br>
								<textarea id="whq-check-list" name="check_list" rows="5" class="large-text code" placeholder="https://staging.example.com/new-page"><?php echo esc_textarea( $whq_check ); ?></textarea>
								<span class="description"><?php esc_html_e( 'One link per line: the live page or a staging link. For several pages, paste your list, with headings like "Blogs" or "Case studies" on their own line. The client signs off each page. Pages they already approved stay approved when you send it again. If the staging site needs a password, put it in your message.', 'webman-hq' ); ?></span></p>
							</div>
							<script>
							( function () {
								var sel = document.querySelector( 'select[name="status"]' ), box = document.querySelector( '[data-whq-checkurl]' );
								if ( ! sel || ! box ) { return; }
								var sync = function () { box.hidden = 'ready' !== sel.value; };
								sel.addEventListener( 'change', sync ); sync();
							} )();
							</script>
							<?php
							$whq_to = array_map( function ( $u ) {
								return $u->display_name . ' <' . $u->user_email . '>';
							}, WHQ_DB::get_client_users( $req->client_id ) );
							?>
							<p class="whq-sendto"><strong><?php
								/* translators: %s client business name */
								printf( esc_html__( 'Emailed to %s:', 'webman-hq' ), esc_html( self::client_name( $req->client_id ) ) );
							?></strong> <?php echo $whq_to ? esc_html( implode( ', ', $whq_to ) ) : esc_html__( 'nobody (this client has no contacts yet)', 'webman-hq' ); ?>
							<br><span class="description"><?php esc_html_e( 'Private notes are never emailed or shown to the client.', 'webman-hq' ); ?></span></p>
							<p><button class="button button-primary button-large"><?php esc_html_e( 'Send', 'webman-hq' ); ?></button></p>
						</form>
					</div>
				</div>

				<div class="whq-col-side">
					<div class="whq-box">
						<h2><?php esc_html_e( 'Details', 'webman-hq' ); ?></h2>
						<dl class="whq-dl">
							<dt><?php esc_html_e( 'Client', 'webman-hq' ); ?></dt>
							<dd><a href="<?php echo esc_url( self::clients_url( array( 'id' => $req->client_id ) ) ); ?>"><?php echo esc_html( self::client_name( $req->client_id ) ); ?></a></dd>
							<?php if ( $site ) : ?>
								<dt><?php esc_html_e( 'Website', 'webman-hq' ); ?></dt>
								<dd><a href="<?php echo esc_url( $site->url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( WHQ_DB::site_label( $site ) ); ?></a></dd>
							<?php endif; ?>
							<dt><?php esc_html_e( 'Type', 'webman-hq' ); ?></dt><dd><?php echo esc_html( $types[ $req->type ] ?? $req->type ); ?></dd>
							<dt><?php esc_html_e( 'How soon', 'webman-hq' ); ?></dt><dd class="<?php echo 'urgent' === $req->urgency ? 'whq-urgent' : ''; ?>"><?php echo esc_html( $urg[ $req->urgency ] ?? $req->urgency ); ?></dd>
							<dt><?php esc_html_e( 'Sent', 'webman-hq' ); ?></dt><dd><?php echo esc_html( wp_date( 'j M Y, H:i', strtotime( $req->created_at . ' UTC' ) ) ); ?> (<?php echo esc_html( whq_is_admin_source( $req->source ) ? sprintf( /* translators: %s e.g. Phone call */ __( 'added by you: %s', 'webman-hq' ), strtolower( whq_admin_sources()[ $req->source ] ) ) : ( 'email' === $req->source ? __( 'email', 'webman-hq' ) : __( 'portal', 'webman-hq' ) ) ); ?>)</dd>
							<?php if ( 'none' !== $req->quote_status ) : ?>
								<dt><?php esc_html_e( 'Quote', 'webman-hq' ); ?></dt><dd><?php echo esc_html( whq_money( $req->quote_amount ) . ' · ' . ucfirst( $req->quote_status ) ); ?></dd>
							<?php endif; ?>
						</dl>
						<p><a href="<?php echo esc_url( WHQ_Portal::url( 'requests/' . $req->id ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'URL the client sees', 'webman-hq' ); ?></a></p>
					</div>

					<div class="whq-box">
						<h2><?php esc_html_e( 'Send a quote', 'webman-hq' ); ?></h2>
						<?php self::form_open( 'quote' ); ?>
							<input type="hidden" name="request_id" value="<?php echo (int) $req->id; ?>">
							<p><label><?php esc_html_e( 'Amount (£)', 'webman-hq' ); ?><br><input type="number" name="amount" min="0.01" step="0.01" class="large-text" value="<?php echo esc_attr( (string) $req->quote_amount ); ?>" required></label></p>
							<p><label><?php esc_html_e( 'What\'s included', 'webman-hq' ); ?><br><textarea name="quote_text" rows="4" class="large-text"><?php echo esc_textarea( (string) $req->quote_text ); ?></textarea></label></p>
							<p class="description"><?php esc_html_e( 'Sets the request to "Waiting on you" and emails the client an Approve button.', 'webman-hq' ); ?></p>
							<p><button class="button"><?php echo 'pending' === $req->quote_status ? esc_html__( 'Update quote', 'webman-hq' ) : esc_html__( 'Send quote', 'webman-hq' ); ?></button></p>
						</form>
					</div>

					<div class="whq-box">
						<h2><?php esc_html_e( 'Edit', 'webman-hq' ); ?></h2>
						<?php self::form_open( 'edit_request' ); ?>
							<input type="hidden" name="request_id" value="<?php echo (int) $req->id; ?>">
							<p><label><?php esc_html_e( 'Title', 'webman-hq' ); ?><br><input type="text" name="title" class="large-text" value="<?php echo esc_attr( $req->title ); ?>"></label></p>
							<p><label><?php esc_html_e( 'Website', 'webman-hq' ); ?><br>
								<select name="site_id">
									<option value="0">—</option>
									<?php foreach ( WHQ_DB::get_sites( $req->client_id ) as $s ) : ?>
										<option value="<?php echo (int) $s->id; ?>" <?php selected( (int) $req->site_id, (int) $s->id ); ?>><?php echo esc_html( WHQ_DB::site_label( $s ) ); ?></option>
									<?php endforeach; ?>
								</select></label></p>
							<p><button class="button"><?php esc_html_e( 'Save', 'webman-hq' ); ?></button></p>
						</form>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	private static function page_new_request() {
		$clients = WHQ_DB::get_clients();
		$pre     = isset( $_GET['client'] ) ? absint( $_GET['client'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="wrap whq-admin">
			<p><a href="<?php echo esc_url( self::inbox_url() ); ?>">&larr; <?php esc_html_e( 'Inbox', 'webman-hq' ); ?></a></p>
			<h1><?php esc_html_e( 'Add a request for a client', 'webman-hq' ); ?></h1>
			<p class="description"><?php esc_html_e( 'For work asked for by phone, in a meeting, on WhatsApp or by email. It goes in their HQ like any other request, so you can reply, quote and send it for checking.', 'webman-hq' ); ?></p>
			<?php if ( ! $clients ) : ?>
				<p><a class="button button-primary" href="<?php echo esc_url( self::clients_url() ); ?>"><?php esc_html_e( 'Add your first client', 'webman-hq' ); ?></a></p>
			<?php else : ?>
				<div class="whq-box whq-narrow">
				<?php self::form_open( 'new_request', 'enctype="multipart/form-data"' ); ?>
					<table class="form-table" role="presentation">
						<tr><th><label for="whq-c"><?php esc_html_e( 'Client', 'webman-hq' ); ?></label></th><td>
							<select id="whq-c" name="client_id" required>
								<option value=""><?php esc_html_e( 'Choose a client', 'webman-hq' ); ?></option>
								<?php foreach ( $clients as $c ) : ?>
									<option value="<?php echo (int) $c->id; ?>" <?php selected( $pre, (int) $c->id ); ?>><?php echo esc_html( $c->business_name ); ?></option>
								<?php endforeach; ?>
							</select></td></tr>
						<tr><th><label for="whq-s"><?php esc_html_e( 'Website', 'webman-hq' ); ?></label></th><td>
							<select id="whq-s" name="site_id">
								<option value="0"><?php esc_html_e( '(not for a specific website)', 'webman-hq' ); ?></option>
								<?php foreach ( $clients as $c ) : ?>
									<?php foreach ( WHQ_DB::get_sites( $c->id ) as $site ) : ?>
										<option value="<?php echo (int) $site->id; ?>" data-client="<?php echo (int) $c->id; ?>"><?php echo esc_html( WHQ_DB::site_label( $site ) ); ?></option>
									<?php endforeach; ?>
								<?php endforeach; ?>
							</select></td></tr>
						<tr><th><?php esc_html_e( 'How did it come in?', 'webman-hq' ); ?></th><td>
							<fieldset class="whq-radios"><legend class="screen-reader-text"><?php esc_html_e( 'How did it come in?', 'webman-hq' ); ?></legend>
								<?php foreach ( whq_admin_sources() as $k => $l ) : ?>
									<label><input type="radio" name="source" value="<?php echo esc_attr( $k ); ?>" <?php checked( 'phone', $k ); ?>> <?php echo esc_html( $l ); ?></label>
								<?php endforeach; ?>
							</fieldset></td></tr>
						<tr><th><label for="whq-t"><?php esc_html_e( 'Title', 'webman-hq' ); ?></label></th><td><input id="whq-t" name="title" class="regular-text" placeholder="<?php esc_attr_e( 'e.g. Add new team photos to About page', 'webman-hq' ); ?>"><p class="description"><?php esc_html_e( 'Optional. Made from the details if left empty.', 'webman-hq' ); ?></p></td></tr>
						<tr><th><label for="whq-d"><?php esc_html_e( 'What they asked for', 'webman-hq' ); ?></label></th><td><textarea id="whq-d" name="description" rows="7" class="large-text" required></textarea><p class="description"><?php esc_html_e( 'The client sees this as the request, so write it for them.', 'webman-hq' ); ?></p></td></tr>
						<tr><th><label for="whq-ty"><?php esc_html_e( 'Type', 'webman-hq' ); ?></label></th><td>
							<select id="whq-ty" name="type">
								<?php foreach ( whq_request_types() as $k => $l ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>" <?php selected( 'other', $k ); ?>><?php echo esc_html( is_array( $l ) ? $l[0] : $l ); ?></option>
								<?php endforeach; ?>
							</select></td></tr>
						<tr><th><label for="whq-u"><?php esc_html_e( 'How soon', 'webman-hq' ); ?></label></th><td>
							<select id="whq-u" name="urgency">
								<?php foreach ( whq_urgencies() as $k => $l ) : ?>
									<option value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $l ); ?></option>
								<?php endforeach; ?>
							</select></td></tr>
						<tr><th><label for="whq-st"><?php esc_html_e( 'Status', 'webman-hq' ); ?></label></th><td>
							<select id="whq-st" name="status">
								<option value="received"><?php esc_html_e( 'Received', 'webman-hq' ); ?></option>
								<option value="in_progress"><?php esc_html_e( 'In progress (already started)', 'webman-hq' ); ?></option>
							</select></td></tr>
						<tr><th><label for="whq-f"><?php esc_html_e( 'Files', 'webman-hq' ); ?></label></th><td>
							<input id="whq-f" type="file" name="whq_files[]" multiple>
							<p class="description"><?php
								/* translators: %d MB */
								printf( esc_html__( 'Optional. Up to %d MB each.', 'webman-hq' ), (int) WHQ_Files::max_mb() );
							?></p>
							<p><label for="whq-l"><?php esc_html_e( 'Share links (Google Drive, Dropbox, WeTransfer), one per line', 'webman-hq' ); ?></label><br>
							<textarea id="whq-l" name="links" rows="2" class="large-text"></textarea></p></td></tr>
						<tr><th><?php esc_html_e( 'Let them know', 'webman-hq' ); ?></th><td>
							<label><input type="checkbox" name="notify" value="1" checked> <?php esc_html_e( 'Email the client that it\'s been added to HQ', 'webman-hq' ); ?></label>
							<p class="description"><?php esc_html_e( 'They get a link to it, so they can add details or files.', 'webman-hq' ); ?></p></td></tr>
					</table>
					<p><button class="button button-primary button-large"><?php esc_html_e( 'Add request', 'webman-hq' ); ?></button></p>
				</form>
				</div>
				<script>
				( function () {
					var c = document.getElementById( 'whq-c' ), s = document.getElementById( 'whq-s' );
					if ( ! c || ! s ) { return; }
					var sync = function () {
						var shown = [];
						Array.prototype.forEach.call( s.options, function ( o ) {
							if ( ! o.dataset.client ) { return; }
							o.hidden = o.disabled = o.dataset.client !== c.value;
							if ( ! o.hidden ) { shown.push( o ); }
						} );
						if ( s.selectedOptions[0] && s.selectedOptions[0].hidden ) { s.value = '0'; }
						if ( 1 === shown.length ) { s.value = shown[0].value; }
					};
					c.addEventListener( 'change', sync ); sync();
				} )();
				</script>
			<?php endif; ?>
		</div>
		<?php
	}

	/* ---------- Clients ---------- */

	public static function page_clients() {
		if ( ! empty( $_GET['id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			self::page_client( absint( $_GET['id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$clients = WHQ_DB::get_clients();
		?>
		<div class="wrap whq-admin">
			<h1><?php esc_html_e( 'Clients', 'webman-hq' ); ?></h1>

			<details class="whq-box whq-narrow" <?php echo $clients ? '' : 'open'; ?>>
				<summary><strong><?php esc_html_e( '+ Add a client', 'webman-hq' ); ?></strong></summary>
				<?php self::form_open( 'add_client' ); ?>
					<table class="form-table" role="presentation">
						<tr><th><label for="whq-bn"><?php esc_html_e( 'Business name', 'webman-hq' ); ?></label></th><td><input id="whq-bn" name="business_name" class="regular-text" required></td></tr>
						<tr><th><label for="whq-fn"><?php esc_html_e( 'Contact first name', 'webman-hq' ); ?></label></th><td><input id="whq-fn" name="first_name" class="regular-text" required></td></tr>
						<tr><th><label for="whq-ln"><?php esc_html_e( 'Contact last name', 'webman-hq' ); ?></label></th><td><input id="whq-ln" name="last_name" class="regular-text"></td></tr>
						<tr><th><label for="whq-em"><?php esc_html_e( 'Contact email', 'webman-hq' ); ?></label></th><td><input id="whq-em" type="email" name="email" class="regular-text" required></td></tr>
						<tr><th><label for="whq-ph"><?php esc_html_e( 'Phone', 'webman-hq' ); ?></label></th><td><input id="whq-ph" name="phone" class="regular-text"></td></tr>
						<tr><th><?php esc_html_e( 'Websites', 'webman-hq' ); ?></th><td>
							<div class="whq-siterows" data-whq-siterows>
								<div class="whq-siterow">
									<label><span><?php esc_html_e( 'Website name', 'webman-hq' ); ?></span><input name="site_name[]" placeholder="<?php esc_attr_e( 'e.g. Events by Knight', 'webman-hq' ); ?>"></label>
									<label><span><?php esc_html_e( 'Web address', 'webman-hq' ); ?></span><input name="site_url[]" inputmode="url" autocomplete="off" placeholder="<?php esc_attr_e( 'e.g. eventsbyknight.co.uk', 'webman-hq' ); ?>"></label>
								</div>
							</div>
							<p><button type="button" class="button" data-whq-addsite><?php esc_html_e( '+ Add another website', 'webman-hq' ); ?></button></p>
							<p class="description"><?php esc_html_e( 'The name is what you and the client see in HQ (e.g. "DJ Knight"). Leave it empty to show the web address.', 'webman-hq' ); ?></p>
							<script>
							( function () {
								var btn = document.querySelector( '[data-whq-addsite]' ), box = document.querySelector( '[data-whq-siterows]' );
								if ( ! btn || ! box ) { return; }
								btn.addEventListener( 'click', function () {
									var row = box.querySelector( '.whq-siterow' ).cloneNode( true );
									row.querySelectorAll( 'input' ).forEach( function ( i ) { i.value = ''; } );
									box.appendChild( row );
									row.querySelector( 'input' ).focus();
								} );
							} )();
							</script>
						</td></tr>
						<tr><th><?php esc_html_e( 'Welcome email', 'webman-hq' ); ?></th><td><label><input type="checkbox" name="send_welcome" value="1" checked> <?php esc_html_e( 'Email them a login link now', 'webman-hq' ); ?></label></td></tr>
					</table>
					<p><button class="button button-primary"><?php esc_html_e( 'Add client', 'webman-hq' ); ?></button></p>
				</form>
			</details>

			<table class="widefat striped whq-table">
				<thead><tr>
					<th><?php esc_html_e( 'Business', 'webman-hq' ); ?></th>
					<th><?php esc_html_e( 'People', 'webman-hq' ); ?></th>
					<th><?php esc_html_e( 'Websites', 'webman-hq' ); ?></th>
					<th><?php esc_html_e( 'Open requests', 'webman-hq' ); ?></th>
				</tr></thead>
				<tbody>
				<?php if ( ! $clients ) : ?>
					<tr><td colspan="4"><?php esc_html_e( 'No clients yet.', 'webman-hq' ); ?></td></tr>
				<?php endif; ?>
				<?php foreach ( $clients as $c ) : ?>
					<tr>
						<td><a class="row-title" href="<?php echo esc_url( self::clients_url( array( 'id' => $c->id ) ) ); ?>"><?php echo esc_html( $c->business_name ); ?></a></td>
						<td><?php echo esc_html( implode( ', ', wp_list_pluck( WHQ_DB::get_client_users( $c->id ), 'display_name' ) ) ); ?></td>
						<td><?php echo esc_html( implode( ', ', array_map( array( 'WHQ_DB', 'site_label' ), WHQ_DB::get_sites( $c->id ) ) ) ); ?></td>
						<td><?php echo (int) WHQ_DB::count_requests( array( 'client_id' => $c->id, 'statuses' => whq_open_statuses() ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	private static function page_client( $id ) {
		$c = WHQ_DB::get_client( $id );
		if ( ! $c ) {
			echo '<div class="wrap"><h1>' . esc_html__( 'Client not found', 'webman-hq' ) . '</h1></div>';
			return;
		}
		$users    = WHQ_DB::get_client_users( $id );
		$sites    = WHQ_DB::get_sites( $id );
		$requests = WHQ_DB::get_requests( array( 'client_id' => $id, 'limit' => 50 ) );
		?>
		<div class="wrap whq-admin">
			<p><a href="<?php echo esc_url( self::clients_url() ); ?>">&larr; <?php esc_html_e( 'Clients', 'webman-hq' ); ?></a></p>
			<h1 class="wp-heading-inline"><?php echo esc_html( $c->business_name ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( self::inbox_url( array( 'new' => 1, 'client' => $id ) ) ); ?>"><?php esc_html_e( 'Add request', 'webman-hq' ); ?></a>
			<hr class="wp-header-end">

			<div class="whq-cols">
				<div class="whq-col-main">
					<div class="whq-box">
						<h2><?php esc_html_e( 'Requests', 'webman-hq' ); ?></h2>
						<table class="widefat striped whq-table">
							<tbody>
							<?php if ( ! $requests ) : ?>
								<tr><td><?php esc_html_e( 'No requests yet.', 'webman-hq' ); ?></td></tr>
							<?php endif; ?>
							<?php foreach ( $requests as $r ) : ?>
								<tr>
									<td><a href="<?php echo esc_url( self::inbox_url( array( 'id' => $r->id ) ) ); ?>"><?php echo esc_html( $r->title ); ?></a></td>
									<td><?php echo whq_status_badge( $r->status ); // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
									<td><?php echo esc_html( whq_when( $r->updated_at ) ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					</div>

					<div class="whq-box">
						<h2><?php esc_html_e( 'People who can log in', 'webman-hq' ); ?></h2>
						<table class="widefat whq-table">
							<tbody>
							<?php foreach ( $users as $u ) : ?>
								<?php $last = get_user_meta( $u->ID, 'whq_last_login', true ); ?>
								<tr>
									<td><strong><?php echo esc_html( $u->display_name ); ?></strong><br><?php echo esc_html( $u->user_email ); ?></td>
									<td><?php echo $last ? esc_html( sprintf( /* translators: %s time */ __( 'Last login %s', 'webman-hq' ), strtolower( whq_when( $last ) ) ) ) : esc_html__( 'Not logged in yet', 'webman-hq' ); ?></td>
									<td>
										<?php self::form_open( 'send_login' ); ?>
											<input type="hidden" name="user_id" value="<?php echo (int) $u->ID; ?>">
											<button class="button"><?php esc_html_e( 'Email a login link', 'webman-hq' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<details>
							<summary><?php esc_html_e( '+ Add a person', 'webman-hq' ); ?></summary>
							<?php self::form_open( 'add_contact' ); ?>
								<input type="hidden" name="client_id" value="<?php echo (int) $id; ?>">
								<p class="whq-inline">
									<input name="first_name" placeholder="<?php esc_attr_e( 'First name', 'webman-hq' ); ?>" required>
									<input name="last_name" placeholder="<?php esc_attr_e( 'Last name', 'webman-hq' ); ?>">
									<input type="email" name="email" placeholder="<?php esc_attr_e( 'Email', 'webman-hq' ); ?>" required>
								</p>
								<p><label><input type="checkbox" name="send_welcome" value="1" checked> <?php esc_html_e( 'Email them a login link now', 'webman-hq' ); ?></label></p>
								<p><button class="button"><?php esc_html_e( 'Add person', 'webman-hq' ); ?></button></p>
							</form>
						</details>
					</div>
				</div>

				<div class="whq-col-side">
					<div class="whq-box">
						<h2><?php esc_html_e( 'Business details', 'webman-hq' ); ?></h2>
						<?php self::form_open( 'update_client' ); ?>
							<input type="hidden" name="client_id" value="<?php echo (int) $id; ?>">
							<p><label><?php esc_html_e( 'Business name', 'webman-hq' ); ?><br><input name="business_name" class="large-text" value="<?php echo esc_attr( $c->business_name ); ?>" required></label></p>
							<p><label><?php esc_html_e( 'Phone', 'webman-hq' ); ?><br><input name="phone" class="large-text" value="<?php echo esc_attr( $c->phone ); ?>"></label></p>
							<p><label><?php esc_html_e( 'Address', 'webman-hq' ); ?><br><textarea name="address" rows="3" class="large-text"><?php echo esc_textarea( (string) $c->address ); ?></textarea></label></p>
							<p><label><?php esc_html_e( 'Private notes', 'webman-hq' ); ?><br><textarea name="notes" rows="4" class="large-text"><?php echo esc_textarea( (string) $c->notes ); ?></textarea></label></p>
							<p><button class="button"><?php esc_html_e( 'Save', 'webman-hq' ); ?></button></p>
						</form>
					</div>

					<div class="whq-box">
						<h2><?php esc_html_e( 'Websites', 'webman-hq' ); ?></h2>
						<ul class="whq-sitelist">
							<?php foreach ( $sites as $s ) : ?>
								<li>
									<strong><?php echo esc_html( WHQ_DB::site_label( $s ) ); ?></strong>
									<?php if ( $s->name ) : ?><br><a href="<?php echo esc_url( $s->url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $s->url ) ) ); ?></a><?php else : ?> <a href="<?php echo esc_url( $s->url ); ?>" target="_blank" rel="noopener" aria-label="<?php esc_attr_e( 'Open website', 'webman-hq' ); ?>">↗</a><?php endif; ?>
									<details class="whq-siteedit">
										<summary><?php esc_html_e( 'Edit', 'webman-hq' ); ?></summary>
										<?php self::form_open( 'update_site' ); ?>
											<input type="hidden" name="site_id" value="<?php echo (int) $s->id; ?>">
											<p><label><?php esc_html_e( 'Website name', 'webman-hq' ); ?><br><input name="name" class="large-text" value="<?php echo esc_attr( $s->name ); ?>"></label></p>
											<p><label><?php esc_html_e( 'Web address', 'webman-hq' ); ?><br><input name="url" class="large-text" inputmode="url" value="<?php echo esc_attr( $s->url ); ?>" required></label></p>
											<p><button class="button"><?php esc_html_e( 'Save', 'webman-hq' ); ?></button></p>
										</form>
										<?php self::form_open( 'delete_site', 'class="whq-inline-form" onsubmit="return confirm(\'' . esc_js( __( 'Remove this website?', 'webman-hq' ) ) . '\')"' ); ?>
											<input type="hidden" name="site_id" value="<?php echo (int) $s->id; ?>">
											<button class="button-link button-link-delete"><?php esc_html_e( 'Remove website', 'webman-hq' ); ?></button>
										</form>
									</details>
								</li>
							<?php endforeach; ?>
						</ul>
						<?php self::form_open( 'add_site' ); ?>
							<input type="hidden" name="client_id" value="<?php echo (int) $id; ?>">
							<h3><?php esc_html_e( 'Add a website', 'webman-hq' ); ?></h3>
							<p><label><?php esc_html_e( 'Website name', 'webman-hq' ); ?><br><input name="name" class="large-text" placeholder="<?php esc_attr_e( 'e.g. DJ Knight', 'webman-hq' ); ?>"></label></p>
							<p><label><?php esc_html_e( 'Web address', 'webman-hq' ); ?><br><input name="url" class="large-text" inputmode="url" autocomplete="off" placeholder="<?php esc_attr_e( 'e.g. djknight.co.uk', 'webman-hq' ); ?>" required></label></p>
							<p><button class="button"><?php esc_html_e( 'Add website', 'webman-hq' ); ?></button></p>
						</form>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/* ---------- Settings ---------- */

	public static function page_settings() {
		$s = WHQ_Settings::all();
		$fields = array(
			'business_name' => array( __( 'Your business name', 'webman-hq' ), 'text', '' ),
			'portal_name'   => array( __( 'Portal name', 'webman-hq' ), 'text', '' ),
			'wordmark'      => array( __( 'Wordmark text', 'webman-hq' ), 'text', __( 'Shown after the ">" in the top bar when there\'s no logo.', 'webman-hq' ) ),
			'logo_url'      => array( __( 'Logo image URL', 'webman-hq' ), 'url', __( 'Optional. Replaces the wordmark.', 'webman-hq' ) ),
			'accent'        => array( __( 'Accent colour', 'webman-hq' ), 'color', '' ),
			'reply_time'    => array( __( 'Reply-time promise', 'webman-hq' ), 'text', __( 'Shown to clients: "We reply within …"', 'webman-hq' ) ),
			'notify_email'  => array( __( 'Send new requests and replies to', 'webman-hq' ), 'email', '' ),
			'from_name'     => array( __( 'Emails come from (name)', 'webman-hq' ), 'text', '' ),
			'from_email'    => array( __( 'Emails come from (address)', 'webman-hq' ), 'email', __( 'Use an address on your own domain, set up in SiteGround, so emails don\'t land in spam.', 'webman-hq' ) ),
			'support_email' => array( __( 'Client replies go to', 'webman-hq' ), 'email', '' ),
			'portal_path'   => array( __( 'Portal path', 'webman-hq' ), 'text', __( 'Leave empty when HQ has its own site (hq.theamazingwebman.com). Set e.g. "hq" to run it at /hq on a shared site.', 'webman-hq' ) ),
			'max_upload_mb' => array( __( 'Max upload size (MB)', 'webman-hq' ), 'number', sprintf( /* translators: %d MB */ __( 'Your server currently allows up to %d MB per upload. Bigger files can be shared as a link.', 'webman-hq' ), (int) floor( wp_max_upload_size() / MB_IN_BYTES ) ) ),
		);
		?>
		<div class="wrap whq-admin">
			<h1><?php esc_html_e( 'Webman HQ settings', 'webman-hq' ); ?></h1>
			<?php self::form_open( 'save_settings' ); ?>
				<table class="form-table" role="presentation">
					<?php foreach ( $fields as $key => $f ) : ?>
						<tr>
							<th><label for="whq-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $f[0] ); ?></label></th>
							<td>
								<input id="whq-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $key ); ?>" type="<?php echo esc_attr( $f[1] ); ?>" class="regular-text" value="<?php echo esc_attr( $s[ $key ] ); ?>" <?php echo 'number' === $f[1] ? 'min="1" max="512"' : ''; ?>>
								<?php if ( $f[2] ) : ?><p class="description"><?php echo esc_html( $f[2] ); ?></p><?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
				<p><button class="button button-primary"><?php esc_html_e( 'Save settings', 'webman-hq' ); ?></button></p>
			</form>

			<h2><?php esc_html_e( 'Check emails are working', 'webman-hq' ); ?></h2>
			<?php self::form_open( 'test_email' ); ?>
				<p><?php
					/* translators: %s email */
					printf( esc_html__( 'Sends a test email to %s.', 'webman-hq' ), esc_html( $s['notify_email'] ) );
				?> <button class="button"><?php esc_html_e( 'Send test email', 'webman-hq' ); ?></button></p>
			</form>
			<?php self::inbound_section( $s ); ?>
			<?php self::stt_section( $s ); ?>

			<p class="description"><?php
				/* translators: %s portal URL */
				printf( esc_html__( 'Your clients log in at: %s', 'webman-hq' ), '<a href="' . esc_url( WHQ_Portal::url( 'login' ) ) . '" target="_blank" rel="noopener">' . esc_html( WHQ_Portal::url( 'login' ) ) . '</a>' ); // phpcs:ignore WordPress.Security.EscapeOutput
			?></p>
		</div>
		<?php
	}

	/* ---------- Form handlers ---------- */

	private static function request_from_post() {
		$req = WHQ_DB::get_request( absint( self::p( 'request_id' ) ) );
		if ( ! $req ) {
			wp_die( esc_html__( 'Request not found.', 'webman-hq' ) );
		}
		return $req;
	}

	public static function handle_reply() {
		self::guard( 'whq_reply' );
		$req    = self::request_from_post();
		$result = WHQ_Requests::admin_reply(
			$req,
			get_current_user_id(),
			sanitize_textarea_field( self::p( 'message' ) ),
			! empty( $_POST['internal'] ), // phpcs:ignore WordPress.Security.NonceVerification
			sanitize_key( self::p( 'status' ) ),
			sanitize_textarea_field( self::p( 'links' ) ),
			'ready' === self::p( 'status' ) ? array( 'check_list' => self::p( 'check_list' ) ) : array()
		);
		if ( 'ready' === self::p( 'status' ) && '' !== trim( self::p( 'check_list' ) ) && ! WHQ_Checks::parse( self::p( 'check_list' ) ) ) {
			WHQ_Portal::flash( 'error', __( 'Those pages to check don\'t contain a web address, so no links were included.', 'webman-hq' ) );
		}
		WHQ_Portal::flash( 'success', __( 'Saved.', 'webman-hq' ) );
		foreach ( $result['file_errors'] as $err ) {
			WHQ_Portal::flash( 'error', $err );
		}
		self::back( self::inbox_url( array( 'id' => $req->id ) ) );
	}

	public static function handle_quote() {
		self::guard( 'whq_quote' );
		$req    = self::request_from_post();
		$result = WHQ_Requests::admin_send_quote( $req, get_current_user_id(), self::p( 'amount' ), self::p( 'quote_text' ) );
		if ( is_wp_error( $result ) ) {
			WHQ_Portal::flash( 'error', $result->get_error_message() );
		} else {
			WHQ_Portal::flash( 'success', __( 'Quote sent to the client.', 'webman-hq' ) );
		}
		self::back( self::inbox_url( array( 'id' => $req->id ) ) );
	}

	public static function handle_edit_request() {
		self::guard( 'whq_edit_request' );
		$req     = self::request_from_post();
		$site_id = absint( self::p( 'site_id' ) );
		$site    = $site_id ? WHQ_DB::get_site( $site_id ) : null;
		WHQ_DB::update_request( $req->id, array(
			'title'   => mb_substr( sanitize_text_field( self::p( 'title' ) ), 0, 190 ) ?: $req->title,
			'site_id' => ( $site && (int) $site->client_id === (int) $req->client_id ) ? $site_id : 0,
		) );
		WHQ_Portal::flash( 'success', __( 'Request updated.', 'webman-hq' ) );
		self::back( self::inbox_url( array( 'id' => $req->id ) ) );
	}

	public static function handle_new_request() {
		self::guard( 'whq_new_request' );
		$client_id = absint( self::p( 'client_id' ) );
		if ( ! WHQ_DB::get_client( $client_id ) ) {
			wp_die( esc_html__( 'Client not found.', 'webman-hq' ) );
		}
		$sites   = WHQ_DB::get_sites( $client_id );
		$urg     = sanitize_key( self::p( 'urgency' ) );
		$urg     = array_key_exists( $urg, whq_urgencies() ) ? $urg : 'no_rush';
		$site_id = absint( self::p( 'site_id' ) );
		if ( ! in_array( $site_id, array_map( 'intval', wp_list_pluck( $sites, 'id' ) ), true ) ) {
			$site_id = 1 === count( $sites ) ? (int) $sites[0]->id : 0; // Picked site belongs to another client, or none picked.
		}
		$desc = sanitize_textarea_field( self::p( 'description' ) );
		if ( '' === trim( $desc ) ) {
			WHQ_Portal::flash( 'error', __( 'Please write what they asked for.', 'webman-hq' ) );
			self::back( self::inbox_url( array( 'new' => 1, 'client' => $client_id ) ) );
		}
		$result = WHQ_Requests::admin_create(
			$client_id,
			$site_id,
			sanitize_text_field( self::p( 'title' ) ),
			$desc,
			$urg,
			array(
				'source' => sanitize_key( self::p( 'source' ) ),
				'type'   => sanitize_key( self::p( 'type' ) ),
				'status' => sanitize_key( self::p( 'status' ) ),
				'links'  => sanitize_textarea_field( self::p( 'links' ) ),
				'notify' => '1' === self::p( 'notify' ),
			)
		);
		$id = is_array( $result ) ? $result['id'] : (int) $result;
		WHQ_Portal::flash( 'success', is_array( $result ) && $result['notified'] ? __( 'Request added and the client has been emailed.', 'webman-hq' ) : __( 'Request added.', 'webman-hq' ) );
		foreach ( is_array( $result ) ? $result['file_errors'] : array() as $err ) {
			WHQ_Portal::flash( 'error', $err );
		}
		self::back( self::inbox_url( array( 'id' => $id ) ) );
	}

	/**
	 * Create a portal login for a client contact.
	 *
	 * @return int|WP_Error User ID.
	 */
	private static function create_contact( $client_id, $first, $last, $email ) {
		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'email', __( 'Please enter a valid email address.', 'webman-hq' ) );
		}
		if ( email_exists( $email ) ) {
			return new WP_Error( 'exists', __( 'Someone with that email already has an account.', 'webman-hq' ) );
		}
		$user_id = wp_insert_user( array(
			'user_login'   => $email,
			'user_email'   => $email,
			'user_pass'    => wp_generate_password( 32, true, true ),
			'first_name'   => sanitize_text_field( $first ),
			'last_name'    => sanitize_text_field( $last ),
			'display_name' => trim( sanitize_text_field( $first ) . ' ' . sanitize_text_field( $last ) ),
			'role'         => 'hq_client',
		) );
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}
		update_user_meta( $user_id, 'whq_client_id', (int) $client_id );
		update_user_meta( $user_id, 'whq_email_pref', 'all' );
		return $user_id;
	}

	private static function send_welcome( $user_id ) {
		$user = get_userdata( $user_id );
		if ( $user ) {
			WHQ_Mailer::welcome( $user, WHQ_Auth::create_link( $user_id, WHQ_Auth::WELCOME_DAYS * DAY_IN_SECONDS / MINUTE_IN_SECONDS ) );
		}
	}

	public static function handle_add_client() {
		self::guard( 'whq_add_client' );
		$name = sanitize_text_field( self::p( 'business_name' ) );
		if ( '' === $name ) {
			WHQ_Portal::flash( 'error', __( 'Please enter a business name.', 'webman-hq' ) );
			self::back( self::clients_url() );
		}
		if ( email_exists( sanitize_email( self::p( 'email' ) ) ) ) {
			WHQ_Portal::flash( 'error', __( 'Someone with that email already has an account.', 'webman-hq' ) );
			self::back( self::clients_url() );
		}
		$client_id = WHQ_DB::create_client( array( 'business_name' => $name, 'phone' => self::p( 'phone' ) ) );
		$user_id   = self::create_contact( $client_id, self::p( 'first_name' ), self::p( 'last_name' ), self::p( 'email' ) );
		$names = array_map( 'wp_unslash', (array) ( $_POST['site_name'] ?? array() ) ); // phpcs:ignore WordPress.Security -- checked in guard(), sanitised in add_site().
		$bad   = array();
		foreach ( array_map( 'wp_unslash', (array) ( $_POST['site_url'] ?? array() ) ) as $i => $raw ) { // phpcs:ignore WordPress.Security
			$raw  = trim( (string) $raw );
			$name = trim( (string) ( $names[ $i ] ?? '' ) );
			if ( '' === $raw ) {
				continue;
			}
			$url = whq_clean_url( $raw );
			if ( $url ) {
				WHQ_DB::add_site( $client_id, $name, $url );
			} else {
				$bad[] = $raw;
			}
		}
		if ( $bad ) {
			/* translators: %s web addresses */
			WHQ_Portal::flash( 'error', sprintf( __( 'These don\'t look like web addresses, so they weren\'t added: %s', 'webman-hq' ), implode( ', ', $bad ) ) );
		}
		if ( is_wp_error( $user_id ) ) {
			WHQ_Portal::flash( 'error', $user_id->get_error_message() );
		} else {
			if ( self::p( 'send_welcome' ) ) {
				self::send_welcome( $user_id );
				WHQ_Portal::flash( 'success', __( 'Client added and welcome email sent.', 'webman-hq' ) );
			} else {
				WHQ_Portal::flash( 'success', __( 'Client added.', 'webman-hq' ) );
			}
		}
		self::back( self::clients_url( array( 'id' => $client_id ) ) );
	}

	public static function handle_update_client() {
		self::guard( 'whq_update_client' );
		$id = absint( self::p( 'client_id' ) );
		WHQ_DB::update_client( $id, array(
			'business_name' => self::p( 'business_name' ),
			'phone'         => self::p( 'phone' ),
			'address'       => self::p( 'address' ),
			'notes'         => self::p( 'notes' ),
		) );
		WHQ_Portal::flash( 'success', __( 'Saved.', 'webman-hq' ) );
		self::back( self::clients_url( array( 'id' => $id ) ) );
	}

	public static function handle_add_contact() {
		self::guard( 'whq_add_contact' );
		$client_id = absint( self::p( 'client_id' ) );
		if ( ! WHQ_DB::get_client( $client_id ) ) {
			wp_die( esc_html__( 'Client not found.', 'webman-hq' ) );
		}
		$user_id = self::create_contact( $client_id, self::p( 'first_name' ), self::p( 'last_name' ), self::p( 'email' ) );
		if ( is_wp_error( $user_id ) ) {
			WHQ_Portal::flash( 'error', $user_id->get_error_message() );
		} else {
			if ( self::p( 'send_welcome' ) ) {
				self::send_welcome( $user_id );
			}
			WHQ_Portal::flash( 'success', __( 'Person added.', 'webman-hq' ) );
		}
		self::back( self::clients_url( array( 'id' => $client_id ) ) );
	}

	public static function handle_send_login() {
		self::guard( 'whq_send_login' );
		$user_id = absint( self::p( 'user_id' ) );
		if ( ! whq_is_client( $user_id ) ) {
			wp_die( esc_html__( 'Not a client account.', 'webman-hq' ) );
		}
		self::send_welcome( $user_id );
		WHQ_Portal::flash( 'success', __( 'Login link sent (valid for 7 days).', 'webman-hq' ) );
		self::back( self::clients_url( array( 'id' => whq_user_client_id( $user_id ) ) ) );
	}

	public static function handle_add_site() {
		self::guard( 'whq_add_site' );
		$client_id = absint( self::p( 'client_id' ) );
		$url       = whq_clean_url( self::p( 'url' ) );
		if ( ! $url ) {
			WHQ_Portal::flash( 'error', __( 'That doesn\'t look like a web address.', 'webman-hq' ) );
		} elseif ( WHQ_DB::get_client( $client_id ) ) {
			WHQ_DB::add_site( $client_id, self::p( 'name' ), $url );
			WHQ_Portal::flash( 'success', __( 'Website added.', 'webman-hq' ) );
		}
		self::back( self::clients_url( array( 'id' => $client_id ) ) );
	}

	public static function handle_update_site() {
		self::guard( 'whq_update_site' );
		$site = WHQ_DB::get_site( absint( self::p( 'site_id' ) ) );
		$url  = whq_clean_url( self::p( 'url' ) );
		if ( ! $site ) {
			wp_die( esc_html__( 'Website not found.', 'webman-hq' ) );
		}
		if ( ! $url ) {
			WHQ_Portal::flash( 'error', __( 'That doesn\'t look like a web address, so nothing was changed.', 'webman-hq' ) );
		} else {
			global $wpdb;
			$wpdb->update( WHQ_DB::table( 'sites' ), array( 'name' => sanitize_text_field( self::p( 'name' ) ), 'url' => $url ), array( 'id' => (int) $site->id ) );
			WHQ_Portal::flash( 'success', __( 'Website updated.', 'webman-hq' ) );
		}
		self::back( self::clients_url( array( 'id' => (int) $site->client_id ) ) );
	}

	public static function handle_delete_site() {
		self::guard( 'whq_delete_site' );
		$site = WHQ_DB::get_site( absint( self::p( 'site_id' ) ) );
		if ( $site ) {
			WHQ_DB::delete_site( $site->id );
			WHQ_Portal::flash( 'success', __( 'Website removed.', 'webman-hq' ) );
		}
		self::back( self::clients_url( array( 'id' => $site ? $site->client_id : 0 ) ) );
	}

	public static function handle_save_settings() {
		self::guard( 'whq_save_settings' );
		$old_path = WHQ_Settings::get( 'portal_path' );
		$accent   = sanitize_hex_color( self::p( 'accent' ) );
		WHQ_Settings::update( array(
			'business_name' => sanitize_text_field( self::p( 'business_name' ) ),
			'portal_name'   => sanitize_text_field( self::p( 'portal_name' ) ),
			'wordmark'      => sanitize_text_field( self::p( 'wordmark' ) ),
			'logo_url'      => esc_url_raw( self::p( 'logo_url' ) ),
			'accent'        => $accent ? $accent : '#4D7C0F',
			'reply_time'    => sanitize_text_field( self::p( 'reply_time' ) ),
			'notify_email'  => sanitize_email( self::p( 'notify_email' ) ),
			'from_name'     => sanitize_text_field( self::p( 'from_name' ) ),
			'from_email'    => sanitize_email( self::p( 'from_email' ) ),
			'support_email' => sanitize_email( self::p( 'support_email' ) ),
			'portal_path'   => trim( sanitize_title( self::p( 'portal_path' ) ), '/' ),
			'max_upload_mb' => max( 1, min( 512, absint( self::p( 'max_upload_mb' ) ) ) ),
		) );
		if ( WHQ_Settings::get( 'portal_path' ) !== $old_path ) {
			WHQ_Portal::add_rewrite_rules();
			flush_rewrite_rules();
		}
		WHQ_Portal::flash( 'success', __( 'Settings saved.', 'webman-hq' ) );
		self::back( admin_url( 'admin.php?page=whq-settings' ) );
	}

	/** Settings: let clients (and you) reply by email. */
	private static function inbound_section( $s ) {
		$state   = WHQ_Inbound::state();
		$has_pw  = '' !== WHQ_Inbound::password();
		$cron    = 'php ' . ABSPATH . 'wp-cron.php';
		?>
		<hr>
		<h2 id="whq-email-replies"><?php esc_html_e( 'Email replies', 'webman-hq' ); ?></h2>
		<p><?php esc_html_e( 'Let clients reply to HQ\'s emails, or email you a new request, without logging in. You can also reply to HQ\'s emails to answer a client.', 'webman-hq' ); ?></p>
		<p class="description"><?php esc_html_e( 'Create a mailbox just for HQ in SiteGround (Site Tools → Email → Accounts), such as hq@yourdomain, then enter its details here. HQ checks it every 2 minutes. Only emails from your clients\' contacts and from you are added; anything else is forwarded to you.', 'webman-hq' ); ?></p>
		<?php self::form_open( 'save_inbound', 'autocomplete="off"' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><?php esc_html_e( 'Turn on', 'webman-hq' ); ?></th><td><label><input type="checkbox" name="inbound_enabled" value="1" <?php checked( ! empty( $s['inbound_enabled'] ) ); ?>> <?php esc_html_e( 'Add email replies to HQ', 'webman-hq' ); ?></label></td></tr>
				<tr><th><label for="whq-inbound_address"><?php esc_html_e( 'HQ email address', 'webman-hq' ); ?></label></th><td><input id="whq-inbound_address" name="inbound_address" type="email" class="regular-text" value="<?php echo esc_attr( $s['inbound_address'] ); ?>" placeholder="hq@theamazingwebman.com"><p class="description"><?php esc_html_e( 'Clients\' replies go here. HQ\'s emails get this as their reply address.', 'webman-hq' ); ?></p></td></tr>
				<tr><th><label for="whq-imap_host"><?php esc_html_e( 'Incoming mail server (IMAP)', 'webman-hq' ); ?></label></th><td><input id="whq-imap_host" name="imap_host" type="text" class="regular-text" value="<?php echo esc_attr( $s['imap_host'] ); ?>" placeholder="mail.theamazingwebman.com"><p class="description"><?php esc_html_e( 'In SiteGround: Email → Accounts → ⋮ next to the mailbox → Mail Configuration → Manual settings.', 'webman-hq' ); ?></p></td></tr>
				<tr><th><label for="whq-imap_port"><?php esc_html_e( 'Port and security', 'webman-hq' ); ?></label></th><td>
					<input id="whq-imap_port" name="imap_port" type="number" min="1" max="65535" class="small-text" value="<?php echo esc_attr( $s['imap_port'] ); ?>">
					<select name="imap_security" aria-label="<?php esc_attr_e( 'Security', 'webman-hq' ); ?>">
						<option value="ssl" <?php selected( $s['imap_security'], 'ssl' ); ?>>SSL/TLS (993)</option>
						<option value="starttls" <?php selected( $s['imap_security'], 'starttls' ); ?>>STARTTLS (143)</option>
						<option value="none" <?php selected( $s['imap_security'], 'none' ); ?>><?php esc_html_e( 'None (not recommended)', 'webman-hq' ); ?></option>
					</select>
					<label style="margin-left:12px"><input type="checkbox" name="imap_verify" value="1" <?php checked( ! empty( $s['imap_verify'] ) ); ?>> <?php esc_html_e( 'Check the server\'s certificate', 'webman-hq' ); ?></label>
				</td></tr>
				<tr><th><label for="whq-imap_user"><?php esc_html_e( 'Username', 'webman-hq' ); ?></label></th><td><input id="whq-imap_user" name="imap_user" type="text" class="regular-text" value="<?php echo esc_attr( $s['imap_user'] ); ?>" placeholder="hq@theamazingwebman.com" autocomplete="off"><p class="description"><?php esc_html_e( 'Usually the full email address.', 'webman-hq' ); ?></p></td></tr>
				<tr><th><label for="whq-imap_pass"><?php esc_html_e( 'Mailbox password', 'webman-hq' ); ?></label></th><td><input id="whq-imap_pass" name="imap_pass" type="password" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $has_pw ? esc_attr__( 'Saved. Leave empty to keep it.', 'webman-hq' ) : ''; ?>"><p class="description"><?php esc_html_e( 'Stored encrypted.', 'webman-hq' ); ?></p></td></tr>
			</table>
			<p><button class="button button-primary"><?php esc_html_e( 'Save and test connection', 'webman-hq' ); ?></button></p>
		</form>

		<?php if ( ! empty( $s['inbound_enabled'] ) ) : ?>
			<h3><?php esc_html_e( 'Status', 'webman-hq' ); ?></h3>
			<p>
				<?php if ( $state['last_check'] ) : ?>
					<?php
					/* translators: 1: time ago, 2: number of emails */
					printf( esc_html__( 'Last checked %1$s. Emails handled so far: %2$d.', 'webman-hq' ), esc_html( human_time_diff( $state['last_check'] ) . ' ' . __( 'ago', 'webman-hq' ) ), (int) $state['handled'] );
					?>
				<?php else : ?>
					<?php esc_html_e( 'Not checked yet.', 'webman-hq' ); ?>
				<?php endif; ?>
			</p>
			<?php if ( $state['last_error'] ) : ?>
				<div class="notice notice-error inline"><p><?php echo esc_html( $state['last_error'] ); ?></p></div>
			<?php endif; ?>
			<?php self::form_open( 'check_inbound' ); ?>
				<p><button class="button"><?php esc_html_e( 'Check the mailbox now', 'webman-hq' ); ?></button></p>
			</form>
			<p class="description"><?php esc_html_e( 'For checks every 2 minutes even when nobody visits HQ, add a cron job in SiteGround (Site Tools → Devs → Cron Jobs), set to run every 2 minutes, with this command:', 'webman-hq' ); ?><br><code><?php echo esc_html( $cron ); ?></code></p>
		<?php endif;
	}

	/** Settings: turn voice notes into text. */
	private static function stt_section( $s ) {
		$has_key = '' !== WHQ_Transcribe::api_key();
		$err     = (string) get_option( 'whq_stt_last_error', '' );
		?>
		<hr>
		<h2 id="whq-stt"><?php esc_html_e( 'Voice note transcripts', 'webman-hq' ); ?></h2>
		<p><?php esc_html_e( 'Turns every voice note (recorded in HQ or sent by email) into text. The words are saved with the recording, shown under it, and included in HQ\'s emails to you, so you have a written record of what was said.', 'webman-hq' ); ?></p>
		<p class="description"><?php esc_html_e( 'The audio is sent to the service you choose to be transcribed. ElevenLabs Scribe costs about $0.20 per hour of audio; OpenAI Whisper about $0.36 per hour. Prices are set by the provider.', 'webman-hq' ); ?></p>
		<?php self::form_open( 'save_stt', 'autocomplete="off"' ); ?>
			<table class="form-table" role="presentation">
				<tr><th><label for="whq-stt-p"><?php esc_html_e( 'Service', 'webman-hq' ); ?></label></th><td>
					<select id="whq-stt-p" name="stt_provider">
						<option value=""><?php esc_html_e( 'Off', 'webman-hq' ); ?></option>
						<?php foreach ( WHQ_Transcribe::providers() as $k => $p ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $s['stt_provider'], $k ); ?>><?php echo esc_html( $p[0] ); ?></option>
						<?php endforeach; ?>
					</select></td></tr>
				<tr><th><label for="whq-stt-k"><?php esc_html_e( 'API key', 'webman-hq' ); ?></label></th><td>
					<input id="whq-stt-k" name="stt_key" type="password" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $has_key ? esc_attr__( 'Saved. Leave empty to keep it.', 'webman-hq' ) : ''; ?>">
					<p class="description"><?php esc_html_e( 'ElevenLabs: your profile → API keys (give it Speech to Text access). OpenAI: platform.openai.com → API keys. Stored encrypted.', 'webman-hq' ); ?></p></td></tr>
				<tr><th><label for="whq-stt-m"><?php esc_html_e( 'Model', 'webman-hq' ); ?></label></th><td>
					<input id="whq-stt-m" name="stt_model" type="text" class="regular-text" value="<?php echo esc_attr( $s['stt_model'] ); ?>" placeholder="scribe_v2 / whisper-1">
					<p class="description"><?php esc_html_e( 'Optional. Leave empty for the default (ElevenLabs: scribe_v2, OpenAI: whisper-1).', 'webman-hq' ); ?></p></td></tr>
			</table>
			<p><button class="button button-primary"><?php esc_html_e( 'Save and test', 'webman-hq' ); ?></button></p>
		</form>
		<?php if ( WHQ_Transcribe::enabled() && $err ) : ?>
			<p class="description"><?php
				/* translators: %s error */
				printf( esc_html__( 'Last problem: %s', 'webman-hq' ), esc_html( $err ) );
			?></p>
		<?php endif;
	}

	public static function handle_save_stt() {
		self::guard( 'whq_save_stt' );
		$provider = sanitize_key( self::p( 'stt_provider' ) );
		$provider = isset( WHQ_Transcribe::providers()[ $provider ] ) ? $provider : '';
		$model    = preg_replace( '/[^a-z0-9._-]/i', '', self::p( 'stt_model' ) );
		WHQ_Settings::update( array( 'stt_provider' => $provider, 'stt_model' => $model ) );
		$key = isset( $_POST['stt_key'] ) ? trim( (string) wp_unslash( $_POST['stt_key'] ) ) : ''; // phpcs:ignore WordPress.Security -- checked in guard(); a key, used as typed.
		if ( '' !== $key ) {
			WHQ_Transcribe::save_key( $key );
		}
		if ( ! $provider ) {
			WHQ_Portal::flash( 'success', __( 'Voice note transcripts are off.', 'webman-hq' ) );
		} elseif ( '' === WHQ_Transcribe::api_key() ) {
			WHQ_Portal::flash( 'info', __( 'Saved. Add your API key to turn on transcripts.', 'webman-hq' ) );
		} else {
			$test = WHQ_Transcribe::test( $provider, WHQ_Transcribe::api_key() );
			if ( is_wp_error( $test ) ) {
				WHQ_Portal::flash( 'error', __( 'Saved, but the test didn\'t work: ', 'webman-hq' ) . $test->get_error_message() );
			} else {
				delete_option( 'whq_stt_last_error' );
				WHQ_Portal::flash( 'success', __( 'Connected. New voice notes will be turned into text.', 'webman-hq' ) );
			}
		}
		self::back( admin_url( 'admin.php?page=whq-settings#whq-stt' ) );
	}

	public static function handle_transcribe() {
		$id = absint( $_GET['file'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification -- checked next.
		if ( ! current_user_can( self::CAP ) || ! check_admin_referer( 'whq_transcribe_' . $id ) ) {
			wp_die( esc_html__( 'Not allowed.', 'webman-hq' ) );
		}
		$file = WHQ_Files::get( $id );
		if ( ! $file ) {
			wp_die( esc_html__( 'File not found.', 'webman-hq' ) );
		}
		$res = WHQ_Transcribe::transcribe_file( $file );
		WHQ_Portal::flash( is_wp_error( $res ) ? 'error' : 'success', is_wp_error( $res ) ? $res->get_error_message() : __( 'Transcribed.', 'webman-hq' ) );
		self::back( self::inbox_url( array( 'id' => (int) $file->request_id ) ) );
	}

	public static function handle_save_inbound() {
		self::guard( 'whq_save_inbound' );
		// phpcs:disable WordPress.Security.NonceVerification -- checked in guard().
		$was     = WHQ_Settings::all();
		$address = sanitize_email( wp_unslash( $_POST['inbound_address'] ?? '' ) );
		$sec     = sanitize_key( $_POST['imap_security'] ?? 'ssl' );
		WHQ_Settings::update( array(
			'inbound_enabled' => empty( $_POST['inbound_enabled'] ) ? 0 : 1,
			'inbound_address' => $address,
			'imap_host'       => sanitize_text_field( wp_unslash( $_POST['imap_host'] ?? '' ) ),
			'imap_port'       => max( 1, min( 65535, (int) ( $_POST['imap_port'] ?? 993 ) ) ),
			'imap_security'   => in_array( $sec, array( 'ssl', 'starttls', 'none' ), true ) ? $sec : 'ssl',
			'imap_user'       => sanitize_text_field( wp_unslash( $_POST['imap_user'] ?? '' ) ),
			'imap_verify'     => empty( $_POST['imap_verify'] ) ? 0 : 1,
		) );
		$pass = isset( $_POST['imap_pass'] ) ? (string) wp_unslash( $_POST['imap_pass'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- a password, used as typed.
		// phpcs:enable
		if ( '' !== $pass ) {
			WHQ_Inbound::save_password( $pass );
		}
		$s = WHQ_Settings::all();
		if ( $address && $s['inbound_address'] !== $was['inbound_address'] ) {
			delete_option( WHQ_Inbound::STATE ); // New mailbox: start fresh from now.
		}
		if ( ! $s['imap_host'] || ! $s['imap_user'] || '' === WHQ_Inbound::password() ) {
			WHQ_Portal::flash( 'info', __( 'Saved. Add the mail server, username and password to finish setting up email replies.', 'webman-hq' ) );
		} else {
			$test = WHQ_Inbound::test();
			if ( is_wp_error( $test ) ) {
				WHQ_Portal::flash( 'error', __( 'Saved, but HQ couldn\'t open the mailbox: ', 'webman-hq' ) . $test->get_error_message() );
			} else {
				WHQ_Inbound::schedule();
				if ( $s['inbound_enabled'] ) {
					WHQ_Inbound::run(); // Sets the starting point so only new emails are added.
				}
				WHQ_Portal::flash( 'success', $s['inbound_enabled'] ? __( 'Connected. Email replies are on: new emails to the HQ address will appear in HQ within a couple of minutes.', 'webman-hq' ) : __( 'Connected. Tick "Turn on" and save to start adding email replies.', 'webman-hq' ) );
			}
		}
		self::back( admin_url( 'admin.php?page=whq-settings#whq-email-replies' ) );
	}

	public static function handle_check_inbound() {
		self::guard( 'whq_check_inbound' );
		$msg   = WHQ_Inbound::run();
		$state = WHQ_Inbound::state();
		WHQ_Portal::flash( $state['last_error'] ? 'error' : 'success', $state['last_error'] ? $state['last_error'] : $msg );
		self::back( admin_url( 'admin.php?page=whq-settings#whq-email-replies' ) );
	}

	public static function handle_test_email() {
		self::guard( 'whq_test_email' );
		$ok = WHQ_Mailer::send(
			WHQ_Settings::get( 'notify_email' ),
			__( 'Webman HQ test email', 'webman-hq' ),
			__( 'Emails are working', 'webman-hq' ),
			'<p>' . esc_html__( 'If you can read this, Webman HQ can send emails.', 'webman-hq' ) . '</p>',
			__( 'Open HQ', 'webman-hq' ),
			self::inbox_url()
		);
		WHQ_Portal::flash( $ok ? 'success' : 'error', $ok ? __( 'Test email sent. Check your inbox (and spam).', 'webman-hq' ) : __( 'WordPress could not send the email. Check your SiteGround email settings.', 'webman-hq' ) );
		self::back( admin_url( 'admin.php?page=whq-settings' ) );
	}
}
