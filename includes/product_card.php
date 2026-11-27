<?php
/** One product card. Expects $p (product row with avg_rating, review_count) and $wish (wishlist ids). */
$inWish = in_array((int) $p['id'], $wish ?? [], true);
$lowStock = $p['stock'] > 0 && $p['stock'] <= $p['low_stock_threshold'];
?>
<div class="card product-card h-100">
  <a href="<?= url('product.php?slug=' . urlencode($p['slug'])) ?>" class="ratio ratio-1x1 product-img-wrap">
    <img src="<?= e(product_image($p['image'])) ?>" alt="<?= e($p['name']) ?>" loading="lazy" width="500" height="500" class="card-img-top">
  </a>
  <?php if ($p['stock'] < 1): ?>
    <span class="badge bg-dark stock-badge">Sold out</span>
  <?php elseif ($lowStock): ?>
    <span class="badge bg-warning text-dark stock-badge">Only <?= (int) $p['stock'] ?> left</span>
  <?php endif; ?>
  <button class="btn wish-btn <?= $inWish ? 'active' : '' ?>" data-wishlist="<?= (int) $p['id'] ?>" aria-label="<?= $inWish ? 'Remove from' : 'Add to' ?> wishlist" aria-pressed="<?= $inWish ? 'true' : 'false' ?>">
    <i class="bi <?= $inWish ? 'bi-heart-fill' : 'bi-heart' ?>"></i>
  </button>
  <div class="card-body d-flex flex-column">
    <small class="text-muted"><?= e($p['category_name']) ?></small>
    <h3 class="h6 card-title mb-1"><a href="<?= url('product.php?slug=' . urlencode($p['slug'])) ?>" class="stretched-link-off text-reset text-decoration-none"><?= e($p['name']) ?></a></h3>
    <div class="small mb-2">
      <?php if ($p['review_count'] > 0): ?>
        <?= stars((float) $p['avg_rating']) ?> <span class="text-muted">(<?= (int) $p['review_count'] ?>)</span>
      <?php else: ?>
        <span class="text-muted">No reviews yet</span>
      <?php endif; ?>
    </div>
    <div class="mt-auto d-flex justify-content-between align-items-center">
      <div>
        <span class="price"><?= money($p['price']) ?></span>
        <small class="text-muted d-block">per <?= e($p['unit']) ?></small>
      </div>
      <?php if ($p['stock'] > 0): ?>
        <form method="post" action="<?= url('cart.php') ?>" class="add-to-cart-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
          <input type="hidden" name="quantity" value="1">
          <button class="btn btn-success btn-sm" aria-label="Add <?= e($p['name']) ?> to cart"><i class="bi bi-basket"></i> Add</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</div>
