<?php
/**
 * Inventory: the shop's Google Sheets inventory spreadsheets, viewable and editable
 * right inside wp-admin. Each sheet is a tab; the Google Sheets editor is embedded
 * below it. Works because the sheets are shared "anyone with the link can edit",
 * so Google loads the full editor with no sign-in (sign-in cannot happen inside an
 * embedded frame).
 */

defined( 'ABSPATH' ) || exit;

class AE_OQ_Inventory {

	const SLUG = 'ae-order-queue-inventory';
	const CAP  = 'edit_shop_orders';
	const OPT  = 'ae_oq_inventory_sheets';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'handle_save' ) );
	}

	/** Saved sheets: array of [ 'name' => ..., 'url' => ... ]. */
	public static function sheets() {
		$v = get_option( self::OPT, array() );
		if ( ! is_array( $v ) ) {
			return array();
		}
		return array_values(
			array_filter(
				$v,
				function ( $s ) {
					return is_array( $s ) && ! empty( $s['url'] );
				}
			)
		);
	}

	/** Saves the "Manage sheets" form (runs on admin_init so it can redirect). */
	public static function handle_save() {
		if ( ! isset( $_POST['ae_oq_inv_save'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sorry, you are not allowed to change the inventory sheets.' );
		}
		check_admin_referer( 'ae_oq_inv' );

		$names = isset( $_POST['inv_name'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['inv_name'] ) ) : array();
		$urls  = isset( $_POST['inv_url'] ) ? (array) wp_unslash( $_POST['inv_url'] ) : array();

		$out = array();
		$bad = 0;
		foreach ( $urls as $i => $u ) {
			$u = esc_url_raw( trim( (string) $u ) );
			if ( '' === $u ) {
				continue;
			}
			if ( ! preg_match( '#^https://docs\.google\.com/spreadsheets/#', $u ) ) {
				$bad++;
				continue;
			}
			$n     = isset( $names[ $i ] ) ? trim( $names[ $i ] ) : '';
			$out[] = array(
				'name' => mb_substr( '' === $n ? 'Sheet ' . ( count( $out ) + 1 ) : $n, 0, 60 ),
				'url'  => $u,
			);
		}
		update_option( self::OPT, $out, false );

		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'saved' => $bad ? 'partial' : '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( 'Sorry, you are not allowed to view this page.' );
		}
		$sheets     = self::sheets();
		$can_manage = current_user_can( 'manage_woocommerce' );
		$saved      = isset( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		?>
		<div class="wrap ae-inv">
			<h1 class="wp-heading-inline">Inventory</h1>
			<?php if ( $can_manage ) : ?>
				<button type="button" class="page-title-action" id="ae-inv-manage-btn"><?php echo $sheets ? 'Manage sheets' : 'Add sheets'; ?></button>
			<?php endif; ?>
			<hr class="wp-header-end">

			<?php if ( '1' === $saved ) : ?>
				<div class="notice notice-success is-dismissible"><p>Inventory sheets saved.</p></div>
			<?php elseif ( 'partial' === $saved ) : ?>
				<div class="notice notice-warning is-dismissible"><p>Saved, but at least one link was skipped because it isn't a Google Sheets link (it should start with <code>https://docs.google.com/spreadsheets/</code>).</p></div>
			<?php endif; ?>

			<?php if ( $can_manage ) : ?>
			<div class="ae-inv-manage" id="ae-inv-manage" <?php echo $sheets ? 'hidden' : ''; ?>>
				<form method="post">
					<?php wp_nonce_field( 'ae_oq_inv' ); ?>
					<p class="ae-inv-muted">Paste the normal Google Sheets link for each spreadsheet (the <code>/edit</code> link from your browser's address bar). The sheets must be shared as &ldquo;anyone with the link can edit&rdquo; for editing to work here. Drag the handle on the left of a row to change the tab order; blank rows are ignored.</p>
					<div id="ae-inv-rows">
						<?php
						$rows = $sheets;
						$rows[] = array( 'name' => '', 'url' => '' ); // one blank row to add another
						foreach ( $rows as $s ) :
							?>
							<div class="ae-inv-row">
								<span class="ae-inv-grip" title="Drag to reorder" aria-label="Drag to reorder"><span class="dashicons dashicons-menu"></span></span>
								<input type="text" name="inv_name[]" placeholder="Name (e.g. Acrylics &amp; Crystals)" maxlength="60" value="<?php echo esc_attr( isset( $s['name'] ) ? $s['name'] : '' ); ?>">
								<input type="url" name="inv_url[]" placeholder="https://docs.google.com/spreadsheets/d/…/edit" value="<?php echo esc_attr( isset( $s['url'] ) ? $s['url'] : '' ); ?>">
								<button type="button" class="button ae-inv-del" title="Remove this row">&times;</button>
							</div>
						<?php endforeach; ?>
					</div>
					<p>
						<button type="button" class="button" id="ae-inv-addrow">Add another sheet</button>
						<button type="submit" name="ae_oq_inv_save" value="1" class="button button-primary">Save sheets</button>
						<?php if ( $sheets ) : ?><button type="button" class="button-link" id="ae-inv-manage-close">Close</button><?php endif; ?>
					</p>
				</form>
			</div>
			<?php endif; ?>

			<?php if ( $sheets ) : ?>
				<div class="ae-inv-bar">
					<div class="ae-inv-tabs" role="tablist">
						<?php foreach ( $sheets as $i => $s ) : ?>
							<button type="button" class="ae-inv-tab<?php echo 0 === $i ? ' is-on' : ''; ?>" data-i="<?php echo (int) $i; ?>" role="tab"><?php echo esc_html( $s['name'] ); ?></button>
						<?php endforeach; ?>
					</div>
					<a href="<?php echo esc_url( $sheets[0]['url'] ); ?>" target="_blank" rel="noopener" class="button ae-inv-open">Open in Google Sheets <span class="dashicons dashicons-external"></span></a>
				</div>
				<div class="ae-inv-frames">
					<?php foreach ( $sheets as $i => $s ) : ?>
						<div class="ae-inv-frame" data-i="<?php echo (int) $i; ?>" data-url="<?php echo esc_attr( $s['url'] ); ?>" <?php echo 0 === $i ? '' : 'hidden'; ?>></div>
					<?php endforeach; ?>
				</div>
			<?php elseif ( ! $can_manage ) : ?>
				<p class="ae-inv-muted">No inventory sheets have been set up yet. Ask a manager to add them.</p>
			<?php endif; ?>
		</div>

		<style>
			.ae-inv-muted{color:#787c82}
			.ae-inv-manage{background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:4px 14px 10px;margin:12px 0;max-width:860px}
			.ae-inv-row{display:flex;gap:8px;margin:0 0 8px;align-items:center;background:#fff}
			.ae-inv-grip{flex:0 0 26px;height:30px;display:flex;align-items:center;justify-content:center;color:#8c8f94;cursor:grab;border-radius:4px;touch-action:none;user-select:none}
			.ae-inv-grip:hover{background:#f0f0f1;color:#2271b1}
			.ae-inv-row.is-dragging{opacity:.85;box-shadow:0 4px 14px rgba(0,0,0,.18);outline:2px solid #2271b1;border-radius:4px;position:relative;z-index:5}
			.ae-inv-row.is-dragging .ae-inv-grip{cursor:grabbing}
			body.ae-inv-dragging,body.ae-inv-dragging *{cursor:grabbing!important;user-select:none!important}
			.ae-inv-row input[name="inv_name[]"]{flex:0 0 240px}
			.ae-inv-row input[name="inv_url[]"]{flex:1 1 auto}
			.ae-inv-bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin:12px 0 10px}
			.ae-inv-tabs{display:flex;gap:6px;flex-wrap:wrap}
			.ae-inv-tab{appearance:none;border:1px solid #c3c4c7;border-radius:999px;background:#fff;color:#1d2327;font-size:13px;font-weight:500;line-height:18px;padding:5px 14px;cursor:pointer;box-shadow:0 1px 1px rgba(0,0,0,.04);transition:background .12s,border-color .12s,color .12s}
			.ae-inv-tab:hover{border-color:#2271b1;background:#f0f6fc;color:#135e96}
			.ae-inv-tab.is-on{background:#2271b1;border-color:#2271b1;color:#fff;font-weight:600}
			.ae-inv-open{margin-left:auto;display:inline-flex;align-items:center;gap:4px}
			.ae-inv-open .dashicons{font-size:14px;width:14px;height:14px}
			.ae-inv-frame{height:calc(100vh - 180px);min-height:420px;border:1px solid #c3c4c7;border-radius:6px;overflow:hidden;background:#fff}
			.ae-inv-frame iframe{width:100%;height:100%;border:0;display:block}
			.ae-inv-loading{display:flex;align-items:center;justify-content:center;height:100%;color:#787c82}
			@media (max-width:782px){
				.ae-inv-open{margin-left:0}
				.ae-inv-frame{height:calc(100vh - 230px)}
				.ae-inv-row{flex-wrap:wrap}
				.ae-inv-row input[name="inv_name[]"]{flex:1 1 100%}
			}
		</style>

		<script>
		(function () {
			var manageBtn = document.getElementById('ae-inv-manage-btn');
			var manage = document.getElementById('ae-inv-manage');
			if (manageBtn && manage) {
				manageBtn.addEventListener('click', function () { manage.hidden = !manage.hidden; });
				var closeBtn = document.getElementById('ae-inv-manage-close');
				if (closeBtn) closeBtn.addEventListener('click', function () { manage.hidden = true; });
				document.getElementById('ae-inv-addrow').addEventListener('click', function () {
					var rows = document.getElementById('ae-inv-rows');
					var row = rows.lastElementChild.cloneNode(true);
					row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
					rows.appendChild(row);
					bindDel(row);
					row.querySelector('input').focus();
				});
				function bindDel(scope) {
					(scope || manage).querySelectorAll('.ae-inv-del').forEach(function (b) {
						if (b.dataset.bound) return; b.dataset.bound = '1';
						b.addEventListener('click', function () {
							var rows = document.getElementById('ae-inv-rows');
							if (rows.children.length > 1) { b.closest('.ae-inv-row').remove(); }
							else { b.closest('.ae-inv-row').querySelectorAll('input').forEach(function (i) { i.value = ''; }); }
						});
					});
				}
				bindDel();

				// Drag-to-reorder via the handle on each row. Listeners live on the
				// document (not the grip) because moving the row re-inserts its DOM nodes,
				// which would drop listeners and pointer capture on the grip.
				var rowsEl = document.getElementById('ae-inv-rows');
				var dragRow = null;
				function dragMove(ev) {
					if (!dragRow) return;
					ev.preventDefault();
					var siblings = Array.prototype.filter.call(rowsEl.children, function (r) { return r !== dragRow; });
					for (var i = 0; i < siblings.length; i++) {
						var b = siblings[i].getBoundingClientRect();
						if (ev.clientY < b.top + b.height / 2) {
							if (siblings[i] !== dragRow.nextSibling) rowsEl.insertBefore(dragRow, siblings[i]);
							return;
						}
					}
					if (rowsEl.lastElementChild !== dragRow) rowsEl.appendChild(dragRow);
				}
				function dragEnd() {
					if (!dragRow) return;
					dragRow.classList.remove('is-dragging');
					document.body.classList.remove('ae-inv-dragging');
					dragRow = null;
					document.removeEventListener('pointermove', dragMove);
					document.removeEventListener('pointerup', dragEnd);
					document.removeEventListener('pointercancel', dragEnd);
				}
				rowsEl.addEventListener('pointerdown', function (e) {
					var grip = e.target.closest('.ae-inv-grip');
					if (!grip || e.button !== 0) return;
					e.preventDefault();
					dragRow = grip.closest('.ae-inv-row');
					dragRow.classList.add('is-dragging');
					document.body.classList.add('ae-inv-dragging');
					document.addEventListener('pointermove', dragMove);
					document.addEventListener('pointerup', dragEnd);
					document.addEventListener('pointercancel', dragEnd);
				});
			}

			var tabs = document.querySelectorAll('.ae-inv-tab');
			if (!tabs.length) return;
			var frames = document.querySelectorAll('.ae-inv-frame');
			var openLink = document.querySelector('.ae-inv-open');

			function load(frame) {
				if (frame.dataset.loaded) return;
				frame.dataset.loaded = '1';
				frame.innerHTML = '<div class="ae-inv-loading">Loading Google Sheets…</div>';
				var f = document.createElement('iframe');
				f.src = frame.dataset.url;
				f.allow = 'clipboard-read; clipboard-write';
				f.referrerPolicy = 'no-referrer';
				f.addEventListener('load', function () { var l = frame.querySelector('.ae-inv-loading'); if (l) l.remove(); });
				frame.appendChild(f);
			}

			function show(i) {
				tabs.forEach(function (t) { t.classList.toggle('is-on', t.dataset.i === String(i)); });
				frames.forEach(function (fr) {
					var on = fr.dataset.i === String(i);
					fr.hidden = !on;
					if (on) { load(fr); if (openLink) openLink.href = fr.dataset.url; }
				});
				try { localStorage.setItem('aeInvTab', String(i)); } catch (e) {}
			}

			tabs.forEach(function (t) {
				t.addEventListener('click', function () { show(t.dataset.i); });
			});

			// Scroll wheel over the sheet scrolls the sheet, not the page behind it: while the pointer is
			// inside the sheet area the outer page's scrolling is switched off, then restored on leaving.
			(function () {
				var box = document.querySelector('.ae-inv-frames');
				if (!box) return;
				var html = document.documentElement, locked = false, prevOverflow = '', prevPad = '';
				function lock() {
					if (locked) return;
					var bar = window.innerWidth - html.clientWidth;
					prevOverflow = html.style.overflow; prevPad = html.style.paddingRight;
					html.style.overflow = 'hidden';
					if (bar > 0) html.style.paddingRight = bar + 'px'; // keep the layout from jumping
					locked = true;
				}
				function unlock() {
					if (!locked) return;
					html.style.overflow = prevOverflow; html.style.paddingRight = prevPad;
					locked = false;
				}
				box.addEventListener('mouseenter', lock);
				box.addEventListener('mouseleave', unlock);
				window.addEventListener('blur', unlock);
				document.addEventListener('visibilitychange', function () { if (document.hidden) unlock(); });
			})();

			var start = 0;
			try { var s = parseInt(localStorage.getItem('aeInvTab'), 10); if (!isNaN(s) && s >= 0 && s < tabs.length) start = s; } catch (e) {}
			show(start);
		})();
		</script>
		<?php
	}
}
