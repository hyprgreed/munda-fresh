<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

// ---------- Date range (default: last 30 days) ----------
$validDate = fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
$to   = $validDate($_GET['to'] ?? null) ? $_GET['to'] : date('Y-m-d');
$from = $validDate($_GET['from'] ?? null) ? $_GET['from'] : date('Y-m-d', strtotime($to . ' -29 days'));
if ($from > $to) [$from, $to] = [$to, $from];
$range = [$from . ' 00:00:00', $to . ' 23:59:59'];

// Only paid orders that were not cancelled count as sales
$paid = "o.payment_status = 'paid' AND o.status <> 'cancelled' AND o.created_at BETWEEN ? AND ?";

$stmt = $pdo->prepare("SELECT DATE(o.created_at) AS day, COUNT(*) AS orders, SUM(o.total) AS revenue, SUM(o.discount) AS discounts
                       FROM orders o WHERE $paid GROUP BY DATE(o.created_at) ORDER BY day");
$stmt->execute($range);
$byDay = [];
foreach ($stmt->fetchAll() as $row) $byDay[$row['day']] = $row;

// Fill in days with no sales so the chart has no gaps
$days = [];
for ($d = strtotime($from); $d <= strtotime($to); $d = strtotime('+1 day', $d)) {
    $key = date('Y-m-d', $d);
    $days[$key] = $byDay[$key] ?? ['day' => $key, 'orders' => 0, 'revenue' => 0, 'discounts' => 0];
}

$totalOrders  = array_sum(array_column($days, 'orders'));
$totalRevenue = array_sum(array_column($days, 'revenue'));
$totalDiscounts = array_sum(array_column($days, 'discounts'));
$average = $totalOrders ? $totalRevenue / $totalOrders : 0;
$maxRevenue = max(array_column($days, 'revenue') ?: [0]) ?: 1;

$stmt = $pdo->prepare("SELECT oi.product_name, SUM(oi.quantity) AS qty, SUM(oi.line_total) AS revenue
                       FROM order_items oi JOIN orders o ON o.id = oi.order_id
                       WHERE $paid GROUP BY oi.product_name ORDER BY revenue DESC LIMIT 10");
$stmt->execute($range);
$topProducts = $stmt->fetchAll();

$stmt = $pdo->prepare("SELECT o.payment_method, COUNT(*) AS orders, SUM(o.total) AS revenue FROM orders o WHERE $paid GROUP BY o.payment_method");
$stmt->execute($range);
$byMethod = $stmt->fetchAll();

// ---------- CSV download ----------
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="sales_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Orders', 'Revenue (MWK)', 'Discounts (MWK)']);
    foreach ($days as $d) fputcsv($out, [$d['day'], $d['orders'], number_format((float) $d['revenue'], 2, '.', ''), number_format((float) $d['discounts'], 2, '.', '')]);
    fputcsv($out, ['TOTAL', $totalOrders, number_format($totalRevenue, 2, '.', ''), number_format($totalDiscounts, 2, '.', '')]);
    fclose($out);
    exit;
}

$pageTitle = 'Sales report';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
  <h1 class="h3 mb-0">Sales report</h1>
  <form method="get" class="d-flex flex-wrap gap-2 align-items-end">
    <div><label for="from" class="form-label small mb-0">From</label><input type="date" id="from" name="from" value="<?= e($from) ?>" class="form-control form-control-sm"></div>
    <div><label for="to" class="form-label small mb-0">To</label><input type="date" id="to" name="to" value="<?= e($to) ?>" class="form-control form-control-sm"></div>
    <button class="btn btn-sm btn-success">Show</button>
    <a class="btn btn-sm btn-outline-secondary" href="<?= url('admin/reports.php?' . http_build_query(['from' => $from, 'to' => $to, 'export' => 'csv'])) ?>"><i class="bi bi-download"></i> CSV</a>
  </form>
</div>

<div class="row g-3 mb-4">
  <?php foreach ([['Total revenue', mwk($totalRevenue)], ['Paid orders', $totalOrders], ['Average order', mwk($average)], ['Discounts given', mwk($totalDiscounts)]] as [$label, $value]): ?>
    <div class="col-6 col-xl-3"><div class="card stat-card card-body"><div class="small text-muted"><?= e($label) ?></div><div class="fs-4 fw-bold"><?= e($value) ?></div></div></div>
  <?php endforeach; ?>
</div>

<div class="card card-body mb-4">
  <h2 class="h5">Revenue by day <small class="text-muted fs-6"><?= e(date('j M Y', strtotime($from))) ?> – <?= e(date('j M Y', strtotime($to))) ?></small></h2>
  <div class="bar-chart" role="img" aria-label="Bar chart of daily revenue">
    <?php foreach ($days as $d): ?>
      <div class="bar" style="height: <?= round((float) $d['revenue'] / $maxRevenue * 100, 1) ?>%" title="<?= e(date('j M', strtotime($d['day'])) . ': ' . mwk($d['revenue']) . ' (' . $d['orders'] . ' orders)') ?>"></div>
    <?php endforeach; ?>
  </div>
  <div class="bar-labels">
    <?php $i = 0; foreach ($days as $d): ?><span><?= ($i++ % max(1, (int) ceil(count($days) / 10)) === 0) ? e(date('j/n', strtotime($d['day']))) : '' ?></span><?php endforeach; ?>
  </div>
</div>

<div class="row g-4">
  <div class="col-lg-6">
    <div class="card card-body">
      <h2 class="h5">Daily totals</h2>
      <div class="table-responsive" style="max-height: 420px">
        <table class="table table-sm mb-0">
          <thead class="sticky-top bg-white"><tr><th>Date</th><th class="text-center">Orders</th><th class="text-end">Revenue</th></tr></thead>
          <tbody>
            <?php foreach (array_reverse($days) as $d): if (!$d['orders']) continue; ?>
              <tr><td><?= e(date('D j M Y', strtotime($d['day']))) ?></td><td class="text-center"><?= (int) $d['orders'] ?></td><td class="text-end"><?= mwk($d['revenue']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$totalOrders): ?><tr><td colspan="3" class="text-muted text-center">No sales in this period.</td></tr><?php endif; ?>
          </tbody>
          <tfoot><tr class="fw-bold"><td>Total</td><td class="text-center"><?= $totalOrders ?></td><td class="text-end"><?= mwk($totalRevenue) ?></td></tr></tfoot>
        </table>
      </div>
    </div>
  </div>
  <div class="col-lg-6">
    <div class="card card-body mb-4">
      <h2 class="h5">Top products</h2>
      <table class="table table-sm mb-0">
        <thead><tr><th>Product</th><th class="text-center">Units</th><th class="text-end">Revenue</th></tr></thead>
        <tbody>
          <?php foreach ($topProducts as $p): ?><tr><td><?= e($p['product_name']) ?></td><td class="text-center"><?= (int) $p['qty'] ?></td><td class="text-end"><?= mwk($p['revenue']) ?></td></tr><?php endforeach; ?>
          <?php if (!$topProducts): ?><tr><td colspan="3" class="text-muted text-center">No sales in this period.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <div class="card card-body">
      <h2 class="h5">By payment method</h2>
      <table class="table table-sm mb-0">
        <tbody>
          <?php foreach ($byMethod as $m): ?><tr><td><?= e(PAYMENT_METHODS[$m['payment_method']] ?? $m['payment_method']) ?></td><td class="text-center"><?= (int) $m['orders'] ?> orders</td><td class="text-end"><?= mwk($m['revenue']) ?></td></tr><?php endforeach; ?>
          <?php if (!$byMethod): ?><tr><td class="text-muted text-center">No sales in this period.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
