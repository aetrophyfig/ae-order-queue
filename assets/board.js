/* A&E Trophy: the Orders board (Production and Admin views). Loaded by AE_Order_Queue::page() after the board's
 * markup, with its settings in window.AEOQ_BOARD. The order preview comes from assets/preview.js. */
(function(){
	var CFG = window.AEOQ_BOARD; // set by AE_Order_Queue::page()
	var filter = 'all';
	try { filter = localStorage.getItem('aeOqFilter') || 'all'; } catch(e) {}
	if (filter.indexOf('person:') !== 0) filter = 'all';

	var tbody   = document.getElementById('ae-oq-rows');
	var per     = Math.max(5, parseInt(CFG.per, 10) || 25); // orders per page (this person's own number)
	var summary = document.querySelector('.ae-oq-summary');
	var legend  = document.querySelector('.ae-oq-legend');
	var updated = document.querySelector('.ae-oq-updated span');
	var toastEl = document.getElementById('ae-oq-toast');
	var busy = false, toastTimer, pop = null;

	var downInPop = false;
	document.addEventListener('mousedown', function(e){ downInPop = !!(pop && pop.contains(e.target)); }, true);

	function closePop(){ if (pop) { pop.remove(); pop = null; } }

	function placePop(btn){
		// The board refreshes every few seconds and rebuilds its rows, so the button that opened this
		// window may have been replaced by the time its contents arrive. Measuring a removed button gives
		// 0,0 (top-left of the page), so find the same button in the fresh rows, or leave the window where it is.
		if (!btn || !btn.isConnected) {
			var sel = btn && btn.dataset && btn.dataset.id
				? '[data-id="' + btn.dataset.id + '"]' + (btn.dataset.kind ? '[data-kind="' + btn.dataset.kind + '"]' : '') + '.' + (btn.className.split(' ')[0] || '')
				: null;
			btn = sel ? tbody.querySelector(sel) : null;
			if (!btn) return;
		}
		var r = btn.getBoundingClientRect();
		if (!r.width && !r.height) return; // hidden (e.g. filtered out) \u2014 don't move the window
		var left = r.left + window.scrollX, top = r.bottom + window.scrollY + 6;
		var maxLeft = window.scrollX + document.documentElement.clientWidth - pop.offsetWidth - 12;
		pop.style.left = Math.max(8, Math.min(left, maxLeft)) + 'px';
		pop.style.top = top + 'px';
	}

	function openDue(btn){
		closePop();
		var id = btn.dataset.id;
		pop = document.createElement('div');
		pop.className = 'ae-oq-duepop';
		pop.dataset.for = 'due' + id;
		pop.innerHTML = '<h4></h4><input type="date" class="ae-oq-due-input">'
			+ '<div class="ae-oq-due-btns"><button type="button" class="button button-primary ae-oq-due-save">Save</button></div>';
		pop.querySelector('h4').textContent = 'Due date \u2014 Order #' + btn.dataset.num;
		var inp = pop.querySelector('.ae-oq-due-input');
		inp.value = btn.dataset.iso || '';
		document.body.appendChild(pop);
		placePop(btn);
		inp.focus();
		var saveBtn = pop.querySelector('.ae-oq-due-save');
		function send(val){
			if (busy) return;
			busy = true; saveBtn.disabled = true;
			saveBtn.classList.add('is-pending'); saveBtn.textContent = 'Saving\u2026';
			post('ae_oq_set_due', {order_id: id, date: val}).then(function(res){
				busy = false;
				if (res && res.success) {
					saveBtn.classList.remove('is-pending'); saveBtn.classList.add('is-done'); saveBtn.textContent = '\u2713 Saved';
					setTimeout(function(){
						closePop(); render(res.data);
						var nb = tbody.querySelector('.ae-oq-duebtn[data-id="' + id + '"]');
						if (nb) nb.classList.add('ae-oq-flash-g');
						toast(res.data.message);
					}, 600);
				} else {
					closePop(); toast((res && res.data && res.data.message) || 'Could not save the date.');
					if (res && res.data && res.data.rows) render(res.data);
				}
			}).catch(function(){ busy = false; closePop(); toast('Could not reach the server. Try again.'); });
		}
		saveBtn.addEventListener('click', function(){ if (!inp.value) { toast('Pick a date first.'); return; } send(inp.value); });
		inp.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); saveBtn.click(); } });
	}

	// "Add a private note" box at the bottom of the Log window.
	// Pencil at the bottom-left of the Info window: edit the "Customer provided note" right there.
	function addInfoEditor(win, body, id, provided){
		if (win.querySelector('.ae-oq-infoedit')) return;
		var bar = document.createElement('div');
		bar.className = 'ae-oq-infoedit';
		win.appendChild(bar);
		function showPencil(){
			bar.innerHTML = '<button type="button" class="ae-oq-notesbtn ae-oq-info-pencil" title="Edit the customer provided note"><span class="dashicons dashicons-edit"></span></button>';
			bar.querySelector('button').addEventListener('click', showEditor);
		}
		function showEditor(){
			bar.innerHTML = '<label>Customer provided note</label><textarea rows="4"></textarea>'
				+ '<div class="ae-oq-infoedit-btns"><button type="button" class="button ae-oq-ie-cancel">Cancel</button>'
				+ '<button type="button" class="button button-primary ae-oq-ie-save">Save</button></div>';
			var ta = bar.querySelector('textarea'), save = bar.querySelector('.ae-oq-ie-save'), cancel = bar.querySelector('.ae-oq-ie-cancel');
			ta.value = provided; ta.focus();
			cancel.addEventListener('click', showPencil);
			save.addEventListener('click', function(){
				save.disabled = true; cancel.disabled = true; save.classList.add('is-pending'); save.textContent = 'Saving\u2026';
				post('ae_oq_set_customer_note', {order_id: id, note: ta.value}).then(function(res){
					if (res && res.success) {
						provided = res.data.provided || '';
						body.innerHTML = res.data.html;
						save.classList.remove('is-pending'); save.classList.add('is-done'); save.textContent = '\u2713 Saved';
						setTimeout(showPencil, 900);
					} else {
						save.disabled = false; cancel.disabled = false; save.classList.remove('is-pending'); save.textContent = 'Save';
						toast((res && res.data && res.data.message) || 'Could not save the note.');
					}
				}).catch(function(){ save.disabled = false; cancel.disabled = false; save.classList.remove('is-pending'); save.textContent = 'Save'; toast('Could not reach the server. Try again.'); });
			});
		}
		showPencil();
	}

	function addNoteForm(win, body, id){
		if (win.querySelector('.ae-oq-addnote')) return;
		var f = document.createElement('div');
		f.className = 'ae-oq-addnote';
		f.innerHTML = '<textarea rows="2" placeholder="Add a private note\u2026"></textarea>'
			+ '<button type="button" class="button button-primary">Add note</button>';
		win.appendChild(f);
		var ta = f.querySelector('textarea'), b = f.querySelector('button');
		function submit(){
			var text = ta.value.trim();
			if (!text) { ta.focus(); return; }
			b.disabled = true; b.classList.add('is-pending'); b.textContent = 'Saving\u2026';
			post('ae_oq_add_note', {order_id: id, note: text}).then(function(res){
				b.disabled = false; b.classList.remove('is-pending');
				if (res && res.success) {
					body.innerHTML = res.data.html; body.scrollTop = 0; ta.value = '';
					b.classList.add('is-done'); b.textContent = '\u2713 Added';
					setTimeout(function(){ b.classList.remove('is-done'); b.textContent = 'Add note'; }, 1500);
				} else {
					b.textContent = 'Add note';
					toast((res && res.data && res.data.message) || 'Could not add the note.');
				}
			}).catch(function(){ b.disabled = false; b.classList.remove('is-pending'); b.textContent = 'Add note'; toast('Could not reach the server. Try again.'); });
		}
		b.addEventListener('click', submit);
		// Ctrl/Cmd+Enter adds the note; plain Enter makes a new line.
		ta.addEventListener('keydown', function(e){ if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); submit(); } });
	}

	function openNotes(btn){
		closePop();
		var id = btn.dataset.id;
		pop = document.createElement('div');
		pop.className = 'ae-oq-notes';
		var kind = btn.dataset.kind || 'internal';
		pop.dataset.for = kind + id;
		var h = document.createElement('h4'); h.textContent = (kind === 'customer' ? 'Customer notes' : 'Private notes log') + ' \u2014 Order #' + btn.dataset.num; pop.appendChild(h);
		var x = document.createElement('button');
		x.type = 'button'; x.className = 'ae-oq-notes-x'; x.title = 'Close'; x.setAttribute('aria-label', 'Close'); x.innerHTML = '&times;';
		x.addEventListener('mousedown', function(e){ e.stopPropagation(); }); // don't start a drag
		x.addEventListener('click', function(e){ e.stopPropagation(); closePop(); });
		pop.appendChild(x);
		var body = document.createElement('div'); body.className = 'ae-oq-pop-empty'; body.textContent = 'Loading\u2026'; pop.appendChild(body);
		var movable = true; // the Log and Info (\u24d8) windows can be moved and resized
		// Neither window remembers its size or position: each opens at the normal size next to its button.
		try { localStorage.removeItem('aeOqInfoSize'); localStorage.removeItem('aeOqLogSize'); } catch(e) {}
		var moved = false;
		if (movable) {
			pop.classList.add('is-movable');
			h.title = 'Drag to move \u00b7 drag the bottom-right corner to resize';
		}
		document.body.appendChild(pop);
		placePop(btn);
		var mine = pop;
		if (movable) {
			var drag = null;
			h.addEventListener('mousedown', function(e){
				if (e.button !== 0) return;
				var r = mine.getBoundingClientRect();
				drag = {dx: e.pageX - (r.left + window.scrollX), dy: e.pageY - (r.top + window.scrollY)};
				document.body.classList.add('ae-oq-dragging');
				e.preventDefault();
			});
			var onMove = function(e){
				if (!drag || pop !== mine) return;
				moved = true;
				var maxX = window.scrollX + document.documentElement.clientWidth - 40;
				mine.style.left = Math.max(window.scrollX, Math.min(e.pageX - drag.dx, maxX)) + 'px';
				mine.style.top  = Math.max(window.scrollY, e.pageY - drag.dy) + 'px';
			};
			var onUp = function(){
				if (drag) { drag = null; document.body.classList.remove('ae-oq-dragging'); }
				if (pop !== mine) { document.removeEventListener('mousemove', onMove); document.removeEventListener('mouseup', onUp); }
			};
			document.addEventListener('mousemove', onMove);
			document.addEventListener('mouseup', onUp);
		}
		post('ae_oq_notes', {order_id: id, kind: kind}).then(function(res){
			if (pop !== mine) return;
			if (res && res.success) {
				body.className = movable ? 'ae-oq-notes-body' : ''; body.innerHTML = res.data.html;
				if (kind === 'internal') addNoteForm(mine, body, id);
				if (kind === 'customer') addInfoEditor(mine, body, id, res.data.provided || '');
			}
			else { body.textContent = (res && res.data && res.data.message) || 'Could not load notes.'; }
			if (!moved) placePop(btn);
		}).catch(function(){ if (pop === mine) body.textContent = 'Could not reach the server.'; });
	}

	function openPop(btn){
		closePop();
		var id = btn.dataset.id, cur = btn.dataset.status, opts = (CFG.next[cur] || []);
		pop = document.createElement('div');
		pop.className = 'ae-oq-pop ae-oq-statuspop';
		var h = document.createElement('h4'); h.className = 'ae-oq-pv-pophead';
		var ht = document.createElement('span'); ht.textContent = 'Change status to'; h.appendChild(ht);
		if (btn.dataset.ship) { var sh = document.createElement('span'); sh.className = 'ae-oq-pv-ship'; sh.textContent = btn.dataset.ship; sh.title = 'Shipping method on this order'; h.appendChild(sh); }
		pop.appendChild(h);
		if (!opts.length) {
			var p = document.createElement('div'); p.className = 'ae-oq-pop-empty'; p.textContent = 'No next statuses set up for this status.'; pop.appendChild(p);
		}
		opts.forEach(function(o){
			var b = document.createElement('button');
			b.type = 'button'; b.textContent = o[1];
			var col = CFG.colors && CFG.colors[o[0]];
			if (col) { b.style.background = col[0]; b.style.borderColor = col[0]; b.style.color = col[1]; b.classList.add('has-color'); }
			b.addEventListener('click', function(){ changeStatus(id, o[0], o[1], b); });
			pop.appendChild(b);
		});
		document.body.appendChild(pop);
		var r = btn.getBoundingClientRect();
		var left = r.left + window.scrollX, top = r.bottom + window.scrollY + 6;
		var maxLeft = window.scrollX + document.documentElement.clientWidth - pop.offsetWidth - 12;
		pop.style.left = Math.max(8, Math.min(left, maxLeft)) + 'px';
		pop.style.top = top + 'px';
	}

	/* Creator column: pick who created the order, then confirm before it is saved. */
	function openCreator(btn){
		closePop();
		var id = btn.dataset.id, cur = parseInt(btn.dataset.cur, 10) || 0;
		pop = document.createElement('div');
		pop.className = 'ae-oq-pop ae-oq-creatorpop'; pop.dataset.for = 'creator' + id;
		var h = document.createElement('h4'); h.textContent = 'Change creator to'; pop.appendChild(h);
		var list = (CFG.staff || []).concat([[0, 'Nobody (clear)', '<span class="ae-oq-muted">\u2014</span>']]);
		list.forEach(function(u){
			var b = document.createElement('button'); b.type = 'button';
			b.innerHTML = u[2] + ' ';
			b.appendChild(document.createTextNode(u[1] + (u[0] === cur ? ' (current)' : '')));
			if (u[0] === cur) { b.disabled = true; b.classList.add('is-current'); }
			b.addEventListener('click', function(){ closePop(); confirmCreator(btn, u[0], u[1]); });
			pop.appendChild(b);
		});
		document.body.appendChild(pop);
		var r = btn.getBoundingClientRect();
		var left = r.left + window.scrollX, top = r.bottom + window.scrollY + 6;
		var maxLeft = window.scrollX + document.documentElement.clientWidth - pop.offsetWidth - 12;
		pop.style.left = Math.max(8, Math.min(left, maxLeft)) + 'px';
		pop.style.top = top + 'px';
	}
	function confirmCreator(btn, uid, name){
		var id = btn.dataset.id, to = uid ? name : 'nobody';
		dialog({
			title: 'Change order creator?',
			message: 'Order #' + btn.dataset.num + ' will show ' + to + ' as its creator instead of ' + btn.dataset.curname + '.',
			note: 'This is noted on the order and in the History.',
			okLabel: 'Change creator', workingLabel: 'Saving\u2026', doneLabel: 'Saved',
			work: function(){
				busy = true;
				return post('ae_oq_creator', {order_id: id, user: uid}).then(function(res){
					busy = false;
					if (res && res.data && res.data.message) toast(res.data.message);
					if (res && res.data && res.data.rows) render(res.data); else refresh(true);
					return res;
				}).catch(function(){ busy = false; toast('Could not reach the server. Try again.'); refresh(true); });
			}
		});
	}

	function changeStatus(id, slug, label, b){
		if (busy) return;
		busy = true;
		pop.querySelectorAll('button').forEach(function(x){ x.disabled = true; if (x !== b) x.classList.add('is-dim'); });
		// Immediate feedback while the server saves the change.
		b.style.cssText = ''; b.classList.add('is-pending');
		b.innerHTML = '<span class="ae-oq-spin"></span>';
		b.appendChild(document.createTextNode('Saving \u2014 ' + label));
		post('ae_oq_status', {order_id: id, status: slug}).then(function(res){
			busy = false;
			if (res && res.success) {
				b.classList.remove('is-pending'); b.classList.add('is-done'); b.textContent = '\u2713 ' + label;
				setTimeout(function(){
					closePop();
					render(res.data);
					maybeResetSearch();
					var nb = tbody.querySelector('tr[data-order="' + id + '"] .ae-oq-status');
					if (nb) { nb.classList.add('ae-oq-flash'); }
					toast(res.data.message);
					if (res.data.hold && AEPV && AEPV.hold) AEPV.hold(res.data.hold); // Undo button, 30 s
				}, 650);
			} else {
				closePop();
				toast((res && res.data && res.data.message) || 'Could not change the status.');
				if (res && res.data && res.data.rows) render(res.data);
			}
		}).catch(function(){ busy = false; closePop(); toast('Could not reach the server. Try again.'); });
	}

	document.addEventListener('click', function(e){
		if (downInPop) { downInPop = false; return; } // a drag/resize that ended outside the window
		// The Log and Info windows stay open until their \u00d7 (or Esc) is used.
		if (pop && pop.classList.contains('ae-oq-notes')) return;
		if (pop && !pop.contains(e.target) && !e.target.closest('.ae-oq-status') && !e.target.closest('.ae-oq-creatorbtn') && !e.target.closest('.ae-oq-notesbtn') && !e.target.closest('.ae-oq-duebtn')) closePop();
	});
	document.addEventListener('keydown', function(e){ if (e.key === 'Escape') closePop(); });
	// Phones fire "resize" while scrolling (the browser toolbar shows/hides), so only close pop-ups when the width really changes (e.g. rotating the phone).
	var lastWidth = window.innerWidth;
	window.addEventListener('resize', function(){ if (window.innerWidth !== lastWidth) { lastWidth = window.innerWidth; closePop(); } });

	function toast(msg){
		toastEl.textContent = msg; toastEl.hidden = false;
		clearTimeout(toastTimer); toastTimer = setTimeout(function(){ toastEl.hidden = true; }, 3500);
	}

	var search  = document.getElementById('ae-oq-search');
	var nomatch = document.getElementById('ae-oq-nomatch');

	function applyFilter(){
		// The name filter only exists in Production (the names are hidden in Admin), so Admin always shows every row.
		var person = (view.mode !== 'admin' && filter.indexOf('person:') === 0) ? parseInt(filter.slice(7), 10) : 0;
		var allClaimed = view.mode !== 'admin' && filter === 'claimed';
		if (person && !legend.querySelector('.ae-oq-person[data-person="' + person + '"]')) { person = 0; if (view.mode !== 'admin') filter = 'all'; }
		if (allClaimed && !legend.querySelector('.ae-oq-person-all')) { allClaimed = false; filter = 'all'; }
		legend.querySelectorAll('.ae-oq-person').forEach(function(b){
			b.classList.toggle('is-active', b.dataset.person === 'all' ? allClaimed : parseInt(b.dataset.person, 10) === person);
		});
		var clr = legend.querySelector('.ae-oq-legend-clear'); if (clr) clr.hidden = !(person || allClaimed);
		var words = view.mode === 'admin' ? [] : search.value.toLowerCase().trim().split(/\s+/).filter(Boolean);
		var rows = tbody.querySelectorAll('tr.ae-oq-row'), shown = 0;
		rows.forEach(function(tr){
			var c = parseInt(tr.dataset.claimer, 10) || 0, show = true;
			if (person) show = c === person;
			else if (allClaimed) show = c > 0;
			if (show && words.length) {
				var text = tr.textContent.toLowerCase();
				show = words.every(function(w){ return text.indexOf(w) !== -1; });
			}
			tr.classList.toggle('ae-oq-hide', !show);
			if (show) shown++;
		});
		nomatch.hidden = !(rows.length && !shown);
		// Production: pages of `per` rows, in the order shown (Admin pages on the server).
		if (view.mode !== 'admin') {
			var sigF = filter + '|' + words.join(' ');
			if (sigF !== lastFilterSig) { lastFilterSig = sigF; view.ppg = 1; } // a new filter or search starts on page 1
			ppages = Math.max(1, Math.ceil(shown / per));
			view.ppg = Math.max(1, Math.min(ppages, view.ppg));
			var from = (view.ppg - 1) * per, to = view.ppg * per, i = 0;
			rows.forEach(function(tr){
				if (tr.classList.contains('ae-oq-hide')) return;
				if (i < from || i >= to) tr.classList.add('ae-oq-hide');
				i++;
			});
			showPager(shown, view.ppg, ppages);
		}
		placeWeekLine();
	}
	function showPager(total, pg, n){
		document.querySelectorAll('.ae-oq-pager').forEach(function(p){
			p.querySelector('.ae-oq-pager-total').textContent = (total || 0).toLocaleString() + (total === 1 ? ' item' : ' items');
			var inp = p.querySelector('.ae-oq-pager-input');
			if (document.activeElement !== inp) inp.value = pg; // don't overwrite a number being typed
			p.querySelector('.ae-oq-pager-of').textContent = 'of ' + n.toLocaleString();
		});
	}

	/* Phone cards: "Expand" slides open the extra details; cards stay open across board refreshes. */
	var mOpen = {};
	function mApply(tr, open){
		tr.classList.toggle('is-mopen', open);
		var b = tr.querySelector('.ae-oq-mexpbtn');
		if (b) { b.textContent = open ? 'Collapse' : 'Expand'; b.setAttribute('aria-expanded', open ? 'true' : 'false'); }
	}
	tbody.addEventListener('click', function(e){
		var b = e.target.closest('.ae-oq-mexpbtn');
		if (!b) return;
		var tr = b.closest('tr'), id = b.getAttribute('data-id'), open = !tr.classList.contains('is-mopen');
		if (open) mOpen[id] = 1; else delete mOpen[id];
		mApply(tr, open);
	});
	function render(d){
		if (d.mode && d.mode !== view.mode) return; // stale response from the other view
		if (d.rows != null) tbody.innerHTML = d.rows;
		summary.innerHTML = d.summary;
		Object.keys(mOpen).forEach(function(id){
			var b = tbody.querySelector('.ae-oq-mexpbtn[data-id="' + id + '"]');
			if (b) mApply(b.closest('tr'), true); else delete mOpen[id];
		});
		legend.innerHTML = d.legend; updated.textContent = d.time;
		if (d.today) CFG.today = d.today;
		if (d.mode === 'admin') {
			tabsEl.innerHTML = d.tabs || '';
			view.pg = d.page || 1; pages = d.pages || 1;
			showPager(d.total || 0, view.pg, pages);
			restoreChecks();
			// In the Trash tab the only bulk action is Restore; elsewhere Restore is hidden.
			var bsel = document.getElementById('ae-oq-bulk-action'), inTrash = view.st === 'trash';
			Array.prototype.forEach.call(bsel.options, function(o){
				if (!o.value) return;
				var trashOnly = o.value === '__restore' || o.value === '__delete';
				var show = inTrash ? trashOnly : !trashOnly;
				o.hidden = !show; o.disabled = !show;
			});
			if (bsel.selectedOptions[0] && bsel.selectedOptions[0].disabled) bsel.value = '';
			var et = document.getElementById('ae-oq-empty-trash');
			et.hidden = !(inTrash && d.total > 0);
			et.dataset.total = d.total || 0;
		}
		applySort();
		applyFilter();
	}

	/* ---------- Admin view: tabs, paging, checkboxes, bulk actions ---------- */
	var view = {mode: CFG.mode, st: 'all', pg: 1, q: '', tx: 0, ppg: 1};
	var pages = 1, ppages = 1, checked = {}, lastFilterSig = null;
	var root = document.querySelector('.wrap.ae-oq');
	var tabsEl = document.querySelector('.ae-oq-tabs');
	var checkAll = document.getElementById('ae-oq-checkall');

	function clearChecks(){ checked = {}; if (checkAll) checkAll.checked = false; }
	function restoreChecks(){
		var boxes = tbody.querySelectorAll('.ae-oq-check'), all = boxes.length > 0;
		boxes.forEach(function(b){ b.checked = !!checked[b.value]; if (!b.checked) all = false; });
		if (checkAll) checkAll.checked = all;
	}
	tbody.addEventListener('change', function(e){
		if (!e.target.classList.contains('ae-oq-check')) return;
		if (e.target.checked) checked[e.target.value] = true; else delete checked[e.target.value];
		restoreChecks();
	});
	if (checkAll) checkAll.addEventListener('change', function(){
		tbody.querySelectorAll('tr.ae-oq-row:not(.ae-oq-hide) .ae-oq-check').forEach(function(b){
			b.checked = checkAll.checked;
			if (b.checked) checked[b.value] = true; else delete checked[b.value];
		});
	});

	// Paging from the bottom selector jumps back up to the top of the list.
	function toTopIfBottom(el){
		if (el.closest('.ae-oq-tablenav-bottom')) {
			var t = document.querySelector('.ae-oq-tablenav');
			if (!t || !t.offsetParent) t = document.querySelector('.ae-oq-table'); // Production has no top bar: go to the list itself
			if (t) t.scrollIntoView({behavior: 'smooth', block: 'start'});
		}
	}

	function curPages(){ return view.mode === 'admin' ? pages : ppages; }
	function go(pg){
		pg = Math.max(1, Math.min(curPages(), pg || 1));
		if (view.mode !== 'admin') { // Production: every order is already on the page
			if (pg === view.ppg) return;
			view.ppg = pg; applyFilter(); return;
		}
		if (pg === view.pg) return;
		view.pg = pg; clearChecks(); refresh(true);
	}
	document.querySelectorAll('.ae-oq-pager [data-go]').forEach(function(b){
		b.addEventListener('click', function(){
			var g = b.dataset.go;
			var cur = view.mode === 'admin' ? view.pg : view.ppg;
			go(g === 'first' ? 1 : g === 'last' ? curPages() : g === 'prev' ? cur - 1 : cur + 1);
			toTopIfBottom(b);
		});
	});
	document.querySelectorAll('.ae-oq-pager').forEach(function(pg){
		var inp = pg.querySelector('.ae-oq-pager-input');
		function goTyped(){
			var n = parseInt(String(inp.value).replace(/[^0-9]/g, ''), 10);
			if (!n) { inp.value = view.mode === 'admin' ? view.pg : view.ppg; return; }
			go(n);
			inp.value = Math.max(1, Math.min(curPages(), n));
			inp.blur();
			toTopIfBottom(inp);
		}
		inp.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); goTyped(); } });
		inp.addEventListener('input', function(){ inp.value = inp.value.replace(/[^0-9]/g, ''); });
	});

	/* "Show … per page" (bottom left): how many orders on each page, in both views; remembered for this person. */
	var perInp = document.getElementById('ae-oq-per');
	if (perInp) {
		var setPer = function(){
			var n = parseInt(perInp.value, 10);
			if (!n) { perInp.value = per; return; }
			n = Math.max(5, Math.min(500, n)); perInp.value = n;
			if (n === per) return;
			per = n; view.pg = 1; view.ppg = 1; clearChecks();
			if (view.mode === 'admin') refresh(true);
			else { applyFilter(); post('ae_oq_refresh', {ver: boardVer}).catch(function(){}); } // saves the number for next time
		};
		perInp.addEventListener('change', setPer);
		perInp.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); setPer(); perInp.blur(); } });
	}

	if (tabsEl) tabsEl.addEventListener('click', function(e){
		var t = e.target.closest('a[data-tx]');
		if (t) { // "Tax exempt" switch: filters inside the status that's showing
			e.preventDefault();
			view.tx = view.tx ? 0 : 1; t.classList.toggle('current', !!view.tx); t.setAttribute('aria-pressed', view.tx ? 'true' : 'false');
			view.pg = 1; clearChecks(); refresh(true); return;
		}
		var a = e.target.closest('a[data-st]'); if (!a) return;
		e.preventDefault();
		tabsEl.querySelectorAll('a[data-st]').forEach(function(x){ x.classList.toggle('current', x === a); });
		view.st = a.dataset.st; view.pg = 1; clearChecks(); refresh(true);
	});

	document.getElementById('ae-oq-empty-trash').addEventListener('click', function(){
		var btn = this, n = parseInt(btn.dataset.total, 10) || 0;
		dialog({
			title: 'Empty the Trash?', danger: true,
			message: 'Permanently delete all ' + n.toLocaleString() + ' order' + (n === 1 ? '' : 's') + ' in the Trash?',
			note: 'This cannot be undone.',
			okLabel: 'Empty Trash', workingLabel: 'Emptying\u2026', doneLabel: 'Emptied',
			work: function(){
				busy = true;
				return post('ae_oq_bulk', {status: '__empty', ids: ''}).then(function(res){
					busy = false;
					if (res && res.data && res.data.message) toast(res.data.message);
					clearChecks();
					if (res && res.data && res.data.rows) render(res.data); else refresh(true);
					return res;
				}).catch(function(){ busy = false; toast('Could not reach the server. Try again.'); refresh(true); });
			}
		});
	});

	document.getElementById('ae-oq-bulk-apply').addEventListener('click', function(){
		var sel = document.getElementById('ae-oq-bulk-action');
		var ids = Object.keys(checked);
		if (!sel.value) { toast('Choose a bulk action first.'); return; }
		if (!ids.length) { toast('Check at least one order first.'); return; }
		if (sel.value === '__print_invoice') {
			// A real form submit in a new tab (made by this click), so browsers don't block it and no pop-up is needed.
			var f = document.createElement('form');
			f.method = 'POST'; f.action = CFG.ajax; f.target = '_blank'; f.style.display = 'none';
			[['action', 'ae_oq_print_invoices'], ['nonce', CFG.nonce], ['ids', ids.join(',')]].forEach(function(kv){
				var i = document.createElement('input'); i.type = 'hidden'; i.name = kv[0]; i.value = kv[1]; f.appendChild(i);
			});
			document.body.appendChild(f); f.submit();
			setTimeout(function(){ f.remove(); }, 1000);
			return;
		}
		var label = sel.options[sel.selectedIndex].text;
		var n = ids.length + ' order' + (ids.length === 1 ? '' : 's');
		var v = sel.value, cfg =
			v === '__trash'   ? {title: 'Move ' + n + ' to the Trash?', message: 'They\u2019ll be taken off the board.', note: 'You can restore them from the Trash tab.', okLabel: 'Move to Trash', doneLabel: 'Moved', danger: true}
			: v === '__restore' ? {title: 'Restore ' + n + '?', message: 'They\u2019ll go back to the status they had before.', okLabel: 'Restore orders', doneLabel: 'Restored'}
			: v === '__delete'  ? {title: 'Permanently delete ' + n + '?', message: 'This cannot be undone.', okLabel: 'Delete orders', doneLabel: 'Deleted', danger: true}
			: {title: 'Change the status of ' + n + '?', message: 'They\u2019ll be set to \u201c' + label + '\u201d.', okLabel: 'Change status', doneLabel: 'Changed'};
		cfg.work = function(){
			busy = true;
			return post('ae_oq_bulk', {ids: ids.join(','), status: v}).then(function(res){
				busy = false;
				if (res && res.data && res.data.message) toast(res.data.message);
				if (res && res.success) { clearChecks(); sel.value = ''; }
				if (res && res.data && res.data.rows) render(res.data); else refresh(true);
				return res;
			}).catch(function(){ busy = false; toast('Could not reach the server. Try again.'); refresh(true); });
		};
		dialog(cfg);
	});

	document.querySelectorAll('.ae-oq-mode button').forEach(function(b){
		b.addEventListener('click', function(){
			var m = b.dataset.mode;
			if (m === view.mode) return;
			view.mode = m; view.st = 'all'; view.tx = 0; view.pg = 1; view.q = m === 'admin' ? search.value.trim() : ''; document.getElementById('ae-oq-search-clear').hidden = search.value === ''; document.getElementById('ae-oq-search-spin').hidden = true;
			clearChecks(); filter = 'all';
			root.classList.toggle('mode-admin', m === 'admin');
			root.classList.toggle('mode-production', m !== 'admin');
			document.querySelectorAll('.ae-oq-mode button').forEach(function(x){ x.classList.toggle('is-on', x.dataset.mode === m); });
			tbody.innerHTML = '<tr class="ae-oq-empty"><td colspan="16">Loading\u2026</td></tr>';
			loadSort();
			var mySeq = ++reqSeq;
			post('ae_oq_mode', {set_mode: m}).then(function(res){ if (mySeq === reqSeq && res && res.success) { render(res.data); maybeResetSearch(); } });
		});
	});

	// Column sorting (Order / Due). Default = due date, soonest first.
	// Production defaults to due date (soonest first); Admin defaults to order number, newest first.
	var sortKey = 'due', sortDir = 'asc';
	// The sort is never remembered: every time the page loads or you switch between Production and
	// Admin, Production goes back to Due (soonest first) and Admin to Order # (newest first).
	try { localStorage.removeItem('aeOqSort'); localStorage.removeItem('aeOqSortAdmin'); } catch(e) {} // old saved sorts
	function loadSort(){
		if (view.mode === 'admin') { sortKey = 'order'; sortDir = 'desc'; }
		else { sortKey = 'due'; sortDir = 'asc'; }
	}

	/* Red "end of this week" line: sits after the last order due on or before this Friday
	   (on Saturday/Sunday it marks next Friday). Shown when sorted by Due, soonest first. */
	var DAY = 86400;
	function placeWeekLine(){
		var old = tbody.querySelector('tr.ae-oq-weekline'); if (old) old.remove();
		if (sortKey !== 'due' || sortDir !== 'asc' || !CFG.today) return;
		var dow = new Date(CFG.today * 1000).getUTCDay();          // 0 Sun ... 6 Sat
		var friday = CFG.today + ((5 - dow + 7) % 7) * DAY;         // this (or next) Friday
		var rows = tbody.querySelectorAll('tr.ae-oq-row:not(.ae-oq-hide)');
		var before = 0, at = null;
		for (var i = 0; i < rows.length; i++) {
			var d = rows[i].dataset.due ? parseInt(rows[i].dataset.due, 10) : null;
			if (d !== null && d <= friday) { before++; continue; }
			at = rows[i]; break;
		}
		if (!before || !at) return; // nothing due this week, or everything is
		var tr = document.createElement('tr');
		tr.className = 'ae-oq-weekline';
		var td = document.createElement('td'); td.colSpan = 20;
		var lbl = document.createElement('span');
		var fd = new Date(friday * 1000);
		lbl.textContent = 'End of week \u2014 ' + fd.toLocaleDateString(undefined, {weekday: 'long', month: 'long', day: 'numeric', timeZone: 'UTC'});
		td.appendChild(lbl); tr.appendChild(td);
		tbody.insertBefore(tr, at);
	}

	function applySort(){
		document.querySelectorAll('.ae-oq-sortable').forEach(function(th){
			var on = th.dataset.sort === sortKey;
			th.classList.toggle('is-sorted', on);
			th.querySelector('.ae-oq-sortind').textContent = on ? (sortDir === 'asc' ? '\u25B2' : '\u25BC') : '\u2195';
		});
		var rows = Array.prototype.slice.call(tbody.querySelectorAll('tr.ae-oq-row'));
		if (!rows.length || !sortKey) return;
		var mul = sortDir === 'asc' ? 1 : -1;
		rows.forEach(function(r, i){ r._i = i; });
		rows.sort(function(a, b){
			if (sortKey === 'order') {
				return ((parseInt(a.dataset.order, 10) || 0) - (parseInt(b.dataset.order, 10) || 0)) * mul;
			}
			var da = a.dataset.due ? parseInt(a.dataset.due, 10) : null;
			var db = b.dataset.due ? parseInt(b.dataset.due, 10) : null;
			if (da === null && db === null) return a._i - b._i;
			if (da === null) return 1;   // no due date always at the bottom
			if (db === null) return -1;
			return (da - db) * mul || (a._i - b._i);
		});
		rows.forEach(function(r){ tbody.appendChild(r); });
		if (view.mode !== 'admin') applyFilter(); else placeWeekLine(); // Production pages follow the new order
	}

	document.querySelectorAll('.ae-oq-sortable').forEach(function(th){
		th.addEventListener('click', function(){
			if (sortKey === th.dataset.sort) { sortDir = sortDir === 'asc' ? 'desc' : 'asc'; }
			else { sortKey = th.dataset.sort; sortDir = th.dataset.sort === 'order' ? 'desc' : 'asc'; }
			applySort();
			// Admin view sorts on the server across all pages.
			if (view.mode === 'admin') { view.pg = 1; clearChecks(); refresh(true); }
		});
	});

	function post(action, extra){
		var base = {action: action, nonce: CFG.nonce, mode: view.mode, st: view.st, pg: view.pg, q: view.mode === 'admin' ? view.q : '',
			sk: sortKey || 'order', sd: sortDir || 'desc', tx: view.mode === 'admin' && view.tx ? 1 : 0, pp: per};
		var body = new URLSearchParams(Object.assign(base, extra || {}));
		return fetch(CFG.ajax, {method:'POST', credentials:'same-origin', body: body})
			.then(function(r){
				// 400/403 = security token expired or logged out (WordPress answers "-1"/"0").
				if (r.status === 400 || r.status === 403) { sessionExpired(); throw new Error('expired'); }
				return r.json();
			});
	}

	var expired = false;
	function sessionExpired(){
		if (expired) return;
		expired = true;
		var bar = document.createElement('div');
		bar.className = 'ae-oq-expired';
		bar.innerHTML = '<span class="dashicons dashicons-warning"></span> <strong>This page has stopped updating</strong> \u2014 your login session expired. <button type="button" class="button button-primary">Reload page</button>';
		bar.querySelector('button').addEventListener('click', function(){ location.reload(); });
		document.querySelector('.wrap.ae-oq').insertBefore(bar, document.querySelector('.wrap.ae-oq').firstChild);
	}

	var reqSeq = 0;
	var boardVer = ''; // key of the last full board drawn; the server answers 'unchanged' while it still matches
	function refresh(force){
		// Keep refreshing while a Log/Info window is open (it lives outside the list); pause for the small editing pop-ups.
		var editing = pop && !pop.classList.contains('ae-oq-notes');
		if (expired || (!force && (busy || editing || document.hidden))) return;
		var mySeq = ++reqSeq;
		return post('ae_oq_refresh', {ver: boardVer}).then(function(res){ if (mySeq !== reqSeq || !res || !res.success) return; staleCheck(res.data.pv); if (res.data.unchanged) { updated.textContent = res.data.time; return; } boardVer = res.data.ver; render(res.data); }).catch(function(){});
	}

	var refreshBtn = document.querySelector('.ae-oq-refreshbtn');
	if (refreshBtn) refreshBtn.addEventListener('click', function(e){
		e.preventDefault();
		if (expired) { location.reload(); return; }
		if (refreshBtn.classList.contains('is-busy')) return;
		refreshBtn.classList.add('is-busy');
		// Refresh also clears the search box and any worker-name filter.
		clearTimeout(searchTimer); searchToken++; spin(false);
		search.value = ''; syncClear();
		if (view.q !== '') { view.q = ''; view.pg = 1; clearChecks(); }
		if (filter !== 'all') setFilter('all'); else applyFilter();
		var started = Date.now();
		Promise.resolve(refresh(true)).then(function(){
			setTimeout(function(){ refreshBtn.classList.remove('is-busy'); }, Math.max(0, 500 - (Date.now() - started)));
		});
	});

	tbody.addEventListener('click', function(e){
		var pb = e.target.closest('.ae-oq-printbtn');
		if (pb) {
			var mk = pb.parentNode.querySelector('.ae-oq-printed');
			if (mk) { mk.classList.remove('is-no'); mk.classList.add('is-yes'); mk.textContent = '\u2713'; mk.title = 'Invoice printed'; }
			return; // let the link open the print window
		}
		var db = e.target.closest('.ae-oq-duebtn');
		if (db) {
			if (pop && pop.dataset.for === 'due' + db.dataset.id) { closePop(); return; }
			openDue(db); return;
		}
		var mb = e.target.closest('.ae-oq-mailbtn');
		if (mb) { sendEmail(mb); return; }
		var prf = e.target.closest('.ae-oq-proofbtn');
		if (prf) {
			var ptr = prf.closest('tr'), cur = ptr.classList.contains('is-proof-sent') ? 'sent' : (ptr.classList.contains('is-proof-approved') ? 'approved' : '');
			var nxt = cur === prf.dataset.state ? '' : prf.dataset.state;
			ptr.classList.remove('is-proof-sent', 'is-proof-approved'); if (nxt) ptr.classList.add('is-proof-' + nxt); // instant feedback
			ptr.querySelectorAll('.ae-oq-proofbtn').forEach(function(x){ x.classList.toggle('on', x.dataset.state === nxt); });
			post('ae_oq_proof', {order_id: prf.dataset.id, state: prf.dataset.state}).then(function(res){
				if (res && res.data && res.data.rows) render(res.data);
				if (res && res.data && res.data.message) toast(res.data.message);
			}).catch(function(){ toast('Could not reach the server. Try again.'); refresh(true); });
			return;
		}
		var eye = e.target.closest('.ae-oq-eye');
		if (eye) { openPreview(eye.dataset.id); return; }
		var npv = e.target.closest('.ae-oq-numpv');
		if (npv) {
			if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) return; // let the browser open the link in a new tab
			e.preventDefault(); openPreview(npv.dataset.id); return;
		}
		var nb = e.target.closest('.ae-oq-notesbtn');
		if (nb) {
			if (pop && pop.dataset.for === (nb.dataset.kind || 'internal') + nb.dataset.id) { closePop(); return; }
			openNotes(nb); return;
		}
		var cb = e.target.closest('.ae-oq-creatorbtn');
		if (cb) {
			if (pop && pop.dataset.for === 'creator' + cb.dataset.id) { closePop(); return; }
			openCreator(cb); return;
		}
		var sb = e.target.closest('.ae-oq-status');
		if (sb) {
			if (pop && pop.dataset.for === sb.dataset.id) { closePop(); return; }
			openPop(sb); pop.dataset.for = sb.dataset.id; return;
		}
		var btn = e.target.closest('.ae-oq-act'); if (!btn) return;
		var act = btn.dataset.act, id = btn.dataset.id, who = btn.dataset.who;
		var action = act === 'release' ? 'ae_oq_release' : 'ae_oq_claim', extra = {order_id: id};
		if (act === 'takeover') extra.force = 1;
		function run(){
			busy = true; var tr = btn.closest('tr'); if (tr) tr.classList.add('ae-oq-busy');
			return post(action, extra).then(function(res){
				busy = false;
				if (res && res.data && res.data.message) toast(res.data.message);
				if (res && res.data && res.data.rows) render(res.data); else refresh();
				return res;
			}).catch(function(){ busy = false; toast('Could not reach the server. Try again.'); refresh(); });
		}
		if (act === 'takeover') {
			dialog({ title: 'Take over this order?', message: who + ' is working on this order. It will be claimed by you instead.',
				okLabel: 'Take over order', doneLabel: 'Yours', work: run, after: showReminder });
			return;
		}
		if (act === 'release') {
			dialog({ title: 'Release this order?',
				message: who ? who + '\u2019s claim will be removed and the order will be unclaimed.' : 'Your claim will be removed and the order will be unclaimed.',
				okLabel: 'Release order', doneLabel: 'Released', work: run });
			return;
		}
		run().then(function(res){ if (res && res.success) showReminder(); });
	});

	var AEPV = window.AEOQPreview({CFG: CFG, toast: toast, post: post, refresh: refresh, closePop: closePop, render: render, showReminder: showReminder}); // assets/preview.js
	var openPreview = AEPV.openPreview, staleCheck = AEPV.staleCheck;
	/* One look and behaviour for every confirmation on the board:
	   title + \u00d7 in the corner, message, optional note, then Cancel and the action button (a verb + noun) on the right, action last.
	   Esc or \u00d7 cancels (clicking outside does not). If the action talks to the server, its button
	   shows "Working\u2026" (yellow) and then "\u2713 Done" (green) before the window closes. */
	function dialog(o){
		if (document.getElementById('ae-oq-modal')) return;
		var ov = document.createElement('div');
		ov.id = 'ae-oq-modal'; ov.className = 'ae-oq-modal';
		ov.innerHTML = '<div class="ae-oq-modal-box ae-oq-dlg" role="dialog" aria-modal="true">'
			+ '<button type="button" class="ae-oq-notes-x ae-oq-dlg-x" aria-label="Close">&times;</button>'
			+ '<h4></h4><p class="ae-oq-dlg-msg"></p><div class="ae-oq-dlg-choices" hidden></div><div class="ae-oq-dlg-field" hidden><label></label><input type="text"><small hidden></small></div><p class="ae-oq-dlg-note" hidden></p>'
			+ '<div class="ae-oq-modal-btns">'
			+ (o.cancelLabel === null ? '' : '<button type="button" class="button button-large ae-oq-dlg-cancel"></button>')
			+ '<button type="button" class="button button-primary button-large ae-oq-dlg-ok"></button>'
			+ '</div></div>';
		ov.querySelector('h4').textContent = o.title || 'Please confirm';
		ov.querySelector('.ae-oq-dlg-msg').textContent = o.message || '';
		if (o.note) { var nt = ov.querySelector('.ae-oq-dlg-note'); nt.textContent = o.note; nt.hidden = false; }
		var fwrap = ov.querySelector('.ae-oq-dlg-field'), finput = fwrap.querySelector('input');
		if (o.field) {
			fwrap.hidden = false;
			fwrap.querySelector('label').textContent = o.field.label || '';
			finput.type = o.field.type || 'text';
			finput.value = o.field.value || '';
			if (o.field.hint) { var fh = fwrap.querySelector('small'); fh.textContent = o.field.hint; fh.hidden = false; }
			finput.addEventListener('input', function(){ fwrap.classList.remove('is-bad'); });
			finput.addEventListener('keydown', function(e){ if (e.key === 'Enter') { e.preventDefault(); ok.click(); } });
		}
		if (o.choices && o.choices.length) {
			var ch = ov.querySelector('.ae-oq-dlg-choices'); ch.hidden = false;
			o.choices.forEach(function(c, i){
				var l = document.createElement('label');
				var r = document.createElement('input'); r.type = 'radio'; r.name = 'ae-oq-dlg-choice'; r.value = c.value;
				if (c.checked || (i === 0 && !o.choices.some(function(x){ return x.checked; }))) r.checked = true;
				l.appendChild(r); l.appendChild(document.createTextNode(' ' + c.label));
				if (c.hint) { var h = document.createElement('span'); h.textContent = ' ' + c.hint; l.appendChild(h); }
				ch.appendChild(l);
			});
		}
		var ok = ov.querySelector('.ae-oq-dlg-ok'), cancel = ov.querySelector('.ae-oq-dlg-cancel');
		ok.textContent = o.okLabel || 'OK';
		if (o.danger) ok.classList.add('ae-oq-danger');
		if (cancel) cancel.textContent = o.cancelLabel || 'Cancel';
		document.body.appendChild(ov);
		var working = false;
		function close(){ if (working) return; ov.remove(); document.removeEventListener('keydown', onKey, true); }
		function onKey(e){ if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } }
		document.addEventListener('keydown', onKey, true);
		ov.querySelector('.ae-oq-dlg-x').addEventListener('click', close);
		if (cancel) cancel.addEventListener('click', close);
		ok.addEventListener('click', function(){
			if (working) return;
			var fval = o.field ? finput.value.trim() : null;
			if (o.field && o.field.validate && !o.field.validate(fval)) { fwrap.classList.add('is-bad'); finput.focus(); return; }
			if (!o.work) { close(); if (o.onOk) o.onOk(); return; }
			working = true; ok.disabled = true; if (cancel) cancel.disabled = true;
			ok.classList.remove('ae-oq-danger'); ok.classList.add('is-pending');
			ok.innerHTML = '<span class="ae-oq-spin"></span>'; ok.appendChild(document.createTextNode(o.workingLabel || 'Working\u2026'));
			var finish = function(success){
				if (success) {
					ok.classList.remove('is-pending'); ok.classList.add('is-done'); ok.textContent = '\u2713 ' + (o.doneLabel || 'Done');
					setTimeout(function(){ working = false; close(); if (o.after) o.after(); }, 700);
				} else { working = false; close(); }
			};
			var picked = ov.querySelector('input[name="ae-oq-dlg-choice"]:checked');
			Promise.resolve(o.work(picked ? picked.value : null, fval)).then(function(res){ finish(!!(res && res.success)); }, function(){ finish(false); });
		});
		(o.focus === 'ok' || !cancel ? ok : cancel).focus();
	}

	function sendEmail(mb){
		var id = mb.dataset.id;
		dialog({
			title: 'Send an email?',
			message: 'Which email do you want to send for Order #' + mb.dataset.num + '?',
			choices: [
				{value: 'invoice', label: 'Invoice', hint: '(order details and totals)', checked: true},
				{value: 'status', label: '\u201c' + mb.dataset.status + '\u201d status email'}
			],
			field: {
				label: 'Send to',
				type: 'text',
				value: mb.dataset.email || '',
				hint: 'Change it to send this one email somewhere else. Separate several addresses with commas. Nothing is saved to the order.',
				validate: function(v){
					var list = v.split(',').map(function(x){ return x.trim(); }).filter(Boolean);
					return list.length > 0 && list.every(function(x){ return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(x); });
				}
			},
			okLabel: 'Send', workingLabel: 'Sending\u2026', doneLabel: 'Sent',
			work: function(kind, to){
				return post('ae_oq_send_email', {order_id: id, kind: kind || 'invoice', to: to || ''}).then(function(res){
					toast((res && res.data && res.data.message) || 'The email could not be sent.');
					if (res && res.success) {
						var live = tbody.querySelector('.ae-oq-mailbtn[data-id="' + id + '"]');
						if (live) { live.classList.remove('ae-oq-flash-g'); void live.offsetWidth; live.classList.add('ae-oq-flash-g'); }
					}
					return res;
				}).catch(function(){ toast('Could not reach the server. Try again.'); });
			}
		});
	}

	function showReminder(){
		if (!CFG.remind) return;
		dialog({ title: 'Before you start', message: CFG.remind, okLabel: 'Got it', cancelLabel: null, focus: 'ok' });
	}

	function setFilter(f){
		filter = f;
		try { localStorage.setItem('aeOqFilter', filter); } catch(e) {}
		applyFilter();
	}

	legend.addEventListener('click', function(e){
		if (e.target.closest('.ae-oq-legend-clear')) { e.preventDefault(); setFilter('all'); return; }
		var b = e.target.closest('.ae-oq-person'); if (!b) return;
		var f = b.dataset.person === 'all' ? 'claimed' : 'person:' + b.dataset.person;
		setFilter(filter === f ? 'all' : f);
	});

	var searchTimer, searchToken = 0;
	var searchSpin = document.getElementById('ae-oq-search-spin');
	function spin(on){ searchSpin.hidden = !on; }
	function onSearch(){
		if (view.mode !== 'admin') { spin(false); applyFilter(); return; } // Production filters instantly
		clearTimeout(searchTimer);
		var token = ++searchToken;
		spin(search.value.trim() !== view.q); // spinning from the first keystroke until results arrive
		searchTimer = setTimeout(function(){
			var q = search.value.trim();
			if (q === view.q) { spin(false); return; }
			view.q = q; view.pg = 1; clearChecks();
			var p = refresh(true);
			var done = function(){ if (token === searchToken) spin(false); };
			if (p) p.then(done, done); else done();
		}, 450);
	}
	// Production only: if a status change moves the searched-for order out of the queue and nothing
	// is left on screen, clear the search after ~10 seconds so the full queue comes back.
	var resetTimer;
	function maybeResetSearch(){
		clearTimeout(resetTimer);
		if (view.mode === 'admin') return;
		var q = search.value;
		if (!q.trim() || nomatch.hidden) return;
		resetTimer = setTimeout(function(){
			if (view.mode === 'admin' || search.value !== q || nomatch.hidden) return; // they typed something, or rows came back
			search.value = ''; syncClear(); onSearch();
		}, 10000);
	}
	var searchClear = document.getElementById('ae-oq-search-clear');
	function syncClear(){ searchClear.hidden = search.value === ''; }
	search.addEventListener('input', function(){ syncClear(); onSearch(); });
	search.addEventListener('keydown', function(e){ if (e.key === 'Escape') { search.value = ''; syncClear(); onSearch(); } });
	searchClear.addEventListener('click', function(){ search.value = ''; syncClear(); onSearch(); search.focus(); });


	document.addEventListener('visibilitychange', function(){ if (!document.hidden) refresh(); });
	/* Staying up to date. Every few seconds the board reads a tiny "changed?" file (almost no work for the server)
	   and only asks WordPress for new data when that file changed, plus a full refresh every 2 minutes so the
	   "since" times and due-date colours stay current. If the file can't be read (3 tries), it falls back to
	   asking WordPress on the Settings interval, as before. */
	(function(){
		var sig = CFG.sig || {}, sigNow = sig.now || '', fails = 0, lastFull = Date.now(), FULL = 120000, timer;
		function old(){ clearInterval(timer); setInterval(function(){ refresh(false); }, CFG.refresh); }
		if (!sig.url || !window.fetch) { old(); return; }
		timer = setInterval(function(){
			if (document.hidden || expired) return;
			fetch(sig.url + '?t=' + Date.now(), {cache: 'no-store', credentials: 'omit'})
				.then(function(r){ if (!r.ok) throw new Error('signal'); return r.text(); })
				.then(function(t){
					fails = 0;
					var due = t !== sigNow || Date.now() - lastFull >= FULL;
					if (!due) { updated.textContent = new Date().toLocaleTimeString([], {hour: 'numeric', minute: '2-digit', second: '2-digit'}).toLowerCase(); return; } // checked just now, nothing new
					if (refresh(false)) { sigNow = t; lastFull = Date.now(); } // skipped while busy or editing: try again next tick
				})
				.catch(function(){ if (++fails >= 3) old(); });
		}, Math.min(CFG.refresh, 10000));
	})();
	loadSort();
	boardVer = CFG.ver || '';
	// The rows are already on the page: just apply the saved filter, sort and (Admin) paging - no second load.
	if (view.mode === 'admin' && CFG.init) render(CFG.init); else { applySort(); applyFilter(); }
	root.classList.remove('is-booting');
	/* Opened from an email's "Open Order #\u2026" button (\u2026&preview=123): show that order's preview straight away,
	   then drop the parameter so a reload doesn't open it again. */
	(function(){
		var m = /[?&]preview=(\d+)/.exec(location.search);
		if (!m) return;
		openPreview(+m[1]);
		if (history.replaceState) history.replaceState(null, '', location.href.replace(/([?&])preview=\d+(&?)/, function(all, a, b){ return b ? a : ''; }));
	})();
})();
