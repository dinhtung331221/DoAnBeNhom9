<main class="billing-customer">
    <a class="text-link" href="<?= e(url(isset($_SESSION['table_context']['token']) ? 'menu?token=' . rawurlencode($_SESSION['table_context']['token']) : 'customer')) ?>">← Về thực đơn</a>
    <section class="content-panel billing-panel">
        <h1>Hóa đơn của bạn</h1>
        <?php if ($error = flash('billing_error')): ?><p class="billing-alert" role="alert"><?= e($error) ?></p><?php endif; ?>
        <?php if (!$invoices): ?><p>Chọn phương thức thanh toán trong giỏ hàng để lập hóa đơn.</p><?php endif; ?>
        <?php foreach ($invoices as $invoice): ?>
            <a class="billing-row" href="<?= e(url('invoice?id=' . $invoice['id'])) ?>">
                <strong><?= e($invoice['ma_hoa_don']) ?></strong>
                <span><?= number_format($invoice['tong_thanh_toan'], 0, ',', '.') ?> ₫</span>
                <span><?= e(array('paid' => 'Đã thanh toán', 'cancelled' => 'Đã hủy', 'partially_paid' => 'Đã trả một phần')[$invoice['trang_thai']] ?? 'Chờ thanh toán') ?></span>
            </a>
            <?php if ($invoice['trang_thai'] === 'unpaid' && in_array($invoice['method'], array('tien_mat','chuyen_khoan'), true)): ?>
                <div class="invoice-options">
                    <h2>Phương thức thanh toán</h2>
                    <?php if ($invoice['method'] === 'chuyen_khoan' && (int) $invoice['tong_thanh_toan'] > 0): ?>
                        <?php $staff = false; $due = (int) $invoice['tong_thanh_toan'];
                            $money = function ($value) { return number_format($value, 0, ',', '.') . ' ₫'; };
                            require BASE_PATH . '/app/Views/billing/qr.php'; ?>
                    <?php else: ?>
                        <p><?= $invoice['method'] === 'tien_mat' ? 'Nhân viên sẽ đến bàn thu tiền.' : 'Hóa đơn này không cần chuyển tiền.' ?></p>
                    <?php endif; ?>
                    <?php if ($invoice['can_change_method']): ?>
                        <form method="post" action="<?= e(url('table-payment/method')) ?>" class="billing-actions">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int) $invoice['id'] ?>">
                            <?php if ($invoice['method'] === 'tien_mat'): ?>
                                <button class="button button-primary" name="method" value="chuyen_khoan">Hiện mã VietQR</button>
                            <?php else: ?>
                                <button class="button button-secondary" name="method" value="tien_mat">Đổi sang tiền mặt</button>
                            <?php endif; ?>
                        </form>
                        <?php if ($invoice['method'] === 'chuyen_khoan'): ?><small>Nếu đã chuyển khoản, hãy chờ nhân viên ghi nhận khoản thu.</small><?php endif; ?>
                    <?php else: ?>
                        <small>Liên hệ nhân viên nếu cần đổi phương thức thanh toán.</small>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </section>
</main>
