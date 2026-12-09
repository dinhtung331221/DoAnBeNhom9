<?php $menuUrl = url('menu?token=' . rawurlencode($_SESSION['table_context']['token'])); ?>
<header class="customer-header order-header">
    <a class="icon-button" href="<?= e($menuUrl) ?>" aria-label="Quay lại thực đơn"><i data-lucide="arrow-left"></i></a>
    <div><strong>Giỏ hàng</strong><small><?= e($table['ten_ban']) ?> · Phục vụ tại bàn</small></div>
    <a class="order-header-link" href="<?= e(url('table-payment')) ?>">Hóa đơn</a>
</header>
<main class="cart-main dine-cart">
    <section class="order-sheet">
        <header class="order-sheet-heading"><h1>Món đã chọn</h1><a href="<?= e($menuUrl) ?>">Chọn thêm món</a></header>
        <div class="cart-list" id="cartList"></div>
        <div class="order-note-box">
            <label class="field"><span>Ghi chú cho quán</span><textarea id="orderNote" rows="2" maxlength="500" placeholder="Ví dụ: Mang các món ra cùng lúc"></textarea></label>
        </div>
    </section>
    <aside class="cart-summary" id="cartSummary">
        <h2>Thanh toán tại bàn</h2>
        <?php if ($canUsePromotion): ?>
            <button class="order-offer-entry" id="openCheckoutOffers" type="button" disabled>
                <span class="order-entry-icon"><i data-lucide="ticket"></i></span>
                <span><strong>Ưu đãi và mã giảm giá</strong><small data-promotion-summary>Chọn ưu đãi hoặc nhập mã</small></span>
                <i data-lucide="chevron-right"></i>
            </button>
            <p class="order-cart-feedback" data-cart-promotion-error role="status" hidden></p>
        <?php elseif (!$signedIn): ?>
            <a class="order-offer-entry" href="<?= e(url('login?continue=cart')) ?>">
                <span class="order-entry-icon"><i data-lucide="ticket"></i></span>
                <span><strong>Ưu đãi và mã giảm giá</strong><small>Đăng nhập tài khoản khách để dùng mã</small></span>
                <i data-lucide="chevron-right"></i>
            </a>
        <?php else: ?>
            <div class="order-offer-entry">
                <span class="order-entry-icon"><i data-lucide="ticket"></i></span>
                <span><strong>Ưu đãi và mã giảm giá</strong><small>Dùng tài khoản khách ở cửa sổ riêng tư để áp mã.</small></span>
            </div>
        <?php endif; ?>
        <div class="price-summary order-totals" aria-live="polite">
            <div><span>Tạm tính</span><strong data-checkout-subtotal>0đ</strong></div>
            <div><span>Giảm giá</span><strong data-checkout-discount>0đ</strong></div>
            <div class="price-total"><span>Còn phải trả</span><strong data-checkout-total>0đ</strong></div>
        </div>
        <button class="button button-primary button-block button-large" type="button" id="openCheckout" disabled>Thanh toán<i data-lucide="arrow-right"></i></button>
    </aside>
</main>
<?php if ($canUsePromotion): ?>
<dialog class="modal order-dialog" id="offersDialog" aria-labelledby="offersTitle">
    <section class="modal-form">
        <header class="order-dialog-heading"><h2 id="offersTitle">Ưu đãi</h2><button class="icon-button" type="button" data-close-modal aria-label="Đóng ưu đãi"><i data-lucide="x"></i></button></header>
        <div class="checkout-promotion">
            <label class="field" for="checkoutPromotion">Mã giảm giá</label>
            <div class="checkout-promotion-input">
                <input id="checkoutPromotion" type="text" maxlength="50" placeholder="Nhập mã của bạn" autocomplete="off" spellcheck="false" autocapitalize="characters">
                <button class="button button-secondary" type="button" id="checkCheckoutPromotion">Kiểm tra</button>
            </div>
        </div>
        <p class="billing-alert" id="offerError" role="alert" hidden></p>
        <section class="order-offers" id="checkoutOffers" aria-label="Ưu đãi cho giỏ hàng"><p role="status">Đang tải ưu đãi…</p><div></div></section>
        <footer class="order-dialog-footer">
            <p id="checkoutPromotionStatus" aria-live="polite"></p>
            <button class="button button-primary button-block" type="button" id="applyCheckoutPromotion" disabled>Áp dụng ưu đãi</button>
            <button class="button button-secondary button-block" type="button" id="removeCheckoutPromotion" hidden>Bỏ mã đã áp dụng</button>
        </footer>
    </section>
</dialog>
<?php endif; ?>
<dialog class="modal order-dialog" id="cartCheckout" aria-labelledby="cartCheckoutTitle">
    <form method="dialog" class="modal-form" id="cartCheckoutForm">
        <header class="order-dialog-heading"><h2 id="cartCheckoutTitle">Phương thức thanh toán</h2><button class="icon-button" type="button" data-close-modal aria-label="Quay lại giỏ hàng"><i data-lucide="x"></i></button></header>
        <fieldset class="order-methods">
            <legend class="order-visually-hidden">Chọn một phương thức</legend>
            <label><span class="order-entry-icon"><i data-lucide="qr-code"></i></span><span><strong>Chuyển khoản VietQR</strong><small>Quét mã hoặc mở ứng dụng ngân hàng</small></span><input type="radio" name="method" value="chuyen_khoan" checked></label>
            <label><span class="order-entry-icon"><i data-lucide="banknote"></i></span><span><strong>Tiền mặt</strong><small>Nhân viên thu tại bàn trước khi bếp làm món</small></span><input type="radio" name="method" value="tien_mat"></label>
        </fieldset>
        <div class="price-summary order-totals">
            <div><span>Tạm tính</span><strong data-checkout-subtotal>0đ</strong></div>
            <div><span>Giảm giá</span><strong data-checkout-discount>0đ</strong></div>
            <div class="price-total"><span>Còn phải trả</span><strong data-checkout-total>0đ</strong></div>
        </div>
        <p class="billing-alert" id="checkoutError" role="alert" hidden></p>
        <footer class="order-dialog-footer"><button class="button button-primary button-block button-large" type="submit">Xác nhận đặt món</button></footer>
    </form>
    <div class="modal-form" id="checkoutInvoice" hidden>
        <header class="order-dialog-heading"><h2 id="checkoutInvoiceTitle">Hóa đơn tại bàn</h2><button class="icon-button" type="button" data-close-modal aria-label="Đóng hóa đơn"><i data-lucide="x"></i></button></header>
        <iframe title="Hóa đơn và thanh toán" id="checkoutInvoiceFrame"></iframe>
        <a class="button button-secondary" id="checkoutInvoiceLink" href="<?= e(url('table-payment')) ?>">Mở hóa đơn toàn màn hình</a>
    </div>
</dialog>
