<?php
/** Shared page header for the customer side. Set $pageTitle before including. */
$pageTitle = isset($pageTitle) ? $pageTitle . ' – ' . APP_NAME : APP_NAME . ' – ' . APP_TAGLINE;
$navCategories = $pdo->query('SELECT name, slug FROM categories ORDER BY name')->fetchAll();
$user = current_user();
$currentPage = basename($_SERVER['SCRIPT_NAME']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="base-url" content="<?= e(BASE_URL) ?>">
  <title><?= e($pageTitle) ?></title>
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🧺</text></svg>">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
</head>

<body class="d-flex flex-column min-vh-100">
  <a class="visually-hidden-focusable p-2" href="#main">Skip to content</a>

  <div class="topbar small py-1">
    <div class="container d-flex justify-content-between align-items-center">
      <span><i class="bi bi-truck"></i> Free delivery on orders over <?= mwk(FREE_DELIVERY_FROM) ?></span>
      <form method="post" action="<?= url('set_currency.php') ?>" class="d-flex align-items-center gap-1">
        <?= csrf_field() ?>
        <label for="currency" class="mb-0"><i class="bi bi-currency-exchange"></i><span class="visually-hidden">Currency</span></label>
        <select name="currency" id="currency" class="form-select form-select-sm currency-select" onchange="this.form.submit()">
          <?php foreach (currencies() as $code => $c): ?>
            <option value="<?= e($code) ?>" <?= $code === current_currency() ? 'selected' : '' ?>><?= e($code) ?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-sm btn-light">Go</button></noscript>
      </form>
    </div>
  </div>

  <nav class="navbar navbar-expand-lg navbar-light bg-white shadow-sm sticky-top">
    <div class="container">
      <a class="navbar-brand fw-bold text-success" href="<?= url('index.php') ?>">🧺 <?= e(APP_NAME) ?></a>

      <div class="d-flex align-items-center gap-2 order-lg-3">
        <a href="<?= url('cart.php') ?>" class="btn btn-outline-success position-relative" aria-label="Shopping cart">
          <i class="bi bi-basket"></i>
          <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" id="cart-count"><?= cart_count() ?></span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-controls="mainNav" aria-expanded="false" aria-label="Toggle navigation">
          <span class="navbar-toggler-icon"></span>
        </button>
      </div>

      <div class="collapse navbar-collapse" id="mainNav">
        <ul class="navbar-nav me-auto">
          <li class="nav-item"><a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="<?= url('index.php') ?>">Home</a></li>
          <li class="nav-item"><a class="nav-link <?= $currentPage === 'shop.php' ? 'active' : '' ?>" href="<?= url('shop.php') ?>">Shop</a></li>
          <li class="nav-item dropdown">
            <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">Categories</a>
            <ul class="dropdown-menu">
              <?php foreach ($navCategories as $c): ?>
                <li><a class="dropdown-item" href="<?= url('shop.php?category=' . urlencode($c['slug'])) ?>"><?= e($c['name']) ?></a></li>
              <?php endforeach; ?>
            </ul>
          </li>
        </ul>

        <form class="nav-search my-2 my-lg-0 me-lg-3 position-relative" action="<?= url('shop.php') ?>" method="get" role="search" autocomplete="off">
          <div class="input-group">
            <input class="form-control" type="search" name="q" id="live-search" placeholder="Search tomatoes, honey..." aria-label="Search products" value="<?= e($_GET['q'] ?? '') ?>">
            <button class="btn btn-success" type="submit" aria-label="Search"><i class="bi bi-search"></i></button>
          </div>
          <div class="list-group live-results shadow" id="live-results"></div>
        </form>

        <ul class="navbar-nav">
          <?php if ($user): ?>
            <li class="nav-item dropdown">
              <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-circle"></i> <?= e(explode(' ', $user['name'])[0]) ?>
              </a>
              <ul class="dropdown-menu dropdown-menu-end">
                <?php if ($user['role'] === 'admin'): ?>
                  <li><a class="dropdown-item" href="<?= url('admin/index.php') ?>"><i class="bi bi-speedometer2"></i> Admin panel</a></li>
                <?php endif; ?>
                <li><a class="dropdown-item" href="<?= url('orders.php') ?>"><i class="bi bi-receipt"></i> My orders</a></li>
                <li><a class="dropdown-item" href="<?= url('wishlist.php') ?>"><i class="bi bi-heart"></i> Wishlist</a></li>
                <li><a class="dropdown-item" href="<?= url('account.php') ?>"><i class="bi bi-person"></i> My account</a></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                  <form method="post" action="<?= url('logout.php') ?>"><?= csrf_field() ?>
                    <button class="dropdown-item"><i class="bi bi-box-arrow-right"></i> Log out</button>
                  </form>
                </li>
              </ul>
            </li>
          <?php else: ?>
            <li class="nav-item"><a class="nav-link" href="<?= url('login.php') ?>">Log in</a></li>
            <li class="nav-item"><a class="btn btn-success ms-lg-2" href="<?= url('register.php') ?>">Sign up</a></li>
          <?php endif; ?>
        </ul>
      </div>
    </div>
  </nav>

  <main id="main" class="flex-grow-1">
    <div class="container mt-3" id="flash-area">
      <?php foreach (get_flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
          <?= e($f['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endforeach; ?>
    </div>
