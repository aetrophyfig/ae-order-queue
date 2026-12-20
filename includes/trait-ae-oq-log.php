<?php
/**
 * A&E Trophy: History (the order log): the log table, email capture (what was sent for each order) and the History page with its email viewer.
 * Part of AE_Order_Queue (used as a trait, so self:: calls work exactly as before).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AE_OQ_Log {

	/* ------------------------------------------------------------------ *
	 * Activity log (own database table)
	 * ------------------------------------------------------------------ */

	private static function log_table() {
		global $wpdb;
		return $wpdb->prefix . 'ae_oq_log';
	}

	/** Creates/updates the log table when the plugin is new or updated (runs once per version). */
	public static function maybe_install() {
		if ( get_option( 'ae_oq_db_ver' ) === self::DB_VER ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::log_table();
		dbDelta(
			"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_gmt datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			action varchar(20) NOT NULL DEFAULT '',
			from_status varchar(40) NOT NULL DEFAULT '',
			to_status varchar(40) NOT NULL DEFAULT '',
			details varchar(255) NOT NULL DEFAULT '',
			extra text NULL,
			PRIMARY KEY  (id),
			KEY order_id (order_id),
			KEY user_id (user_id),
			KEY created_gmt (created_gmt)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'ae_oq_db_ver', self::DB_VER, false );
		if ( ! get_option( 'ae_oq_mail_since' ) ) {
			// From now on every order email gets its own Log line; older entries still use the time-window search.
			update_option( 'ae_oq_mail_since', current_time( 'mysql', true ), false );
		}
	}

	/**
	 * Logs a new order: made with Phone Orders (credited to the staff member, from that plugin's own creator meta, because it
	 * can switch the current user to the customer while it works) or placed on the website (no staff member).
	 */
	public static function log_order_created( $order ) {
		static $done = array();
		if ( ! $order instanceof WC_Order || isset( $done[ $order->get_id() ] ) ) {
			return;
		}
		$done[ $order->get_id() ] = true;
		$creator = (int) $order->get_meta( '_wpo_order_creator', true );
		$via     = class_exists( 'WC_Phone_Orders_Loader' ) && defined( 'WC_Phone_Orders_Loader::WPO_CREATED_VIA' ) ? constant( 'WC_Phone_Orders_Loader::WPO_CREATED_VIA' ) : '';
		if ( $creator || ( '' !== $via && $order->get_created_via() === $via ) ) {
			self::log( $order->get_id(), 'created', '', $order->get_status(), 'Created with Phone Orders', $creator );
			return;
		}
		self::log( $order->get_id(), 'created', '', $order->get_status(), 'Placed on the website', 0 );
	}

	/**
	 * Logs every invoice print made through WooCommerce Print Invoices/Packing Lists: the printer button on the board,
	 * the bulk "Print invoice" action, and the invoice plugin's own buttons on the WooCommerce Orders pages.
	 * Records that the print page was opened; it can't tell whether the browser's print dialog was then used.
	 */
	public static function log_invoice_print( $type, $order_id, $order_ids = array() ) {
		static $done = array();
		if ( 'invoice' !== $type || ! is_admin() || ! get_current_user_id() ) {
			return;
		}
		$ids = array_filter( array_map( 'absint', (array) $order_ids ) );
		if ( ! $ids ) {
			$ids = array( (int) $order_id );
		}
		$n = count( $ids );
		foreach ( $ids as $id ) {
			if ( $id && ! isset( $done[ $id ] ) ) {
				$done[ $id ] = true;
				self::log( $id, 'print', '', '', $n > 1 ? 'Invoice print opened (' . $n . ' orders)' : 'Invoice print opened' );
			}
		}
	}

	/** Writes one log line. Never breaks the action it records if the table is missing. */
	private static function log( $order_id, $action, $from = '', $to = '', $details = '', $user_id = null, $extra = null ) {
		global $wpdb;
		$row = array(
			'created_gmt' => current_time( 'mysql', true ),
			// Who did it: staff only. Something a customer set off on the website (paying, checking out, which sends emails) is logged as no one.
			'user_id'     => null === $user_id ? ( current_user_can( self::CAP ) ? get_current_user_id() : 0 ) : (int) $user_id,
			'order_id'    => (int) $order_id,
			'action'      => substr( (string) $action, 0, 20 ),
			'from_status' => substr( (string) $from, 0, 40 ),
			'to_status'   => substr( (string) $to, 0, 40 ),
			'details'     => substr( wp_strip_all_tags( (string) $details ), 0, 255 ),
		);
		$fmt = array( '%s', '%d', '%d', '%s', '%s', '%s', '%s' );
		if ( null !== $extra ) {
			$row['extra'] = wp_json_encode( $extra );
			$fmt[]        = '%s';
		}
		$wpdb->insert( self::log_table(), $row, $fmt ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->insert_id;
	}

	/* ------------------------------------------------------------------ *
	 * Every email about an order gets its own History line ("Email"), recorded the moment it is sent, so the History eye
	 * button can show exactly that email (from WP Mail Logging) instead of guessing by time and order number.
	 * Logged: WooCommerce's customer emails for an order (status emails, invoices, notes...) and this plugin's
	 * own order emails (proofs, proof answers) - those set mail_order() around their send.
	 * ------------------------------------------------------------------ */

	private static $mail_ctx     = 0;  // order the plugin's own next email is about
	private static $mail_pending = 0;  // Log line of the email being sent right now

	/** Plugin code calls this with the order id before sending an email about it, and with 0 afterwards. */
	public static function mail_order( $order_id ) {
		self::$mail_ctx = (int) $order_id;
	}

	/** Runs just before WooCommerce hands an email to wp_mail(): logs it if it is about an order. */
	public static function mail_capture( $params, $email = null ) {
		self::$mail_pending = 0;
		if ( AE_OQ_Hold::catching() ) {
			return $params; // held for 30 s (or dropped by Undo): it's recorded when it really goes out
		}
		$order_id = self::$mail_ctx;
		$title    = '';
		if ( ! $order_id && $email instanceof WC_Email && $email->object instanceof WC_Order && $email->is_customer_email() ) {
			$order_id = $email->object instanceof WC_Order_Refund ? (int) $email->object->get_parent_id() : (int) $email->object->get_id();
		}
		// Print Invoices/Packing Lists emails are about an invoice document, which carries the order.
		if ( ! $order_id && $email instanceof WC_Email && is_object( $email->object ) && isset( $email->object->order ) && $email->object->order instanceof WC_Order ) {
			$order_id = (int) $email->object->order->get_id();
		}
		if ( ! $order_id || ! is_array( $params ) ) {
			return $params;
		}
		if ( $email instanceof WC_Email && ! empty( $email->id ) && 'wc_email' !== $email->id ) {
			$title = (string) $email->get_title();
		}
		self::maybe_install();
		$to      = is_array( $params[0] ) ? implode( ', ', $params[0] ) : (string) $params[0];
		$subject = (string) $params[1];
		self::$mail_pending = self::log(
			$order_id,
			'mail',
			'',
			'',
			$subject . ' → ' . $to,
			null,
			array( 'to' => $to, 'subject' => $subject, 'type' => $title, 'ok' => true )
		);
		return $params;
	}

	/** wp_mail() failed: note the error on the email's Log line. */
	public static function mail_failed( $error ) {
		if ( ! self::$mail_pending || ! is_wp_error( $error ) ) {
			return;
		}
		self::mail_mark_failed( self::$mail_pending, $error->get_error_message() );
	}

	/** After WooCommerce sent (or failed to send) an email. */
	public static function mail_result( $ok, $id = '', $email = null ) {
		if ( self::$mail_pending && ! $ok ) {
			self::mail_mark_failed( self::$mail_pending, '' );
		}
		self::$mail_pending = 0;
	}

	private static function mail_mark_failed( $log_id, $msg ) {
		global $wpdb;
		$t   = self::log_table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT details, extra FROM {$t} WHERE id = %d", (int) $log_id ) ); // phpcs:ignore WordPress.DB
		if ( ! $row ) {
			return;
		}
		$x = json_decode( (string) $row->extra, true );
		$x = is_array( $x ) ? $x : array();
		if ( false === ( $x['ok'] ?? true ) && '' === $msg ) {
			return; // already marked, with its error
		}
		$x['ok'] = false;
		if ( '' !== $msg ) {
			$x['error'] = $msg;
		}
		$details = preg_replace( '/ \(NOT SENT[^)]*\)$/', '', (string) $row->details );
		$wpdb->update( $t, array( 'details' => substr( $details . ' (NOT SENT)', 0, 255 ), 'extra' => wp_json_encode( $x ) ), array( 'id' => (int) $log_id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB
	}

	private static function log_actions() {
		return array(
			'status'      => 'Status change',
			'bulk_status' => 'Bulk status change',
			'claim'       => 'Claimed',
			'takeover'    => 'Taken over',
			'release'     => 'Released',
			'email'       => 'Email sent',
			'trash'       => 'Moved to Trash',
			'restore'     => 'Restored',
			'delete'      => 'Deleted permanently',
			'note'        => 'Note added',
			'due'         => 'Due date changed',
			'email_fix'   => 'Email corrected',
			'phone_fix'   => 'Phone corrected',
			'secondary_email' => 'Secondary email',
			'info_edit'   => 'Customer note edited',
			'proof'       => 'Proof status',
			'print'       => 'Invoice printed',
			'created'     => 'Order created',
			'creator'     => 'Creator changed',
			'mail'        => 'Email',
		);
	}

	private static function status_pill( $slug ) {
		if ( '' === $slug ) {
			return '';
		}
		$name = 'trash' === $slug ? 'Trash' : ( 'draft' === $slug ? 'Draft' : wc_get_order_status_name( $slug ) );
		return '<span class="ae-oq-pill"' . self::status_style( $slug ) . '>' . esc_html( $name ) . '</span>';
	}

	private static function order_edit_link( $order_id ) {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' ) && method_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'get_order_admin_edit_url' ) ) {
			return \Automattic\WooCommerce\Utilities\OrderUtil::get_order_admin_edit_url( $order_id );
		}
		return admin_url( 'post.php?post=' . (int) $order_id . '&action=edit' );
	}

	public static function log_page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sorry, you are not allowed to view this page.' );
		}
		self::maybe_install();
		global $wpdb;
		$t       = self::log_table();
		$actions = self::log_actions();
		$per     = 50;

		// phpcs:disable WordPress.Security.NonceVerification -- read-only filters.
		$who   = isset( $_GET['who'] ) ? absint( $_GET['who'] ) : 0;
		$act   = isset( $_GET['act'] ) ? sanitize_key( wp_unslash( $_GET['act'] ) ) : '';
		$ord   = isset( $_GET['ord'] ) ? absint( $_GET['ord'] ) : 0;
		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		if ( '' !== $act && ! isset( $actions[ $act ] ) && 'statuses' !== $act ) {
			$act = '';
		}

		$where = array( '1=1' );
		$args  = array();
		if ( $who ) {
			$where[] = 'user_id = %d';
			$args[]  = $who;
		}
		if ( 'statuses' === $act ) {
			$where[] = "action IN ('status','bulk_status')";
		} elseif ( $act ) {
			$where[] = 'action = %s';
			$args[]  = $act;
		}
		if ( $ord ) {
			$where[] = 'order_id = %d';
			$args[]  = $ord;
		}
		// "All actions": leave out Email lines that belong to another line (a proof sent, a status change, a new order...),
		// since that line's eye already shows the email. Failed emails always show; Action = "Email" lists every email.
		if ( '' === $act ) {
			$where[] = "( action <> 'mail' OR details LIKE '%%(NOT SENT)%%' OR NOT EXISTS ( SELECT 1 FROM {$t} p WHERE p.order_id = {$t}.order_id AND p.id <> {$t}.id AND ("
				. " ( p.action = 'proof' AND ( p.details LIKE '%%emailed%%' OR p.details LIKE 'Customer approved%%' OR p.details LIKE 'Customer requested changes%%' )"
				. " AND p.created_gmt BETWEEN DATE_SUB( {$t}.created_gmt, INTERVAL 20 SECOND ) AND DATE_ADD( {$t}.created_gmt, INTERVAL 180 SECOND ) )"
				. " OR ( p.action IN ('status','bulk_status','email','created')"
				. " AND p.created_gmt BETWEEN DATE_SUB( {$t}.created_gmt, INTERVAL 90 SECOND ) AND DATE_ADD( {$t}.created_gmt, INTERVAL 20 SECOND ) ) ) ) )";
		}
		$w = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$count_sql = "SELECT COUNT(*) FROM {$t} WHERE {$w}";
		$total     = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) : $wpdb->get_var( $count_sql ) );
		$pages     = max( 1, (int) ceil( $total / $per ) );
		$paged     = min( $paged, $pages );
		$rows_sql  = "SELECT * FROM {$t} WHERE {$w} ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows      = $wpdb->get_results( $wpdb->prepare( $rows_sql, array_merge( $args, array( $per, ( $paged - 1 ) * $per ) ) ) );
		// "Everyone" list: staff only (older lines may carry a customer who set off an email on the website).
		$user_ids  = array_values( array_filter( array_map( 'intval', (array) $wpdb->get_col( "SELECT DISTINCT user_id FROM {$t} WHERE user_id > 0" ) ), function ( $u ) {
			return user_can( $u, self::CAP );
		} ) );
		// Email lines near the rows on this page (one query), so the eye only shows where an email really went out.
		$since   = (string) get_option( 'ae_oq_mail_since', '9999' );
		$mailmap = array();
		$oids    = array_unique( array_filter( array_map( 'intval', wp_list_pluck( (array) $rows, 'order_id' ) ) ) );
		if ( $oids ) {
			foreach ( (array) $wpdb->get_results( 'SELECT order_id, created_gmt FROM ' . $t . " WHERE action = 'mail' AND order_id IN (" . implode( ',', $oids ) . ')' ) as $m ) {
				$mailmap[ (int) $m->order_id ][] = strtotime( $m->created_gmt . ' UTC' );
			}
		}
		// phpcs:enable

		$base = admin_url( 'admin.php?page=' . self::LOG_SLUG );
		?>
		<?php self::board_css( get_current_user_id() ); // same look as the Orders board, for the order preview ?>
		<style>
			.ae-oq-muted{color:#787c82}
			.ae-oq-log-filters{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:12px 0}
			.ae-oq-log-filters input[type=text]{width:110px}
			#ae-oq-mailview.ae-oq-modal{background:rgba(0,0,0,.25)}
			#ae-oq-mailview .ae-oq-pv.is-pinned .ae-oq-pv-body{display:flex;flex-direction:column}
			#ae-oq-mailview .ae-oq-pv.is-pinned .ae-oq-mailbody{flex:1 1 auto;min-height:0;display:flex;flex-direction:column}
			#ae-oq-mailview .ae-oq-pv.is-pinned .ae-oq-mail-frame{flex:1 1 auto;height:auto;min-height:120px}
			#ae-oq-mailview .ae-oq-pv.is-pinned .ae-oq-mail-text{flex:1 1 auto;max-height:none;min-height:0}
			body.ae-oq-dragging iframe{pointer-events:none}
			.ae-oq-mailtabs{display:flex;flex-wrap:wrap;gap:6px;margin:10px 0 2px}
			.ae-oq-mailtabs button{border:1px solid #dcdcde;border-radius:4px;background:#f6f7f7;padding:4px 10px;font-size:12px;cursor:pointer}
			.ae-oq-mailtabs button.is-on{background:#2271b1;border-color:#2271b1;color:#fff}
			.ae-oq-mailmeta{display:grid;grid-template-columns:auto 1fr;gap:4px 12px;margin:12px 0 8px;font-size:13px}
			.ae-oq-mailmeta dt{font-weight:600;color:#50575e}.ae-oq-mailmeta dd{margin:0;overflow-wrap:anywhere}
			.ae-oq-mailst{display:inline-block;margin-left:6px;padding:0 8px;border-radius:999px;background:#dff3e4;color:#14582a;font-size:12px;font-weight:600}
			.ae-oq-mailst.is-bad{background:#fcf0f1;color:#8a1f1f}
			.ae-oq-mailnote{margin:6px 0;padding:8px 10px;background:#fff8e5;border-left:4px solid #dba617;font-size:13px}
			.ae-oq-mailviews{display:flex;gap:0;margin:10px 0 0}
			.ae-oq-mailviews button{border:1px solid #c3c4c7;background:#f6f7f7;padding:4px 12px;font-size:12px;cursor:pointer;margin-left:-1px}
			.ae-oq-mailviews button:first-child{border-radius:4px 0 0 4px;margin-left:0}.ae-oq-mailviews button:last-child{border-radius:0 4px 4px 0}
			.ae-oq-mailviews button.is-on{background:#2271b1;border-color:#2271b1;color:#fff;position:relative}
			.ae-oq-mailfail{color:#b32d2e}
			.ae-oq-mail-frame{width:100%;height:55vh;border:1px solid #dcdcde;border-radius:4px;background:#fff;margin-top:10px}
			.ae-oq-mail-text{margin-top:10px;padding:10px 12px;border:1px solid #dcdcde;border-radius:4px;background:#f6f7f7;white-space:pre-wrap;word-break:break-word;font-size:13px;line-height:1.5;max-height:55vh;overflow:auto}
			.ae-oq-log-count{margin-left:auto;color:#50575e}
			.ae-oq-log-table td{vertical-align:middle}
			.ae-oq-nowrap{white-space:nowrap}
			.ae-oq-pill{display:inline-block;padding:2px 8px;border-radius:4px;background:#f0f0f1;border:1px solid #dcdcde;font-size:12px;font-weight:600;white-space:nowrap}
			.ae-oq-ini{display:inline-block;min-width:22px;padding:1px 5px;border-radius:4px;font-size:11px;font-weight:700;line-height:1.6;text-align:center}
			.ae-oq-log-pager{display:flex;gap:8px;align-items:center;justify-content:flex-end;margin-top:12px}
		</style>
		<div class="wrap ae-oq-log">
			<h1 class="wp-heading-inline">History</h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>" class="page-title-action">Back to Queue</a>
			<hr class="wp-header-end">
			<p class="ae-oq-muted">Everything done from the Order Queue: status changes, claims, releases, take-overs, emails and Trash actions. Newest first.</p>

			<form method="get" class="ae-oq-log-filters">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::LOG_SLUG ); ?>">
				<select name="act">
					<option value="">All actions</option>
					<option value="statuses" <?php selected( $act, 'statuses' ); ?>>Status changes (single + bulk)</option>
					<?php foreach ( $actions as $k => $label ) : ?>
						<option value="<?php echo esc_attr( $k ); ?>" <?php selected( $act, $k ); ?>><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="who">
					<option value="0">Everyone</option>
					<?php foreach ( $user_ids as $uid ) : ?>
						<option value="<?php echo (int) $uid; ?>" <?php selected( $who, (int) $uid ); ?>><?php echo esc_html( self::user_name( (int) $uid ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<input type="text" name="ord" id="ae-oq-log-ord" inputmode="numeric" pattern="[0-9]*" autocomplete="off" placeholder="Order #" value="<?php echo $ord ? (int) $ord : ''; ?>">
				<button type="submit" class="button">Filter</button>
				<?php if ( $who || $act || $ord ) : ?>
					<a class="button-link" href="<?php echo esc_url( $base ); ?>">Clear filters</a>
				<?php endif; ?>
				<span class="ae-oq-log-count"><?php echo esc_html( number_format_i18n( $total ) ); ?> entries</span>
			</form>

			<div id="ae-oq-log-results">
			<table class="widefat striped ae-oq-log-table">
				<thead><tr><th>When</th><th>Who</th><th>Order</th><th>Action</th><th>From</th><th></th><th>To</th><th>Details</th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="8" class="ae-oq-muted" style="text-align:center;padding:24px">Nothing logged yet. Actions taken on the Queue page will show up here.</td></tr>
				<?php endif; ?>
				<?php foreach ( $rows as $r ) : ?>
					<tr>
						<td class="ae-oq-nowrap"><?php echo esc_html( get_date_from_gmt( $r->created_gmt, 'M j, Y g:i a' ) ); ?></td>
						<td class="ae-oq-nowrap"><?php echo $r->user_id ? self::initials_badge( (int) $r->user_id ) . ' ' . esc_html( self::user_name( (int) $r->user_id ) ) : '<span class="ae-oq-muted">' . ( 'created' === $r->action ? 'Customer' : 'System' ) . '</span>'; // phpcs:ignore ?></td>
						<td class="ae-oq-num ae-oq-nowrap"><?php if ( $r->order_id ) : ?><a class="ae-oq-numpv" data-id="<?php echo (int) $r->order_id; ?>" href="<?php echo esc_url( self::order_edit_link( (int) $r->order_id ) ); ?>" target="_blank" rel="noopener" title="Preview order (Ctrl/Cmd-click opens the order)"><strong>#<?php echo (int) $r->order_id; ?></strong></a> <button type="button" class="ae-oq-eye" data-id="<?php echo (int) $r->order_id; ?>" title="Preview order"><span class="dashicons dashicons-visibility"></span></button><?php endif; ?></td>
						<td class="ae-oq-nowrap"><?php echo esc_html( isset( $actions[ $r->action ] ) ? $actions[ $r->action ] : $r->action ); ?></td>
						<td><?php echo self::status_pill( $r->from_status ); // phpcs:ignore ?></td>
						<td class="ae-oq-muted"><?php echo ( $r->from_status || $r->to_status ) ? '&rarr;' : ''; ?></td>
						<td><?php echo self::status_pill( $r->to_status ); // phpcs:ignore ?></td>
						<td<?php echo 'mail' === $r->action && false !== strpos( (string) $r->details, '(NOT SENT)' ) ? ' class="ae-oq-mailfail"' : ''; ?>><?php
							echo esc_html( $r->details );
							if ( self::log_has_mail( $r, $mailmap, $since ) ) {
								echo ' <button type="button" class="ae-oq-eye" data-log="' . (int) $r->id . '" data-order="' . (int) $r->order_id . '" title="' . ( 'mail' === $r->action ? 'See this email' : 'See the email that was sent' ) . '"><span class="dashicons dashicons-visibility"></span></button>';
							}
						?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $pages > 1 ) : ?>
				<div class="ae-oq-log-pager">
					<?php
					$q = array_filter( array( 'who' => $who, 'act' => $act, 'ord' => $ord ) );
					if ( $paged > 1 ) {
						echo '<a class="button" href="' . esc_url( add_query_arg( array_merge( $q, array( 'paged' => $paged - 1 ) ), $base ) ) . '">&lsaquo; Newer</a> ';
					}
					echo '<span>Page ' . (int) $paged . ' of ' . (int) $pages . '</span>';
					if ( $paged < $pages ) {
						echo ' <a class="button" href="' . esc_url( add_query_arg( array_merge( $q, array( 'paged' => $paged + 1 ) ), $base ) ) . '">Older &rsaquo;</a>';
					}
					?>
				</div>
			<?php endif; ?>
			</div>
			<div id="ae-oq-toast" class="ae-oq-toast" hidden></div>
		</div>
		<script>
		(function () {
			var AJAX = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, NONCE = <?php echo wp_json_encode( wp_create_nonce( 'ae_oq_log_mail' ) ); ?>;
			var form = document.querySelector('.ae-oq-log-filters'), ord = document.getElementById('ae-oq-log-ord');

			/* Order # filters as you type (digits only), without reloading the page. */
			var timer = null, seq = 0;
			function load() {
				var qs = new URLSearchParams(new FormData(form)); qs.delete('paged');
				if (!(qs.get('ord') || '')) qs.delete('ord');
				var url = location.pathname + '?' + qs.toString();
				var mine = ++seq;
				fetch(url, {credentials: 'same-origin'}).then(function (r) { return r.text(); }).then(function (html) {
					if (mine !== seq) return;
					var doc = new DOMParser().parseFromString(html, 'text/html');
					var nr = doc.getElementById('ae-oq-log-results'), cur = document.getElementById('ae-oq-log-results');
					if (nr && cur) cur.innerHTML = nr.innerHTML;
					var nc = doc.querySelector('.ae-oq-log-count'), cc = document.querySelector('.ae-oq-log-count');
					if (nc && cc) cc.textContent = nc.textContent;
					if (history.replaceState) history.replaceState(null, '', url);
				}).catch(function () {});
			}
			if (ord) ord.addEventListener('input', function () {
				var d = ord.value.replace(/\D+/g, ''); if (d !== ord.value) ord.value = d;
				clearTimeout(timer); timer = setTimeout(load, 200);
			});

			/* Eye button: show the email that went out with a status change. */
			function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
			function openMail(logId, orderId) {
				var old = document.getElementById('ae-oq-mailview'); if (old) old.remove();
				var ov = document.createElement('div'); ov.id = 'ae-oq-mailview'; ov.className = 'ae-oq-modal';
				ov.innerHTML = '<div class="ae-oq-pv" role="dialog" aria-modal="true"><div class="ae-oq-pv-loading">Loading\u2026</div></div>';
				document.body.appendChild(ov);
				var box = ov.querySelector('.ae-oq-pv');
				function close() { ov.remove(); document.removeEventListener('keydown', onKey, true); document.removeEventListener('mousemove', onMove); document.removeEventListener('mouseup', onUp); document.body.classList.remove('ae-oq-dragging'); }
				function onKey(e) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } }
				document.addEventListener('keydown', onKey, true);
				ov.addEventListener('click', function (e) { if (e.target.closest('.ae-oq-pv-close')) close(); });
				/* Move (title bar) and resize (bottom-right corner), like the order preview. Nothing is remembered. */
				var drag = null, pinned = false, wide = !window.matchMedia || window.matchMedia('(min-width: 783px)').matches;
				function pin() {
					if (pinned) return;
					var r = box.getBoundingClientRect();
					box.style.position = 'fixed'; box.style.margin = '0';
					box.style.left = r.left + 'px'; box.style.top = r.top + 'px';
					box.style.width = r.width + 'px'; box.style.height = r.height + 'px';
					box.style.maxWidth = 'none'; box.style.maxHeight = 'none';
					box.classList.add('is-pinned'); // the email then fills whatever size the window is given
					var fr = box.querySelector('.ae-oq-mail-frame'); if (fr) fr.style.height = '';
					pinned = true;
				}
				function onMove(e) {
					if (!drag) return;
					var w = box.offsetWidth;
					box.style.left = Math.max(80 - w, Math.min(e.clientX - drag.dx, window.innerWidth - 80)) + 'px';
					box.style.top = Math.max(0, Math.min(e.clientY - drag.dy, window.innerHeight - 40)) + 'px';
				}
				function onUp() { if (drag) { drag = null; document.body.classList.remove('ae-oq-dragging'); } }
				if (wide) {
					box.classList.add('is-movable');
					box.addEventListener('mousedown', function (e) {
						if (e.button !== 0) return;
						var r = box.getBoundingClientRect();
						if (e.clientX > r.right - 18 && e.clientY > r.bottom - 18) { pin(); return; }
						if (!e.target.closest('.ae-oq-pv-head') || e.target.closest('button, a, input, select, textarea')) return;
						pin(); r = box.getBoundingClientRect();
						drag = {dx: e.clientX - r.left, dy: e.clientY - r.top};
						document.body.classList.add('ae-oq-dragging');
						e.preventDefault();
					});
					document.addEventListener('mousemove', onMove);
					document.addEventListener('mouseup', onUp);
				}
				function head(sub, title) {
					return '<div class="ae-oq-pv-head"><h2><span class="ae-oq-pv-kicker">' + esc(sub) + '</span>' + esc(title) + '</h2><button type="button" class="ae-oq-pv-close" aria-label="Close">\u00d7</button></div>';
				}
				var note = '';
				function show(mails, i, view) {
					var m = mails[i], tabs = '';
					view = view || 'email';
					if (mails.length > 1) {
						tabs = '<div class="ae-oq-mailtabs">' + mails.map(function (x, k) { return '<button type="button" data-i="' + k + '" class="' + (k === i ? 'is-on' : '') + '">' + esc(x.subject || '(no subject)') + '</button>'; }).join('') + '</div>';
					}
					var meta = '<dl class="ae-oq-mailmeta">'
						+ '<dt>To</dt><dd>' + esc(m.to || '—') + '</dd>'
						+ (m.extra || []).map(function (x) { var k = x.indexOf(':'); return '<dt>' + esc(x.slice(0, k)) + '</dt><dd>' + esc(x.slice(k + 1).trim()) + '</dd>'; }).join('')
						+ '<dt>Sent</dt><dd>' + esc(m.when) + ' ' + (m.error ? '<span class="ae-oq-mailst is-bad">Not sent: ' + esc(m.error) + '</span>' : '<span class="ae-oq-mailst">Sent</span>') + '</dd>'
						+ (m.type ? '<dt>Email</dt><dd>' + esc(m.type) + '</dd>' : '')
						+ ((m.files || []).length ? '<dt>Attached</dt><dd>' + m.files.map(esc).join(', ') + '</dd>' : '')
						+ '</dl>';
					var views = m.body != null ? '<div class="ae-oq-mailviews">' + [['email', 'Email'], ['text', 'Plain text'], ['headers', 'Headers']].map(function (v) { return '<button type="button" data-v="' + v[0] + '" class="' + (v[0] === view ? 'is-on' : '') + '">' + v[1] + '</button>'; }).join('') + '</div>' : '';
					box.innerHTML = head('Email for Order #' + orderId, m.subject || '(no subject)') +
						'<div class="ae-oq-pv-body">' + tabs + meta + (note ? '<p class="ae-oq-mailnote"></p>' : '') + views + '<div class="ae-oq-mailbody"></div></div>';
					if (note) box.querySelector('.ae-oq-mailnote').textContent = note;
					var hold = box.querySelector('.ae-oq-mailbody');
					if (m.body == null) {
						// nothing more to show
					} else if (view === 'email' && m.html) {
						var f = document.createElement('iframe'); f.className = 'ae-oq-mail-frame';
						// No scripts can run inside; same-origin only so the frame can be sized to the email.
						f.setAttribute('sandbox', 'allow-same-origin allow-popups allow-popups-to-escape-sandbox');
						f.srcdoc = '<base target="_blank">' + m.body;
						f.addEventListener('load', function () {
							try { var h = f.contentDocument.documentElement.scrollHeight; if (h && !box.classList.contains('is-pinned')) f.style.height = Math.min(Math.max(h + 4, 200), 4000) + 'px'; } catch (x) {}
						});
						hold.appendChild(f);
					} else {
						var t = document.createElement('div'); t.className = 'ae-oq-mail-text';
						if (view === 'headers') t.textContent = m.headers || '(no extra headers)';
						else if (m.html) { var d = new DOMParser().parseFromString(m.body.replace(/<br\s*\/?>/gi, '\n').replace(/<\/(p|div|tr|li|h[1-6]|table|blockquote)>/gi, '$&\n'), 'text/html'); d.querySelectorAll('style,script,head,title').forEach(function (n) { n.remove(); }); t.textContent = (d.body ? d.body.textContent : '').replace(/[ \t]+\n/g, '\n').replace(/\n[ \t]+/g, '\n').replace(/\n{3,}/g, '\n\n').trim(); }
						else t.textContent = m.body;
						hold.appendChild(t);
					}
					box.querySelectorAll('.ae-oq-mailtabs button').forEach(function (b) { b.addEventListener('click', function () { show(mails, +b.dataset.i, view); }); });
					box.querySelectorAll('.ae-oq-mailviews button').forEach(function (b) { b.addEventListener('click', function () { show(mails, i, b.dataset.v); }); });
				}
				var fd = new FormData(); fd.append('action', 'ae_oq_log_mail'); fd.append('nonce', NONCE); fd.append('log_id', logId);
				fetch(AJAX, {method: 'POST', body: fd, credentials: 'same-origin'}).then(function (r) { return r.json(); }).then(function (res) {
					if (!document.body.contains(ov)) return;
					if (res && res.success && res.data.mails && res.data.mails.length) { note = res.data.note || ''; show(res.data.mails, 0); return; }
					var msg = (res && res.data && res.data.message) || 'No email found for this change.';
					box.innerHTML = head('Email for Order #' + orderId, 'No email found') + '<div class="ae-oq-pv-body"><p style="margin-top:12px"></p></div>';
					box.querySelector('.ae-oq-pv-body p').textContent = msg;
				}).catch(function () { box.innerHTML = head('Email for Order #' + orderId, 'Could not load') + '<div class="ae-oq-pv-body"><p style="margin-top:12px">Could not reach the server.</p></div>'; });
			}
			document.addEventListener('click', function (e) {
				var b = e.target.closest('.ae-oq-eye[data-log]'); if (!b) return;
				e.preventDefault(); openMail(b.dataset.log, b.dataset.order);
			});
		})();

		/* Order # opens the same order preview as the Orders board (Ctrl/Cmd/Shift-click still opens the order itself). */
		(function () {
			var CFG = <?php echo wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'ae_oq' ), 'mode' => self::view_args()['mode'], 'pv' => self::VERSION ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
			var view = {mode: CFG.mode};
			var toastEl = document.getElementById('ae-oq-toast'), toastTimer = null;
			function toast(msg) { toastEl.textContent = msg; toastEl.hidden = false; clearTimeout(toastTimer); toastTimer = setTimeout(function () { toastEl.hidden = true; }, 3500); }
			function closePop() {}
			function refresh() {}
			function post(action, extra) {
				var body = new URLSearchParams(Object.assign({action: action, nonce: CFG.nonce, mode: view.mode}, extra || {}));
				return fetch(CFG.ajax, {method: 'POST', credentials: 'same-origin', body: body}).then(function (r) {
					if (r.status === 400 || r.status === 403) { toast('Your session has expired. Reload the page.'); throw new Error('expired'); }
					return r.json();
				});
			}
			var AEPV = window.AEOQPreview({CFG: CFG, toast: toast, post: post, refresh: refresh, closePop: closePop}); // assets/preview.js
			var openPreview = AEPV.openPreview, staleCheck = AEPV.staleCheck;

			document.addEventListener('click', function (e) {
				var eye = e.target.closest('.ae-oq-eye[data-id]');
				if (eye) { e.preventDefault(); openPreview(eye.dataset.id); return; }
				var a = e.target.closest('.ae-oq-numpv'); if (!a) return;
				if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) return;
				e.preventDefault(); openPreview(a.dataset.id);
			});
		})();
		</script>
		<?php
	}

	/** WP Mail Logging's table, or '' when that plugin isn't installed. */
	private static function wpml_table() {
		global $wpdb;
		$mt = $wpdb->prefix . 'wpml_mails';
		return $mt === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $mt ) ) ) ? $mt : ''; // phpcs:ignore WordPress.DB
	}

	/** Time window (site time, for WP Mail Logging) around a GMT time. */
	private static function local_window( $gmt, $before, $after ) {
		$local = new DateTimeImmutable( get_date_from_gmt( $gmt, 'Y-m-d H:i:s' ), wp_timezone() );
		return array( $local->modify( $before )->format( 'Y-m-d H:i:s' ), $local->modify( $after )->format( 'Y-m-d H:i:s' ) );
	}

	/** The Log's "Email" lines that go with a change (same order, sent around the same time). */
	private static function mail_rows_for( $r ) {
		global $wpdb;
		if ( 'mail' === $r->action ) {
			return array( $r );
		}
		$t     = self::log_table();
		$proof = self::proof_mail_entry( $r ); // proof emails go out just before their own log line
		$base  = new DateTimeImmutable( $r->created_gmt, new DateTimeZone( 'UTC' ) );
		$from  = $base->modify( $proof ? '-3 minutes' : '-20 seconds' )->format( 'Y-m-d H:i:s' );
		$to    = $base->modify( $proof ? '+20 seconds' : '+90 seconds' )->format( 'Y-m-d H:i:s' );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE action = 'mail' AND order_id = %d AND created_gmt BETWEEN %s AND %s ORDER BY id ASC LIMIT 20", (int) $r->order_id, $from, $to ) ); // phpcs:ignore WordPress.DB
	}

	/** One logged email, with its content from WP Mail Logging when it still has it. */
	private static function mail_view( $r, $mt ) {
		global $wpdb;
		$x    = json_decode( (string) $r->extra, true );
		$x    = is_array( $x ) ? $x : array();
		$out  = array(
			'when'    => get_date_from_gmt( $r->created_gmt, 'M j, Y g:i:s a' ),
			'to'      => (string) ( $x['to'] ?? '' ),
			'subject' => (string) ( $x['subject'] ?? $r->details ),
			'type'    => (string) ( $x['type'] ?? '' ),
			'error'   => false === ( $x['ok'] ?? true ) ? ( '' !== (string) ( $x['error'] ?? '' ) ? (string) $x['error'] : 'WordPress could not send it' ) : '',
			'body'    => null,
		);
		if ( $mt ) {
			list( $a, $b ) = self::local_window( $r->created_gmt, '-30 seconds', '+3 minutes' );
			$found = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$mt} WHERE timestamp BETWEEN %s AND %s AND subject = %s ORDER BY mail_id ASC LIMIT 20", $a, $b, $out['subject'] ) ); // phpcs:ignore WordPress.DB
			$best  = null;
			foreach ( (array) $found as $m ) {
				if ( ! $best || ( '' !== $out['to'] && self::mail_text( $m->receiver ) === $out['to'] ) ) {
					$best = $m;
					if ( '' !== $out['to'] && self::mail_text( $m->receiver ) === $out['to'] ) {
						break;
					}
				}
			}
			if ( $best ) {
				$out = array_merge( $out, self::mail_parts( $best ) );
			}
		}
		return $out;
	}

	/** Content of a WP Mail Logging entry, ready for the pop-up. */
	private static function mail_parts( $m ) {
		$body    = self::mail_text( $m->message );
		$headers = self::mail_text( $m->headers );
		$html    = (bool) stristr( str_replace( ' ', '', $headers ), 'Content-Type:text/html' ) || (bool) preg_match( '/<(html|body|table|div|p|br)\b/i', $body );
		$cc      = array();
		foreach ( preg_split( '/\r\n|\n|,(?=\s*(?:cc|bcc|reply-to|from|content-type)\s*:)/i', $headers ) as $h ) {
			if ( preg_match( '/^\s*(cc|bcc|reply-to)\s*:\s*(.+)$/i', $h, $mm ) ) {
				$cc[] = ucfirst( strtolower( $mm[1] ) ) . ': ' . trim( $mm[2] );
			}
		}
		$att = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', self::mail_text( isset( $m->attachments ) ? $m->attachments : '' ) ) ) ) as $f ) {
			$att[] = wp_basename( $f );
		}
		$err = self::mail_text( $m->error );
		return array_filter(
			array(
				'when'    => mysql2date( 'M j, Y g:i:s a', $m->timestamp ),
				'to'      => self::mail_text( $m->receiver ),
				'subject' => self::mail_text( $m->subject ),
				'extra'   => $cc,
				'files'   => $att,
				'headers' => $headers,
				'html'    => $html,
				'body'    => $body,
				'error'   => $err,
			),
			function ( $v ) {
				return null !== $v && '' !== $v && array() !== $v;
			}
		);
	}

	/**
	 * Eye button on the History page. An "Email" line shows exactly that email; a status change, proof or other change shows
	 * the email(s) logged with it. Content comes from WP Mail Logging. Entries from before email lines were logged
	 * (ae_oq_mail_since) fall back to searching WP Mail Logging by time and order number.
	 */
	public static function ajax_log_mail() {
		check_ajax_referer( 'ae_oq_log_mail', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
		}
		global $wpdb;
		$lt  = self::log_table();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$lt} WHERE id = %d", isset( $_POST['log_id'] ) ? absint( $_POST['log_id'] ) : 0 ) ); // phpcs:ignore WordPress.DB
		if ( ! $row || ! $row->order_id ) {
			wp_send_json_error( array( 'message' => 'That log entry was not found.' ) );
		}
		$mt    = self::wpml_table();
		$lines = self::mail_rows_for( $row );
		if ( $lines ) {
			$out = array();
			foreach ( $lines as $l ) {
				$out[] = self::mail_view( $l, $mt );
			}
			$note = $mt ? '' : 'WP Mail Logging is not active, so only who it went to and the subject are known.';
			foreach ( $out as $o ) {
				if ( null === $o['body'] && $mt ) {
					$note = 'WP Mail Logging no longer has the content of this email (it may have been cleared), so only who it went to and the subject are shown.';
				}
			}
			wp_send_json_success( array( 'mails' => $out, 'note' => $note ) );
		}
		if ( 'mail' !== $row->action && $row->created_gmt >= (string) get_option( 'ae_oq_mail_since', '9999' ) ) {
			wp_send_json_error( array( 'message' => 'No email went out with this change.' ) );
		}
		// Older entries: search WP Mail Logging by time and order number.
		if ( ! $mt ) {
			wp_send_json_error( array( 'message' => 'The WP Mail Logging plugin is not active, so sent emails are not available.' ) );
		}
		list( $from, $to ) = self::local_window( $row->created_gmt, self::proof_mail_entry( $row ) ? '-2 minutes' : '-15 seconds', '+1 minute' );
		$mails = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$mt} WHERE timestamp BETWEEN %s AND %s ORDER BY mail_id ASC LIMIT 300", $from, $to ) ); // phpcs:ignore WordPress.DB
		$nums  = array( (string) (int) $row->order_id );
		$order = wc_get_order( (int) $row->order_id );
		if ( $order ) {
			$nums[] = (string) $order->get_order_number();
		}
		// Matches how the site's emails refer to the order: "Invoice: 62418", "Invoice #62489", "Order: 62489", "Order #62489", "#62489".
		$re  = '/(?:#|\b(?:order|invoice)\b\s*(?:number|no\.?)?\s*[:#]?\s*#?)\s*(?:' . implode( '|', array_map( 'preg_quote', array_unique( $nums ) ) ) . ')(?![0-9])/i';
		$out = array();
		foreach ( (array) $mails as $m ) {
			$subject = self::mail_text( $m->subject );
			if ( false !== stripos( $subject, 'NEW ONLINE ORDER SUBMITTED' ) ) {
				continue; // the shop's own new-order notice; only customer emails are shown
			}
			$body = self::mail_text( $m->message );
			if ( ! preg_match( $re, $subject . ' ' . html_entity_decode( wp_strip_all_tags( $body ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) {
				continue;
			}
			$out[] = self::mail_parts( $m );
		}
		if ( ! $out ) {
			wp_send_json_error( array( 'message' => 'No email was found in the WP Mail Logging list for this change. That status may not send one, or the email has been cleared from WP Mail Logging.' ) );
		}
		wp_send_json_success( array( 'mails' => $out, 'note' => '' ) );
	}

	/** WP Mail Logging can store a value serialized (or as a list); return it as plain text. */
	private static function mail_text( $v ) {
		if ( is_string( $v ) && is_serialized( $v ) ) {
			$v = @unserialize( $v, array( 'allowed_classes' => false ) ); // phpcs:ignore
		}
		if ( is_array( $v ) ) {
			$v = implode( ', ', array_map( 'strval', array_filter( $v, 'is_scalar' ) ) );
		}
		return is_scalar( $v ) ? (string) $v : '';
	}

	/**
	 * Whether a Log row gets the email eye: every "Email" line; changes that can send one (status, emails, new orders,
	 * proof emails) only when an Email line was logged with them - or, for entries from before Email lines existed,
	 * always (the pop-up then searches WP Mail Logging).
	 */
	private static function log_has_mail( $r, array $mailmap, $since ) {
		if ( ! $r->order_id ) {
			return false;
		}
		if ( 'mail' === $r->action ) {
			return true;
		}
		$proof = self::proof_mail_entry( $r );
		if ( ! $proof && ! in_array( $r->action, array( 'status', 'bulk_status', 'email', 'created' ), true ) ) {
			return false;
		}
		if ( $r->created_gmt < $since ) {
			return true;
		}
		$at = strtotime( $r->created_gmt . ' UTC' );
		foreach ( isset( $mailmap[ (int) $r->order_id ] ) ? $mailmap[ (int) $r->order_id ] : array() as $m ) {
			$d = $m - $at;
			if ( $proof ? ( $d >= -180 && $d <= 20 ) : ( $d >= -20 && $d <= 90 ) ) {
				return true;
			}
		}
		return false;
	}

	/** Log lines for proof emails: the link emailed to the customer, or the email to staff when a customer answered. */
	private static function proof_mail_entry( $r ) {
		return 'proof' === $r->action && preg_match( '/\bemailed\b|^Customer (approved|requested changes)/', (string) $r->details );
	}
}
