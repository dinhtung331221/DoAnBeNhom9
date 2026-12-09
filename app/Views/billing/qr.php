<section class="billing-qr no-print">
    <div class="transfer-code-panel">
        <div class="transfer-code-caption"><i data-lucide="qr-code"></i><strong>VietQR</strong><span>TPBank</span></div>
        <div class="transfer-qr" data-transfer-qr="<?= e($billing->transferQrPayload($due, $invoice['ma_hoa_don'])) ?>"
            role="img" aria-label="<?= e('VietQR chuyển khoản ' . $money($due) . ' tới TPBank') ?>" hidden></div>
        <p class="transfer-qr-error" data-transfer-qr-error>Không hiển thị được mã QR. Bạn có thể nhập thông tin chuyển khoản bên dưới.</p>
        <?php if (!$staff): ?>
            <label class="field"><span>Ứng dụng ngân hàng</span>
                <select data-bank-app>
                    <?php foreach ($bankApps as $appId => $appName): ?>
                        <option value="<?= e($billing->bankAppUrl($invoice, $appId, $due)) ?>" <?= $appId === 'tpb' ? 'selected' : '' ?>><?= e($appName) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <a class="button button-primary" data-bank-link href="<?= e($billing->bankAppUrl($invoice, 'tpb', $due)) ?>" rel="noreferrer">Mở ứng dụng ngân hàng</a>
        <?php endif; ?>
    </div>
    <div class="transfer-details">
        <h2><?= e(\App\Services\InvoiceService::ACCOUNT_NAME) ?></h2>
        <dl>
            <div><dt>Số tài khoản TPBank</dt><dd><?= e(\App\Services\InvoiceService::ACCOUNT) ?></dd></div>
            <div><dt>Số tiền</dt><dd><?= e($money($due)) ?></dd></div>
            <div><dt>Nội dung chuyển khoản</dt><dd><?= e($invoice['ma_hoa_don']) ?></dd></div>
        </dl>
        <p>Quét mã bằng ứng dụng ngân hàng. Hóa đơn cập nhật khi nhân viên ghi nhận đã thu.</p>
    </div>
</section>
