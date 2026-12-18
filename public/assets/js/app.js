/* Khaleefah Reload — lightweight vanilla JS (no inline handlers, CSP-friendly). */
(function () {
  'use strict';

  // Prevent double-submit on forms marked data-once and show progress text.
  document.querySelectorAll('form[data-once]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      var btn = (e && e.submitter) || form.querySelector('button[type=submit]');
      if (!btn) return;
      if (btn.dataset.busy === '1') { return; }
      // Let native validation run first.
      if (typeof form.checkValidity === 'function' && !form.checkValidity()) return;
      btn.dataset.busy = '1';
      setTimeout(function () {
        btn.disabled = true;
        if (btn.dataset.busyText) btn.textContent = btn.dataset.busyText;
      }, 10);
    });
  });

  // Confirmation prompts (forms and individual submit buttons).
  document.querySelectorAll('form[data-confirm]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (!window.confirm(form.dataset.confirm)) e.preventDefault();
    });
  });
  document.querySelectorAll('button[data-confirm]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      if (!window.confirm(btn.dataset.confirm)) e.preventDefault();
    });
  });

  // Select-all checkboxes for bulk admin actions.
  document.querySelectorAll('[data-select-all]').forEach(function (master) {
    var group = master.dataset.selectAll;
    var boxes = Array.prototype.slice.call(document.querySelectorAll('input[type=checkbox][data-select-group="' + group + '"]'));
    function syncMaster() {
      var checked = boxes.filter(function (b) { return b.checked; }).length;
      master.checked = boxes.length > 0 && checked === boxes.length;
      master.indeterminate = checked > 0 && checked < boxes.length;
    }
    master.addEventListener('change', function () {
      boxes.forEach(function (b) { b.checked = master.checked; });
      syncMaster();
    });
    boxes.forEach(function (b) { b.addEventListener('change', syncMaster); });
    syncMaster();
  });

  // Print buttons.
  document.querySelectorAll('[data-print]').forEach(function (btn) {
    btn.addEventListener('click', function () { window.print(); });
  });

  // Quick funding amount buttons.
  document.querySelectorAll('[data-amount]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var target = document.querySelector(btn.dataset.target || 'input[name=amount]');
      if (target) { target.value = btn.dataset.amount; target.focus(); }
    });
  });

  // Copy to clipboard buttons.
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var text = btn.dataset.copy;
      if (navigator.clipboard && text) {
        navigator.clipboard.writeText(text).then(function () {
          var old = btn.textContent; btn.textContent = 'Copied'; setTimeout(function () { btn.textContent = old; }, 1400);
        });
      }
    });
  });

  // Rivo checkout: poll local status and also offer "I have paid — confirm".
  var poll = document.getElementById('payment-poll');
  if (poll) {
    var url = poll.dataset.url;
    var walletUrl = poll.dataset.wallet;
    var timer = window.setInterval(function () {
      fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
        .then(function (r) { return r.json(); })
        .then(function (data) {
          if (data.status === 'successful') {
            window.clearInterval(timer);
            window.location.href = walletUrl;
          } else if (data.status === 'expired' || data.status === 'failed') {
            window.clearInterval(timer);
            window.location.reload();
          }
        })
        .catch(function () {});
    }, 5000);
  }

  // Dismiss flash messages on click.
  document.querySelectorAll('.flash').forEach(function (el) {
    el.addEventListener('click', function () { el.remove(); });
  });
})();
