<?php

namespace App\Services;

use App\Core\Validator;
use DateTimeImmutable;
use RuntimeException;

class PromotionService
{
    public function prepare($pdo, $code, $subtotal, $quantity, $customerId = null, $lock = false)
    {
        $code = trim($code);
        if ($code === '') {
            return array('promotion' => null, 'discount' => 0, 'total' => $subtotal);
        }
        $statement = $pdo->prepare('SELECT * FROM khuyen_mai WHERE ma_code = ?' . ($lock ? ' FOR UPDATE' : ''));
        $statement->execute(array(strtoupper($code)));
        $promotion = $statement->fetch();
        if (!$promotion) {
            throw new RuntimeException('Mã giảm giá không tồn tại.');
        }

        return $this->evaluate($pdo, $promotion, $subtotal, $quantity, $customerId, new DateTimeImmutable(), $lock);
    }

    public function eligible($pdo, $subtotal, $quantity, $customerId)
    {
        $promotions = $pdo->prepare('SELECT * FROM khuyen_mai WHERE trang_thai = 1
            AND don_toi_thieu <= ? AND so_luong_toi_thieu <= ?');
        $promotions->execute(array($subtotal, $quantity));
        $now = new DateTimeImmutable();
        $offers = array();
        foreach ($promotions->fetchAll() as $promotion) {
            try {
                $quote = $this->evaluate($pdo, $promotion, $subtotal, $quantity, $customerId, $now, false);
                if ($quote['discount'] > 0) {
                    $conditions = array();
                    if ($promotion['so_luong_toi_thieu'] > 0) $conditions[] = 'Từ ' . $promotion['so_luong_toi_thieu'] . ' ly/món';
                    if ($promotion['don_toi_thieu'] > 0) $conditions[] = 'Đơn từ ' . number_format($promotion['don_toi_thieu'], 0, ',', '.') . ' đ';
                    $title = $promotion['loai_khuyen_mai'] === 'phan_tram'
                        ? rtrim(rtrim(number_format($promotion['gia_tri'], 2, ',', ''), '0'), ',') . '%'
                        : number_format($promotion['gia_tri'], 0, ',', '.') . ' đ';
                    if ($promotion['loai_khuyen_mai'] === 'phan_tram' && $promotion['gia_tri_toi_da'] !== null) {
                        $title .= ' · tối đa ' . number_format($promotion['gia_tri_toi_da'], 0, ',', '.') . ' đ';
                    }
                    $until = date('d/m/Y', strtotime($promotion['ngay_ket_thuc']));
                    if ($promotion['gio_bat_dau'] !== null && $promotion['gio_ket_thuc'] !== null) {
                        $until .= ' · ' . substr($promotion['gio_bat_dau'], 0, 5) . '–' . substr($promotion['gio_ket_thuc'], 0, 5) . ' mỗi ngày';
                    }
                    $offers[] = array('code' => $promotion['ma_code'], 'discount' => $quote['discount'], 'title' => 'Giảm ' . $title,
                        'conditions' => implode(' · ', array_merge(array($promotion['ma_code']), $conditions)), 'until' => $until);
                }
            } catch (RuntimeException $error) {
                if ($error instanceof \PDOException) throw $error;
                // The offer stopped qualifying or its usage limit was reached.
            }
        }
        usort($offers, static function ($left, $right) { return $right['discount'] <=> $left['discount']; });
        return array_slice($offers, 0, 5);
    }

    private function evaluate($pdo, $promotion, $subtotal, $quantity, $customerId, $now, $lock)
    {
        $unavailable = self::unavailableReason($promotion, $now);
        if ($unavailable !== null) {
            throw new RuntimeException($unavailable);
        }
        if ($promotion['gioi_han_moi_khach'] !== null) {
            if (!$customerId) {
                throw new RuntimeException('Mã này giới hạn theo tài khoản. Khách cần đăng nhập và áp dụng mã trong giỏ hàng.');
            }
            $limit = (int) $promotion['gioi_han_moi_khach'];
            // A locking read sees the latest uses even if the order transaction already read other rows.
            $query = $pdo->prepare("SELECT hk.id FROM hoa_don_khuyen_mai hk
                JOIN hoa_don h ON h.id = hk.hoa_don_id
                WHERE hk.khuyen_mai_id = ? AND hk.nguoi_su_dung = ? AND h.trang_thai <> 'cancelled'
                LIMIT " . $limit . ($lock ? ' FOR UPDATE' : ''));
            $query->execute(array($promotion['id'], $customerId));
            if (count($query->fetchAll(\PDO::FETCH_COLUMN)) >= $limit) {
                throw new RuntimeException('Tài khoản của bạn đã dùng hết lượt của mã này.');
            }
        }
        if ($quantity < (int) $promotion['so_luong_toi_thieu']) {
            throw new RuntimeException('Cần ít nhất ' . (int) $promotion['so_luong_toi_thieu'] . ' ly/món để dùng mã này.');
        }
        if ($subtotal < (int) $promotion['don_toi_thieu']) {
            throw new RuntimeException('Đơn cần tối thiểu ' . number_format($promotion['don_toi_thieu'], 0, ',', '.') . ' đ để dùng mã này.');
        }
        $discount = self::discount($promotion, $subtotal);
        return array('promotion' => $promotion, 'discount' => $discount, 'total' => $subtotal - $discount);
    }

    public static function unavailableReason($promotion, DateTimeImmutable $now)
    {
        if (!$promotion['trang_thai']) {
            return 'Mã giảm giá đã tắt.';
        }
        if ($promotion['so_lan_su_dung'] !== null && (int) $promotion['da_su_dung'] >= (int) $promotion['so_lan_su_dung']) {
            return 'Mã giảm giá đã hết lượt sử dụng.';
        }

        $from = $promotion['ngay_bat_dau'];
        $to = $promotion['ngay_ket_thuc'];
        $start = $promotion['gio_bat_dau'];
        $end = $promotion['gio_ket_thuc'];
        if ($start === null || $end === null) {
            $timestamp = $now->format('Y-m-d H:i:s');
            if ($timestamp < $from) return 'Mã giảm giá chưa đến ngày áp dụng.';
            if ($timestamp > $to) return 'Mã giảm giá đã hết hạn.';
            return null;
        }

        $clock = $now->format('H:i:s');
        $overnight = $start > $end;
        $date = $overnight && $clock < $end ? $now->modify('-1 day')->format('Y-m-d') : $now->format('Y-m-d');
        if ($date < substr($from, 0, 10)) return 'Mã giảm giá chưa đến ngày áp dụng.';
        if ($date > substr($to, 0, 10)) return 'Mã giảm giá đã hết hạn.';
        $inside = $overnight ? $clock >= $start || $clock < $end : $clock >= $start && $clock < $end;
        return $inside ? null : 'Mã giảm giá đang ngoài khung giờ áp dụng.';
    }

    public static function qualifies($rule, $subtotal, $quantity)
    {
        return $subtotal >= (int) $rule['don_toi_thieu'] && $quantity >= (int) ($rule['so_luong_toi_thieu'] ?? 0);
    }

    public static function discount($rule, $subtotal)
    {
        $amount = (float) $rule['gia_tri'];
        if ($rule['loai_khuyen_mai'] === 'phan_tram') {
            $amount = $subtotal * $amount / 100;
            if ($rule['gia_tri_toi_da'] !== null) {
                $amount = min($amount, (float) $rule['gia_tri_toi_da']);
            }
        }
        return (int) min($subtotal, round($amount));
    }

    public function reserve($pdo, $invoiceId, $promotion, $discount, $customerId = null)
    {
        $rule = array_intersect_key($promotion, array_flip(array('ma_code', 'loai_khuyen_mai', 'gia_tri', 'gia_tri_toi_da', 'don_toi_thieu', 'so_luong_toi_thieu')));
        $pdo->prepare('INSERT INTO hoa_don_khuyen_mai
            (hoa_don_id, khuyen_mai_id, so_tien_giam, nguoi_su_dung, quy_tac_snapshot) VALUES (?, ?, ?, ?, ?)')
            ->execute(array($invoiceId, $promotion['id'], $discount, $customerId, json_encode($rule, JSON_THROW_ON_ERROR)));
        $pdo->prepare('UPDATE khuyen_mai SET da_su_dung = COALESCE(da_su_dung, 0) + 1 WHERE id = ?')
            ->execute(array($promotion['id']));
    }

    public function release($pdo, $invoiceId)
    {
        $pdo->prepare('UPDATE khuyen_mai k JOIN hoa_don_khuyen_mai hk ON hk.khuyen_mai_id = k.id
            SET k.da_su_dung = GREATEST(0, COALESCE(k.da_su_dung, 0) - 1) WHERE hk.hoa_don_id = ?')
            ->execute(array($invoiceId));
    }

    public function validate($data)
    {
        $fields = array('id', 'ma_code', 'ten_khuyen_mai', 'loai_khuyen_mai', 'gia_tri', 'gia_tri_toi_da', 'don_toi_thieu',
            'tu_ngay', 'den_ngay', 'gio_bat_dau', 'gio_ket_thuc', 'so_lan_su_dung', 'gioi_han_moi_khach', 'so_luong_toi_thieu', 'trang_thai');
        $values = array();
        foreach ($fields as $field) {
            $value = $data[$field] ?? '';
            if (!is_string($value) && !is_int($value) && !($field === 'gia_tri' && is_float($value))) {
                throw new RuntimeException('Dữ liệu nhập không hợp lệ.');
            }
            $values[$field] = trim((string) $value);
        }
        $code = strtoupper($values['ma_code']);
        if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{1,49}$/D', $code)) {
            throw new RuntimeException('Mã cần từ 2 đến 50 ký tự, dùng chữ A–Z, số, dấu gạch ngang hoặc gạch dưới.');
        }
        $name = $values['ten_khuyen_mai'];
        if ($name === '' || mb_strlen($name) > 150) {
            throw new RuntimeException('Tên chương trình cần từ 1 đến 150 ký tự.');
        }
        $type = $values['loai_khuyen_mai'];
        $amount = $values['gia_tri'];
        if ($type === 'phan_tram') {
            if (!preg_match('/^[0-9]{1,3}(?:\.[0-9]{1,2})?$/D', $amount) || (float) $amount <= 0 || (float) $amount > 100) {
                throw new RuntimeException('Phần trăm giảm phải lớn hơn 0 và tối đa 100%, với tối đa 2 chữ số thập phân.');
            }
        } elseif ($type !== 'so_tien' || !preg_match('/^[0-9]{1,10}$/D', $amount) || (int) $amount < 1) {
            throw new RuntimeException('Số tiền giảm phải là số nguyên từ 1 đến 9.999.999.999 đ.');
        }

        $from = $values['tu_ngay'];
        $to = $values['den_ngay'];
        if (!$this->validDate($from) || !$this->validDate($to) || $from > $to) {
            throw new RuntimeException('Chọn khoảng ngày hợp lệ. Ngày kết thúc phải từ ngày bắt đầu trở đi.');
        }
        $start = $values['gio_bat_dau'];
        $end = $values['gio_ket_thuc'];
        if ($start !== '' || $end !== '') {
            if ($start === $end || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $start)
                || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $end)) {
                throw new RuntimeException('Chọn đủ hai mốc giờ khác nhau hoặc để trống cả hai để áp dụng cả ngày.');
            }
        }
        $total = $this->optionalLimit($values['so_lan_su_dung'], 'Tổng lượt');
        $personal = $this->optionalLimit($values['gioi_han_moi_khach'], 'Lượt mỗi tài khoản');
        if ($total !== null && $personal !== null && $personal > $total) {
            throw new RuntimeException('Lượt mỗi tài khoản không được vượt tổng lượt của mã.');
        }
        $minimum = $values['don_toi_thieu'] === '' ? '0' : $values['don_toi_thieu'];
        $cap = $type === 'phan_tram' && $values['gia_tri_toi_da'] !== '' ? $values['gia_tri_toi_da'] : null;
        $error = Validator::wholeDong($minimum, 'Đơn tối thiểu') ?? ($cap !== null ? Validator::wholeDong($cap, 'Mức giảm tối đa', 1) : null);
        if ($error) {
            throw new RuntimeException($error);
        }

        $minimumQuantity = $values['so_luong_toi_thieu'] === '0' ? 0 : ($this->optionalLimit($values['so_luong_toi_thieu'], 'Số ly/món tối thiểu') ?? 0);
        $id = $values['id'] === '' ? 0 : $this->optionalLimit($values['id'], 'Mã định danh');
        return array($id, array(
            'ma_code' => $code, 'ten_khuyen_mai' => $name, 'loai_khuyen_mai' => $type, 'gia_tri' => $amount,
            'gia_tri_toi_da' => $cap, 'don_toi_thieu' => $minimum, 'so_luong_toi_thieu' => $minimumQuantity,
            'ngay_bat_dau' => $from . ' 00:00:00',
            'ngay_ket_thuc' => $to . ' 23:59:59', 'gio_bat_dau' => $start === '' ? null : $start . ':00',
            'gio_ket_thuc' => $end === '' ? null : $end . ':00', 'so_lan_su_dung' => $total,
            'gioi_han_moi_khach' => $personal, 'trang_thai' => $values['trang_thai'] === '1' ? 1 : 0,
        ));
    }

    private function validDate($value)
    {
        if (!preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value)) return false;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value;
    }

    private function optionalLimit($value, $label)
    {
        if ($value === '') return null;
        if (!preg_match('/^[1-9][0-9]{0,9}$/D', $value) || (int) $value > 2147483647) {
            throw new RuntimeException($label . ' phải là số nguyên dương, tối đa 2.147.483.647.');
        }
        return (int) $value;
    }
}
