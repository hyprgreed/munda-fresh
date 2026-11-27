<?php
/**
 * Loaded at the top of every page: settings, database, session and helpers.
 */

require_once __DIR__ . '/config.php';

// ---------- Basic security headers ----------
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

// ---------- Session (cookie not readable by JavaScript, sent same-site only) ----------
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_name('MUNDASESSID');
    session_start();
}

// Log users out after 2 hours of inactivity.
if (isset($_SESSION['last_activity']) && time() - $_SESSION['last_activity'] > 7200) {
    $keep = $_SESSION['cart'] ?? [];
    session_unset();
    $_SESSION['cart'] = $keep;
}
$_SESSION['last_activity'] = time();

// ---------- Base URL (works whatever folder the project is copied into) ----------
$projectRoot = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$docRoot     = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: '');
$base        = ($docRoot !== '' && str_starts_with($projectRoot, $docRoot)) ? substr($projectRoot, strlen($docRoot)) : '';
define('BASE_URL', rtrim($base, '/'));
define('ROOT_PATH', $projectRoot);

// ---------- Database connection (PDO) ----------
try {
    // MF_DSN lets the automated tests use a different database; normally it is not set.
    $dsn = getenv('MF_DSN') ?: 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, getenv('MF_DSN') ? null : DB_USER, getenv('MF_DSN') ? null : DB_PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    if (str_starts_with($dsn, 'sqlite')) {
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
} catch (PDOException $e) {
    http_response_code(500);
    error_log('DB connection failed: ' . $e->getMessage());
    exit('<h1>Database connection failed</h1><p>Check the settings in includes/config.php and that the munda_fresh database has been imported.</p>');
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/mailer.php';
