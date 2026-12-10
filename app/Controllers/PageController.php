<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\View;
use App\Services\QrService;
use App\Services\InvoiceService;
use App\Services\OrderService;
use App\Services\PromotionService;

class PageController
{
    private const BEST_SELLER_STARS = 50;
    const BANK_APPS = array('icb' => 'VietinBank iPay', 'bidv' => 'BIDV SmartBanking', 'acb' => 'ACB ONE', 'mb' => 'MB Bank',
            'vcb' => 'VCB Digibank', 'tcb' => 'Techcombank Mobile', 'tpb' => 'TPBank Mobile');

    public function home()
    {
        if (Auth::check()) {
            $destination = Auth::hasRole('customer') ? 'customer' : (Auth::hasRole('kitchen') ? 'kitchen' : (Auth::hasRole('cashier') ? 'cashier' : 'dashboard'));
            header('Location: ' . url($destination));
        } else {
            header('Location: ' . url('login'));
        }
        exit;
    }

    public function customer()
    {
        Auth::requireRole(array('customer'));
        $context = isset($_SESSION['table_context']) ? $_SESSION['table_context'] : null;
        $table = $context ? (new QrService())->validate($context['token']) : null;
        if ($table) {
            header('Location: ' . url('menu?token=' . rawurlencode($context['token'])));
            exit;
        }
        View::render('menu/customer-home', array('title' => 'Khách hàng', 'table' => $table), 'layouts/customer');
    }

