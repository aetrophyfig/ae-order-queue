<?php
/**
 * Hold on status-change emails, with Undo (15 seconds by default; Settings > Undo status changes).
 *
 * When someone changes an order's status from the board or the order preview, the status is saved right away, but
 * every email that change would send (to the customer and to the shop) is caught instead of sent. The page then shows
 * an Undo button counting down from 30 seconds:
 *  - nothing pressed: after 30 seconds the page asks the site to send the caught emails (ajax_release);
 *  - Undo pressed:    the status goes back to what it was and the caught emails are thrown away, so nothing is sent;
 *  - page closed:     the page sends them on its way out, and a scheduled job sends any still waiting after 60 seconds.
 * Emails are rebuilt when they are finally sent, so they show the order as it is then.
 */

defined( 'ABSPATH' ) || exit;

final class AE_OQ_Hold {

	const DELAY  = 30;              // seconds the Undo button is offered
	const PREFIX = 'ae_oq_held_';   // option per waiting change: ae_oq_held_<token>
	const CRON   = 'ae_oq_send_held';

	/** While set, emails WooCommerce tries to send are caught: 'hold' keeps them for later, 'drop' throws them away. */
	private static $mode   = '';
	private static $token  = '';
	private static $caught = array();

	public static function init() {
		add_filter( 'woocommerce_mail_callback', array( __CLASS__, 'mail_callback' ), PHP_INT_MAX, 2 );
		add_action( self::CRON, array( __CLASS__, 'release' ) );
	}

	/** Starts catching emails for the rest of this request. Returns the token for this change. */
	public static function begin( $order_id, $from, $to, $secs = self::DELAY ) {
		self::$mode   = 'hold';
		self::$token  = strtolower( wp_generate_password( 16, false, false ) );
		self::$caught = array();
		update_option(
			self::PREFIX . self::$token,
			array( 'order' => (int) $order_id, 'from' => $from, 'to' => $to, 'user' => get_current_user_id(), 'at' => time(), 'emails' => array() ),
			false
		);
		// Emails can also go out at the very end of the request (WooCommerce can queue them until then): save what was caught after that.
		add_action( 'shutdown', array( __CLASS__, 'save_caught' ), 1000 );
		wp_schedule_single_event( time() + max( 5, (int) $secs ) + 30, self::CRON, array( self::$token ) ); // in case the page never asks
		return self::$token;
	}

	public static function catching() {
		return '' !== self::$mode;
	}

	public static function mail_callback( $callback, $email = null ) {
		if ( ! self::$mode || ! $email instanceof WC_Email ) {
			return $callback;
		}
		if ( 'hold' === self::$mode && ! in_array( $email->id, self::$caught, true ) ) {
			self::$caught[] = $email->id;
		}
		return '__return_true'; // not sent now
	}

	public static function save_caught() {
		if ( 'hold' !== self::$mode || ! self::$token ) {
			return;
		}
		$key = self::PREFIX . self::$token;
		$h   = get_option( $key );
		if ( ! is_array( $h ) ) {
			return; // already undone or sent
		}
		$h['emails'] = self::$caught;
		update_option( $key, $h, false );
	}

	private static function get( $token ) {
		$token = preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $token ) );
		if ( '' === $token ) {
			return array( '', null );
		}
		$h = get_option( self::PREFIX . $token );
		return array( $token, is_array( $h ) ? $h : null );
	}

	/** Sends the caught emails now (the 30 seconds are up, the page was closed, or the scheduled job ran). */
	public static function release( $token ) {
		list( $token, $h ) = self::get( $token );
		if ( ! $h ) {
			return false;
		}
		delete_option( self::PREFIX . $token ); // first, so it can't be sent twice
		wp_clear_scheduled_hook( self::CRON, array( $token ) );
		$order = wc_get_order( $h['order'] );
		if ( ! $order || empty( $h['emails'] ) ) {
			return true;
		}
		$mailer = WC()->mailer();
		if ( in_array( 'new_order', (array) $h['emails'], true ) ) { // WooCommerce marked it as sent when it was caught
			$order->delete_meta_data( '_new_order_email_sent' );
			$order->save_meta_data();
		}
		AE_Order_Queue::mail_order( (int) $h['order'] ); // History: these emails belong to this order
		foreach ( $mailer->get_emails() as $email ) {
			if ( in_array( $email->id, (array) $h['emails'], true ) ) {
				try {
					$email->trigger( (int) $h['order'], $order );
				} catch ( \Throwable $e ) {
					continue;
				}
			}
		}
		AE_Order_Queue::mail_order( 0 );
		return true;
	}

	/** Undo: puts the status back and throws the caught emails away (nothing is emailed, either way). */
	public static function undo( $token ) {
		list( $token, $h ) = self::get( $token );
		if ( ! $h ) {
			return new WP_Error( 'gone', 'Too late to undo: the email has already gone out.' );
		}
		$order = wc_get_order( $h['order'] );
		if ( ! $order ) {
			delete_option( self::PREFIX . $token );
			return new WP_Error( 'gone', 'Order not found.' );
		}
		if ( $order->get_status() !== $h['to'] ) {
			return new WP_Error( 'moved', 'The status was changed again in the meantime, so it was not undone.' );
		}
		delete_option( self::PREFIX . $token );
		wp_clear_scheduled_hook( self::CRON, array( $token ) );
		self::$mode = 'drop'; // going back must not email anyone either
		$order->update_status( $h['from'], sprintf( 'Status change undone from the Order Queue by %s (no email was sent).', ( wp_get_current_user()->display_name ? wp_get_current_user()->display_name : 'someone' ) ), true );
		return $h;
	}

	/** The page's 30 seconds are up: send now. */
	public static function ajax_release() {
		check_ajax_referer( 'ae_oq', 'nonce' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_send_json_error();
		}
		self::release( isset( $_POST['token'] ) ? wp_unslash( $_POST['token'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		wp_send_json_success();
	}
}
