<?php
/**
 * Secondary Email: an extra person who gets the customer's emails for an order.
 *
 * Staff fill in "Secondary Email" on the Phone Orders screen (a Phone Orders custom field saved to the order as meta
 * `secondary_email`; several addresses can be separated with commas). When it's filled in:
 *  - every customer email WooCommerce sends for that order (invoice, status emails, order notes, completed...) also
 *    goes to it, on the same email;
 *  - the order preview's proof box and the board's "Send email" window start with both addresses filled in.
 * Empty field: nothing changes.
 */

defined( 'ABSPATH' ) || exit;

final class AE_OQ_Secondary {

	const META = 'secondary_email';

	/** Set while staff send an email to a one-time address they typed, so it isn't copied to anyone else. */
	public static $skip = false;

	public static function init() {
		add_filter( 'woocommerce_mail_callback_params', array( __CLASS__, 'add_to_email' ), 20, 2 );
		add_action( 'admin_footer', array( __CLASS__, 'phone_orders_field' ) );
	}

	/**
	 * Phone Orders screen: its "text" custom field is a resizable box. Make the "Secondary Email" one look and act
	 * like a one-line email box: no resize corner, one line tall (same height as the other boxes), Enter adds no
	 * new line, and pasted line breaks become ", ". It is found by its label, so the other boxes are untouched.
	 */
	public static function phone_orders_field() {
		if ( ! isset( $_GET['page'] ) || 'phone-orders-for-woocommerce' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		?>
		<style>textarea.ae-oq-oneline{display:block;width:50% !important;min-width:300px;max-width:100%;vertical-align:top;margin:6px 0 0 !important;resize:none !important;overflow:hidden !important;white-space:nowrap;line-height:1.4 !important;padding-top:4px !important;padding-bottom:4px !important;box-sizing:border-box}</style>
		<script>
		(function () {
			var LABEL = /^secondary\s*email\s*[:*]?$/i;
			function fix(box) {
				if (box.dataset.aeOneline) return;
				box.dataset.aeOneline = '1';
				box.spellcheck = false; box.setAttribute('autocomplete', 'off'); box.setAttribute('inputmode', 'email');
				box.placeholder = 'Enter one email, or several separated by commas';
				box.title = 'Separate several emails with a comma';
				if (box.tagName !== 'TEXTAREA') return; // already a one-line box
				box.classList.add('ae-oq-oneline'); box.setAttribute('rows', '1'); box.setAttribute('wrap', 'off');
				var ref = document.querySelector('#phone-orders-app input[type="text"], .wpo-app input[type="text"], input.form-control, #wpbody-content input[type="text"]');
				var h = ref && ref.offsetHeight ? ref.offsetHeight : 32;
				box.style.setProperty('height', h + 'px', 'important'); box.style.setProperty('min-height', h + 'px', 'important');
				box.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
				box.addEventListener('paste', function (e) {
					var t = (e.clipboardData || window.clipboardData).getData('text');
					if (!/[\r\n]/.test(t)) return;
					e.preventDefault();
					document.execCommand('insertText', false, t.trim().replace(/\s*[\r\n]+\s*/g, ', ')); // keeps Phone Orders' copy of the value in step
				});
			}
			function scan() {
				var els = document.querySelectorAll('#wpbody-content label, #wpbody-content span, #wpbody-content div, #wpbody-content td, #wpbody-content th, #wpbody-content strong, #wpbody-content b');
				for (var i = 0; i < els.length; i++) {
					var el = els[i];
					if (el.children.length > 2 || !LABEL.test((el.textContent || '').trim())) continue;
					var box = null;
					if (el.htmlFor) box = document.getElementById(el.htmlFor);
					for (var up = el, n = 0; !box && up && n < 5; up = up.parentElement, n++) {
						box = up.querySelector('textarea, input[type="text"], input[type="email"], input:not([type])');
					}
					if (box) fix(box);
				}
			}
			var t; new MutationObserver(function () { clearTimeout(t); t = setTimeout(scan, 150); }).observe(document.body, { childList: true, subtree: true });
			scan();
		})();
		</script>
		<?php
	}

	/** The order's valid secondary addresses (none, one or several). */
	public static function emails( $order ) {
		if ( ! $order instanceof WC_Order ) {
			return array();
		}
		$out = array();
		foreach ( preg_split( '/[\s,;]+/', (string) $order->get_meta( self::META ), -1, PREG_SPLIT_NO_EMPTY ) as $p ) {
			$e = sanitize_email( trim( $p, " \t<>\"'" ) );
			if ( is_email( $e ) && ! in_array( strtolower( $e ), array_map( 'strtolower', $out ), true ) ) {
				$out[] = $e;
			}
		}
		return $out;
	}

	/** Billing email plus the secondary ones, no duplicates. */
	public static function all( WC_Order $order ) {
		$list = array();
		foreach ( array_merge( array( (string) $order->get_billing_email() ), self::emails( $order ) ) as $e ) {
			if ( is_email( $e ) && ! in_array( strtolower( $e ), array_map( 'strtolower', $list ), true ) ) {
				$list[] = $e;
			}
		}
		return $list;
	}

	/** Adds the secondary addresses to customer emails about an order. */
	public static function add_to_email( $params, $email = null ) {
		if ( self::$skip || ! $email instanceof WC_Email || ! $email->is_customer_email() || ! ( $email->object instanceof WC_Order ) ) {
			return $params;
		}
		$extra = self::emails( $email->object );
		if ( ! $extra || empty( $params[0] ) ) {
			return $params;
		}
		$to   = is_array( $params[0] ) ? $params[0] : array_map( 'trim', explode( ',', (string) $params[0] ) );
		$have = array_map( 'strtolower', $to );
		foreach ( $extra as $e ) {
			if ( ! in_array( strtolower( $e ), $have, true ) ) {
				$to[] = $e;
			}
		}
		$params[0] = implode( ', ', array_filter( $to ) );
		return $params;
	}
}
