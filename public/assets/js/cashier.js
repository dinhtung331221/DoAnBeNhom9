(function () {
  'use strict';
  var sessionData = document.getElementById('cashierSessions');
  var sessions = JSON.parse(sessionData.textContent);
  var list = document.querySelector('[data-cashier-session-list]');
  var search = document.querySelector('[data-cashier-search]');
  var selected = null;
  var quote = null;
  var submitting = false;
  var refreshing = false;
  var methodLabels = {tien_mat: 'tiền mặt', chuyen_khoan: 'chuyển khoản', the_ngan_hang: 'thẻ', vi_dien_tu: 'ví điện tử'};
  function money(value) { return Number(value || 0).toLocaleString('vi-VN') + 'đ'; }
  function text(selector, value) { var node = document.querySelector(selector); if (node) node.textContent = value; }
  function updateReferenceField() {
    document.querySelector('[data-reference-field]').hidden =
      document.querySelector('[name="payment_method"]:checked').value !== 'chuyen_khoan';
  }
  document.querySelectorAll('[name="payment_method"]').forEach(function (input) {
    input.addEventListener('change', updateReferenceField);
  });
  function markSelection() {
    list.querySelectorAll('[data-session-id]').forEach(function (button) {
      button.classList.toggle('is-active', !!selected && Number(button.dataset.sessionId) === selected.session_id);
    });
  }
  function selectSession(id) {
    selected = sessions.find(function (session) { return session.session_id === Number(id); }) || null;
    markSelection();
    document.querySelector('[data-cashier-empty]').classList.toggle('is-hidden', !!selected);
    document.querySelector('[data-cashier-content]').classList.toggle('is-hidden', !selected);
    if (!selected) return;
    quote = { subtotal: Number(selected.invoice_subtotal), discount: Number(selected.discount), total: Number(selected.invoice_total), paid: Number(selected.paid_amount), remaining: Number(selected.remaining), promotion: null, promotion_code: selected.promotion_code, invoice_status: selected.invoice_status };

    text('[data-bill-session]', selected.ma_phien);
    text('[data-bill-table]', selected.ten_ban);
    text('[data-bill-meta]', (selected.khu_vuc || 'Chưa phân khu') + ' · ' + selected.order_count + ' đơn · mở lúc ' + new Date(selected.thoi_gian_bat_dau.replace(' ', 'T')).toLocaleTimeString('vi-VN', {hour:'2-digit', minute:'2-digit'}));
    var body = document.querySelector('[data-bill-items]'); body.innerHTML = '';
    selected.items.forEach(function (item) {
      var row = document.createElement('tr');
      row.innerHTML = '<td><strong></strong><small></small></td><td></td><td></td><td><strong></strong></td>';
      row.children[0].querySelector('strong').textContent = item.ten_san_pham_snapshot;
      row.children[0].querySelector('small').textContent = (item.ten_size_snapshot ? 'Size ' + item.ten_size_snapshot : '') + (item.ghi_chu ? ' · ' + item.ghi_chu : '');
      row.children[1].textContent = item.so_luong; row.children[2].textContent = money(item.don_gia); row.children[3].querySelector('strong').textContent = money(item.thanh_tien); body.appendChild(row);
    });
    document.querySelector('[data-promotion-code]').value = selected.promotion_code || '';
    document.querySelector('[data-promotion-code]').disabled = quote.paid > 0 || !!selected.requested_method;
    document.querySelector('[data-apply-promotion]').disabled = quote.paid > 0 || !!selected.requested_method;
    text('[data-promotion-result]', quote.paid > 0 ? 'Hóa đơn đã thanh toán một phần; khuyến mãi được giữ nguyên.' : 'Nhập mã nếu khách có khuyến mãi.');
    var invoiceLink = document.querySelector('[data-bill-invoice]');
    invoiceLink.hidden = !selected.invoice_id;
    if (selected.invoice_id) invoiceLink.href = window.APP_URL + '/invoice?id=' + selected.invoice_id;
    document.querySelectorAll('[name="payment_method"]').forEach(function (input) {
      input.disabled = !!selected.requested_method && input.value !== selected.requested_method;
      input.checked = input.value === (selected.requested_method || 'tien_mat');
    });
    document.querySelector('[data-payment-reference]').value = '';
    document.querySelector('[data-payment-note]').value = '';
    updateReferenceField();
    var settled = selected.invoice_status === 'paid';
    var status = 'Chưa thanh toán';
    if (settled) {
      status = 'Đã thanh toán' + (methodLabels[selected.paid_method] ? ' bằng ' + methodLabels[selected.paid_method] : '');
    } else if (selected.requested_method) {
      status = selected.requested_method === 'tien_mat' ? 'Cần thu tiền mặt' : 'Chờ ghi nhận chuyển khoản';
    } else if (selected.invoice_status === 'partially_paid') {
      status = 'Thanh toán một phần';
    }
    text('[data-bill-status]', status);
    document.querySelector('[data-bill-status]').classList.toggle('pill-active', settled);
    document.querySelector('[data-bill-status]').classList.toggle('pill-pending', !settled);
    document.querySelector('[data-cashier-promotion]').hidden = settled;
    document.querySelector('[data-cashier-payment]').hidden = !!selected.requested_method || settled;
    document.querySelector('[data-collection-status]').hidden = !selected.requested_method;
    updateTotals();
  }
  function updateTotals() {
    text('[data-bill-subtotal]', money(quote.subtotal)); text('[data-bill-discount]', '-' + money(quote.discount)); text('[data-bill-paid]', money(quote.paid || 0)); text('[data-bill-total]', money(quote.remaining === undefined ? quote.total : quote.remaining));
    document.querySelector('[data-payment-amount]').value = Math.round(quote.remaining === undefined ? quote.total : quote.remaining);
  }
  list.addEventListener('click', function (event) {
    var button = event.target.closest('[data-session-id]');
    if (!submitting && button) selectSession(button.dataset.sessionId);
  });
  function filterSessions() {
    var query = search.value.trim().toLocaleLowerCase('vi');
    list.querySelectorAll('[data-session-id]').forEach(function (button) {
      button.hidden = !button.textContent.toLocaleLowerCase('vi').includes(query);
    });
  }
  search.addEventListener('input', filterSessions);
  var apply = document.querySelector('[data-apply-promotion]');
  if (apply) apply.addEventListener('click', function () {
    if (!selected || submitting) return;
    submitting = true;
    apply.disabled = true;
    var code = document.querySelector('[data-promotion-code]').value.trim();
    window.TableTap.api('cashier/quote', { body: { session_id: selected.session_id, promotion_code: code } }).then(function (response) {
      quote = response.data; updateTotals(); text('[data-promotion-result]', quote.promotion ? quote.promotion.ten_khuyen_mai + ' · giảm ' + money(quote.discount) : 'Không áp dụng mã khuyến mãi.'); window.TableTap.toast(response.message);
    }).catch(function (error) { window.TableTap.toast(error.message, 'error'); text('[data-promotion-result]', error.message); }).finally(function () { submitting = false; apply.disabled = false; });
  });
  var pay = document.querySelector('[data-confirm-payment]');
  if (pay) pay.addEventListener('click', function () {
    if (!selected || submitting) return;
    var method = document.querySelector('[name="payment_method"]:checked').value;
    var amount = Number(document.querySelector('[data-payment-amount]').value);
    if (!Number.isInteger(amount) || amount < 0 || (amount === 0 && quote.remaining > 0)) { window.TableTap.toast('Nhập số tiền thanh toán hợp lệ.', 'error'); return; }
    var reference = document.querySelector('[data-payment-reference]').value.trim();
    if (method === 'chuyen_khoan' && !reference) { window.TableTap.toast('Nhập mã giao dịch ngân hàng.', 'error'); return; }
    if (!window.confirm('Xác nhận thu ' + money(amount) + ' cho ' + selected.ten_ban + '?')) return;
    submitting = true;
    pay.disabled = true; pay.classList.add('is-loading');
    window.TableTap.api('cashier/pay', { body: { session_id: selected.session_id, promotion_code: document.querySelector('[data-promotion-code]').value.trim(), method: method, amount: amount, reference: reference, note: document.querySelector('[data-payment-note]').value.trim() } }).then(function (response) {
      window.TableTap.toast(response.message); window.setTimeout(function () { window.location.reload(); }, 700);
    }).catch(function (error) {
      window.TableTap.toast(error.message, 'error');
      submitting = false;
      pay.disabled = false;
      refresh();
    }).finally(function () { pay.classList.remove('is-loading'); });
  });
  var regions = ['[data-cashier-session-list]', '[data-cashier-history]', '.cashier-stats', '[data-cashier-session-count]']
    .map(function (selector) {
      var element = document.querySelector(selector);
      return {selector: selector, element: element, markup: element.innerHTML};
    });

  function refresh() {
    if (document.hidden || submitting || refreshing) return;
    refreshing = true;
    fetch(window.location.href, {cache: 'no-store'}).then(function (response) {
      return response.ok ? response.text() : '';
    }).then(function (html) {
      if (submitting) return;
      var doc = new DOMParser().parseFromString(html, 'text/html');
      var nextData = doc.getElementById('cashierSessions');
      if (!nextData) return;
      sessions = JSON.parse(nextData.textContent);
      var previousFocus = list.contains(document.activeElement) ? document.activeElement.dataset.sessionId : null;
      var scrollTop = list.scrollTop;
      var scrollLeft = list.scrollLeft;
      var changed = false;
      regions.forEach(function (region) {
        var next = doc.querySelector(region.selector);
        if (!next || next.innerHTML === region.markup) return;
        if (region.element !== list && region.element.contains(document.activeElement)) return;
        region.element.innerHTML = region.markup = next.innerHTML;
        changed = true;
      });

      filterSessions();
      var nextSession = selected && sessions.find(function (session) {
        return session.session_id === selected.session_id;
      });
      if (selected && !nextSession) {
        selectSession(null);
      } else if (JSON.stringify(nextSession) !== JSON.stringify(selected)) {
        selectSession(nextSession.session_id);
      } else if (!selected && sessions.length) {
        var firstVisible = list.querySelector('[data-session-id]:not([hidden])');
        if (firstVisible) selectSession(firstVisible.dataset.sessionId);
      }
      if (changed) {
        markSelection();
        list.scrollTop = scrollTop;
        list.scrollLeft = scrollLeft;
        if (previousFocus) {
          var previousButton = list.querySelector('[data-session-id="' + previousFocus + '"]:not([hidden])');
          (previousButton || search).focus({preventScroll: true});
        }
        window.TableTap.icons();
      }
    }).catch(function () {}).finally(function () { refreshing = false; });
  }
  window.setInterval(refresh, 5000);
  selectSession(sessions.length ? sessions[0].session_id : null);
})();
