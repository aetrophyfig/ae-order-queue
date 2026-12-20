<?php
/**
 * A&E Trophy: Small admin pages: the Proofs overview, the plugin details pop-up and the changelog.
 * Part of AE_Order_Queue (used as a trait, so self:: calls work exactly as before).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AE_OQ_AdminPages {

	/** The "Revisions" tab of the Proofs page is for one person only (the store owner). */
	private static function revisions_allowed() {
		$u = wp_get_current_user();
		return $u && $u->exists() && 'fig@aetrophy.com' === strtolower( (string) $u->user_email );
	}

	/** Tabs above the Proofs page. "Revisions" only shows (and only works) for the owner. */
	private static function proofs_tabs( $active ) {
		if ( ! self::revisions_allowed() ) {
			return ''; // everyone else sees the Proofs page with no tab bar
		}
		$base = admin_url( 'admin.php?page=' . self::PROOFS_SLUG );
		$h    = '<h2 class="nav-tab-wrapper" style="margin:8px 0 12px"><a class="nav-tab' . ( 'proofs' === $active ? ' nav-tab-active' : '' ) . '" href="' . esc_url( $base ) . '">Proofs</a>';
		if ( self::revisions_allowed() ) {
			$h .= '<a class="nav-tab' . ( 'revisions' === $active ? ' nav-tab-active' : '' ) . '" href="' . esc_url( add_query_arg( 'tab', 'revisions', $base ) ) . '">Revisions</a>';
		}
		return $h . '</h2>';
	}

	/** Proofs > Revisions (owner only): for each person, how many of the proofs they sent had changes requested. */
	private static function revisions_tab() {
		$range  = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( $_GET['range'] ) ) : '90'; // phpcs:ignore WordPress.Security.NonceVerification
		$ranges = array( '30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months' );
		if ( ! isset( $ranges[ $range ] ) ) {
			$range = '90';
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - (int) $range * DAY_IN_SECONDS );
		// Stats were reset: nothing sent before this date (site time) is counted. The proofs themselves are untouched.
		$floor = get_gmt_from_date( '2026-11-23 00:00:00' );
		if ( $since < $floor ) {
			$since = $floor;
		}
		$rows  = class_exists( 'AE_OQ_Proofs' ) ? AE_OQ_Proofs::revision_stats( $since ) : array();
		$base  = add_query_arg( 'tab', 'revisions', admin_url( 'admin.php?page=' . self::PROOFS_SLUG ) );
		$tot   = array( 'sent' => 0, 'orders' => 0, 'changes' => 0, 'approved' => 0, 'waiting' => 0 );
		?>
		<div class="wrap ae-oq-log">
			<h1 class="wp-heading-inline">Proofs</h1>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PROOFS_SLUG ) ); ?>" class="page-title-action">Refresh</a>
			<hr class="wp-header-end">
			<?php echo self::proofs_tabs( 'revisions' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts ?>
			<p class="ae-oq-muted">How many of the proofs each person sent needed changes. Each proof version counts for the person who sent it, on the day it was sent. Only you can see this tab.</p>
			<p>
				<?php foreach ( $ranges as $k => $label ) : ?>
					<a class="button<?php echo (string) $k === $range ? ' button-primary' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'range', $k, $base ) ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</p>
			<table class="widefat striped" style="max-width:900px">
				<thead><tr><th>Person</th><th class="num">Proofs sent</th><th class="num">Orders</th><th class="num">Revisions requested</th><th class="num">Approved</th><th class="num">Waiting</th><th class="num">Revisions per order</th><th class="num">% needing changes</th></tr></thead>
				<tbody>
				<?php if ( ! $rows ) : ?>
					<tr><td colspan="8">No proofs were sent in this period.</td></tr>
				<?php endif; ?>
				<?php
				foreach ( $rows as $r ) :
					$uid      = (int) $r->created_by;
					$answered = (int) $r->changes + (int) $r->approved;
					foreach ( array( 'sent', 'orders', 'changes', 'approved', 'waiting' ) as $k ) {
						$tot[ $k ] += (int) $r->$k;
					}
					?>
					<tr>
						<td><?php echo $uid ? self::initials_badge( $uid ) . ' ' . esc_html( self::user_name( $uid ) ) : '<span class="ae-oq-muted">Unknown / before tracking</span>'; // phpcs:ignore WordPress.Security.EscapeOutput ?></td>
						<td class="num"><?php echo (int) $r->sent; ?></td>
						<td class="num"><?php echo (int) $r->orders; ?></td>
						<td class="num"><strong><?php echo (int) $r->changes; ?></strong></td>
						<td class="num"><?php echo (int) $r->approved; ?></td>
						<td class="num"><?php echo (int) $r->waiting; ?></td>
						<td class="num"><?php echo $r->orders ? esc_html( number_format_i18n( $r->changes / $r->orders, 2 ) ) : '&mdash;'; ?></td>
						<td class="num"><?php echo $answered ? esc_html( round( 100 * $r->changes / $answered ) . '%' ) : '&mdash;'; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
				<?php if ( count( $rows ) > 1 ) : ?>
				<tfoot><tr><th>Everyone</th><th class="num"><?php echo (int) $tot['sent']; ?></th><th class="num"><?php echo (int) $tot['orders']; ?></th><th class="num"><?php echo (int) $tot['changes']; ?></th><th class="num"><?php echo (int) $tot['approved']; ?></th><th class="num"><?php echo (int) $tot['waiting']; ?></th><th class="num"></th><th class="num"><?php echo ( $tot['changes'] + $tot['approved'] ) ? esc_html( round( 100 * $tot['changes'] / ( $tot['changes'] + $tot['approved'] ) ) . '%' ) : '&mdash;'; ?></th></tr></tfoot>
				<?php endif; ?>
			</table>
			<p class="description" style="margin-top:10px"><strong>Revisions requested</strong> = proofs the customer answered with "request changes". <strong>% needing changes</strong> = that as a share of the proofs the customer has answered so far. Proofs still waiting aren't counted in it. Deleting a proof version removes it from these numbers.</p>
		</div>
		<style>.widefat .num{text-align:right}</style>
		<?php
	}

	/**
	 * Proofs page: the current proof of every order still in the production queue - waiting for the customer, changes
	 * requested, or approved - with who has the order, the due date and how often the customer looked at it.
	 * Order numbers and the eye open the same order preview as the Orders board.
	 */
	public static function proofs_page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sorry, you are not allowed to view this page.' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification -- read-only tab choice; the tab itself is limited to its one allowed person
		if ( isset( $_GET['tab'] ) && 'revisions' === sanitize_key( wp_unslash( $_GET['tab'] ) ) && self::revisions_allowed() ) {
			self::revisions_tab();
			return;
		}
		$list   = class_exists( 'AE_OQ_Proofs' ) ? AE_OQ_Proofs::overview( self::queue_statuses() ) : array();
		$counts = array( 'all' => count( $list ), 'waiting' => 0, 'changes' => 0, 'approved' => 0 );
		foreach ( $list as $r ) {
			$counts[ $r['state'] ]++;
		}
		$labels = array( 'waiting' => 'Waiting for the customer', 'changes' => 'Changes requested', 'approved' => 'Approved' );
		$me     = get_current_user_id();
		?>
		<?php self::board_css( $me ); // same look as the Orders board, for the order preview ?>
		<style>
			.ae-oq-proofs .ae-oq-muted{color:#787c82}.ae-oq-proofs .ae-oq-small{font-size:12px}.ae-oq-proofs .ae-oq-nowrap{white-space:nowrap}
			.ae-oq-pf-filter{float:none;margin:6px 0 10px}.ae-oq-pf-filter a{cursor:pointer}
			.ae-oq-pftable td{vertical-align:middle}.ae-oq-pftable tr[hidden]{display:none}
			.ae-oq-pfst{display:inline-block;padding:3px 9px;border-radius:999px;font-weight:600;font-size:12px;background:#fff0d6;color:#7a4a00}
			.ae-oq-pfst.is-changes{background:#fde2e2;color:#8a1f1f}.ae-oq-pfst.is-approved{background:#dff3e4;color:#14582a}
		</style>
		<div class="wrap ae-oq-proofs">
			<h1 class="wp-heading-inline">Proofs</h1> <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PROOFS_SLUG ) ); ?>" class="page-title-action">Refresh</a>
			<?php echo self::proofs_tabs( 'proofs' ); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts ?>
			<p class="ae-oq-muted">The current proof of each order that is still in production. Click an order number or the eye to open the order preview.</p>
			<ul class="subsubsub ae-oq-pf-filter">
				<li><a href="#" data-f="all" class="current">All <span class="count">(<?php echo (int) $counts['all']; ?>)</span></a> |</li>
				<li><a href="#" data-f="waiting">Waiting for the customer <span class="count">(<?php echo (int) $counts['waiting']; ?>)</span></a> |</li>
				<li><a href="#" data-f="changes">Changes requested <span class="count">(<?php echo (int) $counts['changes']; ?>)</span></a> |</li>
				<li><a href="#" data-f="approved">Approved <span class="count">(<?php echo (int) $counts['approved']; ?>)</span></a></li>
			</ul>
			<table class="widefat striped ae-oq-pftable">
				<thead><tr><th>Order</th><th>Customer</th><th>Proof</th><th>Status</th><th>Views</th><th>Claimed by</th><th>Due</th><th></th></tr></thead>
				<tbody>
				<?php if ( ! $list ) : ?>
					<tr><td colspan="8" class="ae-oq-muted">No proofs have been sent for orders that are in production right now.</td></tr>
				<?php endif; ?>
				<?php foreach ( $list as $r ) :
					$o    = $r['order'];
					$id   = $o->get_id();
					$cuid = (int) $o->get_meta( self::META_USER );
					$due  = self::due_ts( $o );
					$name = trim( $o->get_billing_first_name() . ' ' . $o->get_billing_last_name() );
					$co   = trim( (string) $o->get_billing_company() );
					$p    = $r['proof'];
					?>
					<tr data-state="<?php echo esc_attr( $r['state'] ); ?>">
						<td class="ae-oq-nowrap"><a class="ae-oq-numpv" data-id="<?php echo (int) $id; ?>" href="<?php echo esc_url( self::order_edit_link( $id ) ); ?>" target="_blank" rel="noopener" title="Preview order (Ctrl/Cmd-click opens the order)"><strong>#<?php echo esc_html( $o->get_order_number() ); ?></strong></a> <button type="button" class="ae-oq-eye" data-id="<?php echo (int) $id; ?>" title="Preview order"><span class="dashicons dashicons-visibility"></span></button>
							<div class="ae-oq-muted ae-oq-small"><?php echo esc_html( wc_get_order_status_name( $o->get_status() ) ); ?></div></td>
						<td><?php echo esc_html( '' !== $name ? $name : '—' ); ?><?php if ( '' !== $co ) : ?><div class="ae-oq-muted ae-oq-small"><?php echo esc_html( $co ); ?></div><?php endif; ?></td>
						<td class="ae-oq-nowrap"><strong>v<?php echo (int) $p->version; ?></strong><?php echo $r['files'] > 1 ? ' <span class="ae-oq-muted">(' . (int) $r['files'] . ' files)</span>' : ''; ?>
							<div class="ae-oq-muted ae-oq-small">Sent <?php echo esc_html( $r['when'] ); ?><?php echo $r['by'] ? ' by ' . esc_html( self::user_name( $r['by'] ) ) : ''; ?></div></td>
						<td><span class="ae-oq-pfst is-<?php echo esc_attr( $r['state'] ); ?>"><?php echo esc_html( $labels[ $r['state'] ] ); ?></span>
							<?php if ( 'approved' === $r['state'] ) : ?><div class="ae-oq-muted ae-oq-small"><?php echo esc_html( ( $p->approver_name ? $p->approver_name . ', ' : '' ) . $r['answer'] ); ?></div>
							<?php elseif ( 'changes' === $r['state'] && $r['answer'] ) : ?><div class="ae-oq-muted ae-oq-small"><?php echo esc_html( $r['answer'] ); ?></div><?php endif; ?></td>
						<td class="ae-oq-small"><?php echo wp_kses_post( $r['views'] ); ?></td>
						<td class="ae-oq-nowrap"><?php echo $cuid ? self::initials_badge( $cuid, $cuid === $me ) . ' ' . esc_html( self::user_name( $cuid ) ) : '<span class="ae-oq-muted">Nobody</span>'; // phpcs:ignore ?></td>
						<td class="ae-oq-nowrap"><?php echo $due ? esc_html( self::nice_date( $due ) ) : '<span class="ae-oq-muted">—</span>'; ?></td>
						<td class="ae-oq-nowrap"><a class="button button-small" href="<?php echo esc_url( $r['url'] ); ?>" target="_blank" rel="noopener">Proof portal</a></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<div id="ae-oq-toast" class="ae-oq-toast" hidden></div>
		</div>
		<script>
		/* Filters (All / Waiting / Changes requested / Approved) without reloading. */
		(function () {
			var links = document.querySelectorAll('.ae-oq-pf-filter a');
			Array.prototype.forEach.call(links, function (a) {
				a.addEventListener('click', function (e) {
					e.preventDefault();
					Array.prototype.forEach.call(links, function (x) { x.classList.toggle('current', x === a); });
					var f = a.getAttribute('data-f');
					Array.prototype.forEach.call(document.querySelectorAll('.ae-oq-pftable tbody tr[data-state]'), function (tr) { tr.hidden = f !== 'all' && tr.getAttribute('data-state') !== f; });
				});
			});
		})();
		/* Order # and the eye open the same order preview as the Orders board (Ctrl/Cmd/Shift-click still opens the order). */
		(function () {
			var CFG = <?php echo wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'ae_oq' ), 'mode' => self::view_args()['mode'], 'pv' => self::VERSION ), JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
			var view = {mode: CFG.mode};
			var toastEl = document.getElementById('ae-oq-toast'), toastTimer = null;
			function toast(msg) { toastEl.textContent = msg; toastEl.hidden = false; clearTimeout(toastTimer); toastTimer = setTimeout(function () { toastEl.hidden = true; }, 3500); }
			function closePop() {}
			function refresh() {}
			function post(action, extra) {
				var body = new URLSearchParams(Object.assign({action: action, nonce: CFG.nonce, mode: view.mode}, extra || {}));
				return fetch(CFG.ajax, {method: 'POST', credentials: 'same-origin', body: body}).then(function (r) {
					if (r.status === 400 || r.status === 403) { toast('Your session has expired. Reload the page.'); throw new Error('expired'); }
					return r.json();
				});
			}
			var AEPV = window.AEOQPreview({CFG: CFG, toast: toast, post: post, refresh: refresh, closePop: closePop}); // assets/preview.js
			var openPreview = AEPV.openPreview, staleCheck = AEPV.staleCheck;

			document.addEventListener('click', function (e) {
				var eye = e.target.closest('.ae-oq-eye[data-id]');
				if (eye) { e.preventDefault(); openPreview(eye.dataset.id); return; }
				var a = e.target.closest('.ae-oq-numpv'); if (!a) return;
				if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) return;
				e.preventDefault(); openPreview(a.dataset.id);
			});
		})();
		</script>
		<?php
	}

	/* ------------------------------------------------------------------ *
	 * Changelog
	 * ------------------------------------------------------------------ */

	const PLUGIN_SLUG = 'ae-order-queue';

	/**
	 * "View details" link under the plugin's description on the Plugins page, like other plugins: it opens WordPress's own
	 * details pop-up (Description, FAQ and Changelog tabs), filled in by plugin_details() below. WordPress only lets people
	 * who can install plugins open that pop-up, so everyone else gets the plain Changelog page instead.
	 */
	public static function plugin_row_links( $links, $file ) {
		if ( plugin_basename( AE_OQ_FILE ) !== $file ) {
			return $links;
		}
		if ( current_user_can( 'install_plugins' ) ) {
			$url     = self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . self::PLUGIN_SLUG . '&TB_iframe=true&width=772&height=800' );
			$links[] = '<a href="' . esc_url( $url ) . '" class="thickbox open-plugin-details-modal" aria-label="More information about A&amp;E Trophy" data-title="A&amp;E Trophy">View details</a>';
		} elseif ( current_user_can( self::CAP ) ) {
			$links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=ae-order-queue-changelog' ) ) . '">Changelog</a>';
		}
		return $links;
	}

	/** Answers WordPress's "plugin information" request for this plugin, so it never looks it up on WordPress.org. */
	public static function plugin_details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || empty( $args->slug ) || self::PLUGIN_SLUG !== $args->slug ) {
			return $result;
		}
		$data = get_file_data( AE_OQ_FILE, array( 'v' => 'Version', 'd' => 'Description' ) );
		$file = plugin_dir_path( AE_OQ_FILE ) . 'CHANGELOG.md';
		return (object) array(
			'name'          => 'A&E Trophy',
			'slug'          => self::PLUGIN_SLUG,
			'version'       => $data['v'],
			'author'        => 'A&amp;E Trophy',
			'homepage'      => home_url( '/' ),
			'requires'      => '6.0',
			'tested'        => get_bloginfo( 'version' ),
			'requires_php'  => '7.4',
			'last_updated'  => is_readable( $file ) ? gmdate( 'Y-m-d g:ia \G\M\T', (int) filemtime( $file ) ) : '',
			'sections'      => array(
				'description' => self::details_description( $data['d'] ),
				'faq'         => self::details_faq(),
				'changelog'   => self::details_changelog( $file ),
			),
		);
	}

	private static function details_description( $short ) {
		return '<p>' . esc_html( $short ) . '</p>'
			. '<h4>Orders board</h4><ul>'
			. '<li>Shared, live order queue with a <strong>Production</strong> view and an <strong>Admin</strong> view. It refreshes itself, and asks you to reload when the plugin has been updated.</li>'
			. '<li>Claim, release and take over orders; each person has their own colour, and the name buttons at the top filter by who is working on what (including "All Claimed").</li>'
			. '<li>Change statuses one at a time or in bulk, set due dates, mark proofs as sent or approved, add notes, move to Trash, and print invoices in bulk.</li>'
			. '<li>Order preview pop-up: change the status from the badge next to the order number, customer details (click the email to write to them), Change email / Change phone (updates the order, other orders and the customer account), the customer proof box, and buttons to Open, Duplicate and Edit the order and to Claim it. Drag the title bar to move it; drag the corner to resize it.</li>'
			. '<li>Optional Tidio chat panel on the board for the people you choose (computers only).</li><li>A "Go to Order Queue" box on the WordPress Dashboard.</li></ul>'
			. '<h4>Customer proofs</h4><ul>'
			. '<li>Upload one or more proof files (PDF, JPG or PNG) from the order preview and email the customer a link to a private proof page. Send to one or several addresses, as one email or separate emails. Or upload without emailing, or email just a message. Emails to staff about a customer\'s answer reply straight to the customer.</li>'
			. '<li>The proof page shows every file in a zoomable viewer (Ctrl + scroll, pinch, double-click, Fit width, Whole page, Full screen), with earlier versions one click away.</li>'
			. '<li>Customers approve by typing their name, or describe the changes they need. Whoever has the order claimed gets an email either way; for unclaimed orders it goes to orders@aetrophy.com.</li>'
			. '<li>The Proof column, the History and the order notes update automatically. Customers also find a "View proof" button in My Account &gt; Orders.</li>'
			. '<li>Signed-in staff can add notes to the proof page and delete notes there.</li><li>Proof files are kept in a private Google shared drive, never in the website\'s media library or database.</li></ul>'
			. '<h4>Other pages</h4><ul>'
			. '<li><strong>Item Request</strong>: shared list of parts and materials to order, with a weekday 3:45 PM email reminder for anything still open.</li>'
			. '<li><strong>Inventory</strong>: shared stock sheet.</li>'
			. '<li><strong>History</strong> (the old Log page): everything done from the board, plus new orders (Phone Orders and website) and invoice prints. Every email about an order (status emails, invoices, proofs) also gets its own "Email" line, marked NOT SENT if it failed. The eye buttons show the order preview and exactly the email that went out, with Plain text and Headers views (content from WP Mail Logging).</li>'
			. '<li><strong>Settings</strong>: statuses, display, columns, people, reminders and Google Drive.</li></ul>'
			. '<h4>For customers</h4><ul>'
			. '<li>Restyled invoice email with a "Save as PDF" button, and payment links that work without the customer logging in.</li>'
			. '<li>My Account shows the order\'s due date on the order page and a "View proof" button on the orders list.</li></ul>';
	}

	private static function details_faq() {
		$faq = array(
			'Who can see the Orders board?' => 'Anyone who can manage WooCommerce orders. Settings are limited to people who can manage WooCommerce.',
			'Who gets an email when a customer approves a proof or asks for changes?' => 'Whoever has the order claimed at that moment. If nobody has it claimed, the email goes to the store address (orders@aetrophy.com). The proof box warns you before you send a proof on an unclaimed order.',
			'Where are proof files stored?' => 'In the "A&E Proofs" Google shared drive, through a service account set up under Settings > Google Drive. Use "Test connection" there if uploads stop working.',
			'Can a customer change their answer after approving?' => 'No. Once a version is approved, the page shows the approval and the approve and change boxes go away, so they would call you. To start again, upload a new version.',
			'What does the customer see for older versions?' => 'They can open any earlier version from the links under the viewer. Earlier versions are view-only, with a button back to the newest one, where they can approve or request changes.',
			'Buttons in the order preview stopped working after an update. Why?' => 'A board tab that was open during the update keeps running the old version. The board now shows a "Reload now" bar when that happens; reload the page and everything works again.',
			'Why does a status change have no email eye?' => 'Because no email went out with it: some statuses don\'t send one. Each email that is sent gets its own "Email" line in the History. If an email\'s content has been cleared from WP Mail Logging, the eye still shows who it went to and the subject.',
			'Does "Invoice printed" in the History mean it came out of the printer?' => 'No. It records that someone opened the print page for that order. The plugin can\'t see what happens in the print dialog.',
			'Someone else is working on an order I claimed. What happens?' => 'Anyone can take over a claimed order; the board asks them to confirm, the order switches to their colour, and the History records who took it over from whom. Releasing an order clears the claim so it shows as unclaimed again.',
		);
		$h = '';
		foreach ( $faq as $q => $a ) {
			$h .= '<h4>' . esc_html( $q ) . '</h4><p>' . esc_html( $a ) . '</p>';
		}
		return $h;
	}

	/** CHANGELOG.md as HTML for the Changelog tab (newest first, as the file is written). */
	private static function details_changelog( $file ) {
		$md = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( '' === $md ) {
			return '<p>No changelog found.</p>';
		}
		$h    = '';
		$open = false;
		foreach ( preg_split( '/\r?\n/', $md ) as $line ) {
			$line = rtrim( $line );
			if ( 0 === strpos( $line, '## ' ) ) {
				$h   .= ( $open ? '</ul>' : '' ) . '<h4>' . esc_html( substr( $line, 3 ) ) . '</h4><ul>';
				$open = true;
			} elseif ( 0 === strpos( $line, '- ' ) && $open ) {
				$h .= '<li>' . esc_html( substr( $line, 2 ) ) . '</li>';
			}
		}
		return $h . ( $open ? '</ul>' : '' );
	}

	/** Renders CHANGELOG.md (## headings + "- " bullets). */
	public static function changelog_page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sorry, you are not allowed to view this page.' );
		}
		$file = plugin_dir_path( AE_OQ_FILE ) . 'CHANGELOG.md';
		$md   = is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions
		$data = get_file_data( AE_OQ_FILE, array( 'v' => 'Version' ) );
		echo '<div class="wrap ae-oq-changelog"><h1>A&amp;E Trophy &mdash; Changelog</h1>';
		echo '<p class="ae-oq-cl-ver">Installed version: <strong>' . esc_html( $data['v'] ) . '</strong> &middot; <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">Back to Plugins</a></p>';
		if ( '' === $md ) {
			echo '<p>No changelog found.</p></div>';
			return;
		}
		$open = false;
		foreach ( preg_split( '/\r?\n/', $md ) as $line ) {
			$line = rtrim( $line );
			if ( 0 === strpos( $line, '## ' ) ) {
				if ( $open ) {
					echo '</ul></div>';
				}
				echo '<div class="ae-oq-cl-entry"><h2>' . esc_html( substr( $line, 3 ) ) . '</h2><ul>';
				$open = true;
			} elseif ( 0 === strpos( $line, '- ' ) && $open ) {
				echo '<li>' . esc_html( substr( $line, 2 ) ) . '</li>';
			}
		}
		if ( $open ) {
			echo '</ul></div>';
		}
		echo '</div><style>.ae-oq-changelog{max-width:900px}.ae-oq-cl-ver{color:#50575e}.ae-oq-cl-entry{margin:0 0 10px;padding:12px 16px;background:#fff;border:1px solid #dcdcde;border-radius:6px}.ae-oq-cl-entry h2{margin:0 0 6px;font-size:14px}.ae-oq-cl-entry ul{margin:0 0 0 18px;list-style:disc}.ae-oq-cl-entry li{margin:2px 0}</style>';
	}
}
