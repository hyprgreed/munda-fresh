<?php
/** Admin layout header. Pages must call require_admin() before including this. */
$adminPage = basename($_SERVER['SCRIPT_NAME']);
$lowCount = (int) $pdo->query('SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock <= low_stock_threshold')->fetchColumn();
$pendingCount = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('paid','processing')")->fetchColumn();
$nav = [
    'index.php'      => ['bi-speedometer2', 'Dashboard', null],
    'orders.php'     => ['bi-receipt', 'Orders', $pendingCount],
    'products.php'   => ['bi-basket', 'Products', $lowCount],
    'categories.php' => ['bi-tags', 'Categories', null],
    'customers.php'  => ['bi-people', 'Customers', null],
    'reports.php'    => ['bi-graph-up', 'Sales report', null],
    'coupons.php'    => ['bi-ticket-perforated', 'Coupons', null],
    'outbox.php'     => ['bi-envelope', 'Email outbox', null],
];
$activeMap = ['product_form.php' => 'products.php', 'order.php' => 'orders.php'];
$active = $activeMap[$adminPage] ?? $adminPage;
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
  <meta name="base-url" content="<?= e(BASE_URL) ?>">
  <title><?= e(($pageTitle ?? 'Admin') . ' – ' . APP_NAME . ' Admin') ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/css/admin.css') ?>">
</head>

<body class="admin">
  <nav class="navbar navbar-dark admin-topbar sticky-top px-3">
    <button class="btn btn-outline-light d-lg-none me-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-label="Open menu"><i class="bi bi-list"></i></button>
    <a class="navbar-brand fw-bold me-auto" href="<?= url('admin/index.php') ?>">🧺 <?= e(APP_NAME) ?> <span class="badge bg-warning text-dark">Admin</span></a>
    <a class="btn btn-sm btn-outline-light me-2 d-none d-sm-inline-block" href="<?= url('index.php') ?>" target="_blank"><i class="bi bi-shop"></i> View shop</a>
    <form method="post" action="<?= url('logout.php') ?>" class="mb-0"><?= csrf_field() ?>
      <button class="btn btn-sm btn-light"><i class="bi bi-box-arrow-right"></i> Log out</button>
    </form>
  </nav>

  <div class="d-flex">
    <aside class="offcanvas-lg offcanvas-start admin-sidebar" tabindex="-1" id="adminSidebar" aria-label="Admin menu">
      <div class="offcanvas-header d-lg-none">
        <h5 class="offcanvas-title">Menu</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#adminSidebar" aria-label="Close"></button>
      </div>
      <div class="offcanvas-body flex-column p-0 w-100">
        <p class="small text-white-50 px-3 pt-3 mb-1">Signed in as <?= e(current_user()['name']) ?></p>
        <ul class="nav flex-column w-100">
          <?php foreach ($nav as $file => [$icon, $label, $badge]): ?>
            <li class="nav-item">
              <a class="nav-link <?= $active === $file ? 'active' : '' ?>" href="<?= url('admin/' . $file) ?>" <?= $active === $file ? 'aria-current="page"' : '' ?>>
                <i class="bi <?= $icon ?>"></i> <?= e($label) ?>
                <?php if ($badge): ?><span class="badge rounded-pill <?= $file === 'products.php' ? 'bg-warning text-dark' : 'bg-info text-dark' ?> ms-auto"><?= $badge ?></span><?php endif; ?>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </div>
    </aside>

    <main class="admin-main flex-grow-1 p-3 p-md-4">
      <?php foreach (get_flashes() as $f): ?>
        <div class="alert alert-<?= e($f['type']) ?> alert-dismissible fade show" role="alert">
          <?= e($f['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endforeach; ?>
