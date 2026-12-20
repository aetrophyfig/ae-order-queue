<?php
/**
 * A&E Trophy: Orders board: the helpers that work out what each order shows (due dates, people, colours, statuses, links, payloads).
 * Part of AE_Order_Queue (used as a trait, so self:: calls work exactly as before).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AE_OQ_BoardData {

	/* ------------------------------------------------------------------ *
	 * Data helpers
	 * ------------------------------------------------------------------ */

	/** @return WC_Order[] sorted by due date (soonest first, no due date last), then order date. */
	private static function queue_orders() {
		$orders = wc_get_orders(
			array(
				'status'  => self::queue_statuses(),
				'limit'   => 1000,
				'orderby' => 'date',
				'order'   => 'ASC',
				'type'    => 'shop_order',
			)
		);

		usort(
			$orders,
			function ( $a, $b ) {
				$da = self::due_ts( $a );
				$db = self::due_ts( $b );
				if ( $da !== $db ) {
					if ( null === $da ) {
						return 1;
					}
					if ( null === $db ) {
						return -1;
					}
					return $da <=> $db;
				}
				$ca = $a->get_date_created() ? $a->get_date_created()->getTimestamp() : 0;
				$cb = $b->get_date_created() ? $b->get_date_created()->getTimestamp() : 0;
				return $ca <=> $cb;
			}
		);

		return $orders;
	}

	/** Item meta labels that hold a customer's requested date on web orders (matched case-insensitively). */
	const ITEM_DATE_KEYS = array( 'delivery by', 'due date', 'need by', 'needed by' );

	/**
	 * The order's due date: the "Order Due Date" field if it's filled in, otherwise the
	 * soonest "DELIVERY BY?" date found on the order's items (web orders).
	 *
	 * @return array{ts:int|null,label:string,all:string[]}
	 */
	private static function due_info( WC_Order $order ) {
		static $cache = array();
		$id = $order->get_id();
		if ( isset( $cache[ $id ] ) ) {
			return $cache[ $id ];
		}

		$info = array( 'ts' => null, 'label' => '', 'all' => array() );

		$raw = trim( (string) $order->get_meta( 'duedate' ) );
		if ( '' !== $raw ) {
			$ts   = strtotime( $raw );
			$info = array( 'ts' => $ts ? $ts : null, 'label' => $raw, 'all' => array( $raw ) );
		} else {
			$found = array(); // label => timestamp
			foreach ( $order->get_items() as $item ) {
				foreach ( $item->get_meta_data() as $meta ) {
					$key = strtolower( trim( (string) $meta->key ) );
					if ( '' === $key || '_' === $key[0] || ! is_scalar( $meta->value ) ) {
						continue;
					}
					foreach ( self::ITEM_DATE_KEYS as $needle ) {
						if ( false !== strpos( $key, $needle ) ) {
							$val = trim( (string) $meta->value );
							$ts  = $val ? strtotime( $val ) : false;
							if ( $ts ) {
								$found[ $val ] = $ts;
							}
							break;
						}
					}
				}
			}
			if ( $found ) {
				asort( $found );
				$info = array(
					'ts'    => reset( $found ),
					'label' => key( $found ),
					'all'   => array_keys( $found ),
				);
			}
		}

		$cache[ $id ] = $info;
		return $info;
	}

	/** My Account > View order: shows the order's due date (the same date as the board's Due column) above the order details. */
	public static function account_due_date( $order ) {
		if ( ! $order instanceof WC_Order || ! function_exists( 'is_account_page' ) || ! is_account_page() ) {
			return;
		}
		$ts = self::due_ts( $order );
		if ( ! $ts ) {
			return;
		}
		echo '<p class="ae-oq-account-due"><strong>Due date:</strong> ' . esc_html( self::nice_date( $ts ) ) . '</p>';
	}

	/** e.g. "November 3, 2026". Timestamps come from strtotime() (UTC midnight), so no timezone shift. */
	private static function nice_date( $ts ) {
		return date_i18n( 'F j, Y', $ts );
	}

	public static function nice_date_str( $str ) {
		$ts = strtotime( $str );
		return $ts ? self::nice_date( $ts ) : $str;
	}

	private static function due_ts( $order ) {
		$info = self::due_info( $order );
		return $info['ts'];
	}

	/** Compact "time since": 5m, 2h, 3d, 2w (full wording is in the tooltip). */
	private static function short_ago( $ts ) {
		$d = max( 0, time() - (int) $ts );
		if ( $d < HOUR_IN_SECONDS ) {
			return max( 1, (int) floor( $d / MINUTE_IN_SECONDS ) ) . 'm ago';
		}
		if ( $d < DAY_IN_SECONDS ) {
			return (int) floor( $d / HOUR_IN_SECONDS ) . 'h ago';
		}
		if ( $d < WEEK_IN_SECONDS ) {
			return (int) floor( $d / DAY_IN_SECONDS ) . 'd ago';
		}
		return (int) floor( $d / WEEK_IN_SECONDS ) . 'w ago';
	}

	private static function user_name( $user_id ) {
		$u = get_userdata( $user_id );
		return $u ? $u->display_name : 'Unknown user';
	}

	private static function user_color( $user_id ) {
		$c = sanitize_hex_color( (string) get_user_meta( $user_id, self::COLOR_META, true ) );
		if ( $c ) {
			return $c;
		}
		return self::PALETTE[ $user_id % count( self::PALETTE ) ];
	}

	/** Black or white text, whichever reads better on the given background. */
	private static function text_on( $hex ) {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$r = hexdec( substr( $hex, 0, 2 ) );
		$g = hexdec( substr( $hex, 2, 2 ) );
		$b = hexdec( substr( $hex, 4, 2 ) );
		return ( ( $r * 299 + $g * 587 + $b * 114 ) / 1000 ) > 150 ? '#1d2327' : '#ffffff';
	}

	/** User IDs of everyone who has worked on the order (includes the current claimer). */
	private static function history( WC_Order $order ) {
		$hist = $order->get_meta( self::META_HIST );
		$hist = is_array( $hist ) ? array_map( 'intval', $hist ) : array();
		$cur  = (int) $order->get_meta( self::META_USER );
		if ( $cur ) {
			$hist = self::add_to_history( $hist, $cur );
		}
		return $hist;
	}

	private static function add_to_history( array $hist, $uid ) {
		if ( ! in_array( (int) $uid, $hist, true ) ) {
			$hist[] = (int) $uid;
		}
		return array_values( array_filter( $hist ) );
	}

	/** "Anthony Figurelli" -> "AF", "Showroom" -> "SH". */
	private static function initials( $user_id ) {
		$name  = preg_replace( '/@.*/', '', self::user_name( $user_id ) );
		$words = preg_split( '/[\s._-]+/', trim( $name ), -1, PREG_SPLIT_NO_EMPTY );
		if ( ! $words ) {
			return '?';
		}
		if ( 1 === count( $words ) ) {
			return strtoupper( mb_substr( $words[0], 0, 2 ) );
		}
		return strtoupper( mb_substr( $words[0], 0, 1 ) . mb_substr( end( $words ), 0, 1 ) );
	}

	private static function initials_badge( $user_id, $current = false ) {
		$color = self::user_color( $user_id );
		return sprintf(
			'<span class="ae-oq-ini%4$s" style="background:%1$s;color:%2$s" title="%3$s">%5$s</span>',
			esc_attr( $color ),
			esc_attr( self::text_on( $color ) ),
			esc_attr( self::user_name( $user_id ) ),
			$current ? ' is-current' : '',
			esc_html( self::initials( $user_id ) )
		);
	}

	/**
	 * Short tab label: "Awaiting Fulfillment - Unpaid" -> "AF-Unpaid", "Awaiting Shipment - Paid" -> "AS-Paid".
	 * Names without " - " (Processing, On hold, Quote…) are left as they are.
	 */
	private static function short_status( $name ) {
		$parts = preg_split( '/\s+[-–—]\s+/u', trim( (string) $name ), 2 );
		if ( 2 !== count( $parts ) ) {
			return $name;
		}
		$words = preg_split( '/\s+/', trim( $parts[0] ), -1, PREG_SPLIT_NO_EMPTY );
		if ( count( $words ) < 2 ) {
			return $name;
		}
		$ini = '';
		foreach ( $words as $w ) {
			$ini .= mb_strtoupper( mb_substr( $w, 0, 1 ) );
		}
		return $ini . '-' . trim( $parts[1] );
	}

	/** Status colors set in Order Status Manager (WooCommerce > Settings > Order Statuses). */
	private static function status_color( $slug ) {
		static $colors = null;
		if ( null === $colors ) {
			$colors = array();
			if ( class_exists( 'WC_Order_Status_Manager_Order_Status' ) ) {
				foreach ( array_keys( wc_get_order_statuses() ) as $k ) {
					$st = new WC_Order_Status_Manager_Order_Status( $k );
					if ( $st->get_id() ) {
						$c = sanitize_hex_color( (string) $st->get_color() );
						if ( $c ) {
							$colors[ substr( $k, 3 ) ] = $c;
						}
					}
				}
			}
		}
		return isset( $colors[ $slug ] ) ? $colors[ $slug ] : '';
	}

	/** "Next Statuses" configured in Order Status Manager for a status (non-prefixed slugs), or []. */
	private static function osm_next_statuses( $slug ) {
		if ( ! class_exists( 'WC_Order_Status_Manager_Order_Status' ) ) {
			return array();
		}
		$st = new WC_Order_Status_Manager_Order_Status( 'wc-' . $slug );
		if ( ! $st->get_id() ) {
			return array();
		}
		$next = $st->get_next_statuses();
		return is_array( $next ) ? array_values( array_filter( array_map( 'strval', $next ) ) ) : array();
	}

	/** slug => [background, text color] for every status that has a color set (for the status pop-up). */
	private static function status_color_map() {
		$out = array();
		foreach ( array_keys( wc_get_order_statuses() ) as $k ) {
			$c = self::status_color( substr( $k, 3 ) );
			if ( $c ) {
				$out[ substr( $k, 3 ) ] = array( $c, self::text_on( $c ) );
			}
		}
		return $out;
	}

	/** Inline style attribute that paints a status button in its status color. */
	private static function status_style( $slug ) {
		$c = self::status_color( $slug );
		return $c ? sprintf( ' style="background:%1$s;border-color:%1$s;color:%2$s"', esc_attr( $c ), esc_attr( self::text_on( $c ) ) ) : '';
	}

	/** Print-invoice link from WooCommerce Print Invoices/Packing Lists (same URL its own Print button uses). */
	private static function pip_print_url( $order_id ) {
		if ( ! function_exists( 'wc_pip' ) ) {
			return '';
		}
		static $nonce = null, $base = null; // made once per page load instead of once per row
		if ( null === $nonce ) {
			$nonce = wp_create_nonce( 'wc_pip_document' );
			$base  = self::orders_url();
		}
		return add_query_arg(
			array(
				'wc_pip_action'   => 'print',
				'wc_pip_document' => 'invoice',
				'order_id'        => $order_id,
				'_wpnonce'        => $nonce,
			),
			$base
		);
	}

	/** Print + email buttons for the "Inv" column. */
	private static function inv_cell( WC_Order $order, $status_label ) {
		$id      = $order->get_id();
		$printed = (int) $order->get_meta( '_wc_pip_invoice_print_count' );
		$mark    = $printed
			? '<span class="ae-oq-printed is-yes" title="Invoice printed ' . $printed . ' time' . ( 1 === $printed ? '' : 's' ) . '">&#10003;</span>'
			: '<span class="ae-oq-printed is-no" title="Invoice not printed yet">&#10007;</span>';
		$out     = '';
		$url     = self::pip_print_url( $id );
		if ( $url ) {
			$out .= '<a class="ae-oq-notesbtn ae-oq-printbtn" href="' . esc_url( $url ) . '" target="_blank" rel="noopener" title="Print invoice"><span class="dashicons dashicons-printer"></span></a>';
		}
		$out .= '<button type="button" class="ae-oq-notesbtn ae-oq-mailbtn" data-id="' . $id . '" data-num="' . esc_attr( $order->get_order_number() ) . '" data-status="' . esc_attr( $status_label ) . '" data-email="' . esc_attr( implode( ', ', AE_OQ_Secondary::all( $order ) ) ) . '" title="Email the customer (invoice or status email)"><span class="dashicons dashicons-email-alt"></span></button>';
		return $out . $mark; // printed ✓ / not printed ✗ sits to the right of the buttons
	}

	/**
	 * Order Status Manager custom emails that go out when an order moves INTO this status
	 * (customer emails only).
	 *
	 * @return WC_Email[]
	 */
	private static function status_emails_for( $status ) {
		if ( ! function_exists( 'WC' ) || ! class_exists( 'WC_Order_Status_Manager_Order_Status_Email' ) ) {
			return array();
		}
		$found = array();
		foreach ( WC()->mailer()->get_emails() as $email ) {
			if ( ! $email instanceof WC_Order_Status_Manager_Order_Status_Email || ! $email->is_customer_email() ) {
				continue;
			}
			foreach ( (array) $email->dispatch_conditions as $cond ) {
				$cond = (string) $cond;
				$tail = '_to_' . $status;
				if ( substr( $cond, -strlen( $tail ) ) === $tail ) {
					$found[] = $email;
					break;
				}
			}
		}
		return $found;
	}

	/**
	 * When the order was created: "5 minutes ago" for the first hour, "3 hours ago" up to 24 hours,
	 * then the date ("Nov 9", or "Nov 9, 2025" for other years). Hover shows the exact date and time.
	 */
	private static function created_label( WC_Order $order ) {
		$d = $order->get_date_created();
		if ( ! $d ) {
			return '';
		}
		$ts   = $d->getTimestamp();
		$diff = max( 0, time() - $ts );
		if ( $diff < MINUTE_IN_SECONDS ) {
			$text = 'just now';
		} elseif ( $diff < HOUR_IN_SECONDS ) {
			$m    = (int) floor( $diff / MINUTE_IN_SECONDS );
			$text = $m . ' minute' . ( 1 === $m ? '' : 's' ) . ' ago';
		} elseif ( $diff < DAY_IN_SECONDS ) {
			$h    = (int) floor( $diff / HOUR_IN_SECONDS );
			$text = $h . ' hour' . ( 1 === $h ? '' : 's' ) . ' ago';
		} else {
			$text = $d->date_i18n( $d->date_i18n( 'Y' ) === wp_date( 'Y' ) ? 'M j' : 'M j, Y' );
		}
		return $text;
	}

	/** Exact creation date/time for the hover tooltip. */
	private static function created_full( WC_Order $order ) {
		$d = $order->get_date_created();
		return $d ? $d->date_i18n( 'F j, Y \a\t g:i a' ) : '';
	}

	/** Initials of whoever created the order in Phone Orders, "Web" for online checkout orders. */
	private static function creator_cell( WC_Order $order ) {
		$creator = (int) $order->get_meta( '_wpo_order_creator' );
		if ( $creator && get_userdata( $creator ) ) {
			$inner = self::initials_badge( $creator, true );
			$name  = self::user_name( $creator );
		} elseif ( 'checkout' === $order->get_created_via() || 'store-api' === $order->get_created_via() ) {
			$creator = 0;
			$inner   = '<span class="ae-oq-webtag">Web</span>';
			$name    = 'Web (placed online by the customer)';
		} else {
			$creator = 0;
			$inner   = '<span class="ae-oq-muted">—</span>';
			$name    = 'nobody';
		}
		// Click to change who created the order (pick a person, then confirm).
		return '<button type="button" class="ae-oq-creatorbtn" data-id="' . (int) $order->get_id() . '" data-num="' . esc_attr( $order->get_order_number() ) . '" data-cur="' . (int) $creator . '" data-curname="' . esc_attr( $name ) . '" title="Created by ' . esc_attr( $name ) . ' (click to change)">' . $inner . '</button>';
	}

	/** Everyone who can work the board, for the "Change creator" list: [ id, name, badge html ]. */
	private static function staff_list() {
		$out = array();
		foreach ( get_users( array( 'capability' => self::CAP, 'orderby' => 'display_name', 'fields' => array( 'ID', 'display_name' ) ) ) as $u ) {
			$out[] = array( (int) $u->ID, $u->display_name, self::initials_badge( (int) $u->ID, true ) );
		}
		return $out;
	}

	/** Changes who is recorded as having created an order (Phone Orders' creator field). user 0 = nobody. */
	public static function ajax_creator() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification -- verify() ran
		$to    = isset( $_POST['user'] ) ? absint( $_POST['user'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order || $order instanceof WC_Order_Refund ) {
			wp_send_json_error( array_merge( self::payload(), array( 'message' => 'Order not found.' ) ) );
		}
		if ( $to && ! user_can( $to, self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'That person can\'t be set as the creator.' ) );
		}
		$from      = (int) $order->get_meta( '_wpo_order_creator' );
		$from_name = $from && get_userdata( $from ) ? self::user_name( $from ) : 'nobody';
		$to_name   = $to ? self::user_name( $to ) : 'nobody';
		if ( $from !== $to ) {
			if ( $to ) {
				$order->update_meta_data( '_wpo_order_creator', $to );
			} else {
				$order->delete_meta_data( '_wpo_order_creator' );
			}
			$order->add_order_note( sprintf( 'Creator changed from %s to %s by %s (Order Queue).', $from_name, $to_name, self::user_name( get_current_user_id() ) ), false, true );
			$order->save();
			self::log( $id, 'creator', '', '', $from_name . ' → ' . $to_name );
			self::bump_board();
		}
		wp_send_json_success( array_merge( self::payload(), array( 'message' => sprintf( 'Order #%s: creator is now %s.', $order->get_order_number(), $to_name ) ) ) );
	}

	private static function badge( $user_id ) {
		$color = self::user_color( $user_id );
		return sprintf(
			'<span class="ae-oq-badge" style="background:%1$s;color:%2$s">%3$s</span>',
			esc_attr( $color ),
			esc_attr( self::text_on( $color ) ),
			esc_html( self::user_name( $user_id ) )
		);
	}

	/** Map of status => [ [slug, label], ... ] for the status pop-up, limited to statuses that exist. */
	private static function next_map() {
		$all = wc_get_order_statuses(); // 'wc-slug' => 'Label'
		$map = array();
		$every = array();
		foreach ( array_keys( $all ) as $k ) {
			if ( 'wc-checkout-draft' !== $k ) {
				$every[] = substr( $k, 3 );
			}
		}
		$froms = array_unique( array_merge( self::queue_statuses(), $every ) );
		foreach ( $froms as $from ) {
			// 1st choice: the "Next Statuses" set for this status in Order Status Manager
			// (WooCommerce > Settings > Order Statuses > edit a status).
			// Fallback if none are set there: the plugin's own NEXT list, then every status.
			$osm     = self::osm_next_statuses( $from );
			$targets = $osm ? $osm : ( isset( self::NEXT[ $from ] ) ? self::NEXT[ $from ] : $every );
			$map[ $from ] = array();
			foreach ( $targets as $to ) {
				if ( $to !== $from && isset( $all[ 'wc-' . $to ] ) ) {
					$map[ $from ][] = array( $to, $all[ 'wc-' . $to ] );
				}
			}
		}
		return $map;
	}

	/**
	 * True if the status is marked "Paid" (Order Status Manager's "Paid" setting feeds
	 * WooCommerce's paid-status list, so this follows whatever is set there).
	 */
	private static function is_paid_status( $status ) {
		$paid = function_exists( 'wc_get_is_paid_statuses' )
			? wc_get_is_paid_statuses()
			: array( 'processing', 'completed', 'awaiting-fulfil-p', 'paid-pickup', 'awaiting-ship-pd' );
		return in_array( $status, (array) $paid, true );
	}

	/** Phone Orders for WooCommerce Pro edit screen for an order (same link the plugin uses itself). */
	private static function phone_orders_slug() {
		return ( class_exists( 'WC_Phone_Orders_Main' ) && ! empty( WC_Phone_Orders_Main::$slug ) )
			? WC_Phone_Orders_Main::$slug
			: 'phone-orders-for-woocommerce';
	}

	/** Phone Orders "create a new order" page. */
	private static function phone_orders_create_url() {
		return add_query_arg( 'page', self::phone_orders_slug(), admin_url( 'admin.php' ) );
	}

	private static function phone_orders_edit_url( $order_id ) {
		return add_query_arg(
			array(
				'page'          => self::phone_orders_slug(),
				'edit_order_id' => $order_id,
			),
			admin_url( 'admin.php' )
		);
	}

	private static function orders_url() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			return admin_url( 'admin.php?page=wc-orders' );
		}
		return admin_url( 'edit.php?post_type=shop_order' );
	}

	/* ------------------------------------------------------------------ *
	 * Rendering
	 * ------------------------------------------------------------------ */

	/** Current view: production/admin mode, status tab, page, search (sent by the board with every request). */
	private static function view_args() {
		$uid  = get_current_user_id();
		$def  = get_user_meta( $uid, 'ae_oq_default_view', true );
		// A default view set in Settings wins when the page opens; otherwise use the last view this person picked.
		$mode = in_array( $def, array( 'production', 'admin' ), true ) ? $def : ( 'admin' === get_user_meta( $uid, 'ae_oq_mode', true ) ? 'admin' : 'production' );
		$st   = 'all';
		$pg   = 1;
		$q    = '';
		$sk   = 'order';
		$sd   = 'desc';
		$tx   = 0;
		if ( 'production' === $mode ) { // the board's own default sort, so the first poll matches the page as loaded
			$sk = 'due';
			$sd = 'asc';
		}
		// phpcs:disable WordPress.Security.NonceVerification -- every AJAX entry point runs verify() first.
		if ( wp_doing_ajax() && isset( $_POST['mode'] ) ) {
			$mode = 'admin' === $_POST['mode'] ? 'admin' : 'production';
			$st   = isset( $_POST['st'] ) ? sanitize_key( wp_unslash( $_POST['st'] ) ) : 'all';
			$pg   = isset( $_POST['pg'] ) ? max( 1, absint( $_POST['pg'] ) ) : 1;
			$q    = isset( $_POST['q'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : '';
			$sk   = isset( $_POST['sk'] ) && in_array( $_POST['sk'], array( 'order', 'due' ), true ) ? $_POST['sk'] : 'order';
			$sd   = isset( $_POST['sd'] ) && 'asc' === $_POST['sd'] ? 'asc' : 'desc';
			$tx   = ! empty( $_POST['tx'] ) ? 1 : 0; // "Tax exempt" filter (Admin view)
			if ( isset( $_POST['pp'] ) ) { // "Show … per page" box: remembered for this person
				$pp = self::clamp_per_page( absint( $_POST['pp'] ) );
				if ( $pp !== self::user_per_page() ) {
					update_user_meta( get_current_user_id(), 'ae_oq_per_page', $pp );
				}
			}
		}
		// phpcs:enable
		if ( 'all' !== $st && 'trash' !== $st && 'draft' !== $st && ! array_key_exists( 'wc-' . $st, wc_get_order_statuses() ) ) {
			$st = 'all';
		}
		return array( 'mode' => $mode, 'st' => $st, 'pg' => $pg, 'q' => $q, 'sk' => $sk, 'sd' => $sd, 'tx' => $tx, 'pp' => self::user_per_page() );
	}

	private static function clamp_per_page( $n ) {
		return max( 5, min( 500, (int) $n ) );
	}

	/** Orders per page for this person: their own number from the board, else the Settings default (25). */
	public static function user_per_page() {
		$n = (int) get_user_meta( get_current_user_id(), 'ae_oq_per_page', true );
		return self::clamp_per_page( $n ? $n : (int) self::setting( 'per_page' ) );
	}

	/** Order counts per status for the Admin view tabs (cached 30s). */
	private static function status_counts() {
		$c = get_transient( 'ae_oq_counts' );
		if ( ! is_array( $c ) ) {
			$c = array();
			// Count with the same order query the list uses, so tab counts always match what you see.
			foreach ( array_keys( wc_get_order_statuses() ) as $k ) {
				$slug = substr( $k, 3 );
				if ( 'checkout-draft' === $slug ) {
					continue; // counted with the Draft tab below
				}
				$res  = wc_get_orders(
					array(
						'type'     => 'shop_order',
						'status'   => array( $slug ),
						'limit'    => 1,
						'paginate' => true,
						'return'   => 'ids',
					)
				);
				$n = $res ? (int) $res->total : 0;
				// Completed always gets a tab; other statuses only when they have orders.
				if ( $n || 'completed' === $slug ) {
					$c[ $slug ] = $n;
				}
			}
			// Draft tab = orders started in the admin/Phone Orders and not finished, plus checkout drafts.
			$drafts     = wc_get_orders( array( 'type' => 'shop_order', 'status' => array( 'draft', 'checkout-draft' ), 'limit' => 1, 'paginate' => true, 'return' => 'ids' ) );
			if ( $drafts && $drafts->total ) {
				$c['draft'] = (int) $drafts->total; // hidden when there are none
			}
			$trash = wc_get_orders( array( 'type' => 'shop_order', 'status' => array( 'trash' ), 'limit' => 1, 'paginate' => true, 'return' => 'ids' ) );
			if ( $trash && $trash->total ) {
				$c['trash'] = (int) $trash->total;
			}
			set_transient( 'ae_oq_counts', $c, 30 );
		}
		return $c;
	}

	/** Every status except checkout drafts (what "All" means, like WooCommerce > Orders). */
	private static function all_list_statuses() {
		$out = array();
		foreach ( array_keys( wc_get_order_statuses() ) as $k ) {
			if ( 'wc-checkout-draft' !== $k ) {
				$out[] = substr( $k, 3 );
			}
		}
		return $out;
	}

	/** Legend buttons (names + counts) for the orders currently shown. */
	private static function legend_html( array $people, $empty_text ) {
		$legend = '';
		$total  = array_sum( array_map( 'intval', $people ) );
		if ( $total > 0 ) {
			$legend .= sprintf(
				'<button type="button" class="ae-oq-person ae-oq-person-all" data-person="all" title="Show every claimed order"><span class="ae-oq-badge" style="background:#000;color:#fff">All Claimed</span> <span class="ae-oq-legend-n">%d</span></button> ',
				$total
			);
		}
		foreach ( $people as $uid => $n ) {
			$legend .= sprintf(
				'<button type="button" class="ae-oq-person" data-person="%1$d" title="Show orders claimed by %2$s">%3$s <span class="ae-oq-legend-n">%4$d</span></button> ',
				$uid,
				esc_attr( self::user_name( $uid ) ),
				self::badge( $uid ),
				(int) $n
			);
		}
		if ( '' === $legend ) {
			return '<span class="ae-oq-muted">' . esc_html( $empty_text ) . '</span>';
		}
		return $legend . '<a href="#" class="ae-oq-legend-clear" hidden>clear</a>';
	}

	/** Admin view: every order, 25 per page, filtered by status tab and search. */
	private static function payload_admin( array $v ) {
		$per      = (int) $v['pp'];
		$statuses = 'all' === $v['st'] ? self::all_list_statuses() : ( 'draft' === $v['st'] ? array( 'draft', 'checkout-draft' ) : array( $v['st'] ) );
		$due_note = '';
		$res      = null;

		// Sorting by Due across pages: due dates aren't a database column, so load the matching
		// orders, sort them here, then cut out the requested page. "All" is limited to active statuses.
		if ( 'due' === $v['sk'] ) {
			$due_statuses = 'all' === $v['st'] ? self::due_statuses() : $statuses;
			$ids_args     = array(
				'type'    => 'shop_order',
				'limit'   => 601,
				'status'  => $due_statuses,
				'orderby' => 'date',
				'order'   => 'DESC',
			);
			if ( '' !== $v['q'] ) {
				$ids_args['s'] = $v['q'];
			}
			if ( $v['tx'] ) {
				$ids_args['meta_query'] = array( array( 'key' => 'is_vat_exempt', 'value' => 'yes' ) );
			}
			// One query that returns the orders themselves (instead of IDs, then loading each order separately).
			$list = array_values( array_filter( (array) wc_get_orders( $ids_args ) ) );
			if ( count( $list ) <= 600 ) {
				$dir = 'asc' === $v['sd'] ? 1 : -1;
				usort(
					$list,
					function ( $a, $b ) use ( $dir ) {
						$da = self::due_ts( $a );
						$db = self::due_ts( $b );
						if ( $da === $db ) {
							return $b->get_id() <=> $a->get_id();
						}
						if ( null === $da ) {
							return 1; // no due date always last
						}
						if ( null === $db ) {
							return -1;
						}
						return ( $da <=> $db ) * $dir;
					}
				);
				$total = count( $list );
				$pages = max( 1, (int) ceil( $total / $per ) );
				$v['pg'] = min( $v['pg'], $pages );
				$res   = (object) array(
					'orders'        => array_slice( $list, ( $v['pg'] - 1 ) * $per, $per ),
					'total'         => $total,
					'max_num_pages' => $pages,
				);
				if ( 'all' === $v['st'] ) {
					$due_note = ' (active statuses only, sorted by due date)';
				}
			}
		}

		if ( null === $res ) {
			$args = array(
				'type'     => 'shop_order',
				'limit'    => $per,
				'page'     => $v['pg'],
				'paginate' => true,
				'orderby'  => 'ID',
				'order'    => 'asc' === $v['sd'] && 'order' === $v['sk'] ? 'ASC' : 'DESC',
				'status'   => $statuses,
			);
			if ( '' !== $v['q'] ) {
				$args['s'] = $v['q'];
			}
			if ( $v['tx'] ) {
				$args['meta_query'] = array( array( 'key' => 'is_vat_exempt', 'value' => 'yes' ) );
			}
			$res = wc_get_orders( $args );
			if ( empty( $res->orders ) && $v['pg'] > 1 && $res->max_num_pages > 0 ) {
				$v['pg']      = (int) $res->max_num_pages;
				$args['page'] = $v['pg'];
				$res          = wc_get_orders( $args );
			}
		}

		$me     = get_current_user_id();
		$rows   = '';
		$people = array();
		if ( class_exists( 'AE_OQ_Proofs' ) ) {
			AE_OQ_Proofs::prime( $res->orders );
		}
		foreach ( $res->orders as $order ) {
			$uid = (int) $order->get_meta( self::META_USER );
			if ( $uid ) {
				$people[ $uid ] = isset( $people[ $uid ] ) ? $people[ $uid ] + 1 : 1;
			}
			$rows .= self::render_row( $order, $uid, $me );
		}
		if ( '' === $rows ) {
			$rows = '<tr class="ae-oq-empty"><td colspan="16">No orders found.</td></tr>';
		}

		// Status tabs.
		$counts = self::status_counts();
		$names  = wc_get_order_statuses();
		$all    = 0;
		foreach ( $counts as $slug => $n ) {
			if ( ! in_array( $slug, array( 'checkout-draft', 'draft', 'trash' ), true ) ) {
				$all += $n;
			}
		}
		$tabs = array( sprintf( '<a href="#" data-st="all" class="ae-oq-chip%s"><span class="ae-oq-chip-name">All</span><span class="count">%s</span></a>', 'all' === $v['st'] ? ' current' : '', number_format_i18n( $all ) ) );
		foreach ( array( 'draft', 'trash' ) as $last ) { // Draft, then Trash, at the end
			if ( isset( $counts[ $last ] ) ) {
				$t = $counts[ $last ];
				unset( $counts[ $last ] );
				$counts[ $last ] = $t;
			}
		}
		foreach ( $counts as $slug => $n ) {
			$full  = 'trash' === $slug ? 'Trash' : ( 'draft' === $slug ? 'Draft' : ( isset( $names[ 'wc-' . $slug ] ) ? $names[ 'wc-' . $slug ] : $slug ) );
			$color = in_array( $slug, array( 'trash', 'draft' ), true ) ? '' : self::status_color( $slug );
			$tabs[] = sprintf(
				'<a href="#" data-st="%1$s" class="ae-oq-chip%2$s%6$s" title="%3$s"%5$s>%7$s<span class="ae-oq-chip-name">%4$s</span><span class="count">%8$s</span></a>',
				esc_attr( $slug ),
				$slug === $v['st'] ? ' current' : '',
				esc_attr( $full ),
				esc_html( self::short_status( $full ) ),
				$color ? ' style="--chip:' . esc_attr( $color ) . '"' : '',
				'trash' === $slug ? ' is-trash' : '',
				$color ? '<span class="ae-oq-chip-dot"></span>' : '',
				number_format_i18n( $n )
			);
		}

		// "Tax exempt" filter: a switch at the end of the status tabs; it narrows whichever status is showing.
		$tabs[] = sprintf(
			'<a href="#" data-tx="1" class="ae-oq-chip ae-oq-chip-tx%s" role="button" aria-pressed="%s" title="Show only orders marked tax exempt (within the status selected)"><span class="ae-oq-chip-name">Tax exempt</span></a>',
			$v['tx'] ? ' current' : '',
			$v['tx'] ? 'true' : 'false'
		);

		$label   = 'all' === $v['st'] ? 'orders' : ( 'trash' === $v['st'] ? 'orders in the Trash' : ( 'draft' === $v['st'] ? 'draft orders' : '&ldquo;' . esc_html( wc_get_order_status_name( $v['st'] ) ) . '&rdquo; orders' ) );
		if ( $v['tx'] ) {
			$label = 'tax exempt ' . $label;
		}
		$summary = '<strong>' . number_format_i18n( $res->total ) . '</strong> ' . $label
			. ( '' !== $v['q'] ? ' matching &ldquo;' . esc_html( $v['q'] ) . '&rdquo;' : '' )
			. ( $due_note ? '<span class="ae-oq-muted">' . esc_html( $due_note ) . '</span>' : '' );

		return array(
			'mode'    => 'admin',
			'rows'    => $rows,
			'summary' => $summary,
			'legend'  => self::legend_html( $people, 'No claimed orders on this page.' ),
			'tabs'    => implode( '', $tabs ),
			'total'   => (int) $res->total,
			'pages'   => max( 1, (int) $res->max_num_pages ),
			'page'    => (int) $v['pg'],
			'time'    => wp_date( 'g:i:s a' ),
			'today'   => strtotime( wp_date( 'Y-m-d' ) ),
		);
	}

	/** Everything the board needs, as HTML fragments. */
	private static function payload() {
		$v = self::view_args();
		if ( 'admin' === $v['mode'] ) {
			return self::payload_admin( $v );
		}
		$orders  = self::queue_orders();
		$me      = get_current_user_id();
		$claimed = 0;
		$people  = array();
		$rows    = '';
		if ( class_exists( 'AE_OQ_Proofs' ) ) {
			AE_OQ_Proofs::prime( $orders );
		}

		foreach ( $orders as $order ) {
			$uid = (int) $order->get_meta( self::META_USER );
			if ( $uid ) {
				$claimed++;
				$people[ $uid ] = isset( $people[ $uid ] ) ? $people[ $uid ] + 1 : 1;
			}
			$rows .= self::render_row( $order, $uid, $me );
		}

		if ( '' === $rows ) {
			$rows = '<tr class="ae-oq-empty"><td colspan="16">The queue is empty.</td></tr>';
		}

		$total     = count( $orders );
		$unclaimed = $total - $claimed;

		$summary = sprintf(
			'<strong>%d</strong> in queue &middot; <strong>%d</strong> being worked on &middot; <strong>%d</strong> open',
			$total,
			$claimed,
			$unclaimed
		);

		$legend = self::legend_html( $people, 'Nobody has claimed an order yet.' );

		return array(
			'mode'      => 'production',
			'rows'      => $rows,
			'summary'   => $summary,
			'legend'    => $legend,
			'time'      => wp_date( 'g:i:s a' ),
			'today'     => strtotime( wp_date( 'Y-m-d' ) ),
		);
	}
}
