<?php
/**
 * A&E Trophy: Orders board: drawing rows and the board page itself, plus the proof bridge used by AE_OQ_Proofs.
 * Part of AE_Order_Queue (used as a trait, so self:: calls work exactly as before).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AE_OQ_BoardPage {

	private static function render_row( WC_Order $order, $uid, $me ) {
		$id     = $order->get_id();
		$status = wc_get_order_status_name( $order->get_status() );

		// Customer.
		$name    = trim( $order->get_formatted_billing_full_name() );
		$company = trim( $order->get_billing_company() );
		$cust    = $company && $name ? $company . ' — ' . $name : ( $company ? $company : ( $name ? $name : 'Guest' ) );

		// Items summary.
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = $item->get_quantity() . '× ' . $item->get_name();
		}
		$more      = count( $items ) > 3 ? ' <span class="ae-oq-muted">+' . ( count( $items ) - 3 ) . ' more</span>' : '';
		$items_htm = esc_html( implode( ', ', array_slice( $items, 0, 3 ) ) ) . $more;

		// Due date with urgency coloring.
		$due_info  = self::due_info( $order );
		$due_raw   = $due_info['ts'] ? self::nice_date( $due_info['ts'] ) : $due_info['label'];
		$due_ts    = $due_info['ts'];
		$due_class = '';
		if ( $due_ts ) {
			$today = strtotime( wp_date( 'Y-m-d' ) );
			if ( $due_ts < $today ) {
				$due_class = 'is-overdue';
			} elseif ( $due_ts < $today + DAY_IN_SECONDS ) {
				$due_class = 'is-today';
			} elseif ( $due_ts < $today + ( 1 + self::setting( 'soon_days' ) ) * DAY_IN_SECONDS ) {
				$due_class = 'is-soon';
			}
		}
		$due_htm = '<span class="ae-oq-muted">—</span>';
		if ( $due_raw ) {
			$extra   = count( $due_info['all'] ) > 1;
			$title   = $extra ? ' title="All dates on this order: ' . esc_attr( implode( ', ', array_map( array( __CLASS__, 'nice_date_str' ), $due_info['all'] ) ) ) . '"' : '';
			$due_htm = '<span class="ae-oq-due ' . $due_class . '"' . $title . '>' . esc_html( $due_raw ) . '</span>'
				. ( $extra ? ' <span class="ae-oq-muted ae-oq-small"' . $title . '>+' . ( count( $due_info['all'] ) - 1 ) . ' more</span>' : '' );
		}

		$net30 = '1' === (string) $order->get_meta( 'net30' ) ? ' <span class="ae-oq-net30">Net 30</span>' : '';

		$created = self::created_label( $order );

		// Claim cell + buttons.
		$style = '';
		if ( $uid ) {
			$color   = self::user_color( $uid );
			$style   = self::setting( 'claim_tint' )
				? sprintf( ' style="--ae-c:%s;background:%s1f"', esc_attr( $color ), esc_attr( $color ) )
				: sprintf( ' style="--ae-c:%s"', esc_attr( $color ) );
			$since   = (int) $order->get_meta( self::META_TIME );
			$ago     = $since ? '<div class="ae-oq-muted ae-oq-small ae-oq-since" title="Claimed ' . esc_attr( human_time_diff( $since ) ) . ' ago">' . esc_html( self::short_ago( $since ) ) . '</div>' : '';
			if ( $uid === $me ) {
				$who     = self::initials_badge( $uid ) . $ago;
				$actions = '<button type="button" class="button ae-oq-act" data-act="release" data-id="' . $id . '">Release</button>';
			} else {
				$name    = esc_attr( self::user_name( $uid ) );
				// Clicking someone else's name releases their claim (with a confirm).
				$who     = '<button type="button" class="ae-oq-act ae-oq-namebtn" data-act="release" data-id="' . $id . '" data-who="' . $name . '" title="Click to release ' . $name . '\'s claim">' . self::initials_badge( $uid ) . '</button>' . $ago;
				$actions = '<button type="button" class="button ae-oq-act" data-act="takeover" data-id="' . $id . '" data-who="' . $name . '">Take over</button>';
			}
		} else {
			$who     = '<span class="ae-oq-muted">Open</span>';
			$actions = '<button type="button" class="button button-primary ae-oq-act" data-act="claim" data-id="' . $id . '">Claim</button>';
		}

		// Orders that have left production (shipped, pickup, completed...) show a dash instead of who is working on them.
		if ( ! in_array( $order->get_status(), self::queue_statuses(), true ) ) {
			$who = '<span class="ae-oq-muted" title="No longer in production">—</span>';
			$actions = '<span class="ae-oq-muted" title="No longer in production">—</span>'; // no Claim / Release / Take over once it has left production
		}

		$proof = self::proof_state( $order );
		$row_tpl = '<tr class="ae-oq-row%1$s" data-claimer="%2$d" data-order="%15$d" data-due="%19$s"%3$s>
				<td class="ae-oq-cb ae-oq-adminonly"><input type="checkbox" class="ae-oq-check" value="%15$d" aria-label="Select order"></td>
				<td class="ae-oq-actions col-claim">%14$s</td>
				<td class="ae-oq-who col-working">%13$s</td>
				<td class="ae-oq-num col-order"><a href="%4$s" target="_blank" rel="noopener"><strong>#%5$s</strong></a> <button type="button" class="ae-oq-eye" data-id="%15$d" title="Preview order"><span class="dashicons dashicons-visibility"></span></button><div class="ae-oq-muted ae-oq-small" title="%24$s">%6$s</div></td>
				<td class="col-due"><button type="button" class="ae-oq-duebtn" data-id="%15$d" data-num="%5$s" data-iso="%23$s" title="Change due date">%7$s</button></td>
				<td class="ae-oq-cust col-customer"><strong>%8$s</strong>%9$s</td>
				<td class="ae-oq-statuscell col-status"><button type="button" class="ae-oq-status" data-id="%15$d" data-status="%16$s" data-ship="%27$s" title="Change status"%21$s>%10$s</button></td>
				<td class="ae-oq-notescell col-log"><button type="button" class="ae-oq-notesbtn" data-kind="internal" data-id="%15$d" data-num="%5$s" title="Private notes log"><span class="dashicons dashicons-admin-comments"></span></button></td>
				<td class="ae-oq-items col-items">%11$s</td>
				<td class="ae-oq-notescell col-info"><button type="button" class="ae-oq-notesbtn" data-kind="customer" data-id="%15$d" data-num="%5$s" title="Customer notes"><span class="dashicons dashicons-info-outline"></span></button></td>
				<td class="col-total">%12$s</td>
				<td class="ae-oq-creator col-creator">%18$s</td>
				<td class="ae-oq-proof col-proof">%25$s</td>
				<td class="ae-oq-workedby col-workedby">%22$s</td>
				<td class="ae-oq-inv col-invoice">%20$s</td>
				<td class="ae-oq-edit col-edit">%17$s</td>
				<td class="ae-oq-mbreak" aria-hidden="true"></td>
				<td class="ae-oq-mexp"><button type="button" class="ae-oq-mexpbtn" data-id="%15$d" aria-expanded="false">Expand</button></td>
				<td class="ae-oq-mdetail">%26$s</td>
			</tr>';
		if ( 'preview' === self::setting( 'order_click' ) ) {
			// Plain click opens the preview; Ctrl/Cmd/middle-click still opens the order page in a new tab.
			$row_tpl = str_replace( '<a href="%4$s" target="_blank" rel="noopener"><strong>#%5$s</strong></a>', '<a href="%4$s" class="ae-oq-numpv" data-id="%15$d"><strong>#%5$s</strong></a>', $row_tpl );
		}
		return sprintf(
			$row_tpl,
			( $uid ? ' is-claimed' : '' ) . ( $proof ? ' is-proof-' . $proof : '' ),
			$uid,
			$style,
			esc_url( $order->get_edit_order_url() ),
			esc_html( $order->get_order_number() ),
			esc_html( $created ),
			$due_htm,
			esc_html( $cust ),
			$net30,
			esc_html( $status ),
			$items_htm,
			wp_kses_post( $order->get_formatted_order_total() ),
			$who,
			$actions,
			$id,
			esc_attr( $order->get_status() ),
			self::is_paid_status( $order->get_status() )
				? '<span class="button ae-oq-editbtn ae-oq-editlocked" title="Paid orders can\'t be edited" aria-label="Paid orders can\'t be edited"><span class="dashicons dashicons-edit"></span></span>'
				: '<a class="button ae-oq-editbtn" href="' . esc_url( self::phone_orders_edit_url( $id ) ) . '" target="_blank" rel="noopener" title="Edit in Phone Orders" aria-label="Edit in Phone Orders"><span class="dashicons dashicons-edit"></span></a>',
			self::creator_cell( $order ),
			$due_ts ? (int) $due_ts : '',
			self::inv_cell( $order, $status ),
			self::status_style( $order->get_status() ),
			self::worked_by_html( $order ),
			$due_ts ? gmdate( 'Y-m-d', $due_ts ) : '',
			esc_attr( 'Created ' . self::created_full( $order ) ),
			self::proof_cell( $id, $proof ),
			self::mobile_details( $order, $items ),
			esc_attr( self::ship_name( $order ) )
		);
	}

	/** Extra details for the phone card, shown when "Expand" is tapped (hidden on desktop, where the columns show them). */
	private static function mobile_details( WC_Order $order, array $items ) {
		$rows  = array();
		$add   = function ( $label, $html ) use ( &$rows ) {
			if ( '' !== trim( wp_strip_all_tags( $html ) ) ) {
				$rows[] = '<dt>' . esc_html( $label ) . '</dt><dd>' . $html . '</dd>';
			}
		};
		$add( 'Created', esc_html( self::created_full( $order ) ) );
		$list = '';
		foreach ( $items as $line ) {
			$list .= '<li>' . esc_html( $line ) . '</li>';
		}
		$add( count( $items ) === 1 ? 'Item' : 'Items (' . count( $items ) . ')', $list ? '<ul class="ae-oq-md-items">' . $list . '</ul>' : '' );
		$phone = trim( (string) $order->get_billing_phone() );
		if ( class_exists( 'AE_OQ_Proofs' ) ) {
			$pf = AE_OQ_Proofs::card_summary( $order );
			$add( 'Proof', '' !== $pf ? $pf : '<span class="ae-oq-muted">Not sent yet</span>' );
		}
		$add( 'Phone', $phone ? '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $phone ) ) . '">' . esc_html( $phone ) . '</a>' : '' );
		$email = trim( (string) $order->get_billing_email() );
		$add( 'Email', $email ? '<a href="mailto:' . esc_attr( $email ) . '">' . esc_html( $email ) . '</a>' : '' );
		$add( 'Shipping', esc_html( (string) $order->get_shipping_method() ) );
		$add( 'Payment', esc_html( (string) $order->get_payment_method_title() ) );
		$add( 'Total', wp_kses_post( $order->get_formatted_order_total() ) );
		return '<div class="ae-oq-md-wrap"><div class="ae-oq-md-in"><dl class="ae-oq-md">' . implode( '', $rows ) . '</dl></div></div>';
	}

	/** Proof state of an order: '', 'sent' or 'approved'. */
	private static function proof_state( WC_Order $order ) {
		$p = (string) $order->get_meta( self::META_PROOF );
		return in_array( $p, array( 'sent', 'approved' ), true ) ? $p : '';
	}

	/** The two Proof buttons (Sent / Approved); the active one is lit. */
	private static function proof_cell( $id, $proof ) {
		return '<span class="ae-oq-proofbtns">'
			. '<button type="button" class="ae-oq-proofbtn is-sent' . ( 'sent' === $proof ? ' on' : '' ) . '" data-id="' . (int) $id . '" data-state="sent" title="Proof sent (click again to clear)" aria-label="Proof sent"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="currentColor" d="M2.01 21 23 12 2.01 3 2 10l15 2-15 2z"/></svg></button>'
			. '<button type="button" class="ae-oq-proofbtn is-approved' . ( 'approved' === $proof ? ' on' : '' ) . '" data-id="' . (int) $id . '" data-state="approved" title="Proof approved (click again to clear)" aria-label="Proof approved"><span class="dashicons dashicons-yes-alt"></span></button>'
			. '</span>';
	}

	/**
	 * Sets the Proof column state from outside the board (proof uploads, the customer proof page).
	 * Writes the same Log line and private order note the board buttons do. Returns true when the state changed.
	 */
	public static function proof_set( WC_Order $order, $next, $by, $user_id = 0, $note = true ) {
		$cur = self::proof_state( $order );
		if ( $cur === $next || ! in_array( $next, array( '', 'sent', 'approved' ), true ) ) {
			return false;
		}
		if ( $next ) {
			$order->update_meta_data( self::META_PROOF, $next );
		} else {
			$order->delete_meta_data( self::META_PROOF );
		}
		$order->save();
		$label = '' === $next ? 'Proof cleared' : ( 'sent' === $next ? 'Proof marked as sent' : 'Proof marked as approved' );
		self::log( $order->get_id(), 'proof', $cur, $next, $label, (int) $user_id );
		if ( $note ) { // off when sending from the proof box, which adds its own "Proof (v1) sent…" note
			$order->add_order_note( sprintf( 'Proof %s by %s.', '' === $next ? 'status cleared' : 'marked as ' . $next, $by ), 0, true );
		}
		return true;
	}

	/** One Log line about a proof event (user 0 = the customer). */
	public static function proof_log( $order_id, $details, $user_id = 0 ) {
		self::log( $order_id, 'proof', '', '', $details, (int) $user_id );
	}

	public static function display_name( $user_id ) {
		return self::user_name( $user_id );
	}

	/** The Orders board with this order's preview opened (used by the staff emails' "Open Order #…" button). */
	public static function board_preview_url( WC_Order $order ) {
		return add_query_arg( array( 'page' => self::SLUG, 'preview' => $order->get_id() ), admin_url( 'admin.php' ) );
	}

	/** Who is told when a customer answers a proof: the person who has the order claimed, else the reminder address, else the site admin. */
	public static function proof_alert_email( WC_Order $order ) {
		$uid = (int) $order->get_meta( self::META_USER );
		if ( $uid ) {
			$u = get_userdata( $uid );
			if ( $u && is_email( $u->user_email ) ) {
				return $u->user_email;
			}
		}
		return ''; // nobody has the order claimed: no proof notifications, no fallback address
	}

	/** Press Sent / Approved: sets it, or clears it if it was already set; the other one switches over. */
	public static function ajax_proof() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$state = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( $_POST['state'] ) ) : '';
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order || ! in_array( $state, array( 'sent', 'approved' ), true ) ) {
			wp_send_json_error( array_merge( self::payload(), array( 'message' => 'Order not found.' ) ) );
		}
		$cur  = self::proof_state( $order );
		$next = $cur === $state ? '' : $state;
		if ( $next ) {
			$order->update_meta_data( self::META_PROOF, $next );
		} else {
			$order->delete_meta_data( self::META_PROOF );
		}
		$order->save();
		$label = '' === $next ? 'Proof cleared' : ( 'sent' === $next ? 'Proof marked as sent' : 'Proof marked as approved' );
		self::log( $id, 'proof', $cur, $next, $label );
		// Private order note (shows in the Private notes log), added by the person who pressed the button.
		$who  = self::user_name( get_current_user_id() );
		$note = '' === $next
			? sprintf( 'Proof status cleared by %s (was %s).', $who, 'sent' === $cur ? 'sent' : 'approved' )
			: sprintf( 'Proof marked as %s by %s.', $next, $who );
		$order->add_order_note( $note, 0, true );
		wp_send_json_success( array_merge( self::payload(), array( 'message' => sprintf( '#%s: %s', $order->get_order_number(), strtolower( $label ) ) ) ) );
	}

	/* ------------------------------------------------------------------ *
	 * Board page
	 * ------------------------------------------------------------------ */

	/** Page selector (used above and below the Admin table). */
	private static function pager_html() {
		?>
		<div class="ae-oq-pager">
			<span class="ae-oq-pager-total"></span>
			<button type="button" class="button" data-go="first" title="First page">&laquo;</button>
			<button type="button" class="button" data-go="prev" title="Previous page">&lsaquo;</button>
			<span class="ae-oq-pager-word">Page</span>
			<input type="text" inputmode="numeric" pattern="[0-9]*" class="ae-oq-pager-input" aria-label="Page number (press Enter to go)" title="Type a page number and press Enter">
			<span class="ae-oq-pager-of"></span>
			<button type="button" class="button" data-go="next" title="Next page">&rsaquo;</button>
			<button type="button" class="button" data-go="last" title="Last page">&raquo;</button>
		</div>
		<?php
	}

	/** Every A&E Trophy page gets the modern look; the Orders board, Proofs and History pages also get the shared stylesheet and the order preview script (all cached). */
	public static function enqueue_assets() {
		$page  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$board = in_array( $page, array( self::SLUG, self::PROOFS_SLUG, self::LOG_SLUG ), true );
		// The modern look (assets/modern.css) goes on every A&E Trophy page, after board.css where that is loaded.
		if ( 0 === strpos( $page, self::SLUG ) ) {
			if ( $board ) {
				wp_enqueue_style( 'ae-oq-board', plugins_url( 'assets/board.css', AE_OQ_FILE ), array( 'dashicons' ), self::VERSION );
			}
			wp_enqueue_style( 'ae-oq-modern', plugins_url( 'assets/modern.css', AE_OQ_FILE ), $board ? array( 'ae-oq-board' ) : array(), self::VERSION );
		}
		if ( ! $board ) {
			return;
		}
		wp_enqueue_script( 'ae-oq-preview', plugins_url( 'assets/preview.js', AE_OQ_FILE ), array(), self::VERSION, false );
	}

	/**
	 * Per-user and per-setting styles (hidden columns, column lines, due-date colors). Everything else is in
	 * assets/board.css, loaded in the page head by enqueue_assets() so browsers cache it.
	 */
	private static function board_css( $me ) {
		?>
		<style>
			<?php foreach ( array( 'production', 'admin' ) as $vk ) : foreach ( self::hidden_columns( $me, $vk ) as $hc ) : ?>
			.ae-oq.mode-<?php echo esc_attr( $vk ); ?> .ae-oq-table .col-<?php echo esc_attr( $hc ); ?>{display:none !important}
			<?php endforeach; endforeach; ?>
			<?php foreach ( array( 'production', 'admin' ) as $vk ) : foreach ( self::view_hidden_columns( $vk ) as $hc ) : ?>
			.ae-oq.mode-<?php echo esc_attr( $vk ); ?> .ae-oq-table .col-<?php echo esc_attr( $hc ); ?>{display:none !important}
			<?php endforeach; endforeach; ?>
			<?php if ( self::setting( 'col_lines' ) ) : ?>
			@media (min-width: 783px) {
				.ae-oq-table th,.ae-oq-table td{border-left:1px solid #dcdcde}
				.ae-oq-table th:first-child,.ae-oq-table td:first-child{border-left:0}
			}
			<?php endif; ?>
			.ae-oq-due.is-overdue{color:<?php echo esc_attr( self::setting( 'color_overdue' ) ); ?>}
			.ae-oq-due.is-today{color:<?php echo esc_attr( self::setting( 'color_today' ) ); ?>;text-decoration:underline}
			.ae-oq-due.is-soon{color:<?php echo esc_attr( self::setting( 'color_soon' ) ); ?>}
		</style>
		<?php
	}

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sorry, you are not allowed to view this page.' );
		}
		$me     = get_current_user_id();
		$data   = self::payload();
		$mode   = $data['mode'];
		$bulkop = '';
		foreach ( wc_get_order_statuses() as $k => $label ) {
			$bulkop .= '<option value="' . esc_attr( substr( $k, 3 ) ) . '">' . esc_html( $label ) . '</option>';
		}
		$cfg  = array(
			'ajax'    => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'ae_oq' ),
			'pv'      => self::VERSION,
			'me'      => $me,
			'refresh' => max( 10, (int) self::setting( 'refresh_secs' ) ) * 1000,
			'remind'  => self::setting( 'reminder_on' ) ? self::setting( 'reminder_text' ) : '',
			'today'   => strtotime( wp_date( 'Y-m-d' ) ), // site's today at 00:00 UTC (same scale as due dates)
			'next'    => self::next_map(),
			'mode'    => $mode,
			'colors'  => self::status_color_map(),
			'staff'   => self::staff_list(), // for "Change creator"
			'per'     => self::user_per_page(),
			'ver'     => self::board_key(), // what the page shows now: the first poll only redraws if something changed
			'sig'     => AE_OQ_Signal::client( 'board' ), // cheap "has anything changed?" file (see class-ae-oq-signal.php)
			'init'    => array_diff_key( $data, array( 'rows' => 1 ) ), // tabs, paging and totals for the rows already on the page
		);
		?>
		<?php self::board_css( $me ); // styles first, so the board never shows unstyled while the page loads ?>
		<div class="wrap ae-oq is-booting mode-<?php echo esc_attr( $mode ); ?>">
			<div class="ae-oq-header">
				<h1 class="screen-reader-text">Orders</h1>
				<a href="<?php echo esc_url( self::orders_url() ); ?>" class="page-title-action" target="_blank" rel="noopener">Go to WooCommerce Orders</a>
				<a href="<?php echo esc_url( self::phone_orders_create_url() ); ?>" class="page-title-action" target="_blank" rel="noopener">Create Order</a>
				<a href="#" class="page-title-action ae-oq-refreshbtn" role="button" title="Refresh the list now"><span class="dashicons dashicons-update"></span> Refresh</a>
				<div class="ae-oq-mode" role="group" aria-label="View">
					<button type="button" data-mode="production" class="<?php echo 'production' === $mode ? 'is-on' : ''; ?>">Production</button>
					<button type="button" data-mode="admin" class="<?php echo 'admin' === $mode ? 'is-on' : ''; ?>">Admin</button>
				</div>
				<?php if ( self::tidio_visible() ) : ?>
					<button type="button" id="ae-oq-tdk-btn" class="ae-oq-tdk-btn" title="Tidio chat"><span class="dashicons dashicons-format-chat"></span> <span class="ae-oq-tdk-label">Tidio</span></button>
				<?php endif; ?>
			</div>
			<hr class="wp-header-end">

			<div class="ae-oq-tabs ae-oq-adminonly"><?php echo isset( $data['tabs'] ) ? $data['tabs'] : ''; // phpcs:ignore ?></div>

			<div class="ae-oq-bar">
				<div class="ae-oq-left">
					<div class="ae-oq-legend ae-oq-prodonly"><?php echo $data['legend']; // phpcs:ignore ?></div>
					<div class="ae-oq-summary"><?php echo $data['summary']; // phpcs:ignore ?></div>
				</div>
				<div class="ae-oq-right">
					<div class="ae-oq-updated ae-oq-muted">Updated <span><?php echo esc_html( $data['time'] ); ?></span></div>
					<span class="ae-oq-searchwrap">
						<input type="search" id="ae-oq-search" class="ae-oq-search" placeholder="Search orders, customers, items…" autocomplete="off">
						<span class="ae-oq-search-spin" id="ae-oq-search-spin" role="status" aria-label="Searching" hidden></span>
						<button type="button" class="ae-oq-search-clear" id="ae-oq-search-clear" title="Clear search" aria-label="Clear search" hidden>&times;</button>
					</span>
				</div>
			</div>

			<div class="ae-oq-tablenav ae-oq-adminonly">
				<div class="ae-oq-bulk">
					<select id="ae-oq-bulk-action"><option value="">Bulk actions</option><?php echo $bulkop; // phpcs:ignore ?><?php if ( function_exists( 'wc_pip' ) ) : ?><option value="__print_invoice">Print invoice</option><?php endif; ?><option value="__trash">Move to Trash</option><option value="__restore" hidden disabled>Restore</option><option value="__delete" hidden disabled>Delete permanently</option></select>
					<button type="button" class="button" id="ae-oq-bulk-apply">Apply</button>
					<button type="button" class="button ae-oq-empty-trash" id="ae-oq-empty-trash" hidden>Empty Trash</button>
				</div>
				<?php self::pager_html(); ?>
			</div>

			<table class="widefat striped ae-oq-table">
				<thead>
					<tr>
						<th class="ae-oq-cb ae-oq-adminonly"><input type="checkbox" id="ae-oq-checkall" aria-label="Select all"></th>
						<th class="col-claim">Claim</th>
						<th class="col-working">Working</th>
						<th class="ae-oq-sortable col-order" data-sort="order" title="Click to sort">Order <span class="ae-oq-sortind"></span></th>
						<th class="ae-oq-sortable col-due" data-sort="due" title="Click to sort">Due <span class="ae-oq-sortind"></span></th>
						<th class="col-customer">Customer</th>
						<th class="col-status">Status</th>
						<th class="ae-oq-notescell col-log">Log</th>
						<th class="col-items">Items</th>
						<th class="ae-oq-notescell col-info">Info</th>
						<th class="col-total">Total</th>
						<th class="ae-oq-creator col-creator">Creator</th>
						<th class="ae-oq-proof col-proof">Proof</th>
						<th class="ae-oq-workedby col-workedby">Worked by</th>
						<th class="ae-oq-inv col-invoice">Invoice</th>
						<th class="ae-oq-edit col-edit">Edit</th>
					</tr>
				</thead>
				<tbody id="ae-oq-rows"><?php echo $data['rows']; // phpcs:ignore ?></tbody>
			</table>
			<p id="ae-oq-nomatch" class="ae-oq-nomatch" hidden>No orders match.</p>

			<div class="ae-oq-tablenav ae-oq-tablenav-bottom">
				<label class="ae-oq-perpage" title="How many orders to show on each page (remembered for you)">Show <input type="number" id="ae-oq-per" min="5" max="500" step="5" inputmode="numeric" value="<?php echo (int) self::user_per_page(); ?>"> per page</label>
				<?php self::pager_html(); ?>
			</div>
			<div id="ae-oq-toast" class="ae-oq-toast" hidden></div>

			<?php if ( self::tidio_visible() ) : $tidio = self::tidio_url(); ?>
			<div id="ae-oq-tdk" class="ae-oq-tdk" data-url="<?php echo esc_url( $tidio ); ?>" data-chat="<?php echo esc_attr( wp_json_encode( AE_OQ_Signal::client( 'chat' ) ) ); ?>">
				<div class="ae-oq-tdk-panel is-off" id="ae-oq-tdk-panel" aria-hidden="true">
					<div class="ae-oq-tdk-head">
						<strong>Tidio</strong>
						<span class="ae-oq-tdk-actions">
							<a href="<?php echo esc_url( $tidio ); ?>" target="_blank" rel="noopener">New tab</a>
							<button type="button" id="ae-oq-tdk-stop" title="Turn Tidio off on this device">Stop</button>
							<button type="button" id="ae-oq-tdk-hide" aria-label="Hide">&times;</button>
						</span>
					</div>
					<div class="ae-oq-tdk-body" id="ae-oq-tdk-body"></div>
					<div class="ae-oq-tdk-grip" id="ae-oq-tdk-grip" title="Drag to resize"></div>
				</div>
			</div>
			<script>
			(function () {
				// Tidio stays running while you are on this board: log in once in the panel, press the x to tuck it away
				// (it keeps running out of sight), and it starts itself again, hidden, next time the board loads on this device.
				var dock = document.getElementById('ae-oq-tdk');
				var btn = document.getElementById('ae-oq-tdk-btn');
				if (!dock || !btn) return;
				if (window.matchMedia && window.matchMedia('(max-width: 782px)').matches) return; // phones: no Tidio (button hidden, chat never loaded)
				var panel = document.getElementById('ae-oq-tdk-panel'),
					body = document.getElementById('ae-oq-tdk-body'), KEY = 'aeOqTidio', frame = null, userSized = false;
				function clampSize(w, h) {
					var top = panel.getBoundingClientRect().top || 110;
					return [Math.max(320, Math.min(w, window.innerWidth - 24)), Math.max(400, Math.min(h, window.innerHeight - top - 12))];
				}
				function applySize(w, h) { var c = clampSize(w, h); panel.style.width = c[0] + 'px'; panel.style.height = c[1] + 'px'; return c; }
				function start() {
					if (frame) return;
					frame = document.createElement('iframe');
					frame.src = dock.dataset.url; frame.title = 'Tidio';
					frame.allow = 'notifications; clipboard-read; clipboard-write; microphone; camera; autoplay';
					frame.referrerPolicy = 'strict-origin-when-cross-origin';
					body.appendChild(frame);
					try { localStorage.setItem(KEY, '1'); } catch (e) {}
					btn.classList.add('is-on');
				}
				function show() {
					start();
					ack(); // opening the panel = the new chat has been seen
					askNotify();
					// Not resized by hand yet: open at 80% of the window height (never past the bottom of the screen).
					if (!userSized && window.innerWidth > 782) { var top = 120; applySize(panel.offsetWidth || 1100, Math.min(Math.round(window.innerHeight * 0.8), window.innerHeight - top - 12)); }
					panel.classList.remove('is-off'); panel.setAttribute('aria-hidden', 'false');
				}
				function hide() { panel.classList.add('is-off'); panel.setAttribute('aria-hidden', 'true'); }
				btn.addEventListener('click', function () { panel.classList.contains('is-off') ? show() : hide(); });
				document.getElementById('ae-oq-tdk-hide').addEventListener('click', hide);
				document.getElementById('ae-oq-tdk-stop').addEventListener('click', function () {
					if (frame) { frame.remove(); frame = null; }
					try { localStorage.removeItem(KEY); } catch (e) {}
					btn.classList.remove('is-on'); hide();
				});

				// Resize by dragging the bottom-left corner (the panel is pinned to the top right, so dragging left makes it wider
				// and dragging down makes it taller). The page inside is switched off while dragging so it doesn't swallow the mouse.
				var grip = document.getElementById('ae-oq-tdk-grip'), drag = null;
				grip.addEventListener('pointerdown', function (e) {
					var r = panel.getBoundingClientRect();
					drag = {x: e.clientX, y: e.clientY, w: r.width, h: r.height};
					panel.classList.add('is-resizing');
					try { grip.setPointerCapture(e.pointerId); } catch (x) {}
					e.preventDefault();
				});
				grip.addEventListener('pointermove', function (e) {
					if (!drag) return;
					applySize(drag.w + (drag.x - e.clientX), drag.h + (e.clientY - drag.y));
				});
				function endDrag() {
					if (!drag) return;
					drag = null; panel.classList.remove('is-resizing');
				}
				grip.addEventListener('pointerup', endDrag);
				grip.addEventListener('pointercancel', endDrag);

				// Tidio was on last time: start it again right away, hidden. New-chat alerts below don't depend on it.
				var on = false; try { on = localStorage.getItem(KEY) === '1'; } catch (e) {}
				if (on) start();

				/* ---- New-chat alerts ----
				   The store's chat widget reports each visitor message, which changes a tiny "chat" file. This board reads that file
				   every 10 s (in a worker, so it keeps checking while the tab is in the background) and, when it changed: the
				   button turns red and pulses, the tab title blinks, and a desktop notification shows (allowed once per browser,
				   asked the first time you open the Tidio panel). Opening the panel clears it, on every board tab of this browser. */
				var chat = {}; try { chat = JSON.parse(dock.dataset.chat || '{}'); } catch (e) {}
				var SEEN = 'aeOqChatSeen', label = btn.querySelector('.ae-oq-tdk-label'), title0 = document.title, blink = null, alerted = '';
				function sigOf(t) { try { return JSON.parse(t); } catch (e) { return null; } }
				function getSeen() { try { return localStorage.getItem(SEEN) || ''; } catch (e) { return ''; } }
				function setSeen(v) { try { localStorage.setItem(SEEN, v); } catch (e) {} }
				function panelVisible() { return !panel.classList.contains('is-off') && !document.hidden; }
				function clearAlert() {
					btn.classList.remove('is-new'); if (label) label.textContent = 'Tidio'; btn.title = 'Tidio chat';
					if (blink) { clearInterval(blink); blink = null; document.title = title0; }
					alerted = '';
				}
				function ack() { var s = sigOf(chat.now); if (s && s.v) setSeen(s.v); clearAlert(); }
				function chime() {
					if (!(navigator.userActivation && navigator.userActivation.hasBeenActive)) return; // browsers block sound until the page was clicked
					try {
						var A = window.AudioContext || window.webkitAudioContext, c = new A(), t = c.currentTime;
						[[880, 0], [1320, 0.16]].forEach(function (n) {
							var o = c.createOscillator(), g = c.createGain(); o.frequency.value = n[0]; o.connect(g); g.connect(c.destination);
							g.gain.setValueAtTime(0.0001, t + n[1]); g.gain.exponentialRampToValueAtTime(0.25, t + n[1] + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t + n[1] + 0.3);
							o.start(t + n[1]); o.stop(t + n[1] + 0.32);
						});
					} catch (e) {}
				}
				function askNotify() {
					if (window.Notification && Notification.permission === 'default') { try { Notification.requestPermission(); } catch (e) {} }
				}
				function alertNew(v, quiet) {
					if (alerted === v) return;
					alerted = v;
					btn.classList.add('is-new'); if (label) label.textContent = 'New chat'; btn.title = 'A customer sent a chat message. Click to open Tidio';
					if (!blink) { var odd = false; blink = setInterval(function () { odd = !odd; document.title = odd ? '\uD83D\uDCAC New chat' : title0; }, 1000); }
					if (quiet) return;
					chime();
					if (window.Notification && Notification.permission === 'granted') {
						try {
							var n = new Notification('New chat on aetrophy.com', { body: 'A customer sent a message. Click to open Tidio.', tag: 'ae-oq-chat', renotify: true });
							n.onclick = function () { window.focus(); show(); n.close(); };
						} catch (e) {}
					}
				}
				function check(text) {
					var s = sigOf(text); if (!s || !s.v) return;
					chat.now = text;
					if (s.v === getSeen()) { if (alerted) clearAlert(); return; } // seen (maybe in another tab)
					if (panelVisible()) { ack(); return; } // you're looking at Tidio already
					alertNew(s.v, false);
				}
				// First visit on this browser: nothing counts as new yet. Otherwise a chat that came in during the last 30 minutes
				// while no board was open still shows (without a notification).
				(function () {
					var s = sigOf(chat.now);
					if (!s || !s.v) return;
					if (!getSeen()) { setSeen(s.v); return; }
					if (s.v !== getSeen() && s.t && Date.now() / 1000 - s.t < 1800) alertNew(s.v, true);
				})();
				window.addEventListener('storage', function (e) { if (e.key === SEEN && e.newValue === (sigOf(chat.now) || {}).v) clearAlert(); });
				if (chat.url && window.fetch) {
					var tick = function () {
						fetch(chat.url + '?t=' + Date.now(), { cache: 'no-store', credentials: 'omit' })
							.then(function (r) { if (!r.ok) throw new Error('chat'); return r.text(); })
							.then(check).catch(function () {});
					};
					var worker = null;
					try { // a worker's timer isn't slowed down when the tab sits in the background
						worker = new Worker(URL.createObjectURL(new Blob(['setInterval(function(){postMessage(1)},10000)'], { type: 'text/javascript' })));
						worker.onmessage = tick;
					} catch (e) { worker = null; }
					if (!worker) setInterval(tick, 10000);
				}
			})();
			</script>
			<?php endif; ?>
		</div>

		<?php
		// The board script (assets/board.js, cached by the browser) runs at the end of the page, after its settings.
		wp_enqueue_script( 'ae-oq-board', plugins_url( 'assets/board.js', AE_OQ_FILE ), array( 'ae-oq-preview' ), self::VERSION, true );
		wp_add_inline_script( 'ae-oq-board', 'window.AEOQ_BOARD = ' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
		?>
		<?php
	}
}
