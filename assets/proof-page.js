/* A&E Trophy customer proof page: Approve and Request changes buttons, and (staff only) deleting a version.
 * Reads data-ajax, data-key and data-proof from #ae-pf-root. Every answer comes back as JSON; on success the page reloads
 * so the status, the notes and the available buttons always match what the server has recorded. */
(function () {
	'use strict';
	var root = document.getElementById('ae-pf-root');
	if (!root) return;
	var AJAX = root.getAttribute('data-ajax'), KEY = root.getAttribute('data-key'), PROOF = root.getAttribute('data-proof');

	/* Staff: "Viewed N times" opens the list of view times. */
	var vbtn = document.querySelector('.ae-pf-vbtn');
	if (vbtn) {
		var vlist = vbtn.parentNode.querySelector('.ae-pf-vlist');
		var vset = function (open) { vlist.hidden = !open; vbtn.setAttribute('aria-expanded', open ? 'true' : 'false'); };
		vbtn.addEventListener('click', function () { vset(vlist.hidden); });
		document.addEventListener('mousedown', function (e) { if (!vlist.hidden && !vbtn.parentNode.contains(e.target)) vset(false); });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !vlist.hidden) vset(false); });
	}

	/* Counts this visit (customers only; the server skips staff and quick refreshes). */
	if (root.getAttribute('data-count') === '1' && PROOF !== '0') {
		try {
			var vd = new FormData(); vd.append('action', 'ae_oq_proof_view'); vd.append('key', KEY); vd.append('proof', PROOF);
			if (!(navigator.sendBeacon && navigator.sendBeacon(AJAX, vd))) fetch(AJAX, { method: 'POST', body: vd, credentials: 'omit', keepalive: true }).catch(function () {});
		} catch (err) {}
	}
	var busy = false;

	function val(id) { var el = document.getElementById(id); return el ? (el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value.trim()) : ''; }
	function show(id, text, good) { var el = document.getElementById(id); if (!el) return; el.textContent = text; el.className = 'ae-pf-msg ' + (good ? 'is-ok' : 'is-bad'); el.hidden = !text; }

	/* After approving or requesting changes: reload at the top of the page, where the new status banner is
	 * (browsers otherwise put you back where you were scrolled). */
	function toTopReload() {
		try { if ('scrollRestoration' in history) history.scrollRestoration = 'manual'; } catch (err) {}
		window.scrollTo(0, 0);
		location.reload();
	}

	function send(act, msgId, btn) {
		if (busy) return;
		var text = val('ae-pf-text'), name = val('ae-pf-name');
		if (act === 'approve') {
			if (name.length < 2) { show(msgId, 'Please enter your name to approve.', false); return; }
			if (window.AEPF && window.AEPF.pending().length) { show(msgId, 'You marked spots on the proof that need changes. Please press Request changes, or remove those spots before approving.', false); return; }
		}
		var pins = (act === 'changes' && window.AEPF) ? window.AEPF.pending() : [];
		if (act === 'changes' && text.length < 3 && !pins.length) {
			show(msgId, 'Please describe the changes you would like, or mark a spot on the proof.', false); return;
		}
		busy = true; btn.disabled = true; show(msgId, 'Sending…', true);
		var fd = new FormData();
		fd.append('action', 'ae_oq_proof_act'); fd.append('key', KEY); fd.append('proof', PROOF); fd.append('do', act);
		fd.append('name', name); fd.append('text', text); fd.append('website', val('ae-pf-hp'));
		if (pins.length) fd.append('pins', JSON.stringify(pins));
		fetch(AJAX, { method: 'POST', body: fd, credentials: 'omit' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success) { if (window.AEPF) window.AEPF.done(); show(msgId, (res.data && res.data.message) || 'Thank you.', true); setTimeout(toTopReload, 900); return; }
				show(msgId, (res && res.data && res.data.message) || 'Something went wrong. Please try again, or call us.', false);
				busy = false; btn.disabled = false;
			})
			.catch(function () { show(msgId, 'We could not reach the server. Please check your connection and try again.', false); busy = false; btn.disabled = false; });
	}

	/* Staff only (signed in as A&E staff): the red × next to a version deletes it, after a confirmation window. */
	var DELN = root.getAttribute('data-delnonce');
	function askDelete(btn) {
		var v = btn.getAttribute('data-v'), ov = document.createElement('div');
		ov.className = 'ae-pf-modal';
		ov.innerHTML = '<div class="ae-pf-modal-box" role="dialog" aria-modal="true"><button type="button" class="ae-pf-modal-x" aria-label="Close" data-no>&times;</button><h2></h2><p></p><p class="ae-pf-msg" hidden></p>'
			+ '<div class="ae-pf-modal-btns"><button type="button" class="ae-pf-btn is-ghost" data-no>Cancel</button><button type="button" class="ae-pf-btn is-del" data-yes>Delete version</button></div></div>';
		ov.querySelector('h2').textContent = 'Delete version ' + v + '?';
		ov.querySelector('p').textContent = 'Version ' + v + ' and its notes will be removed from this proof page, and its files moved to the Google Drive trash. '
			+ 'The other versions will be renumbered in order. This cannot be undone here.';
		document.body.appendChild(ov);
		var yes = ov.querySelector('[data-yes]'), msg = ov.querySelector('.ae-pf-msg');
		function close() { ov.remove(); document.removeEventListener('keydown', onKey); }
		function onKey(e) { if (e.key === 'Escape' && !yes.disabled) close(); }
		document.addEventListener('keydown', onKey);
		ov.querySelectorAll('[data-no]').forEach(function (b) { b.addEventListener('click', function () { if (!yes.disabled) close(); }); });
		ov.querySelector('.ae-pf-btn[data-no]').focus();
		yes.addEventListener('click', function () {
			yes.disabled = true; yes.textContent = 'Deleting…';
			var fd = new FormData();
			fd.append('action', 'ae_oq_proof_delete'); fd.append('nonce', DELN); fd.append('key', KEY); fd.append('proof', btn.getAttribute('data-id'));
			fetch(AJAX, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					msg.hidden = false;
					if (res && res.success) { msg.className = 'ae-pf-msg is-ok'; msg.textContent = res.data.message; setTimeout(function () { location.href = location.pathname; }, 700); return; }
					msg.className = 'ae-pf-msg is-bad'; msg.textContent = (res && res.data && res.data.message) || 'That did not work.';
					yes.disabled = false; yes.textContent = 'Delete version';
				})
				.catch(function () { msg.hidden = false; msg.className = 'ae-pf-msg is-bad'; msg.textContent = 'Could not reach the server. Try again.'; yes.disabled = false; yes.textContent = 'Delete version'; });
		});
	}

	/* Staff only: add a note to the version being viewed. */
	function addNote(btn) {
		var ta = document.getElementById('ae-pf-staffnote'), text = ta ? ta.value.trim() : '';
		if (!text) { show('ae-pf-msg-note', 'Type a note first.', false); if (ta) ta.focus(); return; }
		btn.disabled = true; show('ae-pf-msg-note', 'Saving\u2026', true);
		var fd = new FormData();
		fd.append('action', 'ae_oq_proof_note_add'); fd.append('nonce', DELN); fd.append('key', KEY); fd.append('proof', PROOF); fd.append('text', text);
		fetch(AJAX, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success) { show('ae-pf-msg-note', 'Note added.', true); setTimeout(function () { location.reload(); }, 500); return; }
				show('ae-pf-msg-note', (res && res.data && res.data.message) || 'That did not work.', false); btn.disabled = false;
			})
			.catch(function () { show('ae-pf-msg-note', 'Could not reach the server. Try again.', false); btn.disabled = false; });
	}

	/* Staff only: the red \u00d7 on a note deletes it, after "Are you sure?". */
	function askNoteDelete(btn) {
		var li = btn.closest('li'), txt = li ? li.querySelector('.ae-pf-txt') : null, ov = document.createElement('div');
		ov.className = 'ae-pf-modal';
		ov.innerHTML = '<div class="ae-pf-modal-box" role="dialog" aria-modal="true"><button type="button" class="ae-pf-modal-x" aria-label="Close" data-no>&times;</button><h2>Delete this note?</h2><p></p><blockquote class="ae-pf-quote"></blockquote><p class="ae-pf-msg" hidden></p>'
			+ '<div class="ae-pf-modal-btns"><button type="button" class="ae-pf-btn is-ghost" data-no>Cancel</button><button type="button" class="ae-pf-btn is-del" data-yes>Delete note</button></div></div>';
		ov.querySelector('p').textContent = 'The note will be removed from this proof page for everyone, including the customer. This cannot be undone.';
		var q = ov.querySelector('.ae-pf-quote'), t = txt ? txt.textContent.trim() : '';
		if (t) q.textContent = t.length > 200 ? t.slice(0, 200) + '\u2026' : t; else q.remove();
		document.body.appendChild(ov);
		var yes = ov.querySelector('[data-yes]'), msg = ov.querySelector('.ae-pf-msg');
		function close() { ov.remove(); document.removeEventListener('keydown', onKey); }
		function onKey(e) { if (e.key === 'Escape' && !yes.disabled) close(); }
		document.addEventListener('keydown', onKey);
		ov.querySelectorAll('[data-no]').forEach(function (b) { b.addEventListener('click', function () { if (!yes.disabled) close(); }); });
		ov.addEventListener('click', function (e) { if (e.target === ov && !yes.disabled) close(); });
		ov.querySelector('.ae-pf-btn[data-no]').focus();
		yes.addEventListener('click', function () {
			yes.disabled = true; yes.textContent = 'Deleting\u2026';
			var fd = new FormData();
			fd.append('action', 'ae_oq_proof_note_del'); fd.append('nonce', DELN); fd.append('key', KEY); fd.append('note', btn.getAttribute('data-note'));
			fetch(AJAX, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					msg.hidden = false;
					if (res && res.success) { msg.className = 'ae-pf-msg is-ok'; msg.textContent = res.data.message; setTimeout(function () { location.reload(); }, 500); return; }
					msg.className = 'ae-pf-msg is-bad'; msg.textContent = (res && res.data && res.data.message) || 'That did not work.';
					yes.disabled = false; yes.textContent = 'Delete note';
				})
				.catch(function () { msg.hidden = false; msg.className = 'ae-pf-msg is-bad'; msg.textContent = 'Could not reach the server. Try again.'; yes.disabled = false; yes.textContent = 'Delete note'; });
		});
	}

	root.addEventListener('click', function (e) {
		var nd = e.target.closest('.ae-pf-ndel');
		if (nd && DELN) { e.preventDefault(); askNoteDelete(nd); return; }
		if (e.target.closest('#ae-pf-addnote-btn') && DELN) { e.preventDefault(); addNote(e.target.closest('#ae-pf-addnote-btn')); return; }
		var d = e.target.closest('.ae-pf-del');
		if (d && DELN) { e.preventDefault(); askDelete(d); return; }
		var b = e.target.closest('[data-act]');
		if (!b) return;
		e.preventDefault();
		send(b.getAttribute('data-act'), b.getAttribute('data-msg'), b);
	});
})();
