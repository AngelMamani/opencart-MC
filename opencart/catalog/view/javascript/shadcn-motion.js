(function () {
  if (!window.Motion || !window.Motion.animateMini) {
    return;
  }

  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var ease = [0.16, 1, 0.3, 1];

  function stop(el) {
    if (el && el._shadcnMotion) {
      el._shadcnMotion.stop();
      el._shadcnMotion = null;
    }
  }

  function clear(el) {
    el.style.opacity = '';
    el.style.clipPath = '';
    el.style.transform = '';
  }

  function enter(el, kind) {
    if (!el) {
      return;
    }

    stop(el);

    var duration = reduce ? 0.12 : (kind === 'alert' ? 0.22 : 0.18);
    var keyframes = { opacity: [0, 1] };

    if (!reduce && kind === 'menu') {
      keyframes.clipPath = ['inset(10% 0 0 0 round 8px)', 'inset(0% 0 0 0 round 8px)'];
    }

    if (!reduce && kind === 'alert') {
      keyframes.transform = ['translateY(8px)', 'translateY(0px)'];
    }

    el._shadcnMotion = Motion.animateMini(el, keyframes, { duration: duration, ease: ease });
    el._shadcnMotion.finished.then(function () {
      if (kind !== 'alert') {
        clear(el);
      }
    }).catch(function () {});
  }

  function menuOf(target) {
    var root = target.closest ? target.closest('.dropdown') : null;
    return root ? root.querySelector('.dropdown-menu') : null;
  }

  document.addEventListener('show.bs.dropdown', function (event) {
    var menu = menuOf(event.target);

    if (!menu) {
      return;
    }

    menu.style.opacity = '0';
    requestAnimationFrame(function () {
      enter(menu, 'menu');
    });
  });

  document.addEventListener('hide.bs.dropdown', function (event) {
    var menu = menuOf(event.target);
    stop(menu);
    if (menu) {
      clear(menu);
    }
  });

  function bindSurfaces() {
  var menu = document.getElementById('menu');

  if (menu) {
    menu.querySelectorAll('.dropdown').forEach(function (item) {
      item.addEventListener('pointerenter', function () {
        var panel = item.querySelector('.dropdown-menu');

        if (!panel || !window.matchMedia('(min-width: 960px)').matches) {
          return;
        }

        enter(panel, 'menu');
      });
      item.addEventListener('pointerleave', function () {
        var panel = item.querySelector('.dropdown-menu');
        stop(panel);
        if (panel) {
          clear(panel);
        }
      });
    });
  }

  var alerts = document.getElementById('alert');

  if (alerts) {
    new MutationObserver(function (records) {
      records.forEach(function (record) {
        record.addedNodes.forEach(function (node) {
          if (node.nodeType === 1 && node.classList.contains('alert')) {
            enter(node, 'alert');
          }
        });
      });
    }).observe(alerts, { childList: true });
  }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bindSurfaces);
  } else {
    bindSurfaces();
  }
})();
