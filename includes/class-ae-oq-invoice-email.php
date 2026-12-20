<?php
defined( 'ABSPATH' ) || exit;

if ( class_exists( 'WC_PIP_Email_Invoice' ) && ! class_exists( 'AE_OQ_Invoice_Email' ) ) {

	class AE_OQ_Invoice_Email extends WC_PIP_Email_Invoice {

		public function __construct() {
			$this->heading = 'Invoice #{invoice_number}';
			parent::__construct();
		}

		/** Subject: "A&E Trophy Invoice #62359" (no date), whatever the PIP setting says. */
		public function get_subject() {
			return apply_filters( 'woocommerce_email_subject_' . $this->id, $this->format_string( 'A&E Trophy Invoice #{invoice_number}' ), $this->object, $this );
		}

		public function get_default_subject() {
			return 'A&E Trophy Invoice #{invoice_number}';
		}

		public function get_default_heading() {
			return 'Invoice #{invoice_number}';
		}

		/** The order this invoice is for, or null. */
		protected function ae_order() {
			if ( $this->object instanceof WC_PIP_Document && isset( $this->object->order ) && $this->object->order instanceof WC_Order ) {
				return $this->object->order;
			}
			return null;
		}

		/**
		 * Plain payment link (/checkout/order-pay/ID/?pay_for_order=true&key=…).
		 * The plugin lets this link pay without logging in, and without signing
		 * the visitor in to the customer's account.
		 */
		public static function pay_url( WC_Order $order ) {
			return remove_query_arg( 'wpo_pay_order', $order->get_checkout_payment_url() );
		}

		public function get_content_html() {
			$order = $this->ae_order();
			if ( ! $order ) {
				return parent::get_content_html();
			}

			$email = $this;
			$link  = 'font-weight:normal;color:#0071a1;text-decoration:underline;';
			$first = trim( $order->get_billing_first_name() );

			ob_start();

			do_action( 'woocommerce_email_header', $this->get_heading(), $email );

			echo '<p>' . ( $first ? 'Hi ' . esc_html( $first ) . ',' : 'Hello,' ) . '</p>';

			if ( $order->needs_payment() ) {
				echo '<p>Thank you for choosing A&amp;E Trophy! Here is your invoice. Your items and total are listed below for your reference.</p>';
				echo '<p>You can pay in-store, by phone, or <a href="' . esc_url( self::pay_url( $order ) ) . '" style="' . $link . '">here online</a>.</p>';
			} else {
				echo '<p>Thank you for choosing A&amp;E Trophy! Here is a copy of your invoice for your records. This order has been paid in full &mdash; no payment is needed.</p>';
			}

			echo '<br>';

			// PIP's own "View your invoice" button needs the customer to be logged in, so hide it here.
			add_filter( 'wc_pip_view_invoice_button_html', '__return_empty_string', 999 );

			do_action( 'woocommerce_email_order_details', $order, false, false, $email );
			do_action( 'woocommerce_email_order_meta', $order, false, false, $email );
			do_action( 'woocommerce_email_customer_details', $order, false, false, $email );

			remove_filter( 'wc_pip_view_invoice_button_html', '__return_empty_string', 999 );

			if ( is_callable( array( 'AE_Order_Queue', 'public_invoice_url' ) ) ) {
				$pdf = esc_url( AE_Order_Queue::public_invoice_url( $order ) );
				// Table-based button so it renders as a button in Outlook, Gmail and Apple Mail; centred with align + auto margins.
				echo '<table role="presentation" align="center" border="0" cellpadding="0" cellspacing="0" style="margin:20px auto 4px;"><tr>'
					. '<td align="center" bgcolor="#504c6a" style="border-radius:4px;background-color:#504c6a;">'
					. '<a href="' . $pdf . '" target="_blank" style="display:inline-block;padding:12px 26px;border-radius:4px;background-color:#504c6a;color:#ffffff;font-family:\'Helvetica Neue\',Helvetica,Roboto,Arial,sans-serif;font-size:15px;font-weight:bold;line-height:1;text-decoration:none;">Save as PDF</a>'
					. '</td></tr></table>';
			}

			do_action( 'woocommerce_email_footer', $email );

			return ob_get_clean();
		}
	}

	/** Hide the "[Order #123] (date)" line above the product table for this email only. */
	add_filter(
		'woocommerce_email_display_order_number',
		function ( $show, $order = null, $email = null ) {
			return ( $email instanceof AE_OQ_Invoice_Email ) ? false : $show;
		},
		999,
		3
	);
	add_filter(
		'woocommerce_email_order_details_heading',
		function ( $heading, $order = null, $email = null ) {
			return ( $email instanceof AE_OQ_Invoice_Email ) ? '' : $heading;
		},
		999,
		3
	);
}
