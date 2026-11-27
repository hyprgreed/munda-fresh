<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$order = find_my_order((string) ($_GET['order'] ?? ''));
if (!$order) {
    flash('danger', 'Order not found.');
    redirect('orders.php');
}
$items = order_items((int) $order['id']);

$pageTitle = 'Order confirmed';
require __DIR__ . '/includes/header.php';
?>

<div class="container my-5" style="max-width: 760px">
  <div class="text-center mb-4">
    <div class="confirm-tick"><i class="bi bi-check-lg"></i></div>
    <h1 class="h3 mt-3">Thank you! Your order is confirmed.</h1>
    <p class="text-muted mb-0">Order <strong><?= e($order['order_number']) ?></strong> · paid via <?= e(PAYMENT_METHODS[$order['payment_method']] ?? '') ?> · ref <?= e($order['payment_reference']) ?></p>
    <p class="text-muted">A confirmation email has been sent to <?= e(current_user()['email']) ?>.</p>
  </div>

  <div class="card card-body mb-3">
    <h2 class="h5">Order summary</h2>
    <table class="table table-sm mb-0">
      <tbody>
        <?php foreach ($items as $i): ?>
          <tr><td><?= (int) $i['quantity'] ?> × <?= e($i['product_name']) ?></td><td class="text-end"><?= mwk($i['line_total']) ?></td></tr>
        <?php endforeach; ?>
        <tr><td class="text-end">Subtotal</td><td class="text-end"><?= mwk($order['subtotal']) ?></td></tr>
        <?php if ((float) $order['discount'] > 0): ?><tr class="text-success"><td class="text-end">Discount (<?= e($order['coupon_code']) ?>)</td><td class="text-end">-<?= mwk($order['discount']) ?></td></tr><?php endif; ?>
        <tr><td class="text-end">Delivery</td><td class="text-end"><?= (float) $order['delivery_fee'] > 0 ? mwk($order['delivery_fee']) : 'Free' ?></td></tr>
        <tr class="fw-bold"><td class="text-end">Total paid</td><td class="text-end"><?= mwk($order['total']) ?></td></tr>
      </tbody>
    </table>
  </div>

  <div class="card card-body mb-4">
    <h2 class="h5">Delivering to</h2>
    <p class="mb-0"><?= e($order['delivery_name']) ?> · <?= e($order['delivery_phone']) ?><br><?= e($order['delivery_address']) ?>, <?= e($order['delivery_city']) ?></p>
  </div>

  <div class="d-flex gap-2 justify-content-center flex-wrap">
    <a href="<?= url('order.php?order=' . urlencode($order['order_number'])) ?>" class="btn btn-success"><i class="bi bi-truck"></i> Track this order</a>
    <a href="<?= url('shop.php') ?>" class="btn btn-outline-success">Continue shopping</a>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
