/* MikroTik Monitor — JS utama (tanpa dependensi selain Bootstrap & SweetAlert2) */
(function () {
  'use strict';

  var meta = function (n) { var e = document.querySelector('meta[name="' + n + '"]'); return e ? e.content : ''; };
  window.App = window.App || {};

  /* ---- CSRF (token ada di meta; selalu diperbarui dari respons) ---- */
  App.csrf = function () { return { name: meta('csrf-name'), hash: meta('csrf-hash') }; };
  App.setCsrf = function (hash) {
    if (!hash) return;
    var m = document.querySelector('meta[name="csrf-hash"]'); if (m) m.content = hash;
    document.querySelectorAll('input[name="' + meta('csrf-name') + '"]').forEach(function (i) { i.value = hash; });
  };

  /* ---- fetch helper (JSON) ---- */
  App.post = function (url, data) {
    var c = App.csrf(), body = new URLSearchParams();
    Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
    body.append(c.name, c.hash);
    return fetch(url, { method: 'POST', body: body, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) { var h = r.headers.get('X-CSRF-TOKEN'); if (h) App.setCsrf(h); return r.json().catch(function () { return { ok: false, message: 'Respons tidak valid (HTTP ' + r.status + ').' }; }); });
  };
  App.get = function (url) {
    return fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
      .then(function (r) {
        if (r.status === 401) { location.href = document.baseURI + 'login'; return { ok: false, message: 'Sesi berakhir.' }; }
        return r.json().catch(function () { return { ok: false, message: 'Respons tidak valid (HTTP ' + r.status + ').' }; });
      });
  };

  /* ---- Format ---- */
  App.bps = function (b) {
    b = +b || 0; var u = ['bps', 'Kbps', 'Mbps', 'Gbps', 'Tbps'], i = 0;
    while (b >= 1000 && i < u.length - 1) { b /= 1000; i++; }
    return b.toLocaleString('id-ID', { maximumFractionDigits: i ? 2 : 0 }) + ' ' + u[i];
  };
  App.bytes = function (b) {
    b = +b || 0; var u = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'], i = 0;
    while (b >= 1024 && i < u.length - 1) { b /= 1024; i++; }
    return b.toLocaleString('id-ID', { maximumFractionDigits: i ? 2 : 0 }) + ' ' + u[i];
  };
  App.esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };

  /* ---- SweetAlert2: toast & konfirmasi ---- */
  var Toast = null;
  App.toast = function (type, msg) {
    if (!window.Swal) return;
    Toast = Toast || Swal.mixin({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3500, timerProgressBar: false });
    Toast.fire({ icon: type, title: msg });
  };
  App.confirm = function (opts) {
    return Swal.fire({
      title: opts.title || 'Anda yakin?', text: opts.text || '', html: opts.html || undefined, icon: opts.icon || 'warning',
      showCancelButton: true, confirmButtonText: opts.ok || 'Ya, lanjutkan', cancelButtonText: opts.cancel || 'Batal', reverseButtons: true,
      focusCancel: !!opts.danger, customClass: { confirmButton: opts.danger ? 'swal-danger' : '' },
      input: opts.input || undefined, inputLabel: opts.inputLabel || undefined, inputPlaceholder: opts.inputPlaceholder || undefined,
      inputAttributes: opts.inputAttributes || undefined, inputValue: opts.inputValue !== undefined ? opts.inputValue : undefined, inputValidator: opts.inputValidator || undefined
    });
  };

  document.addEventListener('DOMContentLoaded', function () {
    /* Flash message -> SweetAlert */
    var f = document.getElementById('flash-data');
    if (f && f.dataset.type && f.dataset.msg) {
      var t = f.dataset.type;
      if (t === 'error') Swal.fire({ icon: 'error', title: 'Gagal', text: f.dataset.msg, confirmButtonText: 'Mengerti' });
      else App.toast(t === 'warning' ? 'warning' : 'success', f.dataset.msg);
    }

    /* Konfirmasi form:  <form data-confirm="Pesan" data-confirm-ok="Ya" data-confirm-icon="warning" data-danger> */
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (!form.matches || !form.matches('form[data-confirm]') || form.dataset.confirmed === '1') return;
      e.preventDefault();
      var opts = {
        title: form.dataset.confirmTitle || 'Konfirmasi', text: form.dataset.confirm, ok: form.dataset.confirmOk,
        icon: form.dataset.confirmIcon || 'warning', danger: form.hasAttribute('data-danger')
      };
      if (form.hasAttribute('data-ask-password')) {
        opts.input = 'password'; opts.inputLabel = 'Masukkan password Anda untuk konfirmasi';
        opts.inputAttributes = { autocomplete: 'current-password' };
        opts.inputValidator = function (v) { if (!v) return 'Password wajib diisi'; };
      }
      App.confirm(opts).then(function (r) {
        if (!r.isConfirmed) return;
        if (form.hasAttribute('data-ask-password')) {
          var h = form.querySelector('input[name="password"]');
          if (!h) { h = document.createElement('input'); h.type = 'hidden'; h.name = 'password'; form.appendChild(h); }
          h.value = r.value;
        }
        form.dataset.confirmed = '1';
        form.submit();
      });
    });

    /* Cegah kirim ganda */
    document.addEventListener('submit', function (e) {
      var form = e.target;
      if (e.defaultPrevented || !form.matches || !form.matches('form')) return;
      var b = form.querySelector('button[type=submit]:not([data-no-lock])');
      if (b) setTimeout(function () { b.disabled = true; }, 0);
    });

    /* Pilihan jumlah baris per halaman (tabel server-side) */
    document.addEventListener('change', function (e) {
        var sel = e.target.closest ? e.target.closest('select[data-per-page]') : null;
        if (!sel) return;
        var u = new URL(location.href); u.searchParams.set('per_page', sel.value); u.searchParams.delete('page'); location.href = u.toString();
    });

    /* Sidebar mobile */
    var tg = document.getElementById('sideToggle'), bd = document.getElementById('sideBackdrop');
    if (tg) tg.addEventListener('click', function () { document.body.classList.toggle('side-open'); });
    if (bd) bd.addEventListener('click', function () { document.body.classList.remove('side-open'); });

    /* Dark mode */
    var tb = document.getElementById('themeToggle');
    var sync = function () {
      var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
      document.querySelectorAll('#themeToggle i, .theme-toggle i').forEach(function (i) { i.className = 'bi bi-' + (dark ? 'sun' : 'moon-stars'); });
      document.dispatchEvent(new CustomEvent('themechange', { detail: { dark: dark } }));
    };
    document.querySelectorAll('#themeToggle, .theme-toggle').forEach(function (b) {
      b.addEventListener('click', function () {
        var n = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-bs-theme', n);
        try { localStorage.setItem('theme', n); } catch (e) {}
        sync();
      });
    });
    sync();

    /* Salin ke clipboard: <button data-copy="#selector"> */
    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-copy]'); if (!b) return;
      var src = document.querySelector(b.dataset.copy); if (!src) return;
      var txt = src.value !== undefined && src.tagName !== 'PRE' && src.tagName !== 'DIV' ? src.value : src.textContent;
      (navigator.clipboard ? navigator.clipboard.writeText(txt.trim()) : Promise.reject()).then(function () { App.toast('success', 'Disalin ke clipboard'); }, function () { App.toast('error', 'Gagal menyalin'); });
    });
  });

  /* ---- PWA: service worker + tombol "Pasang aplikasi" ---- */
  (function () {
    var base = meta('app-base') || document.baseURI;
    var standalone = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true;
    if ('serviceWorker' in navigator && (location.protocol === 'https:' || location.hostname === 'localhost' || location.hostname === '127.0.0.1')) {
      window.addEventListener('load', function () { navigator.serviceWorker.register(base + 'sw.js', { scope: base }).catch(function () {}); });
    }
    var deferred = null, btn = function () { return document.getElementById('btnInstall'); };
    var isIOS = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    window.addEventListener('beforeinstallprompt', function (e) {
      e.preventDefault(); deferred = e;
      var b = btn(); if (b && !standalone) b.classList.remove('d-none');
    });
    window.addEventListener('appinstalled', function () {
      deferred = null; var b = btn(); if (b) b.classList.add('d-none'); App.toast('success', 'Aplikasi berhasil dipasang');
    });
    document.addEventListener('DOMContentLoaded', function () {
      var b = btn(); if (!b || standalone) return;
      if (isIOS && !deferred) b.classList.remove('d-none');
      b.addEventListener('click', function () {
        if (deferred) {
          deferred.prompt();
          deferred.userChoice.then(function () { deferred = null; b.classList.add('d-none'); });
        } else if (isIOS) {
          Swal.fire({ icon: 'info', title: 'Pasang di iPhone/iPad', html: '<div class="text-start small">Buka lewat <b>Safari</b>, ketuk tombol <b>Bagikan</b> <i class="bi bi-box-arrow-up"></i>, lalu pilih <b>Tambah ke Layar Utama</b>.</div>', confirmButtonText: 'Mengerti' });
        }
      });
    });
    // warna bar status mengikuti tema
    document.addEventListener('themechange', function (e) {
      var m = document.querySelector('meta[name="theme-color"]'); if (m) m.content = e.detail.dark ? '#08101f' : '#0f2a5c';
    });
  })();

  /* ---- Grafik: konfigurasi bersama Chart.js ---- */
  App.chartColors = function () {
    var s = getComputedStyle(document.documentElement);
    return { grid: s.getPropertyValue('--chart-grid').trim(), text: s.getPropertyValue('--chart-text').trim(), rx: s.getPropertyValue('--c-rx').trim(), tx: s.getPropertyValue('--c-tx').trim() };
  };
  App.lineChart = function (canvas, cfg) {
    var c = App.chartColors();
    var ch = new Chart(canvas, {
      type: 'line',
      data: { labels: [], datasets: cfg.datasets.map(function (d) {
        return Object.assign({ borderWidth: 2, pointRadius: 0, pointHoverRadius: 3, tension: .25, fill: true, spanGaps: true }, d);
      }) },
      options: {
        responsive: true, maintainAspectRatio: false, animation: false, interaction: { mode: 'index', intersect: false },
        plugins: { legend: { display: cfg.datasets.length > 1, labels: { color: c.text, boxWidth: 10, usePointStyle: true } },
          tooltip: { callbacks: { label: function (x) { return ' ' + x.dataset.label + ': ' + (cfg.fmt ? cfg.fmt(x.parsed.y) : x.parsed.y); } } } },
        scales: {
          x: { ticks: { color: c.text, maxTicksLimit: 8, maxRotation: 0 }, grid: { display: false } },
          y: { beginAtZero: true, suggestedMax: cfg.max, max: cfg.hardMax, ticks: { color: c.text, callback: function (v) { return cfg.fmt ? cfg.fmt(v) : v; } }, grid: { color: c.grid } }
        }
      }
    });
    document.addEventListener('themechange', function () {
      var k = App.chartColors();
      ch.options.scales.x.ticks.color = k.text; ch.options.scales.y.ticks.color = k.text; ch.options.scales.y.grid.color = k.grid;
      if (ch.options.plugins.legend.labels) ch.options.plugins.legend.labels.color = k.text;
      (cfg.themed || []).forEach(function (t) { ch.data.datasets[t.i].borderColor = k[t.key]; ch.data.datasets[t.i].backgroundColor = App.alpha(k[t.key], .12); });
      ch.update('none');
    });
    return ch;
  };
  App.alpha = function (col, a) {
    col = (col || '').trim();
    if (col[0] === '#') {
      if (col.length === 4) col = '#' + col[1] + col[1] + col[2] + col[2] + col[3] + col[3];
      var r = parseInt(col.substr(1, 2), 16), g = parseInt(col.substr(3, 2), 16), b = parseInt(col.substr(5, 2), 16);
      return 'rgba(' + r + ',' + g + ',' + b + ',' + a + ')';
    }
    return col;
  };
})();
