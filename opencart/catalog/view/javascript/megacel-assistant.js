(function () {
  var root = document.getElementById('mc-assistant');

  if (!root) {
    return;
  }

  var action = root.getAttribute('data-action');
  var panel = document.getElementById('mc-assistant-panel');
  var bubble = root.querySelector('.mc-assistant-bubble');
  var log = root.querySelector('.mc-assistant-log');
  var form = root.querySelector('.mc-assistant-form');
  var input = document.getElementById('mc-assistant-input');
  var history = [];
  var busy = false;
  var greeted = false;

  function fit() {
    var header = document.querySelector('header');
    var narrow = window.innerWidth <= 640;
    var gap = 12;
    var offset = 96;

    if (header) {
      offset = Math.max(gap, Math.ceil(header.getBoundingClientRect().bottom) + gap);
    }

    root.style.top = offset + 'px';
    root.style.right = (narrow ? 12 : 20) + 'px';
    root.style.bottom = (narrow ? 12 : 20) + 'px';
  }

  fit();
  window.addEventListener('resize', fit);

  if (window.ResizeObserver) {
    var header = document.querySelector('header');

    if (header) {
      new ResizeObserver(fit).observe(header);
    }
  }

  function linkText(parent, text) {
    var pattern = /(https?:\/\/[^\s]+)/g;
    var last = 0;
    var match;

    while ((match = pattern.exec(text))) {
      parent.appendChild(document.createTextNode(text.slice(last, match.index)));

      var url = match[1].replace(/[),.;]+$/, '');
      var allowed = url.indexOf(location.origin) === 0 || url.indexOf('https://wa.me/') === 0;

      if (allowed) {
        var link = document.createElement('a');
        link.href = url;
        link.textContent = 'Ver producto';
        link.target = '_blank';
        link.rel = 'noopener';
        parent.appendChild(link);
        parent.appendChild(document.createTextNode(match[1].slice(url.length)));
      } else {
        parent.appendChild(document.createTextNode(match[1]));
      }

      last = match.index + match[1].length;
    }

    parent.appendChild(document.createTextNode(text.slice(last)));
  }

  function addMessage(role, text) {
    var item = document.createElement('p');
    item.className = 'mc-assistant-msg is-' + role;
    linkText(item, text);
    log.appendChild(item);
    log.scrollTop = log.scrollHeight;
    return item;
  }

  function setOpen(open) {
    panel.hidden = !open;
    bubble.setAttribute('aria-expanded', open ? 'true' : 'false');

    if (open) {
      panel.classList.add('is-open');

      if (!greeted) {
        greeted = true;
        addMessage('model', 'Hola, soy Celeste, la asistente de Mega Cel. Dime qué equipo buscas y te oriento con el precio, la disponibilidad y el envío.');
      }

      input.focus();
    } else {
      panel.classList.remove('is-open');
      bubble.focus();
    }
  }

  bubble.addEventListener('click', function () {
    setOpen(panel.hidden);
  });

  root.querySelector('[data-mc-close]').addEventListener('click', function () {
    setOpen(false);
  });

  document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape' && !panel.hidden) {
      setOpen(false);
    }
  });

  form.addEventListener('submit', function (event) {
    event.preventDefault();

    var message = input.value.trim();

    if (!message || busy) {
      return;
    }

    addMessage('user', message);
    input.value = '';
    busy = true;
    input.disabled = true;
    form.querySelector('button').disabled = true;

    var pending = addMessage('model', 'escribiendo...');

    var body = new URLSearchParams();
    body.set('message', message);
    body.set('history', JSON.stringify(history));

    fetch(action, {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'},
      body: body.toString(),
      credentials: 'same-origin'
    }).then(function (response) {
      return response.json();
    }).then(function (data) {
      var reply = (data && (data.reply || data.error)) || 'Ahora no pude consultar el catálogo. Inténtalo de nuevo o escríbenos al 963 100 669.';
      pending.textContent = '';
      linkText(pending, reply);

      if (data && data.reply) {
        history.push({role: 'user', text: message});
        history.push({role: 'model', text: data.reply});
        history = history.slice(-8);
      }
    }).catch(function () {
      pending.textContent = 'Ahora no pude consultar el catálogo. Inténtalo de nuevo o escríbenos al 963 100 669.';
    }).finally(function () {
      busy = false;
      input.disabled = false;
      form.querySelector('button').disabled = false;
      input.focus();
      log.scrollTop = log.scrollHeight;
    });
  });
})();
