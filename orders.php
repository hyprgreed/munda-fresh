<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$stmt = $pdo->prepare('SELECT o.*, (SELECT SUM(quantity) FROM order_items WHERE order_id = o.id) AS item_count
                       FROM orders o WHERE o.user_id = ? ORDER BY o.created_at DESC, o.id DESC');
$stmt->execute([current_user()['id']]);
$orders = $stmt->fetchAll();

$pageTitle = 'My orders';
require __DIR__ . '/includes/header.php';
?>

<div class="container my-4">
  <h1 class="h3 mb-4">My orders</h1>

  <?php if (!$orders): ?>
    <div class="text-center py-5 border rounded bg-light">
      <div class="display-4">📦</div>
      <h2 class="h5">You have not placed any orders yet</h2>
      <a href="<?= url('shop.php') ?>" class="btn btn-success mt-2">Start shopping</a>
    </div>
  <?php else: ?>
    <div class="table-responsive">
      <table class="table align-middle bg-white">
        <thead class="table-light">
          <tr><th>Order</th><th>Date</th><th>Items</th><th>Total</th><th>Status</th><th></th></tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o): ?>
            <tr>
              <td class="fw-semibold"><?= e($o['order_number']) ?></td>
              <td><?= e(date('j M Y, H:i', strtotime($o['created_at']))) ?></td>
              <td><?= (int) $o['item_count'] ?></td>
              <td><?= mwk($o['total']) ?></td>
              <td>
                <?= status_badge($o['status']) ?>
                <?php if ($o['payment_status'] === 'failed' && $o['status'] === 'pending'): ?><span class="badge text-bg-danger">Payment failed</span><?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <?php if ($o['status'] === 'pending'): ?>
                  <a href="<?= url('payment.php?order=' . urlencode($o['order_number'])) ?>" class="btn btn-sm btn-success">Pay now</a>
                <?php endif; ?>
                <a href="<?= url('order.php?order=' . urlencode($o['order_number'])) ?>" class="btn btn-sm btn-outline-secondary">View</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
