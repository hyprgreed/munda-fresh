<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$today = date('Y-m-d');
$monthStart = date('Y-m-01');

// Revenue counts only paid, non-cancelled orders
$paid = "payment_status = 'paid' AND status <> 'cancelled'";

$stmt = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(total), 0) AS revenue FROM orders WHERE $paid AND created_at >= ?");
$stmt->execute([$today . ' 00:00:00']);
$todayStats = $stmt->fetch();
$stmt->execute([$monthStart . ' 00:00:00']);
$monthStats = $stmt->fetch();

$toFulfil  = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('paid','processing','out_for_delivery')")->fetchColumn();
$customers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'customer'")->fetchColumn();

$lowStock = $pdo->query('SELECT id, name, stock, low_stock_threshold, unit FROM products WHERE is_active = 1 AND stock <= low_stock_threshold ORDER BY stock, name')->fetchAll();
$recent = $pdo->query('SELECT o.order_number, o.total, o.status, o.created_at, u.name FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.created_at DESC, o.id DESC LIMIT 8')->fetchAll();

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3 mb-4">Dashboard</h1>

<div class="row g-3 mb-4">
  <?php
  $cards = [
      ['Revenue today', mwk($todayStats['revenue']), $todayStats['n'] . ' paid orders', 'bi-cash-coin', 'bg-success-subtle text-success'],
      ['Revenue this month', mwk($monthStats['revenue']), $monthStats['n'] . ' paid orders', 'bi-calendar3', 'bg-primary-subtle text-primary'],
      ['Orders to fulfil', $toFulfil, 'paid, packing or on the way', 'bi-box-seam', 'bg-warning-subtle text-warning-emphasis'],
      ['Customers', $customers, 'registered accounts', 'bi-people', 'bg-info-subtle text-info-emphasis'],
  ];
  foreach ($cards as [$label, $value, $sub, $icon, $colour]): ?>
    <div class="col-sm-6 col-xl-3">
      <div class="card stat-card card-body h-100">
        <div class="d-flex justify-content-between">
          <div>
            <div class="text-muted small"><?= e($label) ?></div>
            <div class="fs-4 fw-bold"><?= e($value) ?></div>
            <div class="small text-muted"><?= e($sub) ?></div>
          </div>
          <div class="stat-icon <?= $colour ?>"><i class="bi <?= $icon ?>"></i></div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-4">
  <div class="col-xl-7">
    <div class="card card-body">
      <div class="d-flex justify-content-between align-items-center mb-2">
        <h2 class="h5 mb-0">Recent orders</h2>
        <a href="<?= url('admin/orders.php') ?>" class="small">View all</a>
      </div>
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead><tr><th>Order</th><th>Customer</th><th>Date</th><th class="text-end">Total</th><th>Status</th></tr></thead>
          <tbody>
            <?php foreach ($recent as $o): ?>
              <tr>
                <td><a href="<?= url('admin/order.php?order=' . urlencode($o['order_number'])) ?>"><?= e($o['order_number']) ?></a></td>
                <td><?= e($o['name']) ?></td>
                <td class="small"><?= e(date('j M, H:i', strtotime($o['created_at']))) ?></td>
                <td class="text-end"><?= mwk($o['total']) ?></td>
                <td><?= status_badge($o['status']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <div class="col-xl-5">
    <div class="card card-body border-warning">
      <h2 class="h5"><i class="bi bi-exclamation-triangle text-warning"></i> Stock alerts</h2>
      <?php if (!$lowStock): ?>
        <p class="text-muted mb-0">All products are well stocked.</p>
      <?php else: ?>
        <ul class="list-group list-group-flush">
          <?php foreach ($lowStock as $p): ?>
            <li class="list-group-item d-flex justify-content-between align-items-center px-0">
              <span><?= e($p['name']) ?> <small class="text-muted">(alert at <?= (int) $p['low_stock_threshold'] ?>)</small></span>
              <span>
                <span class="badge <?= $p['stock'] == 0 ? 'bg-danger' : 'bg-warning text-dark' ?>"><?= (int) $p['stock'] ?> left</span>
                <a href="<?= url('admin/product_form.php?id=' . (int) $p['id']) ?>" class="btn btn-sm btn-outline-success ms-1">Restock</a>
              </span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
