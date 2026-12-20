<?php
/**
 * A&E Trophy: Invoices and payment: no-login pay links, the public invoice view and the restyled PIP invoice email.
 * Part of AE_Order_Queue (used as a trait, so self:: calls work exactly as before).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AE_OQ_Invoices {

	/* ------------------------------------------------------------------ *
	 * Nicer PIP invoice email
	 * ------------------------------------------------------------------ */

	/**
	 * Let anyone holding a valid payment link pay for an unpaid order without
	 * logging in. The order key in the link (?key=wc_order_…) is the secret;
	 * nothing is unlocked without it, and the visitor is NOT logged in to the
	 * customer's account.
	 */
	public static function guest_pay_with_key( $allcaps, $caps, $args ) {
		if ( ! isset( $caps[0] ) || 'pay_for_order' !== $caps[0] || empty( $args[2] ) || ! empty( $args[1] ) ) {
			return $allcaps;
		}
		$key = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $key || ! function_exists( 'wc_get_order' ) ) {
			return $allcaps;
		}
		$order = wc_get_order( absint( $args[2] ) );
		if ( $order && hash_equals( (string) $order->get_order_key(), $key ) && $order->needs_payment() ) {
			$allcaps['pay_for_order'] = true;
		}
		return $allcaps;
	}

	/** Skip WooCommerce's "verify the email address" step on the pay page when the link's key is valid. */
	public static function guest_pay_skip_verify( $required, $order = null, $context = '' ) {
		if ( ! $required || 'order-pay' !== $context || ! ( $order instanceof WC_Order ) ) {
			return $required;
		}
		$key = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $key && hash_equals( (string) $order->get_order_key(), $key ) ) {
			return false;
		}
		return $required;
	}

	/** Customer-facing invoice link: works without logging in, as long as the order key matches. */
	public static function public_invoice_url( WC_Order $order ) {
		return add_query_arg(
			array(
				'ae_invoice' => $order->get_id(),
				'key'        => $order->get_order_key(),
			),
			home_url( '/' )
		);
	}

	/**
	 * Shows the Print Invoices/Packing Lists invoice for ?ae_invoice=ID&key=wc_order_…
	 * with a "Save as PDF / Print" bar. Does not change the invoice's printed count.
	 */
	public static function public_invoice_view() {
		if ( empty( $_GET['ae_invoice'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$id    = absint( $_GET['ae_invoice'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key   = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order = $id ? wc_get_order( $id ) : false;

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );

		if ( ! $order || $order instanceof WC_Order_Refund || '' === $key || ! hash_equals( (string) $order->get_order_key(), $key ) || 'trash' === $order->get_status() ) {
			wp_die( 'This invoice link is not valid. Please contact A&amp;E Trophy at 919-553-1711 for a copy of your invoice.', 'Invoice not found', array( 'response' => 404 ) );
		}
		if ( ! function_exists( 'wc_pip' ) ) {
			wp_die( 'Invoices are not available right now. Please contact A&amp;E Trophy at 919-553-1711.', 'Invoice', array( 'response' => 503 ) );
		}
		$doc = wc_pip()->get_document( 'invoice', array( 'order' => $order ) );
		if ( ! $doc ) {
			wp_die( 'This invoice could not be loaded. Please contact A&amp;E Trophy at 919-553-1711.', 'Invoice', array( 'response' => 500 ) );
		}

		$num   = $doc->get_invoice_number();
		$title = 'A&E Trophy Invoice ' . $num; // also the suggested PDF file name
		add_filter( 'wc_pip_show_print_dialog', '__return_false', 999 );
		add_filter(
			'wc_pip_document_title',
			function () use ( $title ) {
				return $title;
			},
			999
		);
		add_action(
			'wc_pip_head',
			function () {
				?>
				<meta name="viewport" content="width=device-width, initial-scale=1">
				<meta name="robots" content="noindex, nofollow">
				<style>
					.woocommerce-pip-print{display:none!important}
					.ae-inv-bar{position:sticky;top:0;z-index:9999;display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:10px 16px;padding:12px 16px;margin:0 0 16px;background:#504c6a;color:#fff;font:14px/1.4 "Helvetica Neue",Helvetica,Roboto,Arial,sans-serif}
					.ae-inv-bar button{appearance:none;border:0;border-radius:4px;background:#fff;color:#504c6a;font:600 15px/1 "Helvetica Neue",Helvetica,Roboto,Arial,sans-serif;padding:11px 20px;cursor:pointer}
					.ae-inv-bar button:hover{background:#f0f0f1}
					.ae-inv-bar span{opacity:.9;font-size:13px}
					@media print{.ae-inv-bar{display:none!important}}
				</style>
				<script>
				document.addEventListener('DOMContentLoaded', function () {
					var bar = document.createElement('div');
					bar.className = 'ae-inv-bar';
					bar.innerHTML = '<button type="button">Save as PDF / Print</button><span>To save a PDF, choose \u201cSave as PDF\u201d as the printer (on iPhone: Print, then Share \u2192 Save to Files).</span>';
					bar.querySelector('button').addEventListener('click', function () { window.print(); });
					document.body.insertBefore(bar, document.body.firstChild);
				});
				</script>
				<?php
			},
			999
		);

		WC()->payment_gateways();
		WC()->shipping();
		status_header( 200 );
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		// output_template() (not print_document()) so a customer viewing it doesn't mark the invoice as printed.
		$doc->output_template( array( 'action' => 'print' ) );
		exit;
	}

	/**
	 * Swaps Print Invoices/Packing Lists' invoice email for a version that uses WooCommerce's standard
	 * email layout (see includes/class-ae-oq-invoice-email.php). Same email ID and triggers, so PIP's
	 * "Email invoice" quick action and its automatic sends keep working, just with the nicer design.
	 */
	public static function restyle_pip_invoice_email( $emails ) {
		if ( ! isset( $emails['pip_email_invoice'] ) || ! class_exists( 'WC_PIP_Email_Invoice' ) ) {
			return $emails;
		}
		require_once plugin_dir_path( AE_OQ_FILE ) . 'includes/class-ae-oq-invoice-email.php';
		if ( ! class_exists( 'AE_OQ_Invoice_Email' ) ) {
			return $emails;
		}
		$orig = $emails['pip_email_invoice'];
		if ( is_object( $orig ) && ! $orig instanceof AE_OQ_Invoice_Email ) {
			// Unhook the original so the invoice isn't sent twice.
			$hooks = array(
				'wc_pip_invoice_email_trigger',
				'wc_pip_send_email_invoice',
				'woocommerce_order_status_failed_to_processing_notification',
				'woocommerce_order_status_failed_to_completed_notification',
				'woocommerce_order_status_pending_to_processing_notification',
				'woocommerce_order_status_pending_to_completed_notification',
				'woocommerce_order_status_on-hold_to_processing_notification',
				'woocommerce_order_status_on-hold_to_completed_notification',
			);
			$hooks = (array) apply_filters( 'wc_pip_invoice_email_order_status_change_trigger_actions', $hooks, $orig );
			foreach ( array_unique( array_merge( $hooks, array( 'wc_pip_invoice_email_trigger', 'wc_pip_send_email_invoice' ) ) ) as $hook ) {
				remove_action( $hook, array( $orig, 'trigger' ) );
			}
			$emails['pip_email_invoice'] = new AE_OQ_Invoice_Email();
		}
		return $emails;
	}
}
