// Peningkatan progresif untuk form: tampilkan/sembunyikan password dan indikator kekuatan (hanya saran; aturan server tidak berubah).
(function () {
  document.querySelectorAll('[data-toggle-password]').forEach(function (btn) {
    var input = document.getElementById(btn.getAttribute('data-toggle-password'));
    if (!input) { return; }
    var icon = btn.querySelector('i');
    var label = btn.querySelector('.visually-hidden');
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      if (icon) { icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye'; }
      if (label) { label.textContent = show ? 'Hide password' : 'Show password'; }
    });
  });

  document.querySelectorAll('[data-strength-for]').forEach(function (box) {
    var input = document.getElementById(box.getAttribute('data-strength-for'));
    var text = box.querySelector('small');
    if (!input) { return; }
    function score(v) {
      if (v.length < 8) { return 0; }
      var s = 1;
      if (v.length >= 12) { s++; }
      if (/[a-z]/.test(v) && /[A-Z]/.test(v)) { s++; }
      if (/\d/.test(v) && /[^A-Za-z0-9]/.test(v)) { s++; }
      return Math.min(s, 4);
    }
    var names = ['Too short (minimum 8 characters)', 'Weak', 'Fair', 'Good', 'Strong'];
    input.addEventListener('input', function () {
      var v = input.value, s = score(v);
      box.classList.toggle('is-on', v.length > 0);
      box.setAttribute('data-level', String(s));
      if (text) { text.textContent = 'Password strength: ' + names[s]; }
    });
  });
})();
