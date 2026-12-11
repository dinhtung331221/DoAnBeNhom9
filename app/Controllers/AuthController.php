<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\View;

class AuthController
{
    public function loginForm()
    {
        if (Auth::check()) {
            $this->redirect(Auth::homePath());
        }
        View::render('auth/login', array('title' => 'Đăng nhập nhân viên'), 'layouts/auth');
    }

    public function login(Request $request)
    {
        if (!$request->validateCsrf()) {
            flash('error', 'Phiên làm việc không hợp lệ. Vui lòng thử lại.');
            $this->redirect('login');
        }
        $username = trim((string) $request->input('username', ''));
        $password = (string) $request->input('password', '');
        if (!Auth::attempt($username, $password)) {
            flash('error', 'Tên đăng nhập hoặc mật khẩu không đúng.');
            $this->redirect('login');
        }
        $this->redirect(Auth::homePath());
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
}

