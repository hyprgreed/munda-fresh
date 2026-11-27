<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$q = trim((string) ($_GET['q'] ?? ''));
$params = [];
$search = '';
if ($q !== '') {
    $search = ' AND (u.name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
    $params = ["%$q%", "%$q%", "%$q%"];
}

// Orders and spend per customer (spend counts paid, non-cancelled orders only)
$stmt = $pdo->prepare("SELECT u.id, u.name, u.email, u.phone, u.created_at,
                              COUNT(o.id) AS order_count,
                              COALESCE(SUM(CASE WHEN o.payment_status = 'paid' AND o.status <> 'cancelled' THEN o.total ELSE 0 END), 0) AS total_spent,
                              MAX(o.created_at) AS last_order
                       FROM users u LEFT JOIN orders o ON o.user_id = u.id
                       WHERE u.role = 'customer' $search
                       GROUP BY u.id, u.name, u.email, u.phone, u.created_at
                       ORDER BY u.created_at DESC");
$stmt->execute($params);
$customers = $stmt->fetchAll();

$pageTitle = 'Customers';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Customers <small class="text-muted fs-6">(<?= count($customers) ?>)</small></h1>
  <form method="get" class="d-flex gap-2">
    <input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Name, email or phone" aria-label="Search customers">
    <button class="btn btn-outline-success"><i class="bi bi-search"></i></button>
  </form>
</div>

<div class="table-responsive">
  <table class="table align-middle">
    <thead class="table-light"><tr><th>Name</th><th>Email</th><th>Phone</th><th>Registered</th><th class="text-center">Orders</th><th class="text-end">Total spent</th><th>Last order</th></tr></thead>
    <tbody>
      <?php if (!$customers): ?><tr><td colspan="7" class="text-center text-muted py-4">No customers found.</td></tr><?php endif; ?>
      <?php foreach ($customers as $c): ?>
        <tr>
          <td class="fw-semibold"><?= e($c['name']) ?></td>
          <td><a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a></td>
          <td><?= e($c['phone']) ?></td>
          <td class="small"><?= e(date('j M Y', strtotime($c['created_at']))) ?></td>
          <td class="text-center">
            <?php if ($c['order_count'] > 0): ?><a href="<?= url('admin/orders.php?q=' . urlencode($c['email'])) ?>"><?= (int) $c['order_count'] ?></a><?php else: ?>0<?php endif; ?>
          </td>
          <td class="text-end"><?= mwk($c['total_spent']) ?></td>
          <td class="small"><?= $c['last_order'] ? e(date('j M Y', strtotime($c['last_order']))) : '<span class="text-muted">–</span>' ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
