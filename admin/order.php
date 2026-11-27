<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$stmt = $pdo->prepare('SELECT o.*, u.name AS customer, u.email, u.phone AS customer_phone FROM orders o JOIN users u ON u.id = o.user_id WHERE o.order_number = ?');
$stmt->execute([(string) ($_GET['order'] ?? '')]);
$order = $stmt->fetch();
if (!$order) {
    flash('danger', 'Order not found.');
    redirect('admin/orders.php');
}

// ---------- Update the status ----------
if (is_post()) {
    verify_csrf();
    $new  = (string) ($_POST['status'] ?? '');
    $note = trim((string) ($_POST['note'] ?? ''));
    $allowed = ORDER_NEXT_STATUSES[$order['status']] ?? [];

    if (!in_array($new, $allowed, true)) {
        flash('danger', 'An order that is "' . status_label($order['status']) . '" cannot be changed to "' . status_label($new) . '".');
    } elseif (mb_strlen($note) > 255) {
        flash('danger', 'The note can be at most 255 characters.');
    } else {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE orders SET status = ?, updated_at = ? WHERE id = ?')->execute([$new, now(), $order['id']]);
        if ($new === 'cancelled') {
            restore_stock((int) $order['id']);
        }
        $defaultNotes = [
            'processing' => 'Your order is being packed',
            'out_for_delivery' => 'Your order is on the way',
            'delivered' => 'Delivered',
            'cancelled' => 'Order cancelled by the shop',
        ];
        add_status_history((int) $order['id'], $new, $note ?: $defaultNotes[$new], (int) current_user()['id']);
        $pdo->commit();

        $extra = ($new === 'cancelled' && $order['payment_status'] === 'paid') ? '<p>Your payment of ' . mwk($order['total']) . ' will be refunded to ' . e($order['payment_phone']) . '.</p>' : '';
        send_email($order['email'], 'Order ' . $order['order_number'] . ': ' . status_label($new),
            '<p>Hi ' . e($order['customer']) . ',</p><p>Your order <b>' . e($order['order_number']) . '</b> is now: <b>' . e(status_label($new)) . '</b>.</p>'
            . ($note ? '<p>Note from the shop: ' . e($note) . '</p>' : '') . $extra
            . '<p><a href="' . e(absolute_url('order.php?order=' . urlencode($order['order_number']))) . '">Track your order</a></p>');

        flash('success', 'Order status changed to "' . status_label($new) . '" and the customer was notified by email.');
    }
    redirect('admin/order.php?order=' . urlencode($order['order_number']));
}

$items = order_items((int) $order['id']);
$history = $pdo->prepare('SELECT h.*, u.name AS by_name FROM order_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.order_id = ? ORDER BY h.created_at DESC, h.id DESC');
$history->execute([$order['id']]);
$history = $history->fetchAll();
$next = ORDER_NEXT_STATUSES[$order['status']] ?? [];

$pageTitle = 'Order ' . $order['order_number'];
require __DIR__ . '/includes/header.php';
?>

<a href="<?= url('admin/orders.php') ?>" class="small"><i class="bi bi-arrow-left"></i> All orders</a>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 my-3">
  <h1 class="h3 mb-0">Order <?= e($order['order_number']) ?></h1>
  <div><?= status_badge($order['status']) ?></div>
</div>

<div class="row g-4">
  <div class="col-xl-8">
    <div class="card card-body mb-4">
      <h2 class="h5">Items</h2>
      <div class="table-responsive">
        <table class="table align-middle mb-0">
          <thead><tr><th>Product</th><th class="text-end">Price</th><th class="text-center">Qty</th><th class="text-end">Total</th></tr></thead>
          <tbody>
            <?php foreach ($items as $i): ?>
              <tr><td><?= e($i['product_name']) ?></td><td class="text-end"><?= mwk($i['unit_price']) ?></td><td class="text-center"><?= (int) $i['quantity'] ?></td><td class="text-end"><?= mwk($i['line_total']) ?></td></tr>
            <?php endforeach; ?>
            <tr><td colspan="3" class="text-end">Subtotal</td><td class="text-end"><?= mwk($order['subtotal']) ?></td></tr>
            <?php if ((float) $order['discount'] > 0): ?><tr class="text-success"><td colspan="3" class="text-end">Discount (<?= e($order['coupon_code']) ?>)</td><td class="text-end">-<?= mwk($order['discount']) ?></td></tr><?php endif; ?>
            <tr><td colspan="3" class="text-end">Delivery (<?= e($order['delivery_city']) ?>)</td><td class="text-end"><?= mwk($order['delivery_fee']) ?></td></tr>
            <tr class="fw-bold"><td colspan="3" class="text-end">Total</td><td class="text-end"><?= mwk($order['total']) ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>

    <div class="card card-body">
      <h2 class="h5">Status history</h2>
      <ul class="list-unstyled mb-0 history">
        <?php foreach ($history as $h): ?>
          <li><?= status_badge($h['status']) ?> <?= e($h['note']) ?>
            <div class="small text-muted"><?= e(date('j M Y, H:i', strtotime($h['created_at']))) ?><?= $h['by_name'] ? ' · by ' . e($h['by_name']) : '' ?></div></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>

  <div class="col-xl-4">
    <div class="card card-body mb-3 border-success">
      <h2 class="h5">Update status</h2>
      <?php if (!$next): ?>
        <p class="text-muted mb-0">This order is <?= e(strtolower(status_label($order['status']))) ?>. No further changes are possible.</p>
      <?php else: ?>
        <form method="post">
          <?= csrf_field() ?>
          <label for="status" class="form-label">New status</label>
          <select id="status" name="status" class="form-select mb-2" required>
            <?php foreach ($next as $s): ?><option value="<?= e($s) ?>"><?= e(status_label($s)) ?></option><?php endforeach; ?>
          </select>
          <label for="note" class="form-label">Note to customer <span class="text-muted">(optional)</span></label>
          <input id="note" name="note" class="form-control mb-3" maxlength="255" placeholder="e.g. Driver Yohane, 0999 123 456">
          <button class="btn btn-success w-100" data-confirm="Change the status and email the customer?">Update and notify customer</button>
        </form>
        <?php if ($order['status'] === 'pending'): ?><p class="small text-muted mt-2 mb-0">Unpaid orders move to "Paid" automatically when the customer pays.</p><?php endif; ?>
      <?php endif; ?>
    </div>

    <div class="card card-body mb-3">
      <h2 class="h6">Customer</h2>
      <p class="mb-0"><?= e($order['customer']) ?><br><a href="mailto:<?= e($order['email']) ?>"><?= e($order['email']) ?></a><br><?= e($order['customer_phone']) ?></p>
    </div>
    <div class="card card-body mb-3">
      <h2 class="h6">Delivery</h2>
      <p class="mb-0"><?= e($order['delivery_name']) ?> · <?= e($order['delivery_phone']) ?><br><?= e($order['delivery_address']) ?>, <?= e($order['delivery_city']) ?>
        <?php if ($order['delivery_notes']): ?><br><em class="small">“<?= e($order['delivery_notes']) ?>”</em><?php endif; ?></p>
    </div>
    <div class="card card-body">
      <h2 class="h6">Payment</h2>
      <p class="mb-0"><?= e(PAYMENT_METHODS[$order['payment_method']] ?? '') ?> · <strong><?= e(ucfirst($order['payment_status'])) ?></strong>
        <?php if ($order['payment_phone']): ?><br>From <?= e($order['payment_phone']) ?><?php endif; ?>
        <?php if ($order['payment_reference']): ?><br>Ref <?= e($order['payment_reference']) ?><?php endif; ?></p>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
