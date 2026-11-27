<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$order = find_my_order((string) ($_GET['order'] ?? ''));
if (!$order) {
    flash('danger', 'Order not found.');
    redirect('orders.php');
}

// Customers can cancel an order only before it is paid
if (is_post() && ($_POST['action'] ?? '') === 'cancel') {
    verify_csrf();
    if ($order['status'] !== 'pending') {
        flash('warning', 'This order can no longer be cancelled online. Please call us on ' . SHOP_PHONE . '.');
    } else {
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE orders SET status = 'cancelled', updated_at = ? WHERE id = ?")->execute([now(), $order['id']]);
        restore_stock((int) $order['id']);
        add_status_history((int) $order['id'], 'cancelled', 'Cancelled by customer', (int) current_user()['id']);
        $pdo->commit();
        flash('success', 'Order ' . $order['order_number'] . ' was cancelled.');
    }
    redirect('order.php?order=' . urlencode($order['order_number']));
}

$items = order_items((int) $order['id']);
$history = $pdo->prepare('SELECT * FROM order_status_history WHERE order_id = ? ORDER BY created_at, id');
$history->execute([$order['id']]);
$history = $history->fetchAll();

// Progress steps for the tracking bar
$steps = ['pending' => 'Placed', 'paid' => 'Paid', 'processing' => 'Packing', 'out_for_delivery' => 'On the way', 'delivered' => 'Delivered'];
$stepKeys = array_keys($steps);
$currentIndex = array_search($order['status'], $stepKeys, true);

$pageTitle = 'Order ' . $order['order_number'];
require __DIR__ . '/includes/header.php';
?>

<div class="container my-4">
  <a href="<?= url('orders.php') ?>" class="small"><i class="bi bi-arrow-left"></i> All orders</a>
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 my-2">
    <h1 class="h3 mb-0">Order <?= e($order['order_number']) ?></h1>
    <div><?= status_badge($order['status']) ?></div>
  </div>
  <p class="text-muted">Placed on <?= e(date('j F Y \a\t H:i', strtotime($order['created_at']))) ?></p>

  <?php if ($order['status'] === 'cancelled'): ?>
    <div class="alert alert-danger">This order was cancelled.</div>
  <?php else: ?>
    <div class="card card-body mb-4">
      <ol class="tracker" aria-label="Order progress">
        <?php foreach ($steps as $key => $label): $i = array_search($key, $stepKeys, true); ?>
          <li class="<?= $i < $currentIndex ? 'done' : ($i === $currentIndex ? 'current' : '') ?>" <?= $i === $currentIndex ? 'aria-current="step"' : '' ?>>
            <span class="dot"><i class="bi <?= $i <= $currentIndex ? 'bi-check' : 'bi-circle' ?>"></i></span>
            <span class="label"><?= e($label) ?></span>
          </li>
        <?php endforeach; ?>
      </ol>
    </div>
  <?php endif; ?>

  <?php if ($order['status'] === 'pending'): ?>
    <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
      <span><i class="bi bi-hourglass-split"></i> This order is waiting for payment<?= $order['payment_status'] === 'failed' ? ' (the last attempt failed)' : '' ?>.</span>
      <div class="d-flex gap-2">
        <a href="<?= url('payment.php?order=' . urlencode($order['order_number'])) ?>" class="btn btn-success btn-sm">Pay now</a>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="cancel">
          <button class="btn btn-outline-danger btn-sm" data-confirm="Cancel this order?">Cancel order</button>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <div class="row g-4">
    <div class="col-lg-7">
      <div class="card card-body">
        <h2 class="h5">Items</h2>
        <table class="table table-sm align-middle mb-0">
          <tbody>
            <?php foreach ($items as $i): ?>
              <tr>
                <td style="width:56px"><img src="<?= e(product_image($i['image'])) ?>" alt="" width="48" height="48" class="rounded"></td>
                <td>
                  <?php if ($i['slug']): ?><a href="<?= url('product.php?slug=' . urlencode($i['slug'])) ?>" class="text-reset"><?= e($i['product_name']) ?></a><?php else: ?><?= e($i['product_name']) ?><?php endif; ?>
                  <div class="small text-muted"><?= (int) $i['quantity'] ?> × <?= mwk($i['unit_price']) ?></div>
                </td>
                <td class="text-end"><?= mwk($i['line_total']) ?></td>
              </tr>
            <?php endforeach; ?>
            <tr><td colspan="2" class="text-end">Subtotal</td><td class="text-end"><?= mwk($order['subtotal']) ?></td></tr>
            <?php if ((float) $order['discount'] > 0): ?><tr class="text-success"><td colspan="2" class="text-end">Discount (<?= e($order['coupon_code']) ?>)</td><td class="text-end">-<?= mwk($order['discount']) ?></td></tr><?php endif; ?>
            <tr><td colspan="2" class="text-end">Delivery</td><td class="text-end"><?= (float) $order['delivery_fee'] > 0 ? mwk($order['delivery_fee']) : 'Free' ?></td></tr>
            <tr class="fw-bold"><td colspan="2" class="text-end">Total</td><td class="text-end"><?= mwk($order['total']) ?></td></tr>
          </tbody>
        </table>
      </div>
    </div>
    <div class="col-lg-5">
      <div class="card card-body mb-3">
        <h2 class="h6">Delivery</h2>
        <p class="mb-0"><?= e($order['delivery_name']) ?> · <?= e($order['delivery_phone']) ?><br><?= e($order['delivery_address']) ?>, <?= e($order['delivery_city']) ?>
          <?php if ($order['delivery_notes']): ?><br><small class="text-muted">Note: <?= e($order['delivery_notes']) ?></small><?php endif; ?></p>
      </div>
      <div class="card card-body mb-3">
        <h2 class="h6">Payment</h2>
        <p class="mb-0"><?= e(PAYMENT_METHODS[$order['payment_method']] ?? $order['payment_method']) ?> · <?= e(ucfirst($order['payment_status'])) ?>
          <?php if ($order['payment_reference']): ?><br><small class="text-muted">Ref: <?= e($order['payment_reference']) ?></small><?php endif; ?></p>
      </div>
      <div class="card card-body">
        <h2 class="h6">History</h2>
        <ul class="list-unstyled small mb-0 history">
          <?php foreach (array_reverse($history) as $h): ?>
            <li><strong><?= e(status_label($h['status'])) ?></strong> – <?= e($h['note']) ?><br><span class="text-muted"><?= e(date('j M Y, H:i', strtotime($h['created_at']))) ?></span></li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
