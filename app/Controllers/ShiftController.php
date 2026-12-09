<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\View;
use RuntimeException;
use App\Services\InvoiceService;

class ShiftController
{
    public function index()
    {
        Auth::requireRole(array('admin', 'manager', 'cashier'));
        $pdo = Database::connection();
        $active = $pdo->query('SELECT * FROM ca_thu_ngan WHERE dang_mo = 1')->fetch();
        $totals = $active ? $this->totals($pdo, $active['tu_giao_dich']) : null;
        $history = $pdo->query('SELECT c.*, u.ho_ten AS nguoi_chot FROM ca_thu_ngan c
            LEFT JOIN users u ON u.id = c.nguoi_dong WHERE c.ket_thuc IS NOT NULL ORDER BY c.id DESC LIMIT 30')->fetchAll();
        View::render('cashier/shifts', compact('active', 'totals', 'history') + array('title' => 'Chốt ca thu ngân'));
    }

    public function save(Request $request)
    {
        Auth::requireRole(array('admin', 'manager', 'cashier'));
        if (!$request->validateCsrf()) {
            http_response_code(419);
            return;
        }
        $action = $request->input('action');
        $amount = $request->input('amount');
        if (!in_array($action, array('open', 'close'), true) || !is_string($amount)
            || !preg_match('/^[0-9]{1,12}$/D', $amount)) {
            flash('error', 'Nhập số tiền nguyên từ 0 đến 999.999.999.999 đồng.');
            $this->redirect();
            return;
        }

        $pdo = Database::connection();
        $locked = false;
        try {
            InvoiceService::lockShiftLedger($pdo);
            $locked = true;
            $pdo->beginTransaction();
            $active = $pdo->query('SELECT * FROM ca_thu_ngan WHERE dang_mo = 1 FOR UPDATE')->fetch();
            if ($action === 'open') {
                if ($active) {
                    throw new RuntimeException('Quầy đã có ca đang mở.');
                }
                $pdo->prepare('INSERT INTO ca_thu_ngan (nguoi_mo, bat_dau, tien_dau_ca, tu_giao_dich)
                    SELECT ?, NOW(), ?, COALESCE(MAX(id), 0) FROM thanh_toan')->execute(array(Auth::id(), $amount));
            } else {
                if (!$active || (int) $request->input('id') !== (int) $active['id']) {
                    throw new RuntimeException('Ca đã được chốt hoặc đã thay đổi.');
                }
                $totals = $this->totals($pdo, $active['tu_giao_dich']);
                $pdo->prepare('UPDATE ca_thu_ngan SET nguoi_dong = ?, ket_thuc = NOW(), dang_mo = NULL,
                    tien_dem = ?, tong_tien_mat = ?, tong_chuyen_khoan = ?, tong_phuong_thuc_khac = ?,
                    tong_hoan = ?, hoan_tien_mat = ?, tong_cho_thu = ? WHERE id = ?')
                    ->execute(array(Auth::id(), $amount, $totals['cash'], $totals['transfer'], $totals['other'],
                        $totals['refund'], $totals['cash_refund'], $totals['pending'], $active['id']));
            }
            $pdo->commit();
            flash('success', $action === 'open' ? 'Đã mở ca thu ngân.' : 'Đã lưu kết quả chốt ca.');
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($error instanceof \PDOException && (string) $error->getCode() === '23000') {
                flash('error', 'Quầy đã có ca đang mở.');
            } elseif ($error instanceof RuntimeException && !($error instanceof \PDOException)) {
                flash('error', $error->getMessage());
            } else {
                throw $error;
            }
        } finally {
            if ($locked) InvoiceService::unlockShiftLedger($pdo);
        }
        $this->redirect();
    }

    private function totals($pdo, $startId)
    {
        $query = $pdo->prepare("SELECT
            COALESCE(SUM(CASE WHEN trang_thai = 'da_thanh_toan' AND phuong_thuc = 'tien_mat' THEN so_tien END), 0) AS cash,
            COALESCE(SUM(CASE WHEN trang_thai = 'da_thanh_toan' AND phuong_thuc = 'chuyen_khoan' THEN so_tien END), 0) AS transfer,
            COALESCE(SUM(CASE WHEN trang_thai = 'da_thanh_toan' AND phuong_thuc IN ('vi_dien_tu','the_ngan_hang') THEN so_tien END), 0) AS other,
            COALESCE(SUM(CASE WHEN trang_thai = 'hoan_tien' THEN ABS(so_tien) END), 0) AS refund,
            COALESCE(SUM(CASE WHEN trang_thai = 'hoan_tien' AND phuong_thuc = 'tien_mat' THEN ABS(so_tien) END), 0) AS cash_refund
            FROM thanh_toan WHERE id > ?");
        $query->execute(array($startId));
        $totals = $query->fetch();
        $totals['pending'] = $pdo->query("SELECT COALESCE(SUM(GREATEST(h.tong_thanh_toan - COALESCE(p.received, 0), 0)), 0)
            FROM hoa_don h LEFT JOIN (
                SELECT hoa_don_id, SUM(so_tien) AS received FROM thanh_toan WHERE trang_thai = 'da_thanh_toan' GROUP BY hoa_don_id
            ) p ON p.hoa_don_id = h.id WHERE h.trang_thai IN ('unpaid', 'partially_paid')")->fetchColumn();
        return $totals;
    }

    private function redirect()
    {
        header('Location: ' . url('cashier/shifts'), true, 303);
    }
}

