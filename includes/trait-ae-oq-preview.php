<?php
/**
 * A&E Trophy: Order preview pop-up and its notes, "Change email" and "Change phone" actions.
 * Part of AE_Order_Queue (used as a trait, so self:: calls work exactly as before).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AE_OQ_Preview {

	/** The order's own shipping method name (Local Pickup, UPS/USPS, Free shipping, Delivery...), or ''. Shown as a tag in the "Change status to" pop-ups. */
	private static function ship_name( WC_Order $order ) {
		foreach ( $order->get_shipping_methods() as $sm ) {
			return trim( (string) $sm->get_name() );
		}
		return '';
	}

	/** The status badge in the preview header: a button that opens "Change status to" with this status's next statuses. */
	private static function preview_status_button( WC_Order $order ) {
		$cur  = $order->get_status();
		$map  = self::next_map();
		$next = array();
		foreach ( isset( $map[ $cur ] ) ? $map[ $cur ] : array() as $o ) {
			$c      = self::status_color( $o[0] );
			$next[] = array( $o[0], $o[1], $c ? $c : '', $c ? self::text_on( $c ) : '' );
		}
		$ship = self::ship_name( $order );
		return '<button type="button" class="ae-oq-pv-status" data-ship="' . esc_attr( $ship ) . '" data-id="' . (int) $order->get_id() . '" data-next="' . esc_attr( wp_json_encode( $next ) ) . '" title="Change status"' . self::status_style( $cur ) . '>'
			. esc_html( wc_get_order_status_name( $cur ) ) . '</button>';
	}

	/** Order preview pop-up (like WooCommerce's order preview). */
	public static function ajax_preview() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}

		$cur = $order->get_currency();
		$na  = '<span class="ae-oq-muted">—</span>';

		// Header.
		$h  = '<div class="ae-oq-pv-head"><h2><span class="ae-oq-pv-kicker">Order preview</span>Order #' . esc_html( $order->get_order_number() ) . '</h2>'
			. self::preview_status_button( $order )
			. '<button type="button" class="ae-oq-pv-close" aria-label="Close">&times;</button></div>';

		$h .= '<div class="ae-oq-pv-body">';

		// Billing / shipping.
		$bill  = $order->get_formatted_billing_address();
		$ship  = $order->get_formatted_shipping_address();
		$email = $order->get_billing_email();
		$bph   = $order->get_billing_phone();
		$sph   = $order->get_shipping_phone();
		$note  = trim( (string) $order->get_customer_note() );

		$h .= '<div class="ae-oq-pv-cols"><div>'
			. '<h3>Billing details</h3><p>' . ( $bill ? wp_kses_post( $bill ) : $na ) . '</p>';
		$h .= '<h4>Email</h4><p>'
			. ( $email ? '<a class="ae-oq-pv-mail" href="' . esc_attr( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>' : '<span class="ae-oq-muted">none</span>' )
			. ' <button type="button" class="ae-oq-pv-fixmail" data-id="' . (int) $id . '" data-email="' . esc_attr( $email ) . '"'
			. ' data-account="' . ( $order->get_customer_id() ? '1' : '0' ) . '">Change</button></p>';
		$sec = AE_OQ_Secondary::emails( $order );
		$h  .= '<h4>Secondary email</h4><p>'
			. ( $sec ? implode( ', ', array_map( function ( $e ) {
				return '<a href="' . esc_attr( 'mailto:' . $e ) . '">' . esc_html( $e ) . '</a>';
			}, $sec ) ) : '<span class="ae-oq-muted">none</span>' )
			. ' <button type="button" class="ae-oq-pv-fixmail ae-oq-pv-fixsec" data-id="' . (int) $id . '" data-email="' . esc_attr( implode( ', ', $sec ) ) . '">Change</button></p>';
		$h .= '<h4>Phone</h4><p>'
			. ( $bph ? '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $bph ) ) . '">' . esc_html( $bph ) . '</a>' : '<span class="ae-oq-muted">none</span>' )
			. ' <button type="button" class="ae-oq-pv-fixmail ae-oq-pv-fixphone" data-id="' . (int) $id . '" data-phone="' . esc_attr( $bph ) . '"'
			. ' data-account="' . ( $order->get_customer_id() ? '1' : '0' ) . '">Change</button></p>';
		if ( $order->get_payment_method_title() ) {
			$h .= '<h4>Payment via</h4><p>' . esc_html( $order->get_payment_method_title() ) . '</p>';
		}
		if ( $order->needs_payment() ) { // same link the customer gets in their emails ("here online")
			$pay = $order->get_checkout_payment_url();
			$h  .= '<h4>Customer payment page</h4><p><a href="' . esc_url( $pay ) . '" target="_blank" rel="noopener noreferrer" title="Right-click and choose Open in incognito / private window to see it as the customer does">Open in incognito/private window</a>'
				. ' <button type="button" class="ae-oq-pv-fixmail ae-oq-pv-copypay" data-url="' . esc_attr( $pay ) . '" title="Copy the link, then paste it into a private/incognito window to see it as the customer does">Copy link</button></p>';
		}
		$h .= '</div><div><h3>Shipping details</h3><p>' . ( $ship ? wp_kses_post( $ship ) : $na ) . '</p>';
		if ( $sph ) {
			$h .= '<h4>Phone</h4><p><a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $sph ) ) . '">' . esc_html( $sph ) . '</a></p>';
		}
		if ( '' !== $note ) {
			$h .= '<h4>Note</h4><p>' . nl2br( esc_html( $note ) ) . '</p>';
		}
		$h .= '</div></div>';

		// Order creation date + due date (left), shipping method + Net 30 (right).
		$due   = self::due_info( $order );
		$dueTx = $due['ts'] ? self::nice_date( $due['ts'] ) : ( $due['label'] ? $due['label'] : '' );
		if ( count( $due['all'] ) > 1 ) {
			$dueTx .= ' (all dates: ' . implode( ', ', array_map( array( __CLASS__, 'nice_date_str' ), $due['all'] ) ) . ')';
		}
		$made = $order->get_date_created();
		$h   .= '<div class="ae-oq-pv-cols"><div><h3>Order Creation Date</h3><p>' . ( $made ? esc_html( $made->date_i18n( 'F j, Y' ) ) : $na ) . '</p>'
			. '<h3>Order Due Date</h3><p>' . ( $dueTx ? esc_html( $dueTx ) : $na ) . '</p></div>'
			. '<div><h3>Shipping Method</h3><p>' . ( $order->get_shipping_method() ? esc_html( $order->get_shipping_method() ) : $na ) . '</p>'
			. '<h3>Net 30</h3><p>' . ( '1' === (string) $order->get_meta( 'net30' ) ? 'Yes' : 'No' ) . '</p></div></div>';

		// Items.
		$h .= '<table class="ae-oq-pv-items"><thead><tr><th>Product</th><th class="num">Price</th><th class="num">Quantity</th><th class="num">Tax</th><th class="num">Total</th></tr></thead><tbody>';
		foreach ( $order->get_items() as $item ) {
			$meta = '';
			foreach ( $item->get_formatted_meta_data( '_', true ) as $m ) {
				$meta .= '<tr><th>' . wp_kses_post( $m->display_key ) . ':</th><td>' . wp_kses_post( $m->display_value ) . '</td></tr>';
			}
			$sku = '';
			$product = is_callable( array( $item, 'get_product' ) ) ? $item->get_product() : null;
			if ( $product && $product->get_sku() ) {
				$sku = '<div class="ae-oq-muted ae-oq-small">SKU: ' . esc_html( $product->get_sku() ) . '</div>';
			}
			$h .= '<tr><td><strong>' . esc_html( $item->get_name() ) . '</strong>' . $sku
				. ( $meta ? '<table class="ae-oq-pv-meta">' . $meta . '</table>' : '' ) . '</td>'
				. '<td class="num">' . ( (float) $item->get_quantity() ? wp_kses_post( wc_price( (float) $item->get_subtotal() / (float) $item->get_quantity(), array( 'currency' => $cur ) ) ) : '' ) . '</td>'
				. '<td class="num">' . esc_html( $item->get_quantity() ) . '</td>'
				. '<td class="num">' . wp_kses_post( wc_price( $item->get_total_tax(), array( 'currency' => $cur ) ) ) . '</td>'
				. '<td class="num">' . wp_kses_post( wc_price( $item->get_total(), array( 'currency' => $cur ) ) ) . '</td></tr>';
		}
		foreach ( $order->get_fees() as $fee ) {
			$h .= '<tr><td>' . esc_html( $fee->get_name() ) . '</td><td></td><td></td>'
				. '<td class="num">' . wp_kses_post( wc_price( $fee->get_total_tax(), array( 'currency' => $cur ) ) ) . '</td>'
				. '<td class="num">' . wp_kses_post( wc_price( $fee->get_total(), array( 'currency' => $cur ) ) ) . '</td></tr>';
		}
		$h .= '</tbody><tfoot>';
		if ( (float) $order->get_shipping_total() ) {
			$h .= '<tr><td colspan="4" class="num">Shipping</td><td class="num">' . wp_kses_post( wc_price( $order->get_shipping_total(), array( 'currency' => $cur ) ) ) . '</td></tr>';
		}
		$h .= '<tr><td colspan="4" class="num">Tax</td><td class="num">' . wp_kses_post( wc_price( $order->get_total_tax(), array( 'currency' => $cur ) ) ) . '</td></tr>'
			. '<tr class="ae-oq-pv-total"><td colspan="4" class="num">Order total</td><td class="num">' . wp_kses_post( $order->get_formatted_order_total() ) . '</td></tr>'
			. '</tfoot></table>';

		$h .= AE_OQ_Proofs::preview_html( $order ); // customer proof portal
		$h .= '</div>'; // body

		// Footer buttons: Claim on the left; Open, Duplicate and Edit order on the right.
		$h .= '<div class="ae-oq-pv-foot">';
		// Claim (bottom left), same rules as the board's Claim column. Only while the order is in production.
		if ( in_array( $order->get_status(), self::queue_statuses(), true ) ) {
			$cuid = (int) $order->get_meta( self::META_USER );
			if ( ! $cuid ) {
				$h .= '<button type="button" class="button button-primary ae-oq-pv-claim" data-id="' . (int) $id . '">Claim</button>';
			} elseif ( get_current_user_id() === $cuid ) {
				$h .= '<span class="ae-oq-pv-mine">&#10003; Claimed by you</span>';
			} else {
				$h .= '<button type="button" class="button ae-oq-pv-claim" data-id="' . (int) $id . '" data-who="' . esc_attr( self::user_name( $cuid ) ) . '">Take over from ' . esc_html( self::user_name( $cuid ) ) . '</button>';
			}
		}
		$h .= '<div class="ae-oq-pv-acts">';
		$h .= '<a class="button" href="' . esc_url( $order->get_edit_order_url() ) . '" target="_blank" rel="noopener">Open order</a>';
		// Duplicate order: same link Phone Orders uses (opens a new Phone Orders order pre-filled from this one). Any status.
		$h .= '<a class="button ae-oq-pv-dup" href="' . esc_url( add_query_arg( array( 'page' => self::phone_orders_slug(), 'copy_order_id' => $id ), admin_url( 'admin.php' ) ) ) . '" target="_blank" rel="noopener">Duplicate order</a>';
		// Edit: unpaid orders only (same rule as the Edit column).
		if ( ! self::is_paid_status( $order->get_status() ) ) {
			$h .= '<a class="button ae-oq-pv-edit" href="' . esc_url( self::phone_orders_edit_url( $id ) ) . '" target="_blank" rel="noopener">Edit order</a>';
		}
		$h .= '</div>';
		$h .= '</div>';

		wp_send_json_success( array( 'html' => $h, 'pv' => self::VERSION ) );
	}

	public static function ajax_notes() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}

		$kind = ( isset( $_POST['kind'] ) && 'customer' === $_POST['kind'] ) ? 'customer' : 'internal';
		wp_send_json_success(
			array(
				'html'     => self::notes_html( $order, $kind ),
				'provided' => 'customer' === $kind ? (string) $order->get_customer_note() : '',
			)
		);
	}

	/** HTML for the Log (private notes) or Info (customer notes) window. */
	private static function notes_html( WC_Order $order, $kind ) {
		$id    = $order->get_id();
		$notes = wc_get_order_notes(
			array(
				'order_id' => $id,
				'type'     => $kind,
				'orderby'  => 'date_created',
				'order'    => 'DESC',
			)
		);

		$html = '';

		// The note the customer typed at checkout (or that was entered as the "Customer provided note").
		if ( 'customer' === $kind ) {
			$provided = trim( (string) $order->get_customer_note() );
			if ( '' !== $provided ) {
				$html .= '<div class="ae-oq-note-label">Customer provided note</div>'
					. '<div class="ae-oq-note-body ae-oq-note-provided">' . wpautop( wptexturize( esc_html( $provided ) ) ) . '</div>';
			}
			if ( $notes ) {
				$html .= '<div class="ae-oq-note-label">Notes sent to the customer</div>';
			}
		}

		if ( ! $notes ) {
			if ( '' === $html ) {
				$html = '<div class="ae-oq-pop-empty">' . ( 'customer' === $kind ? 'No customer notes on this order.' : 'No private notes on this order.' ) . '</div>';
			}
			return $html;
		}

		$html .= '<ol>';
		foreach ( $notes as $note ) {
			$by   = ( $note->added_by && 'system' !== $note->added_by ) ? $note->added_by : 'System';
			$when = $note->date_created ? $note->date_created->date_i18n( 'M j, Y \\a\\t g:i a' ) : '';
			$html .= '<li><div class="ae-oq-note-body">' . wpautop( wptexturize( wp_kses_post( $note->content ) ) ) . '</div>'
				. '<div class="ae-oq-note-meta">' . esc_html( $when ) . ' &middot; ' . esc_html( $by ) . '</div></li>';
		}
		$html .= '</ol>';

		return $html;
	}

	/** Edits the order's "Customer provided note" from the Info window. */
	public static function ajax_set_customer_note() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$text  = isset( $_POST['note'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) ) : '';
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}
		$old = trim( (string) $order->get_customer_note() );
		if ( $old === $text ) {
			wp_send_json_success( array( 'html' => self::notes_html( $order, 'customer' ), 'provided' => $old, 'message' => 'No changes to save.' ) );
		}
		$order->set_customer_note( mb_substr( $text, 0, 5000 ) );
		$order->save();
		$order->add_order_note(
			sprintf( 'Customer provided note %s from the Order Queue by %s.', '' === $text ? 'cleared' : 'edited', self::user_name( get_current_user_id() ) )
			. ( '' !== $old ? ' Previous note: "' . mb_substr( $old, 0, 500 ) . '"' : '' ),
			0,
			true
		);
		self::log( $id, 'info_edit', '', '', mb_substr( $text, 0, 200 ) );
		wp_send_json_success(
			array(
				'html'     => self::notes_html( $order, 'customer' ),
				'provided' => (string) $order->get_customer_note(),
				'message'  => sprintf( 'Customer note updated on Order #%s.', $order->get_order_number() ),
			)
		);
	}

	/** Adds a private note to an order from the Log window. */
	public static function ajax_add_note() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$text  = isset( $_POST['note'] ) ? trim( sanitize_textarea_field( wp_unslash( $_POST['note'] ) ) ) : '';
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}
		if ( '' === $text ) {
			wp_send_json_error( array( 'message' => 'Type a note first.' ) );
		}
		$order->add_order_note( mb_substr( $text, 0, 2000 ), 0, true ); // private note, credited to the current user
		self::log( $id, 'note', '', '', mb_substr( $text, 0, 200 ) );
		wp_send_json_success(
			array(
				'html'    => self::notes_html( $order, 'internal' ),
				'message' => sprintf( 'Note added to Order #%s.', $order->get_order_number() ),
			)
		);
	}

	/**
	 * Corrects a customer's email everywhere: all of their orders, past and present (billing email),
	 * and, if the order has a customer account: account email, WooCommerce billing email,
	 * username (= part before the @), and nickname/display name when those were based on the old email.
	 */
	public static function ajax_fix_email() {
		self::verify();
		global $wpdb;
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$new   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}
		if ( ! $new || ! is_email( $new ) ) {
			wp_send_json_error( array( 'message' => 'That email address doesn\'t look right.' ) );
		}
		$old = (string) $order->get_billing_email();
		if ( strtolower( $old ) === strtolower( $new ) ) {
			wp_send_json_error( array( 'message' => 'That is already the email on this order.' ) );
		}
		$by      = self::user_name( get_current_user_id() );
		$uid     = (int) $order->get_customer_id();
		$summary = array();

		if ( $uid ) {
			$user = get_userdata( $uid );
			if ( ! $user ) {
				$uid = 0;
			} else {
				if ( ! current_user_can( 'edit_user', $uid ) ) {
					wp_send_json_error( array( 'message' => 'You are not allowed to edit this customer\'s account.' ) );
				}
				if ( user_can( $uid, self::CAP ) ) {
					wp_send_json_error( array( 'message' => 'This order belongs to a staff account. Change that email under Users instead.' ) );
				}
				$owner = email_exists( $new );
				if ( $owner && (int) $owner !== $uid ) {
					wp_send_json_error( array( 'message' => sprintf( '%s is already used by another customer account (%s). Nothing was changed.', $new, self::user_name( (int) $owner ) ) ) );
				}

				// New username = the part before the @, made unique with a number if needed.
				$base  = sanitize_user( strtolower( strstr( $new, '@', true ) ), true );
				$base  = '' === $base ? 'customer' : $base;
				$login = $base;
				$n     = 2;
				while ( ( $taken = username_exists( $login ) ) && (int) $taken !== $uid ) {
					$login = $base . $n++;
				}

				// Nickname / display name: only replace them if they were based on the old email.
				$old_prefix = strtolower( (string) strstr( (string) $user->user_email, '@', true ) );
				$was_auto   = function ( $v ) use ( $old_prefix, $user, $old ) {
					$v = strtolower( trim( (string) $v ) );
					return '' === $v || $v === $old_prefix || $v === strtolower( $user->user_login ) || $v === strtolower( $user->user_email ) || $v === strtolower( $old );
				};
				$update = array( 'ID' => $uid, 'user_email' => $new );
				if ( $was_auto( get_user_meta( $uid, 'nickname', true ) ) ) {
					$update['nickname'] = $login;
				}
				if ( $was_auto( $user->display_name ) ) {
					$update['display_name'] = $login;
				}

				add_filter( 'send_email_change_email', '__return_false', 99 ); // don't email the wrong (old) address
				$res = wp_update_user( $update );
				remove_filter( 'send_email_change_email', '__return_false', 99 );
				if ( is_wp_error( $res ) ) {
					wp_send_json_error( array( 'message' => 'Could not update the account: ' . $res->get_error_message() ) );
				}

				// WordPress has no API for renaming a username, so update it directly.
				$old_login = $user->user_login;
				if ( $login !== $old_login ) {
					$wpdb->update( $wpdb->users, array( 'user_login' => $login, 'user_nicename' => sanitize_title( $login ) ), array( 'ID' => $uid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					clean_user_cache( $uid );
				}

				// WooCommerce billing email on the account (also refreshes the customer lookup table).
				$customer = new WC_Customer( $uid );
				$customer->set_billing_email( $new );
				$customer->save();

				$summary[] = 'account email';
				if ( $login !== $old_login ) {
					$summary[] = 'username ' . $old_login . ' → ' . $login;
				}
				if ( isset( $update['nickname'] ) || isset( $update['display_name'] ) ) {
					$summary[] = 'nickname/display name';
				}
			}
		}

		// Orders: this one plus the customer's other orders — open ones only, or all past and present (never the Trash).
		// Guest orders (no account) are matched by the old email address instead.
		$ids  = array( $id );
		$scope    = ( isset( $_POST['scope'] ) && 'all' === $_POST['scope'] ) ? 'all' : 'open';
		$statuses = array_merge( self::all_list_statuses(), array( 'checkout-draft', 'draft' ) );
		if ( 'open' === $scope ) {
			$statuses = array_diff( $statuses, array( 'completed', 'cancelled', 'refunded', 'failed' ) );
		}
		$args = array( 'type' => 'shop_order', 'status' => array_values( $statuses ), 'limit' => -1, 'return' => 'ids' );
		if ( $uid ) {
			$args['customer_id'] = $uid;
			$more = wc_get_orders( $args );
		} elseif ( '' !== $old ) {
			$args['customer_id']   = 0;
			$args['billing_email'] = $old;
			$more = wc_get_orders( $args );
		} else {
			$more = array();
		}
		$ids = array_unique( array_merge( $ids, array_map( 'intval', (array) $more ) ) );
		$changed = 0;
		foreach ( $ids as $oid ) {
			$o = wc_get_order( $oid );
			if ( ! $o ) {
				continue;
			}
			$was = (string) $o->get_billing_email();
			if ( strtolower( $was ) === strtolower( $new ) ) {
				continue;
			}
			$o->set_billing_email( $new );
			$o->save();
			$o->add_order_note( sprintf( 'Customer email corrected from %s to %s from the Order Queue by %s.', $was ? $was : '(none)', $new, $by ), 0, true );
			$changed++;
		}
		$summary[] = sprintf( '%d %sorder%s', $changed, 'all' === $scope ? '' : 'open ', 1 === $changed ? '' : 's' );

		self::log( $id, 'email_fix', '', '', $old . ' → ' . $new . ' (' . implode( ', ', $summary ) . ')' );

		wp_send_json_success(
			array(
				'message' => sprintf( 'Email changed to %s — updated %s.', $new, implode( ', ', $summary ) ),
			)
		);
	}

	/**
	 * Corrects a customer's phone number: billing + shipping phone on this order and the customer's
	 * other orders (open only, or all), plus the billing/shipping phone on their account.
	 * Guest orders (no account) are matched by billing email.
	 */
	/** Order preview "Change" next to Secondary email: saves it on this order only (empty removes it). */
	public static function ajax_fix_secondary() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}
		$raw  = isset( $_POST['email'] ) ? wp_unslash( (string) $_POST['email'] ) : '';
		$keep = array();
		foreach ( preg_split( '/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY ) as $p ) {
			$e = sanitize_email( trim( $p, " \t<>\"'" ) );
			if ( ! is_email( $e ) ) {
				wp_send_json_error( array( 'message' => sprintf( '"%s" is not a valid email address.', $p ) ) );
			}
			if ( ! in_array( strtolower( $e ), array_map( 'strtolower', $keep ), true ) ) {
				$keep[] = $e;
			}
		}
		$old = implode( ', ', AE_OQ_Secondary::emails( $order ) );
		$new = implode( ', ', $keep );
		if ( strtolower( $old ) === strtolower( $new ) ) {
			wp_send_json_success( array( 'message' => 'No change.' ) );
		}
		$order->update_meta_data( AE_OQ_Secondary::META, $new );
		$order->save();
		$by = self::user_name( get_current_user_id() );
		$order->add_order_note( '' === $new ? sprintf( 'Secondary email %s removed by %s.', $old, $by ) : sprintf( 'Secondary email changed from %s to %s by %s.', '' !== $old ? $old : '(none)', $new, $by ), 0, true );
		self::log( $id, 'secondary_email', '', '', ( '' !== $old ? $old : '(none)' ) . ' → ' . ( '' !== $new ? $new : '(none)' ) );
		self::bump_board();
		wp_send_json_success( array( 'message' => '' === $new ? 'Secondary email removed.' : 'Secondary email saved: ' . $new ) );
	}

	public static function ajax_fix_phone() {
		self::verify();
		$id    = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0;
		$new   = isset( $_POST['phone'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['phone'] ) ) ) : '';
		$order = $id ? wc_get_order( $id ) : false;
		if ( ! $order ) {
			wp_send_json_error( array( 'message' => 'Order not found.' ) );
		}
		if ( strlen( preg_replace( '/\D/', '', $new ) ) < 7 || strlen( $new ) > 20 ) {
			wp_send_json_error( array( 'message' => 'That phone number doesn\'t look right (7+ digits, 20 characters max).' ) );
		}
		$old = (string) $order->get_billing_phone();
		$by  = self::user_name( get_current_user_id() );
		$uid = (int) $order->get_customer_id();
		$summary = array();
		// Same number, ignoring formatting: "(919) 555-1234" == "919-555-1234".
		$same = function ( $a, $b ) {
			return preg_replace( '/\D/', '', (string) $a ) === preg_replace( '/\D/', '', (string) $b );
		};

		if ( $uid && get_userdata( $uid ) ) {
			if ( ! current_user_can( 'edit_user', $uid ) ) {
				wp_send_json_error( array( 'message' => 'You are not allowed to edit this customer\'s account.' ) );
			}
			$customer = new WC_Customer( $uid );
			$acct_old = (string) $customer->get_billing_phone();
			$customer->set_billing_phone( $new );
			if ( '' !== $acct_old && $same( $customer->get_shipping_phone(), $acct_old ) ) {
				$customer->set_shipping_phone( $new );
			}
			$customer->save();
			$summary[] = 'account';
		} else {
			$uid = 0;
		}

		$scope    = ( isset( $_POST['scope'] ) && 'all' === $_POST['scope'] ) ? 'all' : 'open';
		$statuses = array_merge( self::all_list_statuses(), array( 'checkout-draft', 'draft' ) );
		if ( 'open' === $scope ) {
			$statuses = array_diff( $statuses, array( 'completed', 'cancelled', 'refunded', 'failed' ) );
		}
		$args  = array( 'type' => 'shop_order', 'status' => array_values( $statuses ), 'limit' => -1, 'return' => 'ids' );
		$email = (string) $order->get_billing_email();
		if ( $uid ) {
			$args['customer_id'] = $uid;
			$more = wc_get_orders( $args );
		} elseif ( '' !== $email ) {
			$args['customer_id']   = 0;
			$args['billing_email'] = $email;
			$more = wc_get_orders( $args );
		} else {
			$more = array();
		}
		$ids     = array_unique( array_merge( array( $id ), array_map( 'intval', (array) $more ) ) );
		$changed = 0;
		foreach ( $ids as $oid ) {
			$o = wc_get_order( $oid );
			if ( ! $o ) {
				continue;
			}
			$was_b = (string) $o->get_billing_phone();
			$was_s = (string) $o->get_shipping_phone();
			// Shipping phone only changes when it was the same number as the old billing phone.
			$ship_too = '' !== $was_b && '' !== $was_s && $same( $was_s, $was_b );
			if ( $was_b === $new && ( ! $ship_too || $was_s === $new ) ) {
				continue;
			}
			$o->set_billing_phone( $new );
			if ( $ship_too ) {
				$o->set_shipping_phone( $new );
			}
			$o->save();
			$o->add_order_note( sprintf( 'Customer phone corrected from %s to %s from the Order Queue by %s.', '' !== $was_b ? $was_b : '(none)', $new, $by ), 0, true );
			$changed++;
		}
		array_unshift( $summary, sprintf( '%d %sorder%s', $changed, 'all' === $scope ? '' : 'open ', 1 === $changed ? '' : 's' ) );

		self::log( $id, 'phone_fix', '', '', ( '' !== $old ? $old : '(none)' ) . ' → ' . $new . ' (' . implode( ', ', $summary ) . ')' );

		wp_send_json_success(
			array(
				'message' => sprintf( 'Phone changed to %s — updated %s.', $new, implode( ' and the customer ', $summary ) ),
			)
		);
	}
}
