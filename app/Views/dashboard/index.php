<?php use App\Core\Auth; use App\Services\OrderService; ?>
<?php if (Auth::hasRole(array('admin', 'manager', 'cashier', 'waiter'))): ?>
<div class="cash-notifications" data-cash-notifications data-live-dashboard="collection" aria-live="polite">
    <?php foreach ($cashAlerts as $notice): ?>
        <div class="billing-alert">
            <strong><?= e($notice['tieu_de']) ?></strong>
            <p><?= e($notice['noi_dung']) ?> <?= number_format($notice['tong_thanh_toan'], 0, ',', '.') ?> ₫</p>
            <?php if (!Auth::hasRole('waiter')): ?><a class="text-link" href="<?= e(url('invoice?id=' . $notice['tham_chieu_id'])) ?>">Mở hóa đơn <?= e($notice['ma_hoa_don']) ?></a><?php endif; ?>
            <?php if (($notice['method'] === 'tien_mat' && Auth::hasRole(array('admin','manager','waiter'))) ||
                ($notice['method'] === 'chuyen_khoan' && Auth::hasRole(array('admin','manager')))): ?>
                <form class="billing-actions" method="post" action="<?= e(url('payments/record')) ?>">
                    <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="id" value="<?= (int) $notice['tham_chieu_id'] ?>">
                    <input type="hidden" name="method" value="<?= e($notice['method']) ?>">
                    <input type="hidden" name="amount" value="<?= (int) $notice['tong_thanh_toan'] ?>">
                    <?php if ($notice['method'] === 'tien_mat'): ?>
                        <button class="button button-secondary" name="received" value="cancel" onclick="return confirm('Hủy đơn đang chờ thu tiền mặt?')">Hủy đơn</button>
                    <?php else: ?>
                        <button class="button button-secondary" name="received" value="no">Chưa thu</button>
                    <?php endif; ?>
                    <button class="button button-primary" name="received" value="yes"><?= (int) $notice['tong_thanh_toan'] > 0 ? 'Đã thu' : 'Xác nhận hóa đơn 0 đ' ?></button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
<section class="stats-grid" data-live-dashboard="stats">
    <article class="stat-block"><div class="stat-icon coral"><i data-lucide="receipt-text"></i></div><div><span>Đơn hôm nay</span><strong><?= number_format($stats['orders_today']) ?></strong></div><small>Cập nhật trực tiếp từ hệ thống</small></article>
    <article class="stat-block"><div class="stat-icon amber"><i data-lucide="cooking-pot"></i></div><div><span>Món đang chờ</span><strong><?= number_format($stats['pending_items']) ?></strong></div><small>Đang chờ hoặc chế biến</small></article>
    <article class="stat-block"><div class="stat-icon teal"><i data-lucide="armchair"></i></div><div><span>Bàn đang dùng</span><strong><?= number_format($stats['occupied_tables']) ?></strong></div><small>Gồm bàn chờ thanh toán</small></article>
    <article class="stat-block"><div class="stat-icon ink"><i data-lucide="banknote"></i></div><div><span>Doanh thu hôm nay</span><strong><?= number_format($stats['revenue_today'], 0, ',', '.') ?>đ</strong></div><small>Hóa đơn đã thanh toán</small></article>
</section>

