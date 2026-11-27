<?php
/**
 * Helper functions used across the site.
 */

// =====================================================================
// Output, URLs and redirects
// =====================================================================

/** Escape text before printing it in HTML (prevents XSS). */
function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Build a link relative to the project folder, e.g. url('shop.php'). */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . (preg_match('#^https?://#', $path) ? $path : url($path)));
    exit;
}

/** Current date-time as a string, so SQL does not depend on database-specific NOW(). */
function now(): string
{
    return date('Y-m-d H:i:s');
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

// =====================================================================
// Flash messages (shown once on the next page)
// =====================================================================

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

// =====================================================================
// CSRF protection – every POST form includes a secret token
// =====================================================================

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Stop the request if the token is missing or wrong. */
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(419);
        if (is_ajax()) {
            json_response(['success' => false, 'message' => 'Your session expired. Please refresh the page.'], 419);
        }
        exit('Your session expired or the form was tampered with. Please go back and try again.');
    }
}

function is_ajax(): bool
{
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest';
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// =====================================================================
// Authentication
// =====================================================================

function current_user(): ?array
{
    global $pdo;
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $stmt = $pdo->prepare('SELECT id, name, email, phone, role, created_at FROM users WHERE id = ?');
            $stmt->execute([$_SESSION['user_id']]);
            $user = $stmt->fetch() ?: null;
        }
    }
    return $user;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    return (current_user()['role'] ?? '') === 'admin';
}

function login_user(array $user): void
{
    session_regenerate_id(true);           // new session id stops session fixation
    $_SESSION['user_id'] = (int) $user['id'];
    unset($_SESSION['login_failures'], $_SESSION['login_locked_until']);
}

function logout_user(): void
{
    $cart = $_SESSION['cart'] ?? [];
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['cart'] = $cart;            // keep the cart for guests
}

function require_login(): void
{
    if (!is_logged_in()) {
        $_SESSION['return_to'] = $_SERVER['REQUEST_URI'] ?? url('index.php');
        flash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
}

function require_admin(): void
{
    if (!is_admin()) {
        flash('warning', 'Please log in with an admin account.');
        redirect('admin/login.php');
    }
}

/** Simple brute-force protection, kept per browser session. */
function login_locked_minutes(): int
{
    $until = $_SESSION['login_locked_until'] ?? 0;
    return $until > time() ? (int) ceil(($until - time()) / 60) : 0;
}

function record_login_failure(): void
{
    $_SESSION['login_failures'] = ($_SESSION['login_failures'] ?? 0) + 1;
    if ($_SESSION['login_failures'] >= LOGIN_MAX_ATTEMPTS) {
        $_SESSION['login_locked_until'] = time() + LOGIN_LOCK_MINUTES * 60;
        $_SESSION['login_failures'] = 0;
    }
}

/** Password rule: at least 8 characters with a letter and a number. */
function password_problem(string $password): ?string
{
    if (strlen($password) < 8) return 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password must contain at least one letter and one number.';
    }
    return null;
}

/** Malawian phone numbers: 0991234567 or +265991234567. */
function valid_phone(string $phone): bool
{
    return (bool) preg_match('/^(\+265|0)[1-9]\d{8}$/', $phone);
}

function normalise_phone(string $phone): string
{
    return preg_replace('/[\s-]/', '', trim($phone));
}

// =====================================================================
// Money and currencies
// =====================================================================

function currencies(): array
{
    global $pdo;
    static $list = null;
    if ($list === null) {
        $list = [];
        foreach ($pdo->query('SELECT code, symbol, rate_from_mwk FROM currencies ORDER BY is_default DESC, code') as $row) {
            $list[$row['code']] = $row;
        }
    }
    return $list;
}

function current_currency(): string
{
    $code = $_SESSION['currency'] ?? 'MWK';
    return isset(currencies()[$code]) ? $code : 'MWK';
}

/** Show an MWK amount in the visitor's chosen currency. */
function money($amountMwk, ?string $code = null): string
{
    $code = $code ?? current_currency();
    $cur  = currencies()[$code] ?? ['symbol' => 'MK', 'rate_from_mwk' => 1];
    $value = (float) $amountMwk * (float) $cur['rate_from_mwk'];
    if ($code === 'MWK') {
        return 'MK ' . number_format($value, 0);
    }
    return $cur['symbol'] . ' ' . number_format($value, 2);
}

/** Always in Malawi Kwacha (used for amounts actually charged and in the admin area). */
function mwk($amount): string
{
    return money($amount, 'MWK');
}

