<?php
session_start();

define('DB_HOST', '127.0.0.1');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'fishcool');
define('DB_PORT', 3306);

define('SITE_NAME', 'FishCool Co.');
define('CURRENCY', '₦');

$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
if ($mysqli->connect_error) {
    die('Connection failed: ' . $mysqli->connect_error);
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
}

function formatMoney($amount) {
    return CURRENCY . number_format($amount, 2);
}

function formatDate($date) {
    return date('M d, Y', strtotime($date));
}
