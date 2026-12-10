<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Services\OrderService;
use App\Services\QrService;
use App\Services\UploadService;
use App\Services\InvoiceService;
use App\Services\PromotionService;

class ApiController
{
    public function dispatch($path, Request $request)
    {
        if ($request->method() !== 'GET' && !$request->validateCsrf()) {
            Response::error('Phiên làm việc không hợp lệ. Hãy tải lại trang.', 419);
        }

        $routes = array(
            'categories/save' => 'saveCategory',
            'categories/toggle' => 'toggleCategory',
            'products/save' => 'saveProduct',
            'products/toggle' => 'toggleProduct',
            'tables/save' => 'saveTable',
            'tables/deactivate' => 'deactivateTable',
            'tables/request-return' => 'requestTableReturn',
            'tables/return' => 'returnTable',
            'qr/generate' => 'generateQr',
            'qr/delete' => 'deleteQr',
            'orders' => 'createOrder',
            'cart/discount' => 'cartDiscount',
            'promotions/save' => 'savePromotion',
            'table-requests' => 'createTableRequest',
            'table-requests/complete' => 'completeTableRequest',
            'kitchen/status' => 'updateKitchenStatus',
            'cashier/quote' => 'cashierQuote',
            'cashier/pay' => 'cashierPay',
        );
        if (!isset($routes[$path])) {
            Response::error('API không tồn tại.', 404);
        }
        $method = $routes[$path];
        $this->$method($request);
    }

    private function saveCategory(Request $request)
    {
        $this->requireRole(array('admin', 'manager'));
        $data = $request->all();
        $errors = Validator::required($data, array('ten_danh_muc' => 'Tên danh mục'));
        if (mb_strlen(trim(isset($data['ten_danh_muc']) ? $data['ten_danh_muc'] : ''), 'UTF-8') > 100) {
            $errors['ten_danh_muc'] = 'Tên danh mục không được quá 100 ký tự.';
        }
        if ($errors) {
            Response::error('Dữ liệu chưa hợp lệ.', 422, $errors);
        }
        $parameters = array(
            'name' => trim($data['ten_danh_muc']),
            'description' => trim(isset($data['mo_ta']) ? $data['mo_ta'] : ''),
            'status' => isset($data['trang_thai']) ? (int) !!$data['trang_thai'] : 1,
        );
        $id = isset($data['id']) ? (int) $data['id'] : 0;
        if ($id > 0) {
            $parameters['id'] = $id;
            Database::connection()->prepare(
                'UPDATE danh_muc SET ten_danh_muc = :name, mo_ta = :description, trang_thai = :status WHERE id = :id'
            )->execute($parameters);
        } else {
            Database::connection()->prepare(
                'INSERT INTO danh_muc (ten_danh_muc, mo_ta, trang_thai) VALUES (:name, :description, :status)'
            )->execute($parameters);
            $id = (int) Database::connection()->lastInsertId();
        }
        Response::success(array('id' => $id), 'Đã lưu danh mục.');
    }

    private function toggleCategory(Request $request)
    {
        $this->requireRole(array('admin', 'manager'));
        $id = (int) $request->input('id', 0);
        $statement = Database::connection()->prepare('UPDATE danh_muc SET trang_thai = 1 - trang_thai WHERE id = :id');
        $statement->execute(array('id' => $id));
        Response::success(array(), 'Đã cập nhật trạng thái danh mục.');
    }