<section class="split-layout">
    <div class="content-panel wide-panel">
        <div class="panel-heading"><div><span class="eyebrow">SƠ ĐỒ PHỤC VỤ</span><h2>Trạng thái bàn</h2></div><?php if (Auth::hasRole(array('admin', 'manager'))): ?><a class="text-link" href="<?= url('admin/tables') ?>">Quản lý bàn <span>→</span></a><?php endif; ?></div>
        <div class="table-map" data-live-dashboard="tables">
            <?php foreach ($tables as $table): ?>
                <div class="table-tile status-<?= e(OrderService::tableStatus($table)) ?>">
                    <div><strong><?= e($table['ma_ban']) ?></strong><span><?= e($table['ten_ban']) ?></span></div>
                    <small><?= e($table['khu_vuc']) ?> · <?= (int) $table['suc_chua'] ?> chỗ</small>
                    <span class="status-label"><?= e(OrderService::tableStatusLabel($table)) ?></span>
                    <?php if ($table['open_session_id'] && $table['trang_thai'] !== 'available'): ?>
                        <button class="button button-secondary button-small table-return-button" type="button" data-api-action="tables/return"
                                data-id="<?= (int) $table['open_session_id'] ?>" data-confirm="Xác nhận khách đã rời bàn và bàn đã sẵn sàng?">Trả bàn</button>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <aside class="content-panel request-panel" data-live-dashboard="requests">
        <div class="panel-heading"><div><span class="eyebrow">YÊU CẦU MỚI</span><h2>Từ khách hàng</h2></div><span class="count-badge"><?= count($requests) ?></span></div>
        <div class="request-list">
            <?php if (!$requests): ?><div class="empty-state compact"><i data-lucide="bell-off"></i><p>Chưa có yêu cầu đang chờ.</p></div><?php endif; ?>
            <?php foreach ($requests as $request): ?>
                <div class="request-item"><div class="request-icon"><i data-lucide="bell-ring"></i></div><div><strong><?= e($request['ten_ban']) ?></strong><span><?= e($request['is_return'] ? 'Báo trả bàn' : (array('goi_nhan_vien' => 'Gọi nhân viên', 'yeu_cau_thanh_toan' => 'Yêu cầu thanh toán', 'them_dung_cu' => 'Thêm dụng cụ', 'khac' => 'Yêu cầu khác')[$request['loai_yeu_cau']] ?? 'Yêu cầu khác')) ?></span><small><?= e(date('H:i', strtotime($request['ngay_tao']))) ?></small>
                    <?php if ($request['is_return']): ?>
                        <button class="button button-secondary button-small" type="button" data-api-action="tables/return"
                                data-id="<?= (int) $request['phien_ban_id'] ?>" data-confirm="Xác nhận khách đã rời bàn và bàn đã sẵn sàng?">Trả bàn</button>
                    <?php elseif ($request['loai_yeu_cau'] !== 'yeu_cau_thanh_toan'): ?>
                        <button class="button button-secondary button-small" type="button" data-api-action="table-requests/complete" data-id="<?= (int) $request['id'] ?>">Đã xử lý</button>
                    <?php endif; ?></div></div>
            <?php endforeach; ?>
        </div>
    </aside>
</section>

<details class="content-panel dashboard-orders"><summary>Đơn hàng mới nhất</summary>
    <div class="panel-heading"><div><span class="eyebrow">HOẠT ĐỘNG GẦN ĐÂY</span><h2>Đơn hàng mới nhất</h2></div><?php if (Auth::hasRole(array('admin', 'manager'))): ?><a class="button button-secondary button-small" href="<?= url('kitchen') ?>"><i data-lucide="chef-hat"></i>Xem bếp</a><?php endif; ?></div>
    <div class="table-wrap"><table class="data-table"><thead><tr><th>Mã đơn</th><th>Bàn</th><th>Số món</th><th>Thời gian</th><th>Tổng tiền</th><th>Trạng thái</th></tr></thead><tbody>
    <?php if (!$orders): ?><tr><td colspan="6"><div class="empty-state compact"><p>Chưa có đơn hàng nào.</p></div></td></tr><?php endif; ?>
    <?php foreach ($orders as $order): ?><tr><td><strong><?= e($order['ma_don']) ?></strong></td><td><?= e($order['ten_ban']) ?></td><td><?= (int) $order['so_mon'] ?></td><td><?= e(date('H:i · d/m', strtotime($order['ngay_dat']))) ?></td><td><?= number_format($order['tong_tien_goc'], 0, ',', '.') ?>đ</td><td><span class="pill pill-<?= e($order['trang_thai']) ?>"><?= e($order['trang_thai']) ?></span></td></tr><?php endforeach; ?>
    </tbody></table></div>
</details>
