<?php
require_once __DIR__ . '/includes/bootstrap.php';

if (is_post()) {
    verify_csrf();
    $code = strtoupper((string) ($_POST['currency'] ?? 'MWK'));
    if (isset(currencies()[$code])) {
        $_SESSION['currency'] = $code;
    }
}

// Go back to the page the visitor was on (only if it is on this site)
$back = $_SERVER['HTTP_REFERER'] ?? '';
$host = $_SERVER['HTTP_HOST'] ?? '';
if ($back && parse_url($back, PHP_URL_HOST) === parse_url('http://' . $host, PHP_URL_HOST)) {
    header('Location: ' . $back);
    exit;
}
redirect('index.php');
