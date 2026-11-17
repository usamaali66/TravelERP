/*
 * Booking form: passenger blocks follow the count, the money box previews the figures (the server
 * recomputes them on save), returning-customer suggestions, route preview, method → source
 * suggestion and the Flight Details editor.
 */
(function () {
  'use strict';
  var form = document.getElementById('booking-form');
  if (!form) { return; }

  var anim = window.YF && YF.anim;
  var rates = JSON.parse(form.getAttribute('data-rates') || '{}');
  var methodSource = JSON.parse(form.getAttribute('data-method-source') || '{}');
  var list = document.getElementById('passenger-list');
  var template = document.getElementById('passenger-template');
  var countInput = document.getElementById('passengers_count');

  /* ---------- Money in integer pennies (no float drift in the preview) ---------- */
  function pennies(value) {
    var text = String(value == null ? '' : value).replace(/[^0-9.\-]/g, '');
    if (text === '' || text === '-' || text === '.') { return 0; }
    var parts = text.split('.');
    var whole = parseInt(parts[0] || '0', 10) || 0;
    var frac = ((parts[1] || '') + '00').slice(0, 3);
    var cents = Math.abs(whole) * 100 + parseInt(frac.slice(0, 2), 10) + (parseInt(frac[2], 10) >= 5 ? 1 : 0);
    return text.charAt(0) === '-' ? -cents : cents;
  }
  function format(cents) {
    var negative = cents < 0;
    cents = Math.abs(Math.round(cents));
    var whole = Math.floor(cents / 100).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
    return 'GBP ' + (negative ? '-' : '') + whole + '.' + ('0' + (cents % 100)).slice(-2);
  }
  function field(name) { return form.querySelector('[name="' + name + '"]'); }
  function value(name) { var el = field(name); return el ? el.value : ''; }

  /* ---------- Passenger blocks ---------- */
  function renumber() {
    list.querySelectorAll('[data-passenger]').forEach(function (block, i) {
      block.querySelector('.passenger-number').textContent = 'Passenger ' + (i + 1);
      block.querySelectorAll('[name^="passengers["]').forEach(function (input) {
        input.name = input.name.replace(/^passengers\[[^\]]*\]/, 'passengers[' + i + ']');
      });
    });
  }

  function syncPassengers() {
    var wanted = Math.max(1, Math.min(20, parseInt(countInput.value, 10) || 1));
    var blocks = list.querySelectorAll('[data-passenger]');
    for (var i = blocks.length; i < wanted; i++) {
      var html = template.innerHTML.replace(/__INDEX__/g, String(i));
      var holder = document.createElement('div');
      holder.innerHTML = html.trim();
      var block = holder.firstElementChild;
      // New blocks copy the title and surname of the first passenger as a convenience.
      list.appendChild(block);
      if (anim) { anim.restart(block, 'expand-in'); }
    }
    for (var j = blocks.length - 1; j >= wanted; j--) {
      (function (block) {
        if (anim && !anim.isOff()) {
          block.style.transition = 'opacity 200ms, transform 200ms';
          block.style.opacity = '0';
          block.style.transform = 'translateY(-8px)';
          setTimeout(function () { block.remove(); renumber(); recalc(); }, 200);
        } else { block.remove(); }
      })(blocks[j]);
    }
    renumber();
    recalc();
  }

  /* ---------- Money box ---------- */
  var outputs = {};
  form.querySelectorAll('[data-out]').forEach(function (el) { outputs[el.getAttribute('data-out')] = el; });

  function currentRate() {
    var override = field('exchange_rate_override');
    if (override && override.value !== '' && parseFloat(override.value) > 0) { return override.value; }
    var currency = value('supplier_cost_currency') || 'GBP';
    return rates[currency];
  }

  function recalc() {
    var sale = 0, card = 0;
    list.querySelectorAll('[data-passenger]').forEach(function (block) {
      var get = function (f) { var el = block.querySelector('[data-pax="' + f + '"]'); return el ? pennies(el.value) : 0; };
      var total = get('fare') + get('admin_fees') + get('additional_taxes');
      sale += total;
      card += get('card_charges_deduction');
      var label = block.querySelector('[data-passenger-total]');
      if (label) { label.textContent = total ? '· ' + format(total) : ''; }
    });

    var currency = value('supplier_cost_currency') || 'GBP';
    var rate = currentRate();
    var rateLine = form.querySelector('[data-rate-line]');
    var costCents = 0;
    if (rate === null || rate === undefined) {
      rateLine.innerHTML = '<span class="text-danger">No exchange rate for ' + currency + '. Add one in Exchange rates.</span>';
    } else {
      costCents = Math.round(pennies(value('supplier_cost_amount')) * parseFloat(rate));
      rateLine.textContent = currency === 'GBP' ? 'Supplier cost is in GBP.' : '1 ' + currency + ' = ' + rate + ' GBP';
    }

    var received = form.getAttribute('data-creating') === '1' ? pennies(value('received_now')) : pennies(form.getAttribute('data-received'));
    var figures = { sale: sale, cost: costCents, card: card, profit: sale - costCents - card, received: received, remaining: sale - received };

    Object.keys(figures).forEach(function (key) {
      if (!outputs[key]) { return; }
      var text = format(figures[key]);
      if (anim) { anim.tick(outputs[key], text); } else { outputs[key].textContent = text; }
      outputs[key].classList.toggle('text-danger', (key === 'profit' || key === 'remaining') && figures[key] < 0);
    });

    // Full payment: received now follows the sale price.
    var full = form.querySelector('[data-payment-type][value="full"]');
    var receivedInput = field('received_now');
    if (full && full.checked && receivedInput && document.activeElement !== receivedInput) {
      receivedInput.value = (sale / 100).toFixed(2);
    }
  }

  /* ---------- Route preview ---------- */
  function updateRoute() {
    var from = value('departure_airport').trim();
    var to = value('destination').trim();
    form.querySelector('[data-route-from]').textContent = from || 'From';
    form.querySelector('[data-route-to]').textContent = to || 'To';
    var preview = form.querySelector('.route-preview');
    var ready = from !== '' && to !== '';
    if (ready && !preview.classList.contains('is-ready') && anim) {
      var line = preview.querySelector('[data-route-line]');
      line.classList.remove('is-in');
      line.setAttribute('data-draw', '');
      anim.refresh(preview);
    }
    preview.classList.toggle('is-ready', ready);
  }

  /* ---------- Returning-customer suggestions ---------- */
  var suggestUrl = form.getAttribute('data-suggest-url');
  var box = form.querySelector('.suggest-list');
  var timer = null;
  var picked = document.getElementById('customer-picked');

  function pick(customer) {
    ['name', 'phone', 'email', 'post_code'].forEach(function (key) {
      var target = field(key === 'name' ? 'customer_name' : key);
      if (target && customer[key]) { target.value = customer[key]; }
    });
    if (customer.title && field('title')) { field('title').value = customer.title; }
    document.getElementById('customer_id').value = customer.id;
    box.hidden = true;
    picked.hidden = false;
    if (anim) { anim.restart(picked, 'expand-in'); }
  }

  function suggest(term) {
    clearTimeout(timer);
    if (term.trim().length < 2) { box.hidden = true; return; }
    timer = setTimeout(function () {
      YF.request(suggestUrl + '?q=' + encodeURIComponent(term)).then(function (res) {
        var items = (res.data && res.data.data) || [];
        box.innerHTML = '';
        items.forEach(function (customer) {
          var option = document.createElement('button');
          option.type = 'button';
          option.className = 'suggest-item';
          option.setAttribute('role', 'option');
          option.textContent = customer.label;
          option.addEventListener('click', function () { pick(customer); });
          box.appendChild(option);
        });
        box.hidden = items.length === 0;
      });
    }, 280);
  }

  form.querySelectorAll('[data-suggest]').forEach(function (input) {
    input.addEventListener('input', function () {
      document.getElementById('customer_id').value = '';
      picked.hidden = true;
      suggest(input.value);
    });
  });
  document.addEventListener('click', function (e) { if (!e.target.closest('.suggest-wrap') && !e.target.closest('[data-suggest]')) { box.hidden = true; } });
  var unlink = document.getElementById('customer-unlink');
  if (unlink) { unlink.addEventListener('click', function () { document.getElementById('customer_id').value = ''; picked.hidden = true; }); }

  /* ---------- Method suggests a source; supplier suggests a currency ---------- */
  var method = form.querySelector('[data-method]');
  var source = form.querySelector('[data-source]');
  if (method && source) {
    method.addEventListener('change', function () { if (methodSource[method.value]) { source.value = methodSource[method.value]; } });
  }
  var supplier = form.querySelector('[data-supplier]');
  if (supplier) {
    supplier.addEventListener('change', function () {
      var currency = supplier.options[supplier.selectedIndex].getAttribute('data-currency');
      if (currency && field('supplier_cost_currency')) { field('supplier_cost_currency').value = currency; recalc(); }
    });
  }

  /* ---------- Flight Details editor (Quill, served locally) ---------- */
  var editorEl = document.getElementById('flight-details-editor');
  var hidden = document.getElementById('flight_details');
  if (editorEl && window.Quill) {
    var quill = new Quill(editorEl, {
      theme: 'snow',
      placeholder: 'Itinerary, baggage, check-in notes…',
      modules: { toolbar: { container: [[{ header: [2, 3, 4, false] }], ['bold', 'italic', 'underline'], [{ list: 'ordered' }, { list: 'bullet' }], ['link', 'image'], ['clean']], handlers: { image: uploadImage } } }
    });

    /* Images go through the document storage (category flight_details), never inline base64. */
    function uploadImage() {
      var url = editorEl.getAttribute('data-image-url');
      if (!url) { YF.toast('Save the booking first, then add images to the Flight Details.', 'error'); return; }
      var picker = document.createElement('input');
      picker.type = 'file';
      picker.accept = 'image/png,image/jpeg,image/webp,image/gif';
      picker.addEventListener('change', function () {
        if (!picker.files.length) { return; }
        var data = new FormData();
        data.append('image', picker.files[0]);
        YF.request(url, { method: 'POST', body: data }).then(function (res) {
          if (!res.ok) { YF.toast((res.data && res.data.message) || 'The image could not be uploaded.', 'error'); return; }
          var range = quill.getSelection(true);
          quill.insertEmbed(range ? range.index : quill.getLength(), 'image', res.data.url, 'user');
        });
      });
      picker.click();
    }
    // Pasted images are uploaded too instead of being stored inline.
    quill.root.addEventListener('paste', function (e) {
      var items = (e.clipboardData && e.clipboardData.files) || [];
      if (items.length && /^image\//.test(items[0].type)) { e.preventDefault(); YF.toast('Use the image button to add pictures.'); }
    });
    form.addEventListener('submit', function () {
      var html = quill.root.innerHTML;
      hidden.value = quill.getText().trim() === '' && html.indexOf('<img') === -1 ? '' : html;
    });
  }

  /* ---------- Wiring ---------- */
  form.addEventListener('input', function (e) {
    if (e.target.matches('[data-pax], [data-money], [data-rate-override]')) { recalc(); }
    if (e.target.matches('[data-route]')) { updateRoute(); }
  });
  form.addEventListener('change', function (e) {
    if (e.target.matches('[data-cost-currency], [data-payment-type]')) { recalc(); }
  });
  countInput.addEventListener('input', syncPassengers);
  countInput.addEventListener('change', syncPassengers);

  // On save the plane flies off with the toast (the server redirect shows it).
  form.addEventListener('submit', function () { renumber(); });

  updateRoute();
  recalc();
})();
