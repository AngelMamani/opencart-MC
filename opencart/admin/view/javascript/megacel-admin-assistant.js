(function () {
  var root = document.getElementById('mc-admin-assistant');

  if (!root) {
    return;
  }

  var action = root.getAttribute('data-action');
  var panel = document.getElementById('mc-admin-assistant-panel');
  var bubble = root.querySelector('.mc-admin-assistant-bubble');
  var log = root.querySelector('.mc-admin-assistant-log');
  var form = root.querySelector('.mc-admin-assistant-form');
  var input = document.getElementById('mc-admin-assistant-input');
  var history = [];
  var busy = false;
  var greeted = false;

  function addMessage(role, text) {
    var item = document.createElement('p');
    item.className = 'mc-admin-assistant-msg is-' + role;
    item.textContent = text;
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
        addMessage('model', 'Hola, soy Celeste. Puedo decirte las ventas, los pedidos pendientes y el stock, o redactar el nombre y la descripción de un producto. No cambio pedidos ni pagos.');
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
      var reply = (data && (data.reply || data.error)) || 'Ahora no pude consultar la tienda. Inténtalo de nuevo.';
      pending.textContent = reply;

      if (data && data.reply) {
        history.push({role: 'user', text: message});
        history.push({role: 'model', text: data.reply});
        history = history.slice(-6);
      }
    }).catch(function () {
      pending.textContent = 'Ahora no pude consultar la tienda. Inténtalo de nuevo.';
    }).finally(function () {
      busy = false;
      input.disabled = false;
      form.querySelector('button').disabled = false;
      input.focus();
    });
  });
})();
