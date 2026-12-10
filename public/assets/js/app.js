(function () {
  'use strict';

  var csrf = document.querySelector('meta[name="csrf-token"]');
  var csrfToken = csrf ? csrf.content : '';

  function icons() {
    if (window.lucide) {
      window.lucide.createIcons({ attrs: { 'stroke-width': 1.8 } });
    }
  }

  function toast(message, type) {
    var region = document.getElementById('toastRegion');
    if (!region) { window.alert(message); return; }
    var node = document.createElement('div');
    node.className = 'toast ' + (type || '');
    node.innerHTML = '<i data-lucide="' + (type === 'error' ? 'circle-alert' : 'circle-check') + '"></i><span></span>';
    node.querySelector('span').textContent = message;
    region.appendChild(node);
    icons();
    window.setTimeout(function () { node.remove(); }, 4000);
  }

  function api(path, options) {
    options = options || {};
    options.method = options.method || 'POST';
    options.headers = options.headers || {};
    options.headers['X-CSRF-Token'] = csrfToken;
    if (options.body && !(options.body instanceof FormData)) {
      options.headers['Content-Type'] = 'application/json';
      options.body = JSON.stringify(options.body);
    }
    return fetch(window.APP_URL + '/api/' + path, options).then(function (response) {
      return response.json().catch(function () { return { success: false, message: 'Phản hồi máy chủ không hợp lệ.' }; })
        .then(function (data) {
          if (!response.ok || !data.success) {
            var firstError = data.errors ? Object.keys(data.errors).map(function (key) { return data.errors[key]; })[0] : null;
            throw new Error(firstError || data.message || 'Không thể thực hiện thao tác.');
          }
          return data;
        });
    });
  }

  document.querySelectorAll('[data-open-modal]').forEach(function (button) {
    button.addEventListener('click', function () {
      var dialog = document.getElementById(button.dataset.openModal);
      if (!dialog) { return; }
      var form = dialog.querySelector('form');
      if (form) {
        form.reset();
        form.querySelectorAll('input[name="id"]').forEach(function (input) { input.value = ''; });
        var error = form.querySelector('[data-form-error]');
        if (error) error.hidden = true;
      }
      var title = dialog.querySelector('[data-modal-title]');
      if (title) { title.textContent = title.textContent.replace('Sửa', 'Thêm'); }
      dialog.showModal();
    });
  });
  document.querySelectorAll('[data-close-modal]').forEach(function (button) {
    button.addEventListener('click', function () { button.closest('dialog').close(); });
  });

  document.querySelectorAll('[data-api-form]').forEach(function (form) {
    form.addEventListener('submit', function (event) {
      event.preventDefault();
      if (!form.reportValidity()) { return; }
      var button = form.querySelector('[type="submit"]');
      var formError = form.querySelector('[data-form-error]');
      if (formError) formError.hidden = true;
      var body = new FormData(form);
      form.querySelectorAll('input[type="checkbox"][name]').forEach(function (checkbox) {
        if (!checkbox.checked) { body.set(checkbox.name, '0'); }
      });
      button.classList.add('is-loading'); button.disabled = true;
      api(form.dataset.apiForm, { body: body }).then(function (data) {
        toast(data.message);
        window.setTimeout(function () { window.location.reload(); }, 450);
      }).catch(function (error) {
        if (formError) {
          formError.textContent = error.message;
          formError.hidden = false;
          formError.scrollIntoView({block: 'nearest'});
        } else {
          toast(error.message, 'error');
        }
      }).finally(function () { button.classList.remove('is-loading'); button.disabled = false; });
    });
  });

  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-api-action]');
    if (!button || button.disabled) return;
    if (button.dataset.confirm && !window.confirm(button.dataset.confirm)) return;
    button.disabled = true; button.classList.add('is-loading');
    api(button.dataset.apiAction, { body: { id: Number(button.dataset.id) } }).then(function (data) {
      toast(data.message); window.setTimeout(function () { window.location.reload(); }, 400);
    }).catch(function (error) { toast(error.message, 'error'); button.disabled = false; button.classList.remove('is-loading'); });
  });

  document.querySelectorAll('[data-edit-category]').forEach(function (button) {
    button.addEventListener('click', function () {
      var data = JSON.parse(button.dataset.editCategory); var dialog = document.getElementById('categoryModal'); var form = dialog.querySelector('form');
      form.elements.id.value = data.id; form.elements.ten_danh_muc.value = data.ten_danh_muc; form.elements.mo_ta.value = data.mo_ta || ''; form.elements.trang_thai.checked = Number(data.trang_thai) === 1;
      dialog.querySelector('[data-modal-title]').textContent = 'Sửa danh mục'; dialog.showModal();
    });
  });

  var promotionDialog = document.getElementById('promotionModal');
  if (promotionDialog) {
    var promotionForm = promotionDialog.querySelector('form');
    var typeField = promotionForm.elements.loai_khuyen_mai;
    var valueField = promotionForm.elements.gia_tri;
    function updatePromotionType() {
      var percent = typeField.value === 'phan_tram';
      promotionForm.querySelector('[data-promotion-value-label]').textContent = percent ? 'Mức giảm (%)' : 'Số tiền giảm (đ)';
      valueField.min = percent ? '0.01' : '1';
      valueField.max = percent ? '100' : '9999999999';
      valueField.step = percent ? '0.01' : '1';
      promotionForm.querySelector('[data-promotion-cap]').hidden = !percent;
      promotionForm.elements.gia_tri_toi_da.disabled = !percent;
    }
    typeField.addEventListener('change', updatePromotionType);
    document.querySelector('[data-open-modal="promotionModal"]').addEventListener('click', updatePromotionType);
    document.querySelectorAll('[data-edit-promotion]').forEach(function (button) {
      button.addEventListener('click', function () {
        var data = JSON.parse(button.dataset.editPromotion);
        promotionForm.reset();
        ['id', 'ma_code', 'ten_khuyen_mai', 'loai_khuyen_mai', 'gia_tri', 'gia_tri_toi_da', 'don_toi_thieu',
          'so_lan_su_dung', 'gioi_han_moi_khach', 'so_luong_toi_thieu'].forEach(function (name) {
          promotionForm.elements[name].value = data[name] === null ? '' : data[name];
        });
        if (typeField.value === 'so_tien') valueField.value = Math.round(Number(data.gia_tri));
        promotionForm.elements.tu_ngay.value = data.ngay_bat_dau.slice(0, 10);
        promotionForm.elements.den_ngay.value = data.ngay_ket_thuc.slice(0, 10);
        ['gio_bat_dau', 'gio_ket_thuc'].forEach(function (name) {
          promotionForm.elements[name].value = data[name] ? data[name].slice(0, 5) : '';
        });
        promotionForm.elements.trang_thai.checked = Number(data.trang_thai) === 1;
        promotionForm.querySelector('[data-form-error]').hidden = true;
        promotionForm.querySelector('[data-modal-title]').textContent = 'Sửa mã giảm giá';
        updatePromotionType();
        promotionDialog.showModal();
      });
    });
  }

  document.querySelectorAll('[data-edit-product]').forEach(function (button) {
    button.addEventListener('click', function () {
      var data = JSON.parse(button.dataset.editProduct); var dialog = document.getElementById('productModal'); var form = dialog.querySelector('form');
      form.reset();
      form.elements.id.value = data.id;
      form.elements.ten_san_pham.value = data.ten_san_pham;
      form.elements.danh_muc_id.value = data.danh_muc_id;
      form.elements.mo_ta.value = data.mo_ta || '';
      form.elements.gia_ban_chinh.value = data.gia_ban_chinh;
      form.elements.trang_thai.checked = Number(data.trang_thai) === 1;
      (data.costs || '').split('|').forEach(function (entry) {
        var parts = entry.split(':');
        var field = form.elements['costs[' + parts[0] + ']'];
        if (field) field.value = parts[1];
      });
      (data.sizes || '').split('|').forEach(function (item) { var parts = item.split(':'); var field = form.elements['sizes[' + parts[0] + ']']; if (field) { field.value = parts[2]; } });
      dialog.querySelector('[data-modal-title]').textContent = 'Sửa sản phẩm'; dialog.showModal();
    });
  });

  var adminTables = document.querySelector('[data-live-dashboard="admin-tables"]');
  if (adminTables) {
    adminTables.addEventListener('click', function (event) {
      var button = event.target.closest('[data-edit-table]');
      if (!button) return;
      var data = JSON.parse(button.dataset.editTable); var dialog = document.getElementById('tableModal'); var form = dialog.querySelector('form');
      ['id','ma_ban','ten_ban','khu_vuc','suc_chua','trang_thai','ghi_chu'].forEach(function (key) { if (form.elements[key]) { form.elements[key].value = data[key] || ''; } });
      dialog.querySelector('[data-modal-title]').textContent = 'Sửa thông tin bàn'; dialog.showModal();
    });
  }

  document.querySelectorAll('[data-table-search]').forEach(function (input) {
    input.addEventListener('input', function () {
      var query = input.value.trim().toLocaleLowerCase('vi');
      document.querySelectorAll('#' + input.dataset.tableSearch + ' tbody tr').forEach(function (row) { row.hidden = row.textContent.toLocaleLowerCase('vi').indexOf(query) === -1; });
    });
  });

  var kitchenBoard = document.querySelector('[data-kitchen-board]');
  if (kitchenBoard) {
    var busy = false;
    function refreshKitchen() {
      if (busy || document.hidden) { return; }
      busy = true;
      fetch(window.location.href, { cache: 'no-store' }).then(function (response) {
        return response.ok ? response.text() : '';
      }).then(function (html) {
        var page = new DOMParser().parseFromString(html, 'text/html');
        var board = page.querySelector('[data-kitchen-board]');
        if (board) {
          kitchenBoard.innerHTML = board.innerHTML;
          icons();
        }
      }).catch(function () {}).finally(function () { busy = false; });
    }

    kitchenBoard.addEventListener('click', function (event) {
      var button = event.target.closest('[data-kitchen-status]');
      if (!button || button.disabled) { return; }
      button.disabled = true;
      api('kitchen/status', { body: { item_id: Number(button.dataset.itemId), status: button.dataset.kitchenStatus } })
        .then(function () { window.location.reload(); })
        .catch(function (error) { toast(error.message, 'error'); button.disabled = false; });
    });
    window.setInterval(function () {
      if (!kitchenBoard.querySelector('button:disabled') && !kitchenBoard.contains(document.activeElement)) {
        refreshKitchen();
      }
    }, 5000);
  }

  function renderTableQrs(root) {
    if (!window.QRCode) return;
    root.querySelectorAll('.qr-canvas[data-qr-value]').forEach(function (container) {
      if (container.dataset.qrValue) new window.QRCode(container, { text: container.dataset.qrValue, width: 168, height: 168, correctLevel: window.QRCode.CorrectLevel.H });
    });
  }
  var qrCards = document.querySelector('[data-live-dashboard="qr-cards"]');
  if (qrCards) {
    qrCards.addEventListener('click', function (event) {
      var button = event.target.closest('[data-download-qr]');
      if (!button || button.disabled) return;
      var container = document.querySelector('[data-qr-id="' + button.dataset.downloadQr + '"]'); var canvas = container ? container.querySelector('canvas') : null;
      if (!canvas) { toast('QR chưa thể tải. Vui lòng kiểm tra kết nối thư viện.', 'error'); return; }
      var link = document.createElement('a'); link.download = 'tabletap-' + (button.dataset.qrName || ('qr-' + button.dataset.downloadQr)).toLowerCase() + '.png'; link.href = canvas.toDataURL('image/png'); link.click();
    });
  }
  var downloadAllQr = document.querySelector('[data-download-all-qr]');
  if (downloadAllQr) downloadAllQr.addEventListener('click', function () {
    var buttons = Array.prototype.slice.call(document.querySelectorAll('[data-download-qr]:not(:disabled)'));
    if (!buttons.length) { toast('Chưa có mã QR đang hoạt động.', 'error'); return; }
    buttons.forEach(function (button, index) { window.setTimeout(function () { button.click(); }, index * 350); });
    toast('Đang tải ' + buttons.length + ' mã QR hoạt động.');
  });

  var sidebarButton = document.querySelector('[data-sidebar-toggle]');
  if (sidebarButton) {
    var sidebar = document.getElementById('sidebar');
    var sidebarClose = sidebar.querySelector('[data-sidebar-close]');
    function closeSidebar() {
      sidebar.classList.remove('is-open');
      sidebarButton.setAttribute('aria-expanded', 'false');
      sidebarButton.focus();
    }
    sidebarButton.addEventListener('click', function () {
      sidebar.classList.add('is-open');
      sidebarButton.setAttribute('aria-expanded', 'true');
      sidebarClose.focus();
    });
    sidebarClose.addEventListener('click', closeSidebar);
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && sidebar.classList.contains('is-open')) { closeSidebar(); }
    });
  }

  document.querySelectorAll('.billing-qr').forEach(function (section) {
    var qr = section.querySelector('[data-transfer-qr]');
    if (qr && window.QRCode) {
      try {
        new window.QRCode(qr, {text: qr.dataset.transferQr, width: 240, height: 240, correctLevel: window.QRCode.CorrectLevel.M});
        qr.hidden = false;
        section.querySelector('[data-transfer-qr-error]').hidden = true;
      } catch (error) {
        qr.hidden = true;
      }
    }
    var app = section.querySelector('[data-bank-app]');
    var link = section.querySelector('[data-bank-link]');
    if (app && link) app.addEventListener('change', function () { link.href = app.value; });
  });

  var awaitingPayment = document.querySelector('[data-watch-payment]');
  var activeItems = '[data-item-progress][data-in-progress="1"]';
  if (awaitingPayment || document.querySelector(activeItems)) {
    var checkingInvoice = false;
    var progressTimer = window.setInterval(checkInvoice, 5000);

    function checkInvoice() {
      if (document.hidden || checkingInvoice) return;
      checkingInvoice = true;
      fetch(window.location.href, { cache: 'no-store' }).then(function (response) {
        return response.ok ? response.text() : '';
      }).then(function (html) {
        if (!html) return;
        var next = new DOMParser().parseFromString(html, 'text/html');
        var receipt = next.querySelector('#receipt');
        if (!receipt) return;
        if (awaitingPayment && receipt.dataset.watchPayment !== awaitingPayment.dataset.watchPayment) {
          if (next.getElementById('payment-feedback')) {
            var invoiceUrl = new URL(window.location.href);
            invoiceUrl.hash = 'payment-feedback';
            window.history.replaceState(null, '', invoiceUrl);
          }
          window.location.reload();
          return;
        }
        receipt.querySelectorAll('[data-item-progress]').forEach(function (item) {
          var current = document.querySelector('[data-item-progress="' + item.dataset.itemProgress + '"]');
          if (current && current.innerHTML !== item.innerHTML) current.innerHTML = item.innerHTML;
          if (current) current.dataset.inProgress = item.dataset.inProgress;
        });
        if (!awaitingPayment && !document.querySelector(activeItems)) {
          window.clearInterval(progressTimer);
          document.removeEventListener('visibilitychange', checkInvoice);
        }
      }).catch(function () {}).finally(function () { checkingInvoice = false; });
    }
    document.addEventListener('visibilitychange', checkInvoice);
  }

  var dashboard = Array.from(document.querySelectorAll('[data-live-dashboard]'), function (element) {
    return {element: element, name: element.dataset.liveDashboard, markup: element.innerHTML};
  });
  renderTableQrs(document);
  var loadingDashboard = false;
  if (dashboard.length) {
    window.setInterval(function () {
      if (document.hidden || loadingDashboard) return;
      loadingDashboard = true;
      fetch(window.location.href, {cache: 'no-store'}).then(function (response) {
        return response.ok ? response.text() : '';
      }).then(function (html) {
        var next = new DOMParser().parseFromString(html, 'text/html');
        var changed = false;
        dashboard.forEach(function (region) {
          var update = next.querySelector('[data-live-dashboard="' + region.name + '"]');
          if (!update || update.innerHTML === region.markup || region.element.contains(document.activeElement)) return;
          region.element.innerHTML = region.markup = update.innerHTML;
          if (region.element === qrCards) renderTableQrs(qrCards);
          changed = true;
        });
        if (changed) icons();
      }).catch(function () {}).finally(function () { loadingDashboard = false; });
    }, 5000);
  }
  var current = window.location.pathname.replace(/\/$/, '');
  document.querySelectorAll('.nav-link').forEach(function (link) { if (link.pathname.replace(/\/$/, '') === current) { link.classList.add('is-active'); } });

  window.TableTap = { api: api, toast: toast, icons: icons };
  icons();
})();
