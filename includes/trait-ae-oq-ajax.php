<?php
/**
 * A&E Trophy: Orders board: AJAX actions (refresh, claim/release, bulk, print, emails, due date, status).
 * Part of AE_Order_Queue (used as a trait, so self:: calls work exactly as before).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AE_OQ_Ajax {

	/* ------------------------------------------------------------------ *
	 * AJAX
	 * ------------------------------------------------------------------ */

	private static function verify() {
		check_ajax_referer( 'ae_oq', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 );
		}
	}

	public static function ajax_refresh() {
		self::verify();
		$key  = self::board_key();
		$sent = isset( $_POST['ver'] ) ? sanitize_text_field( wp_unslash( $_POST['ver'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- verify() ran
		if ( $sent === $key ) {
			wp_send_json_success( array( 'unchanged' => true, 'time' => wp_date( 'g:i:s a' ), 'pv' => self::VERSION ) );
		}
		$data        = self::payload();
		$data['ver'] = $key;
		$data['pv']  = self::VERSION;
		wp_send_json_success( $data );
	}

	/**
	 * Key for what the board shows right now. It changes when an order is saved, a setting changes,
	 * the day rolls over, or the minute ticks (so the "since" times stay current). While it is unchanged,
	 * a poll skips the full redraw.
	 */
	private static function board_key() {
		return md5( get_current_user_id() . '|' . get_option( self::BOARD_VER, '0' ) . '|' . floor( time() / 60 ) . '|' . wp_date( 'Y-m-d' ) . '|' . wp_json_encode( self::view_args() ) );
	}

	/** Called when an order is saved (new or changed) or a setting is saved. */
	public static function bump_board() {
		update_option( self::BOARD_VER, wp_generate_password( 8, false, false ), false );
		AE_OQ_Signal::touch_later( 'board' ); // open boards see the change without asking WordPress
	}

	/** Removes a one-off print list after the print page has had time to read it. */
	public static function drop_print_ids( $name ) {
		$name = (string) $name;
		if ( 0 === strpos( $name, 'wc_pip_order_ids_' ) ) {
			delete_option( $name );
		}
	}

	/**
	 * Short DB lock so two people clicking Claim at the same instant can't both win.
	 * Returns the owner token on success, false otherwise. Only the owner can release it.
	 */
	private static function lock( $order_id ) {
		global $wpdb;
		$key   = 'ae_oq_lock_' . $order_id;
		$token = wp_generate_password( 12, false, false );
		$val   = time() . '|' . $token;
		$got   = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $key, $val ) );
		if ( ! $got ) {
			$cur  = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
			$then = (int) $cur;
			if ( $then && $then < time() - 15 ) { // stale lock: take it over only if it is still the same stale value
				$got = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $val, $key, $cur ) );
			}
		}
		return $got ? $token : false;
	}

	private static function unlock( $order_id, $token ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s", 'ae_oq_lock_' . $order_id, '%|' . $wpdb->esc_like( $token ) ) ); // phpcs:ignore WordPress.DB
	}

	public static function ajax_claim() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$force = ! empty( $_POST['force'] );
		$me    = get_current_user_id();

		$token = $id ? self::lock( $id ) : false;
		if ( ! $token ) {
			wp_send_json_error( array_merge( self::payload(), array( 'message' => 'Someone else is claiming that order right now.' ) ) );
		}

		$message = '';
		$ok      = false;
		$order   = wc_get_order( $id );

		if ( ! $order ) {
			$message = 'Order not found.';
		} else {
			$current = (int) $order->get_meta( self::META_USER );
			if ( $current === $me ) {
				$ok      = true;
				$message = 'You already have this order.';
			} elseif ( $current && ! $force ) {
				$message = 'Already claimed by ' . self::user_name( $current ) . '.';
			} else {
				$order->update_meta_data( self::META_USER, $me );
				$order->update_meta_data( self::META_TIME, time() );
				$order->update_meta_data( self::META_HIST, self::add_to_history( self::history( $order ), $me ) );
				$order->save();
				$note = $current
					? sprintf( 'Order taken over by %s (was %s).', self::user_name( $me ), self::user_name( $current ) )
					: sprintf( 'Order claimed by %s.', self::user_name( $me ) );
				$order->add_order_note( $note, 0, true );
				self::log( $id, $current ? 'takeover' : 'claim', '', '', $current ? 'Took over from ' . self::user_name( $current ) : '' );
				$ok      = true;
				$message = sprintf( 'Order #%s is yours.', $order->get_order_number() );
			}
		}

		self::unlock( $id, $token );

		$data = array_merge( self::payload(), array( 'message' => $message ) );
		$ok ? wp_send_json_success( $data ) : wp_send_json_error( $data );
	}

	public static function ajax_release() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$me    = get_current_user_id();
		$order = $id ? wc_get_order( $id ) : false;

		if ( ! $order ) {
			wp_send_json_error( array_merge( self::payload(), array( 'message' => 'Order not found.' ) ) );
		}

		$current = (int) $order->get_meta( self::META_USER );
		if ( $current ) {
			$order->delete_meta_data( self::META_USER );
			$order->delete_meta_data( self::META_TIME );
			$order->save();
			$note = $current === $me
				? sprintf( 'Order released by %s.', self::user_name( $me ) )
				: sprintf( '%s released %s\'s claim on this order.', self::user_name( $me ), self::user_name( $current ) );
			$order->add_order_note( $note, 0, true );
			self::log( $id, 'release', '', '', $current === $me ? '' : 'Released ' . self::user_name( $current ) . '\'s claim' );
		}

		wp_send_json_success( array_merge( self::payload(), array( 'message' => sprintf( 'Order #%s released.', $order->get_order_number() ) ) ) );
	}

	/** Switch between Production and Admin view (remembered per person). */
	public static function ajax_mode() {
		self::verify();
		$m = isset( $_POST['set_mode'] ) && 'admin' === $_POST['set_mode'] ? 'admin' : 'production';
		update_user_meta( get_current_user_id(), 'ae_oq_mode', $m );
		wp_send_json_success( self::payload() );
	}

	/**
	 * Opens the Print Invoices plugin's multi-order invoice page. Called by a form POST in a new tab, so no
	 * pop-up is needed. The link is built without wp_nonce_url(), which HTML-escapes its output ("&amp;")
	 * and stops the plugin's print handler from recognising the request.
	 */
	public static function ajax_print_invoices() {
		self::verify();
		if ( ! function_exists( 'wc_pip' ) ) {
			wp_die( 'The Print Invoices plugin is not active.' );
		}
		$ids = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', explode( ',', (string) wp_unslash( $_POST['ids'] ) ) ) ) : array();
		$print = array();
		foreach ( array_unique( $ids ) as $oid ) {
			if ( wc_get_order( $oid ) ) {
				$print[] = (int) $oid;
			}
		}
		$print = array_slice( $print, 0, 100 ); // keeps one print job a sensible size
		if ( ! $print ) {
			wp_die( 'No valid orders to print.' );
		}
		$hash = md5( wp_json_encode( $print ) );
		update_option( 'wc_pip_order_ids_' . $hash, $print, false );
		wp_schedule_single_event( time() + 300, 'ae_oq_drop_print_ids', array( 'wc_pip_order_ids_' . $hash ) );
		// Logged by log_invoice_print() when the print page opens, like every other invoice print.
		$url = add_query_arg(
			array(
				'wc_pip_action'   => 'print',
				'wc_pip_document' => 'invoice',
				'order_id'        => $print[0],
				'order_ids'       => $hash,
				'_wpnonce'        => wp_create_nonce( 'wc_pip_document' ),
			),
			self::orders_url()
		);
		wp_redirect( $url ); // plain URL with real "&" separators
		exit;
	}

	/** Bulk status change for the checked orders (Admin view). */
	public static function ajax_bulk() {
		self::verify();
		$to  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$ids = isset( $_POST['ids'] ) ? array_filter( array_map( 'absint', explode( ',', (string) wp_unslash( $_POST['ids'] ) ) ) ) : array();

		// Empty Trash: permanently delete everything in the Trash (in batches so big trash cans don't time out).
		if ( '__empty' === $to ) {
			if ( ! current_user_can( 'delete_shop_orders' ) ) {
				wp_send_json_error( array_merge( self::payload(), array( 'message' => 'You are not allowed to delete orders.' ) ) );
			}
			$deleted = 0;
			$start   = microtime( true );
			$skip    = array(); // orders that could not be removed; never fetched again in this run
			do {
				$batch    = wc_get_orders( array( 'type' => 'shop_order', 'status' => array( 'trash' ), 'limit' => 50, 'return' => 'ids', 'exclude' => $skip ) );
				$progress = 0;
				foreach ( $batch as $id ) {
					$order = wc_get_order( $id );
					if ( $order && 'trash' === $order->get_status() ) {
						$num = $order->get_order_number();
						$order->delete( true );
						if ( ! wc_get_order( $id ) ) {
							self::log( $id, 'delete', 'trash', '', 'Order #' . $num . ' permanently deleted (Empty Trash)' );
							$deleted++;
							$progress++;
							continue;
						}
					}
					$skip[] = $id;
				}
			} while ( $progress && ( microtime( true ) - $start ) < 20 );
			delete_transient( 'ae_oq_counts' );
			$left = wc_get_orders( array( 'type' => 'shop_order', 'status' => array( 'trash' ), 'limit' => 1, 'paginate' => true, 'return' => 'ids' ) );
			$left = $left ? (int) $left->total : 0;
			$msg  = sprintf( '%d order%s permanently deleted.', $deleted, 1 === $deleted ? '' : 's' )
				. ( $left ? sprintf( ' %d still in the Trash — click Empty Trash again to finish.', $left ) : ' The Trash is empty.' );
			wp_send_json_success( array_merge( self::payload(), array( 'message' => $msg ) ) );
		}

		// Delete permanently (only orders already in the Trash, like WooCommerce > Orders).
		if ( '__delete' === $to ) {
			if ( ! current_user_can( 'delete_shop_orders' ) ) {
				wp_send_json_error( array_merge( self::payload(), array( 'message' => 'You are not allowed to delete orders.' ) ) );
			}
			$deleted = 0;
			foreach ( array_slice( array_unique( $ids ), 0, 100 ) as $id ) {
				$order = wc_get_order( $id );
				if ( $order && 'trash' === $order->get_status() ) {
					$num = $order->get_order_number();
					$order->delete( true );
					self::log( $id, 'delete', 'trash', '', 'Order #' . $num . ' permanently deleted' );
					$deleted++;
				}
			}
			delete_transient( 'ae_oq_counts' );
			wp_send_json_success( array_merge( self::payload(), array( 'message' => sprintf( '%d order%s permanently deleted.', $deleted, 1 === $deleted ? '' : 's' ) ) ) );
		}

		// Restore from the Trash.
		if ( '__restore' === $to ) {
			$restored = 0;
			foreach ( array_slice( array_unique( $ids ), 0, 100 ) as $id ) {
				$order = wc_get_order( $id );
				if ( $order && 'trash' === $order->get_status() && current_user_can( 'delete_shop_orders' ) ) {
					if ( method_exists( $order, 'untrash' ) ) {
						$order->untrash();
					} else {
						wp_untrash_post( $id );
					}
					$after = wc_get_order( $id );
					self::log( $id, 'restore', 'trash', $after ? $after->get_status() : '' );
					$restored++;
				}
			}
			delete_transient( 'ae_oq_counts' );
			wp_send_json_success( array_merge( self::payload(), array( 'message' => sprintf( '%d order%s restored from the Trash.', $restored, 1 === $restored ? '' : 's' ) ) ) );
		}

		// Move to Trash (same as WooCommerce > Orders bulk action; orders can be restored from the Trash there).
		if ( '__trash' === $to ) {
			if ( ! $ids ) {
				wp_send_json_error( array_merge( self::payload(), array( 'message' => 'No orders selected.' ) ) );
			}
			$trashed = 0;
			foreach ( array_slice( array_unique( $ids ), 0, 100 ) as $id ) {
				$order = wc_get_order( $id );
				if ( $order && current_user_can( 'delete_shop_orders' ) ) {
					$was = $order->get_status();
					$order->delete( false );
					self::log( $id, 'trash', $was, 'trash' );
					$trashed++;
				}
			}
			delete_transient( 'ae_oq_counts' );
			wp_send_json_success( array_merge( self::payload(), array( 'message' => sprintf( '%d order%s moved to the Trash.', $trashed, 1 === $trashed ? '' : 's' ) ) ) );
		}

		if ( ! array_key_exists( 'wc-' . $to, wc_get_order_statuses() ) ) {
			wp_send_json_error( array_merge( self::payload(), array( 'message' => 'Unknown status.' ) ) );
		}
		if ( ! $ids ) {
			wp_send_json_error( array_merge( self::payload(), array( 'message' => 'No orders selected.' ) ) );
		}
		$by      = self::user_name( get_current_user_id() );
		$changed = 0;
		foreach ( array_slice( array_unique( $ids ), 0, 100 ) as $id ) {
			$order = wc_get_order( $id );
			if ( $order && $order->get_status() !== $to ) {
				$was = $order->get_status();
				$order->update_status( $to, sprintf( 'Status changed in bulk from the Order Queue by %s.', $by ), true );
				self::log( $id, 'bulk_status', $was, $to );
				$changed++;
			}
		}
		delete_transient( 'ae_oq_counts' );
		$label = wc_get_order_status_name( $to );
		wp_send_json_success( array_merge( self::payload(), array( 'message' => sprintf( '%d order%s changed to %s.', $changed, 1 === $changed ? '' : 's', $label ) ) ) );
	}

	/** Sends the Order Status Manager customer email that matches the order's current status. */
	public static function ajax_send_email() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}

		$status = $order->get_status();
		$label  = wc_get_order_status_name( $status );

		// Recipient for this one send only (defaults to the billing email; never saved to the order).
		$to_raw = isset( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		$to     = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $to_raw ) ) ) as $addr ) {
			if ( ! is_email( $addr ) ) {
				wp_send_json_error( array( 'message' => sprintf( '"%s" is not a valid email address.', $addr ) ) );
			}
			$to[] = sanitize_email( $addr );
		}
		$to = array_values( array_unique( $to ) );
		$default = AE_OQ_Secondary::all( $order ); // billing email + any Secondary Email
		if ( ! $to ) {
			if ( ! $default ) {
				wp_send_json_error( array( 'message' => 'This order has no customer email address.' ) );
			}
			$to = $default;
		}
		$to_str   = implode( ', ', $to );
		$override = ( strtolower( $to_str ) !== strtolower( implode( ', ', $default ) ) );
		$hooked   = array();
		$redirect = function ( $email_id ) use ( $to_str, &$hooked ) {
			$cb = function () use ( $to_str ) {
				return $to_str;
			};
			add_filter( 'woocommerce_email_recipient_' . $email_id, $cb, PHP_INT_MAX );
			$hooked[] = array( 'woocommerce_email_recipient_' . $email_id, $cb );
			AE_OQ_Secondary::$skip = true; // exactly the addresses in the box (the Secondary Email is already in it unless removed)
		};
		$unhook = function () use ( &$hooked ) {
			foreach ( $hooked as $h ) {
				remove_filter( $h[0], $h[1], PHP_INT_MAX );
			}
			$hooked = array();
			AE_OQ_Secondary::$skip = false;
		};
		$to_note = $override ? ' to ' . $to_str . ' (one-time address, not the order\'s usual email)' : '';

		// Option 1: the invoice email (Print Invoices/Packing Lists, restyled by this plugin).
		if ( isset( $_POST['kind'] ) && 'invoice' === $_POST['kind'] ) {
			if ( ! function_exists( 'wc_pip' ) ) {
				wp_send_json_error( array( 'message' => 'Print Invoices/Packing Lists is not active.' ) );
			}
			$doc = wc_pip()->get_document( 'invoice', array( 'order' => $order ) );
			if ( ! $doc ) {
				wp_send_json_error( array( 'message' => 'Could not create the invoice for this order.' ) );
			}
			WC()->payment_gateways();
			WC()->shipping();
			do_action( 'wc_pip_sending_manual_order_email', $doc ); // same as PIP's own "Email invoice" action
			$redirect( 'pip_email_invoice' );
			self::mail_order( $id ); // the invoice email is about a document, not the order: tell History which order it's for
			$doc->send_email();
			self::mail_order( 0 );
			$unhook();
			$order->add_order_note( sprintf( 'Invoice email sent%s from the Order Queue by %s.', $to_note, self::user_name( get_current_user_id() ) ), 0, true );
			self::log( $id, 'email', '', '', 'Invoice email to ' . $to_str );
			wp_send_json_success( array( 'message' => sprintf( 'Sent the invoice email for Order #%s to %s.', $order->get_order_number(), $to_str ) ) );
		}

		// Option 2: the Order Status Manager email for the order's current status.
		$emails = self::status_emails_for( $status );
		if ( ! $emails ) {
			wp_send_json_error( array( 'message' => sprintf( 'There is no customer email set up for "%s" in Order Status Manager.', $label ) ) );
		}

		// Same steps Order Status Manager uses for its "Send … custom email" order action.
		WC()->payment_gateways();
		WC()->shipping();

		$sent = array();
		$off  = array();
		foreach ( $emails as $email ) {
			if ( ! $email->is_enabled() ) {
				$off[] = $email->get_title();
				continue;
			}
			do_action( 'woocommerce_before_resend_order_emails', $order, $email->id );
			$redirect( $email->id );
			$email->trigger( $order->get_id(), $order );
			$unhook();
			do_action( 'woocommerce_after_resend_order_email', $order, $email->id );
			$sent[] = $email->get_title();
		}

		if ( ! $sent ) {
			wp_send_json_error( array( 'message' => sprintf( 'The "%s" email is turned off in WooCommerce > Settings > Emails.', implode( '", "', $off ) ) ) );
		}

		$order->add_order_note(
			sprintf( '%s email notification manually sent%s from the Order Queue by %s.', implode( ', ', $sent ), $to_note, self::user_name( get_current_user_id() ) ),
			0,
			true
		);
		self::log( $id, 'email', '', '', implode( ', ', $sent ) . ' email to ' . $to_str );

		wp_send_json_success(
			array(
				'message' => sprintf( 'Sent the "%s" email for Order #%s to %s.', implode( '", "', $sent ), $order->get_order_number(), $to_str ),
			)
		);
	}

	/** Sets or clears the Order Due Date (same "duedate" field Phone Orders uses, saved as "November 20, 2026"). */
	public static function ajax_set_due() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$iso   = isset( $_POST['date'] ) ? sanitize_text_field( wp_unslash( $_POST['date'] ) ) : '';
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order ) {
			wp_send_json_error( array_merge( self::payload(), array( 'message' => 'Order not found.' ) ) );
		}
		$old = trim( (string) $order->get_meta( 'duedate' ) );
		$by  = self::user_name( get_current_user_id() );

		if ( '' === $iso ) {
			$order->delete_meta_data( 'duedate' );
			$new = '';
		} else {
			$dt = DateTime::createFromFormat( '!Y-m-d', $iso, new DateTimeZone( 'UTC' ) );
			if ( ! $dt || $dt->format( 'Y-m-d' ) !== $iso ) {
				wp_send_json_error( array_merge( self::payload(), array( 'message' => 'That date is not valid.' ) ) );
			}
			$new = $dt->format( 'F j, Y' );
			$order->update_meta_data( 'duedate', $new );
		}
		$order->save();
		$order->add_order_note(
			'' === $new
				? sprintf( 'Order Due Date cleared from the Order Queue by %s (was %s).', $by, $old ? $old : 'empty' )
				: sprintf( 'Order Due Date set to %s from the Order Queue by %s%s.', $new, $by, $old ? ' (was ' . $old . ')' : '' ),
			0,
			true
		);
		self::log( $id, 'due', '', '', ( $old ? $old : 'none' ) . ' → ' . ( $new ? $new : 'none' ) );
		wp_send_json_success(
			array_merge(
				self::payload(),
				array( 'message' => '' === $new ? sprintf( 'Due date cleared for Order #%s.', $order->get_order_number() ) : sprintf( 'Order #%s is now due %s.', $order->get_order_number(), $new ) )
			)
		);
	}

	public static function ajax_status() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$to    = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
		$order = $id ? wc_get_order( $id ) : false;

		if ( ! $order ) {
			wp_send_json_error( array_merge( self::payload(), array( 'message' => 'Order not found.' ) ) );
		}

		$from    = $order->get_status();
		$map     = self::next_map();
		$allowed = isset( $map[ $from ] ) ? wp_list_pluck( $map[ $from ], 0 ) : array();

		if ( ! in_array( $to, $allowed, true ) ) {
			wp_send_json_error( array_merge( self::payload(), array( 'message' => 'That order\'s status changed in the meantime. The board has been refreshed.' ) ) );
		}

		$secs = (int) self::setting( 'undo_secs' );
		$hold = self::setting( 'undo_on' ) ? AE_OQ_Hold::begin( $id, $from, $to, $secs ) : ''; // emails from this change wait, so it can be undone
		$order->update_status( $to, sprintf( 'Status changed from the Order Queue by %s.', self::user_name( get_current_user_id() ) ), true );
		self::log( $id, 'status', $from, $to );

		$label = wc_get_order_status_name( $to );
		$v     = self::view_args();
		$msg   = ( 'admin' === $v['mode'] || in_array( $to, self::queue_statuses(), true ) )
			? sprintf( 'Order #%s is now %s.', $order->get_order_number(), $label )
			: sprintf( 'Order #%s is now %s and has left the queue.', $order->get_order_number(), $label );

		wp_send_json_success( array_merge( self::payload(), array(
			'message' => $msg,
			'hold'    => ! $hold ? null : array( 'token' => $hold, 'secs' => $secs, 'num' => $order->get_order_number(), 'id' => $id, 'label' => $label, 'from' => wc_get_order_status_name( $from ) ),
		) ) );
	}

	/** Undo button: the status goes back and the waiting emails are dropped. */
	public static function ajax_status_undo() {
		self::verify();
		$r = AE_OQ_Hold::undo( isset( $_POST['token'] ) ? wp_unslash( $_POST['token'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( is_wp_error( $r ) ) {
			wp_send_json_error( array_merge( self::payload(), array( 'message' => $r->get_error_message() ) ) );
		}
		self::log( (int) $r['order'], 'status', $r['to'], $r['from'], 'Undone (no email was sent)' );
		$order = wc_get_order( (int) $r['order'] );
		wp_send_json_success( array_merge( self::payload(), array(
			'message' => sprintf( 'Undone: order #%s is back to %s. No email was sent.', $order ? $order->get_order_number() : $r['order'], wc_get_order_status_name( $r['from'] ) ),
		) ) );
	}

	/* ------------------------------------------------------------------ *
	 * Status changes
	 * ------------------------------------------------------------------ */

	/** Keep the menu count fresh. Claims are kept when an order leaves the queue. */
	public static function status_changed( $order_id, $from, $to, $order ) {
		delete_transient( 'ae_oq_counts' );
	}

	/* ------------------------------------------------------------------ *
	 * "Worked by" initials (Orders board)
	 * ------------------------------------------------------------------ */

	/** Initials of everyone who has worked on the order; the current claimer is solid/outlined, earlier ones faded. */
	private static function worked_by_html( WC_Order $order ) {
		$cur  = (int) $order->get_meta( self::META_USER );
		$hist = self::history( $order );
		if ( ! $hist ) {
			return '<span style="color:#a7aaad">&mdash;</span>';
		}
		$out = '';
		foreach ( $hist as $uid ) {
			$out .= self::initials_badge( $uid, $uid === $cur );
		}
		return $out;
	}
}
