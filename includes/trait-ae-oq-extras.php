<?php
/**
 * A&E Trophy: Extras: the email box on the order edit screen, the "Order queue" list button and the home-screen app icon.
 * Part of AE_Order_Queue (used as a trait, so self:: calls work exactly as before).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

trait AE_OQ_Extras {

	/* ------------------------------------------------------------------ *
	 * "Customer email" box on the single order screen (same Change email tool as the preview)
	 * ------------------------------------------------------------------ */

	public static function add_email_box() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$screens = array( 'shop_order', 'woocommerce_page_wc-orders' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'ae-oq-email-box', 'Email correction', array( __CLASS__, 'render_email_box' ), $screen, 'side', 'high' );
		}
	}

	public static function render_email_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( is_object( $post_or_order ) ? $post_or_order->ID : $post_or_order );
		if ( ! $order ) {
			echo '<p>Save the order first.</p>';
			return;
		}
		$email   = (string) $order->get_billing_email();
		$account = $order->get_customer_id() ? '1' : '0';
		$cfg     = array(
			'ajax'  => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'ae_oq' ),
		);
		?>
		<div class="ae-oq-ebox">
			<div class="ae-oq-ebox-current"><?php echo $email ? esc_html( $email ) : '<em>No email on this order</em>'; ?></div>
			<button type="button" class="button ae-oq-ebox-btn" data-id="<?php echo (int) $order->get_id(); ?>" data-email="<?php echo esc_attr( $email ); ?>" data-account="<?php echo esc_attr( $account ); ?>">Change email</button>
			<p class="description">Fixes a mistyped email on this customer's orders (open only, or all past and present — you choose) and their account (email, username, nickname/display name).</p>
		</div>
		<style>
			.ae-oq-ebox-current{margin:0 0 8px;padding:6px 8px;background:#f6f7f7;border-radius:4px;font-weight:600;word-break:break-all}
			.ae-oq-ebox .description{margin-top:8px}
			.ae-oq-modal{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.45)}
			.ae-oq-modal-box{position:relative;width:420px;max-width:calc(100vw - 40px);padding:20px 22px 18px;background:#fff;border-radius:8px;box-shadow:0 10px 40px rgba(0,0,0,.3)}
			.ae-oq-modal-box{text-align:left}.ae-oq-modal-box h4{margin:0 0 14px;padding-right:30px;font-size:16px;font-weight:600;line-height:1.35;color:#1d2327}
			.ae-oq-modal-box label{display:block;margin:0 0 3px;font-size:11px;font-weight:600;color:#787c82}
			.ae-oq-fm-current{margin:0 0 12px;padding:6px 10px;background:#f6f7f7;border-radius:4px;font-weight:600;word-break:break-all}
			.ae-oq-fm-input{width:100%;font-size:14px}
			.ae-oq-scope{margin:14px 0 0}
			.ae-oq-scope label{display:flex;align-items:center;gap:6px;margin:4px 0;font-size:13px;font-weight:400;color:#1d2327}
			.ae-oq-scope label.ae-oq-scope-title{font-size:11px;font-weight:600;color:#787c82}
			.ae-oq-scope span{color:#787c82;font-size:12px}
			.ae-oq-modal-box p{margin:12px 0 16px;font-size:12px;color:#50575e;line-height:1.5}
			.ae-oq-modal-box .ae-oq-fm-confirm{font-size:14px;color:#1d2327}
			.ae-oq-modal-btns{display:flex;justify-content:flex-end;gap:10px}
			.ae-oq-x{position:absolute;top:8px;right:8px;width:26px;height:26px;padding:0;border:0;border-radius:50%;background:transparent;color:#50575e;font-size:20px;line-height:26px;cursor:pointer}
			.ae-oq-x:hover{background:#d63638;color:#fff}
			.ae-oq-modal-box .button.is-pending{background:#fff8e5 !important;border-color:#dba617 !important;color:#1d2327 !important}
			.ae-oq-modal-box .button.is-done{background:#00a32a !important;border-color:#00a32a !important;color:#fff !important}
			.ae-oq-msg{margin:10px 0 0;padding:8px 10px;border-left:4px solid #d63638;background:#fcf0f1}
		</style>
		<script>
		(function(){
			var CFG = <?php echo wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
			var btn = document.querySelector('.ae-oq-ebox-btn');
			if (!btn) return;
			btn.addEventListener('click', function(){
				var id = btn.dataset.id, current = btn.dataset.email || '', hasAccount = btn.dataset.account === '1';
				var ov = document.createElement('div');
				ov.className = 'ae-oq-modal';
				ov.innerHTML = '<div class="ae-oq-modal-box" role="dialog" aria-modal="true">'
					+ '<button type="button" class="ae-oq-x" aria-label="Close">&times;</button>'
					+ '<h4>Change customer email</h4>'
					+ '<div class="s1"><label>Current email</label><div class="ae-oq-fm-current"></div>'
					+ '<label for="ae-oq-fm-new">Correct email</label><input type="email" id="ae-oq-fm-new" class="ae-oq-fm-input" autocomplete="off" spellcheck="false">'
					+ '<div class="ae-oq-scope"><label class="ae-oq-scope-title">Update which orders?</label>'
					+ '<label><input type="radio" name="ae-oq-scope" value="open" checked> Open orders only <span>(not completed, cancelled or refunded)</span></label>'
					+ '<label><input type="radio" name="ae-oq-scope" value="all"> All orders, past and present</label></div>'
					+ '<p class="what"></p>'
					+ '<div class="ae-oq-modal-btns"><button type="button" class="button button-large c1">Cancel</button><button type="button" class="button button-primary button-large n1">Review change</button></div></div>'
					+ '<div class="s2" hidden><p class="ae-oq-fm-confirm"></p>'
					+ '<div class="ae-oq-modal-btns"><button type="button" class="button button-large c2">Cancel</button><button type="button" class="button button-primary button-large ok">Change email</button></div></div>'
					+ '<div class="ae-oq-msg" hidden></div></div>';
				document.body.appendChild(ov);
				var q = function(sel){ return ov.querySelector(sel); }, busy = false;
				q('.ae-oq-fm-current').textContent = current || '(none)';
				q('.what').textContent = (hasAccount
					? 'Also updates the customer’s account: email, billing email, username, and nickname/display name.'
					: 'This order has no customer account — the email changes on the chosen orders that used the same email.')
					+ ' This page will reload afterwards — save any other changes to the order first.';
				var inp = q('#ae-oq-fm-new'); inp.value = current; inp.focus(); inp.select();
				function close(){ if (busy) return; ov.remove(); document.removeEventListener('keydown', onKey, true); }
				function onKey(e){ if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } }
				document.addEventListener('keydown', onKey, true);
				q('.ae-oq-x').addEventListener('click', close); q('.c1').addEventListener('click', close); q('.c2').addEventListener('click', close);
				function msg(t){ var m = q('.ae-oq-msg'); m.textContent = t; m.hidden = false; }
				function next(){
					var v = inp.value.trim();
					if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) { msg('Enter a valid email address.'); inp.focus(); return; }
					if (v.toLowerCase() === current.toLowerCase()) { msg('That is the same email.'); inp.focus(); return; }
					q('.ae-oq-msg').hidden = true;
					var sc = ov.querySelector('input[name="ae-oq-scope"]:checked').value;
					q('.ae-oq-fm-confirm').textContent = 'Change the email from ' + (current || '(none)') + ' to ' + v + ' on '
						+ (sc === 'all' ? 'ALL of this customer’s orders, past and present' : 'this customer’s open orders') + '?';
					q('.s1').hidden = true; q('.s2').hidden = false; q('.ok').focus();
				}
				q('.n1').addEventListener('click', next);
				inp.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); next(); } });
				q('.ok').addEventListener('click', function(){
					var ok = this; busy = true; ok.disabled = true; q('.c2').disabled = true;
					ok.classList.add('is-pending'); ok.textContent = 'Saving…';
					var body = new URLSearchParams({action: 'ae_oq_fix_email', nonce: CFG.nonce, order_id: id, email: inp.value.trim(), scope: ov.querySelector('input[name="ae-oq-scope"]:checked').value});
					fetch(CFG.ajax, {method: 'POST', credentials: 'same-origin', body: body})
						.then(function(r){ return r.json(); })
						.then(function(res){
							if (res && res.success) {
								ok.classList.remove('is-pending'); ok.classList.add('is-done'); ok.textContent = '✓ Changed';
								msg(res.data.message); q('.ae-oq-msg').style.borderLeftColor = '#00a32a'; q('.ae-oq-msg').style.background = '#edfaef';
								// Reload so the order's billing email field shows the new address
								// (otherwise clicking "Update" would save the old one back).
								setTimeout(function(){ window.onbeforeunload = null; location.reload(); }, 1400);
							} else {
								busy = false; ok.disabled = false; q('.c2').disabled = false;
								ok.classList.remove('is-pending'); ok.textContent = 'Change email';
								msg((res && res.data && res.data.message) || 'The email could not be changed.');
							}
						})
						.catch(function(){
							busy = false; ok.disabled = false; q('.c2').disabled = false;
							ok.classList.remove('is-pending'); ok.textContent = 'Change email';
							msg('Could not reach the server, or your login expired. Reload the page and try again.');
						});
				});
			});
		})();
		</script>
		<?php
	}

	/** Dashboard box with one big button to the Order Queue (only for people who can use the board), placed at the top. */
	public static function dashboard_widget() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		wp_add_dashboard_widget( 'ae_oq_dashboard', 'A&amp;E Trophy', array( __CLASS__, 'render_dashboard_widget' ) );
		// Move it to the top of the first column (WordPress adds new boxes at the bottom). Anyone who drags it elsewhere keeps their spot.
		global $wp_meta_boxes;
		if ( isset( $wp_meta_boxes['dashboard']['normal']['core']['ae_oq_dashboard'] ) ) {
			$mine = array( 'ae_oq_dashboard' => $wp_meta_boxes['dashboard']['normal']['core']['ae_oq_dashboard'] );
			unset( $wp_meta_boxes['dashboard']['normal']['core']['ae_oq_dashboard'] );
			$wp_meta_boxes['dashboard']['normal']['core'] = $mine + $wp_meta_boxes['dashboard']['normal']['core']; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		}
	}

	public static function render_dashboard_widget() {
		echo '<p style="margin:4px 0 2px"><a class="button button-primary button-hero" style="display:block;text-align:center" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">Go to Order Queue</a></p>';
	}

	/** Adds a "Go to Order Queue" button next to "Add order" on WooCommerce > Orders. */
	public static function list_queue_button() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'edit-shop_order' ), true ) || ! current_user_can( self::CAP ) ) {
			return;
		}
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		?>
		<script>
		(function(){
			if (document.getElementById('ae-oq-goto')) return;
			var a = document.createElement('a');
			a.id = 'ae-oq-goto';
			a.className = 'page-title-action';
			a.href = <?php echo wp_json_encode( $url ); ?>;
			a.target = '_blank';
			a.rel = 'noopener';
			a.textContent = 'Go to Order Queue';
			var actions = document.querySelectorAll('.wrap .page-title-action');
			var anchor = actions.length ? actions[actions.length - 1] : document.querySelector('.wrap .wp-heading-inline');
			if (anchor) anchor.insertAdjacentElement('afterend', a);
		})();
		</script>
		<?php
	}

	/** Square icon used for the home screen app (setting, falling back to the site icon). */
	private static function app_icon_url() {
		$icon = (string) self::setting( 'app_icon' );
		if ( '' === $icon && function_exists( 'get_site_icon_url' ) ) {
			$icon = (string) get_site_icon_url( 512 );
		}
		return $icon;
	}

	/** Head tags that let the board be added to a phone's home screen as an app (iPhone + Android). */
	public static function homescreen_meta() {
		$page = isset( $_GET['page'] ) ? (string) $_GET['page'] : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( 0 !== strpos( $page, self::SLUG ) ) { // the board and the plugin's other pages
			return;
		}
		echo '<meta name="apple-mobile-web-app-title" content="A&amp;E Trophy">' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-status-bar-style" content="default">' . "\n";
		echo '<meta name="theme-color" content="#1d2327">' . "\n";
		echo '<link rel="manifest" href="' . esc_url( admin_url( 'admin-ajax.php?action=ae_oq_manifest' ) ) . '">' . "\n";
		$icon = self::app_icon_url();
		if ( $icon ) {
			echo '<link rel="apple-touch-icon" href="' . esc_url( $icon ) . '">' . "\n";
		}
	}

	/** App manifest (public: browsers fetch it without a login). Opens the Orders board when launched. */
	public static function manifest() {
		$icon = self::app_icon_url();
		$m    = array(
			'name'             => 'A&E Trophy Order Queue',
			'short_name'       => 'A&E Trophy',
			'start_url'        => admin_url( 'admin.php?page=' . self::SLUG ),
			'scope'            => admin_url( '/' ),
			'display'          => 'standalone',
			'background_color' => '#ffffff',
			'theme_color'      => '#1d2327',
		);
		if ( $icon ) {
			$m['icons'] = array(
				array( 'src' => $icon, 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any' ),
				array( 'src' => $icon, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any' ),
			);
		}
		nocache_headers();
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode( $m ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}