// =====================================================================
// Shopping cart (stored in the session as [product_id => quantity])
// =====================================================================

function cart_count(): int
{
    return array_sum($_SESSION['cart'] ?? []);
}

/**
 * Returns the cart lines with up-to-date product data.
 * Removes products that no longer exist and limits quantities to available stock.
 */
function cart_lines(): array
{
    global $pdo;
    $cart = $_SESSION['cart'] ?? [];
    if (!$cart) return [];

    $ids = array_map('intval', array_keys($cart));
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, name, slug, price, unit, stock, image FROM products WHERE is_active = 1 AND id IN ($placeholders)");
    $stmt->execute($ids);

    $lines = [];
    foreach ($stmt->fetchAll() as $p) {
        $qty = min((int) $cart[$p['id']], (int) $p['stock']);
        if ($qty < 1) {
            unset($_SESSION['cart'][$p['id']]);
            continue;
        }
        $_SESSION['cart'][$p['id']] = $qty;
        $p['quantity']   = $qty;
        $p['line_total'] = $qty * (float) $p['price'];
        $lines[] = $p;
    }
    // drop ids that were not found (deleted or hidden products)
    foreach (array_diff($ids, array_column($lines, 'id')) as $missing) {
        unset($_SESSION['cart'][$missing]);
    }
    return $lines;
}

function cart_subtotal(array $lines): float
{
    return array_sum(array_column($lines, 'line_total'));
}

function delivery_fee(string $city, float $subtotalAfterDiscount): float
{
    if ($subtotalAfterDiscount >= FREE_DELIVERY_FROM) return 0;
    return (float) (DELIVERY_FEES[$city] ?? 0);
}

// =====================================================================
// Coupons
// =====================================================================

/**
 * Check a coupon for a given subtotal.
 * Returns ['coupon' => row, 'discount' => amount] or ['error' => message].
 */
function check_coupon(string $code, float $subtotal): array
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM coupons WHERE code = ?');
    $stmt->execute([strtoupper(trim($code))]);
    $c = $stmt->fetch();

    if (!$c || !$c['is_active'])                                 return ['error' => 'That coupon code is not valid.'];
    if ($c['expires_at'] && $c['expires_at'] < now())            return ['error' => 'That coupon has expired.'];
    if ($c['usage_limit'] !== null && $c['times_used'] >= $c['usage_limit']) return ['error' => 'That coupon has been fully used.'];
    if ($subtotal < (float) $c['min_order'])                     return ['error' => 'This coupon needs a minimum order of ' . mwk($c['min_order']) . '.'];

    $discount = $c['type'] === 'percent'
        ? round($subtotal * (float) $c['value'] / 100, 2)
        : min((float) $c['value'], $subtotal);

    return ['coupon' => $c, 'discount' => $discount];
}

// =====================================================================
// Orders
// =====================================================================

const ORDER_STATUSES = [
    'pending'          => 'Awaiting payment',
    'paid'             => 'Paid',
    'processing'       => 'Being packed',
    'out_for_delivery' => 'Out for delivery',
    'delivered'        => 'Delivered',
    'cancelled'        => 'Cancelled',
];

/** Which statuses an order may move to next (admin side). */
const ORDER_NEXT_STATUSES = [
    'pending'          => ['cancelled'],
    'paid'             => ['processing', 'cancelled'],
    'processing'       => ['out_for_delivery', 'cancelled'],
    'out_for_delivery' => ['delivered'],
    'delivered'        => [],
    'cancelled'        => [],
];

const PAYMENT_METHODS = [
    'airtel_money' => 'Airtel Money',
    'tnm_mpamba'   => 'TNM Mpamba',
];

function status_label(string $status): string
{
    return ORDER_STATUSES[$status] ?? ucfirst($status);
}

function status_badge(string $status): string
{
    $colours = [
        'pending' => 'secondary', 'paid' => 'info', 'processing' => 'primary',
        'out_for_delivery' => 'warning', 'delivered' => 'success', 'cancelled' => 'danger',
    ];
    return '<span class="badge text-bg-' . ($colours[$status] ?? 'secondary') . '">' . e(status_label($status)) . '</span>';
}

function add_status_history(int $orderId, string $status, string $note, ?int $by = null): void
{
    global $pdo;
    $pdo->prepare('INSERT INTO order_status_history (order_id, status, note, changed_by, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$orderId, $status, $note, $by, now()]);
}

/** Load an order by its number, only if it belongs to the logged-in customer. */
function find_my_order(string $orderNumber): ?array
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE order_number = ? AND user_id = ?');
    $stmt->execute([$orderNumber, current_user()['id'] ?? 0]);
    return $stmt->fetch() ?: null;
}

