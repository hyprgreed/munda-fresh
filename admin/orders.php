<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$status = $_GET['status'] ?? '';
$q = trim((string) ($_GET['q'] ?? ''));
$from = $_GET['from'] ?? '';
$to = $_GET['to'] ?? '';

$where = ['1 = 1'];
$params = [];
if (isset(ORDER_STATUSES[$status])) { $where[] = 'o.status = ?'; $params[] = $status; }
if ($q !== '') { $where[] = '(o.order_number LIKE ? OR u.name LIKE ? OR u.email LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) { $where[] = 'o.created_at >= ?'; $params[] = $from . ' 00:00:00'; }
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))   { $where[] = 'o.created_at <= ?'; $params[] = $to . ' 23:59:59'; }

$stmt = $pdo->prepare('SELECT o.*, u.name AS customer, u.email FROM orders o JOIN users u ON u.id = o.user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY o.created_at DESC, o.id DESC');
$stmt->execute($params);
$orders = $stmt->fetchAll();

$counts = [];
foreach ($pdo->query('SELECT status, COUNT(*) AS n FROM orders GROUP BY status') as $row) $counts[$row['status']] = $row['n'];

$pageTitle = 'Orders';
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3 mb-3">Orders</h1>

<ul class="nav nav-pills mb-3 flex-nowrap overflow-auto">
  <li class="nav-item"><a class="nav-link <?= $status === '' ? 'active' : '' ?>" href="<?= url('admin/orders.php') ?>">All <span class="badge text-bg-light"><?= array_sum($counts) ?></span></a></li>
  <?php foreach (ORDER_STATUSES as $key => $label): ?>
    <li class="nav-item"><a class="nav-link text-nowrap <?= $status === $key ? 'active' : '' ?>" href="<?= url('admin/orders.php?status=' . $key) ?>"><?= e($label) ?> <span class="badge text-bg-light"><?= (int) ($counts[$key] ?? 0) ?></span></a></li>
  <?php endforeach; ?>
</ul>

<form class="row g-2 mb-3" method="get">
  <input type="hidden" name="status" value="<?= e($status) ?>">
  <div class="col-md-5"><input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Order number, customer name or email" aria-label="Search orders"></div>
  <div class="col-6 col-md-3"><input type="date" name="from" value="<?= e($from) ?>" class="form-control" aria-label="From date"></div>
  <div class="col-6 col-md-3"><input type="date" name="to" value="<?= e($to) ?>" class="form-control" aria-label="To date"></div>
  <div class="col-md-1"><button class="btn btn-outline-success w-100"><i class="bi bi-search"></i></button></div>
</form>

<div class="table-responsive">
  <table class="table align-middle">
    <thead class="table-light"><tr><th>Order</th><th>Customer</th><th>Date</th><th>City</th><th class="text-end">Total</th><th>Payment</th><th>Status</th><th></th></tr></thead>
    <tbody>
      <?php if (!$orders): ?><tr><td colspan="8" class="text-center text-muted py-4">No orders found.</td></tr><?php endif; ?>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td class="fw-semibold"><?= e($o['order_number']) ?></td>
          <td><?= e($o['customer']) ?><div class="small text-muted"><?= e($o['email']) ?></div></td>
          <td class="small"><?= e(date('j M Y, H:i', strtotime($o['created_at']))) ?></td>
          <td><?= e($o['delivery_city']) ?></td>
          <td class="text-end"><?= mwk($o['total']) ?></td>
          <td class="small"><?= e(PAYMENT_METHODS[$o['payment_method']] ?? '') ?><br>
            <span class="badge <?= $o['payment_status'] === 'paid' ? 'text-bg-success' : ($o['payment_status'] === 'failed' ? 'text-bg-danger' : 'text-bg-light') ?>"><?= e(ucfirst($o['payment_status'])) ?></span></td>
          <td><?= status_badge($o['status']) ?></td>
          <td><a href="<?= url('admin/order.php?order=' . urlencode($o['order_number'])) ?>" class="btn btn-sm btn-outline-primary">Manage</a></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
