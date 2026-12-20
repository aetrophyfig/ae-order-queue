/* A&E Trophy proof viewer. Draws a PDF (with the bundled PDF.js) or an image inside #ae-pf-viewer.
 * Reads data-type ("pdf" | "image"), data-src (the proof file URL) and data-lib (folder holding pdfjs) from the element.
 *
 * Opens on "Whole page" (the whole page fits in the viewer). 100% = the page fills the width of the viewer ("Fit width"). Ways to zoom:
 *   - Ctrl (or Cmd) + mouse wheel, or a trackpad pinch, zooms around the cursor (a plain wheel still scrolls)
 *   - two-finger pinch on a phone / tablet, around the fingers
 *   - double-click (double-tap on a phone): zoom in on that spot; again to go back to Whole page
 *   - the - / + buttons, the % label (to Fit width), Whole page, Fit width, Full screen
 *   - keys: + and - zoom, 0 = Whole page, Esc leaves full screen
 * When zoomed in, click and drag moves the proof around. Zooming resizes the pages instantly (a little soft) and a
 * moment later redraws them sharp, starting with the page on screen. Plain script; PDF.js is loaded with import(). */
(function () {
	'use strict';
	var box = document.getElementById('ae-pf-viewer');
	if (!box) return;
	var type = box.getAttribute('data-type'), src = box.getAttribute('data-src');
	var lib = new URL(box.getAttribute('data-lib') || '', document.baseURI).href;
	var card = document.getElementById('ae-pf-viewcard') || box;
	var frame = box.querySelector('.ae-pf-frame'), pages = box.querySelector('.ae-pf-pages'), note = box.querySelector('.ae-pf-note');
	function $(id) { return document.getElementById(id); }
	var zin = $('ae-pf-zin'), zout = $('ae-pf-zout'), zlbl = $('ae-pf-zlbl'), bw = $('ae-pf-fitw'), bp = $('ae-pf-fitp'), bf = $('ae-pf-full');
	var MIN = 0.2, MAX = 5, GAP = 10, MAXPIX = 16000000; // GAP = space under each page; MAXPIX keeps phones from running out of memory
	var zoom = 1, mode = 'page', items = [], gen = 0, timer = null, lastW = 0, full = false;

	function message(text) { note.textContent = text; note.hidden = !text; if (!text) progDone(); }

	/* Progress bar under "Loading your proof…". It slides back and forth while the file is being fetched from our
	 * storage (no bytes yet), then fills as the proof downloads, adding up every file of the proof. */
	var prog = box.querySelector('.ae-pf-prog'), progBar = prog && prog.querySelector('.ae-pf-prog-bar'), progTxt = box.querySelector('.ae-pf-prog-txt');
	var got = [], need = [];
	function mb(n) { return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB'; }
	function progress(fi, loaded, total) {
		if (!prog) return;
		got[fi] = loaded || 0;
		if (total) need[fi] = total;
		var have = 0, all = 0, known = true, i;
		for (i = 0; i < files.length; i++) {
			have += Math.min(got[i] || 0, need[i] || Infinity);
			if (need[i]) all += need[i]; else known = false;
		}
		if (!known || !all || !have) return; // keep sliding until sizes and the first bytes are in
		var pct = Math.min(100, Math.round(have / all * 100));
		prog.classList.remove('is-wait');
		progBar.style.width = pct + '%';
		prog.setAttribute('aria-valuenow', pct);
		if (progTxt) progTxt.textContent = pct + '%  \u00b7  ' + mb(have) + ' of ' + mb(all);
	}
	function progDone() {
		if (prog) prog.hidden = true;
		if (progTxt) progTxt.hidden = true;
	}
	function failed() { progDone(); pages.innerHTML = ''; items = []; message('The proof could not be shown on this page. Please use “Open in a new tab” above to view it.'); }
	/* items: every page shown, in order, across all the proof's files.
	 * { el: the canvas or image on the page, ratio: height / width, doc + no: the PDF and page number (PDF pages only) } */
	function ratioAt(i) { return (items[i] && items[i].ratio) || (items[0] && items[0].ratio) || 1.3; }
	function pad() { var cs = getComputedStyle(frame); return { x: parseFloat(cs.paddingLeft) + parseFloat(cs.paddingRight), t: parseFloat(cs.paddingTop), y: parseFloat(cs.paddingTop) + parseFloat(cs.paddingBottom) }; }
	function fitWidth() { return Math.max(150, frame.clientWidth - pad().x); }
	function cssWidth() { return Math.max(60, Math.floor(fitWidth() * zoom)); }
	function phoneFlow() { return !full && window.matchMedia('(max-width:700px)').matches; } // on phones the viewer grows with the page instead of scrolling

	function showState() {
		if (zlbl) zlbl.textContent = Math.round(zoom * 100) + '%';
		if (bw) bw.classList.toggle('is-on', mode === 'width');
		if (bp) bp.classList.toggle('is-on', mode === 'page');
		if (bf) { bf.classList.toggle('is-on', full); bf.textContent = full ? (window.matchMedia('(max-width:700px)').matches ? 'Exit' : 'Exit full screen') : 'Full screen'; }
		frame.classList.toggle('can-pan', frame.scrollWidth > frame.clientWidth + 2 || frame.scrollHeight > frame.clientHeight + 2);
	}

	/* Instantly sizes every page for the current zoom (no drawing). */
	function layout() {
		var w = cssWidth(), i;
		for (i = 0; i < items.length; i++) {
			items[i].el.style.width = w + 'px';
			items[i].el.style.height = Math.round(w * ratioAt(i)) + 'px';
		}
		placePins();
	}

	/* The page in the middle of the viewer (index). */
	function currentPage() {
		var mid = frame.scrollTop + frame.clientHeight / 2, i;
		for (i = 0; i < items.length; i++) if (items[i].el.offsetTop + items[i].el.offsetHeight + GAP > mid) return i;
		return Math.max(0, items.length - 1);
	}

	/* Changes the zoom and keeps the spot under (fx, fy) - measured from the viewer's top-left corner - right where it
	 * was on screen: under the cursor, between the pinching fingers, or the top middle of what is visible (buttons, keys).
	 * It measures where that spot of the proof is before and after resizing and scrolls by the difference: the viewer
	 * sideways, and up/down the viewer or (on phones, where the viewer grows with the page) the whole page. */
	function setZoom(z, fx, fy, keepMode) {
		z = Math.max(MIN, Math.min(MAX, z));
		if (!keepMode) mode = null;
		if (Math.abs(z - zoom) < 0.001) { showState(); return; }
		var fr = frame.getBoundingClientRect();
		if (fx == null) {
			// Buttons and keys: keep the top edge of what you're looking at in place (the page itself doesn't move,
			// so the - / + buttons stay under your finger) and grow from the middle sideways.
			var vt = Math.max(fr.top, 0);
			fx = frame.clientWidth / 2; fy = vt - fr.top;
		}
		var cx = fr.left + fx, cy = fr.top + fy, ref = items[0] && items[0].el;
		if (!ref) { zoom = z; layout(); showState(); return; }
		var a = ref.getBoundingClientRect(), p = pages.getBoundingClientRect();
		var ux = (cx - a.left) / (a.width || 1), uy = (cy - p.top) / (p.height || 1);
		zoom = z; layout();
		a = ref.getBoundingClientRect(); p = pages.getBoundingClientRect();
		var dx = a.left + ux * a.width - cx, dy = p.top + uy * p.height - cy;
		frame.scrollLeft += dx;
		if (frame.scrollHeight > frame.clientHeight + 1) { var t0 = frame.scrollTop; frame.scrollTop += dy; dy -= frame.scrollTop - t0; }
		if (Math.abs(dy) > 0.5 && frame.scrollHeight <= frame.clientHeight + 1) window.scrollBy(0, dy);
		showState();
		clearTimeout(timer); timer = setTimeout(redraw, 160);
	}

	/* Fit width (zoom 1) or Whole page (the page on screen fits inside the viewer, never wider than Fit width). */
	function fit(m, start) {
		var idx = start != null ? start : currentPage(); // start: page to show (the first one when the proof opens)
		mode = m;
		var z = 1;
		if (m === 'page') {
			var mh = parseFloat(getComputedStyle(frame).maxHeight); // the viewer grows with the page up to this height
			var h = phoneFlow() ? window.innerHeight * 0.8 : (full || !mh ? frame.clientHeight : mh) - pad().y - GAP;
			z = Math.min(1, h / (fitWidth() * ratioAt(idx)));
		}
		zoom = Math.max(MIN, Math.min(MAX, z)); layout();
		var pg = items[idx] && items[idx].el;
		if (pg) { frame.scrollLeft = 0; frame.scrollTop = Math.max(0, pg.offsetTop - pad().t); }
		showState();
		clearTimeout(timer); timer = setTimeout(redraw, 60);
	}

	/* Redraws every page sharp at the current size, the page on screen first. Each page is drawn off screen and
	 * swapped in, so nothing flashes. */
	function redraw() {
		lastW = frame.clientWidth;
		showState();
		var my = ++gen, w = cssWidth(), dpr = Math.min(window.devicePixelRatio || 1, 2), n = items.length, start = currentPage(), order = [], k;
		for (k = start; k < n; k++) if (items[k].doc) order.push(k);
		for (k = start - 1; k >= 0; k--) if (items[k].doc) order.push(k); // images need no redrawing
		(function next() {
			if (my !== gen || !order.length) return;
			var idx = order.shift(), it = items[idx];
			it.doc.getPage(it.no).then(function (page) {
				if (my !== gen) return;
				var base = page.getViewport({ scale: 1 });
				var cssH = Math.round(w * base.height / base.width);
				var px = Math.min(dpr, Math.sqrt(MAXPIX / (w * cssH))); // fewer pixels when a huge zoom would be too much for the device
				var vp = page.getViewport({ scale: (w / base.width) * px });
				var c = document.createElement('canvas');
				c.className = 'ae-pf-page';
				c.width = Math.floor(vp.width); c.height = Math.floor(vp.height);
				c.style.width = w + 'px'; c.style.height = cssH + 'px';
				c.setAttribute('role', 'img'); c.setAttribute('aria-label', it.label);
				return page.render({ canvas: c, canvasContext: c.getContext('2d'), viewport: vp }).promise.then(function () {
					if (my !== gen) return;
					if (it.el.parentNode) it.el.parentNode.replaceChild(c, it.el);
					it.el = c;
					next();
				});
			}).catch(function () { if (my === gen) next(); });
		})();
	}

	/* Re-fits after the viewer changed size (window resize, rotating a phone, full screen). */
	function refit() {
		if (mode) fit(mode); else { layout(); clearTimeout(timer); timer = setTimeout(redraw, 60); }
	}

	/* Double-click / double-tap: zoom in on that spot, or back to Whole page when already zoomed in. */
	function quickZoom(clientX, clientY) {
		var r = frame.getBoundingClientRect();
		if (zoom >= 1.9) fit('page');
		else setZoom(Math.max(2, zoom * 2), clientX - r.left, clientY - r.top);
	}

	/* Full screen: the viewer fills the window (and the whole screen where the browser allows it). */
	function setFull(on) {
		if (on === full) return;
		full = on;
		card.classList.toggle('is-full', on);
		document.body.classList.toggle('ae-pf-noscroll', on);
		try {
			if (on && card.requestFullscreen && !document.fullscreenElement) card.requestFullscreen().catch(function () {});
			if (!on && document.fullscreenElement && document.exitFullscreen) document.exitFullscreen().catch(function () {});
		} catch (err) {}
		showState();
		setTimeout(refit, 80);
	}
	document.addEventListener('fullscreenchange', function () { if (!document.fullscreenElement && full) setFull(false); });

	/* Buttons */
	if (zin) zin.addEventListener('click', function () { setZoom(zoom * 1.25); });
	if (zout) zout.addEventListener('click', function () { setZoom(zoom / 1.25); });
	if (zlbl) zlbl.addEventListener('click', function () { fit('width'); });
	if (bw) bw.addEventListener('click', function () { fit('width'); });
	if (bp) bp.addEventListener('click', function () { fit('page'); });
	if (bf) bf.addEventListener('click', function () { setFull(!full); });

	/* Keys (ignored while typing in the forms below). */
	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape' && full) { setFull(false); return; }
		var t = e.target, tag = t && t.tagName;
		if (e.ctrlKey || e.metaKey || e.altKey || tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (t && t.isContentEditable)) return;
		if (e.key === '+' || e.key === '=') { e.preventDefault(); setZoom(zoom * 1.25); }
		else if (e.key === '-' || e.key === '_') { e.preventDefault(); setZoom(zoom / 1.25); }
		else if (e.key === '0') { e.preventDefault(); fit('page'); }
	});

	/* Ctrl/Cmd + wheel (and trackpad pinch, which browsers send as Ctrl + wheel) zooms around the cursor. */
	/* A plain mouse wheel scrolls; a short "Hold Ctrl and scroll to zoom" message fades in over the viewer as a reminder. */
	var tip = document.createElement('div'), tipT = null;
	tip.className = 'ae-pf-ztip'; tip.setAttribute('aria-hidden', 'true');
	tip.innerHTML = '<span></span>'; tip.firstChild.textContent = 'Hold CTRL key and scroll to zoom'; // Ctrl works on Macs too
	box.style.position = 'relative'; box.appendChild(tip);
	/* The hint costs almost nothing per scroll tick: it is placed once when it appears (in the next animation frame),
	 * and while it is showing, later ticks only push its fade-out back. */
	var tipOn = false;
	function hideTip() { tipOn = false; tip.classList.remove('is-on'); }
	function showTip() {
		clearTimeout(tipT); tipT = setTimeout(hideTip, 1300);
		if (tipOn) return;
		tipOn = true;
		requestAnimationFrame(function () {
			if (!tipOn) return;
			var r = box.getBoundingClientRect(), vt = Math.max(r.top, 0), vb = Math.min(r.bottom, window.innerHeight);
			tip.firstChild.style.marginTop = Math.max(0, (vt + vb) / 2 - r.top - 24) + 'px'; // middle of the part of the viewer on screen
			tip.classList.add('is-on');
		});
	}
	frame.addEventListener('wheel', function (e) {
		if (!(e.ctrlKey || e.metaKey)) { // plain scrolling: scroll the proof, then carry straight on to the page
			var dy = e.deltaMode === 1 ? e.deltaY * 33 : (e.deltaMode === 2 ? e.deltaY * frame.clientHeight : e.deltaY);
			if (Math.abs(dy) < Math.abs(e.deltaX)) return; // sideways: leave it to the browser
			var atEnd = dy > 0 ? frame.scrollTop + frame.clientHeight >= frame.scrollHeight - 1 : frame.scrollTop <= 0;
			if (atEnd) {
				// The proof can't scroll further this way: move the page now, instead of the browser holding the rest of
				// the gesture on the viewer (what made it feel stuck at the bottom).
				e.preventDefault();
				showTip(); // still remind them that Ctrl + scroll zooms, even when the proof can't scroll
				window.scrollBy({ top: dy, left: 0, behavior: Math.abs(dy) >= 50 ? 'smooth' : 'auto' });
				return;
			}
			showTip();
			return;
		}
		e.preventDefault();
		var d = Math.max(-250, Math.min(250, e.deltaMode === 1 ? e.deltaY * 33 : e.deltaY));
		var r = frame.getBoundingClientRect();
		hideTip();
		setZoom(zoom * Math.pow(1.0018, -d), e.clientX - r.left, e.clientY - r.top);
	}, { passive: false });

	/* Mouse: double-click zooms; click and drag moves the proof around. */
	frame.addEventListener('dblclick', function (e) { if (pinMode || drawMode) return; e.preventDefault(); quickZoom(e.clientX, e.clientY); });
	var drag = null;
	frame.addEventListener('mousedown', function (e) {
		if (e.button !== 0 || drawMode || !frame.classList.contains('can-pan')) return;
		var r = frame.getBoundingClientRect();
		if (e.clientX - r.left >= frame.clientLeft + frame.clientWidth || e.clientY - r.top >= frame.clientTop + frame.clientHeight) return; // on a scrollbar
		drag = { x: e.clientX, y: e.clientY, l: frame.scrollLeft, t: frame.scrollTop };
		frame.classList.add('is-panning');
		e.preventDefault();
	});
	window.addEventListener('mousemove', function (e) {
		if (!drag) return;
		frame.scrollLeft = drag.l - (e.clientX - drag.x);
		frame.scrollTop = drag.t - (e.clientY - drag.y);
	});
	window.addEventListener('mouseup', function () { if (drag) { drag = null; frame.classList.remove('is-panning'); } });

	/* Touch: two-finger pinch zooms around the fingers; double-tap zooms. One finger still scrolls normally. */
	var pinch = null, tap = null, lastTap = null;
	function dist(t) { var dx = t[0].clientX - t[1].clientX, dy = t[0].clientY - t[1].clientY; return Math.sqrt(dx * dx + dy * dy); }
	frame.addEventListener('touchstart', function (e) {
		if (e.touches.length === 2) {
			pinch = { d: dist(e.touches), z: zoom }; tap = null;
			// Claim the pinch right away. Otherwise, when the fingers land while the page is still gliding from a
			// scroll, the phone treats it as part of that scroll and zooms the whole page instead of the proof.
			if (e.cancelable) e.preventDefault();
		}
		else if (e.touches.length === 1) tap = { x: e.touches[0].clientX, y: e.touches[0].clientY, t: Date.now() };
		else tap = null;
	}, { passive: false });
	// iPhone / iPad (Safari) zoom the page through their own "gesture" events: stop those inside the viewer.
	// (A pinch that lands while the page is still gliding from a scroll is handled by iOS itself before any web page
	// sees it, so that one can still zoom the page - nothing a website can do about it.)
	['gesturestart', 'gesturechange', 'gestureend'].forEach(function (ev) {
		frame.addEventListener(ev, function (e) { e.preventDefault(); }, { passive: false });
	});
	frame.addEventListener('touchmove', function (e) {
		if (tap && e.touches.length === 1 && Math.abs(e.touches[0].clientX - tap.x) + Math.abs(e.touches[0].clientY - tap.y) > 12) tap = null;
		if (!pinch && e.touches.length === 2) pinch = { d: dist(e.touches), z: zoom }; // second finger landed mid-scroll
		if (!pinch || e.touches.length !== 2) return;
		if (e.cancelable) e.preventDefault();
		var r = frame.getBoundingClientRect();
		var fx = (e.touches[0].clientX + e.touches[1].clientX) / 2 - r.left, fy = (e.touches[0].clientY + e.touches[1].clientY) / 2 - r.top;
		setZoom(pinch.z * dist(e.touches) / pinch.d, fx, fy);
	}, { passive: false });
	frame.addEventListener('touchend', function (e) {
		if (e.touches.length < 2) pinch = null;
		if (!tap || e.touches.length) return;
		var now = Date.now();
		if (now - tap.t < 300 && !pinMode && !drawMode) {
			if (lastTap && now - lastTap.t < 320 && Math.abs(tap.x - lastTap.x) + Math.abs(tap.y - lastTap.y) < 40) {
				e.preventDefault(); lastTap = null; quickZoom(tap.x, tap.y);
			} else lastTap = { x: tap.x, y: tap.y, t: now };
		}
		tap = null;
	}, { passive: false });
	frame.addEventListener('touchcancel', function () { pinch = null; tap = null; }, { passive: true });

	var rt = null;
	window.addEventListener('resize', function () {
		clearTimeout(rt);
		rt = setTimeout(function () { if (Math.abs(frame.clientWidth - lastW) > 8 || full || mode === 'page') { lastW = frame.clientWidth; refit(); } }, 200);
	});
	showState();

	/* The proof's files, in order (several when more than one file was uploaded for this version). */
	var files = [];
	try { files = JSON.parse(box.getAttribute('data-files') || '[]'); } catch (err) { files = []; }
	if (!files.length) files = [{ t: type, s: src, n: '' }];
	var multi = files.length > 1, pdfjsP = null;
	function pdfjs() {
		if (!pdfjsP) pdfjsP = import(lib + 'pdf.min.js').then(function (m) { m.GlobalWorkerOptions.workerSrc = lib + 'pdf.worker.min.js'; return m; });
		return pdfjsP;
	}
	/* Loads one file: a list of its pages ({ratio, doc, no} or {ratio, img}), or null when it cannot be shown. */
	function load(f, fi) {
		if (f.b) need[fi] = f.b;
		if (f.t === 'image') {
			return new Promise(function (ok) {
				var img = new Image();
				img.alt = 'Your proof'; img.className = 'ae-pf-img'; img.draggable = false;
				img.onload = function () { progress(fi, need[fi] || 1, need[fi] || 1); ok([{ ratio: (img.naturalHeight / img.naturalWidth) || 1, img: img }]); };
				img.onerror = function () { ok(null); };
				// Downloaded first (so the bar can follow it), then shown from memory. If that fails, load it directly.
				var x = new XMLHttpRequest();
				x.open('GET', f.s); x.responseType = 'blob';
				x.onprogress = function (e) { progress(fi, e.loaded, e.lengthComputable ? e.total : 0); };
				x.onload = function () { img.src = x.status === 200 && x.response ? URL.createObjectURL(x.response) : f.s; };
				x.onerror = function () { img.src = f.s; };
				x.send();
			});
		}
		return pdfjs().then(function (m) {
			var task = m.getDocument({ url: f.s, wasmUrl: lib + 'wasm/' });
			task.onProgress = function (p) { progress(fi, p.loaded, p.total); };
			return task.promise;
		}).then(function (d) {
			progress(fi, need[fi] || 1, need[fi] || 1);
			var jobs = [], k;
			for (k = 1; k <= d.numPages; k++) {
				jobs.push(d.getPage(k).then(function (p) { var v = p.getViewport({ scale: 1 }); return { ratio: v.height / v.width, doc: d, no: p.pageNumber }; }));
			}
			return Promise.all(jobs);
		}).catch(function () { return null; });
	}

	message('Loading your proof…');
	Promise.all(files.map(load)).then(function (res) {
		var shown = 0;
		res.forEach(function (parts, fi) {
			var f = files[fi];
			if (multi) {
				var lab = document.createElement('div'); lab.className = 'ae-pf-flabel';
				lab.textContent = 'File ' + (fi + 1) + ' of ' + files.length + (f.n ? ' · ' + f.n : '');
				pages.appendChild(lab);
			}
			if (!parts) {
				var bad = document.createElement('p'); bad.className = 'ae-pf-note';
				bad.textContent = 'This file could not be shown here. Please open it with the link above.';
				pages.appendChild(bad); return;
			}
			parts.forEach(function (pt, pi) {
				var el = pt.img || document.createElement('canvas');
				if (!pt.img) { el.className = 'ae-pf-page'; el.setAttribute('role', 'img'); }
				pt.el = el; pt.fi = fi; pt.pi = pi; pt.np = parts.length;
				pt.label = 'Proof ' + (multi ? 'file ' + (fi + 1) + ', ' : '') + 'page ' + (pi + 1) + ' of ' + parts.length;
				el.setAttribute('aria-label', pt.label);
				pages.appendChild(el); items.push(pt); shown++;
			});
		});
		if (!shown) { failed(); return; }
		message('');
		fit('page', 0); // opens on Whole page at the top of the first page (fit() draws the pages)
		drawPins();
	});

	/* ------------------------------------------------------------------
	 * Marked spots ("pins"). Saved spots (from data-pins) show for everyone viewing this version; click one to read it.
	 * On the newest version, before approval, the customer can turn on "Mark a spot", click the proof to drop a pin and
	 * type what should change. New pins are listed in the Request changes box and sent with the request
	 * (proof-page.js reads them through window.AEPF).
	 * ------------------------------------------------------------------ */
	function shortLabel(i) {
		var it = items[i]; if (!it) return '';
		return multi ? 'File ' + (it.fi + 1) + ', page ' + (it.pi + 1) : (it.np > 1 ? 'Page ' + (it.pi + 1) : '');
	}
	function placeOne(el, p, x, y) {
		var it = items[p];
		if (!it || !it.el.offsetWidth) { el.style.display = 'none'; return; }
		el.style.display = '';
		el.style.left = Math.round(it.el.offsetLeft + x * it.el.offsetWidth) + 'px';
		el.style.top = Math.round(it.el.offsetTop + y * it.el.offsetHeight) + 'px';
	}
	/* A drawing is an SVG laid exactly over its page (0-1000 units each way), so it follows every zoom for free. */
	function placeSvg(svg, p) {
		var it = items[p];
		if (!it || !it.el.offsetWidth) { svg.style.display = 'none'; return; }
		svg.style.display = '';
		svg.style.left = it.el.offsetLeft + 'px'; svg.style.top = it.el.offsetTop + 'px';
		svg.style.width = it.el.offsetWidth + 'px'; svg.style.height = it.el.offsetHeight + 'px';
	}
	function ptsAttr(d) { return d.map(function (q) { return Math.round(q[0] * 1000) + ',' + Math.round(q[1] * 1000); }).join(' '); }
	function makeSvg(d, color) {
		var NS = 'http://www.w3.org/2000/svg', svg = document.createElementNS(NS, 'svg'), pl = document.createElementNS(NS, 'polyline');
		svg.setAttribute('class', 'ae-pf-ink'); svg.setAttribute('viewBox', '0 0 1000 1000'); svg.setAttribute('preserveAspectRatio', 'none'); svg.setAttribute('aria-hidden', 'true');
		pl.setAttribute('points', ptsAttr(d)); pl.setAttribute('fill', 'none'); pl.setAttribute('stroke', color || INK[0]);
		pl.setAttribute('stroke-width', '3'); pl.setAttribute('stroke-linecap', 'round'); pl.setAttribute('stroke-linejoin', 'round');
		pl.setAttribute('vector-effect', 'non-scaling-stroke');
		svg.appendChild(pl); pages.appendChild(svg);
		return svg;
	}
	function placePins() {
		if (!marks) return; // not set up yet (still loading)
		marks.forEach(function (m) {
			if (m.svg) placeSvg(m.svg, m.p);
			placeOne(m.el, m.p, m.x, m.y);
			if (m.bubble) placeOne(m.bubble, m.p, m.x, m.y);
		});
		if (cur && cur.svg) placeSvg(cur.svg, cur.p);
	}
	function makeMarker(num, isNew) {
		var b = document.createElement('button');
		b.type = 'button'; b.className = 'ae-pf-pin' + (isNew ? ' is-new' : '');
		b.innerHTML = '<span><b></b></span>'; b.querySelector('b').textContent = num;
		b.setAttribute('aria-label', 'Marked spot ' + num);
		pages.appendChild(b);
		return b;
	}
	var INK = ['#d63638', '#2271b1', '#1a7f37']; // red (default), blue, green
	var saved = [], pending = [], marks = [], pinMode = false, drawMode = false, ink = INK[0], cur = null, sheet = null, openMark = null, dragged = false;
	try { saved = JSON.parse(box.getAttribute('data-pins') || '[]') || []; } catch (err) { saved = []; }
	var canPin = box.getAttribute('data-canpin') === '1';
	var pinBtn = document.getElementById('ae-pf-pinbtn'), drawBtn = document.getElementById('ae-pf-drawbtn'), pinHelp = document.getElementById('ae-pf-pinhelp');
	var swatches = document.getElementById('ae-pf-inks');
	var pinBox = document.getElementById('ae-pf-pinbox'), pinList = document.getElementById('ae-pf-pinlist');

	function closeBubble() { if (openMark && openMark.bubble) { openMark.bubble.remove(); openMark.bubble = null; openMark.el.classList.remove('is-open'); } openMark = null; }
	function showBubble(m) {
		if (openMark === m) { closeBubble(); return; }
		closeBubble();
		var bub = document.createElement('div'); bub.className = 'ae-pf-bubble';
		var sm = document.createElement('small'); sm.textContent = 'Spot ' + m.n + (m.l ? ' · ' + m.l : '');
		bub.appendChild(sm); bub.appendChild(document.createTextNode(m.t));
		pages.appendChild(bub); m.bubble = bub; m.el.classList.add('is-open'); openMark = m;
		placeOne(bub, m.p, m.x, m.y);
	}
	function addMark(src, num, isNew, onClick) {
		var m = { n: num, p: src.p, x: src.x, y: src.y, t: src.t, l: src.l || shortLabel(src.p) };
		if (src.d && src.d.length > 1) m.svg = makeSvg(src.d, src.c);
		m.el = makeMarker(num, isNew);
		m.el.addEventListener('click', function (e) { e.stopPropagation(); onClick(m); });
		marks.push(m);
	}
	function drawPins() {
		marks.forEach(function (m) { m.el.remove(); if (m.svg) m.svg.remove(); if (m.bubble) m.bubble.remove(); });
		marks = []; openMark = null;
		saved.forEach(function (s) { addMark(s, s.n, false, showBubble); });
		pending.forEach(function (pd, i) { addMark(pd, saved.length + i + 1, true, function () { editPin(pd); }); });
		placePins();
		listPins();
	}
	function listPins() {
		if (!pinList) return;
		pinList.innerHTML = '';
		pending.forEach(function (pd, i) {
			var li = document.createElement('li'), x = document.createElement('button');
			li.setAttribute('value', saved.length + i + 1);
			li.appendChild(document.createTextNode((pd.l ? pd.l + (pd.d ? ', drawing' : '') + ': ' : (pd.d ? 'Drawing: ' : '')) + pd.t));
			x.type = 'button'; x.innerHTML = '&times;'; x.title = 'Remove this spot'; x.setAttribute('aria-label', 'Remove spot ' + (saved.length + i + 1));
			x.addEventListener('click', function () { pending.splice(pending.indexOf(pd), 1); drawPins(); });
			li.appendChild(x); pinList.appendChild(li);
		});
		if (pinBox) pinBox.hidden = !pending.length;
		remind();
	}
	/* The note box for a new or existing (not yet sent) spot or drawing. */
	function editPin(pd, tmpSvg) {
		if (sheet) sheet.remove();
		var num = saved.length + pending.indexOf(pd) + 1, isNew = pending.indexOf(pd) < 0;
		if (isNew) num = saved.length + pending.length + 1;
		sheet = document.createElement('div'); sheet.className = 'ae-pf-sheet'; sheet.setAttribute('role', 'dialog');
		sheet.innerHTML = '<label for="ae-pf-pintext"></label><textarea id="ae-pf-pintext" maxlength="500" placeholder="For example: this name should be &ldquo;John&rdquo;"></textarea>'
			+ '<p class="ae-pf-msg is-bad" hidden></p><div class="ae-pf-row"><button type="button" class="ae-pf-btn is-ghost" data-pin-cancel></button><button type="button" class="ae-pf-btn is-alt" data-pin-save></button></div>';
		sheet.querySelector('label').textContent = 'Spot ' + num + (pd.l ? ' (' + pd.l + ')' : '') + ': what should change ' + (pd.d ? 'in the marked area?' : 'here?');
		sheet.querySelector('[data-pin-cancel]').textContent = isNew ? 'Cancel' : (pd.d ? 'Remove drawing' : 'Remove spot');
		sheet.querySelector('[data-pin-save]').textContent = pd.d ? 'Save drawing' : 'Save spot';
		var ta = sheet.querySelector('textarea'); ta.value = pd.t || '';
		document.body.appendChild(sheet);
		var tmp = null;
		if (isNew) { tmp = makeMarker(num, true); placeOne(tmp, pd.p, pd.x, pd.y); }
		function done() { if (tmp) tmp.remove(); if (tmpSvg) tmpSvg.remove(); sheet.remove(); sheet = null; }
		sheet.querySelector('[data-pin-cancel]').addEventListener('click', function () {
			if (!isNew) pending.splice(pending.indexOf(pd), 1);
			done(); drawPins();
		});
		sheet.querySelector('[data-pin-save]').addEventListener('click', function () {
			var t = ta.value.trim();
			if (!t) { var m = sheet.querySelector('.ae-pf-msg'); m.textContent = 'Please type what should change here.'; m.hidden = false; ta.focus(); return; }
			pd.t = t;
			if (isNew) pending.push(pd);
			done(); drawPins();
		});
		ta.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); sheet.querySelector('[data-pin-save]').click(); }
			if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); sheet.querySelector('[data-pin-cancel]').click(); }
		});
		setTimeout(function () { try { ta.focus({ preventScroll: true }); } catch (err) { ta.focus(); } }, 30);
	}

	/* Tools: "Mark a spot" (pins) and "Draw" (freehand marker, red unless another colour is picked). One at a time. */
	var LBL = {
		pin: ['&#128205; Mark a spot on the proof', '&#128205; Spot'],
		draw: ['&#128396;&#65039; Draw on the proof', '&#128396;&#65039; Draw'],
		done: ['&#10003; Done', '&#10003; Done']
	};
	function lbl(b, which) { b.innerHTML = '<span class="ae-pf-l">' + which[0] + '</span><span class="ae-pf-s">' + which[1] + '</span>'; }
	function setMode(mode) {
		if (!canPin) mode = null;
		pinMode = mode === 'pin'; drawMode = mode === 'draw';
		if (cur) { if (cur.svg) cur.svg.remove(); cur = null; }
		frame.classList.toggle('is-pinning', pinMode);
		frame.classList.toggle('is-drawing', drawMode);
		var narrow = window.matchMedia('(max-width:700px)').matches;
		if (pinBtn) { pinBtn.setAttribute('aria-pressed', pinMode ? 'true' : 'false'); lbl(pinBtn, pinMode ? LBL.done : LBL.pin); }
		if (drawBtn) { drawBtn.setAttribute('aria-pressed', drawMode ? 'true' : 'false'); lbl(drawBtn, drawMode ? LBL.done : LBL.draw); }
		if (swatches) swatches.hidden = !drawMode;
		var above = (pinBtn || drawBtn) && (pinBtn || drawBtn).closest('.ae-pf-above');
		if (above) above.classList.toggle('is-pinning', !!mode);
		if (pinHelp) pinHelp.textContent = pinMode ? (narrow ? 'Tap the spot that needs a change.' : 'Click or tap the spot on the proof that needs a change. You can mark several.')
			: drawMode ? (narrow ? '' : 'Draw around the part that needs a change, then type what to change.') : ''; // phones: the colour dots take that space
		if (mode) { var r = frame.getBoundingClientRect(); if (r.top < 0 || r.top > window.innerHeight * 0.6) frame.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
	}
	if (pinBtn) pinBtn.addEventListener('click', function () { setMode(pinMode ? null : 'pin'); });
	if (drawBtn) drawBtn.addEventListener('click', function () { setMode(drawMode ? null : 'draw'); });
	if (swatches) swatches.addEventListener('click', function (e) {
		var b = e.target.closest('[data-ink]'); if (!b) return;
		ink = b.getAttribute('data-ink');
		Array.prototype.forEach.call(swatches.querySelectorAll('[data-ink]'), function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
	});

	/* Pins: a click (not a drag) on a page. */
	frame.addEventListener('mousedown', function () { dragged = false; }, true);
	window.addEventListener('mousemove', function () { if (drag) dragged = true; });
	function pageAt(cx, cy) {
		for (var i = 0; i < items.length; i++) {
			var r = items[i].el.getBoundingClientRect();
			if (cx >= r.left && cx <= r.right && cy >= r.top && cy <= r.bottom) return { i: i, r: r };
		}
		return null;
	}
	frame.addEventListener('click', function (e) {
		if (e.target.closest && e.target.closest('.ae-pf-pin, .ae-pf-bubble')) return;
		if (!pinMode) { closeBubble(); return; }
		if (dragged) { dragged = false; return; } // that was a drag to move around, not a click
		var hit = pageAt(e.clientX, e.clientY);
		if (hit) editPin({ p: hit.i, x: +((e.clientX - hit.r.left) / hit.r.width).toFixed(4), y: +((e.clientY - hit.r.top) / hit.r.height).toFixed(4), l: shortLabel(hit.i), t: '' });
	});

	/* Drawing: press, move, release on one page. Points are kept as fractions of the page (0-1), thinned out as they come. */
	function fr(pt, r) { return [Math.max(0, Math.min(1, +((pt.clientX - r.left) / r.width).toFixed(4))), Math.max(0, Math.min(1, +((pt.clientY - r.top) / r.height).toFixed(4)))]; }
	frame.addEventListener('pointerdown', function (e) {
		if (!drawMode || sheet) return;
		if (cur) { if (cur.svg) cur.svg.remove(); cur = null; return; } // a second finger: that's a pinch, not a drawing
		if (e.pointerType === 'mouse' && e.button !== 0) return;
		if (e.target.closest && e.target.closest('.ae-pf-pin, .ae-pf-bubble')) return;
		var hit = pageAt(e.clientX, e.clientY); if (!hit) return;
		e.preventDefault();
		cur = { id: e.pointerId, p: hit.i, d: [fr(e, hit.r)], c: ink };
		cur.svg = makeSvg(cur.d, ink); placeSvg(cur.svg, cur.p);
		try { frame.setPointerCapture(e.pointerId); } catch (err) {}
	});
	frame.addEventListener('pointermove', function (e) {
		if (!cur || e.pointerId !== cur.id) return;
		e.preventDefault();
		var r = items[cur.p].el.getBoundingClientRect(), q = fr(e, r), last = cur.d[cur.d.length - 1];
		if (Math.abs(q[0] - last[0]) + Math.abs(q[1] - last[1]) < 0.004 || cur.d.length >= 400) return;
		cur.d.push(q);
		cur.svg.firstChild.setAttribute('points', ptsAttr(cur.d));
	});
	function endStroke(e) {
		if (!cur || e.pointerId !== cur.id) return;
		var c = cur; cur = null;
		if (c.d.length < 3) { c.svg.remove(); return; } // just a tap: nothing drawn
		editPin({ p: c.p, x: c.d[0][0], y: c.d[0][1], l: shortLabel(c.p), t: '', d: c.d, c: c.c }, c.svg);
	}
	frame.addEventListener('pointerup', endStroke);
	frame.addEventListener('pointercancel', function (e) { if (cur && e.pointerId === cur.id) { cur.svg.remove(); cur = null; } });

	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && (pinMode || drawMode) && !sheet) setMode(null); });
	window.addEventListener('beforeunload', function (e) {
		if (pending.length && !window.AEPF.sent) { e.preventDefault(); e.returnValue = ''; }
	});
	/* Browsers don't allow custom text in their "leave this page?" box, so while marked spots or drawings are waiting
	 * to be sent, a bar at the bottom of the page says so in our words, with a button to the Request changes box. */
	var bar = null;
	function remind() {
		var show = pending.length > 0 && !(window.AEPF && window.AEPF.sent);
		if (!show) { if (bar) { bar.remove(); bar = null; } return; }
		if (!bar) {
			bar = document.createElement('div'); bar.className = 'ae-pf-unsent'; bar.setAttribute('role', 'status');
			bar.innerHTML = '<span>You have not submitted your changes. Be sure to press the &ldquo;Request changes&rdquo; button to submit when done.</span><button type="button" class="ae-pf-btn is-alt">Jump to &ldquo;Request changes&rdquo; button</button>';
			bar.querySelector('button').addEventListener('click', function () {
				var t = document.getElementById('ae-pf-pinbox') || document.querySelector('[data-act="changes"]');
				if (t) t.scrollIntoView({ block: 'center', behavior: 'smooth' });
			});
			document.body.appendChild(bar);
		}
	}

	/* Used by proof-page.js when the customer presses Request changes. */
	window.AEPF = {
		sent: false,
		pending: function () { return pending.map(function (pd) { var o = { p: pd.p, x: pd.x, y: pd.y, l: pd.l, t: pd.t }; if (pd.d) { o.d = pd.d; o.c = pd.c; } return o; }); },
		done: function () { this.sent = true; remind(); }
	};
})();
