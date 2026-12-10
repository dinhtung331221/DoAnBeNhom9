<?php
$paid = $invoice['trang_thai'] === 'paid';
$cancelled = $invoice['trang_thai'] === 'cancelled';
$labels = array('pending' => 'Chờ chế biến', 'preparing' => 'Đang chế biến', 'ready' => 'Sẵn sàng phục vụ', 'served' => 'Đã phục vụ', 'cancelled' => 'Đã hủy');
$progressByStatus = array('pending' => 0, 'preparing' => 50, 'ready' => 100, 'served' => 100);
$paidAmount = (int) $invoice['paid_amount'];
$due = max(0, (int) $invoice['tong_thanh_toan'] - $paidAmount);
$collectCash = $invoice['pending_method'] === 'tien_mat';
$collectTransfer = $invoice['pending_method'] === 'chuyen_khoan';
$partial = $invoice['trang_thai'] === 'partially_paid';
$title = $cancelled ? 'Hóa đơn đã hủy' : ($paid ? 'Phiếu thanh toán' : ($collectCash ? 'Hóa đơn tiền mặt' : ($collectTransfer && $due > 0 ? 'Thanh toán VietQR' : 'Hóa đơn')));
$status = $cancelled ? 'Đã hủy' : ($paid ? 'Đã thanh toán' : ($partial ? 'Đã thanh toán một phần' : ($collectCash ? 'Chờ thu tiền mặt' : 'Chờ xác nhận')));
$money = function ($value) { return number_format($value, 0, ',', '.') . ' ₫'; };
?>
<div class="billing-customer<?= $embedded ? ' embedded-invoice' : '' ?>">
    <?php if ($cancelled): ?><p class="billing-alert">Hóa đơn đã hủy do món thay đổi. Vui lòng liên hệ thu ngân.</p><?php endif; ?>
    <div class="billing-actions no-print">
        <?php if (!$embedded): ?><a class="text-link" href="<?= e(url($staff ? 'cashier' : 'table-payment')) ?>">← Danh sách hóa đơn</a><?php endif; ?>
        <?php if ($invoice['trang_thai'] !== 'cancelled'): ?>
        <button class="button button-primary" type="button" onclick="window.print()">In / Lưu PDF</button>
        <?php endif; ?>
        <?php if (!$paid && !$cancelled): ?>
        <a class="button button-secondary" href="<?= e(url('invoice?id=' . $invoice['id'] . ($embedded ? '&embedded=1' : ''))) ?>">Kiểm tra trạng thái</a>
        <?php endif; ?>
    </div>
    <?php if ($error = flash('billing_error')): ?><p class="billing-alert no-print" role="alert"><?= e($error) ?></p><?php endif; ?>
    <?php if ($paid && !$staff): ?>
        <section id="payment-feedback" class="payment-feedback no-print" aria-labelledby="payment-success-title">
            <div class="payment-success">
                <span class="payment-success-icon" aria-hidden="true"><i data-lucide="check"></i></span>
                <div><h2 id="payment-success-title">Thanh toán thành công</h2>
                    <p>Đã thanh toán <strong><?= e($money($invoice['tong_thanh_toan'])) ?></strong></p>
                </div>
            </div>
            <?php if ($returnSession): ?>
                <div class="billing-actions">
                    <?php if ($returnSession['request_id']): ?>
                        <span role="status">Đã báo trả bàn. Nhân viên sẽ kiểm tra bàn.</span>
                    <?php else: ?>
                        <button class="button button-secondary" type="button" data-api-action="tables/request-return"
                                data-id="<?= (int) $invoice['id'] ?>">Báo trả bàn</button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($canRate): ?>
                <div class="invoice-rating">
                    <h3>Đánh giá đơn hàng</h3>
                    <?php if ($rating): ?>
                        <p class="rating-thanks">Cảm ơn bạn đã đánh giá <strong><?= (int) $rating['so_sao'] ?>/5 sao</strong>.</p>
                        <?php if ($rating['nhan_xet'] !== null): ?><p class="rating-comment"><?= e($rating['nhan_xet']) ?></p><?php endif; ?>
                    <?php else: ?>
                        <?php
                        $reviewError = flash('review_error_' . $invoice['id']);
                        $reviewStars = flash('review_stars_' . $invoice['id']);
                        $reviewComment = flash('review_comment_' . $invoice['id']) ?? '';
                        ?>
                        <form method="post" action="<?= e(url('invoice/rating')) ?>">
                            <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="id" value="<?= (int) $invoice['id'] ?>">
                            <input type="hidden" name="embedded" value="<?= $embedded ? '1' : '0' ?>">
                            <fieldset>
                                <legend>Chọn số sao</legend>
                                <div class="rating-stars">
                                    <?php for ($star = 1; $star <= 5; $star++): ?>
                                        <label>
                                            <input type="radio" name="stars" value="<?= $star ?>" aria-label="<?= $star ?> sao" required <?= $reviewStars === $star ? 'checked' : '' ?>>
                                            <span aria-hidden="true">★</span>
                                        </label>
                                    <?php endfor; ?>
                                </div>
                            </fieldset>
                            <label class="field rating-comment-field">
                                <span>Nhận xét <small>(không bắt buộc)</small></span>
                                <textarea name="comment" rows="3" maxlength="500" placeholder="Bạn thấy món và phục vụ thế nào?"><?= e($reviewComment) ?></textarea>
                            </label>
                            <?php if ($reviewError): ?><p class="billing-alert" role="alert"><?= e($reviewError) ?></p><?php endif; ?>
                            <button type="submit" class="button button-primary">Gửi đánh giá</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php elseif (!\App\Core\Auth::check()): ?>
                <a class="text-link" href="<?= e(url('login?review=' . $invoice['id'])) ?>"<?= $embedded ? ' target="_top"' : '' ?>>Đăng nhập để đánh giá</a>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <article class="content-panel billing-panel" id="receipt"<?php if (!$paid && !$cancelled && !$staff): ?> data-watch-payment="<?= e($invoice['trang_thai'] . ':' . $invoice['pending_method'] . ':' . $due . ':' . count($items)) ?>"<?php endif; ?>>
        <h1><?= e($title) ?></h1>
        <p><strong><?= e($invoice['ma_hoa_don']) ?></strong> · <?= e($status) ?></p>
        <?php if ($paid): ?><p><?= e(date('H:i d/m/Y', strtotime($invoice['ngay_thanh_toan']))) ?><?= $cash ? ' · Tiền mặt' : ($invoice['method'] === 'chuyen_khoan' ? ' · Chuyển khoản' : '') ?></p><?php endif; ?>
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>Món</th><th>SL</th><th>Thành tiền</th></tr></thead>
            <tbody><?php foreach ($items as $item): ?>
                <tr><td><?= e($item['ten_san_pham_snapshot'] . ' · ' . $item['ten_size_snapshot']) ?><br><small><?= e($item['ten_ban']) ?></small>
                    <?php if (!$staff): ?>
                        <?php
                        $status = $item['item_status'];
                        $waitingCash = !$paid && $collectCash && !$cancelled && $status === 'pending';
                        $percent = $progressByStatus[$status] ?? 0;
                        ?>
                        <div class="no-print dish-progress" data-item-progress="<?= (int) $item['id'] ?>"
                            data-in-progress="<?= !$cancelled && in_array($status, array('pending','preparing','ready'), true) ? '1' : '0' ?>">
                            <div class="dish-progress-caption" aria-live="polite">
                                <span data-progress-label><?= e($cancelled ? 'Đã hủy' : ($waitingCash ? 'Chờ thu tiền mặt' : ($labels[$status] ?? 'Đang xử lý'))) ?></span>
                                <?php if (!$cancelled && $status !== 'cancelled' && !$waitingCash): ?><span data-progress-percent><?= $percent ?>%</span><?php endif; ?>
                            </div>
                            <?php if (!$cancelled && $status !== 'cancelled' && !$waitingCash): ?>
                                <progress aria-label="<?= e('Tiến độ ' . $item['ten_san_pham_snapshot']) ?>" value="<?= $percent ?>" max="100"></progress>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?></td>
                    <td><?= (int) $item['so_luong'] ?></td><td><?= e($money($item['thanh_tien'])) ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <dl class="billing-totals">
            <div><dt>Tạm tính</dt><dd><?= e($money($invoice['tong_tien_goc'])) ?></dd></div>
            <div><dt>Giảm giá<?= $invoice['promotion_code'] ? ' · ' . e($invoice['promotion_code']) : '' ?></dt><dd><?= e($money($invoice['tien_giam'])) ?></dd></div>
            <?php if ($partial): ?><div><dt>Đã thanh toán</dt><dd><?= e($money($paidAmount)) ?></dd></div><?php endif; ?>
            <div><dt><?= $paid ? 'Đã thanh toán' : ($cancelled ? 'Tổng hóa đơn đã hủy' : 'Cần thanh toán') ?></dt><dd><strong><?= e($money($paid || $cancelled ? $invoice['tong_thanh_toan'] : $due)) ?></strong></dd></div>
        </dl>
        <?php if (!$paid && !$cancelled && $collectCash && !$staff): ?>
            <p class="no-print" role="status"><?= $due > 0 ? 'Đã báo cho nhân viên đến thu tiền tại bàn. Bếp nhận đơn sau khi nhân viên ghi nhận đã thu tiền mặt.' : 'Đơn được giảm toàn bộ. Nhân viên sẽ xác nhận để chuyển đơn đến bếp.' ?></p>
        <?php endif; ?>
        <?php if (!$paid && !$cancelled && $collectTransfer): ?>
            <?php if ($due > 0): ?>
                <?php require BASE_PATH . '/app/Views/billing/qr.php'; ?>
            <?php else: ?>
                <p class="no-print" role="status">Đơn được giảm toàn bộ. Hãy chờ nhân viên xác nhận hóa đơn 0 đ.</p>
            <?php endif; ?>
        <?php endif; ?>
    </article>
</div>
