// Lazy archive: when the "next" link scrolls into view, fetch that page and append its items; without JS the numbered pages still work.
(function () {
  var list = document.querySelector('[data-archive-list]');
  var next = document.querySelector('[data-archive-next]');
  if (!list || !next || !('IntersectionObserver' in window)) return;
  var busy = false;
  var io = new IntersectionObserver(function (entries) { if (entries[0].isIntersecting && !busy) load(); });
  function load() {
    var link = document.querySelector('[data-archive-next]');
    if (!link) { io.disconnect(); return; }
    busy = true;
    fetch(link.href, { headers: { 'X-Requested-With': 'fetch' } }).then(function (r) { return r.text(); }).then(function (text) {
      var doc = new DOMParser().parseFromString(text, 'text/html');
      doc.querySelectorAll('[data-archive-list] > *').forEach(function (n) { list.appendChild(document.importNode(n, true)); });
      var more = doc.querySelector('[data-archive-next]');
      if (more) { link.href = more.href; } else { link.remove(); io.disconnect(); }
      busy = false;
    }).catch(function () { busy = false; });
  }
  io.observe(next);
})();
