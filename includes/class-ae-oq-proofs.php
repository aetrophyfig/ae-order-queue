<?php
/**
 * Customer proof portal.
 *
 * Staff upload a proof (PDF, JPG or PNG) from the order preview. The file is stored in the private "A&E Proofs"
 * Google shared drive (see AE_OQ_GDrive) and the customer is emailed a link like https://aetrophy.com/proof/62646-k7Qm2x/
 * (order number + 6-character code; orders from before 5.6.7 keep their 32-character key).
 * The link needs no login: the long random key (kept on the order) is the credential, like the invoice links.
 * The customer page streams the file from Drive through this site, so no Drive link is ever shown, and lets the customer
 * approve the proof, request changes, or send a note. Approvals and requests update the Proof column on the board.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AE_OQ_Proofs {

	const DB_VER    = '7';
	const KEY_META  = '_ae_proof_key';
	const MAX_BYTES = 26214400; // 25 MB
	const PHONE     = '919-553-1711';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 0 );
		add_action( 'wp_ajax_ae_oq_proof_upload', array( __CLASS__, 'ajax_upload' ) );
		add_action( 'wp_ajax_ae_oq_proof_resend', array( __CLASS__, 'ajax_resend' ) );
		add_action( 'wp_ajax_ae_oq_proof_message', array( __CLASS__, 'ajax_message' ) );
		add_action( 'wp_ajax_ae_oq_proof_act', array( __CLASS__, 'ajax_act' ) );
		add_action( 'wp_ajax_nopriv_ae_oq_proof_act', array( __CLASS__, 'ajax_act' ) );
		add_action( 'wp_ajax_ae_oq_proof_delete', array( __CLASS__, 'ajax_delete' ) );
		add_action( 'wp_ajax_ae_oq_proof_note_add', array( __CLASS__, 'ajax_note_add' ) );
		add_action( 'wp_ajax_ae_oq_proof_note_del', array( __CLASS__, 'ajax_note_del' ) );
		add_action( 'wp_ajax_ae_oq_proof_stage', array( __CLASS__, 'ajax_stage' ) );
		add_action( 'wp_ajax_ae_oq_proof_view', array( __CLASS__, 'ajax_view' ) );
		add_action( 'wp_ajax_nopriv_ae_oq_proof_view', array( __CLASS__, 'ajax_view' ) );
		add_action( 'wp_ajax_ae_oq_proof_unstage', array( __CLASS__, 'ajax_unstage' ) );
		// My Account > Orders: "View proof" button (only when a proof was sent).
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'account_action' ), 10, 2 );
		add_action( 'wp_footer', array( __CLASS__, 'account_newtab' ) );
	}

	/** WooCommerce's order action buttons have no "new tab" option, so this opens the "View proof" button in a new tab. */
	public static function account_newtab() {
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			echo "<script>document.querySelectorAll('a.ae_view_proof').forEach(function(a){a.target='_blank';a.rel='noopener';});</script>\n";
		}
	}

	/**
	 * Counts a customer's visit to a proof version. Sent by the page itself once it has loaded in a browser (so email
	 * link-scanners that only fetch the link don't count). Staff visits are not counted, and a refresh from the same
	 * connection within 10 minutes counts once.
	 */
	public static function ajax_view() {
		// phpcs:disable WordPress.Security.NonceVerification -- public: the secret proof key is the credential (checked below)
		$key = isset( $_POST['key'] ) ? preg_replace( '/[^A-Za-z0-9-]/', '', wp_unslash( (string) $_POST['key'] ) ) : '';
		$pid = isset( $_POST['proof'] ) ? absint( $_POST['proof'] ) : 0;
		// phpcs:enable
		if ( self::staff_viewer() || ! $pid || self::too_many_bad() ) {
			wp_send_json_success();
		}
		$order = self::order_by_key( $key );
		if ( ! $order ) {
			self::count_bad();
			wp_send_json_success();
		}
		$p = self::proof_row( $pid, $order->get_id() );
		$t = 'ae_pf_v_' . md5( $pid . '|' . self::ip() );
		if ( $p && ! get_transient( $t ) ) {
			set_transient( $t, 1, 10 * MINUTE_IN_SECONDS );
			global $wpdb;
			// Each visit's time (newest 100 kept, as small numbers) so staff can see every view on the proof page.
			$log   = isset( $p->view_log ) ? json_decode( (string) $p->view_log, true ) : array();
			$log   = is_array( $log ) ? array_map( 'intval', $log ) : array();
			$log[] = time();
			$log   = array_slice( $log, -100 );
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t_proofs() . ' SET views = views + 1, last_view = %s, view_log = %s WHERE id = %d', current_time( 'mysql', true ), wp_json_encode( $log ), (int) $p->id ) ); // phpcs:ignore WordPress.DB
		}
		wp_send_json_success();
	}

	/** "Viewed 3 times · last Nov 20, 1:30 pm" (or "Not viewed yet") for staff. */
	private static function views_text( $p, $short = false ) {
		$n = isset( $p->views ) ? (int) $p->views : 0;
		if ( ! $n ) {
			return 'Not viewed yet';
		}
		return 'Viewed ' . ( 1 === $n ? 'once' : $n . ' times' ) . ( ! empty( $p->last_view ) ? ' &middot; last ' . esc_html( $short ? self::when_short( $p->last_view ) : self::when( $p->last_view ) ) : '' );
	}

	/**
	 * For the Proofs page: the current (newest) proof of every order whose status is in $statuses, newest first.
	 * Each: order, proof row, state (waiting | changes | approved), file count, views text, portal link, who sent it.
	 */
	public static function overview( array $statuses ) {
		self::maybe_install();
		global $wpdb;
		// Only orders still in production: load them in one query, then their current proofs in one more
		// (instead of every proof ever sent, each with its own order lookup).
		$orders = wc_get_orders( array( 'type' => 'shop_order', 'status' => $statuses, 'limit' => 1000 ) );
		$byid   = array();
		foreach ( (array) $orders as $o ) {
			$byid[ $o->get_id() ] = $o;
		}
		$out = array();
		if ( ! $byid ) {
			return $out;
		}
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::t_proofs() . " WHERE status = 'active' AND order_id IN (" . implode( ',', array_map( 'intval', array_keys( $byid ) ) ) . ') ORDER BY created_gmt DESC' ); // phpcs:ignore WordPress.DB
		foreach ( (array) $rows as $p ) {
			$order = isset( $byid[ (int) $p->order_id ] ) ? $byid[ (int) $p->order_id ] : null;
			if ( ! $order ) {
				continue;
			}
			$out[] = array(
				'order'  => $order,
				'proof'  => $p,
				'state'  => 'approved' === $p->response ? 'approved' : ( 'changes' === $p->response ? 'changes' : 'waiting' ),
				'files'  => count( self::files_of( $p ) ),
				'views'  => self::views_text( $p ),
				'url'    => self::url_for( $order ),
				'when'   => self::when( $p->created_gmt ),
				'answer' => $p->responded_gmt ? self::when( $p->responded_gmt ) : '',
				'by'     => (int) $p->created_by,
			);
		}
		return $out;
	}

	/** True when the person viewing the proof page is signed in as A&E staff (can manage orders). */
	private static function staff_viewer() {
		return is_user_logged_in() && current_user_can( 'edit_shop_orders' );
	}

	/** Staff only, from the proof page: the order (by its proof key) when the request is allowed, else a JSON error. */
	private static function staff_order_from_page() {
		if ( ! check_ajax_referer( 'ae_oq_pf_del', 'nonce', false ) || ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( array( 'message' => 'Only A&E staff who are signed in can do this. Reload the page and try again.' ), 403 );
		}
		$key   = isset( $_POST['key'] ) ? preg_replace( '/[^A-Za-z0-9-]/', '', (string) wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above
		$order = self::order_by_key( $key );
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}
		return $order;
	}

	/** Staff only, from the proof page: adds a note from A&E Trophy to the version being viewed (no email is sent). */
	public static function ajax_note_add() {
		$order = self::staff_order_from_page();
		// phpcs:disable WordPress.Security.NonceVerification -- checked in staff_order_from_page()
		$pid  = isset( $_POST['proof'] ) ? absint( $_POST['proof'] ) : 0;
		$text = isset( $_POST['text'] ) ? mb_substr( trim( sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) ), 0, 2000 ) : '';
		// phpcs:enable
		$p = $pid ? self::proof_row( $pid, $order->get_id() ) : null;
		if ( ! $p ) {
			wp_send_json_error( array( 'message' => 'That proof version was not found. Reload the page and try again.' ) );
		}
		if ( '' === $text ) {
			wp_send_json_error( array( 'message' => 'Type a note first.' ) );
		}
		$by = AE_Order_Queue::display_name( get_current_user_id() );
		self::add_note( (int) $p->id, $order->get_id(), 'staff', 'message', 'A&E Trophy', $text );
		AE_Order_Queue::proof_log( $order->get_id(), 'Note added to proof v' . (int) $p->version . ' on the proof page', get_current_user_id() );
		$order->add_order_note( 'Note added to proof v' . (int) $p->version . ' on the proof page by ' . $by . ":\n" . $text, 0, true );
		AE_Order_Queue::bump_board();
		wp_send_json_success( array( 'message' => 'Note added.' ) );
	}

	/** Staff only, from the proof page: deletes one note (customer or staff). */
	public static function ajax_note_del() {
		$order = self::staff_order_from_page();
		$nid   = isset( $_POST['note'] ) ? absint( $_POST['note'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- checked in staff_order_from_page()
		global $wpdb;
		$t = self::t_notes();
		$n = $nid ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND order_id = %d", $nid, $order->get_id() ) ) : null; // phpcs:ignore WordPress.DB
		if ( ! $n ) {
			wp_send_json_error( array( 'message' => 'That note was not found. It may already have been deleted.' ) );
		}
		$wpdb->delete( $t, array( 'id' => (int) $n->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$by   = AE_Order_Queue::display_name( get_current_user_id() );
		$who  = 'customer' === $n->author ? 'customer' : 'A&E Trophy';
		$body = mb_strlen( (string) $n->body ) > 300 ? mb_substr( (string) $n->body, 0, 300 ) . '…' : (string) $n->body;
		AE_Order_Queue::proof_log( $order->get_id(), 'Proof note deleted (from ' . $who . ')', get_current_user_id() );
		$order->add_order_note( 'Proof page note from ' . $who . ' deleted by ' . $by . ":\n" . $body, 0, true );
		AE_Order_Queue::bump_board();
		wp_send_json_success( array( 'message' => 'Note deleted.' ) );
	}

	/**
	 * Staff only, from the proof page: deletes one proof version. Its files go to the Drive trash, its notes are removed,
	 * the remaining versions are renumbered 1, 2, 3… and the newest one becomes the current proof again.
	 */
	public static function ajax_delete() {
		if ( ! check_ajax_referer( 'ae_oq_pf_del', 'nonce', false ) || ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( array( 'message' => 'Only A&E staff who are signed in can delete proof versions. Reload the page and try again.' ), 403 );
		}
		// phpcs:disable WordPress.Security.NonceVerification -- checked above
		$key   = isset( $_POST['key'] ) ? preg_replace( '/[^A-Za-z0-9-]/', '', (string) wp_unslash( $_POST['key'] ) ) : '';
		$pid   = isset( $_POST['proof'] ) ? absint( $_POST['proof'] ) : 0;
		// phpcs:enable
		$order = self::order_by_key( $key );
		$p     = $order && $pid ? self::proof_row( $pid, $order->get_id() ) : null;
		if ( ! $p ) {
			wp_send_json_error( array( 'message' => 'That version was not found. It may already have been deleted.' ) );
		}
		global $wpdb;
		$oid = $order->get_id();
		$was = (int) $p->version;
		foreach ( self::files_of( $p ) as $f ) {
			if ( '' !== $f['drive_id'] ) {
				AE_OQ_GDrive::trash( $f['drive_id'] );
			}
		}
		$wpdb->delete( self::t_notes(), array( 'proof_id' => (int) $p->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( self::t_proofs(), array( 'id' => (int) $p->id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Renumber what is left and make the newest one the current proof.
		$left = self::proofs( $oid );
		foreach ( array_values( $left ) as $i => $r ) {
			$wpdb->update( self::t_proofs(), array( 'version' => $i + 1, 'status' => $i === count( $left ) - 1 ? 'active' : 'superseded' ), array( 'id' => (int) $r->id ), array( '%d', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$newest = $left ? end( $left ) : null;
		$by     = AE_Order_Queue::display_name( get_current_user_id() );
		AE_Order_Queue::proof_set( $order, $newest ? ( 'approved' === $newest->response ? 'approved' : 'sent' ) : '', $by, get_current_user_id(), false );
		$what = 'Proof v' . $was . ' deleted by ' . $by . ( $left ? '; ' . count( $left ) . ' version' . ( 1 === count( $left ) ? '' : 's' ) . ' left, numbered 1 to ' . count( $left ) . '.' : '; no proof versions left.' );
		AE_Order_Queue::proof_log( $oid, 'Proof v' . $was . ' deleted', get_current_user_id() );
		$order->add_order_note( $what, 0, true );
		wp_send_json_success( array( 'message' => 'Version ' . $was . ' was deleted.' ) );
	}

	/** The newest proof of an order, or null when none was ever sent. Remembered per request. */
	private static $latest_cache = array();
	private static function latest_for( $order_id ) {
		$order_id = (int) $order_id;
		if ( ! array_key_exists( $order_id, self::$latest_cache ) ) {
			self::$latest_cache[ $order_id ] = self::latest( self::proofs( $order_id ) );
		}
		return self::$latest_cache[ $order_id ];
	}

	/** Loads the newest proof of many orders in one query (the Orders board calls this before drawing its rows). */
	public static function prime( array $orders ) {
		$ids = array();
		foreach ( $orders as $o ) {
			$id = (int) ( $o instanceof WC_Order ? $o->get_id() : $o );
			if ( $id && ! array_key_exists( $id, self::$latest_cache ) ) {
				$ids[ $id ] = $id;
			}
		}
		if ( ! $ids ) {
			return;
		}
		self::maybe_install();
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::t_proofs() . " WHERE status = 'active' AND order_id IN (" . implode( ',', array_map( 'intval', $ids ) ) . ') ORDER BY version ASC' ); // phpcs:ignore WordPress.DB
		foreach ( $ids as $id ) {
			self::$latest_cache[ $id ] = null;
		}
		foreach ( (array) $rows as $p ) {
			self::$latest_cache[ (int) $p->order_id ] = $p; // ascending, so the newest version wins
		}
	}

	/** Proof status + "Open proof" link for the expanded card on phones. '' when no proof has been sent. */
	public static function card_summary( WC_Order $order ) {
		$p = self::latest_for( $order->get_id() );
		if ( ! $p ) {
			return '';
		}
		$cls   = 'approved' === $p->response ? 'is-approved' : ( 'changes' === $p->response ? 'is-changes' : 'is-wait' );
		$files = count( self::files_of( $p ) );
		return '<div class="ae-oq-md-proof"><strong>Version ' . (int) $p->version . '</strong> sent ' . esc_html( self::when( $p->created_gmt ) ) . ( $files > 1 ? ' (' . $files . ' files)' : '' ) . '</div>'
			. '<div class="ae-oq-md-pstate ' . $cls . '">' . esc_html( self::state_text( $p ) ) . '</div>'
			. '<div class="ae-oq-muted ae-oq-small">' . self::views_text( $p ) . '</div>'
			. '<a class="button ae-oq-md-open" href="' . esc_url( self::url_for( $order ) ) . '" target="_blank" rel="noopener">Open proof</a>';
	}

	/** My Account > Orders: adds a "View proof" button before the other actions. */
	public static function account_action( $actions, $order ) {
		if ( ! $order instanceof WC_Order || ! self::latest_for( $order->get_id() ) ) {
			return $actions;
		}
		return array( 'ae_view_proof' => array( 'url' => self::url_for( $order ), 'name' => 'View proof' ) ) + (array) $actions;
	}

	/* ------------------------------------------------------------------ *
	 * Storage
	 * ------------------------------------------------------------------ */

	private static function t_proofs() {
		global $wpdb;
		return $wpdb->prefix . 'ae_oq_proofs';
	}

	private static function t_notes() {
		global $wpdb;
		return $wpdb->prefix . 'ae_oq_proof_notes';
	}

	public static function maybe_install() {
		if ( get_option( 'ae_oq_proof_db_ver' ) === self::DB_VER ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cc = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::t_proofs() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			order_id bigint(20) unsigned NOT NULL,
			version int(10) unsigned NOT NULL DEFAULT 1,
			drive_id varchar(100) NOT NULL DEFAULT '',
			file_name varchar(190) NOT NULL DEFAULT '',
			mime varchar(60) NOT NULL DEFAULT '',
			bytes bigint(20) unsigned NOT NULL DEFAULT 0,
			files longtext NULL,
			views int(10) unsigned NOT NULL DEFAULT 0,
			last_view datetime NULL DEFAULT NULL,
			view_log text NULL,
			status varchar(12) NOT NULL DEFAULT 'active',
			response varchar(10) NOT NULL DEFAULT '',
			responded_gmt datetime NULL DEFAULT NULL,
			approver_name varchar(80) NOT NULL DEFAULT '',
			approver_ip varchar(45) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY order_id (order_id)
			) {$cc};"
		);
		dbDelta(
			'CREATE TABLE ' . self::t_notes() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			proof_id bigint(20) unsigned NOT NULL,
			order_id bigint(20) unsigned NOT NULL,
			author varchar(10) NOT NULL DEFAULT 'customer',
			kind varchar(12) NOT NULL DEFAULT 'comment',
			name varchar(80) NOT NULL DEFAULT '',
			body text NOT NULL,
			pin text NULL,
			created_gmt datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY order_id (order_id),
			KEY proof_id (proof_id)
			) {$cc};"
		);
		$wpdb->query( 'UPDATE ' . self::t_proofs() . " SET approver_ip = '' WHERE approver_ip <> ''" ); // phpcs:ignore WordPress.DB -- IPs are no longer kept; clear any saved before
		update_option( 'ae_oq_proof_db_ver', self::DB_VER, false );
	}

	/**
	 * Per person who sent proofs (since a GMT date, '' = ever): proofs sent, orders, and how the customer answered
	 * (changes requested / approved / still waiting). Used by the owner-only tab on the Proofs page.
	 */
	public static function revision_stats( $since_gmt ) {
		global $wpdb;
		$t   = self::t_proofs();
		$sql = "SELECT created_by, COUNT(*) AS sent, COUNT(DISTINCT order_id) AS orders,
			SUM(response = 'changes') AS changes, SUM(response = 'approved') AS approved, SUM(response = '') AS waiting
			FROM {$t}" . ( '' !== $since_gmt ? ' WHERE created_gmt >= %s' : '' ) . ' GROUP BY created_by ORDER BY changes DESC, sent DESC';
		// phpcs:ignore WordPress.DB
		return (array) $wpdb->get_results( '' !== $since_gmt ? $wpdb->prepare( $sql, $since_gmt ) : $sql );
	}

	private static function proofs( $order_id ) {
		global $wpdb;
		$t = self::t_proofs();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE order_id = %d ORDER BY version ASC", (int) $order_id ) ); // phpcs:ignore WordPress.DB
	}

	const MAX_FILES = 10;
	const MAX_TOTAL = 104857600; // 100 MB for one upload

	/**
	 * Every file of a proof version, in order: the main one (stored in the row itself) and any extra files
	 * (the "files" column, JSON). Each: array( 'drive_id', 'file_name', 'mime', 'bytes' ).
	 */
	public static function files_of( $p ) {
		$out = array( array( 'drive_id' => (string) $p->drive_id, 'file_name' => (string) $p->file_name, 'mime' => (string) $p->mime, 'bytes' => (int) $p->bytes ) );
		$more = ! empty( $p->files ) ? json_decode( (string) $p->files, true ) : array();
		if ( is_array( $more ) ) {
			foreach ( $more as $f ) {
				if ( is_array( $f ) && ! empty( $f['d'] ) ) {
					$out[] = array( 'drive_id' => (string) $f['d'], 'file_name' => (string) ( $f['n'] ?? '' ), 'mime' => (string) ( $f['m'] ?? '' ), 'bytes' => (int) ( $f['b'] ?? 0 ) );
				}
			}
		}
		return $out;
	}

	/** The files posted with an upload (files[] or the older single "file"), checked. Array of name/mime/size/tmp, or WP_Error. */
	private static function uploaded_files() {
		// phpcs:disable WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- staff() ran; each file is checked below
		$raw = array();
		if ( ! empty( $_FILES['files'] ) && is_array( $_FILES['files']['name'] ?? null ) ) {
			foreach ( array_keys( $_FILES['files']['name'] ) as $i ) {
				$raw[] = array(
					'name'     => $_FILES['files']['name'][ $i ],
					'tmp_name' => $_FILES['files']['tmp_name'][ $i ] ?? '',
					'size'     => $_FILES['files']['size'][ $i ] ?? 0,
					'error'    => $_FILES['files']['error'][ $i ] ?? UPLOAD_ERR_NO_FILE,
				);
			}
		} elseif ( ! empty( $_FILES['file'] ) && is_array( $_FILES['file'] ) ) {
			$raw[] = $_FILES['file'];
		}
		// phpcs:enable
		if ( ! $raw ) {
			return new WP_Error( 'ae_pf_nofile', 'No file arrived. The files may be larger than the server allows.' );
		}
		if ( count( $raw ) > self::MAX_FILES ) {
			return new WP_Error( 'ae_pf_many', 'Please upload ' . self::MAX_FILES . ' files or fewer at a time.' );
		}
		$map   = array( 'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png' );
		$magic = array( 'application/pdf' => '%PDF-', 'image/jpeg' => "\xFF\xD8\xFF", 'image/png' => "\x89PNG" );
		$out   = array();
		$total = 0;
		foreach ( $raw as $f ) {
			$name = sanitize_file_name( wp_unslash( (string) ( $f['name'] ?? 'proof' ) ) );
			$err  = isset( $f['error'] ) ? (int) $f['error'] : UPLOAD_ERR_NO_FILE;
			if ( UPLOAD_ERR_OK !== $err ) {
				return new WP_Error( 'ae_pf_up', in_array( $err, array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? $name . ' is larger than the server allows.' : $name . ' did not upload. Please try again.' );
			}
			$tmp  = isset( $f['tmp_name'] ) ? (string) $f['tmp_name'] : '';
			$size = isset( $f['size'] ) ? (int) $f['size'] : 0;
			if ( ! $tmp || ! is_uploaded_file( $tmp ) ) {
				return new WP_Error( 'ae_pf_up', $name . ' did not upload. Please try again.' );
			}
			if ( $size < 1 || $size > self::MAX_BYTES ) {
				return new WP_Error( 'ae_pf_size', 'Each proof file must be under 25 MB (' . $name . ' is not).' );
			}
			$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
			if ( ! isset( $map[ $ext ] ) ) {
				return new WP_Error( 'ae_pf_type', 'Please upload PDF, JPG or PNG files (' . $name . ' is not one).' );
			}
			$head = file_get_contents( $tmp, false, null, 0, 8 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			if ( ! is_string( $head ) || 0 !== strpos( $head, $magic[ $map[ $ext ] ] ) ) {
				return new WP_Error( 'ae_pf_type', $name . ' does not look like a real ' . strtoupper( $ext ) . ' file.' );
			}
			$total += $size;
			$out[]  = array( 'name' => $name, 'mime' => $map[ $ext ], 'size' => $size, 'tmp' => $tmp );
		}
		if ( $total > self::MAX_TOTAL ) {
			return new WP_Error( 'ae_pf_total', 'Those files add up to more than 100 MB. Please upload fewer or smaller files.' );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ *
	 * Staging: proof files are uploaded to the site as soon as they are picked in the order preview, and parked in a
	 * private folder until "Send proof". Parked files nobody sent are removed after a day.
	 * ------------------------------------------------------------------ */

	const STAGE_TTL = DAY_IN_SECONDS;

	private static function stage_dir() {
		$up  = wp_upload_dir();
		$dir = trailingslashit( $up['basedir'] ) . 'ae-oq-stage';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	/** Removes parked files older than a day (popups closed without sending). */
	private static function stage_cleanup( $dir ) {
		foreach ( (array) glob( $dir . '/*.bin' ) as $f ) {
			if ( is_file( $f ) && filemtime( $f ) < time() - self::STAGE_TTL ) {
				wp_delete_file( $f );
			}
		}
	}

	private static function stage_token_ok( $t ) {
		return is_string( $t ) && preg_match( '/^[A-Za-z0-9]{24}$/', $t );
	}

	/** Staff: one picked file arrives (files[]), is checked like any proof file and parked. Returns its token. */
	public static function ajax_stage() {
		self::staff();
		$id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- staff() ran
		if ( ! $id || ! wc_get_order( $id ) ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}
		$list = self::uploaded_files();
		if ( is_wp_error( $list ) ) {
			wp_send_json_error( array( 'message' => $list->get_error_message() ) );
		}
		$dir = self::stage_dir();
		self::stage_cleanup( $dir );
		$out = array();
		foreach ( $list as $f ) {
			$token = wp_generate_password( 24, false, false );
			$path  = $dir . '/' . $token . '.bin';
			if ( ! move_uploaded_file( $f['tmp'], $path ) ) {
				wp_send_json_error( array( 'message' => $f['name'] . ' could not be saved on the server. Please try again.' ) );
			}
			set_transient( 'ae_oq_stg_' . $token, array( 'name' => $f['name'], 'mime' => $f['mime'], 'size' => $f['size'], 'user' => get_current_user_id(), 'order' => $id ), self::STAGE_TTL );
			$out[] = array( 'token' => $token, 'name' => $f['name'] );
		}
		wp_send_json_success( array( 'files' => $out ) );
	}

	/** Staff: a parked file was taken off the list (×). */
	public static function ajax_unstage() {
		self::staff();
		$t = isset( $_POST['token'] ) ? (string) wp_unslash( $_POST['token'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- staff() ran; checked next
		if ( self::stage_token_ok( $t ) ) {
			$m = get_transient( 'ae_oq_stg_' . $t );
			if ( is_array( $m ) && (int) $m['user'] === get_current_user_id() ) {
				self::unstage_all( array( $t ) );
			}
		}
		wp_send_json_success();
	}

	private static function unstage_all( array $tokens ) {
		$dir = self::stage_dir();
		foreach ( $tokens as $t ) {
			if ( self::stage_token_ok( $t ) ) {
				wp_delete_file( $dir . '/' . $t . '.bin' );
				delete_transient( 'ae_oq_stg_' . $t );
			}
		}
	}

	/** The parked files for an upload, in order, as name/mime/size/tmp (like uploaded_files()), or a WP_Error. */
	private static function staged_files( array $tokens, $order_id ) {
		$dir   = self::stage_dir();
		$out   = array();
		$total = 0;
		if ( count( $tokens ) > self::MAX_FILES ) {
			return new WP_Error( 'ae_pf_many', 'Please upload ' . self::MAX_FILES . ' files or fewer at a time.' );
		}
		foreach ( $tokens as $t ) {
			$m    = self::stage_token_ok( $t ) ? get_transient( 'ae_oq_stg_' . $t ) : false;
			$path = $dir . '/' . $t . '.bin';
			if ( ! is_array( $m ) || (int) $m['user'] !== get_current_user_id() || (int) $m['order'] !== (int) $order_id || ! is_file( $path ) ) {
				return new WP_Error( 'ae_pf_gone', 'One of the files is no longer on the server. Please remove it (×) and add it again.' );
			}
			$total += (int) $m['size'];
			$out[]  = array( 'name' => $m['name'], 'mime' => $m['mime'], 'size' => (int) $m['size'], 'tmp' => $path );
		}
		if ( ! $out ) {
			return new WP_Error( 'ae_pf_nofile', 'Choose a proof file first.' );
		}
		if ( $total > self::MAX_TOTAL ) {
			return new WP_Error( 'ae_pf_total', 'Those files add up to more than 100 MB. Please upload fewer or smaller files.' );
		}
		return $out;
	}

	private static function proof_row( $id, $order_id ) {
		global $wpdb;
		$t = self::t_proofs();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t} WHERE id = %d AND order_id = %d", (int) $id, (int) $order_id ) ); // phpcs:ignore WordPress.DB
	}

	/** The newest version (the one the customer can answer), or null. */
	private static function latest( array $proofs ) {
		$last = null;
		foreach ( $proofs as $p ) {
			if ( 'active' === $p->status ) {
				$last = $p;
			}
		}
		return $last;
	}

	private static function notes( $order_id ) {
		global $wpdb;
		$t = self::t_notes();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t} WHERE order_id = %d ORDER BY id ASC LIMIT 200", (int) $order_id ) ); // phpcs:ignore WordPress.DB
	}

	const MAX_PINS = 30;
	const INKS     = array( '#d63638', '#2271b1', '#1a7f37' ); // drawing colours: red (default), blue, green

	/**
	 * Marked spots sent with a change request (JSON in "pins"): each { p: page number in the viewer (0 = first page of
	 * the first file), x / y: where on that page (0-1 from the left / top), l: label such as "File 2, page 1", t: note }.
	 * Bad entries are dropped. Returns a clean list.
	 */
	private static function read_pins() {
		$raw  = isset( $_POST['pins'] ) ? json_decode( wp_unslash( (string) $_POST['pins'] ), true ) : null; // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- public form; every field is checked below
		$out  = array();
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		foreach ( array_slice( $raw, 0, self::MAX_PINS ) as $r ) {
			if ( ! is_array( $r ) || ! isset( $r['p'], $r['x'], $r['y'], $r['t'] ) ) {
				continue;
			}
			$t = mb_substr( sanitize_textarea_field( (string) $r['t'] ), 0, 500 );
			$x = (float) $r['x'];
			$y = (float) $r['y'];
			if ( '' === trim( $t ) || $x < 0 || $x > 1 || $y < 0 || $y > 1 ) {
				continue;
			}
			$one = array(
				'p' => max( 0, min( 999, (int) $r['p'] ) ),
				'x' => round( $x, 4 ),
				'y' => round( $y, 4 ),
				'l' => mb_substr( sanitize_text_field( (string) ( $r['l'] ?? '' ) ), 0, 40 ),
				't' => $t,
			);
			// A freehand drawing: up to 400 points on the page (0-1 each way) and one of the offered colours.
			if ( ! empty( $r['d'] ) && is_array( $r['d'] ) ) {
				$d = array();
				foreach ( array_slice( $r['d'], 0, 400 ) as $q ) {
					if ( is_array( $q ) && isset( $q[0], $q[1] ) && is_numeric( $q[0] ) && is_numeric( $q[1] ) ) {
						$d[] = array( round( max( 0, min( 1, (float) $q[0] ) ), 4 ), round( max( 0, min( 1, (float) $q[1] ) ), 4 ) );
					}
				}
				if ( count( $d ) > 1 ) {
					$one['d'] = $d;
					$one['c'] = in_array( $r['c'] ?? '', self::INKS, true ) ? $r['c'] : self::INKS[0];
				}
			}
			$out[] = $one;
		}
		return $out;
	}

	/** Marked spots of one proof version, numbered 1, 2, 3... in the order they were made. */
	private static function pins_of( array $notes, $proof_id ) {
		$out = array();
		foreach ( $notes as $n ) {
			if ( 'pin' === $n->kind && (int) $n->proof_id === (int) $proof_id && ! empty( $n->pin ) ) {
				$d = json_decode( (string) $n->pin, true );
				if ( is_array( $d ) ) {
					$one = array( 'n' => count( $out ) + 1, 'p' => (int) $d['p'], 'x' => (float) $d['x'], 'y' => (float) $d['y'], 'l' => (string) ( $d['l'] ?? '' ), 't' => (string) $n->body );
					if ( ! empty( $d['d'] ) && is_array( $d['d'] ) ) {
						$one['d'] = $d['d'];
						$one['c'] = in_array( $d['c'] ?? '', self::INKS, true ) ? $d['c'] : self::INKS[0];
					}
					$out[] = $one;
				}
			}
		}
		return $out;
	}

	/**
	 * Notes newest first. Notes saved together (one change request: its text and its marked spots) stay together and
	 * in their own order, so a request still reads top to bottom. $rows: array of [ note, html ] oldest first.
	 */
	private static function newest_first( array $rows ) {
		$groups = array();
		$last   = null;
		foreach ( $rows as $r ) {
			$k = (int) $r[0]->proof_id . '|' . $r[0]->author . '|' . $r[0]->created_gmt;
			if ( $k !== $last ) {
				$groups[] = array();
				$last     = $k;
			}
			$groups[ count( $groups ) - 1 ][] = $r[1];
		}
		$out = array();
		foreach ( array_reverse( $groups ) as $g ) {
			foreach ( $g as $html ) {
				$out[] = $html;
			}
		}
		return $out;
	}

	/** "Spot 2 (File 1, page 3)" for notes, emails and the order note. */
	private static function pin_label( $num, $label, $drawn = false ) {
		$bits = array_filter( array( $label, $drawn ? 'drawing' : '' ) );
		return 'Spot ' . (int) $num . ( $bits ? ' (' . implode( ', ', $bits ) . ')' : '' );
	}

	private static function add_note( $proof_id, $order_id, $author, $kind, $name, $body, $pin = null ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::t_notes(),
			array(
				'proof_id'    => (int) $proof_id,
				'order_id'    => (int) $order_id,
				'author'      => $author,
				'kind'        => $kind,
				'name'        => mb_substr( (string) $name, 0, 80 ),
				'body'        => (string) $body,
				'pin'         => $pin ? wp_json_encode( $pin ) : null,
				'created_gmt' => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/* ------------------------------------------------------------------ *
	 * Link and key
	 * ------------------------------------------------------------------ */

	const KEY_RE    = '(?:[A-Za-z0-9]{32}|[A-Za-z0-9]{1,20}-[A-Za-z0-9]{6})'; // old 32-character keys, or "62646-k7Qm2x"
	const CODE_CHARS = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789'; // no 0/O/o, 1/l/I look-alikes
	const BAD_LIMIT  = 20; // wrong proof links allowed per hour from one connection

	/**
	 * The order's proof key: the order number, a dash and a 6-character random code (e.g. "62646-k7Qm2x"), created the
	 * first time it is needed. Orders that already have a key keep it, so links already sent keep working.
	 */
	private static function key_for( WC_Order $order ) {
		$k = (string) $order->get_meta( self::KEY_META );
		if ( ! preg_match( '/^' . self::KEY_RE . '$/', $k ) ) {
			$num  = preg_replace( '/[^A-Za-z0-9]/', '', (string) $order->get_order_number() );
			$num  = '' !== $num ? substr( $num, 0, 20 ) : (string) $order->get_id();
			$code = '';
			$max  = strlen( self::CODE_CHARS ) - 1;
			for ( $i = 0; $i < 6; $i++ ) {
				$code .= self::CODE_CHARS[ random_int( 0, $max ) ];
			}
			$k = $num . '-' . $code;
			$order->update_meta_data( self::KEY_META, $k );
			$order->save();
		}
		return $k;
	}

	/**
	 * Guessing protection: every proof link or request that names a key that doesn't exist counts against the visitor's
	 * connection; after BAD_LIMIT in an hour, further proof links from it are refused until the hour is up.
	 */
	private static function too_many_bad() {
		return (int) get_transient( 'ae_pf_bad_' . md5( self::ip() ) ) >= self::BAD_LIMIT;
	}
	private static function count_bad() {
		$t = 'ae_pf_bad_' . md5( self::ip() );
		set_transient( $t, (int) get_transient( $t ) + 1, HOUR_IN_SECONDS );
	}

	public static function url_for( WC_Order $order ) {
		return home_url( '/proof/' . self::key_for( $order ) . '/' );
	}

	/** Finds the order for a key. Returns null for anything that is not a live order with exactly that key. */
	private static function order_by_key( $key ) {
		if ( ! is_string( $key ) || ! preg_match( '/^' . self::KEY_RE . '$/', $key ) || ! function_exists( 'wc_get_orders' ) ) {
			return null;
		}
		$found = wc_get_orders(
			array(
				'limit'      => 1,
				'type'       => 'shop_order',
				'status'     => array_merge( array_keys( wc_get_order_statuses() ), array( 'draft' ) ),
				'meta_query' => array( array( 'key' => self::KEY_META, 'value' => $key ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		$order = $found ? reset( $found ) : null;
		if ( ! $order instanceof WC_Order || ! hash_equals( (string) $order->get_meta( self::KEY_META ), $key ) ) {
			return null;
		}
		return $order;
	}

	private static function ip() {
		$ip = '';
		if ( ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		}
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		}
		return substr( $ip, 0, 45 );
	}

	/** A staff message for an email: line breaks become <br> with no raw newlines left, so the mail styling can't split
	    the shaded message box at a blank line (which pushed text like "Thanks!" outside the box). */
	private static function msg_html( $text ) {
		$text = trim( str_replace( array( "\r\n", "\r" ), "\n", (string) $text ) );
		$text = preg_replace( "/\n[ \t]*\n\s*/", "\n\n", $text ); // any run of blank lines = one blank line
		// WooCommerce runs every email through wpautop(), which turns two <br>s in a row into a new paragraph (closing the
		// shaded box). A blank line is written as <br>&nbsp;<br> instead: it looks the same and isn't split.
		return str_replace( array( "\n\n", "\n" ), array( '<br>&nbsp;<br>', '<br>' ), esc_html( $text ) );
	}

	/** Short date for the order preview's proof box: "11/30/26 4:50 pm". */
	private static function when_short( $gmt ) {
		$ts = $gmt ? strtotime( $gmt . ' UTC' ) : 0;
		return $ts ? wp_date( 'n/j/y g:i a', $ts ) : '';
	}

	private static function when( $gmt ) {
		$ts = $gmt ? strtotime( $gmt . ' UTC' ) : 0;
		return $ts ? wp_date( 'M j, Y g:i a', $ts ) : '';
	}

	/* ------------------------------------------------------------------ *
	 * Staff: upload, resend
	 * ------------------------------------------------------------------ */

	private static function staff() {
		check_ajax_referer( 'ae_oq', 'nonce' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
		}
	}

	public static function ajax_upload() {
		self::staff();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- staff() ran
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}
		// One or more files (the picker allows several). They all become one proof version. Normally they were already
		// uploaded to the site while staff filled in the rest ("staged"); older pages still post the files themselves.
		$tokens = isset( $_POST['staged'] ) ? (array) wp_unslash( $_POST['staged'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification,WordPress.Security.ValidatedSanitizedInput -- staff() ran; tokens are checked in staged_files()
		$list   = $tokens ? self::staged_files( $tokens, $id ) : self::uploaded_files();
		if ( is_wp_error( $list ) ) {
			wp_send_json_error( array( 'message' => $list->get_error_message() ) );
		}
		$to = '';
		if ( ! empty( $_POST['send'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$to = self::recipient( $order );
			if ( is_wp_error( $to ) ) {
				wp_send_json_error( array( 'message' => $to->get_error_message() . ' Nothing was uploaded.' ) );
			}
		}

		$existing = self::proofs( $id );
		$version  = $existing ? (int) end( $existing )->version + 1 : 1;
		$count    = count( $list );
		$stored   = array();
		foreach ( $list as $k => $f ) {
			$bytes = file_get_contents( $f['tmp'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			$label = 'Order ' . $order->get_order_number() . ' - Proof v' . $version . ( $count > 1 ? ' (' . ( $k + 1 ) . ' of ' . $count . ')' : '' ) . ' - ' . $f['name'];
			$up    = is_string( $bytes ) ? AE_OQ_GDrive::upload( $label, $f['mime'], $bytes ) : new WP_Error( 'ae_pf_read', 'the file could not be read' );
			unset( $bytes );
			if ( is_wp_error( $up ) || empty( $up['id'] ) ) {
				foreach ( $stored as $done ) {
					AE_OQ_GDrive::trash( $done['d'] ); // don't leave half an upload behind
				}
				wp_send_json_error( array( 'message' => 'Google Drive would not take ' . $f['name'] . ': ' . ( is_wp_error( $up ) ? $up->get_error_message() : 'unknown error' ) . '. Nothing was sent. (Check Settings > Google Drive.)' ) );
			}
			$stored[] = array( 'd' => (string) $up['id'], 'n' => mb_substr( $f['name'], 0, 190 ), 'm' => $f['mime'], 'b' => $f['size'] );
		}
		$first = array_shift( $stored );

		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t_proofs() . " SET status = 'superseded' WHERE order_id = %d AND status = 'active'", $id ) ); // phpcs:ignore WordPress.DB
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::t_proofs(),
			array(
				'order_id'    => $id,
				'version'     => $version,
				'drive_id'    => $first['d'],
				'file_name'   => $first['n'],
				'mime'        => $first['m'],
				'bytes'       => $first['b'],
				'files'       => $stored ? wp_json_encode( $stored ) : null,
				'status'      => 'active',
				'created_by'  => get_current_user_id(),
				'created_gmt' => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s' )
		);
		$proof_id = (int) $wpdb->insert_id;
		if ( ! $proof_id ) {
			wp_send_json_error( array( 'message' => 'The proof was saved to Drive but could not be recorded on the site. Please try again.' ) );
		}

		$message = isset( $_POST['message'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['message'] ) ), 0, 1000 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' !== $message ) {
			self::add_note( $proof_id, $id, 'staff', 'message', 'A&E Trophy', $message );
		}
		self::key_for( $order );
		AE_Order_Queue::proof_set( $order, 'sent', AE_Order_Queue::display_name( get_current_user_id() ), get_current_user_id(), false );
		AE_Order_Queue::proof_log( $id, 'Proof v' . $version . ' uploaded' . ( $count > 1 ? ' (' . $count . ' files)' : '' ), get_current_user_id() );

		if ( $tokens ) {
			self::unstage_all( $tokens );
		}
		$out = 'Proof v' . $version . ( $count > 1 ? ' (' . $count . ' files)' : '' ) . ' uploaded.';
		if ( $to ) {
			$out .= ' ' . self::send_all( $order, $version, $message, $to, $id, false, $count );
		} else { // "Send to" box unticked: on the proof page only, no email
			$out .= ' No email was sent.';
			$order->add_order_note( ( $version > 1 ? 'Revised proof (v' . $version : 'Proof (v1' ) . ( $count > 1 ? ', ' . $count . ' files' : '' ) . ') uploaded to the proof page by ' . AE_Order_Queue::display_name( get_current_user_id() ) . ' without emailing the customer.' . ( '' !== $message ? "\nMessage on the page: " . $message : '' ), 0, true );
		}
		wp_send_json_success( array( 'message' => $out ) );
	}

	public static function ajax_resend() {
		self::staff();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}
		$proofs = self::proofs( $id );
		$last   = self::latest( $proofs );
		if ( ! $last ) {
			wp_send_json_error( array( 'message' => 'There is no proof to send yet.' ) );
		}
		$to = self::recipient( $order );
		if ( is_wp_error( $to ) ) {
			wp_send_json_error( array( 'message' => $to->get_error_message() ) );
		}
		$res = self::send_all( $order, (int) $last->version, '', $to, $id, true );
		if ( 0 === strpos( $res, 'The email was not sent' ) ) {
			wp_send_json_error( array( 'message' => $res ) );
		}
		wp_send_json_success( array( 'message' => $res ) );
	}

	/** "Email message only": emails just the typed message (no proof, no link) to the addresses in the box. */
	public static function ajax_message() {
		self::staff();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}
		$message = isset( $_POST['message'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['message'] ) ), 0, 1000 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( '' === trim( $message ) ) {
			wp_send_json_error( array( 'message' => 'Type a message first.' ) );
		}
		$list = self::recipient( $order );
		if ( is_wp_error( $list ) ) {
			wp_send_json_error( array( 'message' => $list->get_error_message() ) );
		}
		$each = count( $list ) > 1 && isset( $_POST['how'] ) && 'each' === $_POST['how']; // phpcs:ignore WordPress.Security.NonceVerification
		$num  = $order->get_order_number();
		$h    = '<p>Hello,</p><p style="margin:0 0 16px;padding:10px 14px;border-left:4px solid #504c6a;background:#f7f7f7;">' . self::msg_html( $message ) . '</p>'
			. '<p>Please reply to this email if you have any questions.</p>';
		$ok   = array();
		$fail = array();
		foreach ( $each ? $list : array( $list ) as $to ) {
			AE_Order_Queue::mail_order( $order->get_id() );
			$sent = self::send_styled( implode( ', ', (array) $to ), 'A message about Order #' . $num, 'A message about your order', $h, self::sender_for( $order ) );
			AE_Order_Queue::mail_order( 0 );
			foreach ( (array) $to as $addr ) {
				if ( $sent ) {
					$ok[] = $addr;
				} else {
					$fail[] = $addr;
				}
			}
		}
		if ( ! $ok ) {
			wp_send_json_error( array( 'message' => 'The email was not sent: WordPress could not send it. Check your mail settings.' ) );
		}
		$how = count( $ok ) > 1 ? ( $each ? ' (separate emails)' : ' (one email to everyone)' ) : '';
		AE_Order_Queue::proof_log( $id, 'Message emailed to ' . implode( ', ', $ok ) . $how, get_current_user_id() );
		$note = 'Message emailed to ' . implode( ', ', $ok ) . $how . ' by ' . AE_Order_Queue::display_name( get_current_user_id() ) . ( $fail ? '. Could not send to: ' . implode( ', ', $fail ) : '' ) . ".\nMessage: " . $message;
		$order->add_order_note( $note, 0, true );
		wp_send_json_success( array( 'message' => 'The message was emailed to ' . implode( ', ', $ok ) . $how . '.' . ( $fail ? ' Could not send to: ' . implode( ', ', $fail ) . '.' : '' ) ) );
	}

	/* ------------------------------------------------------------------ *
	 * Emails (WooCommerce header and footer, like the other store emails)
	 * ------------------------------------------------------------------ */

	const MAX_TO = 10;

	/**
	 * The addresses typed in the staff box (commas, semicolons, spaces or new lines between them), or the order's
	 * billing email when the box was left empty. Duplicates are dropped. WP_Error when one is invalid or none is left.
	 */
	private static function recipient( WC_Order $order ) {
		$raw   = isset( $_POST['to'] ) ? trim( wp_unslash( (string) $_POST['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- staff() ran
		$parts = '' !== $raw ? preg_split( '/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) : array( (string) $order->get_billing_email() );
		$list  = array();
		$bad   = array();
		foreach ( $parts as $p ) {
			$p = trim( $p, " \t<>\"'" );
			if ( '' === $p ) {
				continue;
			}
			$e = sanitize_email( $p );
			if ( ! $e || ! is_email( $e ) ) {
				$bad[] = $p;
				continue;
			}
			if ( ! isset( $list[ strtolower( $e ) ] ) ) {
				$list[ strtolower( $e ) ] = $e;
			}
		}
		if ( $bad ) {
			return new WP_Error( 'ae_pf_bademail', 'This does not look like a valid email address: ' . implode( ', ', array_slice( $bad, 0, 3 ) ) . '.' );
		}
		if ( ! $list ) {
			return new WP_Error( 'ae_pf_noemail', 'Please enter an email address to send the link to.' );
		}
		if ( count( $list ) > self::MAX_TO ) {
			return new WP_Error( 'ae_pf_toomany', 'Please send to ' . self::MAX_TO . ' addresses or fewer at a time.' );
		}
		return array_values( $list );
	}

	/**
	 * Emails the proof link to every address in $list: on one email to everyone, or one email each
	 * (the "how" choice in the staff box; separate is the default). Logs it and returns a sentence for the toast.
	 */
	private static function send_all( WC_Order $order, $version, $message, array $list, $order_id, $again = false, $nfiles = 1 ) {
		$version = (int) $version;
		$revised = $version > 1;
		$each = count( $list ) > 1 && isset( $_POST['how'] ) && 'each' === $_POST['how']; // phpcs:ignore WordPress.Security.NonceVerification -- staff() ran
		$ok   = array();
		$fail = array();
		if ( $each ) {
			foreach ( $list as $to ) {
				$r = self::email_proof( $order, $revised, $message, $to );
				if ( is_wp_error( $r ) ) {
					$fail[] = $to;
				} else {
					$ok[] = $to;
				}
			}
		} else {
			$r = self::email_proof( $order, $revised, $message, $list );
			if ( is_wp_error( $r ) ) {
				$fail = $list;
			} else {
				$ok = $list;
			}
		}
		$how = count( $ok ) > 1 ? ( $each ? ' (separate emails)' : ' (one email to everyone)' ) : '';
		if ( $ok ) {
			AE_Order_Queue::proof_log( $order_id, 'Proof link emailed' . ( $again ? ' again' : '' ) . ' to ' . implode( ', ', $ok ) . $how, get_current_user_id() );
		}
		// Private order note for every send (first proof, revision, or the link emailed again).
		$nf   = (int) $nfiles > 1 ? ', ' . (int) $nfiles . ' files' : '';
		$what = $again ? 'Proof v' . $version . ' link emailed again' : ( $revised ? 'Revised proof (v' . $version . $nf . ') sent' : 'Proof (v1' . $nf . ') sent' );
		$note = $what . ' by ' . AE_Order_Queue::display_name( get_current_user_id() );
		if ( $ok ) {
			$note .= ' to ' . implode( ', ', $ok ) . $how . '.';
		}
		if ( $fail ) {
			$note .= ( $ok ? ' ' : ', but ' ) . 'the email could not be sent to ' . implode( ', ', $fail ) . '.';
		}
		if ( '' !== (string) $message ) {
			$note .= "\nMessage to the customer: " . $message;
		}
		$order->add_order_note( $note, 0, true );
		if ( ! $ok ) {
			return 'The email was not sent: WordPress could not send it. Check your mail settings.';
		}
		$out = 'The link was emailed to ' . implode( ', ', $ok ) . $how . '.';
		if ( $fail ) {
			$out .= ' Could not send to: ' . implode( ', ', $fail ) . '.';
		}
		return $out;
	}

	/**
	 * Sends a WooCommerce-styled email from the store's usual address (WooCommerce > Settings > Emails,
	 * orders@aetrophy.com). $from (optional): array( email, name ) - replies go to that person and the sender name shows
	 * theirs. The address itself stays the store's, because the Google account the site sends through may only send as
	 * addresses it's allowed to (Gmail would otherwise swap in its own).
	 */
	private static function send_styled( $to, $subject, $heading, $html, $from = null ) {
		if ( ! function_exists( 'WC' ) || ! WC()->mailer() ) {
			return false;
		}
		$mailer  = WC()->mailer();
		$headers = "Content-Type: text/html\r\n";
		$f_name  = null;
		if ( is_array( $from ) && ! empty( $from[0] ) && is_email( $from[0] ) ) {
			$email   = (string) $from[0];
			$name    = str_replace( array( "\r", "\n", '"' ), '', (string) ( $from[1] ?? '' ) );
			$headers .= 'Reply-To: ' . ( '' !== $name ? '"' . $name . '" ' : '' ) . '<' . $email . ">\r\n";
			// WooCommerce sets its own sender name while sending; this runs after it for this one email.
			$f_name = function ( $n ) use ( $name ) {
				return '' !== $name ? $name : $n;
			};
			add_filter( 'wp_mail_from_name', $f_name, 999 );
		}
		$ok = (bool) $mailer->send( $to, $subject, $mailer->wrap_message( $heading, $html ), $headers );
		if ( $f_name ) {
			remove_filter( 'wp_mail_from_name', $f_name, 999 );
		}
		return $ok;
	}

	/** The store's own address (WooCommerce > Settings > Emails "From" address, orders@aetrophy.com). */
	private static function store_email() {
		$e = (string) get_option( 'woocommerce_email_from_address' );
		return is_email( $e ) ? $e : 'orders@aetrophy.com';
	}

	/** Who a customer proof email comes from: the person who has the order claimed (null = the store's usual sender). */
	private static function sender_for( WC_Order $order ) {
		$uid = (int) $order->get_meta( '_ae_claimed_by' );
		$u   = $uid ? get_userdata( $uid ) : false;
		if ( ! $u || ! is_email( $u->user_email ) ) {
			return null;
		}
		$first = trim( (string) $u->first_name );
		return array( $u->user_email, ( '' !== $first ? $first : $u->display_name ) . ' at A&E Trophy' );
	}

	/** Several email buttons side by side (a table, so every email program lines them up). $list: array of [ url, label ]. */
	private static function buttons( array $list ) {
		$cells = '';
		foreach ( $list as $i => $b ) {
			$cells .= ( $i ? '<td style="width:12px;font-size:0;line-height:0;">&nbsp;</td>' : '' )
				. '<td align="center" bgcolor="#504c6a" style="border-radius:4px;background-color:#504c6a;">'
				. '<a href="' . esc_url( $b[0] ) . '" target="_blank" style="display:inline-block;padding:13px 24px;border-radius:4px;background-color:#504c6a;color:#ffffff;font-family:\'Helvetica Neue\',Helvetica,Roboto,Arial,sans-serif;font-size:16px;font-weight:bold;text-decoration:none;white-space:nowrap;">' . esc_html( $b[1] ) . '</a></td>';
		}
		return '<table role="presentation" align="center" border="0" cellpadding="0" cellspacing="0" style="margin:22px auto 6px;"><tr>' . $cells . '</tr></table>';
	}

	private static function button( $url, $label ) {
		return '<table role="presentation" align="center" border="0" cellpadding="0" cellspacing="0" style="margin:22px auto 6px;"><tr>'
			. '<td align="center" bgcolor="#504c6a" style="border-radius:4px;background-color:#504c6a;">'
			. '<a href="' . esc_url( $url ) . '" target="_blank" style="display:inline-block;padding:13px 28px;border-radius:4px;background-color:#504c6a;color:#ffffff;font-family:\'Helvetica Neue\',Helvetica,Roboto,Arial,sans-serif;font-size:16px;font-weight:bold;text-decoration:none;">' . esc_html( $label ) . '</a>'
			. '</td></tr></table>';
	}

	/**
	 * Emails the proof link. $to is one address or a list (one email with everyone on it); empty = the billing email.
	 */
	private static function email_proof( WC_Order $order, $revised, $message, $to = '' ) {
		$bill = (string) $order->get_billing_email();
		$to   = array_values( array_filter( (array) $to, 'is_email' ) );
		if ( ! $to && is_email( $bill ) ) {
			$to = array( $bill );
		}
		if ( ! $to ) {
			return new WP_Error( 'ae_pf_noemail', 'There is no valid email address to send to.' );
		}
				$num   = $order->get_order_number();
		$url   = self::url_for( $order );
		$h     = '<p>Hello,</p>';
		$h    .= '<p>' . ( $revised ? 'Your revised proof' : 'Your proof' ) . ' for Order #' . esc_html( $num ) . ' is ready for your review.</p>';
		if ( '' !== $message ) {
			$h .= '<p style="margin:0 0 16px;padding:10px 14px;border-left:4px solid #504c6a;background:#f7f7f7;">' . self::msg_html( $message ) . '</p>';
		}
		$h .= '<p>Please check names, spelling, dates, and numbers carefully. Once approved, your order goes to print exactly as shown, and we are not responsible for spelling or grammatical errors after approval.</p>'
			. '<p style="color:#b32d2e;font-weight:bold;">ANY ERRORS OVERLOOKED DURING ORDER REVIEW OR PROOF APPROVAL WILL BE CORRECTED AT THE CUSTOMER&rsquo;S EXPENSE.</p>'
			. '<p>When you are ready, open the review page to approve the proof or request changes.</p>';
		$h .= self::button( $url, 'Review your proof' );
		$h .= '<p style="font-size:12px;color:#757575;text-align:center;">If the button does not work, copy this link into your browser:<br>' . esc_html( $url ) . '</p>';
		AE_Order_Queue::mail_order( $order->get_id() ); // so the email gets its own line in the History
		$ok = self::send_styled(
			implode( ', ', $to ),
			( $revised ? 'Revised proof' : 'Your proof' ) . ' for Order #' . $num . ' is ready for review',
			$revised ? 'Your revised proof is ready' : 'Your proof is ready',
			$h,
			self::sender_for( $order )
		);
		AE_Order_Queue::mail_order( 0 );
		return $ok ? true : new WP_Error( 'ae_pf_mail', 'WordPress could not send the email. Check your mail settings.' );
	}

	/** Tells whoever has the order claimed that the customer answered; unclaimed orders go to the store's address. */
	private static function email_staff( WC_Order $order, $kind, $version, $name, $text ) {
		$to    = AE_Order_Queue::proof_alert_email( $order );
		$unc   = '' === $to;
		if ( $unc ) {
			$to = self::store_email();
		}
		$num   = $order->get_order_number();
		$who   = '' !== $name ? $name : 'The customer';
		$what  = 'approved' === $kind ? 'approved' : ( 'changes' === $kind ? 'asked for changes to' : 'sent a note about' );
		$h     = '<p>' . esc_html( $who ) . ' ' . $what . ' proof v' . (int) $version . ' on Order #' . esc_html( $num ) . ( 'approved' === $kind ? '. The Proof column now shows Approved.' : ':' ) . '</p>';
		if ( '' !== $text ) {
			$h .= '<p style="margin:0 0 16px;padding:10px 14px;border-left:4px solid #504c6a;background:#f7f7f7;">' . self::msg_html( $text ) . '</p>';
		}
		if ( $unc ) {
			$h .= '<p style="color:#7a4a00;">Nobody has this order claimed, so this went to ' . esc_html( $to ) . '. Claim the order to get these emails yourself.</p>';
		}
		$h    .= self::buttons( array( array( self::url_for( $order ), 'Proof Portal' ), array( AE_Order_Queue::board_preview_url( $order ), 'Open Order #' . $num ) ) );
		AE_Order_Queue::mail_order( $order->get_id() );
		self::send_styled(
			$to,
			( 'approved' === $kind ? 'Proof approved' : ( 'changes' === $kind ? 'Changes requested' : 'New note on proof' ) ) . ': Order #' . $num,
			'approved' === $kind ? 'Proof approved' : ( 'changes' === $kind ? 'Changes requested' : 'New note from the customer' ),
			$h,
			// Replying to this email goes straight to the customer (it still is sent from the store address).
			is_email( $order->get_billing_email() ) ? array( $order->get_billing_email(), trim( $order->get_formatted_billing_full_name() ) ) : null
		);
		AE_Order_Queue::mail_order( 0 );
	}

	/** Proof page (staff only): "Viewed N times" as a button that opens the list of every view time. */
	private static function views_button( $p ) {
		$n   = isset( $p->views ) ? (int) $p->views : 0;
		$tip = 'Customer visits to this version (staff visits and repeat visits within 10 minutes are not counted). Only A&amp;E staff see this.';
		if ( ! $n ) {
			return '<span class="ae-pf-views" title="' . $tip . '">&#128065; ' . self::views_text( $p, true ) . '</span>';
		}
		$log = isset( $p->view_log ) ? json_decode( (string) $p->view_log, true ) : array();
		$log = is_array( $log ) ? array_reverse( array_map( 'intval', $log ) ) : array();
		$li  = '';
		foreach ( $log as $ts ) {
			$li .= '<li>' . esc_html( wp_date( 'n/j/y g:i a', $ts ) ) . '</li>';
		}
		if ( ! $log && ! empty( $p->last_view ) ) {
			$li .= '<li>' . esc_html( self::when_short( $p->last_view ) ) . '</li>';
		}
		$missing = $n - max( count( $log ), $log ? 0 : ( empty( $p->last_view ) ? 0 : 1 ) );
		$foot    = $missing > 0 ? '<p class="ae-pf-vlist-note">' . ( 1 === $missing ? '1 earlier view' : $missing . ' earlier views' ) . ' from before view times were recorded.</p>' : '';
		return '<span class="ae-pf-vwrap"><button type="button" class="ae-pf-views ae-pf-vbtn" aria-expanded="false" title="' . $tip . ' Click to see when.">&#128065; ' . self::views_text( $p, true ) . ' &#9662;</button>'
			. '<span class="ae-pf-vlist" hidden><strong>Viewed</strong><ol reversed start="' . (int) $n . '">' . $li . '</ol>' . $foot . '</span></span>';
	}

	/* ------------------------------------------------------------------ *
	 * Staff view: the "Customer proof" box in the order preview
	 * ------------------------------------------------------------------ */

	private static function state_text( $p, $short = false ) {
		$at = $short ? self::when_short( $p->responded_gmt ) : self::when( $p->responded_gmt );
		if ( 'approved' === $p->response ) {
			return 'Approved by ' . ( $p->approver_name ? $p->approver_name : 'the customer' ) . ' on ' . $at;
		}
		if ( 'changes' === $p->response ) {
			return 'Changes requested ' . $at;
		}
		return 'Waiting for the customer';
	}

	public static function preview_html( WC_Order $order ) {
		$id = $order->get_id();
		$h  = '<div class="ae-oq-pf" style="margin-top:14px" data-order="' . (int) $id . '"' . ( '' === AE_Order_Queue::proof_alert_email( $order ) ? ' data-unclaimed="1"' : '' ) . '>';
		$gd = AE_OQ_GDrive::status();
		if ( ! $gd['ok'] ) {
			return $h . '<p class="ae-oq-pf-warn">Google Drive is not connected yet. Set it up under A&amp;E Trophy &rarr; Settings &rarr; Google Drive.</p></div>';
		}
		$proofs = self::proofs( $id );
		$last   = self::latest( $proofs );
		if ( $last ) {
			$cls  = 'approved' === $last->response ? 'is-approved' : ( 'changes' === $last->response ? 'is-changes' : 'is-wait' );
			$url  = self::url_for( $order );
			$h   .= '<p class="ae-oq-pf-state ' . $cls . '"><strong>Version ' . (int) $last->version . ' sent</strong> ' . esc_html( self::when_short( $last->created_gmt ) ) . ( count( self::files_of( $last ) ) > 1 ? ' (' . count( self::files_of( $last ) ) . ' files)' : '' ) . ' &middot; <span class="ae-oq-pf-views">' . self::views_text( $last, true ) . '</span> &middot; ' . esc_html( self::state_text( $last, true ) ) . '</p>';
			$h   .= '<div class="ae-oq-pf-link"><input type="text" class="ae-oq-pf-url" readonly value="' . esc_attr( $url ) . '" aria-label="Customer proof link">'
				. '<button type="button" class="button ae-oq-pf-copy">Copy link</button>'
				. '<a class="button" href="' . esc_url( $url ) . '" target="_blank" rel="noopener">Open</a>'
				. '<button type="button" class="button ae-oq-pf-resend" title="Sends the link to the address in the box below">Email link again</button></div>';
			$notes = self::notes( $id );
			if ( $notes ) {
				$h .= '<ul class="ae-oq-pf-notes">';
				$ver = array();
				foreach ( $proofs as $p ) {
					$ver[ (int) $p->id ] = (int) $p->version;
				}
				$pnum = array();
				$rows = array();
				foreach ( $notes as $n ) {
					if ( '(See the marked spots on the proof.)' === $n->body ) {
						continue; // placeholder from before 5.5.2
					}
					$who = 'staff' === $n->author ? 'A&E Trophy' : ( $n->name ? $n->name : 'Customer' );
					$tag = 'changes' === $n->kind ? ' <em class="ae-oq-pf-tag is-changes">changes requested</em>' : ( 'approval' === $n->kind ? ' <em class="ae-oq-pf-tag is-approved">approved</em>' : '' );
					if ( 'pin' === $n->kind ) {
						$pnum[ (int) $n->proof_id ] = ( $pnum[ (int) $n->proof_id ] ?? 0 ) + 1;
						$pd  = json_decode( (string) $n->pin, true );
						$tag = ' <em class="ae-oq-pf-tag is-changes">&#128205; ' . esc_html( self::pin_label( $pnum[ (int) $n->proof_id ], is_array( $pd ) ? (string) ( $pd['l'] ?? '' ) : '', is_array( $pd ) && ! empty( $pd['d'] ) ) ) . '</em>';
					}
					$rows[] = array( $n, '<li class="' . ( 'staff' === $n->author ? 'is-staff' : 'is-customer' ) . '"><span class="ae-oq-pf-by">' . esc_html( $who ) . $tag . ' &middot; v' . ( isset( $ver[ (int) $n->proof_id ] ) ? (int) $ver[ (int) $n->proof_id ] : '?' ) . ' &middot; ' . esc_html( self::when_short( $n->created_gmt ) ) . '</span>'
						. '<span class="ae-oq-pf-txt">' . nl2br( esc_html( $n->body ) ) . '</span></li>' );
				}
				$h .= implode( '', array_slice( self::newest_first( $rows ), 0, 40 ) ) . '</ul>';
			}
		} else {
			$h .= '<p class="ae-oq-muted">No proof has been uploaded for this order yet.</p>';
		}
		$h .= '<div class="ae-oq-pf-up">'
			. '<input type="file" class="ae-oq-pf-file" multiple hidden accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" aria-label="Proof files (you can choose several)">'
			. '<ul class="ae-oq-pf-flist"></ul>'
			. '<div class="ae-oq-pf-pickrow"><button type="button" class="button ae-oq-pf-add">Choose files&hellip;</button>'
			. '<textarea class="ae-oq-pf-msg" rows="1" maxlength="1000" placeholder="Optional message to the customer"></textarea></div>'
			. '<div class="ae-oq-pf-modes"><label title="Save the proof to the proof page and email the customer a link to review and approve it"><input type="radio" name="ae-oq-pf-mode-' . (int) $order->get_id() . '" class="ae-oq-pf-mode" value="email" checked> Upload and email for approval</label>'
			. '<label title="Save the proof to the proof page without emailing anyone"><input type="radio" name="ae-oq-pf-mode-' . (int) $order->get_id() . '" class="ae-oq-pf-mode" value="only"> Upload only</label>'
			. '<label title="Email just the message typed above, with no proof or link"><input type="radio" name="ae-oq-pf-mode-' . (int) $order->get_id() . '" class="ae-oq-pf-mode" value="msg"> Email message only</label></div>'
			. '<div class="ae-oq-pf-mailrow"><input type="text" class="ae-oq-pf-to" value="' . esc_attr( implode( ', ', AE_OQ_Secondary::all( $order ) ) ) . '" placeholder="customer@example.com, other@example.com" autocomplete="off" spellcheck="false" inputmode="email" title="Separate multiple emails with a comma" aria-label="Email addresses to send to (separate multiple with commas)">'
			. '<button type="button" class="button button-primary ae-oq-pf-send">' . ( $last ? 'Send revised proof' : 'Send proof' ) . '</button></div>'
			. '<div class="ae-oq-pf-howrow" hidden><span>Multiple addresses:</span>'
			. '<label><input type="radio" name="ae-oq-pf-how-' . (int) $order->get_id() . '" class="ae-oq-pf-how" value="together" checked> One email to everyone</label>'
			. '<label><input type="radio" name="ae-oq-pf-how-' . (int) $order->get_id() . '" class="ae-oq-pf-how" value="each"> Separate email to each</label></div>'
			. '</div></div>';
		return $h;
	}

	/* ------------------------------------------------------------------ *
	 * Customer page: /proof/<key>/
	 * ------------------------------------------------------------------ */

	public static function route() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$bas = trailingslashit( (string) ( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' ) );
		if ( ! preg_match( '#^' . preg_quote( $bas, '#' ) . 'proof/(' . self::KEY_RE . ')/?$#', $uri, $m ) ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'Referrer-Policy: no-referrer', true );
		header( 'X-Content-Type-Options: nosniff', true );

		if ( self::too_many_bad() ) {
			wp_die( 'Too many proof links that don&rsquo;t exist were tried from this connection. Please wait an hour, or call A&amp;E Trophy at ' . esc_html( self::PHONE ) . '.', 'Please wait', array( 'response' => 429 ) );
		}
		$order = self::order_by_key( $m[1] );
		if ( ! $order ) {
			self::count_bad();
			wp_die( 'This proof link is not valid. Please contact A&amp;E Trophy at ' . esc_html( self::PHONE ) . '.', 'Proof not found', array( 'response' => 404 ) );
		}
		self::maybe_install();
		$proofs = self::proofs( $order->get_id() );

		if ( isset( $_GET['file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			self::stream( $order, absint( $_GET['file'] ), isset( $_GET['n'] ) ? absint( $_GET['n'] ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		$want = isset( $_GET['v'] ) ? absint( $_GET['v'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		self::render_page( $order, $m[1], $proofs, $want );
		exit;
	}

	/** Sends the proof file through this site (never a Drive link). */
	private static function stream( WC_Order $order, $proof_id, $n = 0 ) {
		$p     = $proof_id ? self::proof_row( $proof_id, $order->get_id() ) : null;
		$files = $p ? self::files_of( $p ) : array();
		if ( ! isset( $files[ $n ] ) ) {
			wp_die( 'This proof could not be found.', 'Proof not found', array( 'response' => 404 ) );
		}
		$f    = $files[ $n ];
		$p    = (object) array( 'mime' => $f['mime'], 'file_name' => $f['file_name'] );
		$data = AE_OQ_GDrive::download( $f['drive_id'] );
		if ( is_wp_error( $data ) ) {
			wp_die( 'The proof could not be loaded right now. Please try again in a moment, or call ' . esc_html( self::PHONE ) . '.', 'Proof unavailable', array( 'response' => 502 ) );
		}
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		status_header( 200 );
		header( 'Content-Type: ' . $p->mime );
		header( 'Content-Disposition: inline; filename="' . str_replace( '"', '', sanitize_file_name( $p->file_name ) ) . '"' );
		header( 'Content-Length: ' . strlen( $data ) );
		header( 'Cache-Control: private, no-store, max-age=0' );
		echo $data; // phpcs:ignore WordPress.Security.EscapeOutput -- the proof file itself (PDF/JPG/PNG)
		exit;
	}

	private static function render_page( WC_Order $order, $key, array $proofs, $want ) {
		$num    = $order->get_order_number();
		$latest = self::latest( $proofs );
		$sel    = $latest;
		foreach ( $proofs as $p ) {
			if ( $want && (int) $p->id === (int) $want ) {
				$sel = $p;
			}
		}
		$base    = self::url_for( $order );
		$is_last = $sel && $latest && (int) $sel->id === (int) $latest->id;
		$logo    = (string) get_option( 'woocommerce_email_header_image' );
		$mtime   = static function ( $f ) {
			$p = plugin_dir_path( AE_OQ_FILE ) . 'assets/' . $f;
			return file_exists( $p ) ? (int) filemtime( $p ) : 1;
		};

		// Banner.
		$banner = '';
		$bcls   = 'is-wait';
		if ( ! $sel ) {
			$banner = 'Your proof is not ready yet. We will email you as soon as it is.';
		} elseif ( ! $is_last ) {
			$bcls   = 'is-old';
			$banner = 'This is an earlier version (version ' . (int) $sel->version . '). The newest version is version ' . (int) $latest->version . '.';
		} elseif ( 'approved' === $sel->response ) {
			$bcls   = 'is-ok';
			$banner = 'You approved this proof' . ( $sel->approver_name ? ' (' . $sel->approver_name . ')' : '' ) . ' on ' . self::when( $sel->responded_gmt ) . '. Thank you! Your order is now in our production queue and will be completed by the due date noted on your invoice.';
		} elseif ( 'changes' === $sel->response ) {
			$bcls   = 'is-changes';
			$banner = 'You have requested changes. We are working on a revised proof and will email you when it is ready.';
		} else {
			$banner = 'Please review your proof below, then approve it or request changes.';
		}

		$o  = '<!doctype html><html lang="en"><head><meta charset="utf-8">';
		$o .= '<meta name="viewport" content="width=device-width, initial-scale=1">';
		$o .= '<meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer">';
		$o .= '<title>' . esc_html( 'Proof for Order #' . $num . ' | A&E Trophy' ) . '</title>';
		$o .= '<style>' . self::css() . '</style></head><body>';
		$o .= '<header class="ae-pf-top"><a href="' . esc_url( home_url( '/' ) ) . '" title="Go to the A&amp;E Trophy website">' . ( $logo ? '<img src="' . esc_url( $logo ) . '" alt="A&amp;E Trophy">' : '<span>A&amp;E Trophy</span>' ) . '</a></header>';
		$o .= '<main id="ae-pf-root" data-ajax="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-key="' . esc_attr( $key ) . '" data-proof="' . ( $sel ? (int) $sel->id : 0 ) . '"' . ( $sel && ! self::staff_viewer() ? ' data-count="1"' : '' ) . ( self::staff_viewer() ? ' data-delnonce="' . esc_attr( wp_create_nonce( 'ae_oq_pf_del' ) ) . '"' : '' ) . '>';
		$o .= '<div class="ae-pf-title"><h1>Proof for Order #' . esc_html( $num ) . '</h1>' . ( $sel && self::staff_viewer() ? self::views_button( $sel ) : '' ) . '</div>';
		$o .= '<div class="ae-pf-banner ' . $bcls . '">' . esc_html( $banner ) . '</div>';

		if ( $sel ) {
			$type  = 'application/pdf' === $sel->mime ? 'pdf' : 'image';
			$src   = $base . '?file=' . (int) $sel->id;
			$flist = array();
			$links = array();
			foreach ( self::files_of( $sel ) as $k => $f ) {
				$u       = $src . ( $k ? '&n=' . $k : '' );
				$flist[] = array( 't' => 'application/pdf' === $f['mime'] ? 'pdf' : 'image', 's' => $u, 'n' => $f['file_name'], 'b' => isset( $f['bytes'] ) ? (int) $f['bytes'] : 0 );
				$links[] = '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">' . esc_html( $f['file_name'] ) . '</a>';
			}
			$multi  = count( $flist ) > 1;
			$canpin = $is_last && 'approved' !== $sel->response; // customers mark spots only on the newest version, before approval
			$pins   = self::pins_of( self::notes( $order->get_id() ), $sel->id );
			$o   .= '<section class="ae-pf-card is-view" id="ae-pf-viewcard"><div class="ae-pf-tools"><strong>Version ' . (int) $sel->version . '</strong><span class="ae-pf-sp"></span>'
				. ( $multi ? '' : '<a class="ae-pf-newtab" href="' . esc_url( $src ) . '" target="_blank" rel="noopener">Open in a new tab</a>' )
				. '</div>'
				. ( $multi ? '<p class="ae-pf-files">This proof has ' . count( $flist ) . ' files, shown one after another below. Open one in a new tab: ' . implode( ' &middot; ', $links ) . '</p>' : '' )
				. '<div class="ae-pf-above">' . ( $canpin ? '<div class="ae-pf-pinbar"><button type="button" id="ae-pf-pinbtn" class="ae-pf-pinbtn" aria-pressed="false"><span class="ae-pf-l">&#128205; Mark a spot on the proof</span><span class="ae-pf-s">&#128205; Spot</span></button>'
					. '<button type="button" id="ae-pf-drawbtn" class="ae-pf-pinbtn" aria-pressed="false"><span class="ae-pf-l">&#128396;&#65039; Draw on the proof</span><span class="ae-pf-s">&#128396;&#65039; Draw</span></button>'
					. '<span id="ae-pf-inks" class="ae-pf-inks" hidden><button type="button" data-ink="#d63638" aria-pressed="true" title="Red" aria-label="Red marker" style="background:#d63638"></button><button type="button" data-ink="#2271b1" aria-pressed="false" title="Blue" aria-label="Blue marker" style="background:#2271b1"></button><button type="button" data-ink="#1a7f37" aria-pressed="false" title="Green" aria-label="Green marker" style="background:#1a7f37"></button></span>'
					. '<span id="ae-pf-pinhelp" class="ae-pf-pinhelp"></span></div>' : '' )
				. '<p class="ae-pf-hint"><span class="ae-pf-hint-touch"><span class="ae-pf-l">Pinch with two fingers or double-tap to zoom.</span><span class="ae-pf-s">Pinch to zoom.</span></span></p>'
				. '<div class="ae-pf-btns"><span class="ae-pf-zoom"><button type="button" id="ae-pf-zout" aria-label="Zoom out" title="Zoom out">&minus;</button><button type="button" id="ae-pf-zlbl" class="is-txt" title="Fit to width">100%</button><button type="button" id="ae-pf-zin" aria-label="Zoom in" title="Zoom in">+</button></span>'
				. '<button type="button" id="ae-pf-fitp" class="is-txt is-on" title="Show the whole page">Whole page</button>'
				. '<button type="button" id="ae-pf-fitw" class="is-txt" title="Make the page as wide as the viewer">Fit width</button>'
				. '<button type="button" id="ae-pf-full" class="is-txt" title="Fill the screen (Esc to close)">Full screen</button></div>' . '</div>'
				. '<div id="ae-pf-viewer" data-type="' . esc_attr( $type ) . '" data-src="' . esc_url( $src ) . '" data-files="' . esc_attr( wp_json_encode( $flist ) ) . '" data-pins="' . esc_attr( wp_json_encode( $pins ) ) . '" data-canpin="' . ( $canpin ? '1' : '' ) . '" data-lib="' . esc_url( plugins_url( 'assets/pdfjs/', AE_OQ_FILE ) ) . '">'
				. '<div class="ae-pf-frame"><p class="ae-pf-note">Loading your proof&hellip;</p><div class="ae-pf-prog is-wait" role="progressbar" aria-label="Loading your proof" aria-valuemin="0" aria-valuemax="100"><div class="ae-pf-prog-bar"></div></div><p class="ae-pf-prog-txt"></p><div class="ae-pf-pages"></div></div></div></section>';

			$staff = self::staff_viewer();
			if ( count( $proofs ) > 1 || $staff ) {
				$o .= '<p class="ae-pf-vers">Versions: ';
				$bits = array();
				foreach ( $proofs as $p ) {
					$lbl  = 'v' . (int) $p->version . ( $latest && (int) $p->id === (int) $latest->id ? ' (newest)' : '' );
					$bit  = (int) $p->id === (int) $sel->id ? '<strong>' . esc_html( $lbl ) . '</strong>' : '<a href="' . esc_url( $base . '?v=' . (int) $p->id ) . '">' . esc_html( $lbl ) . '</a>';
					if ( $staff ) { // A&E staff only: delete this version
						$bit .= '<button type="button" class="ae-pf-del" data-id="' . (int) $p->id . '" data-v="' . (int) $p->version . '" title="Delete version ' . (int) $p->version . ' (staff only)" aria-label="Delete version ' . (int) $p->version . '">&times;</button>';
					}
					$bits[] = '<span class="ae-pf-ver">' . $bit . '</span>';
				}
				$o .= implode( ' &middot; ', $bits ) . '</p>';
				if ( $staff ) {
					$o .= '<p class="ae-pf-staffnote">You are signed in as A&amp;E staff, so you can delete versions with the red &times;. Customers do not see this.</p>';
				}
			}

			if ( ! $is_last ) {
				$o .= '<section class="ae-pf-card ae-pf-oldnote"><h2>You are viewing an earlier version</h2>'
					. '<p>This is version ' . (int) $sel->version . '. To approve your proof or request more changes, please open the newest version (version ' . (int) $latest->version . ').</p>'
					. '<div class="ae-pf-row"><a class="ae-pf-btn" href="' . esc_url( $base ) . '">View the newest version</a></div></section>';
			}
			if ( $is_last && 'approved' !== $sel->response ) {
				$o .= '<div class="ae-pf-grid"><section class="ae-pf-card"><h2>Approve this proof</h2>'
					. '<p>Please check names, spelling, dates, and numbers carefully. Once approved, your order goes to print exactly as shown, and we are not responsible for spelling or grammatical errors after approval.</p>'
					. '<p class="ae-pf-warnline">ANY ERRORS OVERLOOKED DURING ORDER REVIEW OR PROOF APPROVAL WILL BE CORRECTED AT THE CUSTOMER&rsquo;S EXPENSE.</p>'
					. '<label class="ae-pf-lbl" for="ae-pf-name">Enter your name and press &lsquo;Approve proof&rsquo; to accept the proof as shown</label><input type="text" id="ae-pf-name" maxlength="80" autocomplete="name">'
					. '<div class="ae-pf-row"><button type="button" class="ae-pf-btn is-go" data-act="approve" data-msg="ae-pf-msg1">Approve proof</button></div><p id="ae-pf-msg1" class="ae-pf-msg" hidden></p></section>';
				$o .= '<section class="ae-pf-card"><h2>Request changes</h2>'
					. '<p>Note any corrections or adjustments needed here. Significant changes differing from the original order request may incur a $5 fee per additional proof.</p>'
					. '<textarea id="ae-pf-text" rows="5" aria-label="Tell us what to change" maxlength="2000" placeholder="For example: please change &ldquo;Jon&rdquo; to &ldquo;John&rdquo; on the second line."></textarea>'
					. '<input type="text" id="ae-pf-hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;height:0;width:0;opacity:0">'
					. '<div id="ae-pf-pinbox" class="ae-pf-pinbox" hidden><strong>Marked spots on the proof</strong><ol id="ae-pf-pinlist"></ol></div>'
					. '<div class="ae-pf-row"><button type="button" class="ae-pf-btn is-alt" data-act="changes" data-msg="ae-pf-msg2">Request changes</button><p class="ae-pf-pintip">Tip: use &ldquo;&#128205; Mark a spot&rdquo; or &ldquo;&#128396;&#65039; Draw on the proof&rdquo; above the proof window to pinpoint corrections</p></div><p id="ae-pf-msg2" class="ae-pf-msg" hidden></p></section></div>';
			}
		}

		$notes   = self::notes( $order->get_id() );
		$staffer = self::staff_viewer();
		if ( $notes || ( $staffer && $sel ) ) {
			$ver = array();
			foreach ( $proofs as $p ) {
				$ver[ (int) $p->id ] = (int) $p->version;
			}
			$o .= '<section class="ae-pf-card"><h2>Notes</h2>';
			if ( $staffer && $sel ) {
				// Staff only: add a note to the version being viewed (the customer sees it as from A&E Trophy; no email goes out).
				$o .= '<div class="ae-pf-addnote"><textarea id="ae-pf-staffnote" rows="2" maxlength="2000" placeholder="Add a note to version ' . (int) $sel->version . ' (only A&amp;E staff see this box; the customer will see the note, but is not emailed)"></textarea>'
					. '<div class="ae-pf-row"><button type="button" class="ae-pf-btn" id="ae-pf-addnote-btn">Add note</button></div><p id="ae-pf-msg-note" class="ae-pf-msg" hidden></p></div>';
			}
			$o .= '<ul class="ae-pf-notes">';
			$pnum = array();
			$rows = array();
			foreach ( $notes as $n ) {
				if ( '(See the marked spots on the proof.)' === $n->body ) {
					continue; // placeholder from before 5.5.2
				}
				$mine = 'customer' === $n->author;
				$tag  = 'changes' === $n->kind ? ' &middot; changes requested' : ( 'approval' === $n->kind ? ' &middot; approved' : '' );
				if ( 'pin' === $n->kind ) {
					$pnum[ (int) $n->proof_id ] = ( $pnum[ (int) $n->proof_id ] ?? 0 ) + 1;
					$pd  = json_decode( (string) $n->pin, true );
					$tag = ' &middot; &#128205; ' . esc_html( self::pin_label( $pnum[ (int) $n->proof_id ], is_array( $pd ) ? (string) ( $pd['l'] ?? '' ) : '', is_array( $pd ) && ! empty( $pd['d'] ) ) );
				}
				$x      = $staffer ? '<button type="button" class="ae-pf-ndel" data-note="' . (int) $n->id . '" title="Delete this note (staff only)" aria-label="Delete this note">&times;</button>' : '';
				$rows[] = array( $n, '<li class="' . ( $mine ? 'is-you' : 'is-us' ) . ( $staffer ? ' has-x' : '' ) . '">' . $x . '<span class="ae-pf-by">' . ( $mine ? 'You' : 'A&amp;E Trophy' ) . $tag . ' &middot; version ' . ( isset( $ver[ (int) $n->proof_id ] ) ? (int) $ver[ (int) $n->proof_id ] : '?' ) . ' &middot; ' . esc_html( self::when( $n->created_gmt ) ) . '</span>'
					. '<span class="ae-pf-txt">' . nl2br( esc_html( $n->body ) ) . '</span></li>' );
			}
			$o .= implode( '', self::newest_first( $rows ) ) . '</ul></section>';
		}

		$contact = AE_Order_Queue::proof_alert_email( $order );
		$o .= '</main><footer class="ae-pf-foot">Questions? Call A&amp;E Trophy at ' . esc_html( self::PHONE ) . ( '' !== $contact ? ' or email us at <a href="mailto:' . esc_attr( $contact ) . '">' . esc_html( $contact ) . '</a>' : '.' ) . '</footer>';
		if ( $sel ) {
			$o .= '<script src="' . esc_url( plugins_url( 'assets/proof-viewer.js', AE_OQ_FILE ) . '?ver=' . $mtime( 'proof-viewer.js' ) ) . '" defer></script>';
		}
		$o .= '<script src="' . esc_url( plugins_url( 'assets/proof-page.js', AE_OQ_FILE ) . '?ver=' . $mtime( 'proof-page.js' ) ) . '" defer></script>';
		$o .= '</body></html>';

		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		echo $o; // phpcs:ignore WordPress.Security.EscapeOutput -- every dynamic value above is escaped where it is added
	}

	private static function css() {
		// Text boxes are 16px on phones so an iPhone doesn't zoom the page in when one is tapped.
		return '@media(max-width:700px){input,textarea,select{font-size:16px !important}}body{margin:0;background:#f0f0f3;color:#1d2327;font:16px/1.5 "Helvetica Neue",Helvetica,Roboto,Arial,sans-serif}'
			. '.ae-pf-top{background:#fff;border-bottom:1px solid #dcdcde;padding:14px 16px;text-align:center;font-weight:700;color:#504c6a}.ae-pf-title{display:flex;flex-wrap:wrap;align-items:center;gap:6px 14px;margin:6px 0 14px}.ae-pf-title h1{margin:0}.ae-pf-views{padding:5px 10px;border-radius:999px;background:#fff;border:1px solid #dcdcde;color:#3c434a;font-size:13px;font-weight:600;white-space:nowrap;font-family:inherit;line-height:1.4}.ae-pf-vbtn{cursor:pointer}.ae-pf-vbtn:hover{border-color:#504c6a}.ae-pf-vwrap{position:relative;display:inline-block}.ae-pf-vlist{position:absolute;left:0;top:calc(100% + 6px);z-index:50;min-width:200px;max-height:320px;overflow:auto;padding:10px 14px;background:#fff;border:1px solid #dcdcde;border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.14);font-size:13px;color:#3c434a}.ae-pf-vlist[hidden]{display:none}.ae-pf-vlist ol{margin:6px 0 0;padding-left:22px}.ae-pf-vlist li{padding:2px 0;white-space:nowrap}.ae-pf-vlist-note{margin:6px 0 0;color:#787c82;font-size:12px}@media(max-width:700px){.ae-pf-views{font-size:12px}}.ae-pf-top img{display:block;max-height:84px;width:auto;max-width:80vw}@media(max-width:700px){.ae-pf-top img{max-height:70px}}.ae-pf-top a{display:inline-block;color:inherit;text-decoration:none}'
			. 'main{max-width:none;width:85%;box-sizing:border-box;margin:0 auto;padding:14px clamp(8px,1.5vw,24px) 30px}h1{font-size:24px;margin:6px 0 14px;color:#2c2a3d}h2{font-size:18px;margin:0 0 8px;color:#2c2a3d}'
			. '.ae-pf-banner{padding:12px 16px;border-radius:8px;margin:0 0 14px;font-weight:600;background:#e8e6f3;color:#2c2a3d}.ae-pf-banner.is-ok{background:#dff3e4;color:#14582a}.ae-pf-banner.is-changes{background:#fff0d6;color:#7a4a00}.ae-pf-banner.is-old{background:#eceff1;color:#3c434a}'
			. '.ae-pf-card{background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:16px;margin:0 0 14px}'
			. '.ae-pf-tools{display:flex;flex-wrap:wrap;align-items:center;gap:8px 10px;margin:0 0 10px}.ae-pf-sp{flex:1 1 auto}.ae-pf-btns button{min-width:36px;height:36px;border:1px solid #c3c4c7;border-radius:6px;background:#fff;color:#2c2a3d;font-size:20px;line-height:1;cursor:pointer}.ae-pf-btns button:hover{border-color:#504c6a}.ae-pf-btns button.is-txt{padding:0 10px;font-size:14px}.ae-pf-btns button.is-on{background:#504c6a;border-color:#504c6a;color:#fff}.ae-pf-zoom{display:inline-flex;gap:4px}#ae-pf-zlbl{min-width:58px}.ae-pf-tools a{color:#504c6a;font-size:14px}.ae-pf-card.is-view{padding:10px}.ae-pf-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,420px),1fr));gap:0 14px;align-items:start}.ae-pf-notes{max-width:1000px}'
			. '.ae-pf-frame{position:relative;overflow:auto;background:#e3e3e8;border-radius:6px;padding:8px;max-height:calc(100vh - 120px);min-height:120px;-webkit-overflow-scrolling:touch;touch-action:pan-x pan-y}.ae-pf-frame.can-pan{cursor:grab}.ae-pf-frame.is-panning{cursor:grabbing;user-select:none}.ae-pf-pages canvas{display:block;margin:0 auto 10px;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.25)}.ae-pf-img{display:block;margin:0 auto;max-width:none;height:auto;background:#fff}.ae-pf-note{margin:10px;text-align:center;color:#50575e}'
			. '.ae-pf-prog{position:relative;width:min(320px,80%);height:8px;margin:4px auto 0;border-radius:999px;background:#c9c9d3;overflow:hidden}.ae-pf-prog[hidden],.ae-pf-prog-txt[hidden]{display:none}.ae-pf-prog-bar{height:100%;width:0;border-radius:inherit;background:#504c6a;transition:width .2s ease}.ae-pf-prog.is-wait .ae-pf-prog-bar{position:absolute;width:35%;animation:aePfSlide 1.2s ease-in-out infinite alternate}@keyframes aePfSlide{from{left:0}to{left:65%}}.ae-pf-prog-txt{margin:6px 10px 12px;text-align:center;color:#646970;font-size:12px;min-height:1em}'
			. '.ae-pf-ztip{position:absolute;top:0;right:0;bottom:0;left:0;z-index:5;display:flex;align-items:flex-start;justify-content:center;background:rgba(0,0,0,.35);border-radius:6px;pointer-events:none;opacity:0;transition:opacity .25s;will-change:opacity}.ae-pf-ztip.is-on{opacity:1}.ae-pf-ztip span{background:rgba(0,0,0,.78);color:#fff;padding:12px 22px;border-radius:8px;font-size:18px;font-weight:600}.ae-pf-hint{margin:0 0 8px;font-size:13px;color:#646970}.ae-pf-vers{margin:-4px 0 14px;font-size:14px}.ae-pf-vers a{color:#504c6a}'
			. '.ae-pf-lbl{display:block;font-weight:600;margin:10px 0 4px}textarea#ae-pf-text{margin-top:10px}input[type=text],textarea{display:block;margin:0;width:100%;box-sizing:border-box;padding:10px;border:1px solid #8c8f94;border-radius:6px;font:inherit}'
			. '.ae-pf-chk{display:flex;gap:10px;align-items:flex-start;margin:12px 0}.ae-pf-chk input{margin-top:5px;width:18px;height:18px}'
			. '.ae-pf-row{display:flex;flex-wrap:wrap;gap:10px;margin-top:10px}.ae-pf-btn{appearance:none;border:0;border-radius:6px;padding:13px 22px;font:700 16px/1 "Helvetica Neue",Helvetica,Roboto,Arial,sans-serif;cursor:pointer;color:#fff;background:#504c6a}.ae-pf-btn.is-go{background:#1a7f37}.ae-pf-btn.is-alt{background:#b26200}.ae-pf-btn.is-ghost{background:#fff;color:#504c6a;border:1px solid #504c6a}.ae-pf-btn:disabled{opacity:.55;cursor:default}'
			. '.ae-pf-msg{margin:10px 0 0;font-weight:600}.ae-pf-msg.is-ok{color:#14582a}.ae-pf-msg.is-bad{color:#b32d2e}'
			. '.ae-pf-notes{list-style:none;margin:0;padding:0}.ae-pf-notes li{margin:0 0 10px;padding:10px 12px;border-radius:8px;background:#f6f7f7}.ae-pf-notes li.has-x{position:relative;padding-left:30px}.ae-pf-ndel{position:absolute;left:6px;top:7px;width:20px;height:20px;padding:0;border:0;border-radius:50%;background:none;color:#b32d2e;font-size:18px;line-height:18px;cursor:pointer}.ae-pf-ndel:hover{background:#b32d2e;color:#fff}.ae-pf-addnote{margin:0 0 14px}.ae-pf-quote{margin:0 0 12px;padding:8px 12px;border-left:3px solid #c3c4c7;background:#f6f7f7;white-space:pre-line;overflow-wrap:anywhere}.ae-pf-addnote textarea{width:100%;box-sizing:border-box}.ae-pf-notes li.is-you{background:#eef0fb}.ae-pf-by{display:block;font-size:12px;color:#646970;margin-bottom:2px}.ae-pf-txt{display:block;overflow-wrap:anywhere}'
			. '@media(max-width:1000px){main{width:auto}}@media(max-width:700px){main{padding:10px 6px 24px}h1{font-size:20px}.ae-pf-card.is-view{padding:6px}.ae-pf-frame{max-height:none;min-height:0;padding:4px}}'
			. 'body.ae-pf-noscroll{overflow:hidden}.ae-pf-card.is-full{position:fixed;top:0;right:0;bottom:0;left:0;z-index:9999;margin:0;border:0;border-radius:0;padding:8px;display:flex;flex-direction:column}'
			. '.ae-pf-card.is-full .ae-pf-hint{display:none}.ae-pf-card.is-full #ae-pf-viewer{flex:1 1 auto;min-height:0;display:flex;flex-direction:column}.ae-pf-card.is-full .ae-pf-frame{flex:1 1 auto;height:auto;max-height:none;min-height:0;padding:8px}'
			. '.ae-pf-btn{display:inline-block;text-decoration:none}.ae-pf-unsent{position:fixed;left:50%;bottom:12px;z-index:9000;display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:8px 14px;width:calc(100% - 24px);max-width:1120px;transform:translateX(-50%);box-sizing:border-box;padding:12px 16px;background:#fff8e5;border:1px solid #dba617;border-radius:10px;box-shadow:0 6px 24px rgba(0,0,0,.2);font-weight:600;color:#3c2a00;text-align:center}.ae-pf-unsent .ae-pf-btn{padding:10px 16px;font-size:15px}@media(min-width:1200px){.ae-pf-unsent{flex-wrap:nowrap;width:auto;max-width:calc(100% - 24px);white-space:nowrap}}@media(max-width:700px){.ae-pf-unsent{bottom:8px;width:calc(100% - 16px);padding:8px 10px;gap:6px 10px;font-size:13px;line-height:1.35;border-radius:8px}.ae-pf-unsent .ae-pf-btn{padding:7px 12px;font-size:13px}}body.ae-pf-noscroll .ae-pf-unsent{display:none}.ae-pf-s{display:none}@media(max-width:700px){.ae-pf-l{display:none}.ae-pf-s{display:inline}.ae-pf-above{display:grid;grid-template-columns:auto 1fr;align-items:center;gap:8px}.ae-pf-above>.ae-pf-hint{grid-column:2}.ae-pf-pinbar{flex-wrap:nowrap;flex:0 0 auto}.ae-pf-pinbtn{white-space:nowrap;min-height:34px;padding:0 9px;font-size:13px}.ae-pf-above .ae-pf-hint{white-space:nowrap}.ae-pf-above .ae-pf-hint{font-size:12px;line-height:1.3}.ae-pf-pinhelp{display:none}.ae-pf-above.is-pinning .ae-pf-hint{display:none}.ae-pf-above.is-pinning .ae-pf-pinhelp{display:inline;font-size:12px}.ae-pf-pinbar{gap:6px}}.ae-pf-above{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:6px 16px;margin:0 0 8px}.ae-pf-above .ae-pf-hint{margin:0 0 0 auto !important;text-align:right;max-width:560px}.ae-pf-pinbar{display:flex;flex-wrap:wrap;align-items:center;gap:6px 12px}.ae-pf-pinbtn{min-height:36px;padding:0 14px;border:1px solid #b26200;border-radius:6px;background:#fff;color:#7a4a00;font:600 14px/1 inherit;cursor:pointer}.ae-pf-pinbtn[aria-pressed=true]{background:#b26200;color:#fff}.ae-pf-pinhelp{font-size:13px;color:#646970}.ae-pf-frame.is-pinning,.ae-pf-frame.is-pinning.can-pan,.ae-pf-frame.is-drawing,.ae-pf-frame.is-drawing.can-pan{cursor:crosshair}.ae-pf-frame.is-drawing{touch-action:none}.ae-pf-ink{position:absolute;z-index:2;pointer-events:none;overflow:visible}.ae-pf-inks{display:inline-flex;gap:6px;align-items:center}.ae-pf-inks[hidden]{display:none}.ae-pf-inks button{width:24px;height:24px;padding:0;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 1px #8c8f94;cursor:pointer}.ae-pf-inks button[aria-pressed=true]{box-shadow:0 0 0 2px #1d2327}.ae-pf-pin{position:absolute;z-index:3;width:28px;height:28px;margin:-28px 0 0 -14px;padding:0;border:0;background:none;cursor:pointer}.ae-pf-pin span{display:flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:50% 50% 50% 0;transform:rotate(-45deg);background:#d63638;box-shadow:0 2px 6px rgba(0,0,0,.35);border:2px solid #fff;box-sizing:border-box}.ae-pf-pin b{display:block;transform:rotate(45deg);color:#fff;font:700 12px/1 Arial,sans-serif}.ae-pf-pin.is-new span{background:#b26200}.ae-pf-pin.is-open span{outline:3px solid rgba(214,54,56,.35)}.ae-pf-bubble{position:absolute;z-index:4;max-width:260px;margin:6px 0 0 -14px;padding:8px 10px;background:#fff;border:1px solid #c3c4c7;border-radius:6px;box-shadow:0 4px 14px rgba(0,0,0,.2);font-size:14px;line-height:1.4;white-space:pre-line;overflow-wrap:anywhere}.ae-pf-bubble small{display:block;color:#646970;font-size:12px;margin-bottom:2px}.ae-pf-sheet{position:fixed;left:50%;bottom:12px;z-index:10001;width:calc(100% - 24px);max-width:520px;transform:translateX(-50%);padding:14px;background:#fff;border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.3)}.ae-pf-sheet label{display:block;font-weight:700;margin:0 0 6px}.ae-pf-sheet textarea{width:100%;box-sizing:border-box;min-height:70px;padding:8px;border:1px solid #8c8f94;border-radius:6px;font:inherit}.ae-pf-sheet .ae-pf-row{justify-content:flex-end;margin-top:8px}.ae-pf-sheet .ae-pf-btn{padding:10px 16px;font-size:15px}.ae-pf-pinbox{margin:10px 0 0;padding:10px 12px;background:#fff8e5;border:1px solid #f0c36d;border-radius:6px}.ae-pf-pinbox ol{margin:6px 0 0;padding-left:22px}.ae-pf-pinbox li{margin:0 0 4px}.ae-pf-pinbox li button{margin-left:6px;border:0;background:none;color:#b32d2e;font-size:16px;cursor:pointer}.ae-pf-pintip{margin:0;font-size:13px;color:#646970;align-self:center;flex:1 1 220px}.ae-pf-ver{white-space:nowrap}.ae-pf-del{margin:0 0 0 3px;padding:0 4px;border:0;background:none;color:#b32d2e;font-size:18px;line-height:1;vertical-align:-1px;cursor:pointer}.ae-pf-del:hover{color:#8a1f1f}.ae-pf-staffnote{margin:-8px 0 14px;font-size:12px;color:#646970}.ae-pf-modal{position:fixed;top:0;right:0;bottom:0;left:0;z-index:10000;display:flex;align-items:center;justify-content:center;padding:16px;background:rgba(0,0,0,.45)}.ae-pf-modal-box{position:relative;width:100%;max-width:440px;background:#fff;border-radius:10px;padding:20px;box-shadow:0 10px 30px rgba(0,0,0,.3);text-align:left}.ae-pf-modal-box h2{margin:0 0 8px;padding-right:32px}.ae-pf-modal-x{position:absolute;top:12px;right:12px;width:30px;height:30px;padding:0;border:0;border-radius:50%;background:#f3f4f6;color:#50575e;font-size:22px;line-height:30px;cursor:pointer}.ae-pf-modal-x:hover{background:#d63638;color:#fff}.ae-pf-modal-box p{margin:0 0 14px}.ae-pf-modal-btns{display:flex;justify-content:flex-end;gap:10px}.ae-pf-btn.is-del{background:#b32d2e}.ae-pf-files{margin:0 0 8px;font-size:14px}.ae-pf-files a{color:#504c6a}.ae-pf-flabel{margin:4px auto 6px;font-size:13px;font-weight:600;color:#3c434a;text-align:center}.ae-pf-pages img{display:block;margin:0 auto 10px;max-width:none;background:#fff;box-shadow:0 1px 4px rgba(0,0,0,.25)}.ae-pf-btns{display:flex;flex-wrap:wrap;align-items:center;gap:8px 10px;margin-left:auto}.ae-pf-newtab{order:5}.ae-pf-hint-touch{display:none}@media(pointer:coarse){.ae-pf-hint-pc{display:none}.ae-pf-hint-touch{display:inline}}@media(max-width:700px){.ae-pf-tools{gap:6px}.ae-pf-sp{display:none}.ae-pf-tools>strong{flex:1 1 auto}.ae-pf-newtab{order:0}.ae-pf-above .ae-pf-btns{order:-1;grid-column:1/-1;flex-wrap:nowrap;gap:4px;margin-left:0;width:100%}.ae-pf-zoom{gap:4px;flex:0 0 auto}.ae-pf-btns button{height:38px;min-width:32px;font-size:18px;padding:0}.ae-pf-btns button.is-txt{flex:1 1 auto;padding:0 4px;font-size:13px;white-space:nowrap}#ae-pf-zlbl{min-width:46px;flex:0 0 auto}}@media(max-width:380px){.ae-pf-btns,.ae-pf-zoom{gap:3px}.ae-pf-btns button{min-width:28px}.ae-pf-btns button.is-txt{font-size:12px;padding:0 3px}#ae-pf-zlbl{min-width:42px}}.ae-pf-warnline{color:#b32d2e;font-weight:700}.ae-pf-foot{text-align:center;color:#646970;font-size:14px;padding:0 14px 28px}.ae-pf-foot a{color:#504c6a}'
			// The modern look (5.15.0): softer cards, rounder corners, lighter borders. Layout unchanged.
			. 'body{background:#f5f4f8;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif}.ae-pf-top{border-bottom-color:#e7e5ef}'
			. 'h1{color:#17151f;letter-spacing:-.01em}h2{color:#17151f}'
			. '.ae-pf-card{border-color:#e7e5ef;border-radius:16px;padding:20px;box-shadow:0 1px 3px rgba(23,21,31,.05)}.ae-pf-card.is-view{padding:12px}.ae-pf-card.is-full{border-radius:0;box-shadow:none}'
			. '.ae-pf-banner{border-radius:12px}.ae-pf-frame{border-radius:12px;background:#ecebf1}'
			. 'input[type=text],textarea{border-color:#d0cde0;border-radius:10px}input[type=text]:focus,textarea:focus{outline:0;border-color:#504c6a;box-shadow:0 0 0 3px rgba(80,76,106,.15)}'
			. '.ae-pf-btn{border-radius:10px;font-family:inherit;font-weight:600}.ae-pf-btns button{border-color:#e0dde9;border-radius:9px}'
			. '.ae-pf-notes li{border-radius:12px}.ae-pf-pinbox{border-radius:10px}.ae-pf-modal-box{border-radius:16px}';
	}

	/* ------------------------------------------------------------------ *
	 * Customer actions (public AJAX): approve, request changes, send a note
	 * ------------------------------------------------------------------ */

	public static function ajax_act() {
		// phpcs:disable WordPress.Security.NonceVerification -- no login here: the long secret key in the request is the credential (checked below).
		if ( ! empty( $_POST['website'] ) ) { // honeypot: a person never fills this in
			wp_send_json_success( array( 'message' => 'Thank you.' ) );
		}
		$key   = isset( $_POST['key'] ) ? preg_replace( '/[^A-Za-z0-9-]/', '', wp_unslash( (string) $_POST['key'] ) ) : '';
		if ( self::too_many_bad() ) {
			wp_send_json_error( array( 'message' => 'Too many wrong links were tried from this connection. Please wait an hour, or call us at ' . self::PHONE . '.' ), 429 );
		}
		$order = self::order_by_key( $key );
		if ( ! $order ) {
			self::count_bad();
			wp_send_json_error( array( 'message' => 'This link is not valid. Please call us at ' . self::PHONE . '.' ), 404 );
		}
		self::maybe_install();

		$bucket = 'ae_pf_rl_' . md5( $key . '|' . self::ip() );
		$count  = (int) get_transient( $bucket );
		if ( $count >= 30 ) {
			wp_send_json_error( array( 'message' => 'That was a lot of requests. Please wait a little while, or call us at ' . self::PHONE . '.' ), 429 );
		}
		set_transient( $bucket, $count + 1, HOUR_IN_SECONDS );

		$oid   = $order->get_id();
		$proof = self::proof_row( isset( $_POST['proof'] ) ? absint( $_POST['proof'] ) : 0, $oid );
		$last  = self::latest( self::proofs( $oid ) );
		if ( ! $proof || ! $last || (int) $proof->id !== (int) $last->id ) {
			wp_send_json_error( array( 'message' => 'A newer version of this proof is available. Please reload the page.' ) );
		}
		$do   = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$text = isset( $_POST['text'] ) ? mb_substr( sanitize_textarea_field( wp_unslash( $_POST['text'] ) ), 0, 2000 ) : '';
		$name = isset( $_POST['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 80 ) : '';
		// phpcs:enable
		global $wpdb;
		$ver = (int) $proof->version;

		if ( 'approve' === $do ) {
			if ( mb_strlen( $name ) < 2 ) {
				wp_send_json_error( array( 'message' => 'Please enter your name to approve.' ) );
			}
			$done = (int) $wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t_proofs() . " SET response = 'approved', responded_gmt = %s, approver_name = %s WHERE id = %d AND response <> 'approved'", current_time( 'mysql', true ), $name, (int) $proof->id ) ); // phpcs:ignore WordPress.DB
			if ( ! $done ) {
				wp_send_json_error( array( 'message' => 'This proof was already approved.' ) );
			}
			self::add_note( $proof->id, $oid, 'customer', 'approval', $name, 'Approved this proof.' );
			AE_Order_Queue::proof_set( $order, 'approved', 'the customer (typed name "' . $name . '")', 0 );
			AE_Order_Queue::proof_log( $oid, 'Customer approved proof v' . $ver . ' (' . $name . ')', 0 );
			self::email_staff( $order, 'approved', $ver, $name, '' );
			wp_send_json_success( array( 'message' => 'Thank you! Your approval has been recorded.' ) );
		}

		if ( 'changes' === $do ) {
			$pins = self::read_pins();
			if ( mb_strlen( $text ) < 3 && ! $pins ) {
				wp_send_json_error( array( 'message' => 'Please describe the changes, or mark a spot on the proof.' ) );
			}
			if ( 'approved' === $proof->response ) {
				wp_send_json_error( array( 'message' => 'This proof was already approved. Please call us at ' . self::PHONE . ' if you need a change.' ) );
			}
			$who = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			if ( 'changes' === $do ) {
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t_proofs() . " SET response = 'changes', responded_gmt = %s WHERE id = %d AND response <> 'approved'", current_time( 'mysql', true ), (int) $proof->id ) ); // phpcs:ignore WordPress.DB
			}
			if ( mb_strlen( $text ) >= 3 ) { // only marked spots and no typed note: the spots are the note
				self::add_note( $proof->id, $oid, 'customer', $do, $who, $text );
			}
			$start = count( self::pins_of( self::notes( $oid ), $proof->id ) ); // keep numbering after any earlier spots on this version
			$lines = array();
			foreach ( $pins as $i => $pn ) {
				$data = array( 'p' => $pn['p'], 'x' => $pn['x'], 'y' => $pn['y'], 'l' => $pn['l'] );
				if ( isset( $pn['d'] ) ) {
					$data['d'] = $pn['d'];
					$data['c'] = $pn['c'];
				}
				self::add_note( $proof->id, $oid, 'customer', 'pin', $who, $pn['t'], $data );
				$lines[] = self::pin_label( $start + $i + 1, $pn['l'], isset( $pn['d'] ) ) . ': ' . $pn['t'];
			}
			if ( $lines ) {
				$text = trim( ( mb_strlen( $text ) >= 3 ? $text . "\n\n" : '' ) . 'Marked spots on the proof:' . "\n" . implode( "\n", $lines ) );
			}
			$order->add_order_note( sprintf( "Customer %s on proof v%d:\n%s", 'changes' === $do ? 'requested changes' : 'sent a note', $ver, $text ), 0, true );
			AE_Order_Queue::proof_log( $oid, 'Customer ' . ( 'changes' === $do ? 'requested changes on' : 'sent a note about' ) . ' proof v' . $ver, 0 );
			self::email_staff( $order, $do, $ver, $who, $text );
			wp_send_json_success( array( 'message' => 'Thank you. We received your changes and will email you a revised proof.' ) );
		}

		wp_send_json_error( array( 'message' => 'That did not work. Please reload the page.' ) );
	}
}
