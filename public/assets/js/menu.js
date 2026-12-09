(function () {
  'use strict';

  var tableId = document.body.dataset.tableId || '0';
  if (tableId === '0') { return; }
  var storageKey = 'tabletap_cart_' + tableId;
  var cart = loadCart();
  var currentProduct = null;
  var currentQuantity = 1;

  function loadCart() {
    try { var value = JSON.parse(localStorage.getItem(storageKey)); return Array.isArray(value) ? value : []; } catch (error) { return []; }
  }
  function saveCart() { localStorage.setItem(storageKey, JSON.stringify(cart)); updateCounts(); }
  function money(value) { return Number(value).toLocaleString('vi-VN') + 'đ'; }
  function updateCounts() {
    var count = cart.reduce(function (total, item) { return total + Number(item.quantity); }, 0);
    document.querySelectorAll('[data-cart-count]').forEach(function (element) { element.textContent = count; element.hidden = count === 0; });
  }

  document.querySelectorAll('.category-tab').forEach(function (button) {
    button.addEventListener('click', function () {
      document.querySelectorAll('.category-tab').forEach(function (tab) { tab.classList.remove('is-active'); }); button.classList.add('is-active');
      document.querySelectorAll('.menu-item').forEach(function (item) { item.hidden = button.dataset.category !== 'all' && item.dataset.categoryId !== button.dataset.category; });
    });
  });

  var picker = document.getElementById('productPicker');
  document.querySelectorAll('[data-add-product]').forEach(function (button) {
    button.addEventListener('click', function () {
      currentProduct = JSON.parse(button.dataset.addProduct); currentQuantity = 1;
      picker.querySelector('[data-picker-name]').textContent = currentProduct.name;
      picker.querySelector('[data-picker-image]').src = currentProduct.image;
      var description = picker.querySelector('[data-picker-description]');
      description.textContent = currentProduct.description || '';
      description.hidden = !description.textContent;
      picker.querySelector('[name="note"]').value = '';
      var sizes = picker.querySelector('[data-picker-sizes]'); sizes.innerHTML = '';
      currentProduct.sizes.forEach(function (size, index) {
        var label = document.createElement('label'); label.className = 'size-option';
        var input = document.createElement('input'); input.type = 'radio'; input.name = 'size'; input.value = size.id; input.checked = index === 0;
        var display = document.createElement('span'); var strong = document.createElement('strong'); strong.textContent = size.name; display.appendChild(strong); display.appendChild(document.createTextNode(money(size.price)));
        label.appendChild(input); label.appendChild(display); sizes.appendChild(label);
      });
      updatePickerPrice();
      picker.showModal();
      picker.scrollTop = 0;
    });
  });
  if (picker) {
    picker.querySelector('[data-qty-minus]').addEventListener('click', function () { currentQuantity = Math.max(1, currentQuantity - 1); updatePickerPrice(); });
    picker.querySelector('[data-qty-plus]').addEventListener('click', function () { currentQuantity = Math.min(20, currentQuantity + 1); updatePickerPrice(); });
    picker.querySelector('[data-picker-sizes]').addEventListener('change', updatePickerPrice);
    picker.querySelector('form').addEventListener('submit', function (event) {
      event.preventDefault();
      var sizeId = Number(new FormData(event.currentTarget).get('size')); var size = currentProduct.sizes.find(function (option) { return option.id === sizeId; }); var note = event.currentTarget.elements.note.value.trim();
      var existing = cart.find(function (item) { return item.product_id === currentProduct.id && item.size_id === size.id && item.note === note; });
      if (existing) { existing.quantity = Math.min(20, existing.quantity + currentQuantity); } else { cart.push({ product_id: currentProduct.id, name: currentProduct.name, image: currentProduct.image, size_id: size.id, size_name: size.name, unit_price: size.price, quantity: currentQuantity, note: note }); }
      saveCart(); picker.close(); window.TableTap.toast('Đã thêm món vào giỏ.');
    });
  }

  function updatePickerPrice() {
    var selected = picker.querySelector('[name="size"]:checked');
    var size = currentProduct.sizes.find(function (option) { return option.id === Number(selected.value); });
    picker.querySelector('[data-picker-unit]').textContent = money(size.price);
    picker.querySelector('[data-picker-total]').textContent = '· ' + money(size.price * currentQuantity);
    picker.querySelector('[data-qty]').textContent = currentQuantity;
  }

  function cartSubtotal() {
    return cart.reduce(function (sum, item) { return sum + item.unit_price * item.quantity; }, 0);
  }

  function orderItems() {
    return cart.map(function (item) {
      return {product_id: item.product_id, size_id: item.size_id, quantity: item.quantity, note: item.note};
    });
  }

  function renderCart() {
    var list = document.getElementById('cartList'); if (!list) { return; } list.innerHTML = '';
    if (!cart.length) {
      var empty = document.createElement('div'); empty.className = 'empty-state content-panel'; empty.innerHTML = '<i data-lucide="shopping-bag"></i><h2>Giỏ hàng đang trống</h2><p>Chọn một món ngon từ menu để bắt đầu.</p>';
      var link = document.createElement('a'); link.className = 'button button-primary'; link.href = document.querySelector('.order-header a').href; link.textContent = 'Xem menu'; empty.appendChild(link); list.appendChild(empty);
    }
    cart.forEach(function (item, index) {
      var row = document.createElement('article'); row.className = 'cart-row';
      var image = document.createElement('img'); image.src = item.image; image.alt = '';
      var info = document.createElement('div'); var name = document.createElement('h2'); name.textContent = item.name; var description = document.createElement('p'); description.textContent = 'Size ' + item.size_name + (item.note ? ' · ' + item.note : '');
      var bottom = document.createElement('div'); bottom.className = 'cart-row-bottom mini-qty';
      var minus = iconButton('minus', 'Giảm số lượng'); var quantity = document.createElement('span'); quantity.textContent = item.quantity; var plus = iconButton('plus', 'Tăng số lượng'); var remove = iconButton('trash-2', 'Xóa món'); remove.classList.add('danger');
      minus.addEventListener('click', function () { item.quantity--; if (item.quantity < 1) { cart.splice(index, 1); } cartChanged(); });
      plus.addEventListener('click', function () { item.quantity = Math.min(20, item.quantity + 1); cartChanged(); });
      remove.addEventListener('click', function () { cart.splice(index, 1); cartChanged(); });
      bottom.appendChild(minus); bottom.appendChild(quantity); bottom.appendChild(plus); bottom.appendChild(remove); info.appendChild(name); info.appendChild(description); info.appendChild(bottom);
      var price = document.createElement('strong'); price.textContent = money(item.unit_price * item.quantity); row.appendChild(image); row.appendChild(info); row.appendChild(price); list.appendChild(row);
    });
    document.querySelector('.order-note-box').hidden = !cart.length;
    renderOrderTotals();
    window.TableTap.icons();
  }

  function iconButton(name, label) { var button = document.createElement('button'); button.type = 'button'; button.className = 'icon-button'; button.setAttribute('aria-label', label); button.innerHTML = '<i data-lucide="' + name + '"></i>'; return button; }

  var openCheckout = document.getElementById('openCheckout');
  var offerEntry = document.getElementById('openCheckoutOffers');
  var applied = null;
  var cartPromoError = document.querySelector('[data-cart-promotion-error]');
  var refreshingPrice = false;
  var cartRevision = 0;

  function renderOrderTotals() {
    var subtotal = applied ? applied.subtotal : cartSubtotal();
    var discount = applied ? applied.discount : 0;
    document.querySelectorAll('[data-checkout-subtotal]').forEach(function (node) { node.textContent = money(subtotal); });
    document.querySelectorAll('[data-checkout-discount]').forEach(function (node) { node.textContent = discount ? '−' + money(discount) : money(0); });
    document.querySelectorAll('[data-checkout-total]').forEach(function (node) { node.textContent = money(applied ? applied.total : subtotal); });
    if (offerEntry) {
      offerEntry.disabled = !cart.length || refreshingPrice;
      offerEntry.querySelector('[data-promotion-summary]').textContent = applied
        ? applied.code + ' · Tiết kiệm ' + money(discount)
        : (refreshingPrice ? 'Đang cập nhật ưu đãi…' : 'Chọn ưu đãi hoặc nhập mã');
    }
    if (openCheckout) openCheckout.disabled = !cart.length || refreshingPrice;
  }

  function discountRequest(code) {
    return window.TableTap.api('cart/discount', {body: {items: orderItems(), promotion_code: code}});
  }

  function cartChanged() {
    var revision = ++cartRevision;
    if (cartPromoError) cartPromoError.hidden = true;
    saveCart();
    if (!cart.length) applied = null;
    if (!applied) {
      refreshingPrice = false;
      renderCart();
      return;
    }
    var code = applied.code;
    refreshingPrice = true;
    renderCart();
    discountRequest(code).then(function (response) {
      if (revision === cartRevision) applied = response.data;
    }).catch(function (error) {
      if (revision !== cartRevision) return;
      applied = null;
      cartPromoError.textContent = error.message;
      cartPromoError.hidden = false;
    }).finally(function () {
      if (revision !== cartRevision) return;
      refreshingPrice = false;
      renderOrderTotals();
    });
  }

  if (offerEntry) {
    var offersDialog = document.getElementById('offersDialog');
    var promoInput = document.getElementById('checkoutPromotion');
    var checkButton = document.getElementById('checkCheckoutPromotion');
    var applyButton = document.getElementById('applyCheckoutPromotion');
    var removeButton = document.getElementById('removeCheckoutPromotion');
    var promoStatus = document.getElementById('checkoutPromotionStatus');
    var offerError = document.getElementById('offerError');
    var offerList = document.getElementById('checkoutOffers');
    var choices = offerList.querySelector('div');
    var offerState = offerList.querySelector('p');
    var candidate = null;
    var checking = false;
    var quoteRevision = 0;
    var offersRevision = 0;

    function updateCandidate() {
      checkButton.disabled = checking;
      applyButton.disabled = !candidate || checking;
      removeButton.hidden = !applied;
      promoStatus.textContent = checking ? 'Đang kiểm tra mã…' : (candidate ? 'Tiết kiệm ' + money(candidate.discount) + ' · Còn ' + money(candidate.total) : 'Mỗi hóa đơn áp dụng một mã.');
      choices.querySelectorAll('button').forEach(function (button) {
        button.setAttribute('aria-pressed', String(!!candidate && button.dataset.offerCode === candidate.code));
      });
    }

    function checkPromotion(code) {
      code = code.trim().toUpperCase();
      offerError.hidden = true;
      candidate = null;
      if (!code) {
        offerError.textContent = 'Nhập một mã giảm giá để kiểm tra.';
        offerError.hidden = false;
        updateCandidate();
        return;
      }
      var revision = ++quoteRevision;
      checking = true;
      updateCandidate();
      discountRequest(code).then(function (response) {
        if (revision !== quoteRevision) return;
        candidate = response.data;
        promoInput.value = candidate.code;
      }).catch(function (error) {
        if (revision !== quoteRevision) return;
        offerError.textContent = error.message;
        offerError.hidden = false;
      }).finally(function () {
        if (revision !== quoteRevision) return;
        checking = false;
        updateCandidate();
      });
    }

    offerEntry.addEventListener('click', function () {
      cartPromoError.hidden = true;
      candidate = applied;
      promoInput.value = applied ? applied.code : '';
      offerError.hidden = true;
      choices.replaceChildren();
      offerState.hidden = false;
      offerState.textContent = 'Đang tải ưu đãi…';
      offersDialog.showModal();
      updateCandidate();
      var revision = ++offersRevision;
      discountRequest('').then(function (response) {
        if (revision !== offersRevision) return;
        response.data.offers.forEach(function (offer) {
          var button = document.createElement('button');
          button.type = 'button';
          button.className = 'order-offer';
          button.dataset.offerCode = offer.code;
          var ticket = document.createElement('span');
          ticket.className = 'order-entry-icon';
          ticket.textContent = '%';
          var copy = document.createElement('span');
          var amount = document.createElement('strong');
          amount.textContent = offer.title;
          var conditions = document.createElement('small');
          conditions.textContent = offer.conditions;
          var end = document.createElement('small');
          end.className = 'offer-expiry';
          end.textContent = 'Đến ' + offer.until;
          copy.append(amount, conditions, end);
          var indicator = document.createElement('span');
          indicator.className = 'offer-indicator';
          indicator.setAttribute('aria-hidden', 'true');
          button.append(ticket, copy, indicator);
          button.addEventListener('click', function () {
            promoInput.value = offer.code;
            checkPromotion(offer.code);
          });
          choices.appendChild(button);
        });
        offerState.hidden = !!choices.childElementCount;
        if (!offerState.hidden) offerState.textContent = 'Chưa có ưu đãi phù hợp với giỏ hàng này.';
        updateCandidate();
      }).catch(function (error) {
        if (revision === offersRevision) offerState.textContent = error.message;
      });
    });
    promoInput.addEventListener('input', function () {
      ++quoteRevision;
      checking = false;
      candidate = null;
      offerError.hidden = true;
      updateCandidate();
    });
    promoInput.addEventListener('keydown', function (event) {
      if (event.key !== 'Enter') return;
      event.preventDefault();
      checkPromotion(promoInput.value);
    });
    checkButton.addEventListener('click', function () { checkPromotion(promoInput.value); });
    applyButton.addEventListener('click', function () {
      if (!candidate || checking) return;
      applied = candidate;
      cartPromoError.hidden = true;
      renderOrderTotals();
      offersDialog.close();
    });
    removeButton.addEventListener('click', function () {
      applied = null;
      renderOrderTotals();
      offersDialog.close();
    });
    offersDialog.addEventListener('close', function () {
      ++quoteRevision;
      ++offersRevision;
      checking = false;
    });
  }

  if (openCheckout) {
    var checkout = document.getElementById('cartCheckout');
    var form = document.getElementById('cartCheckoutForm');
    var errorMessage = document.getElementById('checkoutError');
    var controls = form.querySelectorAll('button, input');
    var invoicePanel = document.getElementById('checkoutInvoice');
    var invoiceFrame = document.getElementById('checkoutInvoiceFrame');
    var invoiceLink = document.getElementById('checkoutInvoiceLink');
    var submitting = false;

    openCheckout.addEventListener('click', function () {
      if (!cart.length || refreshingPrice) return;
      errorMessage.hidden = true;
      form.hidden = false;
      invoicePanel.hidden = true;
      checkout.setAttribute('aria-labelledby', 'cartCheckoutTitle');
      renderOrderTotals();
      checkout.showModal();
    });
    checkout.addEventListener('cancel', function (event) {
      if (submitting) event.preventDefault();
    });
    checkout.addEventListener('close', function () {
      invoiceFrame.removeAttribute('src');
    });
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!checkout.open || !cart.length || submitting) return;
      var method = new FormData(form).get('method');
      if (!method) return;
      submitting = true;
      errorMessage.hidden = true;
      controls.forEach(function (control) { control.disabled = true; });
      var body = {items: orderItems(), note: document.getElementById('orderNote').value.trim(), payment_method: method};
      if (applied) {
        body.promotion_code = applied.code;
        body.expected_total = applied.total;
      }
      window.TableTap.api('orders', {body: body}).then(function (response) {
        if (!response.data.existing_invoice) {
          cart = [];
          applied = null;
          document.getElementById('orderNote').value = '';
          cartChanged();
        }
        var invoiceUrl = window.APP_URL + '/invoice?id=' + encodeURIComponent(response.data.invoice_id);
        invoiceLink.href = invoiceUrl;
        invoiceFrame.src = invoiceUrl + '&embedded=1';
        form.hidden = true;
        invoicePanel.hidden = false;
        checkout.setAttribute('aria-labelledby', 'checkoutInvoiceTitle');
        invoiceLink.focus();
      }).catch(function (error) {
        errorMessage.textContent = error.message + (applied ? ' Hãy quay lại mục Ưu đãi để kiểm tra mã.' : '');
        errorMessage.hidden = false;
      }).finally(function () {
        submitting = false;
        controls.forEach(function (control) { control.disabled = false; });
      });
    });
  }

  document.querySelectorAll('[data-table-request]').forEach(function (button) {
    button.addEventListener('click', function () {
      var type = button.dataset.tableRequest; var message = type === 'yeu_cau_thanh_toan' ? 'Gửi yêu cầu thanh toán đến thu ngân?' : 'Gọi nhân viên đến bàn?';
      if (!window.confirm(message)) { return; }
      button.disabled = true;
      window.TableTap.api('table-requests', { body: { type: type, content: '' } }).then(function (response) { window.TableTap.toast(response.message); }).catch(function (error) { window.TableTap.toast(error.message, 'error'); }).finally(function () { button.disabled = false; });
    });
  });

  updateCounts(); renderCart();
})();
