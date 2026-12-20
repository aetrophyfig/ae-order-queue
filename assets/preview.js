/* A&E Trophy: the order preview pop-up (with its proof section, "Change email" / "Change phone" windows and the
 * "plugin was updated" bar). Shared by the Orders board, the Proofs page and the History page.
 * Each page calls AEOQPreview({CFG, toast, post, refresh, closePop, render, showReminder}) once with its own helpers
 * (render and showReminder only exist on the board) and gets back openPreview() and staleCheck(). */
window.AEOQPreview = function (env) {
	var CFG = env.CFG, toast = env.toast, post = env.post, refresh = env.refresh, closePop = env.closePop,
		render = env.render, showReminder = env.showReminder;
	/* The plugin was updated while this page stayed open: the page is still running the old script, so new
	   buttons in the order preview may not work. Show a bar asking to reload (once). Returns true when stale. */
	var pfDone = {}; // order id -> "uploaded and sent" message to show once the preview reloads
	function staleCheck(pv){
		if (!pv || !CFG.pv || pv === CFG.pv) return false;
		if (!document.getElementById('ae-oq-stale')) {
			var bar = document.createElement('div'); bar.id = 'ae-oq-stale';
			bar.innerHTML = 'A&amp;E Trophy was updated. Reload this page to use the new version. <button type="button" class="button button-primary">Reload now</button>';
			bar.querySelector('button').addEventListener('click', function(){ location.reload(); });
			document.body.appendChild(bar);
		}
		return true;
	}
	/* "Change email" window: enter the corrected address, confirm, save. */
	function fixEmail(id, current, hasAccount){
		if (document.getElementById('ae-oq-modal')) return;
		var ov = document.createElement('div');
		ov.id = 'ae-oq-modal'; ov.className = 'ae-oq-modal';
		ov.innerHTML = '<div class="ae-oq-modal-box ae-oq-fixmail" role="dialog" aria-modal="true">'
			+ '<button type="button" class="ae-oq-notes-x ae-oq-fm-x" aria-label="Close">&times;</button>'
			+ '<h4>Change customer email</h4>'
			+ '<div class="ae-oq-fm-step1">'
			+ '<label>Current email</label><div class="ae-oq-fm-current"></div>'
			+ '<label for="ae-oq-fm-new">Correct email</label><input type="email" id="ae-oq-fm-new" class="ae-oq-fm-input" autocomplete="off" spellcheck="false">'
			+ '<div class="ae-oq-scope"><label class="ae-oq-scope-title">Update which orders?</label>'
			+ '<label><input type="radio" name="ae-oq-scope" value="open" checked> Open orders only <span>(not completed, cancelled or refunded)</span></label>'
			+ '<label><input type="radio" name="ae-oq-scope" value="all"> All orders, past and present</label></div>'
			+ '<p class="ae-oq-fm-what"></p>'
			+ '<div class="ae-oq-modal-btns"><button type="button" class="button button-large ae-oq-no">Cancel</button><button type="button" class="button button-primary button-large ae-oq-fm-next">Review change</button></div>'
			+ '</div>'
			+ '<div class="ae-oq-fm-step2" hidden><p class="ae-oq-fm-confirm"></p>'
			+ '<div class="ae-oq-modal-btns"><button type="button" class="button button-large ae-oq-fm-back">Cancel</button><button type="button" class="button button-primary button-large ae-oq-fm-ok">Change email</button></div>'
			+ '</div></div>';
		document.body.appendChild(ov);
		var $ = function(sel){ return ov.querySelector(sel); };
		$('.ae-oq-fm-current').textContent = current || '(none)';
		$('.ae-oq-fm-what').textContent = hasAccount
			? 'Also updates the customer\u2019s account: email, billing email, username, and nickname/display name.'
			: 'This order has no customer account \u2014 the email changes on the chosen orders that used the same email.';
		var inp = $('#ae-oq-fm-new'), busyFm = false;
		inp.value = current; inp.focus(); inp.select();
		function close(){ if (busyFm) return; ov.remove(); document.removeEventListener('keydown', onKey, true); }
		function onKey(e){ if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } }
		document.addEventListener('keydown', onKey, true);
		$('.ae-oq-fm-x').addEventListener('click', close);
		$('.ae-oq-no').addEventListener('click', close);
		function next(){
			var v = inp.value.trim();
			if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) { toast('Enter a valid email address.'); inp.focus(); return; }
			if (v.toLowerCase() === current.toLowerCase()) { toast('That is the same email.'); inp.focus(); return; }
			var user = v.split('@')[0].toLowerCase();
			var sc = ov.querySelector('input[name="ae-oq-scope"]:checked').value;
			$('.ae-oq-fm-confirm').textContent = 'Change the email from ' + (current || '(none)') + ' to ' + v + ' on '
				+ (sc === 'all' ? 'ALL of this customer\u2019s orders, past and present' : 'this customer\u2019s open orders') + '?';
			$('.ae-oq-fm-step1').hidden = true; $('.ae-oq-fm-step2').hidden = false;
			$('.ae-oq-fm-ok').focus();
		}
		$('.ae-oq-fm-next').addEventListener('click', next);
		inp.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); next(); } });
		$('.ae-oq-fm-back').addEventListener('click', close);
		$('.ae-oq-fm-ok').addEventListener('click', function(){
			var ok = this, back = $('.ae-oq-fm-back');
			busyFm = true; ok.disabled = true; back.disabled = true;
			ok.classList.add('is-pending'); ok.textContent = 'Saving\u2026';
			post('ae_oq_fix_email', {order_id: id, email: inp.value.trim(), scope: ov.querySelector('input[name="ae-oq-scope"]:checked').value}).then(function(res){
				if (res && res.success) {
					ok.classList.remove('is-pending'); ok.classList.add('is-done'); ok.textContent = '\u2713 Changed';
					setTimeout(function(){
						busyFm = false; close();
						toast(res.data.message);
						openPreview(id);   // show the updated details
						refresh(true);
					}, 800);
				} else {
					busyFm = false; close();
					toast((res && res.data && res.data.message) || 'The email could not be changed.');
				}
			}).catch(function(){ busyFm = false; close(); toast('Could not reach the server. Try again.'); });
		});
	}

	function fixPhone(id, current, hasAccount){
		if (document.getElementById('ae-oq-modal')) return;
		var ov = document.createElement('div');
		ov.id = 'ae-oq-modal'; ov.className = 'ae-oq-modal';
		ov.innerHTML = '<div class="ae-oq-modal-box ae-oq-fixmail" role="dialog" aria-modal="true">'
			+ '<button type="button" class="ae-oq-notes-x ae-oq-fm-x" aria-label="Close">&times;</button>'
			+ '<h4>Change customer phone</h4>'
			+ '<div class="ae-oq-fm-step1">'
			+ '<label>Current phone</label><div class="ae-oq-fm-current"></div>'
			+ '<label for="ae-oq-fm-new">Correct phone</label><input type="text" id="ae-oq-fm-new" class="ae-oq-fm-input" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" maxlength="20">'
			+ '<div class="ae-oq-scope"><label class="ae-oq-scope-title">Update which orders?</label>'
			+ '<label><input type="radio" name="ae-oq-scope" value="open" checked> Open orders only <span>(not completed, cancelled or refunded)</span></label>'
			+ '<label><input type="radio" name="ae-oq-scope" value="all"> All orders, past and present</label></div>'
			+ '<p class="ae-oq-fm-what"></p>'
			+ '<div class="ae-oq-modal-btns"><button type="button" class="button button-large ae-oq-no">Cancel</button><button type="button" class="button button-primary button-large ae-oq-fm-next">Review change</button></div>'
			+ '</div>'
			+ '<div class="ae-oq-fm-step2" hidden><p class="ae-oq-fm-confirm"></p>'
			+ '<div class="ae-oq-modal-btns"><button type="button" class="button button-large ae-oq-fm-back">Cancel</button><button type="button" class="button button-primary button-large ae-oq-fm-ok">Change phone</button></div>'
			+ '</div></div>';
		document.body.appendChild(ov);
		var $ = function(sel){ return ov.querySelector(sel); };
		$('.ae-oq-fm-current').textContent = current || '(none)';
		$('.ae-oq-fm-what').textContent = 'Updates the billing phone on the chosen orders'
			+ (hasAccount ? ' and on the customer\u2019s account' : ' (no customer account \u2014 other orders are matched by email)')
			+ '. A shipping phone is only changed if it was the same as the old billing phone.';
		var inp = $('#ae-oq-fm-new'), busyFm = false;
		inp.value = current; inp.focus(); inp.select();
		function close(){ if (busyFm) return; ov.remove(); document.removeEventListener('keydown', onKey, true); }
		function onKey(e){ if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } }
		document.addEventListener('keydown', onKey, true);
		$('.ae-oq-fm-x').addEventListener('click', close);
		$('.ae-oq-no').addEventListener('click', close);
		var digits = function(v){ return (v || '').replace(/\D/g, ''); };
		function next(){
			var v = inp.value.trim();
			if (digits(v).length < 7 || v.length > 20 || /[^0-9+()\-.\s x ext]/i.test(v)) { toast('Enter a valid phone number (20 characters max).'); inp.focus(); return; }
			if (digits(v) === digits(current) && v === current) { toast('That is the same phone number.'); inp.focus(); return; }
			var sc = ov.querySelector('input[name="ae-oq-scope"]:checked').value;
			$('.ae-oq-fm-confirm').textContent = 'Change the phone from ' + (current || '(none)') + ' to ' + v + ' on '
				+ (sc === 'all' ? 'ALL of this customer\u2019s orders, past and present' : 'this customer\u2019s open orders') + '?';
			$('.ae-oq-fm-step1').hidden = true; $('.ae-oq-fm-step2').hidden = false;
			$('.ae-oq-fm-ok').focus();
		}
		$('.ae-oq-fm-next').addEventListener('click', next);
		inp.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); next(); } });
		$('.ae-oq-fm-back').addEventListener('click', close);
		$('.ae-oq-fm-ok').addEventListener('click', function(){
			var ok = this, back = $('.ae-oq-fm-back');
			busyFm = true; ok.disabled = true; back.disabled = true;
			ok.classList.add('is-pending'); ok.textContent = 'Saving\u2026';
			post('ae_oq_fix_phone', {order_id: id, phone: inp.value.trim(), scope: ov.querySelector('input[name="ae-oq-scope"]:checked').value}).then(function(res){
				if (res && res.success) {
					ok.classList.remove('is-pending'); ok.classList.add('is-done'); ok.textContent = '\u2713 Changed';
					setTimeout(function(){
						busyFm = false; close();
						toast(res.data.message);
						openPreview(id);
						refresh(true);
					}, 800);
				} else {
					busyFm = false; close();
					toast((res && res.data && res.data.message) || 'The phone number could not be changed.');
				}
			}).catch(function(){ busyFm = false; close(); toast('Could not reach the server. Try again.'); });
		});
	}

	/* "Change" next to Secondary email: one box, this order only; empty removes it. */
	function fixSecondary(id, current){
		if (document.getElementById('ae-oq-modal')) return;
		var ov = document.createElement('div');
		ov.id = 'ae-oq-modal'; ov.className = 'ae-oq-modal';
		ov.innerHTML = '<div class="ae-oq-modal-box ae-oq-dlg" role="dialog" aria-modal="true">'
			+ '<button type="button" class="ae-oq-notes-x ae-oq-dlg-x" aria-label="Close">&times;</button>'
			+ '<h4>Change secondary email</h4>'
			+ '<p class="ae-oq-dlg-msg">This person gets the customer emails for this order too, including proofs.</p>'
			+ '<div class="ae-oq-dlg-field"><label for="ae-oq-sec-in">Secondary email</label><input type="text" id="ae-oq-sec-in" autocomplete="off" spellcheck="false" inputmode="email" placeholder="name@example.com">'
			+ '<small>Separate several with a comma. Leave empty to remove it.</small></div>'
			+ '<div class="ae-oq-modal-btns"><button type="button" class="button button-large ae-oq-dlg-cancel">Cancel</button><button type="button" class="button button-primary button-large ae-oq-dlg-ok">Save email</button></div></div>';
		document.body.appendChild(ov);
		var inp = ov.querySelector('input'), ok = ov.querySelector('.ae-oq-dlg-ok'), fw = ov.querySelector('.ae-oq-dlg-field'), busySec = false;
		inp.value = current; inp.focus(); inp.select();
		function close(){ if (busySec) return; ov.remove(); document.removeEventListener('keydown', onKey, true); }
		function onKey(e){ if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } }
		document.addEventListener('keydown', onKey, true);
		ov.querySelector('.ae-oq-dlg-x').addEventListener('click', close);
		ov.querySelector('.ae-oq-dlg-cancel').addEventListener('click', close);
		inp.addEventListener('input', function(){ fw.classList.remove('is-bad'); });
		inp.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); ok.click(); } });
		ok.addEventListener('click', function(){
			var list = inp.value.split(/[\s,;]+/).filter(Boolean);
			if (!list.every(function(x){ return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(x); })) { fw.classList.add('is-bad'); inp.focus(); return; }
			busySec = true; ok.disabled = true; ok.classList.add('is-pending'); ok.textContent = 'Saving\u2026';
			post('ae_oq_fix_secondary', {order_id: id, email: list.join(', ')}).then(function(res){
				if (res && res.success) {
					ok.classList.remove('is-pending'); ok.classList.add('is-done'); ok.textContent = '\u2713 Saved';
					setTimeout(function(){ busySec = false; close(); toast(res.data.message); openPreview(id); if (typeof refresh === 'function') refresh(true); }, 700);
				} else {
					busySec = false; ok.disabled = false; ok.classList.remove('is-pending'); ok.textContent = 'Save email';
					toast((res && res.data && res.data.message) || 'The secondary email could not be saved.');
				}
			}).catch(function(){ busySec = false; close(); toast('Could not reach the server. Try again.'); });
		});
	}

	function openPreview(id){
		closePop();
		var old = document.getElementById('ae-oq-preview'); if (old) { if (old._close) old._close(); else old.remove(); } // also drops its key/mouse listeners
		var ov = document.createElement('div');
		ov.id = 'ae-oq-preview'; ov.className = 'ae-oq-modal';
		ov.innerHTML = '<div class="ae-oq-pv" role="dialog" aria-modal="true"><div class="ae-oq-pv-loading">Loading\u2026</div></div>';
		document.body.appendChild(ov);
		var box = ov.querySelector('.ae-oq-pv');
		ov._close = function(){ close(); };
		function close(){ pvPopClose(); ov.remove(); document.removeEventListener('keydown', onKey, true); document.removeEventListener('mousemove', onMove); document.removeEventListener('mouseup', onUp); document.body.classList.remove('ae-oq-dragging'); }
		function onKey(e){ if (e.key === 'Escape' && pvPop) { e.preventDefault(); e.stopPropagation(); pvPopClose(); return; } if (e.key === 'Escape' && !document.getElementById('ae-oq-modal')) { e.preventDefault(); e.stopPropagation(); tryClose(); } }
		/* Closing with an unsent message typed in the proof box: ask first so it isn't lost by accident. */
		function tryClose(){
			var m = ov.querySelector('.ae-oq-pf-msg');
			if (m && !m.disabled && m.value.trim()) {
				pvAsk('Discard your message?', 'Your message to the customer hasn\u2019t been sent. Closing the order preview will throw it away.', 'Keep editing', 'Discard message', close, true);
				return;
			}
			close();
		}
		/* Move (drag the title bar) and resize (bottom-right corner), like the Log and Info windows.
		   Nothing is remembered: every preview opens centred at the normal size. Desktop only. */
		var drag = null, pinned = false, ready = false, wide = !window.matchMedia || window.matchMedia('(min-width: 783px)').matches;
		function pin(){
			if (pinned) return;
			var r = box.getBoundingClientRect();
			box.style.position = 'fixed'; box.style.margin = '0'; box.style.boxSizing = 'border-box'; // border-box: no 2px jump
			box.style.left = r.left + 'px'; box.style.top = r.top + 'px';
			box.style.width = r.width + 'px'; box.style.height = r.height + 'px';
			box.style.maxWidth = 'none'; box.style.maxHeight = 'none';
			pinned = true;
			// Taller window = taller proof notes list: pass the extra height to the CSS (see .ae-oq-pf-notes).
			if (window.ResizeObserver) {
				var base = r.height;
				new ResizeObserver(function(){ box.style.setProperty('--pv-extra', Math.max(0, box.offsetHeight - base) + 'px'); }).observe(box);
			}
		}
		function onMove(e){
			if (!drag) return;
			var w = box.offsetWidth;
			box.style.left = Math.max(80 - w, Math.min(e.clientX - drag.dx, window.innerWidth - 80)) + 'px';
			box.style.top  = Math.max(0, Math.min(e.clientY - drag.dy, window.innerHeight - 40)) + 'px';
		}
		function onUp(){ if (drag) { drag = null; document.body.classList.remove('ae-oq-dragging'); } }
		if (wide) {
			box.classList.add('is-movable');
			box.addEventListener('mousedown', function(e){
				if (e.button !== 0) return;
				var r = box.getBoundingClientRect();
				// Bottom-right corner: the browser's resize handle. Fix the window in place first so it grows from that corner.
				if (e.clientX > r.right - 18 && e.clientY > r.bottom - 18) { pin(); return; }
				if (!e.target.closest('.ae-oq-pv-head') || e.target.closest('button, a, input, select, textarea')) return;
				pin(); r = box.getBoundingClientRect();
				drag = {dx: e.clientX - r.left, dy: e.clientY - r.top};
				document.body.classList.add('ae-oq-dragging');
				e.preventDefault();
			});
			// Fix the window in place as soon as the pointer is over the resize corner, so the very first grab works
			// (pinning during the click itself made the browser drop that first drag).
			box.addEventListener('mousemove', function(e){
				if (pinned || drag || !ready) return; // not while "Loading..." is showing, or it would lock at that small size
				var r = box.getBoundingClientRect();
				if (e.clientX > r.right - 24 && e.clientY > r.bottom - 24) pin();
			});
			document.addEventListener('mousemove', onMove);
			document.addEventListener('mouseup', onUp);
		}
		document.addEventListener('keydown', onKey, true);
		ov.addEventListener('click', function(e){
			var sbtn = e.target.closest('.ae-oq-pv-status');
			if (sbtn) { statusPop(sbtn, id); return; }
			if (e.target.closest('.ae-oq-pv-close')) { tryClose(); return; } // \u00d7 or Esc closes
			var cp = e.target.closest('.ae-oq-pv-copypay');
			if (cp) {
				var done = function(){ cp.textContent = '\u2713 Copied'; setTimeout(function(){ cp.textContent = 'Copy link'; }, 1600); };
				var fb = function(){ var t = document.createElement('textarea'); t.value = cp.dataset.url; document.body.appendChild(t); t.select(); try { document.execCommand('copy'); done(); } catch (x) { toast('Could not copy the link.'); } t.remove(); };
				if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(cp.dataset.url).then(done, fb); else fb();
				return;
			}
			var fs = e.target.closest('.ae-oq-pv-fixsec');
			if (fs) { fixSecondary(fs.dataset.id, fs.dataset.email || ''); return; }
			var fp = e.target.closest('.ae-oq-pv-fixphone');
			if (fp) { fixPhone(fp.dataset.id, fp.dataset.phone || '', fp.dataset.account === '1'); return; }
			var fm = e.target.closest('.ae-oq-pv-fixmail');
			if (fm) fixEmail(fm.dataset.id, fm.dataset.email || '', fm.dataset.account === '1');
		});
		post('ae_oq_preview', {order_id: id}).then(function(res){
			if (!document.body.contains(ov)) return;
			if (res && res.success) {
				box.innerHTML = res.data.html; ready = true;
				box.querySelectorAll('.ae-oq-pf-modes').forEach(function(m){ pfPill(m); });
				// Links in the products list (customer uploads, files and other item links) open in a new tab, so the board stays put.
				box.querySelectorAll('.ae-oq-pv-items a[href]').forEach(function(a){
					if (/^(#|mailto:|tel:|javascript:)/i.test(a.getAttribute('href') || '') || a.target) return;
					a.target = '_blank'; a.rel = 'noopener';
				});
				if (pfDone[id]) {
					var pf = box.querySelector('.ae-oq-pf');
					if (pf) {
						var ok = document.createElement('p'); ok.className = 'ae-oq-pf-done'; ok.textContent = '\u2713 ' + pfDone[id];
						pf.insertBefore(ok, pf.firstChild);
						setTimeout(function(){ try { pf.scrollIntoView({block: 'nearest'}); } catch (err) {} }, 30);
					}
					delete pfDone[id];
				}
				if (staleCheck(res.data.pv)) {
					var sb = document.createElement('div'); sb.className = 'ae-oq-stale-pv';
					sb.innerHTML = '<strong>A&amp;E Trophy was updated.</strong> Reload this page before uploading or sending a proof. <button type="button" class="button button-primary">Reload now</button>';
					sb.querySelector('button').addEventListener('click', function(){ location.reload(); });
					var hd = box.querySelector('.ae-oq-pv-head'); if (hd && hd.nextSibling) box.insertBefore(sb, hd.nextSibling); else box.insertBefore(sb, box.firstChild);
				}
			}
			else { box.innerHTML = '<div class="ae-oq-pv-loading"></div>'; box.firstChild.textContent = (res && res.data && res.data.message) || 'Could not load the order.'; }
		}).catch(function(){ if (document.body.contains(ov)) box.querySelector('.ae-oq-pv-loading').textContent = 'Could not reach the server.'; });
	}

	/* Status button in the preview header: "Change status to" list (the same next statuses as on the board).
	   Picking one saves it right away, refreshes the board (when there is one) and reloads the preview. */
	var pvPop = null;
	function pvPopClose(){ if (pvPop) { pvPop.remove(); pvPop = null; document.removeEventListener('mousedown', pvPopOut, true); } }
	function pvPopOut(e){ if (pvPop && !pvPop.contains(e.target) && !e.target.closest('.ae-oq-pv-status')) pvPopClose(); }
	function statusPop(btn, id){
		if (pvPop) { pvPopClose(); return; }
		var opts = []; try { opts = JSON.parse(btn.getAttribute('data-next') || '[]'); } catch (err) {}
		pvPop = document.createElement('div'); pvPop.className = 'ae-oq-pop ae-oq-pv-pop ae-oq-statuspop';
		var h = document.createElement('h4'); h.className = 'ae-oq-pv-pophead';
		var ht = document.createElement('span'); ht.textContent = 'Change status to'; h.appendChild(ht);
		var ship = btn.getAttribute('data-ship') || '';
		if (ship) { var sh = document.createElement('span'); sh.className = 'ae-oq-pv-ship'; sh.textContent = ship; sh.title = 'Shipping method on this order'; h.appendChild(sh); }
		pvPop.appendChild(h);
		if (!opts.length) { var em = document.createElement('div'); em.className = 'ae-oq-pop-empty'; em.textContent = 'No next statuses set up for this status.'; pvPop.appendChild(em); }
		var saving = false;
		opts.forEach(function(o){
			var b = document.createElement('button'); b.type = 'button'; b.textContent = o[1];
			if (o[2]) { b.style.background = o[2]; b.style.borderColor = o[2]; b.style.color = o[3]; b.classList.add('has-color'); }
			b.addEventListener('click', function(){
				if (saving) return; saving = true;
				pvPop.querySelectorAll('button').forEach(function(x){ x.disabled = true; if (x !== b) x.classList.add('is-dim'); });
				b.style.cssText = ''; b.classList.add('is-pending'); b.innerHTML = '<span class="ae-oq-spin"></span>'; b.appendChild(document.createTextNode('Saving \u2014 ' + o[1]));
				post('ae_oq_status', {order_id: id, status: o[0]}).then(function(res){
					toast((res && res.data && res.data.message) || (res && res.success ? 'Saved.' : 'Could not change the status.'));
					if (res && res.success && res.data && res.data.hold) holdAdd(res.data.hold);
					if (res && res.data && res.data.rows && typeof render === 'function') render(res.data); else if (typeof refresh === 'function') refresh(true);
					if (res && res.success) { b.classList.remove('is-pending'); b.classList.add('is-done'); b.textContent = '\u2713 ' + o[1]; }
					setTimeout(function(){ pvPopClose(); if (document.getElementById('ae-oq-preview')) openPreview(+id); }, res && res.success ? 600 : 0);
				}).catch(function(){ toast('Could not reach the server. Try again.'); pvPopClose(); });
			});
			pvPop.appendChild(b);
		});
		document.body.appendChild(pvPop);
		var r = btn.getBoundingClientRect();
		var left = r.left + window.scrollX, top = r.bottom + window.scrollY + 6;
		var maxLeft = window.scrollX + document.documentElement.clientWidth - pvPop.offsetWidth - 12;
		pvPop.style.left = Math.max(8, Math.min(left, maxLeft)) + 'px';
		pvPop.style.top = top + 'px';
		document.addEventListener('mousedown', pvPopOut, true);
	}
	/* Customer proof box (order preview): upload a proof, copy the customer link, email the link again. */
	/* Sending a proof on an order nobody has claimed: nobody would be emailed when the customer answers. */
	function unclaimedAsk(go, msgOnly){
		pvAsk('Send without claiming the order?', msgOnly
			? 'If the customer replies to this message, the reply will go to orders@aetrophy.com instead of to you. Claim the order first so you get their reply.'
			: 'When the customer approves the proof or asks for changes, the email will go to orders@aetrophy.com instead of to you. Claim the order first so you get those emails.', 'Go back', msgOnly ? 'Send message' : 'Send proof', go);
	}
	/* Small confirm window used by the order preview: title, message, a "back" button and a "go" button. */
	/* Proof message box: it opens up while you're in it. It shrinks back only after the mouse button is
	   released, so clicking something else (like the \u00d7) doesn't move it out from under the pointer mid-click. */
	(function(){
		var down = false, pending = [];
		function shrink(t){ if (document.activeElement !== t) t.classList.remove('is-open'); }
		document.addEventListener('pointerdown', function(){ down = true; }, true);
		document.addEventListener('pointerup', function(){
			down = false; var list = pending; pending = [];
			setTimeout(function(){ list.forEach(shrink); }, 0); // after the click has fired
		}, true);
		document.addEventListener('focusin', function(e){ if (e.target.classList && e.target.classList.contains('ae-oq-pf-msg')) e.target.classList.add('is-open'); });
		document.addEventListener('focusout', function(e){
			var t = e.target; if (!(t.classList && t.classList.contains('ae-oq-pf-msg'))) return;
			if (down) pending.push(t); else shrink(t);
		});
	})();

	function pvAsk(title, msg, backLabel, goLabel, go, danger){
		if (document.getElementById('ae-oq-modal')) return;
		var ov = document.createElement('div');
		ov.id = 'ae-oq-modal'; ov.className = 'ae-oq-modal';
		ov.innerHTML = '<div class="ae-oq-modal-box ae-oq-dlg" role="dialog" aria-modal="true">'
			+ '<button type="button" class="ae-oq-notes-x ae-oq-uc-x" aria-label="Close">&times;</button>'
			+ '<h4></h4><p class="ae-oq-dlg-msg"></p>'
			+ '<div class="ae-oq-modal-btns"><button type="button" class="button button-large ae-oq-uc-back"></button><button type="button" class="button button-primary button-large ae-oq-uc-go"></button></div></div>';
		ov.querySelector('h4').textContent = title; ov.querySelector('p').textContent = msg;
		ov.querySelector('.ae-oq-uc-back').textContent = backLabel; ov.querySelector('.ae-oq-uc-go').textContent = goLabel;
		if (danger) ov.querySelector('.ae-oq-uc-go').classList.add('ae-oq-danger');
		document.body.appendChild(ov);
		function close(){ ov.remove(); document.removeEventListener('keydown', onKey, true); }
		function onKey(e){ if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } }
		document.addEventListener('keydown', onKey, true);
		ov.querySelector('.ae-oq-uc-x').addEventListener('click', close);
		ov.querySelector('.ae-oq-uc-back').addEventListener('click', close);
		ov.querySelector('.ae-oq-uc-go').addEventListener('click', function(){ close(); go(); });
		ov.querySelector('.ae-oq-uc-back').focus();
	}
	/* Claim / Take over from the preview's bottom-right button. Updates the open preview in place
	   (so a chosen proof file and typed message are kept) and refreshes the board. */
	document.addEventListener('click', function(e){
		var cb = e.target.closest('.ae-oq-pv-claim'); if (!cb) return;
		var id = cb.getAttribute('data-id'), who = cb.getAttribute('data-who');
		function run(){
			cb.disabled = true; var label = cb.textContent; cb.textContent = 'Claiming\u2026';
			post('ae_oq_claim', who ? {order_id: id, force: 1} : {order_id: id}).then(function(res){
				if (res && res.data && res.data.message) toast(res.data.message);
				if (res && res.success) {
					var mine = document.createElement('span'); mine.className = 'ae-oq-pv-mine'; mine.textContent = '\u2713 Claimed by you';
					cb.replaceWith(mine);
					document.querySelectorAll('.ae-oq-pf[data-order="' + id + '"]').forEach(function(p){ p.removeAttribute('data-unclaimed'); });
					if (typeof render === 'function' && res.data && res.data.rows) render(res.data); else if (typeof refresh === 'function') refresh(true);
					if (typeof showReminder === 'function') showReminder();
				} else { cb.disabled = false; cb.textContent = label; }
			}).catch(function(){ toast('Could not reach the server. Try again.'); cb.disabled = false; cb.textContent = label; });
		}
		if (who) pvAsk('Take over this order?', who + ' is working on this order. It will be claimed by you instead.', 'Cancel', 'Take over order', run);
		else run();
	});
	/* Proof files: "Choose files\u2026" opens the picker; each pick is added to the list and starts uploading to the site
	   straight away (with a progress bar), so "Send proof" only has to save and email. Click a file's name to
	   open it in a new tab and check it; \u00d7 takes it off (and deletes the parked copy). The list lives on the proof box. */
	function pfList(box){ return box._aeFiles || (box._aeFiles = []); }
	function pfSize(n){ return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
	function pfDraw(box){
		var list = pfList(box), ul = box.querySelector('.ae-oq-pf-flist'), add = box.querySelector('.ae-oq-pf-add');
		if (!ul) return;
		ul.innerHTML = '';
		list.forEach(function(it, i){
			var li = document.createElement('li'), a = document.createElement('a'), st = document.createElement('span'), x = document.createElement('button');
			a.href = it.url; a.target = '_blank'; a.rel = 'noopener'; a.className = 'ae-oq-pf-fname'; a.title = 'Open this file in a new tab to check it';
			a.textContent = it.file.name;
			st.className = 'ae-oq-pf-fstate is-' + it.state;
			st.textContent = pfSize(it.file.size) + (it.state === 'up' ? ' \u00b7 uploading ' + it.pct + '%' : it.state === 'ok' ? ' \u00b7 \u2713 ready' : ' \u00b7 ' + (it.err || 'upload failed'));
			x.type = 'button'; x.className = 'ae-oq-pf-rm'; x.setAttribute('data-i', i); x.setAttribute('aria-label', 'Remove ' + it.file.name); x.title = 'Remove'; x.innerHTML = '&times;';
			li.appendChild(x); li.appendChild(a); li.appendChild(st);
			if (it.state === 'up') { var bar = document.createElement('i'); bar.className = 'ae-oq-pf-bar'; bar.style.width = it.pct + '%'; li.appendChild(bar); }
			ul.appendChild(li);
		});
		ul.hidden = !list.length;
		if (add) add.textContent = list.length ? '+ Add another file' : 'Choose files\u2026';
	}
	/* Uploads one picked file to the site (parked until "Send proof"). */
	function pfStage(box, it){
		var fd = new FormData();
		fd.append('action', 'ae_oq_proof_stage'); fd.append('nonce', CFG.nonce); fd.append('order_id', box.getAttribute('data-order'));
		fd.append('files[]', it.file, it.file.name);
		var x = new XMLHttpRequest(); it.xhr = x;
		x.open('POST', CFG.ajax); x.withCredentials = true;
		x.upload.onprogress = function(e){ if (e.lengthComputable) { it.pct = Math.min(99, Math.round(e.loaded / e.total * 100)); pfDraw(box); } };
		x.onload = function(){
			it.xhr = null;
			var res = null; try { res = JSON.parse(x.responseText); } catch (err) {}
			if (res && res.success && res.data && res.data.files && res.data.files[0]) { it.token = res.data.files[0].token; it.state = 'ok'; it.pct = 100; }
			else { it.state = 'err'; it.err = (res && res.data && res.data.message) || 'upload failed'; }
			pfDraw(box);
		};
		x.onerror = function(){ it.xhr = null; it.state = 'err'; it.err = 'upload failed (no connection)'; pfDraw(box); };
		x.send(fd);
	}
	document.addEventListener('change', function(e){
		if (!e.target.classList || !e.target.classList.contains('ae-oq-pf-file')) return;
		var box = e.target.closest('.ae-oq-pf'), list = pfList(box);
		Array.prototype.forEach.call(e.target.files || [], function(f){
			if (list.some(function(g){ return g.file.name === f.name && g.file.size === f.size; })) return; // same file twice: keep one
			var it = { file: f, url: URL.createObjectURL(f), state: 'up', pct: 0, token: '' };
			if (f.size > 25 * 1024 * 1024) { it.state = 'err'; it.err = 'over 25 MB, please make it smaller'; list.push(it); return; }
			list.push(it); pfStage(box, it);
		});
		e.target.value = ''; // so the same file can be picked again after removing it
		pfDraw(box);
	});
	document.addEventListener('click', function(e){
		var add = e.target.closest('.ae-oq-pf-add');
		if (add) { add.closest('.ae-oq-pf').querySelector('.ae-oq-pf-file').click(); return; }
		var rm = e.target.closest('.ae-oq-pf-rm');
		if (rm) {
			var box = rm.closest('.ae-oq-pf'), list = pfList(box), it = list[+rm.getAttribute('data-i')];
			if (!it) return;
			if (it.xhr) it.xhr.abort();
			if (it.token) post('ae_oq_proof_unstage', {token: it.token}).catch(function(){});
			try { URL.revokeObjectURL(it.url); } catch (err) {}
			list.splice(list.indexOf(it), 1); pfDraw(box);
		}
	});
	/* "Upload and email" / "Upload only" / "Email message only": upload only = the proof page only (address box greys out);
	   message only = no files, just the typed message emailed. The button's label follows the choice. */
	function pfMode(box){ var m = box.querySelector('.ae-oq-pf-mode:checked'); return m ? m.value : 'email'; }
	function pfMailOn(box){ return pfMode(box) !== 'only'; }
	/* The white highlight behind the chosen option is one piece that slides to the new choice (instead of jumping). */
	function pfPill(modes){
		var pill = modes.querySelector('.ae-oq-pf-pill');
		if (!pill) {
			pill = document.createElement('span'); pill.className = 'ae-oq-pf-pill'; pill.setAttribute('aria-hidden', 'true');
			modes.insertBefore(pill, modes.firstChild);
			if (window.ResizeObserver) new ResizeObserver(function(){ place(false); }).observe(modes); // the options can wrap when the window is narrow
		}
		function place(animate){
			var c = modes.querySelector('.ae-oq-pf-mode:checked'), l = c && c.closest('label');
			if (!l || !l.offsetWidth) return;
			if (!animate) pill.classList.remove('is-anim');
			pill.style.width = l.offsetWidth + 'px'; pill.style.height = l.offsetHeight + 'px';
			pill.style.transform = 'translate(' + l.offsetLeft + 'px,' + l.offsetTop + 'px)';
			pill.style.opacity = '1';
			if (!animate) { void pill.offsetWidth; pill.classList.add('is-anim'); }
		}
		modes._aePlace = place;
		place(false);
	}
	document.addEventListener('change', function(e){
		if (!e.target.classList || !e.target.classList.contains('ae-oq-pf-mode')) return;
		var box = e.target.closest('.ae-oq-pf'), mode = pfMode(box), to = box.querySelector('.ae-oq-pf-to'), b = box.querySelector('.ae-oq-pf-send');
		var modesEl = e.target.closest('.ae-oq-pf-modes');
		if (modesEl) { if (!modesEl._aePlace) pfPill(modesEl); modesEl._aePlace(true); }
		if (to) to.disabled = mode === 'only';
		var msgEl = box.querySelector('.ae-oq-pf-msg'); if (msgEl) msgEl.disabled = mode === 'only'; // upload only: no message goes anywhere
		box.classList.toggle('is-nomail', mode === 'only');
		box.classList.toggle('is-msgonly', mode === 'msg');
		if (b) {
			if (!b.getAttribute('data-label')) b.setAttribute('data-label', b.textContent);
			var l = b.getAttribute('data-label');
			b.textContent = mode === 'msg' ? 'Send message' : mode === 'only' ? l.replace('Send', 'Upload') : l;
		}
		if (mode === 'msg') { var m = box.querySelector('.ae-oq-pf-msg'); if (m) m.focus(); }
	});
	/* Show the "separate / one email" choice once more than one address is typed. */
	document.addEventListener('input', function(e){
		if (!e.target.classList || !e.target.classList.contains('ae-oq-pf-to')) return;
		var row = e.target.closest('.ae-oq-pf').querySelector('.ae-oq-pf-howrow');
		if (row) row.hidden = e.target.value.trim().split(/[\s,;]+/).filter(Boolean).length < 2;
	});
	document.addEventListener('click', function(e){
		var cp = e.target.closest('.ae-oq-pf-copy');
		if (cp) {
			var inp = cp.closest('.ae-oq-pf').querySelector('.ae-oq-pf-url'); inp.select();
			var ok = function(){ toast('Proof link copied.'); };
			var fb = function(){ try { document.execCommand('copy'); ok(); } catch (err) {} };
			if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(inp.value).then(ok, fb); else fb();
			return;
		}
		var b = e.target.closest('.ae-oq-pf-send, .ae-oq-pf-resend');
		if (!b) return;
		var box = b.closest('.ae-oq-pf'), oid = box.getAttribute('data-order'), resend = b.classList.contains('ae-oq-pf-resend');
		var msgOnly = !resend && pfMode(box) === 'msg';
		if (msgOnly && !box.querySelector('.ae-oq-pf-msg').value.trim()) { toast('Type a message first.'); box.querySelector('.ae-oq-pf-msg').focus(); return; }
		if (!resend && !msgOnly && !pfList(box).length) { toast('Choose a proof file first.'); return; }
		if (!resend && !msgOnly && pfList(box).some(function(it){ return it.state === 'err'; })) { toast('A file did not upload. Remove it (\u00d7) and add it again.'); return; }
		if (!resend && !msgOnly && pfList(box).some(function(it){ return it.state === 'up'; })) {
			// Still uploading: wait for the files, then carry on by itself.
			if (!b.getAttribute('data-wait')) {
				var lbl0 = b.textContent; b.setAttribute('data-wait', '1'); b.disabled = true; b.classList.add('is-pending'); b.textContent = 'Finishing upload\u2026';
				var tm = setInterval(function(){
					if (!document.body.contains(b)) { clearInterval(tm); return; }
					if (pfList(box).some(function(it){ return it.state === 'up'; })) return;
					clearInterval(tm); b.removeAttribute('data-wait'); b.disabled = false; b.classList.remove('is-pending'); b.textContent = lbl0; b.click();
				}, 300);
			}
			return;
		}
		if (box.getAttribute('data-unclaimed') === '1' && !b.getAttribute('data-go')) {
			unclaimedAsk(function(){ b.setAttribute('data-go', '1'); b.click(); b.removeAttribute('data-go'); }, msgOnly);
			return;
		}
		var fd = new FormData(); fd.append('nonce', CFG.nonce); fd.append('order_id', oid);
		var toEl = box.querySelector('.ae-oq-pf-to'), to = toEl ? toEl.value.trim() : '';
		var howEl = box.querySelector('.ae-oq-pf-how:checked'); fd.append('how', howEl ? howEl.value : 'together');
		if (resend) { fd.append('action', 'ae_oq_proof_resend'); fd.append('to', to); }
		else if (msgOnly) { fd.append('action', 'ae_oq_proof_message'); fd.append('to', to); fd.append('message', box.querySelector('.ae-oq-pf-msg').value); }
		else {
			var fl = pfList(box).slice(), tot = 0;
			if (!fl.length) { toast('Choose a proof file first.'); return; }
			if (fl.length > 10) { toast('Please choose 10 files or fewer.'); return; }
			fl.forEach(function(it){ tot += it.file.size; });
			if (tot > 100 * 1024 * 1024) { toast('Those files add up to more than 100 MB.'); return; }
			fd.append('action', 'ae_oq_proof_upload');
			fl.forEach(function(it){ fd.append('staged[]', it.token); }); // already on the server
			var msgIn = box.querySelector('.ae-oq-pf-msg'); fd.append('message', msgIn && !msgIn.disabled ? msgIn.value : '');
			var mailOn = pfMailOn(box);
			fd.append('send', mailOn ? '1' : ''); fd.append('to', to);
		}
		var label = b.textContent; b.disabled = true; b.classList.add('is-pending'); var noMail = !resend && !pfMailOn(box);
		b.textContent = resend || msgOnly ? 'Sending\u2026' : (noMail ? 'Saving\u2026' : 'Saving and sending\u2026');
		function reset(){ b.disabled = false; b.classList.remove('is-pending'); b.textContent = label; }
		fetch(CFG.ajax, {method: 'POST', credentials: 'same-origin', body: fd}).then(function(r){ return r.json(); }).then(function(res){
			var msg = (res && res.data && res.data.message) || (res && res.success ? 'Done.' : 'Something went wrong.');
			toast(msg);
			if (res && res.success) {
				// Green "\u2713 Sent" on the button for a moment, then reload the preview with a green confirmation at the top of the proof box.
				b.classList.remove('is-pending'); b.classList.add('is-done'); b.textContent = '\u2713 ' + (resend ? 'Sent' : msgOnly ? 'Message sent' : (noMail ? 'Uploaded' : 'Uploaded and sent'));
				pfDone[oid] = msg;
				if (typeof refresh === 'function') refresh(true);
				setTimeout(function(){ if (document.body.contains(b)) openPreview(+oid); }, 1200);
			}
			else reset();
		}).catch(function(){ toast('Could not reach the server. Try again.'); reset(); });
	});

	/* ---- Undo for status changes ----
	   A status change's emails wait 30 seconds on the server. Meanwhile a red Undo button sits at the bottom right of the
	   screen with a countdown. Undo = the status goes back and nothing is emailed. When the time is up (or the page is
	   left), the page tells the site to send the emails. */
	var holds = [], holdBox = null, holdTimer = null;
	function holdUI(){
		if (!holdBox) { holdBox = document.createElement('div'); holdBox.id = 'ae-oq-undo'; holdBox.className = 'ae-oq-undo'; document.body.appendChild(holdBox); }
		return holdBox;
	}
	function holdRemove(h){
		holds = holds.filter(function(x){ return x !== h; });
		if (h.el) { h.el.classList.add('is-leaving'); setTimeout(function(){ h.el.remove(); }, 220); }
		if (!holds.length && holdTimer) { clearInterval(holdTimer); holdTimer = null; }
	}
	function holdRelease(h){
		holdRemove(h);
		post('ae_oq_status_release', {token: h.token}).catch(function(){}); // if this fails, the site sends them itself within a minute
	}
	function holdTick(){
		var now = Date.now();
		holds.slice().forEach(function(h){
			var left = Math.max(0, Math.ceil((h.end - now) / 1000));
			if (h.secsEl) h.secsEl.textContent = left;
			if (now >= h.end && !h.busy) holdRelease(h);
		});
	}
	function holdAdd(d){
		if (!d || !d.token) return;
		var h = {token: d.token, end: Date.now() + (d.secs || 30) * 1000, id: d.id};
		var el = document.createElement('div'); el.className = 'ae-oq-undo-item';
		el.innerHTML = '<div class="ae-oq-undo-text"><strong></strong><span>Email sends in <b class="ae-oq-undo-secs"></b>s</span></div>'
			+ '<button type="button" class="ae-oq-undo-btn">\u21B6 Undo</button><div class="ae-oq-undo-bar"></div>';
		el.querySelector('strong').textContent = 'Order #' + d.num + ' \u2192 ' + d.label;
		el.querySelector('.ae-oq-undo-bar').style.animationDuration = (d.secs || 30) + 's';
		h.el = el; h.secsEl = el.querySelector('.ae-oq-undo-secs'); h.secsEl.textContent = d.secs || 30;
		var btn = el.querySelector('.ae-oq-undo-btn');
		btn.title = 'Put it back to ' + (d.from || 'the previous status') + ' and send no email';
		btn.addEventListener('click', function(){
			if (h.busy || Date.now() >= h.end) return;
			h.busy = true; btn.disabled = true; btn.innerHTML = '<span class="ae-oq-spin"></span> Undoing\u2026';
			post('ae_oq_status_undo', {token: h.token}).then(function(res){
				holdRemove(h);
				toast((res && res.data && res.data.message) || (res && res.success ? 'Undone.' : 'Could not undo.'));
				if (res && res.data && res.data.rows && typeof render === 'function') render(res.data); else if (typeof refresh === 'function') refresh(true);
				if (document.getElementById('ae-oq-preview') && h.id) openPreview(+h.id);
			}).catch(function(){ h.busy = false; btn.disabled = false; btn.textContent = '\u21B6 Undo'; toast('Could not reach the server. Try again.'); });
		});
		holdUI().appendChild(el);
		holds.push(h);
		if (!holdTimer) holdTimer = setInterval(holdTick, 250);
	}
	// Leaving the page: send whatever is still waiting right away (Undo isn't possible after leaving).
	window.addEventListener('pagehide', function(){
		holds.forEach(function(h){
			try { var f = new FormData(); f.append('action', 'ae_oq_status_release'); f.append('nonce', CFG.nonce); f.append('token', h.token); navigator.sendBeacon(CFG.ajax, f); } catch (e) {}
		});
		holds = [];
	});

	return { openPreview: openPreview, staleCheck: staleCheck, hold: holdAdd };
};
