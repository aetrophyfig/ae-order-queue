<?php
/**
 * Plugin Name: A&E Trophy
 * Description: Order tools for A&E Trophy: shared live order queue (claims, colors, statuses), customer proof portal, invoice email and no-login payment links.
 * Version:     5.23.3
 * Author:      A&E Trophy
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Update URI:  https://github.com/aetrophyfig/ae-order-queue
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AE_OQ_FILE', __FILE__ );

// The class is split into themed parts (traits) in includes/ so each file stays a manageable size.
require_once __DIR__ . '/includes/trait-ae-oq-log.php';
require_once __DIR__ . '/includes/trait-ae-oq-admin-pages.php';
require_once __DIR__ . '/includes/trait-ae-oq-invoices.php';
require_once __DIR__ . '/includes/trait-ae-oq-settings.php';
require_once __DIR__ . '/includes/trait-ae-oq-board-data.php';
require_once __DIR__ . '/includes/trait-ae-oq-board-page.php';
require_once __DIR__ . '/includes/trait-ae-oq-ajax.php';
require_once __DIR__ . '/includes/trait-ae-oq-preview.php';
require_once __DIR__ . '/includes/trait-ae-oq-extras.php';

final class AE_Order_Queue {

	use AE_OQ_Log;
	use AE_OQ_AdminPages;
	use AE_OQ_Invoices;
	use AE_OQ_Settings;
	use AE_OQ_BoardData;
	use AE_OQ_BoardPage;
	use AE_OQ_Ajax;
	use AE_OQ_Preview;
	use AE_OQ_Extras;

	/** Order statuses that appear on the board (without the "wc-" prefix). */
	const STATUSES = array(
		'processing',          // Processing
		'awaiting-fulfillm',   // Awaiting Fulfillment - Unpaid
		'awaiting-fulfil-p',   // Awaiting Fulfillment - Paid
		'on-hold',             // On hold
		'quote',               // Quote
		'draft',               // Draft (orders started in the admin and not finished)
		'checkout-draft',      // Draft (checkout drafts)
	);

	/**
	 * "Logical next statuses" offered when you click an order's status on the board.
	 * Key = current status, value = statuses offered (in this order). Edit freely.
	 */
	const NEXT = array(
		'draft'             => array( 'quote', 'awaiting-fulfillm', 'awaiting-fulfil-p', 'on-hold', 'cancelled' ),
		'checkout-draft'    => array( 'quote', 'awaiting-fulfillm', 'awaiting-fulfil-p', 'on-hold', 'cancelled' ),
		'quote'             => array( 'awaiting-fulfillm', 'awaiting-fulfil-p', 'on-hold', 'cancelled' ),
		'on-hold'           => array( 'awaiting-fulfillm', 'awaiting-fulfil-p', 'processing', 'cancelled' ),
		'processing'        => array( 'awaiting-fulfillm', 'awaiting-fulfil-p', 'awaiting-pickup', 'paid-pickup', 'awaiting-ship-un', 'awaiting-ship-pd' ),
		'awaiting-fulfillm' => array( 'awaiting-fulfil-p', 'awaiting-pickup', 'awaiting-ship-un', 'on-hold', 'cancelled' ),
		'awaiting-fulfil-p' => array( 'paid-pickup', 'awaiting-ship-pd', 'completed', 'on-hold' ),
		'awaiting-ship-pd'  => array( 'ship-station', 'completed', 'on-hold' ),
	);

	/**
	 * Admin view, "All" tab, sorted by Due: only these "active" statuses are included
	 * (so years of completed orders don't bury the ones that are due).
	 */
	const DUE_SORT_STATUSES = array( 'awaiting-fulfil-p', 'awaiting-fulfillm', 'paid-pickup', 'awaiting-pickup', 'awaiting-ship-pd', 'awaiting-ship-un', 'processing', 'ship-station' );

	/** Who can see and use the board. Admins + shop managers have this. */
	const CAP = 'edit_shop_orders';

	const VERSION   = '5.23.3'; // keep in step with the Version header; open pages compare it to spot an update
	const BOARD_VER = 'ae_oq_board_ver'; // bumped whenever an order or a setting changes

	const SLUG       = 'ae-order-queue';
	const META_PROOF = '_ae_proof'; // '' | 'sent' | 'approved'
	const META_USER  = '_ae_claimed_by';
	const PROOFS_SLUG = 'ae-order-queue-proofs';
	const META_TIME  = '_ae_claimed_at';
	const META_HIST  = '_ae_worked_by'; // everyone who has claimed the order, in order

	const COLOR_META = 'ae_oq_color';

	/** Default colors handed out to people who haven't picked their own. */
	const PALETTE = array( '#e6194b', '#3cb44b', '#4363d8', '#f58231', '#911eb4', '#0fa3b1', '#f032e6', '#9a6324', '#469990', '#808000' );

	const DB_VER   = '2'; // 2: log.extra (details of a logged email)
	const LOG_SLUG = 'ae-order-queue-log';
	const SET_SLUG = 'ae-order-queue-settings';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_install' ) );
		add_action( 'ae_oq_log_cleanup', array( __CLASS__, 'log_cleanup' ) );
		add_action( 'admin_init', array( __CLASS__, 'schedule_cleanup' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_settings_save' ) );

		add_action( 'wp_ajax_ae_oq_refresh', array( __CLASS__, 'ajax_refresh' ) );
		add_action( 'wp_ajax_ae_oq_claim', array( __CLASS__, 'ajax_claim' ) );
		add_action( 'wp_ajax_ae_oq_release', array( __CLASS__, 'ajax_release' ) );
		add_action( 'wp_ajax_ae_oq_status', array( __CLASS__, 'ajax_status' ) );
		add_action( 'wp_ajax_ae_oq_status_undo', array( __CLASS__, 'ajax_status_undo' ) );
		add_action( 'wp_ajax_ae_oq_status_release', array( 'AE_OQ_Hold', 'ajax_release' ) );
		add_action( 'wp_ajax_ae_oq_creator', array( __CLASS__, 'ajax_creator' ) );
		add_filter( 'woocommerce_mail_callback_params', array( __CLASS__, 'mail_capture' ), 999, 2 );
		add_action( 'wp_mail_failed', array( __CLASS__, 'mail_failed' ) );
		add_action( 'woocommerce_email_sent', array( __CLASS__, 'mail_result' ), 10, 3 );
		add_action( 'wp_ajax_ae_oq_notes', array( __CLASS__, 'ajax_notes' ) );
		add_action( 'wp_ajax_ae_oq_preview', array( __CLASS__, 'ajax_preview' ) );
		add_action( 'wp_ajax_ae_oq_send_email', array( __CLASS__, 'ajax_send_email' ) );
		add_action( 'wp_ajax_ae_oq_mode', array( __CLASS__, 'ajax_mode' ) );
		add_action( 'wp_ajax_ae_oq_bulk', array( __CLASS__, 'ajax_bulk' ) );
		add_action( 'wp_ajax_ae_oq_print_invoices', array( __CLASS__, 'ajax_print_invoices' ) );
		add_action( 'wp_ajax_ae_oq_log_mail', array( __CLASS__, 'ajax_log_mail' ) );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'log_order_created' ), 20 ); // classic checkout + Phone Orders
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'log_order_created' ), 20 ); // block checkout
		add_action( 'wp_ajax_ae_oq_add_note', array( __CLASS__, 'ajax_add_note' ) );
		add_action( 'wp_ajax_ae_oq_set_customer_note', array( __CLASS__, 'ajax_set_customer_note' ) );
		add_action( 'wp_ajax_ae_oq_set_due', array( __CLASS__, 'ajax_set_due' ) );
		add_action( 'wp_ajax_ae_oq_fix_email', array( __CLASS__, 'ajax_fix_email' ) );
		add_action( 'wp_ajax_ae_oq_fix_phone', array( __CLASS__, 'ajax_fix_phone' ) );
		add_action( 'wp_ajax_ae_oq_fix_secondary', array( __CLASS__, 'ajax_fix_secondary' ) );
		add_action( 'wp_ajax_ae_oq_proof', array( __CLASS__, 'ajax_proof' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_email_box' ), 30 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'plugin_row_links' ), 10, 2 );
		add_action( 'wc_pip_print', array( __CLASS__, 'log_invoice_print' ), 10, 3 );
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'restyle_pip_invoice_email' ), 20 );
		add_filter( 'user_has_cap', array( __CLASS__, 'guest_pay_with_key' ), 20, 3 );
		add_filter( 'woocommerce_order_email_verification_required', array( __CLASS__, 'guest_pay_skip_verify' ), 20, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'public_invoice_view' ), 1 );

		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 10, 4 );
		add_action( 'woocommerce_update_order', array( __CLASS__, 'bump_board' ) );
		add_action( 'woocommerce_order_details_before_order_table', array( __CLASS__, 'account_due_date' ) ); // My Account > View order
		add_action( 'woocommerce_new_order', array( __CLASS__, 'bump_board' ) );
		add_action( 'ae_oq_drop_print_ids', array( __CLASS__, 'drop_print_ids' ) );

		add_action( 'admin_head', array( __CLASS__, 'homescreen_meta' ) );
		add_action( 'wp_ajax_ae_oq_manifest', array( __CLASS__, 'manifest' ) );
		add_action( 'wp_ajax_nopriv_ae_oq_manifest', array( __CLASS__, 'manifest' ) );
		add_action( 'admin_footer', array( __CLASS__, 'list_queue_button' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'dashboard_widget' ) );
	}

	/* ------------------------------------------------------------------ *
	 * Menu
	 * ------------------------------------------------------------------ */

	public static function menu() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		add_menu_page(
			'A&amp;E Trophy',
			'A&amp;E Trophy',
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'page' ),
			'data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHZpZXdCb3g9IjAgMCAyMCAyMCI+PHBhdGggZmlsbD0iYmxhY2siIGQ9Ik01IDJoMTB2MS41aDNWNmMwIDIuMi0xLjYgNC0zLjcgNC4zQTUgNSAwIDAgMSAxMSAxMy40VjE1aDIuNWExIDEgMCAwIDEgMSAxdjJoLTl2LTJhMSAxIDAgMCAxIDEtMUg5di0xLjZhNSA1IDAgMCAxLTMuMy0zLjFDMy42IDEwIDIgOC4yIDIgNlYzLjVoM1Yyem0xMCAzdjMuNkEyLjUgMi41IDAgMCAwIDE2LjUgNlY1SDE1ek0zLjUgNXYxQTIuNSAyLjUgMCAwIDAgNSA4LjZWNUgzLjV6Ii8+PC9zdmc+', // trophy
			'55.4' // just above WooCommerce (55.5)
		);
		// Sub-menu, like WooCommerce's Home / Orders / Settings.
		add_submenu_page( self::SLUG, 'Orders', 'Orders', self::CAP, self::SLUG, array( __CLASS__, 'page' ) );
		add_submenu_page( self::SLUG, 'Proofs', 'Proofs', self::CAP, self::PROOFS_SLUG, array( __CLASS__, 'proofs_page' ) );
		$req_n = AE_OQ_Requests::open_count();
		$req_b = $req_n ? ' <span class="awaiting-mod ae-oq-req-count count-' . $req_n . '"><span class="pending-count">' . number_format_i18n( $req_n ) . '</span></span>' : '';
		add_submenu_page( self::SLUG, 'Item Request', 'Item Request' . $req_b, self::CAP, AE_OQ_Requests::SLUG, array( 'AE_OQ_Requests', 'page' ) );
		add_submenu_page( self::SLUG, 'Inventory', 'Inventory', self::CAP, AE_OQ_Inventory::SLUG, array( 'AE_OQ_Inventory', 'page' ) );
		add_submenu_page( self::SLUG, 'History', 'History', self::CAP, self::LOG_SLUG, array( __CLASS__, 'log_page' ) );
		add_submenu_page( self::SLUG, 'A&amp;E Trophy Settings', 'Settings', 'manage_woocommerce', self::SET_SLUG, array( __CLASS__, 'settings_page' ) );
		// Hidden page (no menu item) that shows CHANGELOG.md; linked from the Plugins list.
		add_submenu_page( 'options.php', 'A&amp;E Trophy Changelog', 'Changelog', self::CAP, 'ae-order-queue-changelog', array( __CLASS__, 'changelog_page' ) );
	}

}

