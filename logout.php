<?php
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

verify_csrf('index.php');
destroySessionCleanly();

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
flash('success', 'You have been signed out safely.');
header('Location: login.php');
exit;
