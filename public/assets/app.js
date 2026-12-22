// Vanilla JS: UTM builder preview + copy-short-link buttons.
(function () {
  var dest = document.getElementById('destination');
  var out = document.getElementById('utm-preview');
  function sync() {
    if (!dest || !out) return;
    var url = dest.value.trim();
    var params = [];
    ['source', 'medium', 'campaign', 'term', 'content'].forEach(function (k) {
      var el = document.getElementById('utm_' + k);
      if (el && el.value.trim()) params.push('utm_' + k + '=' + encodeURIComponent(el.value.trim()));
    });
    out.textContent = url ? url + (params.length ? (url.indexOf('?') >= 0 ? '&' : '?') + params.join('&') : '') : '';
  }
  if (dest) {
    dest.addEventListener('input', sync);
    ['source', 'medium', 'campaign', 'term', 'content'].forEach(function (k) {
      var el = document.getElementById('utm_' + k);
      if (el) el.addEventListener('input', sync);
    });
    sync();
  }
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var text = btn.getAttribute('data-copy');
      if (navigator.clipboard) navigator.clipboard.writeText(text).then(function () { btn.textContent = 'Copied'; });
    });
  });
})();
