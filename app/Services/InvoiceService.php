<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use RuntimeException;

class InvoiceService
{
    const BANK_BIN = '970423';
    const ACCOUNT = '79206033999';
    const ACCOUNT_NAME = 'TRAN KHAI';

    public function customerInvoiceIds()
    {
        $ids = array_keys($_SESSION['customer_invoices'] ?? array());
        if (Auth::hasRole('customer')) {
            $query = Database::connection()->prepare("SELECT DISTINCT hoa_don_id FROM lich_su_hoa_don
                WHERE loai_thao_tac = 'tao' AND nguoi_thuc_hien = ?");
            $query->execute(array(Auth::id()));
            $ids = array_merge($ids, $query->fetchAll(\PDO::FETCH_COLUMN));
        }
        return array_unique(array_map('intval', $ids));
    }

    public function openCustomerInvoice($pdo, $table, $sessionId, $method, $promotionCode, $expectedTotal)
    {
        $customerId = Auth::hasRole('customer') ? Auth::id() : null;
        $quote = $this->calculate($pdo, $sessionId, $promotionCode, true, false, $customerId);
        if ($expectedTotal !== null && (int) $expectedTotal !== (int) $quote['total']) {
            throw new RuntimeException('Số tiền đã thay đổi. Hãy áp dụng lại mã giảm giá.');
        }
        $code = 'HD' . strtoupper(bin2hex(random_bytes(6)));
        $pdo->prepare('INSERT INTO hoa_don (ma_hoa_don, tong_tien_goc, tien_giam, tong_thanh_toan) VALUES (?, ?, ?, ?)')
            ->execute(array($code, $quote['subtotal'], $quote['discount'], $quote['total']));
        $id = (int) $pdo->lastInsertId();
        if ($quote['promotion']) {
            (new PromotionService())->reserve($pdo, $id, $quote['promotion'], $quote['discount'], $customerId);
        }
        $pdo->prepare('INSERT INTO hoa_don_phien_ban (hoa_don_id, phien_ban_id) VALUES (?, ?)')
            ->execute(array($id, $sessionId));
        $line = $pdo->prepare('INSERT INTO chi_tiet_hoa_don (hoa_don_id, chi_tiet_don_hang_id, so_luong, don_gia, thanh_tien)
            VALUES (?, ?, ?, ?, ?)');
        foreach ($quote['items'] as $item) {
            $line->execute(array($id, $item['id'], $item['so_luong'], $item['don_gia'], $item['thanh_tien']));
        }
        $pdo->prepare("INSERT INTO thanh_toan (hoa_don_id, phuong_thuc, so_tien, trang_thai)
            VALUES (?, ?, ?, 'cho_thanh_toan')")->execute(array($id, $method, $quote['total']));
        $pdo->prepare("INSERT INTO lich_su_hoa_don (hoa_don_id, loai_thao_tac, mo_ta, nguoi_thuc_hien)
            VALUES (?, 'tao', 'Khách lập hóa đơn từ giỏ hàng.', ?)")->execute(array($id, Auth::id()));
        $label = $method === 'tien_mat' ? 'Yêu cầu thu tiền mặt' : 'Chờ ghi nhận chuyển khoản';
        $pdo->prepare("INSERT INTO yeu_cau_ban (phien_ban_id, loai_yeu_cau, noi_dung) VALUES (?, 'yeu_cau_thanh_toan', ?)")
            ->execute(array($sessionId, $label));
        $pdo->prepare("INSERT INTO thong_bao (user_id, loai_thong_bao, tieu_de, noi_dung, tham_chieu_id)
            SELECT id, 'yeu_cau_thanh_toan', ?, ?, ? FROM users WHERE role IN ('admin','manager','cashier') AND trang_thai = 1")
            ->execute(array($label, $table['ten_ban'] . ' · ' . $code, $id));
        $pdo->prepare("UPDATE ban_an SET trang_thai = 'waiting_payment' WHERE id = ?")->execute(array($table['ban_id']));
        return $id;
    }

    public function cancelInvoiceForItem($pdo, $itemId)
    {
        $lookup = $pdo->prepare("SELECT h.id, h.trang_thai, h.tien_giam FROM hoa_don h
            JOIN chi_tiet_hoa_don l ON l.hoa_don_id = h.id
            WHERE l.chi_tiet_don_hang_id = ? AND h.trang_thai <> 'cancelled'");
        $lookup->execute(array($itemId));
        foreach ($lookup->fetchAll() as $invoice) {
            if ($invoice['trang_thai'] !== 'unpaid') {
                throw new RuntimeException('Món đã ghi nhận tiền. Hãy liên hệ thu ngân để xử lý hoàn tiền.');
            }
            $remaining = $pdo->prepare('SELECT COUNT(*) AS item_count, COALESCE(SUM(l.thanh_tien), 0) AS subtotal, SUM(l.so_luong) AS quantity
                FROM chi_tiet_hoa_don l JOIN chi_tiet_don_hang c ON c.id = l.chi_tiet_don_hang_id
                WHERE l.hoa_don_id = ? AND c.id <> ? AND c.trang_thai <> \'cancelled\'');
            $remaining->execute(array($invoice['id'], $itemId));
            $balance = $remaining->fetch();
            if ((int) $balance['item_count'] > 0) {
                $ruleQuery = $pdo->prepare('SELECT quy_tac_snapshot FROM hoa_don_khuyen_mai WHERE hoa_don_id = ? LIMIT 1');
                $ruleQuery->execute(array($invoice['id']));
                $snapshot = $ruleQuery->fetchColumn();
                $rule = $snapshot ? json_decode($snapshot, true, 512, JSON_THROW_ON_ERROR) : null;
                $discount = min((int) $invoice['tien_giam'], (int) $balance['subtotal']);
                if ($rule && !PromotionService::qualifies($rule, $balance['subtotal'], $balance['quantity'])) {
                    $discount = 0;
                    (new PromotionService())->release($pdo, $invoice['id']);
                    $pdo->prepare('DELETE FROM hoa_don_khuyen_mai WHERE hoa_don_id = ?')->execute(array($invoice['id']));
                } else {
                    if ($rule) $discount = PromotionService::discount($rule, $balance['subtotal']);
                    $pdo->prepare('UPDATE hoa_don_khuyen_mai SET so_tien_giam = ? WHERE hoa_don_id = ?')
                        ->execute(array($discount, $invoice['id']));
                }
                $total = (int) $balance['subtotal'] - $discount;
                $pdo->prepare('DELETE FROM chi_tiet_hoa_don WHERE hoa_don_id = ? AND chi_tiet_don_hang_id = ?')
                    ->execute(array($invoice['id'], $itemId));
                $pdo->prepare('UPDATE hoa_don SET tong_tien_goc = ?, tien_giam = ?, tong_thanh_toan = ? WHERE id = ?')
                    ->execute(array($balance['subtotal'], $discount, $total, $invoice['id']));
                $pdo->prepare("UPDATE thanh_toan SET so_tien = ? WHERE hoa_don_id = ? AND trang_thai = 'cho_thanh_toan'")
                    ->execute(array($total, $invoice['id']));
                $pdo->prepare("INSERT INTO lich_su_hoa_don (hoa_don_id, loai_thao_tac, mo_ta, nguoi_thuc_hien)
                    VALUES (?, 'cap_nhat', 'Cập nhật số tiền vì một món bị hủy.', ?)")
                    ->execute(array($invoice['id'], Auth::id()));
                continue;
            }
            $this->cancelUnpaidInvoice($pdo, $invoice['id']);
        }
    }

    private function cancelUnpaidInvoice($pdo, $invoiceId)
    {
        (new PromotionService())->release($pdo, $invoiceId);
        $pdo->prepare("UPDATE hoa_don SET trang_thai = 'cancelled' WHERE id = ?")->execute(array($invoiceId));
        $pdo->prepare("UPDATE thanh_toan SET trang_thai = 'that_bai' WHERE hoa_don_id = ? AND trang_thai = 'cho_thanh_toan'")
            ->execute(array($invoiceId));
        $pdo->prepare("UPDATE yeu_cau_ban y JOIN hoa_don_phien_ban l ON l.phien_ban_id = y.phien_ban_id
            SET y.trang_thai = 'cancelled', y.ngay_xu_ly = NOW(), y.nhan_vien_xu_ly = ?
            WHERE l.hoa_don_id = ? AND y.loai_yeu_cau = 'yeu_cau_thanh_toan' AND y.trang_thai IN ('pending','processing')")
            ->execute(array(Auth::id(), $invoiceId));
        $pdo->prepare("UPDATE ban_an b JOIN phien_ban p ON p.ban_id = b.id JOIN hoa_don_phien_ban l ON l.phien_ban_id = p.id
            SET b.trang_thai = 'occupied' WHERE l.hoa_don_id = ? AND b.trang_thai = 'waiting_payment'")
            ->execute(array($invoiceId));
        $pdo->prepare("UPDATE thong_bao SET da_doc = 1 WHERE loai_thong_bao = 'yeu_cau_thanh_toan' AND tham_chieu_id = ?")->execute(array($invoiceId));
        $pdo->prepare("INSERT INTO lich_su_hoa_don (hoa_don_id, loai_thao_tac, mo_ta, nguoi_thuc_hien)
            VALUES (?, 'huy', 'Hóa đơn thay đổi do món bị hủy.', ?)")->execute(array($invoiceId, Auth::id()));
    }

    public function bankAppUrl($invoice, $app, $amount)
    {
        return 'https://dl.vietqr.io/pay?' . http_build_query(array(
            'app' => $app, 'ba' => self::ACCOUNT . '@tpb', 'am' => $amount,
            'tn' => $invoice['ma_hoa_don'], 'bn' => self::ACCOUNT_NAME
        ), '', '&', PHP_QUERY_RFC3986);
    }

    public function transferQrPayload($amount, $reference)
    {
        $beneficiary = $this->qrField('00', self::BANK_BIN) . $this->qrField('01', self::ACCOUNT);
        $transfer = $this->qrField('00', 'A000000727') . $this->qrField('01', $beneficiary)
            . $this->qrField('02', 'QRIBFTTA');
        $payload = '000201010212' . $this->qrField('38', $transfer)
            . '5303704' . $this->qrField('54', (string) (int) $amount) . '5802VN'
            . $this->qrField('62', $this->qrField('08', $reference)) . '6304';

        // VietQR uses CRC-16/CCITT-FALSE over all fields through the CRC header.
        $crc = 0xFFFF;
        foreach (str_split($payload) as $byte) {
            $crc ^= ord($byte) << 8;
            for ($bit = 0; $bit < 8; $bit++) {
                $crc = (($crc << 1) ^ (($crc & 0x8000) ? 0x1021 : 0)) & 0xFFFF;
            }
        }
        return $payload . sprintf('%04X', $crc);
    }

    private function qrField($tag, $value)
    {
        return $tag . sprintf('%02d', strlen($value)) . $value;
    }

    public function dashboardData()
    {
        $pdo = Database::connection();
        $sessions = $pdo->query(
            "SELECT p.id AS session_id, p.ma_phien, p.thoi_gian_bat_dau,
                    b.id AS table_id, b.ma_ban, b.ten_ban, b.khu_vuc, b.trang_thai AS table_status,
                    (SELECT COUNT(*) FROM don_hang d WHERE d.phien_ban_id = p.id AND d.trang_thai <> 'cancelled') AS order_count,
                    (SELECT COUNT(*) FROM yeu_cau_ban y WHERE y.phien_ban_id = p.id AND y.loai_yeu_cau = 'yeu_cau_thanh_toan' AND y.trang_thai IN ('pending','processing')) AS payment_requested
               FROM phien_ban p INNER JOIN ban_an b ON b.id = p.ban_id
              WHERE p.trang_thai = 'open'
                AND EXISTS (SELECT 1 FROM don_hang d2 WHERE d2.phien_ban_id = p.id AND d2.trang_thai <> 'cancelled')
              ORDER BY (b.trang_thai = 'waiting_payment') DESC, p.thoi_gian_bat_dau"
        )->fetchAll();

        $items = $pdo->query(
            "SELECT d.phien_ban_id AS session_id, c.id, c.ten_san_pham_snapshot, c.ten_size_snapshot,
                    c.so_luong, c.don_gia, c.ghi_chu,
                    (SELECT MAX(h.id) FROM chi_tiet_hoa_don l JOIN hoa_don h ON h.id = l.hoa_don_id
                      WHERE l.chi_tiet_don_hang_id = c.id AND h.trang_thai = 'paid') AS paid_invoice_id
               FROM chi_tiet_don_hang c INNER JOIN don_hang d ON d.id = c.don_hang_id
               INNER JOIN phien_ban p ON p.id = d.phien_ban_id
              WHERE p.trang_thai = 'open' AND d.trang_thai <> 'cancelled' AND c.trang_thai <> 'cancelled'
              ORDER BY d.ngay_dat, c.id"
        )->fetchAll();
        $itemsBySession = array();
        foreach ($items as $item) {
            $key = (int) $item['session_id'];
            if (!isset($itemsBySession[$key])) {
                $itemsBySession[$key] = array();
            }
            $item['so_luong'] = (int) $item['so_luong'];
            $item['don_gia'] = (float) $item['don_gia'];
            $item['thanh_tien'] = $item['so_luong'] * $item['don_gia'];
            $itemsBySession[$key][] = $item;
        }
        $invoiceRows = $pdo->query(
            "SELECT hp.phien_ban_id, h.id AS invoice_id, h.ma_hoa_don, h.tong_tien_goc, h.tien_giam,
                    h.tong_thanh_toan, h.trang_thai AS invoice_status,
                    COALESCE((SELECT SUM(t.so_tien) FROM thanh_toan t WHERE t.hoa_don_id = h.id AND t.trang_thai = 'da_thanh_toan'), 0) AS paid_amount,
                    (SELECT t.phuong_thuc FROM thanh_toan t WHERE t.hoa_don_id = h.id AND t.trang_thai = 'cho_thanh_toan' LIMIT 1) AS requested_method,
                    (SELECT t.phuong_thuc FROM thanh_toan t WHERE t.hoa_don_id = h.id AND t.trang_thai = 'da_thanh_toan' ORDER BY t.id DESC LIMIT 1) AS paid_method,
                    (SELECT COALESCE(JSON_VALUE(hk.quy_tac_snapshot, '$.ma_code'), k.ma_code) FROM hoa_don_khuyen_mai hk INNER JOIN khuyen_mai k ON k.id = hk.khuyen_mai_id WHERE hk.hoa_don_id = h.id LIMIT 1) AS promotion_code
               FROM hoa_don_phien_ban hp INNER JOIN hoa_don h ON h.id = hp.hoa_don_id
               INNER JOIN phien_ban p ON p.id = hp.phien_ban_id
              WHERE p.trang_thai = 'open' AND h.trang_thai IN ('unpaid','partially_paid','paid')
              ORDER BY h.id DESC"
        )->fetchAll();
        $invoiceBySession = array();
        $paidInvoiceBySession = array();
        foreach ($invoiceRows as $invoiceRow) {
            $sessionId = (int) $invoiceRow['phien_ban_id'];
            if ($invoiceRow['invoice_status'] === 'paid') {
                $paidInvoiceBySession[$sessionId] ??= $invoiceRow;
            } else {
                $invoiceBySession[$sessionId] ??= $invoiceRow;
            }
        }
        foreach ($sessions as &$session) {
            $session['session_id'] = (int) $session['session_id'];
            $session['table_id'] = (int) $session['table_id'];
            $session['order_count'] = (int) $session['order_count'];
            $sessionId = $session['session_id'];
            $session['payment_requested'] = (int) $session['payment_requested'];
            $items = $itemsBySession[$sessionId] ?? array();
            $unpaidItems = array_values(array_filter($items, static function ($item) {
                return $item['paid_invoice_id'] === null;
            }));
            $invoice = $invoiceBySession[$sessionId] ?? null;
            $session['items'] = $unpaidItems;
            if (!$invoice && !$unpaidItems && isset($paidInvoiceBySession[$sessionId])) {
                $invoice = $paidInvoiceBySession[$sessionId];
                $session['items'] = array_values(array_filter($items, static function ($item) use ($invoice) {
                    return (int) $item['paid_invoice_id'] === (int) $invoice['invoice_id'];
                }));
            }
            $subtotal = array_sum(array_column($unpaidItems, 'thanh_tien'));
            $session['invoice_id'] = $invoice ? (int) $invoice['invoice_id'] : null;
            $session['requested_method'] = $invoice ? $invoice['requested_method'] : null;
            $session['paid_method'] = $invoice ? $invoice['paid_method'] : null;
            $session['invoice_status'] = $invoice ? $invoice['invoice_status'] : 'unpaid';
            $session['invoice_subtotal'] = $invoice ? (float) $invoice['tong_tien_goc'] : $subtotal;
            $session['discount'] = $invoice ? (float) $invoice['tien_giam'] : 0;
            $session['invoice_total'] = $invoice ? (float) $invoice['tong_thanh_toan'] : $subtotal;
            $session['paid_amount'] = $invoice ? (float) $invoice['paid_amount'] : 0;
            $session['remaining'] = $session['invoice_status'] === 'paid'
                ? 0 : max(0, $session['invoice_total'] - $session['paid_amount']);
            $session['promotion_code'] = $invoice ? $invoice['promotion_code'] : null;
        }
        unset($session);

        $stats = array(
            'waiting' => (int) $pdo->query("SELECT COUNT(DISTINCT y.phien_ban_id) FROM yeu_cau_ban y INNER JOIN phien_ban p ON p.id = y.phien_ban_id WHERE p.trang_thai = 'open' AND y.loai_yeu_cau = 'yeu_cau_thanh_toan' AND y.trang_thai IN ('pending','processing')")->fetchColumn(),
            'open_total' => array_sum(array_column($sessions, 'remaining')),
            'paid_today' => (float) $pdo->query("SELECT COALESCE(SUM(tong_thanh_toan),0) FROM hoa_don WHERE trang_thai = 'paid' AND DATE(ngay_thanh_toan) = CURDATE()")->fetchColumn(),
            'invoice_count' => (int) $pdo->query("SELECT COUNT(*) FROM hoa_don WHERE trang_thai = 'paid' AND DATE(ngay_thanh_toan) = CURDATE()")->fetchColumn(),
        );
        $recent = $pdo->query(
            "SELECT h.id, h.ma_hoa_don, h.tong_thanh_toan, COALESCE(h.ngay_thanh_toan,h.ngay_tao) AS ngay_thanh_toan, h.trang_thai, u.ho_ten,
                    (SELECT t.phuong_thuc FROM thanh_toan t WHERE t.hoa_don_id = h.id AND t.trang_thai = 'da_thanh_toan' ORDER BY t.id DESC LIMIT 1) AS paid_method,
                    GROUP_CONCAT(DISTINCT b.ten_ban ORDER BY b.ten_ban SEPARATOR ', ') AS ten_ban
               FROM hoa_don h
               LEFT JOIN users u ON u.id = h.nhan_vien_thanh_toan
               LEFT JOIN hoa_don_phien_ban hp ON hp.hoa_don_id = h.id
               LEFT JOIN phien_ban p ON p.id = hp.phien_ban_id
               LEFT JOIN ban_an b ON b.id = p.ban_id
              WHERE h.trang_thai = 'paid' OR (h.trang_thai = 'unpaid' AND EXISTS (SELECT 1 FROM thanh_toan t WHERE t.hoa_don_id = h.id AND t.phuong_thuc = 'tien_mat' AND t.trang_thai = 'cho_thanh_toan'))
              GROUP BY h.id ORDER BY (h.trang_thai = 'unpaid') DESC, COALESCE(h.ngay_thanh_toan,h.ngay_tao) DESC, h.id DESC LIMIT 8"
        )->fetchAll();
        return array('sessions' => $sessions, 'stats' => $stats, 'recent' => $recent);
    }

    public function quote($sessionId, $promotionCode = '')
    {
        $pdo = Database::connection();
        $state = $this->invoiceState($pdo, (int) $sessionId);
        $quote = $this->calculate($pdo, (int) $sessionId, $state && ($state['paid_amount'] > 0 || $state['requested_method']) ? '' : trim($promotionCode), false);
        if ($state && ($state['paid_amount'] > 0 || $state['requested_method'])) {
            $quote['subtotal'] = (float) $state['tong_tien_goc'];
            $quote['discount'] = (float) $state['tien_giam'];
            $quote['total'] = (float) $state['tong_thanh_toan'];
            $quote['invoice_status'] = $state['invoice_status'];
            $quote['promotion_code'] = $state['promotion_code'];
        } else {
            $quote['invoice_status'] = 'unpaid';
            $quote['promotion_code'] = $quote['promotion'] ? $quote['promotion']['ma_code'] : null;
        }
        $quote['paid'] = $state ? (float) $state['paid_amount'] : 0;
        $quote['remaining'] = max(0, $quote['total'] - $quote['paid']);
        return $quote;
    }

    public static function lockShiftLedger($pdo)
    {
        if ((int) $pdo->query("SELECT GET_LOCK(CONCAT(DATABASE(), '.tabletap-shift'), 5)")->fetchColumn() !== 1) {
            throw new RuntimeException('Quầy đang cập nhật giao dịch. Vui lòng thử lại.');
        }
    }

    public static function unlockShiftLedger($pdo)
    {
        $pdo->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.tabletap-shift'))")->fetchColumn();
    }

    public function pay($sessionId, $promotionCode, $method, $amount, $note = '', $reference = '', $expectedInvoice = null)
    {
        $methods = array('tien_mat', 'chuyen_khoan', 'vi_dien_tu', 'the_ngan_hang');
        if (!in_array($method, $methods, true)) {
            throw new RuntimeException('Phương thức thanh toán không hợp lệ.');
        }
        $pdo = Database::connection();
        self::lockShiftLedger($pdo);
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT b.id FROM ban_an b WHERE b.id = (SELECT ban_id FROM phien_ban WHERE id = ?) FOR UPDATE');
            $lock->execute(array($sessionId));
            $lock->fetchColumn();
            $existingState = $this->invoiceState($pdo, (int) $sessionId);
            $quote = $this->calculate($pdo, (int) $sessionId, $existingState && ($existingState['paid_amount'] > 0 || $existingState['requested_method']) ? '' : trim($promotionCode), true, $expectedInvoice !== null && $method === 'tien_mat');
            $invoiceStatement = $pdo->prepare(
                "SELECT h.* FROM hoa_don h INNER JOIN hoa_don_phien_ban hp ON hp.hoa_don_id = h.id
                  WHERE hp.phien_ban_id = :session_id AND h.trang_thai IN ('unpaid','partially_paid')
                  ORDER BY h.id DESC LIMIT 1 FOR UPDATE"
            );
            $invoiceStatement->execute(array('session_id' => $sessionId));
            $invoice = $invoiceStatement->fetch();
            if ($expectedInvoice !== null && (!$invoice || (int) $invoice['id'] !== $expectedInvoice)) {
                throw new RuntimeException('Hóa đơn đã thay đổi. Vui lòng tải lại.');
            }
            if (!$invoice) {
                $code = 'HD' . date('ymdHis') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
                $pdo->prepare(
                    "INSERT INTO hoa_don (ma_hoa_don, nhan_vien_thanh_toan, tong_tien_goc, tien_giam, tong_thanh_toan, trang_thai, ghi_chu)
                     VALUES (:code, :user, :subtotal, :discount, :total, 'unpaid', :note)"
                )->execute(array('code' => $code, 'user' => Auth::id(), 'subtotal' => $quote['subtotal'], 'discount' => $quote['discount'], 'total' => $quote['total'], 'note' => trim($note)));
                $invoiceId = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO hoa_don_phien_ban (hoa_don_id, phien_ban_id) VALUES (:invoice, :session)')
                    ->execute(array('invoice' => $invoiceId, 'session' => $sessionId));
                $invoice = array('id' => $invoiceId, 'ma_hoa_don' => $code, 'tong_thanh_toan' => $quote['total']);
            } else {
                $invoiceId = (int) $invoice['id'];
            }

            $paidStatement = $pdo->prepare("SELECT COALESCE(SUM(so_tien),0) FROM thanh_toan WHERE hoa_don_id = :id AND trang_thai = 'da_thanh_toan'");
            $paidStatement->execute(array('id' => $invoiceId));
            $alreadyPaid = (float) $paidStatement->fetchColumn();
            $requested = $existingState['requested_method'] ?? null;
            if ($requested && $expectedInvoice === null) {
                throw new RuntimeException('Ghi nhận khoản thu này từ Tổng quan. Thu ngân sẽ tự cập nhật.');
            }
            if ($alreadyPaid <= 0 && !$requested) {
                $pdo->prepare('DELETE FROM chi_tiet_hoa_don WHERE hoa_don_id = :id')->execute(array('id' => $invoiceId));
                $detail = $pdo->prepare(
                    'INSERT INTO chi_tiet_hoa_don (hoa_don_id, chi_tiet_don_hang_id, so_luong, don_gia, thanh_tien) VALUES (:invoice, :item, :quantity, :price, :total)'
                );
                foreach ($quote['items'] as $item) {
                    $detail->execute(array('invoice' => $invoiceId, 'item' => $item['id'], 'quantity' => $item['so_luong'], 'price' => $item['don_gia'], 'total' => $item['thanh_tien']));
                }
                $promotions = new PromotionService();
                $promotions->release($pdo, $invoiceId);
                $pdo->prepare('DELETE FROM hoa_don_khuyen_mai WHERE hoa_don_id = :id')->execute(array('id' => $invoiceId));
                if ($quote['promotion']) {
                    $promotions->reserve($pdo, $invoiceId, $quote['promotion'], $quote['discount']);
                }
                $pdo->prepare('UPDATE hoa_don SET nhan_vien_thanh_toan = :user, tong_tien_goc = :subtotal, tien_giam = :discount, tong_thanh_toan = :total, ghi_chu = :note WHERE id = :id')
                    ->execute(array('user' => Auth::id(), 'subtotal' => $quote['subtotal'], 'discount' => $quote['discount'], 'total' => $quote['total'], 'note' => trim($note), 'id' => $invoiceId));
                $invoice['tong_thanh_toan'] = $quote['total'];
            }

            $grandTotal = (float) $invoice['tong_thanh_toan'];
            $remaining = max(0.0, $grandTotal - $alreadyPaid);
            $paymentAmount = $amount === null || $amount === '' ? $remaining : (float) $amount;
            if ($paymentAmount !== floor($paymentAmount) || $paymentAmount < 0 || ($paymentAmount === 0.0 && $remaining > 0) || $paymentAmount > $remaining) {
                throw new RuntimeException('Số tiền thanh toán phải lớn hơn 0 và không vượt số tiền còn lại.');
            }
            if ($requested && ($requested !== $method || $paymentAmount !== $remaining)) {
                throw new RuntimeException('Xác nhận đúng phương thức và đủ số tiền trên hóa đơn khách.');
            }
            if ($method === 'chuyen_khoan' && $expectedInvoice === null) {
                $reference = strtoupper(trim($reference));
                if (!preg_match('/^[A-Z0-9._-]{3,100}$/D', $reference)) {
                    throw new RuntimeException('Nhập mã giao dịch ngân hàng hợp lệ.');
                }
                $used = $pdo->prepare('SELECT id FROM thanh_toan WHERE ma_giao_dich = ?');
                $used->execute(array($reference));
                if ($used->fetchColumn()) {
                    throw new RuntimeException('Mã giao dịch đã được sử dụng.');
                }
            }
            $transactionCode = $method === 'chuyen_khoan' && $expectedInvoice === null ? $reference : 'TT' . date('ymdHis') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            $pdo->prepare(
                "INSERT INTO thanh_toan (hoa_don_id, ma_giao_dich, phuong_thuc, so_tien, trang_thai, nguoi_thu, ghi_chu)
                 VALUES (:invoice, :code, :method, :amount, 'da_thanh_toan', :user, :note)"
            )->execute(array('invoice' => $invoiceId, 'code' => $transactionCode, 'method' => $method, 'amount' => $paymentAmount, 'user' => Auth::id(), 'note' => trim($note)));
            if ($requested === 'tien_mat') {
                $this->notifyKitchenForInvoice($pdo, $invoiceId, $quote['session']['ten_ban']);
            }
            if ($requested) {
                $pdo->prepare("DELETE FROM thanh_toan WHERE hoa_don_id = ? AND trang_thai = 'cho_thanh_toan'")->execute(array($invoiceId));
            }
            $newPaid = $alreadyPaid + $paymentAmount;
            $status = $newPaid >= $grandTotal ? 'paid' : 'partially_paid';
            $pdo->prepare("UPDATE hoa_don SET nhan_vien_thanh_toan = :user, trang_thai = :status, ngay_thanh_toan = IF(:paid_status = 'paid', NOW(), ngay_thanh_toan) WHERE id = :id")
                ->execute(array('user' => Auth::id(), 'status' => $status, 'paid_status' => $status, 'id' => $invoiceId));
            $pdo->prepare("INSERT INTO lich_su_hoa_don (hoa_don_id, loai_thao_tac, mo_ta, nguoi_thuc_hien) VALUES (:invoice, 'thanh_toan', :description, :user)")
                ->execute(array('invoice' => $invoiceId, 'description' => 'Ghi nhận ' . number_format($paymentAmount, 0, ',', '.') . 'đ qua ' . $method, 'user' => Auth::id()));

            if ($status === 'paid') {
                $pdo->prepare("UPDATE yeu_cau_ban SET trang_thai = 'completed', ngay_xu_ly = NOW(), nhan_vien_xu_ly = ?
                    WHERE phien_ban_id = ? AND loai_yeu_cau = 'yeu_cau_thanh_toan' AND trang_thai IN ('pending','processing')")
                    ->execute(array(Auth::id(), $sessionId));
                $pdo->prepare("UPDATE thong_bao SET da_doc = 1 WHERE loai_thong_bao = 'yeu_cau_thanh_toan' AND tham_chieu_id = ?")
                    ->execute(array($invoiceId));
                $pdo->prepare("UPDATE ban_an SET trang_thai = 'occupied' WHERE id = ? AND trang_thai = 'waiting_payment'
                    AND NOT EXISTS (SELECT 1 FROM hoa_don h JOIN hoa_don_phien_ban hp ON hp.hoa_don_id = h.id
                        WHERE hp.phien_ban_id = ? AND h.trang_thai IN ('unpaid','partially_paid'))")
                    ->execute(array($quote['session']['table_id'], $sessionId));
                (new OrderService())->closeSettledSession($pdo, $sessionId, $quote['session']['table_id']);
            }
            $pdo->commit();
            return array('invoice_id' => $invoiceId, 'invoice_code' => $invoice['ma_hoa_don'], 'transaction_code' => $transactionCode, 'status' => $status, 'paid' => $newPaid, 'remaining' => max(0, $grandTotal - $newPaid));
        } catch (\Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        } finally {
            self::unlockShiftLedger($pdo);
        }
    }

    public function notifyKitchenForInvoice($pdo, $invoiceId, $tableName)
    {
        $orders = $pdo->prepare("SELECT DISTINCT d.id, d.ma_don FROM chi_tiet_hoa_don l
            JOIN chi_tiet_don_hang c ON c.id = l.chi_tiet_don_hang_id
            JOIN don_hang d ON d.id = c.don_hang_id
            WHERE l.hoa_don_id = ? AND c.trang_thai = 'pending'
            AND NOT EXISTS (SELECT 1 FROM thong_bao n WHERE n.loai_thong_bao = 'don_hang_moi' AND n.tham_chieu_id = d.id)");
        $orders->execute(array($invoiceId));
        foreach ($orders->fetchAll() as $order) {
            (new OrderService())->notifyKitchen($pdo, $order['id'], $order['ma_don'], $tableName);
        }
    }

    public function cancelPendingCash($sessionId, $invoiceId)
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT b.id FROM ban_an b WHERE b.id = (SELECT ban_id FROM phien_ban WHERE id = ?) FOR UPDATE');
            $lock->execute(array($sessionId));
            $tableId = (int) $lock->fetchColumn();
            $items = $pdo->prepare("SELECT c.id, c.trang_thai, c.don_hang_id FROM hoa_don_phien_ban p
                JOIN hoa_don h ON h.id = p.hoa_don_id
                JOIN chi_tiet_hoa_don l ON l.hoa_don_id = h.id
                JOIN chi_tiet_don_hang c ON c.id = l.chi_tiet_don_hang_id
                WHERE p.phien_ban_id = ? AND h.id = ? AND h.trang_thai = 'unpaid'
                AND EXISTS (SELECT 1 FROM thanh_toan t WHERE t.hoa_don_id = h.id
                    AND t.phuong_thuc = 'tien_mat' AND t.trang_thai = 'cho_thanh_toan')");
            $items->execute(array($sessionId, $invoiceId));
            $lines = $items->fetchAll();
            if (!$lines || array_diff(array_column($lines, 'trang_thai'), array('pending'))) {
                throw new RuntimeException('Chỉ có thể hủy hóa đơn tiền mặt đang chờ thu và chưa chế biến.');
            }
            $this->cancelUnpaidInvoice($pdo, $invoiceId);
            $cancel = $pdo->prepare("UPDATE chi_tiet_don_hang SET trang_thai = 'cancelled' WHERE id = ?");
            $history = $pdo->prepare("INSERT INTO lich_su_trang_thai_mon (chi_tiet_don_hang_id, nhan_vien_id, trang_thai_cu, trang_thai_moi)
                VALUES (?, ?, 'pending', 'cancelled')");
            foreach ($lines as $line) {
                $cancel->execute(array($line['id']));
                $history->execute(array($line['id'], Auth::id()));
            }
            $orderStatus = $pdo->prepare("UPDATE don_hang SET trang_thai = 'cancelled' WHERE id = ?
                AND NOT EXISTS (SELECT 1 FROM chi_tiet_don_hang c WHERE c.don_hang_id = don_hang.id AND c.trang_thai <> 'cancelled')");
            foreach (array_unique(array_column($lines, 'don_hang_id')) as $orderId) {
                $orderStatus->execute(array($orderId));
            }
            (new OrderService())->closeSettledSession($pdo, $sessionId, $tableId);
            $pdo->commit();
        } catch (\Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
    }

    private function calculate($pdo, $sessionId, $promotionCode, $lock, $allowClosed = false, $customerId = null)
    {
        $sql = "SELECT p.id, p.ma_phien, p.trang_thai, b.id AS table_id, b.ma_ban, b.ten_ban, b.khu_vuc
                  FROM phien_ban p INNER JOIN ban_an b ON b.id = p.ban_id
                 WHERE p.id = :id" . ($allowClosed ? '' : " AND p.trang_thai = 'open'") . ' LIMIT 1' . ($lock ? ' FOR UPDATE' : '');
        $statement = $pdo->prepare($sql);
        $statement->execute(array('id' => $sessionId));
        $session = $statement->fetch();
        if (!$session) {
            throw new RuntimeException('Phiên bàn không còn mở hoặc không tồn tại.');
        }
        $items = $this->unbilledItems($pdo, $sessionId);
        if (!$items) {
            throw new RuntimeException('Phiên bàn chưa có món hợp lệ để thanh toán.');
        }
        $subtotal = 0;
        foreach ($items as &$item) {
            $item['id'] = (int) $item['id'];
            $item['so_luong'] = (int) $item['so_luong'];
            $item['don_gia'] = (float) $item['don_gia'];
            $item['thanh_tien'] = (float) $item['thanh_tien'];
            $subtotal += $item['thanh_tien'];
        }
        unset($item);
        if ($subtotal > \App\Core\Validator::MAX_DONG) {
            throw new RuntimeException('Tổng giá trị hóa đơn vượt giới hạn. Vui lòng giảm số lượng món.');
        }
        $session['table_id'] = (int) $session['table_id'];
        $quantity = array_sum(array_column($items, 'so_luong'));
        return array('session' => $session, 'items' => $items, 'subtotal' => $subtotal)
            + (new PromotionService())->prepare($pdo, $promotionCode, $subtotal, $quantity, $customerId, $lock);
    }

    public function unbilledItems($pdo, $sessionId)
    {
        $itemsStatement = $pdo->prepare(
            "SELECT c.id, c.ten_san_pham_snapshot, c.ten_size_snapshot, c.so_luong, c.don_gia,
                    (c.so_luong * c.don_gia) AS thanh_tien
               FROM chi_tiet_don_hang c INNER JOIN don_hang d ON d.id = c.don_hang_id
              WHERE d.phien_ban_id = :session AND d.trang_thai <> 'cancelled' AND c.trang_thai <> 'cancelled' AND NOT EXISTS (SELECT 1 FROM chi_tiet_hoa_don l JOIN hoa_don h ON h.id = l.hoa_don_id WHERE l.chi_tiet_don_hang_id = c.id AND h.trang_thai = 'paid') ORDER BY c.id"
        );
        $itemsStatement->execute(array('session' => $sessionId));
        return $itemsStatement->fetchAll();
    }

    private function invoiceState($pdo, $sessionId)
    {
        $statement = $pdo->prepare(
            "SELECT h.tong_tien_goc, h.tien_giam, h.tong_thanh_toan, h.trang_thai AS invoice_status,
                    COALESCE((SELECT SUM(t.so_tien) FROM thanh_toan t WHERE t.hoa_don_id = h.id AND t.trang_thai = 'da_thanh_toan'), 0) AS paid_amount,
                    (SELECT t.phuong_thuc FROM thanh_toan t WHERE t.hoa_don_id = h.id AND t.trang_thai = 'cho_thanh_toan' LIMIT 1) AS requested_method,
                    (SELECT COALESCE(JSON_VALUE(hk.quy_tac_snapshot, '$.ma_code'), k.ma_code) FROM hoa_don_khuyen_mai hk INNER JOIN khuyen_mai k ON k.id = hk.khuyen_mai_id WHERE hk.hoa_don_id = h.id LIMIT 1) AS promotion_code
               FROM hoa_don h INNER JOIN hoa_don_phien_ban hp ON hp.hoa_don_id = h.id
              WHERE hp.phien_ban_id = :session AND h.trang_thai IN ('unpaid','partially_paid') ORDER BY h.id DESC LIMIT 1"
        );
        $statement->execute(array('session' => $sessionId));
        $state = $statement->fetch();
        if ($state) {
            $state['paid_amount'] = (float) $state['paid_amount'];
        }
        return $state ?: null;
    }
}
