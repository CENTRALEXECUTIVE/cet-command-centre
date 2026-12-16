/*
 * Phone boxes with no country picker: the system recognises where the number is
 * from and lays it out the way WhatsApp shows a contact (directors, 16 Dec 2026).
 * Mark an input with data-phone-auto="<lookup url>"; a hint line appears under it
 * ("🇺🇸 +1 (203) 274-0294 · Connecticut, United States") and on leaving the box the
 * number is tidied into that layout. The server re-reads it on save either way.
 */
(function () {
  function hintFor(input) {
    var id = input.id + '_auto_hint';
    var el = document.getElementById(id);
    if (!el) {
      el = document.createElement('div');
      el.id = id;
      el.className = 'muted';
      el.style.cssText = 'font-size:12.5px;margin:4px 0 0';
      el.setAttribute('aria-live', 'polite');
      input.insertAdjacentElement('afterend', el);
    }
    return el;
  }

  function lookup(input, tidy) {
    var v = (input.value || '').trim();
    var hint = hintFor(input);
    if (v.replace(/\D/g, '').length < 7) { hint.textContent = ''; input._phone = null; return; }
    var url = input.dataset.phoneAuto + '?n=' + encodeURIComponent(v);
    fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if ((input.value || '').trim() !== v) return; // typed on since — a newer lookup wins
        if (!d || !d.ok) {
          input._phone = null;
          hint.textContent = d && d.problem ? '⚠ ' + d.problem : '';
          hint.style.color = d && d.problem ? '#b8860b' : '';
          return;
        }
        input._phone = d;
        hint.textContent = (d.flag ? d.flag + ' ' : '') + d.display + (d.place ? ' · ' + d.place : '')
          + (d.problem ? ' — ' + d.problem : '');
        hint.style.color = d.problem ? '#b8860b' : '';
        if (tidy && !d.problem) input.value = d.display;
      })
      .catch(function () {
        // Offline / failed: don't leave the previous number's country showing.
        if ((input.value || '').trim() === v) { hint.textContent = ''; input._phone = null; }
      });
  }

  var timers = {};
  document.addEventListener('input', function (e) {
    var input = e.target;
    if (!input.dataset || !input.dataset.phoneAuto) return;
    clearTimeout(timers[input.id]);
    timers[input.id] = setTimeout(function () { lookup(input, false); }, 300);
  });
  document.addEventListener('blur', function (e) {
    var input = e.target;
    if (!input.dataset || !input.dataset.phoneAuto) return;
    clearTimeout(timers[input.id]);
    lookup(input, true);
  }, true);
  // A box cleared by script (unticking "Booking for someone else") fires no input
  // event, so drop its hint on any change of the form instead.
  document.addEventListener('change', function () {
    document.querySelectorAll('[data-phone-auto]').forEach(function (i) {
      if (!(i.value || '').trim()) { var h = document.getElementById(i.id + '_auto_hint'); if (h) h.textContent = ''; i._phone = null; }
    });
  });
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-phone-auto]').forEach(function (i) { if (i.value) lookup(i, false); });
  });
})();
