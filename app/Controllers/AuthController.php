<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Request;
use App\Core\View;

class AuthController
{
    const CUSTOMER_USERNAME_PATTERN = '(?=.*[ÀÁẢÃẠĂẰẮẲẴẶÂẦẤẨẪẬĐÈÉẺẼẸÊỀẾỂỄỆÌÍỈĨỊÒÓỎÕỌÔỒỐỔỖỘƠỜỚỞỠỢÙÚỦŨỤƯỪỨỬỮỰỲÝỶỸỴàáảãạăằắẳẵặâầấẩẫậđèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵ])[A-Za-zÀÁẢÃẠĂẰẮẲẴẶÂẦẤẨẪẬĐÈÉẺẼẸÊỀẾỂỄỆÌÍỈĨỊÒÓỎÕỌÔỒỐỔỖỘƠỜỚỞỠỢÙÚỦŨỤƯỪỨỬỮỰỲÝỶỸỴàáảãạăằắẳẵặâầấẩẫậđèéẻẽẹêềếểễệìíỉĩịòóỏõọôồốổỗộơờớởỡợùúủũụưừứửữựỳýỷỹỵ]{4,50}';

    public function loginForm()
    {
        if (Auth::check()) {
            $this->redirect($this->destinationForRole(Auth::user()['role']));
        }
        $returnToCart = ($_GET['continue'] ?? '') === 'cart';
        $reviewId = filter_var($_GET['review'] ?? null, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
        View::render('auth/login', array('title' => 'Đăng nhập', 'returnToCart' => $returnToCart, 'reviewId' => $reviewId), 'layouts/auth');
    }

    public function login(Request $request)
    {
        $returnToCart = $request->input('continue') === 'cart';
        $reviewId = filter_var($request->input('review'), FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
        $loginPath = $reviewId ? 'login?review=' . $reviewId : ($returnToCart ? 'login?continue=cart' : 'login');
        if (!$request->validateCsrf()) {
            flash('error', 'Phiên làm việc không hợp lệ. Vui lòng thử lại.');
            $this->redirect($loginPath);
        }
        $username = trim((string) $request->input('username', ''));
        $password = (string) $request->input('password', '');
        if (!Auth::attempt($username, $password)) {
            flash('error', 'Tên đăng nhập hoặc mật khẩu không đúng.');
            $this->redirect($loginPath);
        }
        $role = Auth::user()['role'];
        if ($role === 'customer' && $reviewId && isset($_SESSION['customer_invoices'][$reviewId])) {
            $this->redirect('invoice?id=' . $reviewId . '#payment-feedback');
        }
        $this->redirect($returnToCart && $role === 'customer' && isset($_SESSION['table_context']) ? 'cart' : $this->destinationForRole($role));
    }

    public function registerForm()
    {
        View::render('auth/register', array('title' => 'Tạo tài khoản', 'usernamePattern' => self::CUSTOMER_USERNAME_PATTERN), 'layouts/auth');
    }

    public function register(Request $request)
    {
        if (!$request->validateCsrf()) {
            flash('error', 'Phiên làm việc không hợp lệ.');
            $this->redirect('register');
        }
        $username = $request->input('username', '');
        $name = trim((string) $request->input('name', ''));
        $email = trim((string) $request->input('email', ''));
        $password = (string) $request->input('password', '');
        $confirmation = (string) $request->input('password_confirmation', '');

        if (!is_string($username) || !preg_match('/\A' . self::CUSTOMER_USERNAME_PATTERN . '\z/u', $username)) {
            flash('error', 'Tên đăng nhập phải từ 4 đến 50 chữ cái, có dấu tiếng Việt hoặc chữ đ. Không dùng số, khoảng trắng hay ký tự đặc biệt.');
            $this->redirect('register');
        }
        if (mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 150) {
            flash('error', 'Họ và tên phải từ 2 đến 150 ký tự.');
            $this->redirect('register');
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Email không hợp lệ.');
            $this->redirect('register');
        }
        if (strlen($password) < 8 || $password !== $confirmation) {
            flash('error', 'Mật khẩu phải có ít nhất 8 ký tự và khớp phần xác nhận.');
            $this->redirect('register');
        }

        try {
            $statement = Database::connection()->prepare(
                "INSERT INTO users (username, password_hash, ho_ten, email, role)
                 VALUES (:username, :password_hash, :ho_ten, :email, 'customer')"
            );
            $statement->execute(array(
                'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'ho_ten' => $name,
                'email' => $email !== '' ? $email : null,
            ));
        } catch (\PDOException $exception) {
            flash('error', 'Tên đăng nhập hoặc email đã được sử dụng.');
            $this->redirect('register');
        }
        flash('success', 'Tạo tài khoản thành công. Bạn có thể đăng nhập.');
        $this->redirect('login');
    }

    public function logout(Request $request)
    {
        if ($request->validateCsrf()) {
            Auth::logout();
        }
        $this->redirect('login');
    }

    private function redirect($path)
    {
        header('Location: ' . url($path));
        exit;
    }

    private function destinationForRole($role)
    {
        if ($role === 'customer') {
            return 'customer';
        }
        if ($role === 'kitchen') {
            return 'kitchen';
        }
        return $role === 'cashier' ? 'cashier' : 'dashboard';
    }
}

