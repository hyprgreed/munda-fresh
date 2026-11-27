<?php
require_once __DIR__ . '/includes/bootstrap.php';

// ---------- Add / remove (used by the heart buttons through Ajax, and as a normal form) ----------
if (is_post()) {
    verify_csrf();
    if (!is_logged_in()) {
        if (is_ajax()) json_response(['success' => false, 'login' => true, 'message' => 'Please log in to use your wishlist.'], 401);
        require_login();
    }
    $userId    = (int) current_user()['id'];
    $productId = int_param($_POST['product_id'] ?? 0);

    $exists = $pdo->prepare('SELECT 1 FROM wishlist WHERE user_id = ? AND product_id = ?');
    $exists->execute([$userId, $productId]);
    if ($exists->fetch()) {
        $pdo->prepare('DELETE FROM wishlist WHERE user_id = ? AND product_id = ?')->execute([$userId, $productId]);
        $inWishlist = false;
        $message = 'Removed from your wishlist.';
    } else {
        $check = $pdo->prepare('SELECT id FROM products WHERE id = ? AND is_active = 1');
        $check->execute([$productId]);
        if (!$check->fetch()) {
            if (is_ajax()) json_response(['success' => false, 'message' => 'Product not found.'], 404);
            redirect('wishlist.php');
        }
        $pdo->prepare('INSERT INTO wishlist (user_id, product_id, created_at) VALUES (?, ?, ?)')->execute([$userId, $productId, now()]);
        $inWishlist = true;
        $message = 'Saved to your wishlist.';
    }
    if (is_ajax()) json_response(['success' => true, 'in_wishlist' => $inWishlist, 'message' => $message]);
    flash('success', $message);
    redirect('wishlist.php');
}

require_login();
$stmt = $pdo->prepare(product_select_sql() . ' JOIN wishlist w ON w.product_id = p.id WHERE w.user_id = ? AND p.is_active = 1 ORDER BY w.created_at DESC');
$stmt->execute([current_user()['id']]);
$products = $stmt->fetchAll();
$wish = array_map('intval', array_column($products, 'id'));

$pageTitle = 'My wishlist';
require __DIR__ . '/includes/header.php';
?>

<div class="container my-4">
  <h1 class="h3 mb-4">My wishlist</h1>
  <?php if (!$products): ?>
    <div class="text-center py-5 border rounded bg-light">
      <div class="display-4">💚</div>
      <h2 class="h5">Your wishlist is empty</h2>
      <p class="text-muted">Tap the heart on any product to save it for later.</p>
      <a href="<?= url('shop.php') ?>" class="btn btn-success">Browse products</a>
    </div>
  <?php else: ?>
    <div class="row g-3">
      <?php foreach ($products as $p): ?>
        <div class="col-6 col-md-4 col-lg-3"><?php include __DIR__ . '/includes/product_card.php'; ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
