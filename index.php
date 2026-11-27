<?php
require_once __DIR__ . '/includes/bootstrap.php';

// Popular products = most units sold in paid orders
$featured = $pdo->query(
    product_select_sql() . "
     LEFT JOIN (SELECT oi.product_id, SUM(oi.quantity) AS sold
                FROM order_items oi JOIN orders o ON o.id = oi.order_id
                WHERE o.payment_status = 'paid' GROUP BY oi.product_id) s ON s.product_id = p.id
     WHERE p.is_active = 1 AND p.stock > 0
     ORDER BY COALESCE(s.sold, 0) DESC, p.name
     LIMIT 8"
)->fetchAll();

$categories = $pdo->query(
    'SELECT c.*, COUNT(p.id) AS product_count,
            (SELECT p2.image FROM products p2 WHERE p2.category_id = c.id AND p2.is_active = 1 ORDER BY p2.id LIMIT 1) AS image
     FROM categories c LEFT JOIN products p ON p.category_id = c.id AND p.is_active = 1
     GROUP BY c.id, c.name, c.slug, c.description ORDER BY c.name'
)->fetchAll();

$wish = wishlist_ids();
require __DIR__ . '/includes/header.php';
?>

<section class="hero">
  <div class="container py-5">
    <div class="row align-items-center g-4">
      <div class="col-lg-7">
        <span class="badge bg-warning text-dark mb-3">Fresh from Malawian farms</span>
        <h1 class="display-5 fw-bold">From the <span class="text-warning">munda</span> to your kitchen.</h1>
        <p class="lead">Vegetables, fruit, grains, honey and eggs bought straight from smallholder farmers and delivered within 24 hours in Lilongwe, Blantyre, Zomba and Mzuzu.</p>
        <div class="d-flex flex-wrap gap-2">
          <a href="<?= url('shop.php') ?>" class="btn btn-warning btn-lg fw-semibold">Shop now</a>
          <a href="#how" class="btn btn-outline-light btn-lg">How it works</a>
        </div>
        <p class="mt-3 mb-0 small"><i class="bi bi-tag"></i> New customer? Use code <strong>WELCOME10</strong> for 10% off your first order over MK 10,000.</p>
      </div>
      <div class="col-lg-5 d-none d-lg-block text-center hero-basket" aria-hidden="true">🧺🥬🍅<br>🥭🌽🍯</div>
    </div>
  </div>
</section>

<section class="container my-5">
  <div class="d-flex justify-content-between align-items-end mb-3">
    <h2 class="h3 mb-0">Shop by category</h2>
    <a href="<?= url('shop.php') ?>">View all <i class="bi bi-arrow-right"></i></a>
  </div>
  <div class="row g-3">
    <?php foreach ($categories as $c): ?>
      <div class="col-6 col-md-4 col-lg-2">
        <a href="<?= url('shop.php?category=' . urlencode($c['slug'])) ?>" class="category-tile card h-100 text-center text-decoration-none">
          <img src="<?= e(product_image($c['image'])) ?>" alt="" loading="lazy" width="500" height="500" class="card-img-top">
          <div class="card-body p-2">
            <div class="fw-semibold text-dark"><?= e($c['name']) ?></div>
            <small class="text-muted"><?= (int) $c['product_count'] ?> products</small>
          </div>
        </a>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<section class="container my-5">
  <div class="d-flex justify-content-between align-items-end mb-3">
    <h2 class="h3 mb-0">Popular this week</h2>
    <a href="<?= url('shop.php?sort=popular') ?>">See more <i class="bi bi-arrow-right"></i></a>
  </div>
  <div class="row g-3">
    <?php foreach ($featured as $p): ?>
      <div class="col-6 col-md-4 col-lg-3"><?php include __DIR__ . '/includes/product_card.php'; ?></div>
    <?php endforeach; ?>
  </div>
</section>

<section id="how" class="bg-light py-5">
  <div class="container">
    <h2 class="h3 text-center mb-4">How it works</h2>
    <div class="row g-4 text-center">
      <div class="col-md-4">
        <div class="how-icon"><i class="bi bi-search"></i></div>
        <h3 class="h5">1. Choose your produce</h3>
        <p class="text-muted">Browse by category or search for what you need. Prices are per unit shown.</p>
      </div>
      <div class="col-md-4">
        <div class="how-icon"><i class="bi bi-phone"></i></div>
        <h3 class="h5">2. Pay with mobile money</h3>
        <p class="text-muted">Check out and pay with Airtel Money or TNM Mpamba. (Payments are simulated on this demo site.)</p>
      </div>
      <div class="col-md-4">
        <div class="how-icon"><i class="bi bi-truck"></i></div>
        <h3 class="h5">3. We deliver</h3>
        <p class="text-muted">Track your order from packing to your door. Delivery is free over <?= mwk(FREE_DELIVERY_FROM) ?>.</p>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
