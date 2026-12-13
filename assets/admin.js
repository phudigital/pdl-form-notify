/* PDL Form Notify — trang cài đặt. Một điểm AJAX `pdlfn` + tham số op; máy chủ trả HTML khung để vẽ lại. */
(function () {
	'use strict';
	var cfg = window.PDLFN || {};
	var root = document.querySelector('.pdlfn');
	if (!root) { return; }
	var toastBox = root.querySelector('.pdlfn-toast');
	var toastTimer;

	function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

	function toast(message, ok) {
		if (!message) { return; }
		clearTimeout(toastTimer);
		toastBox.className = 'pdlfn-toast is-show ' + (ok === false ? 'is-bad' : 'is-ok');
		toastBox.innerHTML = esc(message).replace(/\n/g, '<br>') + '<button type="button" aria-label="Đóng">×</button>';
		toastTimer = setTimeout(function () { toastBox.classList.remove('is-show'); }, ok === false ? 15000 : 6000);
	}
	toastBox.addEventListener('click', function (e) { if (e.target.tagName === 'BUTTON') { toastBox.classList.remove('is-show'); } });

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
		var busy = el.tagName === 'FORM' ? el.querySelector('button:not([type="button"])') : el;
		if (busy) { busy.disabled = true; busy.classList.add('is-busy'); }
		return call(data).then(function (res) {
			var d = (res && res.data) || {};
			if (busy && document.contains(busy)) { busy.disabled = false; busy.classList.remove('is-busy'); }
			if (!res || !res.success) { toast(d.message || 'Lỗi không rõ.', false); return res; }
			paint(d.panels);
			toast(d.message, d.ok === undefined ? true : d.ok);
			return res;
		}).catch(function () {
			if (busy) { busy.disabled = false; busy.classList.remove('is-busy'); }
			toast('Mất kết nối — thử lại.', false);
		});
	}

	function formData(form) {
		var out = {};
		new FormData(form).forEach(function (v, k) {
			if (k.slice(-2) === '[]') { k = k.slice(0, -2); (out[k] = out[k] || []).push(v); } else { out[k] = v; }
		});
		return out;
	}

	/* ---- Tabs ---- */
	function openTab(name) {
		root.querySelectorAll('[data-tab]').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-tab') === name); b.setAttribute('aria-selected', b.getAttribute('data-tab') === name); });
		root.querySelectorAll('[data-tabpanel]').forEach(function (p) { p.hidden = p.getAttribute('data-tabpanel') !== name; });
	}
	var start = (location.hash || '').replace('#', '');
	if (start && root.querySelector('[data-tab="' + start + '"]')) { openTab(start); }

	/* ---- Lọc nhật ký ---- */
	var filter = 'all';
	function applyFilter() {
		root.querySelectorAll('.pdlfn-filter button').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-filter') === filter); });
		root.querySelectorAll('.pdlfn-log tbody tr').forEach(function (tr) {
			var show = filter === 'all' || (filter === 'fail' ? tr.getAttribute('data-ok') === '0' : tr.getAttribute('data-ch') === filter);
			tr.hidden = !show;
		});
	}

	/* ---- Click ---- */
	root.addEventListener('click', function (e) {
		var tab = e.target.closest('[data-tab]');
		if (tab) { openTab(tab.getAttribute('data-tab')); history.replaceState(null, '', '#' + tab.getAttribute('data-tab')); return; }

		var f = e.target.closest('[data-filter]');
		if (f) { filter = f.getAttribute('data-filter'); applyFilter(); return; }

		var reveal = e.target.closest('[data-reveal]');
		if (reveal) {
			var scope = reveal.closest('[data-panel]') || root;
			var target = scope.querySelector(reveal.getAttribute('data-reveal'));
			if (target) { target.hidden = !target.hidden; if (!target.hidden) { var i = target.querySelector('input'); if (i) { i.focus(); } } }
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

	/* ---- Công tắc ---- */
	root.addEventListener('change', function (e) {
		var mode = e.target.closest('.pdlfn-route__mode input[type="radio"]');
		if (mode) {
			var pick = mode.closest('.pdlfn-route').querySelector('.pdlfn-route__pick');
			if (pick) { pick.hidden = mode.value !== 'pick'; }
			return;
		}
		var input = e.target.closest('input[type="checkbox"][data-op]');
		if (!input) { return; }
		run(input, input.getAttribute('data-op'), { value: input.checked ? 1 : 0 });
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

	/* Đổi tên: lưu khi rời ô / Enter */
	root.addEventListener('focusout', function (e) {
		var input = e.target.closest('.pdlfn-rename input');
		if (!input || input.value === input.defaultValue) { return; }
		var form = input.form;
		run(form, 'rename', { name: input.value }).then(function (res) { if (res && res.success) { input.defaultValue = input.value; } });
	});

	/* ---- Tìm chat_id: chờ tối đa 60 giây ---- */
	function find(btn) {
		var card = btn.closest('[data-channel]');
		var channel = card.getAttribute('data-channel');
		var box = card.querySelector('.pdlfn-find');
		var app = channel === 'tg' ? 'Telegram' : 'Zalo';
		var wait = 60, deadline = Date.now() + wait * 1000, timer, stop = false;
		btn.disabled = true;
		box.hidden = false;
		box.innerHTML = '<div class="pdlfn-wait"><span class="pdlfn-spin"></span><div><strong>Đang chờ tin nhắn… <span data-count>' + wait + '</span>s</strong><br>Mở ' + app + ', nhắn <strong>1 tin bất kỳ cho bot</strong> ngay bây giờ (người cần nhận thông báo tự nhắn).</div><button type="button" class="button-link" data-stop>Dừng</button></div>';
		box.querySelector('[data-stop]').addEventListener('click', function () { stop = true; done('Đã dừng.'); });
		timer = setInterval(function () { var c = box.querySelector('[data-count]'); if (c) { c.textContent = Math.max(0, Math.round((deadline - Date.now()) / 1000)); } }, 1000);
		var found = {};
		function done(html) { clearInterval(timer); btn.disabled = false; if (html !== null) { box.innerHTML = html; } }
		function show() {
			var list = Object.keys(found).map(function (k) { return found[k]; });
			var html = '<p>✅ Thấy ' + list.length + ' cuộc trò chuyện — bấm <strong>Thêm</strong> người cần nhận:</p><ul class="pdlfn-found">';
			list.forEach(function (c) {
				html += '<li><div><strong>' + esc(c.name) + '</strong><small>' + esc(c.type) + (c.text ? ' · “' + esc(c.text) + '”' : '') + ' · <code>' + esc(c.id) + '</code></small></div>' +
					(c.known ? '<span class="pdlfn-pill is-ok">Đã có</span>' : '<button type="button" class="button button-primary button-small" data-use="' + esc(c.id) + '" data-name="' + esc(c.name) + '">Thêm</button>') + '</li>';
			});
			box.innerHTML = html + '</ul><p class="pdlfn-hint">Muốn thêm người khác: bấm lại nút và để người đó nhắn bot.</p>';
		}
		function poll() {
			if (stop) { return; }
			call({ op: 'find', channel: channel }).then(function (res) {
				if (stop) { return; }
				var d = (res && res.data) || {};
				if (!res || !res.success) { done('<p class="pdlfn-red">❌ ' + esc(d.message || 'Lỗi không rõ.') + '</p>'); return; }
				(d.chats || []).forEach(function (c) { found[c.id] = c; });
				if (Object.keys(found).length) { done(null); show(); return; }
				if (Date.now() < deadline - 3000) { poll(); return; }
				done('<p>⏳ Hết ' + wait + ' giây chưa thấy tin nhắn mới. Bấm lại nút rồi nhắn bot ngay trong lúc đang chờ.</p>');
			}).catch(function () {
				if (Date.now() < deadline - 3000) { setTimeout(poll, 1500); return; }
				done('<p class="pdlfn-red">❌ Mất kết nối hoặc máy chủ quá thời gian — thử lại.</p>');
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
