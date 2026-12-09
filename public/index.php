<?php

require_once dirname(__DIR__) . '/app/bootstrap.php';

use App\Controllers\ApiController;
use App\Controllers\AuthController;
use App\Controllers\PageController;
use App\Controllers\ReportController;
use App\Controllers\ShiftController;
use App\Core\Request;

$request = new Request();
$uriPath = parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
$basePath = rtrim((string) parse_url(app_config('url'), PHP_URL_PATH), '/');
if ($basePath !== '' && ($uriPath === $basePath || strpos($uriPath, $basePath . '/') === 0)) {
    $uriPath = substr($uriPath, strlen($basePath));
}
$path = trim($uriPath, '/');
$method = $request->method();

$pages = new PageController();
$auth = new AuthController();

if (strpos($path, 'api/') === 0) {
    (new ApiController())->dispatch(substr($path, 4), $request);
    exit;
}

$routes = array(
    'GET' => array(
        '' => array($pages, 'home'),
        'login' => array($auth, 'loginForm'),
        'register' => array($auth, 'registerForm'),
        'customer' => array($pages, 'customer'),
        'dashboard' => array($pages, 'dashboard'),
        'table-payment' => array($pages, 'paymentHistory'),
        'invoice' => array($pages, 'invoice'),
        'cashier/shifts' => array(new ShiftController(), 'index'),
        'cashier' => array($pages, 'cashier'),
        'admin/categories' => array($pages, 'categories'),
        'admin/promotions' => array($pages, 'promotions'),
        'admin/reports' => array(new ReportController(), 'index'),
        'admin/products' => array($pages, 'products'),
        'admin/tables' => array($pages, 'tables'),
        'admin/qr' => array($pages, 'qrCodes'),
        'menu' => array($pages, 'menu'),
        'cart' => array($pages, 'cart'),
        'kitchen' => array($pages, 'kitchen'),
    ),
    'POST' => array(
        'cashier/shifts' => array(new ShiftController(), 'save'),
        'invoice/rating' => array($pages, 'rateInvoice'),
        'table-payment/method' => array($pages, 'changePaymentMethod'),
        'payments/record' => array($pages, 'recordCollection'),
        'login' => array($auth, 'login'),
        'register' => array($auth, 'register'),
        'logout' => array($auth, 'logout'),
    ),
);

if (isset($routes[$method][$path])) {
    call_user_func($routes[$method][$path], $request);
    exit;
}

http_response_code(404);
require BASE_PATH . '/app/Views/errors/404.php';