function order_items(int $orderId): array
{
    global $pdo;
    $stmt = $pdo->prepare('SELECT oi.*, p.slug, p.image FROM order_items oi LEFT JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ? ORDER BY oi.id');
    $stmt->execute([$orderId]);
    return $stmt->fetchAll();
}

/** Airtel numbers start with 09, TNM numbers with 08 (after removing +265). */
function phone_network(string $phone): ?string
{
    $local = preg_replace('/^\+265/', '0', $phone);
    if (str_starts_with($local, '09')) return 'airtel_money';
    if (str_starts_with($local, '08')) return 'tnm_mpamba';
    return null;
}

/** Put stock back when an order is cancelled. */
function restore_stock(int $orderId): void
{
    global $pdo;
    $items = $pdo->prepare('SELECT product_id, quantity FROM order_items WHERE order_id = ? AND product_id IS NOT NULL');
    $items->execute([$orderId]);
    $update = $pdo->prepare('UPDATE products SET stock = stock + ? WHERE id = ?');
    foreach ($items->fetchAll() as $item) {
        $update->execute([$item['quantity'], $item['product_id']]);
    }
}

/** Email the admin about any of these products that are at or below their low-stock level. */
function check_low_stock(array $productIds): void
{
    global $pdo;
    if (!$productIds) return;
    $placeholders = implode(',', array_fill(0, count($productIds), '?'));
    $stmt = $pdo->prepare("SELECT name, stock, low_stock_threshold FROM products WHERE id IN ($placeholders) AND stock <= low_stock_threshold");
    $stmt->execute(array_values($productIds));
    $low = $stmt->fetchAll();
    if (!$low) return;

    $rows = '';
    foreach ($low as $p) {
        $rows .= '<tr><td>' . e($p['name']) . '</td><td>' . (int) $p['stock'] . '</td><td>' . (int) $p['low_stock_threshold'] . '</td></tr>';
    }
    send_email(ADMIN_EMAIL, 'Low stock alert', '<p>These products are running low:</p>
        <table border="1" cellpadding="6" cellspacing="0"><tr><th>Product</th><th>In stock</th><th>Alert level</th></tr>' . $rows . '</table>
        <p><a href="' . e(absolute_url('admin/products.php?filter=low')) . '">Restock in the admin panel</a></p>');
}

function absolute_url(string $path): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url($path);
}

// =====================================================================
// Products and reviews
// =====================================================================

/**
 * Base SELECT for product listings: product + category name + average rating.
 * Ratings come from a grouped sub-query so the outer query needs no GROUP BY.
 */
function product_select_sql(): string
{
    return 'SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                   COALESCE(r.avg_rating, 0) AS avg_rating, COALESCE(r.review_count, 0) AS review_count
            FROM products p
            JOIN categories c ON c.id = p.category_id
            LEFT JOIN (SELECT product_id, AVG(rating) AS avg_rating, COUNT(*) AS review_count
                       FROM reviews GROUP BY product_id) r ON r.product_id = p.id';
}

function product_image(?string $path): string
{
    return url($path ?: 'assets/img/products/placeholder.webp');
}

function stars(float $rating): string
{
    $html = '<span class="stars" aria-label="' . number_format($rating, 1) . ' out of 5">';
    for ($i = 1; $i <= 5; $i++) {
        if ($rating >= $i)             $html .= '<i class="bi bi-star-fill"></i>';
        elseif ($rating >= $i - 0.5)   $html .= '<i class="bi bi-star-half"></i>';
        else                           $html .= '<i class="bi bi-star"></i>';
    }
    return $html . '</span>';
}

/** Turn "Fresh Green Maize" into "fresh-green-maize". */
function slugify(string $text): string
{
    $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $text), '-'));
    return $slug !== '' ? $slug : 'item';
}

function wishlist_ids(): array
{
    global $pdo;
    if (!is_logged_in()) return [];
    $stmt = $pdo->prepare('SELECT product_id FROM wishlist WHERE user_id = ?');
    $stmt->execute([current_user()['id']]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/** Read a positive integer from input, with a default. */
function int_param($value, int $default = 0): int
{
    return filter_var($value, FILTER_VALIDATE_INT) !== false ? (int) $value : $default;
}