// Tell WooCommerce this plugin supports High-Performance Order Storage (it only uses WC order APIs).
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

require_once __DIR__ . '/includes/class-ae-oq-requests.php';
require_once __DIR__ . '/includes/class-ae-oq-inventory.php';
require_once __DIR__ . '/includes/class-ae-oq-gdrive.php';
require_once __DIR__ . '/includes/class-ae-oq-proofs.php';
require_once __DIR__ . '/includes/class-ae-oq-rush.php';
require_once __DIR__ . '/includes/class-ae-oq-secondary.php';
require_once __DIR__ . '/includes/class-ae-oq-signal.php';
require_once __DIR__ . '/includes/class-ae-oq-chat.php';
require_once __DIR__ . '/includes/class-ae-oq-hold.php';
add_action( 'plugins_loaded', array( 'AE_Order_Queue', 'init' ) );
add_action( 'plugins_loaded', array( 'AE_OQ_Requests', 'init' ) );
add_action( 'plugins_loaded', array( 'AE_OQ_Inventory', 'init' ) );
add_action( 'plugins_loaded', array( 'AE_OQ_GDrive', 'init' ) );
add_action( 'plugins_loaded', array( 'AE_OQ_Proofs', 'init' ) );
add_action( 'plugins_loaded', array( 'AE_OQ_Rush', 'init' ) );
add_action( 'plugins_loaded', array( 'AE_OQ_Secondary', 'init' ) );
add_action( 'plugins_loaded', array( 'AE_OQ_Chat', 'init' ) );
add_action( 'plugins_loaded', array( 'AE_OQ_Hold', 'init' ) );

