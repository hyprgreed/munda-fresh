<?php
require_once __DIR__ . '/includes/bootstrap.php';

$slug = (string) ($_GET['slug'] ?? '');
$stmt = $pdo->prepare(product_select_sql() . ' WHERE p.slug = ? AND p.is_active = 1');
$stmt->execute([$slug]);
$product = $stmt->fetch();

if (!$product) {
    http_response_code(404);
    $pageTitle = 'Product not found';
    require __DIR__ . '/includes/header.php';
    echo '<div class="container my-5 text-center"><div class="display-4">🥲</div><h1 class="h3">Product not found</h1><p>It may have been removed.</p><a class="btn btn-success" href="' . url('shop.php') . '">Back to the shop</a></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$user = current_user();

// Customers may review a product once they have a paid order containing it.
$canReview = false;
$myReview = null;
if ($user) {
    $check = $pdo->prepare("SELECT COUNT(*) FROM order_items oi JOIN orders o ON o.id = oi.order_id
                            WHERE o.user_id = ? AND oi.product_id = ? AND o.payment_status = 'paid'");
    $check->execute([$user['id'], $product['id']]);
    $canReview = $check->fetchColumn() > 0;

    $mine = $pdo->prepare('SELECT * FROM reviews WHERE user_id = ? AND product_id = ?');
    $mine->execute([$user['id'], $product['id']]);
    $myReview = $mine->fetch() ?: null;
}

// ---------- Save a review ----------
if (is_post() && ($_POST['action'] ?? '') === 'review') {
    verify_csrf();
    $rating  = int_param($_POST['rating'] ?? 0);
    $comment = trim((string) ($_POST['comment'] ?? ''));

    if (!$user) {
        flash('warning', 'Please log in to leave a review.');
    } elseif (!$canReview) {
        flash('danger', 'You can review a product after you have bought and paid for it.');
    } elseif ($rating < 1 || $rating > 5) {
        flash('danger', 'Please choose a rating from 1 to 5 stars.');
    } elseif (mb_strlen($comment) > 1000) {
        flash('danger', 'Your review is too long (1000 characters maximum).');
    } else {
        if ($myReview) {
            $pdo->prepare('UPDATE reviews SET rating = ?, comment = ?, created_at = ? WHERE id = ?')
                ->execute([$rating, $comment, now(), $myReview['id']]);
            flash('success', 'Your review was updated.');
        } else {
            $pdo->prepare('INSERT INTO reviews (product_id, user_id, rating, comment, created_at) VALUES (?, ?, ?, ?, ?)')
                ->execute([$product['id'], $user['id'], $rating, $comment, now()]);
            flash('success', 'Thank you for your review!');
        }
    }
    redirect('product.php?slug=' . urlencode($slug) . '#reviews');
}

$reviews = $pdo->prepare('SELECT r.*, u.name FROM reviews r JOIN users u ON u.id = r.user_id WHERE r.product_id = ? ORDER BY r.created_at DESC');
$reviews->execute([$product['id']]);
$reviews = $reviews->fetchAll();

$related = $pdo->prepare(product_select_sql() . ' WHERE p.category_id = ? AND p.id <> ? AND p.is_active = 1 ORDER BY p.stock > 0 DESC, p.name LIMIT 4');
$related->execute([$product['category_id'], $product['id']]);
$related = $related->fetchAll();

$wish = wishlist_ids();
$inWish = in_array((int) $product['id'], $wish, true);
$pageTitle = $product['name'];
require __DIR__ . '/includes/header.php';
?>

<div class="container my-4">
  <nav aria-label="breadcrumb">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= url('index.php') ?>">Home</a></li>
      <li class="breadcrumb-item"><a href="<?= url('shop.php?category=' . urlencode($product['category_slug'])) ?>"><?= e($product['category_name']) ?></a></li>
      <li class="breadcrumb-item active" aria-current="page"><?= e($product['name']) ?></li>
    </ol>
  </nav>

  <div class="row g-4 g-lg-5">
    <div class="col-md-6">
      <img src="<?= e(product_image($product['image'])) ?>" alt="<?= e($product['name']) ?>" class="img-fluid rounded-4 shadow-sm w-100" width="500" height="500">
    </div>
    <div class="col-md-6">
      <a href="<?= url('shop.php?category=' . urlencode($product['category_slug'])) ?>" class="badge text-bg-light text-decoration-none mb-2"><?= e($product['category_name']) ?></a>
      <h1 class="h2"><?= e($product['name']) ?></h1>
      <div class="mb-3">
        <?php if ($product['review_count'] > 0): ?>
          <?= stars((float) $product['avg_rating']) ?>
          <a href="#reviews" class="ms-1"><?= number_format((float) $product['avg_rating'], 1) ?> (<?= (int) $product['review_count'] ?> review<?= $product['review_count'] == 1 ? '' : 's' ?>)</a>
        <?php else: ?>
          <span class="text-muted">No reviews yet</span>
        <?php endif; ?>
      </div>

      <p class="display-6 price mb-0"><?= money($product['price']) ?></p>
      <p class="text-muted">per <?= e($product['unit']) ?>
        <?php if (current_currency() !== 'MWK'): ?><br><small>Approximate. You will be charged <?= mwk($product['price']) ?>.</small><?php endif; ?>
      </p>

      <p class="lead fs-6"><?= nl2br(e($product['description'])) ?></p>

      <p>
        <?php if ($product['stock'] < 1): ?>
          <span class="badge bg-dark">Sold out</span>
        <?php elseif ($product['stock'] <= $product['low_stock_threshold']): ?>
          <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle"></i> Only <?= (int) $product['stock'] ?> left</span>
        <?php else: ?>
          <span class="badge bg-success-subtle text-success"><i class="bi bi-check-circle"></i> In stock</span>
        <?php endif; ?>
      </p>

      <?php if ($product['stock'] > 0): ?>
        <form method="post" action="<?= url('cart.php') ?>" class="add-to-cart-form d-flex gap-2 align-items-end flex-wrap mb-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
          <div>
            <label for="qty" class="form-label small mb-1">Quantity</label>
            <input type="number" id="qty" name="quantity" value="1" min="1" max="<?= (int) $product['stock'] ?>" class="form-control qty-input" required>
          </div>
          <button class="btn btn-success btn-lg"><i class="bi bi-basket"></i> Add to cart</button>
        </form>
      <?php endif; ?>

      <button class="btn btn-outline-danger wish-btn-inline <?= $inWish ? 'active' : '' ?>" data-wishlist="<?= (int) $product['id'] ?>" aria-pressed="<?= $inWish ? 'true' : 'false' ?>">
        <i class="bi <?= $inWish ? 'bi-heart-fill' : 'bi-heart' ?>"></i> <span><?= $inWish ? 'In your wishlist' : 'Add to wishlist' ?></span>
      </button>

      <ul class="list-unstyled small text-muted mt-4">
        <li><i class="bi bi-truck"></i> Delivery from <?= mwk(min(DELIVERY_FEES)) ?> · free over <?= mwk(FREE_DELIVERY_FROM) ?></li>
        <li><i class="bi bi-phone"></i> Pay with Airtel Money or TNM Mpamba</li>
      </ul>
    </div>
  </div>

  <!-- Reviews -->
  <section id="reviews" class="my-5">
    <h2 class="h4">Customer reviews</h2>
    <div class="row g-4">
      <div class="col-lg-7">
        <?php if (!$reviews): ?>
          <p class="text-muted">No reviews yet. Bought this product? Be the first to review it.</p>
        <?php endif; ?>
        <?php foreach ($reviews as $r): ?>
          <div class="border-bottom py-3">
            <div class="d-flex justify-content-between">
              <strong><?= e($r['name']) ?></strong>
              <small class="text-muted"><?= e(date('j M Y', strtotime($r['created_at']))) ?></small>
            </div>
            <?= stars((float) $r['rating']) ?>
            <?php if ($r['comment'] !== null && $r['comment'] !== ''): ?><p class="mb-0 mt-1"><?= nl2br(e($r['comment'])) ?></p><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="col-lg-5">
        <div class="card card-body">
          <?php if (!$user): ?>
            <p class="mb-0"><a href="<?= url('login.php') ?>">Log in</a> to review this product.</p>
          <?php elseif (!$canReview): ?>
            <p class="mb-0 text-muted">You can review this product after you have bought it.</p>
          <?php else: ?>
            <h3 class="h6"><?= $myReview ? 'Update your review' : 'Write a review' ?></h3>
            <form method="post">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="review">
              <fieldset class="star-input mb-2">
                <legend class="form-label small">Your rating</legend>
                <?php for ($i = 5; $i >= 1; $i--): ?>
                  <input type="radio" name="rating" id="star<?= $i ?>" value="<?= $i ?>" <?= ($myReview['rating'] ?? 0) == $i ? 'checked' : '' ?> required>
                  <label for="star<?= $i ?>" title="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>"><i class="bi bi-star-fill"></i></label>
                <?php endfor; ?>
              </fieldset>
              <label for="comment" class="form-label small">Comment (optional)</label>
              <textarea id="comment" name="comment" class="form-control mb-2" rows="3" maxlength="1000"><?= e($myReview['comment'] ?? '') ?></textarea>
              <button class="btn btn-success">Submit review</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </section>

  <?php if ($related): ?>
    <section class="my-5">
      <h2 class="h4 mb-3">You may also like</h2>
      <div class="row g-3">
        <?php foreach ($related as $p): ?>
          <div class="col-6 col-md-3"><?php include __DIR__ . '/includes/product_card.php'; ?></div>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