    private function saveProduct(Request $request)
    {
        $this->requireRole(array('admin', 'manager'));
        $data = $request->all();
        $pdo = Database::connection();
        $errors = array();
        $name = is_string($data['ten_san_pham'] ?? null) ? trim($data['ten_san_pham']) : '';
        $description = $data['mo_ta'] ?? '';
        $categoryId = filter_var($data['danh_muc_id'] ?? null, FILTER_VALIDATE_INT);
        $id = filter_var(($data['id'] ?? '') === '' ? 0 : $data['id'], FILTER_VALIDATE_INT);
        if ($name === '' || mb_strlen($name, 'UTF-8') > 150) {
            $errors['ten_san_pham'] = 'Tên sản phẩm phải từ 1 đến 150 ký tự.';
        }
        if (!is_string($description) || mb_strlen($description, 'UTF-8') > 1000) {
            $errors['mo_ta'] = 'Mô tả không được dài quá 1.000 ký tự.';
        }
        $category = $pdo->prepare('SELECT id FROM danh_muc WHERE id = ?');
        $category->execute(array($categoryId ?: null));
        if (!$category->fetchColumn()) {
            $errors['danh_muc_id'] = 'Danh mục không tồn tại.';
        }
        if ($id === false || $id < 0) {
            $errors['id'] = 'Mã sản phẩm không hợp lệ.';
        } elseif ($id > 0) {
            $product = $pdo->prepare('SELECT id FROM san_pham WHERE id = ?');
            $product->execute(array($id));
            if (!$product->fetchColumn()) {
                $errors['id'] = 'Sản phẩm không tồn tại.';
            }
        }
        $priceError = Validator::wholeDong($data['gia_ban_chinh'] ?? null, 'Giá cơ bản');
        if ($priceError) {
            $errors['gia_ban_chinh'] = $priceError;
        }
        $prices = isset($data['sizes']) && is_array($data['sizes']) ? $data['sizes'] : array();
        $prices = array_filter($prices, static function ($price) { return $price !== ''; });
        $availableSizes = array_map('intval', $pdo->query('SELECT id FROM size')->fetchAll(\PDO::FETCH_COLUMN));
        foreach ($prices as $sizeId => $price) {
            if (!is_int($sizeId) || !in_array($sizeId, $availableSizes, true)) {
                $errors['sizes'] = 'Size không tồn tại.';
                break;
            }
            $error = Validator::wholeDong($price, 'Giá size', 1);
            if ($error) {
                $errors['sizes'] = $error;
                break;
            }
        }
        $canSetCost = Auth::hasRole('admin');
        if (!$canSetCost && array_key_exists('costs', $data)) {
            Response::error('Chỉ quản trị viên được cập nhật giá vốn.', 403);
        }
        $costs = array();
        foreach (($canSetCost ? (array) ($data['costs'] ?? array()) : array()) as $sizeId => $cost) {
            $blank = $cost === '' || $cost === null;
            if (!array_key_exists($sizeId, $prices)) {
                if ($blank) continue;
                $errors['costs'] = 'Nhập giá bán cho size có giá vốn.';
                break;
            }
            if (!$blank && ($error = Validator::wholeDong($cost, 'Giá vốn'))) {
                $errors['costs'] = $error;
                break;
            }
            $costs[$sizeId] = $blank ? null : $cost;
        }
        if (!$prices) {
            $errors['sizes'] = 'Cần nhập ít nhất một mức giá size.';
        }
        if ($errors) {
            Response::error('Dữ liệu chưa hợp lệ.', 422, $errors);
        }

        try {
            $image = (new UploadService())->productImage($_FILES['hinh_anh'] ?? array());
        } catch (\RuntimeException $exception) {
            Response::error($exception->getMessage(), 422, array('hinh_anh' => $exception->getMessage()));
        }
        $pdo->beginTransaction();
        try {
            $parameters = array(
                'name' => $name,
                'category' => $categoryId,
                'description' => trim($description),
                'price' => $data['gia_ban_chinh'],
                'status' => isset($data['trang_thai']) ? (int) !!$data['trang_thai'] : 1,
            );
            if ($id > 0) {
                $parameters['id'] = $id;
                $imageSql = '';
                if ($image !== null) {
                    $parameters['image'] = $image;
                    $imageSql = ', hinh_anh = :image';
                }
                $pdo->prepare(
                    'UPDATE san_pham SET ten_san_pham = :name, danh_muc_id = :category, mo_ta = :description, gia_ban_chinh = :price, trang_thai = :status' . $imageSql . ' WHERE id = :id'
                )->execute($parameters);
            } else {
                $parameters['image'] = $image;
                $pdo->prepare(
                    'INSERT INTO san_pham (ten_san_pham, danh_muc_id, mo_ta, hinh_anh, gia_ban_chinh, trang_thai) VALUES (:name, :category, :description, :image, :price, :status)'
                )->execute($parameters);
                $id = (int) $pdo->lastInsertId();
            }
            $existingCosts = $pdo->prepare('SELECT size_id, gia_von FROM san_pham_size WHERE san_pham_id = ?');
            $existingCosts->execute(array($id));
            $costs += $existingCosts->fetchAll(\PDO::FETCH_KEY_PAIR);
            $pdo->prepare('DELETE FROM san_pham_size WHERE san_pham_id = :id')->execute(array('id' => $id));
            $sizeStatement = $pdo->prepare('INSERT INTO san_pham_size (san_pham_id, size_id, gia_ban, gia_von) VALUES (:product, :size, :price, :cost)');
            foreach ($prices as $sizeId => $price) {
                $sizeStatement->execute(array('product' => $id, 'size' => (int) $sizeId, 'price' => $price, 'cost' => $costs[$sizeId] ?? null));
            }
            $pdo->commit();
        } catch (\Exception $exception) {
            $pdo->rollBack();
            throw $exception;
        }
        Response::success(array('id' => $id), 'Đã lưu sản phẩm.');
    }