/*
 * Updates come from GitHub: when the "stable" branch of the repo below has a higher Version, the update
 * show on Dashboard > Updates, and WordPress's "Enable auto-updates" link works for it too.
 * Optional: define( 'AE_OQ_GITHUB_TOKEN', '...' ) in wp-config.php if GitHub's rate limit for
 * anonymous checks is ever hit (shared hosting IPs can run into it).
 */
if ( is_readable( __DIR__ . '/lib/plugin-update-checker/plugin-update-checker.php' ) ) {
	require_once __DIR__ . '/lib/plugin-update-checker/plugin-update-checker.php';
	if ( class_exists( 'YahnisElsts\\PluginUpdateChecker\\v6\\PucFactory' ) ) {
		$ae_oq_updates = YahnisElsts\PluginUpdateChecker\v6\PucFactory::buildUpdateChecker(
			'https://github.com/aetrophyfig/ae-order-queue/',
			__FILE__,
			'ae-order-queue'
		);
		// Its "View details" pop-up shows the version waiting on GitHub (changelog from CHANGELOG.md there); add our description and FAQ.
		$ae_oq_updates->addResultFilter( array( 'AE_Order_Queue', 'update_info' ) );
		$ae_oq_updates->setBranch( 'stable' ); // only what's on the "stable" branch is offered to the site
		if ( defined( 'AE_OQ_GITHUB_TOKEN' ) && AE_OQ_GITHUB_TOKEN ) {
			$ae_oq_updates->setAuthentication( AE_OQ_GITHUB_TOKEN );
		}
		unset( $ae_oq_updates );
	}
}
