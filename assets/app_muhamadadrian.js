// Interaksi KostKu: dialog konfirmasi, pratinjau foto, format harga, penghitung huruf, dan pelindung perubahan.
(function () {
  'use strict';
  var MAX_BYTES = 5 * 1024 * 1024;

  // ── Dialog konfirmasi (form dengan atribut data-confirm) ──
  var dlg = null, pendingForm = null;
  function ensureDialog() {
    if (dlg || typeof HTMLDialogElement === 'undefined') return dlg;
    dlg = document.createElement('dialog');
    dlg.className = 'confirm';
    dlg.setAttribute('aria-labelledby', 'confirm-title');
    dlg.innerHTML = '<form method="dialog"><div class="confirm-body"><h2 id="confirm-title">Yakin?</h2><p id="confirm-text"></p></div>' +
      '<div class="confirm-actions"><button type="submit" value="cancel" class="btn ghost">Batal</button><button type="submit" value="ok" class="btn danger" id="confirm-ok">Ya</button></div></form>';
    document.body.appendChild(dlg);
    dlg.addEventListener('close', function () {
      if (dlg.returnValue === 'ok' && pendingForm) { var f = pendingForm; pendingForm = null; f.__confirmed = true; f.requestSubmit ? f.requestSubmit() : f.submit(); }
      pendingForm = null;
    });
    return dlg;
  }
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    var msg = form.getAttribute && form.getAttribute('data-confirm');
    if (!msg || form.__confirmed) return;
    ev.preventDefault();
    var d = ensureDialog();
    if (!d) { if (window.confirm(msg)) { form.__confirmed = true; form.submit(); } return; }
    pendingForm = form;
    d.querySelector('#confirm-text').textContent = msg;
    d.querySelector('#confirm-ok').textContent = form.getAttribute('data-confirm-ok') || 'Ya, lanjutkan';
    d.returnValue = '';
    d.showModal();
  }, true);

  // ── Cek ukuran foto, pratinjau, dan kirim otomatis untuk tombol "Ganti foto" ──
  document.addEventListener('change', function (ev) {
    var input = ev.target;
    if (!input.matches || !input.matches('input[type="file"]')) return;
    var files = Array.prototype.slice.call(input.files || []);
    if (files.some(function (f) { return f.size > MAX_BYTES; })) {
      window.alert('Setiap foto maksimal 5 MB. Silakan pilih ulang.');
      input.value = ''; files = [];
      var t0 = input.getAttribute('data-preview'); if (t0) { var b = document.querySelector(t0); if (b) b.innerHTML = ''; }
      return;
    }
    var target = input.getAttribute('data-preview');
    if (target) {
      var box = document.querySelector(target);
      if (box) {
        box.innerHTML = '';
        files.slice(0, 15).forEach(function (f) {
          var img = document.createElement('img'); img.alt = f.name; img.src = URL.createObjectURL(f);
          img.onload = function () { URL.revokeObjectURL(img.src); };
          box.appendChild(img);
        });
      }
    }
    if (input.hasAttribute('data-autosubmit') && files.length && input.form) input.form.submit();
  });

  // ── Harga: tampilkan titik ribuan saat mengetik ──
  document.addEventListener('input', function (ev) {
    var el = ev.target;
    if (el.matches && el.matches('input[data-money]')) {
      var digits = el.value.replace(/\D+/g, '').slice(0, 9);
      el.value = digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }
    if (el.matches && el.matches('input[data-counter]')) {
      var out = document.querySelector(el.getAttribute('data-counter'));
      if (out) out.textContent = el.value.length + '/' + (el.maxLength > 0 ? el.maxLength : '');
    }
  });

  // ── Cegah klik ganda saat menyimpan ──
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (ev.defaultPrevented || !form.classList || !form.classList.contains('js-busy')) return;
    form.__saving = true;
    setTimeout(function () {
      form.querySelectorAll('button:not([type]),button[type="submit"]').forEach(function (b) { b.disabled = true; b.textContent = 'Menyimpan…'; });
    }, 0);
  });

  // ── Setelah tombol Kembali browser: muat ulang agar tombol tidak tertinggal "Menyimpan…" ──
  window.addEventListener('pageshow', function (e) { if (e.persisted && document.querySelector('.js-busy')) location.reload(); });

  // ── Peringatkan jika meninggalkan formulir yang sudah diubah tapi belum disimpan ──
  var guarded = document.querySelector('form[data-dirty-guard]');
  if (guarded) {
    var dirty = false;
    guarded.addEventListener('input', function () { dirty = true; });
    guarded.addEventListener('change', function () { dirty = true; });
    window.addEventListener('beforeunload', function (e) {
      if (dirty && !guarded.__saving) { e.preventDefault(); e.returnValue = ''; }
    });
  }
})();
