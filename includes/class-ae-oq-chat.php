<?php
/**
 * New-chat alerts for the Tidio panel on the board.
 *
 * The Tidio panel is Tidio's own site in a frame, so the board can't see messages arrive inside it. Instead, the chat
 * widget on the store itself reports each message a visitor sends (Tidio's "messageFromVisitor" event, available on
 * every Tidio plan). This changes the tiny "chat" signal file (see class-ae-oq-signal.php), and boards with the Tidio
 * button watch that file to flash the button, blink the tab title and show a desktop notification.
 *
 * Only website chat messages are reported (not Messenger, Instagram or email conversations connected to Tidio).
 */

defined( 'ABSPATH' ) || exit;

final class AE_OQ_Chat {

	public static function init() {
		add_action( 'wp_ajax_nopriv_ae_oq_chat_ping', array( __CLASS__, 'ajax_ping' ) );
		add_action( 'wp_ajax_ae_oq_chat_ping', array( __CLASS__, 'ajax_ping' ) );
		add_action( 'wp_footer', array( __CLASS__, 'store_script' ), 99 );
	}

	/** A visitor sent a chat message on the store. Rate-limited, since anyone can call it (worst case: a needless flash). */
	public static function ajax_ping() {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$key = 'ae_oq_chat_' . md5( $ip );
		if ( get_transient( $key ) ) {
			wp_send_json_success( array( 'skipped' => true ) );
		}
		set_transient( $key, 1, 5 );
		$last = (int) get_transient( 'ae_oq_chat_last' );
		if ( $last && time() - $last < 2 ) { // several visitors at once: one alert is enough
			wp_send_json_success( array( 'skipped' => true ) );
		}
		set_transient( 'ae_oq_chat_last', time(), 60 );
		AE_OQ_Signal::touch( 'chat' );
		wp_send_json_success();
	}

	/** On the store: report each visitor message to the site. Small, and safe on cached pages (no per-visitor data). */
	public static function store_script() {
		if ( is_admin() ) {
			return;
		}
		?>
		<script>
		(function () {
			var url = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>, last = 0;
			function ping(d) {
				if (d && d.type === 'satisfaction_survey_rating') return;
				var now = Date.now(); if (now - last < 4000) return; last = now;
				try {
					var f = new FormData(); f.append('action', 'ae_oq_chat_ping');
					if (navigator.sendBeacon) navigator.sendBeacon(url, f); else fetch(url, { method: 'POST', body: f, keepalive: true });
				} catch (e) {}
			}
			function ready() { try { window.tidioChatApi.on('messageFromVisitor', ping); } catch (e) {} }
			if (window.tidioChatApi) window.tidioChatApi.on('ready', ready);
			else document.addEventListener('tidioChat-ready', ready);
		})();
		</script>
		<?php
	}
}
