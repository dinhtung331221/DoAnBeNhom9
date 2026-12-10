<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use RuntimeException;

class OrderService
{
    private const RETURN_REQUEST_CONTENT = 'tra_ban';
    public const RETURN_REQUEST = "y.loai_yeu_cau = 'khac' AND BINARY COALESCE(y.noi_dung, '') = '" . self::RETURN_REQUEST_CONTENT . "'";

    const CASH_PAYMENT_PENDING = "EXISTS (SELECT 1 FROM chi_tiet_hoa_don l
        JOIN hoa_don h ON h.id = l.hoa_don_id
        JOIN thanh_toan t ON t.hoa_don_id = h.id
        WHERE l.chi_tiet_don_hang_id = c.id AND h.trang_thai = 'unpaid'
        AND t.phuong_thuc = 'tien_mat' AND t.trang_thai = 'cho_thanh_toan')";

    public function createOrder($table, $items, $note = '', $paymentMethod = null, $promotionCode = '', $expectedTotal = null)
    {
        if ($promotionCode !== '' && (!$paymentMethod || !Auth::hasRole('customer'))) {
            throw new RuntimeException('Hãy đăng nhập tài khoản khách và chọn phương thức thanh toán để dùng mã giảm giá.');
        }
        if ($paymentMethod !== null && !in_array($paymentMethod, array('tien_mat', 'chuyen_khoan'), true)) {
            throw new RuntimeException('Phương thức thanh toán không hợp lệ.');
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $session = $this->findOrCreateSession($pdo, (int) $table['ban_id']);
            $pendingId = $this->pendingInvoice($pdo, $session['id']);
            if ($pendingId && in_array($pendingId, (new InvoiceService())->customerInvoiceIds(), true)) {
                $pdo->commit();
                return array('invoice_id' => $pendingId, 'existing_invoice' => true, 'session_id' => (int) $session['id']);
            }
            if ($pendingId) {
                throw new RuntimeException('Bàn đang có hóa đơn chờ thanh toán. Hãy hoàn tất hóa đơn trước khi gọi thêm món.');
            }
            $orderCode = 'DH' . date('ymdHis') . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
            $insertOrder = $pdo->prepare(
                "INSERT INTO don_hang (ma_don, phien_ban_id, trang_thai, tong_tien_goc, ghi_chu)
                 VALUES (:ma_don, :phien_ban_id, 'pending', 0, :ghi_chu)"
            );
            $insertOrder->execute(array('ma_don' => $orderCode, 'phien_ban_id' => $session['id'], 'ghi_chu' => trim($note)));
            $orderId = (int) $pdo->lastInsertId();
            list($lines, $total) = $this->priceCart($pdo, $items);
            $insertItem = $pdo->prepare(
                'INSERT INTO chi_tiet_don_hang
                (don_hang_id, san_pham_id, size_id, ten_san_pham_snapshot, ten_size_snapshot, so_luong, don_gia, gia_von_snapshot, ghi_chu)
                VALUES (:don_hang_id, :san_pham_id, :size_id, :ten_san_pham, :ten_size, :so_luong, :don_gia, :gia_von, :ghi_chu)'
            );
            foreach ($lines as $line) {
                $insertItem->execute($line + array('don_hang_id' => $orderId));
            }

            $updateOrder = $pdo->prepare('UPDATE don_hang SET tong_tien_goc = :total WHERE id = :id');
            $updateOrder->execute(array('total' => $total, 'id' => $orderId));
            $updateTable = $pdo->prepare("UPDATE ban_an SET trang_thai = 'occupied' WHERE id = :id AND trang_thai = 'available'");
            $updateTable->execute(array('id' => $table['ban_id']));
            if ($paymentMethod !== 'tien_mat') {
                $this->notifyKitchen($pdo, $orderId, $orderCode, $table['ten_ban']);
            }
            $invoiceId = $paymentMethod === null ? null
                : (new InvoiceService())->openCustomerInvoice($pdo, $table, (int) $session['id'], $paymentMethod, $promotionCode, $expectedTotal);
            $pdo->prepare("UPDATE yeu_cau_ban y SET y.trang_thai = 'cancelled', y.ngay_xu_ly = NOW()
                WHERE y.phien_ban_id = ? AND y.trang_thai IN ('pending','processing') AND " . self::RETURN_REQUEST)
                ->execute(array($session['id']));
            $pdo->commit();

            return array('id' => $orderId, 'code' => $orderCode, 'total' => $total, 'session_id' => (int) $session['id'],
                'invoice_id' => $invoiceId);
        } catch (\Exception $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    private function priceCart($pdo, $items)
    {
        if (!is_array($items) || count($items) < 1 || count($items) > 30) {
            throw new RuntimeException('Giỏ hàng phải có từ 1 đến 30 món.');
        }
        $lookup = $pdo->prepare("SELECT p.id, p.ten_san_pham, s.id AS size_id, s.ten_size, ps.gia_ban, ps.gia_von
            FROM san_pham p
            JOIN san_pham_size ps ON ps.san_pham_id = p.id
            JOIN size s ON s.id = ps.size_id
            JOIN danh_muc d ON d.id = p.danh_muc_id
            WHERE p.id = ? AND s.id = ? AND p.trang_thai = 1 AND d.trang_thai = 1");
        $lines = array();
        $subtotal = 0;
        foreach ($items as $item) {
            if (!is_array($item)) throw new RuntimeException('Thông tin món trong giỏ hàng không hợp lệ.');
            $productId = filter_var($item['product_id'] ?? null, FILTER_VALIDATE_INT);
            $sizeId = filter_var($item['size_id'] ?? null, FILTER_VALIDATE_INT);
            $rawQuantity = $item['quantity'] ?? null;
            $quantity = is_int($rawQuantity) || is_string($rawQuantity) ? filter_var($rawQuantity, FILTER_VALIDATE_INT) : false;
            if ($productId < 1 || $sizeId < 1 || $quantity < 1 || $quantity > 20) {
                throw new RuntimeException('Thông tin món trong giỏ hàng không hợp lệ.');
            }
            $lookup->execute(array($productId, $sizeId));
            $product = $lookup->fetch();
            if (!$product) {
                throw new RuntimeException('Một món hoặc size đã ngừng bán. Vui lòng tải lại menu.');
            }
            $note = $item['note'] ?? '';
            if (!is_string($note) || mb_strlen(trim($note), 'UTF-8') > 300) {
                throw new RuntimeException('Ghi chú món không được quá 300 ký tự.');
            }
            $subtotal += (int) $product['gia_ban'] * $quantity;
            if ($subtotal > \App\Core\Validator::MAX_DONG) {
                throw new RuntimeException('Tổng giá trị đơn vượt giới hạn. Vui lòng giảm số lượng món.');
            }
            $lines[] = array(
                'san_pham_id' => $product['id'], 'size_id' => $product['size_id'], 'ten_san_pham' => $product['ten_san_pham'],
                'ten_size' => $product['ten_size'], 'so_luong' => $quantity, 'don_gia' => $product['gia_ban'],
                'gia_von' => $product['gia_von'], 'ghi_chu' => trim($note),
            );
        }
        return array($lines, $subtotal);
    }

    public function previewDiscount($table, $items, $code)
    {
        if (!Auth::hasRole('customer')) {
            throw new RuntimeException('Hãy đăng nhập tài khoản khách để sử dụng mã giảm giá.');
        }
        $pdo = Database::connection();
        list($cart, $subtotal) = $this->priceCart($pdo, $items);
        $quantity = array_sum(array_column($cart, 'so_luong'));
        $query = $pdo->prepare("SELECT id FROM phien_ban WHERE ban_id = ? AND trang_thai = 'open' ORDER BY id DESC LIMIT 1");
        $query->execute(array($table['ban_id']));
        $sessionId = $query->fetchColumn();
        if ($sessionId) {
            if ($this->pendingInvoice($pdo, $sessionId)) {
                throw new RuntimeException('Bàn đang có hóa đơn chờ thanh toán. Hãy hoàn tất hóa đơn trước khi dùng mã cho đơn mới.');
            }
            $items = (new InvoiceService())->unbilledItems($pdo, $sessionId);
            $subtotal += array_sum(array_column($items, 'thanh_tien'));
            $quantity += array_sum(array_column($items, 'so_luong'));
        }
        if ($subtotal > \App\Core\Validator::MAX_DONG) {
            throw new RuntimeException('Tổng giá trị hóa đơn vượt giới hạn. Vui lòng giảm số lượng món.');
        }
        $promotions = new PromotionService();
        if ($code === '') {
            return array('offers' => $promotions->eligible($pdo, $subtotal, $quantity, Auth::id()));
        }
        $quote = $promotions->prepare($pdo, $code, $subtotal, $quantity, Auth::id());
        return array('code' => $quote['promotion']['ma_code'], 'subtotal' => $subtotal, 'discount' => $quote['discount'], 'total' => $quote['total']);
    }

    private function pendingInvoice($pdo, $sessionId)
    {
        $pending = $pdo->prepare("SELECT h.id FROM hoa_don h JOIN hoa_don_phien_ban l ON l.hoa_don_id = h.id
            WHERE l.phien_ban_id = ? AND h.trang_thai IN ('unpaid','partially_paid') ORDER BY h.id DESC LIMIT 1");
        $pending->execute(array($sessionId));
        return (int) $pending->fetchColumn();
    }

    public function notifyKitchen($pdo, $orderId, $code, $tableName)
    {
        $pdo->prepare("INSERT INTO thong_bao (user_id, loai_thong_bao, tieu_de, noi_dung, tham_chieu_id)
            SELECT id, 'don_hang_moi', ?, ?, ? FROM users WHERE role IN ('kitchen','manager','admin') AND trang_thai = 1")
            ->execute(array('Đơn mới ' . $code, $tableName . ' vừa gửi món.', $orderId));
    }

    public function requestService($table, $type, $content = '')
    {
        $allowed = array('goi_nhan_vien', 'yeu_cau_thanh_toan', 'them_dung_cu', 'khac');
        if (!in_array($type, $allowed, true) || ($type === 'khac' && trim($content) === self::RETURN_REQUEST_CONTENT)) {
            throw new RuntimeException('Loại yêu cầu không hợp lệ.');
        }
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $session = $this->findOrCreateSession($pdo, (int) $table['ban_id']);
            if ($type === 'yeu_cau_thanh_toan') {
                $check = $pdo->prepare("SELECT COUNT(*) FROM chi_tiet_don_hang c JOIN don_hang d ON d.id = c.don_hang_id
                    WHERE d.phien_ban_id = ? AND c.trang_thai <> 'cancelled' AND NOT EXISTS
                    (SELECT 1 FROM chi_tiet_hoa_don l JOIN hoa_don h ON h.id = l.hoa_don_id
                     WHERE l.chi_tiet_don_hang_id = c.id AND h.trang_thai = 'paid')");
                $check->execute(array($session['id']));
                if (!(int) $check->fetchColumn()) {
                    throw new RuntimeException('Bàn chưa có món cần thanh toán.');
                }
                $existing = $pdo->prepare("SELECT id FROM yeu_cau_ban WHERE phien_ban_id = ?
                    AND loai_yeu_cau = 'yeu_cau_thanh_toan' AND trang_thai IN ('pending','processing') LIMIT 1");
                $existing->execute(array($session['id']));
                $requestId = $existing->fetchColumn();
                if ($requestId) {
                    $pdo->commit();
                    return array('id' => (int) $requestId, 'session_id' => (int) $session['id']);
                }
            }
            $statement = $pdo->prepare(
                'INSERT INTO yeu_cau_ban (phien_ban_id, loai_yeu_cau, noi_dung) VALUES (:phien_ban_id, :loai, :noi_dung)'
            );
            $statement->execute(array('phien_ban_id' => $session['id'], 'loai' => $type, 'noi_dung' => trim($content)));
            if ($type === 'yeu_cau_thanh_toan') {
                $pdo->prepare("UPDATE ban_an SET trang_thai = 'waiting_payment' WHERE id = :id")
                    ->execute(array('id' => $table['ban_id']));
            }
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            return array('id' => $id, 'session_id' => (int) $session['id']);
        } catch (\Exception $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public function updateItemStatus($itemId, $newStatus)
    {
        $transitions = array(
            'pending' => array('preparing', 'cancelled'),
            'preparing' => array('ready', 'cancelled'),
            'ready' => array('served'),
            'served' => array(),
            'cancelled' => array(),
        );
        $pdo = Database::connection();
        $location = $pdo->prepare('SELECT p.ban_id AS table_id FROM chi_tiet_don_hang c
            JOIN don_hang d ON d.id = c.don_hang_id JOIN phien_ban p ON p.id = d.phien_ban_id WHERE c.id = ?');
        $location->execute(array($itemId));
        $session = $location->fetch();
        if (!$session) {
            throw new RuntimeException('Không thể chuyển món sang trạng thái này.');
        }

        $pdo->beginTransaction();
        try {
            $lock = $pdo->prepare('SELECT id FROM ban_an WHERE id = ? FOR UPDATE');
            $lock->execute(array($session['table_id']));
            $lock->fetchColumn();
            $statement = $pdo->prepare('SELECT c.id, c.don_hang_id, c.trang_thai FROM chi_tiet_don_hang c WHERE c.id = :id AND NOT ' . self::CASH_PAYMENT_PENDING . ' FOR UPDATE');
            $statement->execute(array('id' => $itemId));
            $item = $statement->fetch();
            if (!$item || !isset($transitions[$item['trang_thai']]) || !in_array($newStatus, $transitions[$item['trang_thai']], true)) {
                throw new RuntimeException('Không thể chuyển món sang trạng thái này.');
            }
            if ($newStatus === 'cancelled') {
                (new InvoiceService())->cancelInvoiceForItem($pdo, $itemId);
            }
            $timeSql = $newStatus === 'preparing' ? ', thoi_gian_bat_dau = NOW()' : ($newStatus === 'ready' ? ', thoi_gian_hoan_thanh = NOW()' : '');
            $pdo->prepare('UPDATE chi_tiet_don_hang SET trang_thai = :status' . $timeSql . ' WHERE id = :id')
                ->execute(array('status' => $newStatus, 'id' => $itemId));
            $history = $pdo->prepare(
                'INSERT INTO lich_su_trang_thai_mon (chi_tiet_don_hang_id, nhan_vien_id, trang_thai_cu, trang_thai_moi) VALUES (:item, :user, :old, :new)'
            );
            $history->execute(array('item' => $itemId, 'user' => Auth::id(), 'old' => $item['trang_thai'], 'new' => $newStatus));
            $this->syncOrderStatus($pdo, (int) $item['don_hang_id']);
            $pdo->commit();
            return true;
        } catch (\Exception $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public function tableOverview()
    {
        return Database::connection()->query("SELECT b.*, p.id AS open_session_id,
            EXISTS (SELECT 1 FROM yeu_cau_ban y WHERE y.phien_ban_id = p.id
                AND y.trang_thai IN ('pending','processing') AND " . self::RETURN_REQUEST . ") AS return_requested
            FROM ban_an b LEFT JOIN phien_ban p ON p.id = (
                SELECT MAX(active.id) FROM phien_ban active WHERE active.ban_id = b.id AND active.trang_thai = 'open')
            ORDER BY b.khu_vuc, b.ma_ban")->fetchAll();
    }

    public function returnSessionForInvoice($invoiceId)
    {
        $statement = Database::connection()->prepare("SELECT p.id,
            (SELECT y.id FROM yeu_cau_ban y WHERE y.phien_ban_id = p.id AND y.trang_thai IN ('pending','processing')
                AND " . self::RETURN_REQUEST . " LIMIT 1) AS request_id
            FROM hoa_don h JOIN hoa_don_phien_ban l ON l.hoa_don_id = h.id
            JOIN phien_ban p ON p.id = l.phien_ban_id
            WHERE h.id = ? AND h.trang_thai = 'paid' AND p.trang_thai = 'open'
            ORDER BY p.id DESC LIMIT 1");
        $statement->execute(array($invoiceId));
        return $statement->fetch();
    }

    public static function tableStatus($table)
    {
        return !empty($table['return_requested']) && $table['trang_thai'] === 'occupied'
            ? 'return_requested' : $table['trang_thai'];
    }

    public static function tableStatusLabel($table)
    {
        $labels = array('available' => 'Sẵn sàng', 'occupied' => 'Đang phục vụ', 'waiting_payment' => 'Chờ thanh toán',
            'return_requested' => 'Chờ trả bàn', 'maintenance' => 'Tạm ngưng');
        return $labels[self::tableStatus($table)] ?? 'Chưa xác định';
    }

    public function requestReturn($invoiceId)
    {
        $session = $this->returnSessionForInvoice($invoiceId);
        if (!$session) {
            throw new RuntimeException('Bàn không còn phiên đang phục vụ hoặc hóa đơn chưa thanh toán.');
        }

        $sessionId = (int) $session['id'];
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $this->lockOpenSession($pdo, $sessionId);
            $this->checkReturn($pdo, $sessionId, false);
            $pending = $pdo->prepare("SELECT y.id FROM yeu_cau_ban y WHERE y.phien_ban_id = ?
                AND y.trang_thai IN ('pending','processing') AND " . self::RETURN_REQUEST . " LIMIT 1");
            $pending->execute(array($sessionId));
            if (!$pending->fetchColumn()) {
                $pdo->prepare("INSERT INTO yeu_cau_ban (phien_ban_id, loai_yeu_cau, noi_dung) VALUES (?, 'khac', ?)")
                    ->execute(array($sessionId, self::RETURN_REQUEST_CONTENT));
            }
            $pdo->commit();
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public function returnTable($sessionId)
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $tableId = $this->lockOpenSession($pdo, $sessionId);
            $this->checkReturn($pdo, $sessionId, true);
            $pdo->prepare("UPDATE phien_ban SET trang_thai = 'closed', thoi_gian_ket_thuc = NOW() WHERE id = ?")
                ->execute(array($sessionId));
            $pdo->prepare("UPDATE ban_an SET trang_thai = 'available' WHERE id = ? AND trang_thai <> 'maintenance'
                AND NOT EXISTS (SELECT 1 FROM phien_ban WHERE ban_id = ? AND trang_thai = 'open')")
                ->execute(array($tableId, $tableId));
            $pdo->prepare("UPDATE yeu_cau_ban y
                SET y.trang_thai = CASE WHEN " . self::RETURN_REQUEST . " THEN 'completed' ELSE 'cancelled' END,
                    y.ngay_xu_ly = NOW(), y.nhan_vien_xu_ly = ?
                WHERE y.phien_ban_id = ? AND y.trang_thai IN ('pending','processing')")
                ->execute(array(Auth::id(), $sessionId));
            $pdo->commit();
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    private function lockOpenSession($pdo, $sessionId)
    {
        // Lock the table first, as orders and payments do.
        $lock = $pdo->prepare('SELECT b.id FROM ban_an b
            WHERE b.id = (SELECT ban_id FROM phien_ban WHERE id = ?) FOR UPDATE');
        $lock->execute(array($sessionId));
        $tableId = (int) $lock->fetchColumn();
        $open = $pdo->prepare("SELECT id FROM phien_ban WHERE id = ? AND trang_thai = 'open' FOR UPDATE");
        $open->execute(array($sessionId));
        if (!$tableId || !$open->fetchColumn()) {
            throw new RuntimeException('Phiên bàn này đã kết thúc hoặc không tồn tại.');
        }
        return $tableId;
    }

    private function checkReturn($pdo, $sessionId, $requireServed)
    {
        if ($this->pendingInvoice($pdo, $sessionId)) {
            throw new RuntimeException('Bàn còn hóa đơn chưa thanh toán đủ.');
        }
        $items = $pdo->prepare("SELECT
            COALESCE(SUM(c.trang_thai <> 'served'), 0) AS unserved,
            COALESCE(SUM(NOT EXISTS (SELECT 1 FROM chi_tiet_hoa_don l
                JOIN hoa_don h ON h.id = l.hoa_don_id AND h.trang_thai = 'paid'
                WHERE l.chi_tiet_don_hang_id = c.id)), 0) AS unpaid
            FROM chi_tiet_don_hang c JOIN don_hang d ON d.id = c.don_hang_id
            WHERE d.phien_ban_id = ? AND c.trang_thai <> 'cancelled'");
        $items->execute(array($sessionId));
        $remaining = $items->fetch();
        if ((int) $remaining['unpaid']) {
            throw new RuntimeException('Bàn còn món chưa thanh toán.');
        }
        if ($requireServed && (int) $remaining['unserved']) {
            throw new RuntimeException('Bàn còn món chưa phục vụ. Hãy xử lý món trước khi trả bàn.');
        }
    }

    private function findOrCreateSession($pdo, $tableId)
    {
        $table = $pdo->prepare('SELECT trang_thai FROM ban_an WHERE id = ? FOR UPDATE');
        $table->execute(array($tableId));
        $status = $table->fetchColumn();
        if (!$status || $status === 'maintenance') {
            throw new RuntimeException('Bàn hiện không nhận yêu cầu.');
        }
        $statement = $pdo->prepare("SELECT id, ma_phien FROM phien_ban WHERE ban_id = :ban_id AND trang_thai = 'open' ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $statement->execute(array('ban_id' => $tableId));
        $session = $statement->fetch();
        if ($session) {
            return $session;
        }
        $code = 'PB' . date('ymdHis') . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        $insert = $pdo->prepare("INSERT INTO phien_ban (ban_id, ma_phien, trang_thai) VALUES (:ban_id, :ma_phien, 'open')");
        $insert->execute(array('ban_id' => $tableId, 'ma_phien' => $code));
        return array('id' => (int) $pdo->lastInsertId(), 'ma_phien' => $code);
    }

    private function syncOrderStatus($pdo, $orderId)
    {
        $statement = $pdo->prepare(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN trang_thai <> 'cancelled' THEN so_luong * don_gia ELSE 0 END), 0) AS subtotal,
                    SUM(trang_thai = 'pending') AS pending_count,
                    SUM(trang_thai = 'preparing') AS preparing_count,
                    SUM(trang_thai = 'ready') AS ready_count,
                    SUM(trang_thai = 'served') AS served_count,
                    SUM(trang_thai = 'cancelled') AS cancelled_count
             FROM chi_tiet_don_hang WHERE don_hang_id = :id"
        );
        $statement->execute(array('id' => $orderId));
        $counts = $statement->fetch();
        $status = 'confirmed';
        if ((int) $counts['cancelled_count'] === (int) $counts['total']) {
            $status = 'cancelled';
        } elseif ((int) $counts['preparing_count'] > 0) {
            $status = 'preparing';
        } elseif ((int) $counts['ready_count'] > 0 && (int) $counts['pending_count'] === 0) {
            $status = 'ready';
        } elseif ((int) $counts['served_count'] + (int) $counts['cancelled_count'] === (int) $counts['total']) {
            $status = 'served';
        }
        $pdo->prepare('UPDATE don_hang SET trang_thai = :status, tong_tien_goc = :subtotal WHERE id = :id')
            ->execute(array('status' => $status, 'subtotal' => $counts['subtotal'], 'id' => $orderId));
    }
}
