<?php
/**
 * Item Request: a shared "shopping list" of parts and materials the shop needs to order.
 *
 * List view: open requests (urgent first, then oldest first). Check one off when it has been
 * ordered, or remove it if it is no longer needed. History view: everything that was ordered or
 * removed, newest first, with "Put back on list".
 */

defined( 'ABSPATH' ) || exit;

class AE_OQ_Requests {

	const SLUG   = 'ae-order-queue-requests';
	const CAP    = 'edit_shop_orders';
	const DB_VER = '1';
	const NONCE  = 'ae_oq_req';
	const PER    = 50;

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
		foreach ( array( 'list', 'add', 'set', 'edit', 'delete' ) as $a ) {
			add_action( 'wp_ajax_ae_oq_req_' . $a, array( __CLASS__, 'ajax_' . $a ) );
			if ( 'list' !== $a ) { // anything that changes the list: open Item Request pages see it without asking WordPress
				add_action( 'wp_ajax_ae_oq_req_' . $a, function () {
					AE_OQ_Signal::touch_later( 'requests' );
				}, 1 );
			}
		}
		add_action( 'init', array( __CLASS__, 'schedule_cutoff' ) );
		add_action( self::CUTOFF_HOOK, array( __CLASS__, 'send_cutoff' ) );
		add_action( 'wp_ajax_ae_oq_req_test', array( __CLASS__, 'ajax_test' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Daily cutoff reminder (weekdays, site time)
	 * ------------------------------------------------------------------ */

	const CUTOFF_HOOK = 'ae_oq_req_cutoff';
	const CUTOFF_TEXT = '3:30 PM'; // shown on the page
	const NOTIFY_AT   = '15:45';    // when the reminder goes out

	/** Next weekday at NOTIFY_AT, in the site's timezone (always in the future). */
	private static function next_notify_ts() {
		$tz  = wp_timezone();
		$now = new DateTimeImmutable( 'now', $tz );
		$t   = new DateTimeImmutable( 'today ' . self::NOTIFY_AT, $tz );
		while ( $t <= $now || (int) $t->format( 'N' ) > 5 ) {
			$t = $t->modify( '+1 day' )->setTime( (int) substr( self::NOTIFY_AT, 0, 2 ), (int) substr( self::NOTIFY_AT, 3, 2 ) );
		}
		return $t->getTimestamp();
	}

	/** Make sure the next reminder is queued (WP-Cron; re-queued after each run, so it follows daylight saving). */
	public static function schedule_cutoff() {
		if ( ! wp_next_scheduled( self::CUTOFF_HOOK ) ) {
			wp_schedule_single_event( self::next_notify_ts(), self::CUTOFF_HOOK );
		}
	}

	public static function send_cutoff() {
		// Queue tomorrow's first, so a problem below never stops the daily reminder.
		if ( ! wp_next_scheduled( self::CUTOFF_HOOK ) ) {
			wp_schedule_single_event( self::next_notify_ts(), self::CUTOFF_HOOK );
		}
		$tz  = wp_timezone();
		$now = new DateTimeImmutable( 'now', $tz );
		$due = new DateTimeImmutable( 'today ' . self::NOTIFY_AT, $tz );
		if ( (int) $now->format( 'N' ) > 5 || $now->getTimestamp() - $due->getTimestamp() > 2 * HOUR_IN_SECONDS ) {
			return; // weekend, or WP-Cron ran far too late to be useful
		}
		$to = sanitize_email( (string) AE_Order_Queue::get_setting( 'req_notify_email' ) );
		if ( '' === $to || ! is_email( $to ) ) {
			return;
		}
		global $wpdb;
		self::maybe_install();
		$t    = self::table();
		$rows = $wpdb->get_results( "SELECT * FROM {$t} WHERE status = 'open' ORDER BY urgent DESC, id ASC" ); // phpcs:ignore WordPress.DB
		if ( ! $rows ) {
			return;
		}
		$m = self::cutoff_message( $rows );
		wp_mail( $to, $m['subject'], $m['body'] );
	}

	/** Subject + plain-text body for the reminder, from the open item rows. */
	private static function cutoff_message( $rows ) {
		$n    = count( $rows );
		$body = 'The daily ordering cutoff time has passed and ' . ( 1 === $n ? 'this item is' : 'these ' . $n . ' items are' ) . " still on the Item Request list:\n\n";
		foreach ( $rows as $r ) {
			$body .= '- ' . ( $r->urgent ? '[URGENT] ' : '' ) . wp_strip_all_tags( $r->item )
				. ( '' !== $r->qty ? ' x ' . $r->qty : '' )
				. ( '' !== $r->order_ref ? ' (for ' . $r->order_ref . ')' : '' )
				. ( '' !== trim( $r->note ) ? ' - ' . trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $r->note ) ) ) : '' )
				. "\n";
		}
		$body .= "\nOpen the list: " . admin_url( 'admin.php?page=' . self::SLUG ) . "\n";
		return array(
			'subject' => 'A&E Trophy: ' . $n . ( 1 === $n ? ' item' : ' items' ) . ' still on the order list',
			'body'    => $body,
		);
	}

	/** Settings > Item Request reminder > Test: sends the reminder now to the address typed in the field. */
	public static function ajax_test() {
		check_ajax_referer( 'ae_oq_req_test', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
		}
		$to = isset( $_POST['to'] ) ? sanitize_email( trim( wp_unslash( (string) $_POST['to'] ) ) ) : '';
		if ( '' === $to || ! is_email( $to ) ) {
			wp_send_json_error( array( 'message' => 'That email address is not valid.' ) );
		}
		global $wpdb;
		self::maybe_install();
		$t    = self::table();
		$rows = $wpdb->get_results( "SELECT * FROM {$t} WHERE status = 'open' ORDER BY urgent DESC, id ASC" ); // phpcs:ignore WordPress.DB
		if ( $rows ) {
			$m = self::cutoff_message( $rows );
			$m['subject'] = '[TEST] ' . $m['subject'];
			$m['body']    = "(This is a test of the daily reminder. Sent now, using what is on the list right now.)\n\n" . $m['body'];
		} else {
			$m = array(
				'subject' => '[TEST] A&E Trophy: order list reminder',
				'body'    => "This is a test of the daily Item Request reminder.\n\nNothing is outstanding on the list right now, so on a real weekday at 3:45 PM no email would be sent. When items are still open then, they will be listed here.\n",
			);
		}
		$ok = wp_mail( $to, $m['subject'], $m['body'] );
		if ( $ok ) {
			wp_send_json_success( array( 'message' => 'Test sent to ' . $to . '.' ) );
		}
		wp_send_json_error( array( 'message' => 'WordPress could not send the email. Check your mail (SMTP) settings.' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Storage
	 * ------------------------------------------------------------------ */

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'ae_oq_requests';
	}

	public static function maybe_install() {
		if ( get_option( 'ae_oq_req_db_ver' ) === self::DB_VER ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = self::table();
		dbDelta(
			"CREATE TABLE {$t} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			item varchar(191) NOT NULL DEFAULT '',
			qty varchar(40) NOT NULL DEFAULT '',
			order_ref varchar(40) NOT NULL DEFAULT '',
			note text NOT NULL,
			urgent tinyint(1) NOT NULL DEFAULT 0,
			status varchar(10) NOT NULL DEFAULT 'open',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_gmt datetime NOT NULL,
			done_by bigint(20) unsigned NOT NULL DEFAULT 0,
			done_gmt datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY done_gmt (done_gmt)
			) " . $wpdb->get_charset_collate() . ';'
		);
		update_option( 'ae_oq_req_db_ver', self::DB_VER, false );
	}

	private static function get( $id ) {
		global $wpdb;
		$t = self::table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB
	}

	/* ------------------------------------------------------------------ *
	 * Small helpers (people badges, dates)
	 * ------------------------------------------------------------------ */

	private static function user_name( $uid ) {
		$u = $uid ? get_userdata( $uid ) : false;
		return $u ? $u->display_name : 'Unknown';
	}

	private static function badge( $uid ) {
		if ( ! $uid ) {
			return '';
		}
		$palette = array( '#e6194b', '#3cb44b', '#4363d8', '#f58231', '#911eb4', '#0fa3b1', '#f032e6', '#9a6324', '#469990', '#808000' );
		$c       = sanitize_hex_color( (string) get_user_meta( $uid, 'ae_oq_color', true ) );
		$c       = $c ? $c : $palette[ $uid % count( $palette ) ];
		$hex     = ltrim( $c, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$lum  = ( hexdec( substr( $hex, 0, 2 ) ) * 299 + hexdec( substr( $hex, 2, 2 ) ) * 587 + hexdec( substr( $hex, 4, 2 ) ) * 114 ) / 1000;
		$name = preg_replace( '/@.*/', '', self::user_name( $uid ) );
		$w    = preg_split( '/[\s._-]+/', trim( $name ), -1, PREG_SPLIT_NO_EMPTY );
		$ini  = ! $w ? '?' : ( 1 === count( $w ) ? mb_substr( $w[0], 0, 2 ) : mb_substr( $w[0], 0, 1 ) . mb_substr( end( $w ), 0, 1 ) );
		return sprintf(
			'<span class="ae-rq-ini" style="background:%s;color:%s" title="%s">%s</span>',
			esc_attr( $c ),
			$lum > 150 ? '#1d2327' : '#fff',
			esc_attr( self::user_name( $uid ) ),
			esc_html( strtoupper( $ini ) )
		);
	}

	private static function ago( $gmt ) {
		if ( ! $gmt ) {
			return '';
		}
		$ts   = strtotime( $gmt . ' UTC' );
		$full = get_date_from_gmt( $gmt, 'M j, Y g:i a' );
		$diff = time() - $ts;
		if ( $diff < 60 ) {
			$txt = 'just now';
		} elseif ( $diff < DAY_IN_SECONDS ) {
			$txt = human_time_diff( $ts ) . ' ago';
		} else {
			$txt = get_date_from_gmt( $gmt, 'M j' ) . ( gmdate( 'Y', $ts ) !== gmdate( 'Y' ) ? get_date_from_gmt( $gmt, ', Y' ) : '' );
		}
		return '<span title="' . esc_attr( $full ) . '">' . esc_html( $txt ) . '</span>';
	}

	/** "62359" -> link to that order (if it exists); anything else is shown as text. */
	private static function order_ref_html( $ref ) {
		$ref = trim( (string) $ref );
		if ( '' === $ref ) {
			return '';
		}
		$num = ltrim( $ref, '#' );
		if ( ctype_digit( $num ) && function_exists( 'wc_get_order' ) ) {
			$o = wc_get_order( (int) $num );
			if ( $o ) {
				$url = class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' ) && method_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil', 'get_order_admin_edit_url' )
					? \Automattic\WooCommerce\Utilities\OrderUtil::get_order_admin_edit_url( (int) $num )
					: admin_url( 'post.php?post=' . (int) $num . '&action=edit' );
				$who = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
				if ( '' === $who ) {
					$who = $o->get_billing_company();
				}
				return '<a class="ae-rq-order" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" title="' . esc_attr( $who ) . '">#' . esc_html( $num ) . '</a>';
			}
		}
		return '<span class="ae-rq-order is-text">' . esc_html( $ref ) . '</span>';
	}

	/* ------------------------------------------------------------------ *
	 * Rendering
	 * ------------------------------------------------------------------ */

	public static function open_count() {
		global $wpdb;
		self::maybe_install();
		$t = self::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE status = 'open'" ); // phpcs:ignore WordPress.DB
	}

	private static function list_html() {
		global $wpdb;
		$t    = self::table();
		$rows = $wpdb->get_results( "SELECT * FROM {$t} WHERE status = 'open' ORDER BY urgent DESC, id ASC" ); // phpcs:ignore WordPress.DB
		if ( ! $rows ) {
			return '<div class="ae-rq-empty"><span class="dashicons dashicons-yes-alt"></span><p>Nothing on the list. Add an item above when something needs to be ordered.</p></div>';
		}
		$h = '<ul class="ae-rq-list">';
		foreach ( $rows as $r ) {
			$h .= '<li class="ae-rq-row' . ( $r->urgent ? ' is-urgent' : '' ) . '" data-id="' . (int) $r->id . '"'
				. ' data-item="' . esc_attr( $r->item ) . '" data-qty="' . esc_attr( $r->qty ) . '" data-order="' . esc_attr( $r->order_ref ) . '"'
				. ' data-note="' . esc_attr( $r->note ) . '" data-urgent="' . (int) $r->urgent . '">'
				. '<button type="button" class="ae-rq-check" title="Mark as ordered" aria-label="Mark ' . esc_attr( $r->item ) . ' as ordered"><span class="dashicons dashicons-yes"></span></button>'
				. '<div class="ae-rq-main">'
				. '<div class="ae-rq-line1">'
				. ( $r->urgent ? '<span class="ae-rq-tag">Urgent</span>' : '' )
				. '<span class="ae-rq-item">' . esc_html( $r->item ) . '</span>'
				. ( '' !== $r->qty ? '<span class="ae-rq-qty">&times; ' . esc_html( $r->qty ) . '</span>' : '' )
				. ( '' !== $r->order_ref ? '<span class="ae-rq-for">for ' . self::order_ref_html( $r->order_ref ) . '</span>' : '' )
				. '</div>'
				. ( '' !== trim( $r->note ) ? '<div class="ae-rq-note">' . nl2br( esc_html( $r->note ) ) . '</div>' : '' )
				. '<div class="ae-rq-meta">' . self::badge( (int) $r->created_by ) . ' ' . esc_html( self::user_name( (int) $r->created_by ) ) . ' &middot; ' . self::ago( $r->created_gmt ) . '</div>'
				. '</div>'
				. '<div class="ae-rq-acts">'
				. '<button type="button" class="ae-rq-edit" title="Edit"><span class="dashicons dashicons-edit"></span></button>'
				. '<button type="button" class="ae-rq-remove" title="Remove (not ordered)"><span class="dashicons dashicons-no-alt"></span></button>'
				. '</div>'
				. '</li>';
		}
		return $h . '</ul>';
	}

	private static function history_html( $q, $paged ) {
		global $wpdb;
		$t     = self::table();
		$where = "status IN ('ordered','removed')";
		$args  = array();
		if ( '' !== $q ) {
			$like    = '%' . $wpdb->esc_like( $q ) . '%';
			$where  .= ' AND (item LIKE %s OR note LIKE %s OR order_ref LIKE %s)';
			$args    = array( $like, $like, $like );
		}
		// phpcs:disable WordPress.DB
		$total = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE {$where}", $args ) ) : $wpdb->get_var( "SELECT COUNT(*) FROM {$t} WHERE {$where}" ) );
		$pages = max( 1, (int) ceil( $total / self::PER ) );
		$paged = min( max( 1, $paged ), $pages );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE {$where} ORDER BY done_gmt DESC, id DESC LIMIT %d OFFSET %d", array_merge( $args, array( self::PER, ( $paged - 1 ) * self::PER ) ) ) );
		// phpcs:enable

		$h = '<table class="widefat striped ae-rq-hist"><thead><tr><th class="ae-rq-cbcell"><input type="checkbox" class="ae-rq-hall" title="Select all on this page" aria-label="Select all on this page"></th><th>Item</th><th>Qty</th><th>For</th><th>Note</th><th>Requested</th><th>Result</th><th></th></tr></thead><tbody>';
		if ( ! $rows ) {
			$h .= '<tr><td colspan="8" class="ae-rq-muted" style="text-align:center;padding:24px">' . ( '' !== $q ? 'Nothing in the history matches that search.' : 'Nothing here yet. Items show up here once they are checked off or removed.' ) . '</td></tr>';
		}
		foreach ( $rows as $r ) {
			$ordered = 'ordered' === $r->status;
			$h      .= '<tr data-id="' . (int) $r->id . '">'
				. '<td class="ae-rq-cbcell"><input type="checkbox" class="ae-rq-hcb" value="' . (int) $r->id . '" aria-label="Select ' . esc_attr( $r->item ) . '"></td>'
				. '<td data-label="Item"><strong>' . esc_html( $r->item ) . '</strong>' . ( $r->urgent ? ' <span class="ae-rq-tag">Urgent</span>' : '' ) . '</td>'
				. '<td data-label="Qty">' . esc_html( $r->qty ) . '</td>'
				. '<td data-label="For">' . self::order_ref_html( $r->order_ref ) . '</td>'
				. '<td data-label="Note" class="ae-rq-hnote">' . nl2br( esc_html( $r->note ) ) . '</td>'
				. '<td data-label="Requested" class="ae-rq-nowrap">' . self::badge( (int) $r->created_by ) . ' ' . self::ago( $r->created_gmt ) . '</td>'
				. '<td data-label="Result" class="ae-rq-nowrap"><span class="ae-rq-res ' . ( $ordered ? 'is-ordered' : 'is-removed' ) . '">' . ( $ordered ? 'Ordered' : 'Removed' ) . '</span> '
				. self::badge( (int) $r->done_by ) . ' ' . self::ago( $r->done_gmt ) . '</td>'
				. '<td class="ae-rq-nowrap"><button type="button" class="button button-small ae-rq-putback">Put back on list</button></td>'
				. '</tr>';
		}
		$h .= '</tbody></table>';
		if ( $pages > 1 ) {
			$h .= '<div class="ae-rq-pager">'
				. ( $paged > 1 ? '<button type="button" class="button" data-pg="' . ( $paged - 1 ) . '">&lsaquo; Newer</button>' : '' )
				. '<span>Page ' . (int) $paged . ' of ' . (int) $pages . '</span>'
				. ( $paged < $pages ? '<button type="button" class="button" data-pg="' . ( $paged + 1 ) . '">Older &rsaquo;</button>' : '' )
				. '</div>';
		}
		return $h;
	}

	/* ------------------------------------------------------------------ *
	 * AJAX
	 * ------------------------------------------------------------------ */

	private static function verify() {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
		}
		self::maybe_install();
	}

	private static function payload( $view = 'list', $q = '', $paged = 1 ) {
		return array(
			'html'  => 'history' === $view ? self::history_html( $q, $paged ) : self::list_html(),
			'count' => self::open_count(),
		);
	}

	private static function post_view() {
		// phpcs:disable WordPress.Security.NonceVerification -- verified in verify().
		$view  = isset( $_POST['view'] ) && 'history' === $_POST['view'] ? 'history' : 'list';
		$q     = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
		$paged = isset( $_POST['pg'] ) ? absint( $_POST['pg'] ) : 1;
		// phpcs:enable
		return array( $view, $q, $paged );
	}

	private static function fields() {
		// phpcs:disable WordPress.Security.NonceVerification -- verified in verify().
		return array(
			'item'      => isset( $_POST['item'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['item'] ) ), 0, 191 ) : '',
			'qty'       => isset( $_POST['qty'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['qty'] ) ), 0, 40 ) : '',
			'order_ref' => isset( $_POST['order_ref'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['order_ref'] ) ), 0, 40 ) : '',
			'note'      => isset( $_POST['note'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['note'] ) ), 0, 2000 ) : '',
			'urgent'    => ! empty( $_POST['urgent'] ) && '0' !== $_POST['urgent'] ? 1 : 0,
		);
		// phpcs:enable
	}

	public static function ajax_list() {
		self::verify();
		list( $view, $q, $paged ) = self::post_view();
		wp_send_json_success( self::payload( $view, $q, $paged ) );
	}

	public static function ajax_add() {
		self::verify();
		global $wpdb;
		$f = self::fields();
		if ( '' === $f['item'] ) {
			wp_send_json_error( array( 'message' => 'Type what you need first.' ) );
		}
		// Same item already on the list? Ask first (the browser sends force=1 to add anyway).
		if ( empty( $_POST['force'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$t   = self::table();
			$dup = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE status = 'open' AND LOWER(item) = LOWER(%s) LIMIT 1", $f['item'] ) ); // phpcs:ignore WordPress.DB
			if ( $dup ) {
				wp_send_json_error(
					array(
						'duplicate' => true,
						'message'   => sprintf( '"%s" is already on the list (added by %s%s).', $dup->item, self::user_name( (int) $dup->created_by ), '' !== $dup->order_ref ? ', for ' . $dup->order_ref : '' ),
					)
				);
			}
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB
			self::table(),
			array_merge(
				$f,
				array(
					'status'      => 'open',
					'created_by'  => get_current_user_id(),
					'created_gmt' => current_time( 'mysql', true ),
				)
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s' )
		);
		$data            = self::payload();
		$data['message'] = sprintf( 'Added "%s" to the list.', $f['item'] );
		wp_send_json_success( $data );
	}

	public static function ajax_edit() {
		self::verify();
		global $wpdb;
		$id  = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$row = $id ? self::get( $id ) : null;
		if ( ! $row ) {
			wp_send_json_error( array( 'message' => 'That item is no longer on the list.' ) );
		}
		$f = self::fields();
		if ( '' === $f['item'] ) {
			wp_send_json_error( array( 'message' => 'The item name can\'t be empty.' ) );
		}
		$wpdb->update( self::table(), $f, array( 'id' => $id ), array( '%s', '%s', '%s', '%s', '%d' ), array( '%d' ) ); // phpcs:ignore WordPress.DB
		$data            = self::payload();
		$data['message'] = 'Saved.';
		wp_send_json_success( $data );
	}

	/** Mark ordered / remove / put back on the list. */
	public static function ajax_set() {
		self::verify();
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification
		$id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$to = isset( $_POST['to'] ) ? sanitize_key( wp_unslash( $_POST['to'] ) ) : '';
		// phpcs:enable
		$row = $id ? self::get( $id ) : null;
		if ( ! $row || ! in_array( $to, array( 'ordered', 'removed', 'open' ), true ) ) {
			wp_send_json_error( array( 'message' => 'That item could not be found.' ) );
		}
		$data = 'open' === $to
			? array( 'status' => 'open', 'done_by' => 0, 'done_gmt' => null )
			: array( 'status' => $to, 'done_by' => get_current_user_id(), 'done_gmt' => current_time( 'mysql', true ) );
		$wpdb->update( self::table(), $data, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
		list( $view, $q, $paged ) = self::post_view();
		$out                      = self::payload( $view, $q, $paged );
		$out['message']           = 'open' === $to
			? sprintf( '"%s" is back on the list.', $row->item )
			: sprintf( '"%s" %s.', $row->item, 'ordered' === $to ? 'marked as ordered' : 'removed from the list' );
		wp_send_json_success( $out );
	}

	/** Permanently deletes history rows (ordered / removed only, never open items). */
	public static function ajax_delete() {
		self::verify();
		global $wpdb;
		// phpcs:disable WordPress.Security.NonceVerification
		$ids = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', explode( ',', wp_unslash( (string) $_POST['ids'] ) ) ) ) : array();
		// phpcs:enable
		$ids = array_slice( array_unique( $ids ), 0, 500 );
		if ( ! $ids ) {
			wp_send_json_error( array( 'message' => 'Nothing was selected.' ) );
		}
		$t = self::table();
		$in = implode( ',', array_map( 'intval', $ids ) );
		$n  = (int) $wpdb->query( "DELETE FROM {$t} WHERE id IN ({$in}) AND status IN ('ordered','removed')" ); // phpcs:ignore WordPress.DB
		list( $view, $q, $paged ) = self::post_view();
		$out                      = self::payload( 'history', $q, $paged );
		$out['message']           = sprintf( '%d %s deleted from the history.', $n, 1 === $n ? 'item' : 'items' );
		wp_send_json_success( $out );
	}

	/* ------------------------------------------------------------------ *
	 * Page
	 * ------------------------------------------------------------------ */

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sorry, you are not allowed to view this page.' );
		}
		self::maybe_install();
		?>
		<div class="wrap ae-rq">
			<h1 class="wp-heading-inline">Item Request</h1>
			<hr class="wp-header-end">

			<p class="ae-rq-cutoff"><span class="dashicons dashicons-clock"></span> <strong>Daily ordering cutoff is <?php echo esc_html( self::CUTOFF_TEXT ); ?></strong></p>

			<div class="ae-rq-tabs" role="tablist">
				<button type="button" class="ae-rq-tab is-on" data-view="list" role="tab">List</button>
				<button type="button" class="ae-rq-tab" data-view="history" role="tab">History</button>
			</div>

			<div class="ae-rq-view" data-for="list">
				<form class="ae-rq-add" autocomplete="off">
					<div class="ae-rq-add-row">
						<input type="text" name="item" class="ae-rq-in-item" placeholder="What do we need? (e.g. 10&quot; black acrylic, gold trophy cups)" maxlength="191" required>
						<input type="text" name="qty" class="ae-rq-in-qty" placeholder="Qty" maxlength="40">
						<input type="text" name="order_ref" class="ae-rq-in-order" placeholder="Order # (optional)" maxlength="40">
					</div>
					<div class="ae-rq-add-row">
						<textarea name="note" class="ae-rq-in-note" rows="1" placeholder="Note (optional): size, color, vendor, link, part number…" maxlength="2000"></textarea>
						<label class="ae-rq-urgent"><input type="checkbox" name="urgent" value="1"> Urgent</label>
						<button type="submit" class="button button-primary ae-rq-addbtn">Add to list</button>
					</div>
				</form>
				<div class="ae-rq-body" data-body="list"><?php echo self::list_html(); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
			</div>

			<div class="ae-rq-view" data-for="history" hidden>
				<form class="ae-rq-search">
					<input type="search" name="q" placeholder="Search item, note or order #">
					<button type="submit" class="button">Search</button>
					<span class="ae-rq-muted">Ordered and removed items, newest first.</span>
				</form>
				<div class="ae-rq-bulk" hidden>
					<span class="ae-rq-bulk-n"></span>
					<button type="button" class="button ae-rq-bulk-del">Delete selected</button>
					<button type="button" class="button-link ae-rq-bulk-clear">Clear selection</button>
				</div>
				<div class="ae-rq-body" data-body="history"></div>
			</div>

			<div class="ae-rq-toast" role="status" aria-live="polite" hidden><span class="ae-rq-toast-msg"></span><button type="button" class="ae-rq-undo" hidden>Undo</button></div>
		</div>

		<style>
			.ae-rq{max-width:980px}
			.ae-rq-muted{color:#787c82}
			.ae-rq-nowrap{white-space:nowrap}
			.ae-rq-cutoff{display:flex;align-items:center;gap:10px;margin:12px 0 0;padding:11px 16px;font-size:16px;background:#fff8e5;border:1px solid #dba617;border-left-width:4px;border-radius:4px;color:#1d2327;max-width:860px}
			.ae-rq-cutoff .dashicons{color:#b26200;flex:none;font-size:22px;width:22px;height:22px}
			.ae-rq-modal{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.45)}
			.ae-rq-modal-box{position:relative;width:420px;max-width:calc(100vw - 40px);padding:18px 20px 16px;background:#fff;border-radius:8px;box-shadow:0 10px 40px rgba(0,0,0,.3);text-align:left}
			.ae-rq-modal-box h4{margin:0 0 10px;padding-right:30px;font-size:16px;font-weight:600;line-height:1.35;color:#1d2327}
			.ae-rq-modal-box p{margin:0 0 16px;font-size:14px;line-height:1.45;color:#1d2327}
			.ae-rq-modal-btns{display:flex;justify-content:flex-end;gap:10px}
			.ae-rq-modal-x{position:absolute;top:10px;right:10px;width:28px;height:28px;padding:0;border:0;border-radius:50%;background:#f3f4f6;color:#50575e;font-size:20px;line-height:28px;cursor:pointer}
			.ae-rq-modal-x:hover{background:#d63638;color:#fff}
			.ae-rq-modal .button.is-danger{background:#d63638;border-color:#d63638;color:#fff}
			.ae-rq-tabs{display:flex;gap:4px;margin:14px 0 12px;border-bottom:1px solid #c3c4c7}
			.ae-rq-tab{appearance:none;border:1px solid transparent;border-bottom:0;background:none;padding:8px 16px;font-size:14px;font-weight:600;color:#50575e;cursor:pointer;border-radius:4px 4px 0 0;margin-bottom:-1px}
			.ae-rq-tab.is-on{background:#fff;border-color:#c3c4c7;color:#1d2327}
			.ae-rq-add{background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:12px;margin-bottom:14px;display:flex;flex-direction:column;gap:8px}
			.ae-rq-add-row{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
			.ae-rq-in-item{flex:1 1 320px;font-size:15px;padding:6px 10px}
			.ae-rq-in-qty{flex:0 0 80px}
			.ae-rq-in-order{flex:0 0 150px}
			.ae-rq-in-note{flex:1 1 320px;min-height:34px;resize:vertical}
			.ae-rq-urgent{display:flex;align-items:center;gap:4px;font-weight:600;color:#b32d2e;white-space:nowrap}
			.ae-rq-list{list-style:none;margin:0;padding:0;background:#fff;border:1px solid #c3c4c7;border-radius:6px;overflow:hidden}
			.ae-rq-row{display:flex;gap:12px;align-items:flex-start;padding:12px 14px;margin:0;border-top:1px solid #f0f0f1;transition:opacity .35s,background .35s}
			.ae-rq-row:first-child{border-top:0}
			.ae-rq-row.is-urgent{background:#fcf0f1;box-shadow:inset 4px 0 0 #d63638}
			.ae-rq-row.is-going{opacity:.35;background:#edfaef}
			.ae-rq-row.is-going .ae-rq-item{text-decoration:line-through}
			.ae-rq-check{flex:0 0 auto;width:30px;height:30px;margin-top:1px;border:2px solid #8c8f94;border-radius:6px;background:#fff;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0}
			.ae-rq-check .dashicons{color:transparent;font-size:24px;width:24px;height:24px}
			.ae-rq-check:hover{border-color:#00a32a}
			.ae-rq-check:hover .dashicons{color:#b8e6bf}
			.ae-rq-row.is-going .ae-rq-check{background:#00a32a;border-color:#00a32a}
			.ae-rq-row.is-going .ae-rq-check .dashicons{color:#fff}
			.ae-rq-main{flex:1 1 auto;min-width:0}
			.ae-rq-line1{display:flex;flex-wrap:wrap;align-items:baseline;gap:4px 10px}
			.ae-rq-item{font-size:15px;font-weight:600;color:#1d2327;word-break:break-word}
			.ae-rq-qty{font-weight:600;color:#2271b1}
			.ae-rq-for{color:#50575e;font-size:13px}
			.ae-rq-order{font-weight:600}
			.ae-rq-note{margin-top:4px;color:#3c434a;font-size:13px;white-space:normal;word-break:break-word}
			.ae-rq-meta{margin-top:5px;color:#787c82;font-size:12px}
			.ae-rq-ini{display:inline-block;min-width:20px;padding:0 4px;border-radius:4px;font-size:10px;font-weight:700;line-height:17px;text-align:center;vertical-align:1px}
			.ae-rq-tag{display:inline-block;padding:1px 6px;border-radius:3px;background:#d63638;color:#fff;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.03em;vertical-align:2px}
			.ae-rq-acts{display:flex;gap:2px;flex:0 0 auto}
			.ae-rq-acts button{appearance:none;border:0;background:none;padding:4px;color:#787c82;cursor:pointer;border-radius:4px}
			.ae-rq-acts button:hover{background:#f0f0f1;color:#1d2327}
			.ae-rq-remove:hover{color:#b32d2e!important}
			.ae-rq-empty{background:#fff;border:1px dashed #c3c4c7;border-radius:6px;padding:28px;text-align:center;color:#50575e}
			.ae-rq-empty .dashicons{font-size:36px;width:36px;height:36px;color:#00a32a}
			.ae-rq-edit-form{display:flex;flex-direction:column;gap:6px}
			.ae-rq-edit-form .ae-rq-add-row input,.ae-rq-edit-form textarea{font-size:13px}
			.ae-rq-edit-form .ae-rq-edit-btns{display:flex;gap:6px;justify-content:flex-end}
			.ae-rq-search{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:10px}
			.ae-rq-search input{min-width:260px}
			.ae-rq-hist td{vertical-align:middle}
			.ae-rq-hist th.ae-rq-cbcell,.ae-rq-hist td.ae-rq-cbcell{width:28px;padding-right:0}
			.ae-rq-bulk{display:flex;align-items:center;gap:12px;margin:0 0 8px;padding:8px 12px;background:#f0f6fc;border:1px solid #72aee6;border-radius:4px}
			.ae-rq-bulk[hidden]{display:none}
			.ae-rq-bulk-n{font-weight:600}
			.ae-rq-bulk-del{color:#b32d2e !important;border-color:#b32d2e !important}
			.ae-rq-bulk-del:hover{background:#b32d2e !important;color:#fff !important}
			.ae-rq-hnote{max-width:280px;color:#50575e;font-size:12px}
			.ae-rq-res{display:inline-block;padding:1px 7px;border-radius:3px;font-size:11px;font-weight:700}
			.ae-rq-res.is-ordered{background:#edfaef;color:#007017;border:1px solid #b8e6bf}
			.ae-rq-res.is-removed{background:#f0f0f1;color:#50575e;border:1px solid #dcdcde}
			.ae-rq-pager{display:flex;gap:8px;align-items:center;justify-content:flex-end;margin-top:12px}
			.ae-rq-toast{position:fixed;left:50%;bottom:24px;transform:translateX(-50%);z-index:100000;display:flex;align-items:center;gap:14px;background:#1d2327;color:#fff;padding:10px 16px;border-radius:6px;box-shadow:0 4px 16px rgba(0,0,0,.25);font-size:13px;max-width:90vw}
			.ae-rq-toast[hidden],.ae-rq-undo[hidden]{display:none}
			.ae-rq-undo{appearance:none;border:0;background:none;color:#72aee6;font-weight:700;cursor:pointer;padding:0;font-size:13px}
			.ae-rq-loading{opacity:.55;pointer-events:none}
			@media (max-width:782px){
				.ae-rq-in-item,.ae-rq-in-note{flex-basis:100%}
				.ae-rq-in-qty{flex:1 1 30%}
				.ae-rq-in-order{flex:1 1 60%}
				.ae-rq-addbtn{margin-left:auto}
				.ae-rq-check{width:36px;height:36px}
				.ae-rq-hist thead{display:none}
				.ae-rq-hist,.ae-rq-hist tbody,.ae-rq-hist tr,.ae-rq-hist td{display:block;width:auto}
				.ae-rq-hist tr{padding:8px 4px;border-bottom:1px solid #dcdcde}
				.ae-rq-hist td{padding:2px 8px;border:0}
				.ae-rq-hist td[data-label]:empty{display:none}
				.ae-rq-hist td[data-label]::before{content:attr(data-label) ": ";color:#787c82;font-size:12px}
				.ae-rq-hist td:first-child::before{content:none}
				.ae-rq-hist thead{display:none}
				.ae-rq-hnote{max-width:none}
			}
		</style>

		<script>
		(function () {
			var NONCE = <?php echo wp_json_encode( wp_create_nonce( self::NONCE ) ); ?>;
			var SIG = <?php echo wp_json_encode( AE_OQ_Signal::client( 'requests' ) ); ?>;
			var root = document.querySelector('.ae-rq');
			var view = 'list', histQ = '', histPg = 1, busy = 0, histLoaded = false;
			var selected = {}; // history checkboxes: id -> true (kept across the 20-second refresh)
			var bulkBar = root.querySelector('.ae-rq-bulk');
			var listBody = root.querySelector('[data-body="list"]'), histBody = root.querySelector('[data-body="history"]');
			var toastEl = root.querySelector('.ae-rq-toast'), toastTimer = null;

			function post(action, data) {
				var fd = new FormData();
				fd.append('action', 'ae_oq_req_' + action);
				fd.append('nonce', NONCE);
				Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
				return fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function (r) { return r.json(); });
			}
			// Keeps the count bubble next to "Item Request" in the left menu up to date.
			function setCount(n) {
				n = parseInt(n, 10) || 0;
				document.querySelectorAll('#adminmenu a[href*="page=<?php echo esc_js( self::SLUG ); ?>"]').forEach(function (a) {
					var b = a.querySelector('.awaiting-mod');
					if (!n) { if (b) b.remove(); return; }
					if (!b) { b = document.createElement('span'); a.appendChild(document.createTextNode(' ')); a.appendChild(b); }
					b.className = 'awaiting-mod ae-oq-req-count count-' + n;
					b.innerHTML = '<span class="pending-count">' + n + '</span>';
				});
			}

			function toast(msg, undo) {
				toastEl.querySelector('.ae-rq-toast-msg').textContent = msg;
				var u = toastEl.querySelector('.ae-rq-undo');
				u.hidden = !undo; u.onclick = undo ? function () { hideToast(); undo(); } : null;
				toastEl.hidden = false;
				clearTimeout(toastTimer);
				toastTimer = setTimeout(hideToast, undo ? 7000 : 3500);
			}
			function hideToast() { toastEl.hidden = true; }

			function selIds() { return Object.keys(selected); }
			function syncChecks() {
				var boxes = histBody.querySelectorAll('.ae-rq-hcb'), all = histBody.querySelector('.ae-rq-hall'), on = 0;
				boxes.forEach(function (c) { c.checked = !!selected[c.value]; if (c.checked) on++; });
				if (all) { all.checked = boxes.length > 0 && on === boxes.length; all.indeterminate = on > 0 && on < boxes.length; }
				var n = selIds().length;
				bulkBar.hidden = n === 0;
				bulkBar.querySelector('.ae-rq-bulk-n').textContent = n + (n === 1 ? ' item selected' : ' items selected');
			}
			function apply(res) {
				if (!res || !res.success) { toast((res && res.data && res.data.message) || 'Something went wrong. Try again.'); return false; }
				if (typeof res.data.count !== 'undefined') setCount(res.data.count);
				if (view === 'history' && res.data.html && res.data.html.indexOf('ae-rq-hist') !== -1) { histBody.innerHTML = res.data.html; syncChecks(); }
				else if (res.data.html) { listBody.innerHTML = res.data.html; }
				return true;
			}
			function refresh() {
				if (busy || document.querySelector('.ae-rq-edit-form')) return Promise.resolve();
				busy++;
				var body = view === 'history' ? histBody : listBody;
				return post('list', { view: view, q: histQ, pg: histPg }).then(function (res) {
					if (res && res.success) { setCount(res.data.count); body.innerHTML = res.data.html; if (view === 'history') syncChecks(); }
				}).catch(function () {}).then(function () { busy--; });
			}

			// Tabs
			root.querySelectorAll('.ae-rq-tab').forEach(function (b) {
				b.addEventListener('click', function () {
					view = b.dataset.view;
					root.querySelectorAll('.ae-rq-tab').forEach(function (x) { x.classList.toggle('is-on', x === b); });
					root.querySelectorAll('.ae-rq-view').forEach(function (v) { v.hidden = v.dataset.for !== view; });
					if (view === 'history' && !histLoaded) { histLoaded = true; histBody.innerHTML = '<p class="ae-rq-muted">Loading…</p>'; }
					refresh();
					if (view === 'list') root.querySelector('.ae-rq-in-item').focus();
				});
			});

			// Add
			/* Confirmation window: title, message, then Cancel and the action (verb + noun), right-aligned; \u00d7 or Esc cancels. */
			function ask(title, msg, okLabel, danger, go) {
				var ov = document.createElement('div'); ov.className = 'ae-rq-modal';
				ov.innerHTML = '<div class="ae-rq-modal-box" role="dialog" aria-modal="true"><button type="button" class="ae-rq-modal-x" aria-label="Close">&times;</button><h4></h4><p></p>'
					+ '<div class="ae-rq-modal-btns"><button type="button" class="button button-large ae-rq-no">Cancel</button><button type="button" class="button button-primary button-large ae-rq-ok"></button></div></div>';
				ov.querySelector('h4').textContent = title; ov.querySelector('p').textContent = msg;
				var ok = ov.querySelector('.ae-rq-ok'); ok.textContent = okLabel; if (danger) ok.classList.add('is-danger');
				document.body.appendChild(ov);
				function close() { ov.remove(); document.removeEventListener('keydown', onKey, true); }
				function onKey(e) { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } }
				document.addEventListener('keydown', onKey, true);
				ov.querySelector('.ae-rq-modal-x').addEventListener('click', close);
				ov.querySelector('.ae-rq-no').addEventListener('click', close);
				ok.addEventListener('click', function () { close(); go(); });
				ov.querySelector('.ae-rq-no').focus();
			}

			var addForm = root.querySelector('.ae-rq-add');
			function addItem(force) {
				var fd = new FormData(addForm), data = {};
				fd.forEach(function (v, k) { data[k] = v; });
				data.item = (data.item || '').trim();
				if (!data.item) { addForm.item.focus(); return; }
				if (force) data.force = 1;
				addForm.classList.add('ae-rq-loading');
				busy++;
				var again = false;
				post('add', data).then(function (res) {
					if (res && !res.success && res.data && res.data.duplicate) {
						again = res.data.message;
						return;
					}
					if (apply(res)) {
						toast(res.data.message);
						addForm.reset(); autosize(addForm.note); addForm.item.focus();
					}
				}).catch(function () { toast('Could not reach the server. Try again.'); })
				  .then(function () { busy--; addForm.classList.remove('ae-rq-loading'); if (again) ask('Add this item again?', again, 'Add item again', false, function () { addItem(true); }); });
			}
			addForm.addEventListener('submit', function (e) { e.preventDefault(); addItem(false); });
			addForm.note.addEventListener('keydown', function (e) { if (e.key === 'Enter' && (e.metaKey || e.ctrlKey)) { e.preventDefault(); addItem(false); } });

			function autosize(t) { t.style.height = 'auto'; t.style.height = Math.min(t.scrollHeight + 2, 200) + 'px'; }
			addForm.note.addEventListener('input', function () { autosize(addForm.note); });

			// Status changes with Undo
			function setStatus(id, to, name, undoTo) {
				busy++;
				return post('set', { id: id, to: to, view: view, q: histQ, pg: histPg }).then(function (res) {
					if (apply(res)) {
						toast(res.data.message, undoTo ? function () { setStatus(id, undoTo, name, null); } : null);
					}
				}).catch(function () { toast('Could not reach the server. Try again.'); })
				  .then(function () { busy--; });
			}

			listBody.addEventListener('click', function (e) {
				var row = e.target.closest('.ae-rq-row'); if (!row) return;
				var id = row.dataset.id, name = row.dataset.item;
				if (e.target.closest('.ae-rq-check')) {
					if (row.classList.contains('is-going')) return;
					row.classList.add('is-going');
					setTimeout(function () { setStatus(id, 'ordered', name, 'open'); }, 450);
				} else if (e.target.closest('.ae-rq-remove')) {
					row.classList.add('is-going');
					setStatus(id, 'removed', name, 'open');
				} else if (e.target.closest('.ae-rq-edit')) {
					startEdit(row);
				}
			});

			histBody.addEventListener('click', function (e) {
				var pg = e.target.closest('[data-pg]');
				if (pg) { histPg = parseInt(pg.dataset.pg, 10) || 1; selected = {}; refresh(); return; }
				var hc = e.target.closest('.ae-rq-hcb');
				if (hc) { if (hc.checked) selected[hc.value] = true; else delete selected[hc.value]; syncChecks(); return; }
				var ha = e.target.closest('.ae-rq-hall');
				if (ha) {
					histBody.querySelectorAll('.ae-rq-hcb').forEach(function (c) { if (ha.checked) selected[c.value] = true; else delete selected[c.value]; });
					syncChecks(); return;
				}
				var pb = e.target.closest('.ae-rq-putback');
				if (pb) { var tr = pb.closest('tr'); pb.disabled = true; setStatus(tr.dataset.id, 'open', '', null); }
			});
			root.querySelector('.ae-rq-search').addEventListener('submit', function (e) {
				e.preventDefault(); histQ = this.q.value.trim(); histPg = 1; selected = {}; refresh();
			});
			bulkBar.querySelector('.ae-rq-bulk-clear').addEventListener('click', function () { selected = {}; syncChecks(); });
			bulkBar.querySelector('.ae-rq-bulk-del').addEventListener('click', function () {
				var ids = selIds(); if (!ids.length || busy) return;
				var nm = ids.length + (ids.length === 1 ? ' item' : ' items');
				ask('Permanently delete ' + nm + '?', 'They\u2019ll be removed from the history. This can\u2019t be undone.', 'Delete ' + (ids.length === 1 ? 'item' : 'items'), true, function () {
				busy++;
				post('delete', { ids: ids.join(','), view: 'history', q: histQ, pg: histPg }).then(function (res) {
					if (apply(res)) { selected = {}; syncChecks(); toast(res.data.message); }
				}).catch(function () { toast('Could not reach the server. Try again.'); })
				  .then(function () { busy--; });
				});
			});

			// Inline edit
			function esc(s) { var d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
			function startEdit(row) {
				var open = document.querySelector('.ae-rq-edit-form'); if (open) return;
				var main = row.querySelector('.ae-rq-main');
				var keep = main.innerHTML;
				main.innerHTML = '<form class="ae-rq-edit-form">'
					+ '<div class="ae-rq-add-row"><input type="text" name="item" class="ae-rq-in-item" maxlength="191" value="' + esc(row.dataset.item) + '">'
					+ '<input type="text" name="qty" class="ae-rq-in-qty" placeholder="Qty" maxlength="40" value="' + esc(row.dataset.qty) + '">'
					+ '<input type="text" name="order_ref" class="ae-rq-in-order" placeholder="Order #" maxlength="40" value="' + esc(row.dataset.order) + '"></div>'
					+ '<div class="ae-rq-add-row"><textarea name="note" class="ae-rq-in-note" rows="2" placeholder="Note" maxlength="2000">' + esc(row.dataset.note) + '</textarea>'
					+ '<label class="ae-rq-urgent"><input type="checkbox" name="urgent" value="1"' + (row.dataset.urgent === '1' ? ' checked' : '') + '> Urgent</label></div>'
					+ '<div class="ae-rq-edit-btns"><button type="button" class="button ae-rq-cancel">Cancel</button><button type="submit" class="button button-primary">Save</button></div>'
					+ '</form>';
				var f = main.querySelector('form');
				f.item.focus(); f.item.select();
				f.querySelector('.ae-rq-cancel').addEventListener('click', function () { main.innerHTML = keep; });
				f.addEventListener('keydown', function (e) { if (e.key === 'Escape') { e.preventDefault(); main.innerHTML = keep; } });
				f.addEventListener('submit', function (e) {
					e.preventDefault();
					var data = { id: row.dataset.id, item: f.item.value.trim(), qty: f.qty.value, order_ref: f.order_ref.value, note: f.note.value, urgent: f.urgent.checked ? 1 : 0 };
					if (!data.item) { f.item.focus(); return; }
					f.classList.add('ae-rq-loading');
					post('edit', data).then(function (res) {
						if (res && res.success) { main.innerHTML = ''; apply(res); toast('Saved.'); }
						else { f.classList.remove('ae-rq-loading'); toast((res && res.data && res.data.message) || 'Could not save.'); }
					}).catch(function () { f.classList.remove('ae-rq-loading'); toast('Could not reach the server. Try again.'); });
				});
			}

			/* Stay in sync with everyone else. Every 10 s the page reads a tiny "changed?" file (almost no work for the
			   server) and only asks WordPress when it changed, plus a full refresh every 2 minutes. If the file can't be
			   read, it falls back to asking WordPress every 20 s. Also refreshes when you come back to the tab. */
			(function () {
				var now = SIG.now || '', fails = 0, last = Date.now(), timer;
				function full() { var p = refresh(); last = Date.now(); return p; }
				function old() { clearInterval(timer); setInterval(function () { if (!document.hidden) refresh(); }, 20000); }
				if (!SIG.url || !window.fetch) { old(); return; }
				timer = setInterval(function () {
					if (document.hidden) return;
					fetch(SIG.url + '?t=' + Date.now(), { cache: 'no-store', credentials: 'omit' })
						.then(function (r) { if (!r.ok) throw new Error('signal'); return r.text(); })
						.then(function (t) {
							fails = 0;
							if (t !== now) { if (!busy && !document.querySelector('.ae-rq-edit-form')) { now = t; full(); } }
							else if (Date.now() - last >= 120000) full();
						})
						.catch(function () { if (++fails >= 3) old(); });
				}, 10000);
			})();
			document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });

			try { localStorage.removeItem('aeRqView'); } catch (e) {} // the page always opens on List now
			if (view === 'list') root.querySelector('.ae-rq-in-item').focus();
		})();
		</script>
		<?php
	}
}