    private function toggleProduct(Request $request)
    {
        $this->requireRole(array('admin', 'manager'));
        $statement = Database::connection()->prepare('UPDATE san_pham SET trang_thai = 1 - trang_thai WHERE id = :id');
        $statement->execute(array('id' => (int) $request->input('id', 0)));
        Response::success(array(), 'Đã cập nhật trạng thái sản phẩm.');
    }

    private function saveTable(Request $request)
    {
        $this->requireRole(array('admin', 'manager'));
        $data = $request->all();
        $errors = Validator::required($data, array('ma_ban' => 'Mã bàn', 'ten_ban' => 'Tên bàn', 'suc_chua' => 'Sức chứa'));
        if (!preg_match('/^[A-Z0-9_-]{1,30}$/i', isset($data['ma_ban']) ? $data['ma_ban'] : '')) {
            $errors['ma_ban'] = 'Mã bàn chỉ gồm chữ, số, gạch ngang hoặc gạch dưới.';
        }
        if ((int) (isset($data['suc_chua']) ? $data['suc_chua'] : 0) < 1 || (int) $data['suc_chua'] > 50) {
            $errors['suc_chua'] = 'Sức chứa phải từ 1 đến 50.';
        }
        $statuses = array('available', 'occupied', 'waiting_payment', 'maintenance');
        if (!in_array(isset($data['trang_thai']) ? $data['trang_thai'] : '', $statuses, true)) {
            $errors['trang_thai'] = 'Trạng thái bàn không hợp lệ.';
        }
        if ($errors) {
            Response::error('Dữ liệu chưa hợp lệ.', 422, $errors);
        }
        $parameters = array(
            'code' => strtoupper(trim($data['ma_ban'])),
            'name' => trim($data['ten_ban']),
            'area' => trim(isset($data['khu_vuc']) ? $data['khu_vuc'] : ''),
            'capacity' => (int) $data['suc_chua'],
            'status' => $data['trang_thai'],
            'note' => trim(isset($data['ghi_chu']) ? $data['ghi_chu'] : ''),
        );
        $id = isset($data['id']) ? (int) $data['id'] : 0;
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            if ($id > 0) {
                $parameters['id'] = $id;
                if ($parameters['status'] === 'available') {
                    $lock = $pdo->prepare('SELECT trang_thai FROM ban_an WHERE id = ? FOR UPDATE');
                    $lock->execute(array($id));
                    if ($lock->fetchColumn() !== 'available') {
                        $open = $pdo->prepare("SELECT id FROM phien_ban WHERE ban_id = ? AND trang_thai = 'open' LIMIT 1");
                        $open->execute(array($id));
                        if ($open->fetchColumn()) {
                            $pdo->rollBack();
                            Response::error('Hãy dùng nút Trả bàn để kết thúc phiên đang phục vụ.', 422);
                        }
                    }
                }
                $pdo->prepare(
                    'UPDATE ban_an SET ma_ban = :code, ten_ban = :name, khu_vuc = :area, suc_chua = :capacity, trang_thai = :status, ghi_chu = :note WHERE id = :id'
                )->execute($parameters);
            } else {
                $pdo->prepare(
                    'INSERT INTO ban_an (ma_ban, ten_ban, khu_vuc, suc_chua, trang_thai, ghi_chu) VALUES (:code, :name, :area, :capacity, :status, :note)'
                )->execute($parameters);
                $id = (int) $pdo->lastInsertId();
            }
            if ($parameters['status'] === 'maintenance') {
                $pdo->prepare("UPDATE qr_ban SET trang_thai = 'revoked', ngay_thu_hoi = NOW()
                    WHERE ban_id = ? AND trang_thai = 'active'")->execute(array($id));
            }
            $pdo->commit();
        } catch (\PDOException $exception) {
            $pdo->rollBack();
            Response::error('Mã bàn đã tồn tại hoặc dữ liệu không hợp lệ.', 422);
        }
        Response::success(array('id' => $id), 'Đã lưu thông tin bàn.');
    }

