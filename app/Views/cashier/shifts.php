<?php $money = function ($value) { return number_format($value, 0, ',', '.') . ' đ'; }; ?>
<section class="content-panel">
    <?php if ($active): ?>
        <h2>Ca mở lúc <?= e(date('H:i d/m/Y', strtotime($active['bat_dau']))) ?></h2>
        <div class="table-wrap"><table class="data-table"><thead><tr><th>Đầu ca</th><th>Thu tiền mặt</th><th>Chuyển khoản</th><th>Phương thức khác</th><th>Hoàn tiền</th><th>Hóa đơn còn chờ thu</th><th>Tiền mặt dự kiến</th></tr></thead>
        <tbody><tr>
            <?php foreach (array($active['tien_dau_ca'], $totals['cash'], $totals['transfer'], $totals['other'], $totals['refund'], $totals['pending'], $active['tien_dau_ca'] + $totals['cash'] - $totals['cash_refund']) as $value): ?>
                <td><?= e($money($value)) ?></td>
            <?php endforeach; ?>
        </tr></tbody></table></div>
    <?php endif; ?>
    <form class="billing-actions" method="post" action="<?= e(url('cashier/shifts')) ?>">
        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="<?= $active ? 'close' : 'open' ?>">
        <?php if ($active): ?><input type="hidden" name="id" value="<?= (int) $active['id'] ?>"><?php endif; ?>
        <label class="field"><span><?= $active ? 'Tiền mặt đếm được' : 'Tiền mặt đầu ca' ?></span><input name="amount" type="number" min="0" max="999999999999" step="1" required></label>
        <button class="button button-primary"><?= $active ? 'Chốt ca' : 'Mở ca' ?></button>
    </form>
</section>
<section class="content-panel">
    <h2>Lịch sử chốt ca</h2>
    <?php if (!$history): ?><p>Chưa có ca đã chốt.</p><?php else: ?>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Bắt đầu</th><th>Kết thúc</th><th>Người chốt</th><th>Đầu ca</th><th>Thu tiền mặt</th><th>Chuyển khoản</th><th>Phương thức khác</th><th>Hoàn tiền</th><th>Chờ thu</th><th>Tiền đếm</th><th>Chênh lệch</th></tr></thead>
        <tbody><?php foreach ($history as $shift): ?>
            <tr><td><?= e($shift['bat_dau']) ?></td><td><?= e($shift['ket_thuc']) ?></td><td><?= e($shift['nguoi_chot'] ?? '') ?></td>
                <?php foreach (array('tien_dau_ca','tong_tien_mat','tong_chuyen_khoan','tong_phuong_thuc_khac','tong_hoan','tong_cho_thu','tien_dem') as $key): ?>
                    <td><?= e($money($shift[$key])) ?></td>
                <?php endforeach; ?>
                <td><?= e($money($shift['tien_dem'] - $shift['tien_dau_ca'] - $shift['tong_tien_mat'] + $shift['hoan_tien_mat'])) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>

