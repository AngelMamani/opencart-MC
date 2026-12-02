(function () {
  function paint() {
    if (!window.lucide || !document.querySelector('i[data-lucide], span[data-lucide]')) {
      return;
    }

    window.lucide.createIcons();
  }

  function watch() {
    var root = document.getElementById('container') || document.body;

    new MutationObserver(function () {
      paint();
    }).observe(root, { childList: true, subtree: true });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      paint();
      watch();
    });
  } else {
    paint();
    watch();
  }
})();