    private function deactivateTable(Request $request)
    {
        $this->requireRole(array('admin', 'manager'));
        $id = (int) $request->input('id', 0);
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $pdo->prepare("UPDATE ban_an SET trang_thai = 'maintenance' WHERE id = :id")->execute(array('id' => $id));
            $pdo->prepare("UPDATE qr_ban SET trang_thai = 'revoked', ngay_thu_hoi = NOW() WHERE ban_id = :id AND trang_thai = 'active'")->execute(array('id' => $id));
            $pdo->commit();
        } catch (\Exception $exception) {
            $pdo->rollBack();
            throw $exception;
        }
        Response::success(array(), 'Đã ngừng sử dụng bàn và thu hồi QR.');
    }

    private function generateQr(Request $request)
    {
        $this->requireRole(array('admin', 'manager'));
        $expiresAt = trim((string) $request->input('expires_at', ''));
        if ($expiresAt !== '' && strtotime($expiresAt) <= time()) {
            Response::error('Ngày hết hạn phải ở tương lai.', 422);
        }
        try {
            $result = (new QrService())->generate((int) $request->input('table_id', 0), $expiresAt !== '' ? date('Y-m-d H:i:s', strtotime($expiresAt)) : null);
        } catch (\PDOException $exception) {
            throw $exception;
        } catch (\RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
        Response::success($result, 'Đã tạo QR mới. QR cũ của bàn đã được thu hồi.', 201);
    }

    private function deleteQr(Request $request)
    {
        $this->requireRole(array('admin', 'manager'));
        if ($request->method() !== 'POST') {
            Response::error('Phương thức không hợp lệ.', 405);
        }
        $id = filter_var($request->input('id'), FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
        if (!$id) {
            Response::error('Mã QR không hợp lệ.', 422);
        }
        if (!(new QrService())->delete($id)) {
            Response::error('Mã QR không còn trong danh sách.', 404);
        }
        Response::success(array(), 'Đã xóa mã QR.');
    }

    private function savePromotion(Request $request)
    {
        $this->requireRole('admin');
        if ($request->method() !== 'POST') {
            Response::error('Phương thức không hợp lệ.', 405);
        }
        try {
            list($id, $values) = (new PromotionService())->validate($request->all());
        } catch (\RuntimeException $error) {
            Response::error($error->getMessage());
        }

        $pdo = Database::connection();
        $columns = array_keys($values);
        $pdo->beginTransaction();
        try {
            if ($id) {
                $lock = $pdo->prepare('SELECT COALESCE(da_su_dung, 0) FROM khuyen_mai WHERE id = ? FOR UPDATE');
                $lock->execute(array($id));
                $used = $lock->fetchColumn();
                if ($used === false) {
                    throw new \RuntimeException('Mã giảm giá không tồn tại.');
                }
                if ($values['so_lan_su_dung'] !== null && $values['so_lan_su_dung'] < (int) $used) {
                    throw new \RuntimeException('Tổng lượt không được thấp hơn số lượt đã dùng hoặc đang giữ.');
                }
                $assignments = array_map(static function ($column) { return $column . ' = :' . $column; }, $columns);
                $pdo->prepare('UPDATE khuyen_mai SET ' . implode(', ', $assignments) . ' WHERE id = :id')
                    ->execute($values + array('id' => $id));
            } else {
                $pdo->prepare('INSERT INTO khuyen_mai (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')
                    ->execute($values);
                $id = (int) $pdo->lastInsertId();
            }
            $pdo->commit();
        } catch (\PDOException $error) {
            $pdo->rollBack();
            if (($error->errorInfo[1] ?? 0) !== 1062) throw $error;
            Response::error('Mã giảm giá đã tồn tại.');
        } catch (\RuntimeException $error) {
            $pdo->rollBack();
            Response::error($error->getMessage());
        }
        Response::success(array('id' => $id), 'Đã lưu mã giảm giá.');
    }

    private function cartDiscount(Request $request)
    {
        if ($request->method() !== 'POST') {
            Response::error('Phương thức không hợp lệ.', 405);
        }
        $code = $request->input('promotion_code', '');
        if (!is_string($code) || strlen($code) > 50) {
            Response::error('Nhập mã giảm giá hợp lệ.');
        }
        $context = $_SESSION['table_context'] ?? null;
        $table = $context ? (new QrService())->validate($context['token']) : null;
        if (!$table) {
            Response::error('Mã QR không còn hiệu lực. Vui lòng quét lại.', 403);
        }
        try {
            $quote = (new OrderService())->previewDiscount($table, $request->input('items', array()), trim($code));
        } catch (\PDOException $error) {
            throw $error;
        } catch (\RuntimeException $error) {
            Response::error($error->getMessage());
        }
        Response::success($quote, 'Đã áp dụng mã giảm giá.');
    }

    private function createOrder(Request $request)
    {
        $context = isset($_SESSION['table_context']) ? $_SESSION['table_context'] : null;
        $table = $context ? (new QrService())->validate($context['token']) : null;
        if (!$table) {
            Response::error('Mã QR không còn hiệu lực. Vui lòng quét lại.', 403);
        }
        try {
            $code = $request->input('promotion_code', '');
            if (!is_string($code) || strlen($code) > 50) {
                throw new \RuntimeException('Mã giảm giá không hợp lệ.');
            }
            $expected = $request->input('expected_total');
            if ($expected !== null && Validator::wholeDong($expected, 'Tổng thanh toán')) {
                throw new \RuntimeException('Số tiền không hợp lệ. Hãy áp dụng lại mã giảm giá.');
            }
            $order = (new OrderService())->createOrder($table, $request->input('items', array()),
                $request->input('note', ''), $request->input('payment_method'), trim($code), $expected);
            $_SESSION['billing_session'][$table['ban_id']] = $order['session_id'];
            if ($order['invoice_id']) {
                $_SESSION['customer_invoices'][$order['invoice_id']] = true;
            }
            Response::success($order, 'Đã mở hóa đơn.', empty($order['existing_invoice']) ? 201 : 200);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                Response::error('Dữ liệu đã thay đổi hoặc bị trùng. Vui lòng tải lại.', 422);
            }
            throw $exception;
        } catch (\RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    private function createTableRequest(Request $request)
    {
        $context = isset($_SESSION['table_context']) ? $_SESSION['table_context'] : null;
        $table = $context ? (new QrService())->validate($context['token']) : null;
        if (!$table) {
            Response::error('Mã QR không còn hiệu lực.', 403);
        }
        try {
            $result = (new OrderService())->requestService($table, $request->input('type', ''), $request->input('content', ''));
            $_SESSION['billing_session'][$table['ban_id']] = $result['session_id'];
            $id = $result['id'];
            Response::success(array('id' => $id), 'Yêu cầu đã được gửi.', 201);
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                Response::error('Dữ liệu đã thay đổi hoặc bị trùng. Vui lòng tải lại.', 422);
            }
            throw $exception;
        } catch (\RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    private function completeTableRequest(Request $request)
    {
        $this->requireRole(array('admin', 'manager', 'cashier', 'waiter'));
        $change = Database::connection()->prepare("UPDATE yeu_cau_ban y JOIN phien_ban p ON p.id = y.phien_ban_id
            SET y.trang_thai = 'completed', y.nhan_vien_xu_ly = ?, y.ngay_xu_ly = NOW()
            WHERE y.id = ? AND p.trang_thai = 'open' AND y.loai_yeu_cau <> 'yeu_cau_thanh_toan'
            AND y.trang_thai IN ('pending','processing') AND NOT (" . OrderService::RETURN_REQUEST . ")");
        $change->execute(array(Auth::id(), (int) $request->input('id', 0)));
        if (!$change->rowCount()) {
            Response::error('Yêu cầu không còn chờ xử lý.', 422);
        }
        Response::success(array(), 'Đã xử lý yêu cầu.');
    }

    private function requestTableReturn(Request $request)
    {
        if ($request->method() !== 'POST') {
            Response::error('Phương thức không hợp lệ.', 405);
        }
        $invoiceId = filter_var($request->input('id'), FILTER_VALIDATE_INT);
        if (!$invoiceId || !in_array($invoiceId, (new InvoiceService())->customerInvoiceIds(), true)) {
            Response::error('Bạn không có quyền báo trả bàn cho hóa đơn này.', 403);
        }
        try {
            (new OrderService())->requestReturn($invoiceId);
            Response::success(array(), 'Đã báo nhân viên kiểm tra và trả bàn.');
        } catch (\PDOException $exception) {
            throw $exception;
        } catch (\RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    private function returnTable(Request $request)
    {
        $this->requireRole(array('admin', 'manager', 'cashier', 'waiter'));
        if ($request->method() !== 'POST') {
            Response::error('Phương thức không hợp lệ.', 405);
        }
        $sessionId = filter_var($request->input('id'), FILTER_VALIDATE_INT);
        if (!$sessionId || $sessionId < 1) {
            Response::error('Phiên bàn không hợp lệ.', 422);
        }
        try {
            (new OrderService())->returnTable($sessionId);
            Response::success(array(), 'Đã trả bàn.');
        } catch (\PDOException $exception) {
            throw $exception;
        } catch (\RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    private function updateKitchenStatus(Request $request)
    {
        $this->requireRole(array('admin', 'manager', 'kitchen'));
        try {
            (new OrderService())->updateItemStatus((int) $request->input('item_id', 0), (string) $request->input('status', ''));
            Response::success(array(), 'Đã cập nhật trạng thái món.');
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                Response::error('Dữ liệu đã thay đổi hoặc bị trùng. Vui lòng tải lại.', 422);
            }
            throw $exception;
        } catch (\RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    private function cashierQuote(Request $request)
    {
        $this->requireRole(array('admin', 'manager', 'cashier'));
        try {
            $quote = (new InvoiceService())->quote((int) $request->input('session_id', 0), (string) $request->input('promotion_code', ''));
            Response::success($quote, $quote['promotion'] ? 'Đã áp dụng mã khuyến mãi.' : 'Đã cập nhật hóa đơn.');
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                Response::error('Dữ liệu đã thay đổi hoặc bị trùng. Vui lòng tải lại.', 422);
            }
            throw $exception;
        } catch (\RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    private function cashierPay(Request $request)
    {
        $this->requireRole(array('admin', 'manager', 'cashier'));
        try {
            $result = (new InvoiceService())->pay(
                (int) $request->input('session_id', 0),
                (string) $request->input('promotion_code', ''),
                (string) $request->input('method', ''),
                $request->input('amount', null),
                (string) $request->input('note', ''),
                (string) $request->input('reference', '')
            );
            Response::success($result, $result['status'] === 'paid' ? 'Đã xác nhận thanh toán.' : 'Đã ghi nhận thanh toán một phần.');
        } catch (\PDOException $exception) {
            if ((string) $exception->getCode() === '23000') {
                Response::error('Dữ liệu đã thay đổi hoặc bị trùng. Vui lòng tải lại.', 422);
            }
            throw $exception;
        } catch (\RuntimeException $exception) {
            Response::error($exception->getMessage(), 422);
        }
    }

    private function requireRole($roles)
    {
        if (!Auth::check()) {
            Response::error('Bạn chưa đăng nhập.', 401);
        }
        if (!Auth::hasRole($roles)) {
            Response::error('Bạn không có quyền thực hiện thao tác này.', 403);
        }
    }
}
