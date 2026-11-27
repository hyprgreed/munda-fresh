<?php
/** Live search suggestions for the search box (Ajax, returns JSON). */
require_once __DIR__ . '/../includes/bootstrap.php';

$q = trim((string) ($_GET['q'] ?? ''));
if (mb_strlen($q) < 2) {
    json_response([]);
}

$stmt = $pdo->prepare('SELECT p.name, p.slug, p.price, p.unit, p.image, c.name AS category
                       FROM products p JOIN categories c ON c.id = p.category_id
                       WHERE p.is_active = 1 AND (p.name LIKE ? OR c.name LIKE ?)
                       ORDER BY p.name LIMIT 6');
$stmt->execute(["%$q%", "%$q%"]);

$results = [];
foreach ($stmt->fetchAll() as $row) {
    $results[] = [
        'name'     => $row['name'],
        'category' => $row['category'],
        'price'    => money($row['price']) . ' / ' . $row['unit'],
        'image'    => product_image($row['image']),
        'url'      => url('product.php?slug=' . urlencode($row['slug'])),
    ];
}
json_response($results);
