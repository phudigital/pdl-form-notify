/* PDL Form Notify — trang cài đặt. Một điểm AJAX `pdlfn` + tham số op; máy chủ trả HTML khung để vẽ lại. */
(function () {
	'use strict';
	var cfg = window.PDLFN || {};
	var icons = cfg.icons || {};
	var root = document.querySelector('.pdlfn');
	if (!root) { return; }
	var toastBox = root.querySelector('.pdlfn-toast');
	var toastTimer;

	function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

	function toast(message, ok) {
		if (!message) { return; }
		clearTimeout(toastTimer);
		var bad = ok === false;
		toastBox.className = 'pdlfn-toast is-show ' + (bad ? 'is-bad' : 'is-ok');
		toastBox.setAttribute('role', bad ? 'alert' : 'status');
		toastBox.innerHTML = (bad ? icons.bad : icons.ok) + '<div class="pdlfn-toast__text">' + esc(message).replace(/\n/g, '<br>') + '</div>' +
			'<button type="button" aria-label="Đóng thông báo">' + (icons.x || '×') + '</button>';
		toastTimer = setTimeout(function () { toastBox.classList.remove('is-show'); }, bad ? 15000 : 6000);
	}
	toastBox.addEventListener('click', function (e) { if (e.target.closest('button')) { toastBox.classList.remove('is-show'); } });

	function call(data) {
		var body = new URLSearchParams();
		body.append('action', 'pdlfn');
		body.append('nonce', cfg.nonce);
		Object.keys(data).forEach(function (k) {
			var v = data[k];
			if (Array.isArray(v)) { v.forEach(function (x) { body.append(k + '[]', x); }); } else if (v != null) { body.append(k, v); }
		});
		return fetch(cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) {
			return r.json().catch(function () { return { success: false, data: { message: 'Máy chủ trả lỗi (HTTP ' + r.status + ').' } }; });
		});
	}

	function paint(panels) {
		Object.keys(panels || {}).forEach(function (name) {
			var el = root.querySelector('[data-panel="' + name + '"]');
			if (el) { el.innerHTML = panels[name]; }
		});
		applyFilter();
	}

	function contextOf(el) {
		var card = el.closest('[data-channel]');
		var person = el.closest('[data-key]');
		return { channel: card ? card.getAttribute('data-channel') : '', key: person ? person.getAttribute('data-key') : '' };
	}

	function run(el, op, extra) {
		var confirmText = el.getAttribute('data-confirm');
		if (confirmText && !window.confirm(confirmText)) { return Promise.resolve(); }
		var ctx = contextOf(el);
		var data = Object.assign({ op: op, channel: ctx.channel, key: ctx.key }, extra || {});
		var busy = el.tagName === 'FORM' ? el.querySelector('button[type="submit"]') : el;
		if (busy) { busy.disabled = true; busy.classList.add('is-busy'); busy.setAttribute('aria-busy', 'true'); }
		function idle() { if (busy && document.contains(busy)) { busy.disabled = false; busy.classList.remove('is-busy'); busy.removeAttribute('aria-busy'); } }
		return call(data).then(function (res) {
			var d = (res && res.data) || {};
			idle();
			if (!res || !res.success) { toast(d.message || 'Lỗi không rõ.', false); return res; }
			paint(d.panels);
			toast(d.message, d.ok === undefined ? true : d.ok);
			return res;
		}).catch(function () {
			idle();
			toast('Mất kết nối. Kiểm tra mạng rồi bấm lại.', false);
		});
	}

	function formData(form) {
		var out = {};
		new FormData(form).forEach(function (v, k) {
			if (k.slice(-2) === '[]') { k = k.slice(0, -2); (out[k] = out[k] || []).push(v); } else { out[k] = v; }
		});
		return out;
	}

	/* ---- Điều hướng ---- */
	var tabs = Array.prototype.slice.call(root.querySelectorAll('.pdlfn-nav [data-tab]'));
	function openTab(name, focusView) {
		if (!root.querySelector('.pdlfn-nav [data-tab="' + name + '"]')) { return; }
		tabs.forEach(function (b) {
			var on = b.getAttribute('data-tab') === name;
			b.classList.toggle('is-active', on);
			b.setAttribute('aria-selected', on ? 'true' : 'false');
			b.tabIndex = on ? 0 : -1;
		});
		root.querySelectorAll('[data-tabpanel]').forEach(function (p) { p.hidden = p.getAttribute('data-tabpanel') !== name; });
		history.replaceState(null, '', '#' + name);
		var active = root.querySelector('.pdlfn-nav [data-tab="' + name + '"]');
		if (active && active.scrollIntoView && window.matchMedia('(max-width: 960px)').matches) { active.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }
		if (focusView) {
			var head = root.querySelector('[data-tabpanel="' + name + '"] .pdlfn-view__head h2');
			if (head) { head.tabIndex = -1; head.focus({ preventScroll: true }); }
			var app = root.querySelector('.pdlfn-app');
			if (app && app.getBoundingClientRect().top < 0) { app.scrollIntoView({ block: 'start', behavior: 'smooth' }); }
		}
	}
	var start = (location.hash || '').replace('#', '');
	openTab(start && root.querySelector('.pdlfn-nav [data-tab="' + start + '"]') ? start : 'overview');
	window.addEventListener('hashchange', function () { openTab((location.hash || '').replace('#', '')); });

	/* Phím mũi tên trong thanh điều hướng */
	root.querySelector('.pdlfn-nav').addEventListener('keydown', function (e) {
		var i = tabs.indexOf(document.activeElement);
		if (i < 0) { return; }
		var next = { ArrowDown: i + 1, ArrowRight: i + 1, ArrowUp: i - 1, ArrowLeft: i - 1, Home: 0, End: tabs.length - 1 }[e.key];
		if (next === undefined) { return; }
		e.preventDefault();
		var t = tabs[(next + tabs.length) % tabs.length];
		t.focus();
		openTab(t.getAttribute('data-tab'));
	});

	/* ---- Lọc nhật ký ---- */
	var filter = 'all';
	function applyFilter() {
		root.querySelectorAll('.pdlfn-filter button').forEach(function (b) {
			var on = b.getAttribute('data-filter') === filter;
			b.classList.toggle('is-active', on);
			b.setAttribute('aria-pressed', on ? 'true' : 'false');
		});
		var shown = 0, rows = root.querySelectorAll('.pdlfn-log tbody tr');
		rows.forEach(function (tr) {
			var show = filter === 'all' || (filter === 'fail' ? tr.getAttribute('data-ok') === '0' : tr.getAttribute('data-ch') === filter);
			tr.hidden = !show;
			shown += show ? 1 : 0;
		});
		var none = root.querySelector('.pdlfn-filter-empty');
		if (none) { none.hidden = !rows.length || shown > 0; }
	}

	/* ---- Click ---- */
	root.addEventListener('click', function (e) {
		var tab = e.target.closest('.pdlfn-nav [data-tab]');
		if (tab) { openTab(tab.getAttribute('data-tab')); return; }

		var go = e.target.closest('[data-goto]');
		if (go) { openTab(go.getAttribute('data-goto'), true); return; }

		var f = e.target.closest('[data-filter]');
		if (f) { filter = f.getAttribute('data-filter'); applyFilter(); return; }

		var reveal = e.target.closest('[data-reveal]');
		if (reveal) {
			var scope = reveal.closest('[data-panel]') || root;
			var target = scope.querySelector(reveal.getAttribute('data-reveal'));
			if (target) {
				target.hidden = !target.hidden;
				reveal.setAttribute('aria-expanded', target.hidden ? 'false' : 'true');
				if (!target.hidden) { var i = target.querySelector('input'); if (i) { i.focus(); } }
			}
			return;
		}

		var ins = e.target.closest('[data-insert]');
		if (ins) { insertVar(ins.getAttribute('data-insert')); return; }

		var use = e.target.closest('[data-use]');
		if (use) {
			run(use, 'add_recipient', { chat_id: use.getAttribute('data-use'), name: use.getAttribute('data-name') });
			return;
		}

		var btn = e.target.closest('button[data-op]');
		if (!btn) { return; }
		var op = btn.getAttribute('data-op');
		if (op === 'find') { find(btn); return; }
		if (op === 'test_form') { run(btn, op, { form: btn.getAttribute('data-form') }); return; }
		run(btn, op);
	});

	/* ---- Công tắc, chọn chế độ ---- */
	root.addEventListener('change', function (e) {
		var forms = e.target.closest('.pdlfn-forms-form');
		if (forms && (e.target.name === 'scope' || e.target.name === 'forms[]')) {
			var all = !!forms.querySelector('input[name="scope"][value="all"]:checked');
			forms.classList.toggle('is-scope-all', all);
			forms.querySelectorAll('.pdlfn-formrow').forEach(function (row) {
				var tick = row.querySelector('input[name="forms[]"]');
				row.classList.toggle('is-on', row.getAttribute('data-custom') === '1' && (all || (tick && tick.checked)));
			});
			return;
		}
		var mode = e.target.closest('.pdlfn-route__mode input[type="radio"]');
		if (mode) {
			var pick = mode.closest('.pdlfn-route').querySelector('.pdlfn-route__pick');
			if (pick) { pick.hidden = mode.value !== 'pick'; }
			return;
		}
		var input = e.target.closest('input[type="checkbox"][data-op]');
		if (!input) { return; }
		var label = input.closest('.pdlfn-toggle');
		var text = label && label.querySelector('.pdlfn-toggle__text');
		if (text) { text.textContent = input.checked ? 'Đang bật' : 'Đang tắt'; }
		run(input, input.getAttribute('data-op'), { value: input.checked ? 1 : 0 }).then(function (res) {
			if (res && !res.success && document.contains(input)) {
				input.checked = !input.checked;
				if (text) { text.textContent = input.checked ? 'Đang bật' : 'Đang tắt'; }
			}
		});
	});

	/* ---- Form ---- */
	root.addEventListener('submit', function (e) {
		var form = e.target.closest('form[data-op]');
		if (!form) { return; }
		e.preventDefault();
		var op = form.getAttribute('data-op');
		if (op === 'rename') { var r = form.querySelector('input'); if (r) { r.blur(); } return; }
		var data = formData(form);
		if (op === 'save_forms' && !data.forms) { data.forms = []; }
		run(form, op, data);
	});

	/* Đổi tên: lưu khi rời ô / Enter; Esc huỷ */
	root.addEventListener('focusout', function (e) {
		var input = e.target.closest('.pdlfn-rename input');
		if (!input || input.value === input.defaultValue) { return; }
		if (!input.value.trim()) { input.value = input.defaultValue; return; }
		run(input.form, 'rename', { name: input.value }).then(function (res) { if (res && res.success) { input.defaultValue = input.value; } });
	});
	root.addEventListener('keydown', function (e) {
		var input = e.target.closest('.pdlfn-rename input');
		if (input && e.key === 'Escape') { input.value = input.defaultValue; input.blur(); }
	});

	/* ---- Tìm chat_id: chờ tối đa 60 giây ---- */
	function find(btn) {
		var card = btn.closest('[data-channel]');
		var channel = card.getAttribute('data-channel');
		var box = card.querySelector('.pdlfn-find');
		var app = channel === 'tg' ? 'Telegram' : 'Zalo';
		var wait = 60, deadline = Date.now() + wait * 1000, timer, stop = false;
		btn.disabled = true;
		btn.classList.add('is-busy');
		box.hidden = false;
		box.innerHTML = '<div class="pdlfn-wait"><span class="pdlfn-spin" aria-hidden="true"></span><div><strong>Đang chờ tin nhắn, còn <span data-count>' + wait + '</span> giây</strong><br>Người cần nhận thông báo mở ' + app + ' và nhắn bot một tin bất kỳ ngay bây giờ.</div>' +
			'<button type="button" class="pdlfn-btn pdlfn-btn--secondary pdlfn-btn--sm" data-stop>' + (icons.stop || '') + '<span>Dừng</span></button></div>';
		box.querySelector('[data-stop]').addEventListener('click', function () { stop = true; done(note('Đã dừng chờ. Bấm lại nút khi người nhận sẵn sàng nhắn bot.')); });
		timer = setInterval(function () { var c = box.querySelector('[data-count]'); if (c) { c.textContent = Math.max(0, Math.round((deadline - Date.now()) / 1000)); } }, 1000);
		var found = {};
		function note(text, bad) { return '<p class="pdlfn-note' + (bad ? ' is-bad' : '') + '">' + (bad ? icons.bad : icons.clock) + '<span>' + esc(text) + '</span></p>'; }
		function done(html) {
			clearInterval(timer);
			btn.disabled = false;
			btn.classList.remove('is-busy');
			if (html !== null) { box.innerHTML = html; }
		}
		function show() {
			var list = Object.keys(found).map(function (k) { return found[k]; });
			var html = '<p class="pdlfn-found-head">' + icons.ok + 'Thấy ' + list.length + ' cuộc trò chuyện. Bấm Thêm ở người cần nhận tin:</p><ul class="pdlfn-found">';
			list.forEach(function (c) {
				html += '<li><div><strong>' + esc(c.name) + '</strong><small>' + esc(c.type) + (c.text ? ', nhắn: “' + esc(c.text) + '”' : '') + ', <code>' + esc(c.id) + '</code></small></div>' +
					(c.known ? '<span class="pdlfn-pill is-ok"><i aria-hidden="true"></i>Đã có trong danh sách</span>'
						: '<button type="button" class="pdlfn-btn pdlfn-btn--primary pdlfn-btn--sm" data-use="' + esc(c.id) + '" data-name="' + esc(c.name) + '">' + (icons.plus || '') + '<span>Thêm</span></button>') + '</li>';
			});
			box.innerHTML = html + '</ul><p class="pdlfn-muted">Thêm người khác: bấm lại nút và để người đó nhắn bot.</p>';
		}
		function poll() {
			if (stop) { return; }
			call({ op: 'find', channel: channel }).then(function (res) {
				if (stop) { return; }
				var d = (res && res.data) || {};
				if (!res || !res.success) { done(note(d.message || 'Lỗi không rõ.', true)); return; }
				(d.chats || []).forEach(function (c) { found[c.id] = c; });
				if (Object.keys(found).length) { done(null); show(); return; }
				if (Date.now() < deadline - 3000) { setTimeout(poll, 1000); return; }
				done(note('Hết ' + wait + ' giây mà chưa có tin nhắn mới. Bấm lại nút, rồi nhắn bot trong lúc đang chờ.'));
			}).catch(function () {
				if (Date.now() < deadline - 3000) { setTimeout(poll, 1500); return; }
				done(note('Mất kết nối hoặc máy chủ phản hồi quá lâu. Bấm lại nút.', true));
			});
		}
		poll();
	}

	/* ---- Mẫu tin: chèn biến + xem trước ---- */
	function textarea() { return root.querySelector('.pdlfn-tpl textarea'); }
	function insertVar(v) {
		var t = textarea();
		if (!t) { return; }
		var s = t.selectionStart, en = t.selectionEnd;
		t.value = t.value.slice(0, s) + v + t.value.slice(en);
		t.focus();
		t.selectionStart = t.selectionEnd = s + v.length;
		preview();
	}
	var previewTimer;
	function preview() {
		clearTimeout(previewTimer);
		previewTimer = setTimeout(function () {
			var t = textarea();
			if (!t) { return; }
			call({ op: 'preview_template', template: t.value }).then(function (res) {
				var out = root.querySelector('[data-preview]');
				if (out && res && res.success) { out.textContent = res.data.preview; }
			});
		}, 350);
	}
	root.addEventListener('input', function (e) { if (e.target.closest('.pdlfn-tpl textarea')) { preview(); } });
})();
