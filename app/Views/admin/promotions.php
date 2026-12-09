<?php
$money = static function ($value) { return number_format($value, 0, ',', '.') . ' đ'; };
$limit = static function ($value) { return $value === null ? 'Không giới hạn' : number_format($value, 0, ',', '.'); };
?>
<section class="toolbar">
    <div class="search-box"><i data-lucide="search"></i><input type="search" aria-label="Tìm mã giảm giá" placeholder="Tìm mã hoặc tên chương trình" data-table-search="promotionTable"></div>
    <button class="button button-primary" type="button" data-open-modal="promotionModal"><i data-lucide="plus"></i>Tạo mã giảm giá</button>
</section>
<section class="content-panel">
    <div class="table-wrap">
        <table class="data-table" id="promotionTable">
            <thead><tr><th>Mã giảm giá</th><th>Mức giảm và điều kiện</th><th>Lịch áp dụng</th><th>Lượt sử dụng</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
            <tbody>
            <?php if (!$promotions): ?><tr><td colspan="6">Chưa có mã giảm giá.</td></tr><?php endif; ?>
            <?php foreach ($promotions as $promotion): ?>
                <tr>
                    <td><strong><?= e($promotion['ma_code']) ?></strong><small class="block-muted"><?= e($promotion['ten_khuyen_mai']) ?></small></td>
                    <td>
                        <strong><?= $promotion['loai_khuyen_mai'] === 'phan_tram' ? e(rtrim(rtrim(number_format($promotion['gia_tri'], 2, ',', ''), '0'), ',') . '%') : e($money($promotion['gia_tri'])) ?></strong>
                        <?php if ($promotion['gia_tri_toi_da'] !== null): ?><small class="block-muted">Tối đa <?= e($money($promotion['gia_tri_toi_da'])) ?></small><?php endif; ?>
                        <?php if ($promotion['so_luong_toi_thieu'] > 0): ?><small class="block-muted">Từ <?= (int) $promotion['so_luong_toi_thieu'] ?> ly/món</small><?php endif; ?>
                        <?php if ($promotion['don_toi_thieu'] > 0): ?><small class="block-muted">Đơn từ <?= e($money($promotion['don_toi_thieu'])) ?></small><?php endif; ?>
                    </td>
                    <td>
                        <?= e(date('d/m/Y', strtotime($promotion['ngay_bat_dau']))) ?> – <?= e(date('d/m/Y', strtotime($promotion['ngay_ket_thuc']))) ?>
                        <?php if ($promotion['gio_bat_dau'] !== null): ?>
                            <small class="block-muted"><?= e(substr($promotion['gio_bat_dau'], 0, 5) . ' – ' . substr($promotion['gio_ket_thuc'], 0, 5)) ?><?= $promotion['gio_bat_dau'] > $promotion['gio_ket_thuc'] ? ' ngày hôm sau' : ' mỗi ngày' ?></small>
                        <?php else: ?><small class="block-muted">Cả ngày</small><?php endif; ?>
                    </td>
                    <td><strong><?= (int) $promotion['da_su_dung'] ?> / <?= e($limit($promotion['so_lan_su_dung'])) ?></strong><small class="block-muted"><?= e($limit($promotion['gioi_han_moi_khach'])) ?><?= $promotion['gioi_han_moi_khach'] === null ? ' theo khách' : ' lượt / khách' ?></small></td>
                    <td><span class="pill <?= $promotion['availability'] === null ? 'pill-active' : 'pill-inactive' ?>"><?= e($promotion['availability'] ?? 'Đang áp dụng') ?></span></td>
                    <td><button class="button button-secondary button-small" type="button" data-edit-promotion="<?= e(json_encode($promotion, JSON_UNESCAPED_UNICODE)) ?>" aria-label="<?= e('Sửa mã ' . $promotion['ma_code']) ?>">Sửa</button></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<dialog class="modal modal-wide" id="promotionModal" aria-labelledby="promotionTitle">
    <form class="modal-form" data-api-form="promotions/save">
        <div class="modal-heading"><h2 id="promotionTitle" data-modal-title>Thêm mã giảm giá</h2><button class="icon-button" type="button" data-close-modal aria-label="Đóng"><i data-lucide="x"></i></button></div>
        <input name="id" type="hidden">
        <div class="form-grid">
            <label class="field"><span>Mã giảm giá</span><input name="ma_code" placeholder="MUA2GIAM10" minlength="2" maxlength="50" autocapitalize="characters" required></label>
            <label class="field"><span>Tên chương trình</span><input name="ten_khuyen_mai" placeholder="Mua 2 ly giảm 10%" maxlength="150" required></label>
            <label class="field"><span>Kiểu giảm</span><select name="loai_khuyen_mai"><option value="phan_tram">Phần trăm (%)</option><option value="so_tien">Số tiền (đ)</option></select></label>
            <label class="field"><span data-promotion-value-label>Mức giảm (%)</span><input name="gia_tri" type="number" min="0.01" max="100" step="0.01" required></label>
            <label class="field"><span>Từ ngày</span><input type="date" name="tu_ngay" min="1000-01-01" max="9999-12-31" value="<?= e(date('Y-m-d')) ?>" required></label>
            <label class="field"><span>Đến hết ngày</span><input type="date" name="den_ngay" min="1000-01-01" max="9999-12-31" value="<?= e(date('Y-m-d')) ?>" required></label>
        </div>
        <fieldset class="price-fieldset">
            <legend>Khung giờ hằng ngày</legend>
            <div class="form-grid">
                <label class="field"><span>Giờ bắt đầu</span><input type="time" name="gio_bat_dau"></label>
                <label class="field"><span>Giờ kết thúc</span><input type="time" name="gio_ket_thuc"></label>
            </div>
            <small class="block-muted">Để trống cả hai để áp dụng cả ngày. Ví dụ 22:00–02:00 kết thúc vào sáng hôm sau.</small>
        </fieldset>
        <div class="form-grid">
            <label class="field"><span>Tổng lượt</span><input name="so_lan_su_dung" type="number" min="1" max="2147483647" step="1" placeholder="Không giới hạn"></label>
            <label class="field"><span>Lượt mỗi tài khoản khách</span><input name="gioi_han_moi_khach" type="number" min="1" max="2147483647" step="1" placeholder="Không giới hạn"></label>
            <label class="field"><span>Số ly/món tối thiểu</span><input name="so_luong_toi_thieu" type="number" min="0" max="2147483647" step="1" placeholder="Ví dụ 2"></label>
            <label class="field"><span>Giá trị đơn tối thiểu (đ)</span><input name="don_toi_thieu" type="number" min="0" max="999999999999" step="1" placeholder="Không bắt buộc"></label>
            <label class="field" data-promotion-cap><span>Mức giảm tối đa (đ)</span><input name="gia_tri_toi_da" type="number" min="1" max="999999999999" step="1" placeholder="Không bắt buộc"></label>
        </div>
        <label class="switch-row"><strong>Bật mã giảm giá</strong><input name="trang_thai" type="checkbox" value="1" checked></label>
        <p class="billing-alert" data-form-error role="alert" hidden></p>
        <div class="modal-actions"><button class="button button-secondary" type="button" data-close-modal>Hủy</button><button class="button button-primary" type="submit">Lưu mã giảm giá</button></div>
    </form>
</dialog>