    public function dashboard()
    {
        Auth::requireRole(array('admin', 'manager', 'cashier', 'waiter'));
        $pdo = Database::connection();
        $stats = array(
            'orders_today' => (int) $pdo->query("SELECT COUNT(*) FROM don_hang WHERE DATE(ngay_dat) = CURDATE()")->fetchColumn(),
            'pending_items' => (int) $pdo->query("SELECT COUNT(*) FROM chi_tiet_don_hang c
                WHERE c.trang_thai IN ('pending','preparing') AND NOT " . OrderService::CASH_PAYMENT_PENDING)->fetchColumn(),
            'occupied_tables' => (int) $pdo->query("SELECT COUNT(*) FROM ban_an WHERE trang_thai IN ('occupied','waiting_payment')")->fetchColumn(),
            'revenue_today' => (float) $pdo->query("SELECT COALESCE(SUM(tong_thanh_toan),0) FROM hoa_don WHERE trang_thai = 'paid' AND DATE(ngay_thanh_toan) = CURDATE()")->fetchColumn(),
        );
        $tables = (new OrderService())->tableOverview();
        $orders = $pdo->query(
            "SELECT d.id, d.ma_don, d.trang_thai, d.tong_tien_goc, d.ngay_dat, b.ten_ban,
                    COUNT(c.id) AS so_mon
             FROM don_hang d
             INNER JOIN phien_ban p ON p.id = d.phien_ban_id
             INNER JOIN ban_an b ON b.id = p.ban_id
             LEFT JOIN chi_tiet_don_hang c ON c.don_hang_id = d.id
             GROUP BY d.id ORDER BY d.id DESC LIMIT 8"
        )->fetchAll();
        $requests = $pdo->query(
            "SELECT y.*, b.ten_ban, (" . OrderService::RETURN_REQUEST . ") AS is_return FROM yeu_cau_ban y
             INNER JOIN phien_ban p ON p.id = y.phien_ban_id
             INNER JOIN ban_an b ON b.id = p.ban_id
             WHERE p.trang_thai = 'open' AND y.trang_thai IN ('pending','processing') ORDER BY y.ngay_tao DESC LIMIT 8"
        )->fetchAll();
        $cashAlerts = array();
        if (Auth::hasRole(array('admin', 'manager', 'cashier', 'waiter'))) {
            $alerts = $pdo->prepare("SELECT n.*, h.ma_hoa_don, h.tong_thanh_toan, (SELECT t.phuong_thuc FROM thanh_toan t WHERE t.hoa_don_id = h.id AND t.trang_thai = 'cho_thanh_toan' LIMIT 1) AS method FROM thong_bao n
                JOIN hoa_don h ON h.id = n.tham_chieu_id WHERE (n.user_id = ? OR (? = 1 AND n.user_id = (SELECT MIN(n2.user_id) FROM thong_bao n2 WHERE n2.tham_chieu_id = h.id AND n2.loai_thong_bao = 'yeu_cau_thanh_toan') AND n.tieu_de = 'Yêu cầu thu tiền mặt')) AND n.da_doc = 0
                AND n.loai_thong_bao = 'yeu_cau_thanh_toan' AND h.trang_thai IN ('unpaid','partially_paid')
                ORDER BY n.id DESC");
            $alerts->execute(array(Auth::id(), (int) Auth::hasRole('waiter')));
            $cashAlerts = $alerts->fetchAll();
        }
        View::render('dashboard/index', compact('stats', 'tables', 'orders', 'requests', 'cashAlerts') + array('title' => 'Tổng quan'));
    }

    private const INVOICE_NOT_STARTED = "NOT EXISTS (
        SELECT 1 FROM chi_tiet_hoa_don d JOIN chi_tiet_don_hang c ON c.id = d.chi_tiet_don_hang_id
        WHERE d.hoa_don_id = h.id AND c.trang_thai <> 'pending'
    )";

    public function changePaymentMethod(\App\Core\Request $request)
    {
        $id = filter_var($request->input('id'), FILTER_VALIDATE_INT);
        if (!$request->validateCsrf() || !$id || !in_array($id, (new InvoiceService())->customerInvoiceIds(), true)) {
            http_response_code(403);
            return;
        }
        $method = $request->input('method');
        if (!in_array($method, array('tien_mat', 'chuyen_khoan'), true)) {
            http_response_code(422);
            return;
        }
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $table = $pdo->prepare('SELECT b.ten_ban FROM ban_an b WHERE b.id = (SELECT p.ban_id
                FROM hoa_don_phien_ban l JOIN phien_ban p ON p.id = l.phien_ban_id WHERE l.hoa_don_id = ? LIMIT 1) FOR UPDATE');
            $table->execute(array($id));
            $tableName = $table->fetchColumn();
            $change = $pdo->prepare("UPDATE thanh_toan t JOIN hoa_don h ON h.id = t.hoa_don_id
                JOIN hoa_don_phien_ban l ON l.hoa_don_id = h.id
                JOIN phien_ban p ON p.id = l.phien_ban_id
                SET t.phuong_thuc = ? WHERE h.id = ? AND p.trang_thai = 'open'
                AND " . self::INVOICE_NOT_STARTED . " AND h.trang_thai = 'unpaid'
                AND t.trang_thai = 'cho_thanh_toan' AND t.phuong_thuc <> ?");
            $change->execute(array($method, $id, $method));
            if ($change->rowCount()) {
                if ($method === 'chuyen_khoan') {
                    (new InvoiceService())->notifyKitchenForInvoice($pdo, $id, $tableName);
                }
                $label = $method === 'tien_mat' ? 'Yêu cầu thu tiền mặt' : 'Chờ ghi nhận chuyển khoản';
                $pdo->prepare("UPDATE thong_bao SET tieu_de = ?, da_doc = 0 WHERE tham_chieu_id = ?
                    AND loai_thong_bao = 'yeu_cau_thanh_toan'")->execute(array($label, $id));
                $pdo->prepare("UPDATE yeu_cau_ban y JOIN hoa_don_phien_ban l ON l.phien_ban_id = y.phien_ban_id
                    SET y.noi_dung = ? WHERE l.hoa_don_id = ? AND y.loai_yeu_cau = 'yeu_cau_thanh_toan'
                    AND y.trang_thai IN ('pending','processing')")->execute(array($label, $id));
            }
            $pdo->commit();
            if (!$change->rowCount()) {
                flash('billing_error', 'Không thể đổi phương thức vì hóa đơn đã thay đổi hoặc bếp đã bắt đầu làm món.');
            }
        } catch (\Throwable $error) {
            $pdo->rollBack();
            throw $error;
        }
        header('Location: ' . url('table-payment'), true, 303);
    }

    public function recordCollection(\App\Core\Request $request)
    {
        Auth::requireRole(array('admin','manager','waiter'));
        if (!$request->validateCsrf()) {
            http_response_code(419);
            return;
        }
        $id = (int) $request->input('id', 0);
        $pdo = Database::connection();
        $query = $pdo->prepare("SELECT l.phien_ban_id, t.phuong_thuc
            FROM hoa_don_phien_ban l JOIN thanh_toan t ON t.hoa_don_id = l.hoa_don_id
            JOIN hoa_don h ON h.id = l.hoa_don_id
            WHERE l.hoa_don_id = ? AND h.trang_thai = 'unpaid' AND t.trang_thai = 'cho_thanh_toan'");
        $query->execute(array($id));
        $payment = $query->fetch();
        try {
            if (!$payment || $payment['phuong_thuc'] !== $request->input('method') || !in_array($payment['phuong_thuc'], array('tien_mat','chuyen_khoan'), true)
                || ($payment['phuong_thuc'] === 'chuyen_khoan' && Auth::hasRole('waiter'))) {
                throw new \RuntimeException('Yêu cầu thu tiền không còn hiệu lực hoặc bạn không có quyền xử lý.');
            }
            $action = $request->input('received');
            if ($action === 'cancel' && $payment['phuong_thuc'] === 'tien_mat') {
                (new InvoiceService())->cancelPendingCash((int) $payment['phien_ban_id'], $id);
                flash('success', 'Đã hủy đơn chờ thu tiền mặt.');
                header('Location: ' . url('dashboard'), true, 303);
                return;
            }
            if ($action !== 'yes') {
                flash('success', 'Hóa đơn vẫn chờ thanh toán.');
                header('Location: ' . url('dashboard'), true, 303);
                return;
            }
            $amount = $request->input('amount');
            if ($amount !== null && \App\Core\Validator::wholeDong($amount, 'Số tiền')) {
                throw new \RuntimeException('Số tiền đã thay đổi. Vui lòng kiểm tra lại hóa đơn.');
            }
            (new InvoiceService())->pay((int) $payment['phien_ban_id'], '', $payment['phuong_thuc'], $amount, '', '', $id);
            flash('success', $payment['phuong_thuc'] === 'tien_mat' ? 'Đã thu tiền mặt. Bếp có thể làm món.' : 'Đã ghi nhận tiền thực nhận.');
        } catch (\PDOException $error) {
            if ((string) $error->getCode() !== '23000') { throw $error; }
            flash('error', 'Mã giao dịch đã được sử dụng hoặc hóa đơn đã thay đổi.');
        } catch (\RuntimeException $error) {
            flash('error', $error->getMessage());
        }
        header('Location: ' . url('dashboard'), true, 303);
    }

    public function paymentHistory()
    {
        $ids = (new InvoiceService())->customerInvoiceIds();
        $invoices = array();
        if ($ids) {
            $query = Database::connection()->prepare("SELECT h.*,
                (SELECT t.phuong_thuc FROM thanh_toan t WHERE t.hoa_don_id = h.id AND t.trang_thai IN ('cho_thanh_toan','da_thanh_toan') ORDER BY t.id DESC LIMIT 1) AS method,
                (" . self::INVOICE_NOT_STARTED . " AND EXISTS (
                    SELECT 1 FROM hoa_don_phien_ban l JOIN phien_ban p ON p.id = l.phien_ban_id
                    WHERE l.hoa_don_id = h.id AND p.trang_thai = 'open'
                )) AS can_change_method
                FROM hoa_don h WHERE h.id IN ("
                . implode(',', array_fill(0, count($ids), '?')) . ') ORDER BY id DESC');
            $query->execute($ids);
            $invoices = $query->fetchAll();
        }
        header('Cache-Control: no-store');
        View::render('billing/history', array('invoices' => $invoices, 'billing' => new InvoiceService(), 'bankApps' => self::BANK_APPS, 'title' => 'Thanh toán'), 'layouts/customer');
    }

    public function invoice()
    {
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        $staff = Auth::hasRole(array('admin', 'manager', 'cashier'));
        if (!$id || (!$staff && !in_array($id, (new InvoiceService())->customerInvoiceIds(), true))) {
            http_response_code(404);
            View::render('errors/404', array('title' => 'Không tìm thấy hóa đơn'), 'layouts/customer');
            return;
        }
        header('Cache-Control: no-store');
        $pdo = Database::connection();
        $query = $pdo->prepare("SELECT h.*,
            (SELECT t.phuong_thuc FROM thanh_toan t WHERE t.hoa_don_id = h.id AND t.trang_thai IN ('cho_thanh_toan','da_thanh_toan')
                ORDER BY t.id DESC LIMIT 1) AS method,
            (SELECT t.phuong_thuc FROM thanh_toan t WHERE t.hoa_don_id = h.id AND t.trang_thai = 'cho_thanh_toan'
                ORDER BY t.id DESC LIMIT 1) AS pending_method,
            (SELECT COALESCE(SUM(t.so_tien), 0) FROM thanh_toan t WHERE t.hoa_don_id = h.id
                AND t.trang_thai = 'da_thanh_toan') AS paid_amount,
            (SELECT COALESCE(JSON_VALUE(hk.quy_tac_snapshot, '$.ma_code'), k.ma_code) FROM hoa_don_khuyen_mai hk JOIN khuyen_mai k ON k.id = hk.khuyen_mai_id
                WHERE hk.hoa_don_id = h.id ORDER BY hk.id LIMIT 1) AS promotion_code
            FROM hoa_don h WHERE h.id = ?");
        $query->execute(array($id));
        $invoice = $query->fetch();
        if (!$invoice) {
            http_response_code(404);
            View::render('errors/404', array('title' => 'Không tìm thấy hóa đơn'), 'layouts/customer');
            return;
        }
        $query = $pdo->prepare('SELECT l.*, c.ten_san_pham_snapshot, c.ten_size_snapshot, c.trang_thai AS item_status, b.ten_ban
            FROM chi_tiet_hoa_don l JOIN chi_tiet_don_hang c ON c.id = l.chi_tiet_don_hang_id
            JOIN don_hang d ON d.id = c.don_hang_id JOIN phien_ban p ON p.id = d.phien_ban_id
            JOIN ban_an b ON b.id = p.ban_id WHERE l.hoa_don_id = ? ORDER BY l.id');
        $query->execute(array($id));
        $items = $query->fetchAll();
        $billing = new InvoiceService();
        $cash = $invoice['method'] === 'tien_mat';
        $bankApps = self::BANK_APPS;
        $canRate = !$staff && Auth::hasRole('customer') && $invoice['trang_thai'] === 'paid';
        $rating = null;
        if ($canRate) {
            $ratingQuery = $pdo->prepare('SELECT so_sao, nhan_xet FROM danh_gia_hoa_don WHERE hoa_don_id = ?');
            $ratingQuery->execute(array($id));
            $rating = $ratingQuery->fetch() ?: null;
        }
        $returnSession = !$staff && $invoice['trang_thai'] === 'paid'
            ? (new OrderService())->returnSessionForInvoice($id) : null;
        View::render('billing/detail', compact('invoice', 'items', 'staff', 'cash', 'billing', 'bankApps', 'canRate', 'rating', 'returnSession') + array('embedded' => !$staff && ($_GET['embedded'] ?? '') === '1')
            + array('title' => 'Hóa đơn'), $staff ? 'layouts/app' : 'layouts/customer');
    }

    public function rateInvoice(\App\Core\Request $request)
    {
        Auth::requireRole('customer');
        $id = filter_var($request->input('id'), FILTER_VALIDATE_INT);
        if (!$request->validateCsrf()) {
            http_response_code(419);
            return;
        }
        if (!$id || !in_array($id, (new InvoiceService())->customerInvoiceIds(), true)) {
            http_response_code(404);
            return;
        }
        $pdo = Database::connection();
        $invoice = $pdo->prepare('SELECT trang_thai FROM hoa_don WHERE id = ?');
        $invoice->execute(array($id));
        if ($invoice->fetchColumn() !== 'paid') {
            http_response_code(409);
            return;
        }

        $stars = $request->input('stars');
        $comment = $request->input('comment', '');
        $validStars = (is_string($stars) || is_int($stars)) && preg_match('/^[1-5]$/D', (string) $stars);
        $validComment = is_string($comment) && mb_check_encoding($comment, 'UTF-8')
            && mb_strlen(str_replace("\r\n", "\n", $comment), 'UTF-8') <= 500;
        if (!$validStars || !$validComment) {
            flash('review_error_' . $id, !$validStars ? 'Hãy chọn từ 1 đến 5 sao.' : 'Nhận xét được nhập tối đa 500 ký tự.');
            if ($validStars) flash('review_stars_' . $id, (int) $stars);
            if ($validComment) flash('review_comment_' . $id, $comment);
        } else {
            $comment = trim(str_replace("\r\n", "\n", $comment));
            $pdo->prepare("INSERT INTO danh_gia_hoa_don (hoa_don_id, user_id, so_sao, nhan_xet)
                SELECT id, ?, ?, ? FROM hoa_don WHERE id = ? AND trang_thai = 'paid'
                ON DUPLICATE KEY UPDATE so_sao = danh_gia_hoa_don.so_sao")
                ->execute(array(Auth::id(), (int) $stars, $comment === '' ? null : $comment, $id));
        }
        header('Location: ' . url('invoice?id=' . $id . ($request->input('embedded') === '1' ? '&embedded=1' : '') . '#payment-feedback'), true, 303);
    }

    public function cashier()
    {
        Auth::requireRole(array('admin', 'manager', 'cashier'));
        $data = (new InvoiceService())->dashboardData();
        View::render('cashier/index', array(
            'title' => 'Thu ngân',
            'sessions' => $data['sessions'],
            'stats' => $data['stats'],
            'recent' => $data['recent'],
        ));
    }

    public function promotions()
    {
        Auth::requireRole('admin');
        $promotions = Database::connection()->query('SELECT * FROM khuyen_mai ORDER BY id DESC')->fetchAll();
        $now = new \DateTimeImmutable();
        foreach ($promotions as &$promotion) {
            $promotion['availability'] = PromotionService::unavailableReason($promotion, $now);
        }
        unset($promotion);
        View::render('admin/promotions', array('title' => 'Mã giảm giá', 'promotions' => $promotions));
    }

    public function categories()
    {
        Auth::requireRole(array('admin', 'manager'));
        $categories = Database::connection()->query(
            'SELECT d.*, COUNT(p.id) AS so_san_pham FROM danh_muc d LEFT JOIN san_pham p ON p.danh_muc_id = d.id GROUP BY d.id ORDER BY d.id DESC'
        )->fetchAll();
        View::render('admin/categories', array('title' => 'Danh mục', 'categories' => $categories));
    }

    public function products()
    {
        Auth::requireRole(array('admin', 'manager'));
        $pdo = Database::connection();
        $canSetCost = Auth::hasRole('admin');
        $costColumn = $canSetCost ? ", GROUP_CONCAT(CONCAT(s.id, ':', IFNULL(ps.gia_von, '')) ORDER BY s.id SEPARATOR '|') AS costs" : '';
        $products = $pdo->query(
            "SELECT p.*, d.ten_danh_muc,
                    GROUP_CONCAT(CONCAT(s.id, ':', s.ten_size, ':', ps.gia_ban) ORDER BY s.id SEPARATOR '|') AS sizes{$costColumn}
             FROM san_pham p INNER JOIN danh_muc d ON d.id = p.danh_muc_id
             LEFT JOIN san_pham_size ps ON ps.san_pham_id = p.id
             LEFT JOIN size s ON s.id = ps.size_id
             GROUP BY p.id ORDER BY p.id DESC"
        )->fetchAll();
        $categories = $pdo->query('SELECT id, ten_danh_muc FROM danh_muc WHERE trang_thai = 1 ORDER BY ten_danh_muc')->fetchAll();
        $sizes = $pdo->query('SELECT * FROM size ORDER BY id')->fetchAll();
        View::render('admin/products', compact('products', 'categories', 'sizes', 'canSetCost') + array('title' => 'Sản phẩm'));
    }

    public function tables()
    {
        Auth::requireRole(array('admin', 'manager'));
        $tables = (new OrderService())->tableOverview();
        View::render('admin/tables', array('title' => 'Bàn phục vụ', 'tables' => $tables));
    }

    public function qrCodes()
    {
        Auth::requireRole(array('admin', 'manager'));
        $qrCodes = Database::connection()->query(
            "SELECT q.*, b.ma_ban, b.ten_ban, b.khu_vuc,
                    CASE
                        WHEN COALESCE(q.trang_thai, 'revoked') <> 'active' THEN 'revoked'
                        WHEN q.ngay_het_han <= NOW() THEN 'expired'
                        WHEN b.trang_thai = 'maintenance' THEN 'paused'
                        ELSE 'active'
                    END AS qr_status
             FROM qr_ban q
             INNER JOIN ban_an b ON b.id = q.ban_id ORDER BY q.id DESC"
        )->fetchAll();
        $tables = Database::connection()->query("SELECT id, ma_ban, ten_ban FROM ban_an WHERE trang_thai <> 'maintenance' ORDER BY ma_ban")->fetchAll();
        $tableStatuses = array_column((new OrderService())->tableOverview(), null, 'id');
        View::render('admin/qr', compact('qrCodes', 'tables', 'tableStatuses') + array('title' => 'Mã QR'));
    }

    public function menu()
    {
        $token = isset($_GET['token']) ? (string) $_GET['token'] : '';
        $table = (new QrService())->validate($token);
        if (!$table) {
            http_response_code(410);
            View::render('menu/invalid', array('title' => 'Mã QR không hợp lệ'), 'layouts/customer');
            return;
        }
        $_SESSION['table_context'] = array('token' => $token, 'table' => $table);
        $pdo = Database::connection();
        $categories = $pdo->query('SELECT * FROM danh_muc WHERE trang_thai = 1 ORDER BY id')->fetchAll();
        $menu = $pdo->prepare(
            "SELECT menu_items.*
             FROM (
             SELECT p.*, d.ten_danh_muc, COALESCE(MAX(ranked.stars), 0) AS total_stars,
                    COALESCE(MAX(ranked.stars), 0) > :star_threshold AS is_best_seller,
                    GROUP_CONCAT(CONCAT(s.id, ':', s.ten_size, ':', ps.gia_ban) ORDER BY s.id SEPARATOR '|') AS sizes
             FROM san_pham p INNER JOIN danh_muc d ON d.id = p.danh_muc_id AND d.trang_thai = 1
             INNER JOIN san_pham_size ps ON ps.san_pham_id = p.id
             INNER JOIN size s ON s.id = ps.size_id
             LEFT JOIN (
                SELECT rated_items.san_pham_id, SUM(rated_items.so_sao) AS stars
                FROM (
                    SELECT DISTINCT r.hoa_don_id, c.san_pham_id, r.so_sao
                    FROM danh_gia_hoa_don r
                    JOIN hoa_don h ON h.id = r.hoa_don_id AND h.trang_thai = 'paid'
                    JOIN chi_tiet_hoa_don l ON l.hoa_don_id = h.id
                    JOIN chi_tiet_don_hang c ON c.id = l.chi_tiet_don_hang_id AND c.trang_thai <> 'cancelled'
                ) rated_items
                GROUP BY rated_items.san_pham_id
             ) ranked ON ranked.san_pham_id = p.id
             WHERE p.trang_thai = 1
             GROUP BY p.id
             ) menu_items
             ORDER BY CASE WHEN menu_items.is_best_seller THEN menu_items.total_stars ELSE 0 END DESC, menu_items.id"
        );
        $menu->bindValue(':star_threshold', self::BEST_SELLER_STARS, \PDO::PARAM_INT);
        $menu->execute();
        $products = $menu->fetchAll();
        View::render('menu/index', compact('table', 'categories', 'products') + array('title' => 'Menu'), 'layouts/customer');
    }

    public function cart()
    {
        $context = isset($_SESSION['table_context']) ? $_SESSION['table_context'] : null;
        $table = $context ? (new QrService())->validate($context['token']) : null;
        if (!$table) {
            header('Location: ' . url('menu'));
            exit;
        }
        View::render('menu/cart', array('title' => 'Giỏ hàng', 'table' => $table, 'canUsePromotion' => Auth::hasRole('customer'), 'signedIn' => Auth::check()), 'layouts/customer');
    }

    public function kitchen()
    {
        Auth::requireRole(array('admin', 'manager', 'kitchen'));
        $items = Database::connection()->query(
            "SELECT c.*, d.ma_don, d.ngay_dat, b.ten_ban,
                    TIMESTAMPDIFF(MINUTE, d.ngay_dat, NOW()) AS so_phut_cho
             FROM chi_tiet_don_hang c
             INNER JOIN don_hang d ON d.id = c.don_hang_id
             INNER JOIN phien_ban p ON p.id = d.phien_ban_id
             INNER JOIN ban_an b ON b.id = p.ban_id
             WHERE c.trang_thai IN ('pending','preparing','ready') AND NOT " . OrderService::CASH_PAYMENT_PENDING . "
             ORDER BY FIELD(c.trang_thai, 'preparing','pending','ready'), d.ngay_dat"
        )->fetchAll();
        View::render('kitchen/index', array('title' => 'Màn hình bếp', 'items' => $items));
    }
}
