<?php
$money = function ($value) { return number_format($value, 0, ',', '.') . ' đ'; };
$sum = function ($key) use ($daily) { return array_sum(array_column($daily, $key)); };
$missing = $sum('missing');
?>
<section class="content-panel">
    <form class="billing-actions" method="get" action="<?= e(url('admin/reports')) ?>">
        <label class="field"><span>Từ ngày</span><input type="date" name="from" value="<?= $from ? e($from->format('Y-m-d')) : '' ?>" required></label>
        <label class="field"><span>Đến ngày</span><input type="date" name="to" value="<?= $to ? e($to->format('Y-m-d')) : '' ?>" required></label>
        <button class="button button-primary">Xem báo cáo</button>
        <button class="button button-secondary" name="format" value="xlsx">Tải Excel</button>
        <button class="button button-secondary" name="format" value="csv">Tải CSV</button>
    </form>
    <p>Chỉ tính hóa đơn đã thanh toán. Lãi/lỗ gộp bằng doanh thu sau giảm giá trừ giá vốn, chưa tính chi phí vận hành.</p>
    <?php if ($error): ?><p class="billing-alert" role="alert"><?= e($error) ?></p><?php endif; ?>
</section>
<?php if (!$error): ?>
<section class="stats-grid report-summary">
    <div class="stat-block"><div>Doanh thu sau giảm giá<br><strong><?= e($money($sum('revenue'))) ?></strong></div></div>
    <div class="stat-block"><div>Giá vốn đã ghi nhận<br><strong><?= e($money($sum('known_cost'))) ?></strong></div></div>
    <div class="stat-block"><div>Lãi/lỗ gộp<br><strong><?= $missing ? 'Thiếu giá vốn' : e($money($sum('revenue') - $sum('known_cost'))) ?></strong></div></div>
    <div class="stat-block"><div>Hóa đơn đã thanh toán<br><strong><?= (int) $sum('invoices') ?></strong></div></div>
</section>
<?php if ($feedback && $feedback['total']): ?>
    <p class="content-panel">Đánh giá đơn đã thanh toán trong kỳ <strong><?= number_format($feedback['average'], 1, ',', '.') ?>/5 sao</strong> · <?= (int) $feedback['total'] ?> lượt.</p>
<?php endif; ?>
<?php if ($missing): ?><p class="billing-alert" role="status">Một số hóa đơn thiếu giá vốn tại thời điểm đặt món. Các ngày có dữ liệu thiếu chưa thể tính lãi/lỗ đầy đủ.</p><?php endif; ?>
<section class="content-panel">
    <h2>Theo ngày thanh toán</h2>
    <?php if (!$daily): ?><p>Chưa có hóa đơn đã thanh toán trong khoảng ngày này.</p><?php else: ?>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Ngày</th><th>Hóa đơn</th><th>Doanh thu</th><th>Giảm giá</th><th>Giá vốn đã ghi nhận</th><th>Lãi/lỗ gộp</th></tr></thead>
        <tbody><?php foreach ($daily as $row): ?>
            <tr><td><?= e(date('d/m/Y', strtotime($row['day']))) ?></td><td><?= (int) $row['invoices'] ?></td>
                <td><?= e($money($row['revenue'])) ?></td><td><?= e($money($row['discount'])) ?></td>
                <td><?= e($money($row['known_cost'])) ?></td><td><?= $row['missing'] ? 'Thiếu giá vốn' : e($money($row['revenue'] - $row['known_cost'])) ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php if ($dishes): ?>
<section class="content-panel">
    <h2>Theo món và size</h2>
    <div class="table-wrap"><table class="data-table">
        <thead><tr><th>Món</th><th>Size</th><th>Số phần</th><th>Doanh số trước giảm giá</th><th>Giá vốn đã ghi nhận</th><th>Phần thiếu giá vốn</th></tr></thead>
        <tbody><?php foreach ($dishes as $dish): ?>
            <tr><td><?= e($dish['product']) ?></td><td><?= e($dish['size'] ?? '') ?></td><td><?= (int) $dish['quantity'] ?></td>
                <td><?= e($money($dish['sales'])) ?></td><td><?= e($money($dish['known_cost'])) ?></td><td><?= (int) $dish['missing'] ?></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
</section>
<?php endif; ?>
<?php endif; ?>

