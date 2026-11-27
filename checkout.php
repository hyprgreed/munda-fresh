<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$user  = current_user();
$lines = cart_lines();
if (!$lines) {
    flash('info', 'Your cart is empty.');
    redirect('cart.php');
}

// Pre-fill the form from the last order, or from the account
$last = $pdo->prepare('SELECT delivery_name, delivery_phone, delivery_address, delivery_city FROM orders WHERE user_id = ? ORDER BY id DESC LIMIT 1');
$last->execute([$user['id']]);
$last = $last->fetch() ?: [];
$form = [
    'name'    => $last['delivery_name'] ?? $user['name'],
    'phone'   => $last['delivery_phone'] ?? $user['phone'],
    'address' => $last['delivery_address'] ?? '',
    'city'    => $last['delivery_city'] ?? 'Lilongwe',
    'notes'   => '',
    'payment_method' => 'airtel_money',
];
$errors = [];

$subtotal = cart_subtotal($lines);
$discount = 0;
$coupon = null;
if (!empty($_SESSION['coupon'])) {
    $res = check_coupon($_SESSION['coupon'], $subtotal);
    if (isset($res['error'])) {
        unset($_SESSION['coupon']);
        flash('warning', 'Your coupon was removed: ' . $res['error']);
    } else {
        $coupon = $res['coupon'];
        $discount = $res['discount'];
    }
}

// ---------- Place the order ----------
if (is_post()) {
    verify_csrf();
    foreach ($form as $key => $default) {
        $form[$key] = trim((string) ($_POST[$key] ?? ''));
    }
    $form['phone'] = normalise_phone($form['phone']);

    if (mb_strlen($form['name']) < 2 || mb_strlen($form['name']) > 100) $errors['name'] = 'Enter the name of the person receiving the order.';
    if (!valid_phone($form['phone']))                                     $errors['phone'] = 'Enter a valid Malawian phone number, e.g. 0991234567.';
    if (mb_strlen($form['address']) < 5 || mb_strlen($form['address']) > 255) $errors['address'] = 'Enter a delivery address (area, street or landmark).';
    if (!isset(DELIVERY_FEES[$form['city']]))                             $errors['city'] = 'Choose a delivery city.';
    if (mb_strlen($form['notes']) > 255)                                  $errors['notes'] = 'Notes can be at most 255 characters.';
    if (!isset(PAYMENT_METHODS[$form['payment_method']]))                 $errors['payment_method'] = 'Choose a payment method.';

    if (!$errors) {
        $afterDiscount = $subtotal - $discount;
        $fee   = delivery_fee($form['city'], $afterDiscount);
        $total = $afterDiscount + $fee;

        try {
            $pdo->beginTransaction();

            // Reserve stock. The "stock >= ?" condition makes this safe if two people buy the last item at once.
            $reserve = $pdo->prepare('UPDATE products SET stock = stock - ?, updated_at = ? WHERE id = ? AND is_active = 1 AND stock >= ?');
            foreach ($lines as $line) {
                $reserve->execute([$line['quantity'], now(), $line['id'], $line['quantity']]);
                if ($reserve->rowCount() !== 1) {
                    throw new RuntimeException('Sorry, ' . $line['name'] . ' just sold out or has less stock than you asked for. Please check your cart.');
                }
            }

            $pdo->prepare('INSERT INTO orders (order_number, user_id, status, subtotal, discount, delivery_fee, total, coupon_code,
                               delivery_name, delivery_phone, delivery_address, delivery_city, delivery_notes,
                               payment_method, payment_status, created_at, updated_at)
                           VALUES (?, ?, \'pending\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'unpaid\', ?, ?)')
                ->execute([
                    'TMP-' . bin2hex(random_bytes(6)), $user['id'], $subtotal, $discount, $fee, $total, $coupon['code'] ?? null,
                    $form['name'], $form['phone'], $form['address'], $form['city'], $form['notes'] ?: null,
                    $form['payment_method'], now(), now(),
                ]);
            $orderId = (int) $pdo->lastInsertId();
            $orderNumber = 'MF-' . date('ymd') . '-' . str_pad((string) $orderId, 4, '0', STR_PAD_LEFT);
            $pdo->prepare('UPDATE orders SET order_number = ? WHERE id = ?')->execute([$orderNumber, $orderId]);

            $item = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, unit_price, quantity, line_total) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($lines as $line) {
                $item->execute([$orderId, $line['id'], $line['name'], $line['price'], $line['quantity'], $line['line_total']]);
            }

            if ($coupon) {
                $pdo->prepare('UPDATE coupons SET times_used = times_used + 1 WHERE id = ?')->execute([$coupon['id']]);
            }
            add_status_history($orderId, 'pending', 'Order placed, waiting for payment', (int) $user['id']);

            $pdo->commit();
        } catch (RuntimeException $ex) {
            $pdo->rollBack();
            flash('danger', $ex->getMessage());
            redirect('cart.php');
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log('Checkout failed: ' . $ex->getMessage());
            flash('danger', 'Something went wrong while placing your order. Nothing was charged. Please try again.');
            redirect('checkout.php');
        }

        // Order saved: empty the cart and send notifications
        $_SESSION['cart'] = [];
        unset($_SESSION['coupon']);

        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ?');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();
        $stmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
        $stmt->execute([$orderId]);
        $items = $stmt->fetchAll();
        send_email($user['email'], 'Order ' . $orderNumber . ' received',
            '<p>Hi ' . e($user['name']) . ',</p><p>Thank you for your order <b>' . e($orderNumber) . '</b>. '
            . 'Please complete payment with ' . e(PAYMENT_METHODS[$order['payment_method']]) . ' so we can start packing.</p>'
            . order_email_summary($order, $items)
            . '<p>Delivery to: ' . e($order['delivery_address']) . ', ' . e($order['delivery_city']) . '</p>');
        send_email(ADMIN_EMAIL, 'New order ' . $orderNumber, '<p>A new order was placed by ' . e($user['name']) . ' (' . e($user['email']) . ').</p>' . order_email_summary($order, $items));
        check_low_stock(array_column($lines, 'id'));

        redirect('payment.php?order=' . urlencode($orderNumber));
    }
}

$pageTitle = 'Checkout';
require __DIR__ . '/includes/header.php';
?>

<div class="container my-4">
  <h1 class="h3 mb-4">Checkout</h1>

  <?php if ($errors): ?>
    <div class="alert alert-danger" role="alert"><strong>Please fix the highlighted fields.</strong></div>
  <?php endif; ?>

  <form method="post" class="row g-4" novalidate id="checkout-form">
    <?= csrf_field() ?>
    <div class="col-lg-7">
      <div class="card card-body mb-4">
        <h2 class="h5 mb-3"><i class="bi bi-geo-alt"></i> Delivery details</h2>
        <div class="row g-3">
          <div class="col-md-6">
            <label for="name" class="form-label">Receiver's name</label>
            <input id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" value="<?= e($form['name']) ?>" required maxlength="100">
            <div class="invalid-feedback"><?= e($errors['name'] ?? '') ?></div>
          </div>
          <div class="col-md-6">
            <label for="phone" class="form-label">Phone number</label>
            <input id="phone" name="phone" type="tel" class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>" value="<?= e($form['phone']) ?>" required placeholder="0991234567">
            <div class="invalid-feedback"><?= e($errors['phone'] ?? '') ?></div>
          </div>
          <div class="col-12">
            <label for="address" class="form-label">Address</label>
            <input id="address" name="address" class="form-control <?= isset($errors['address']) ? 'is-invalid' : '' ?>" value="<?= e($form['address']) ?>" required maxlength="255" placeholder="e.g. Area 47, Sector 3, House 12, near the market">
            <div class="invalid-feedback"><?= e($errors['address'] ?? '') ?></div>
          </div>
          <div class="col-md-6">
            <label for="city" class="form-label">City</label>
            <select id="city" name="city" class="form-select <?= isset($errors['city']) ? 'is-invalid' : '' ?>" required>
              <?php foreach (DELIVERY_FEES as $city => $fee): ?>
                <option value="<?= e($city) ?>" data-fee="<?= $fee ?>" <?= $city === $form['city'] ? 'selected' : '' ?>><?= e($city) ?> (<?= mwk($fee) ?>)</option>
              <?php endforeach; ?>
            </select>
            <div class="invalid-feedback"><?= e($errors['city'] ?? '') ?></div>
          </div>
          <div class="col-md-6">
            <label for="notes" class="form-label">Delivery notes <span class="text-muted">(optional)</span></label>
            <input id="notes" name="notes" class="form-control <?= isset($errors['notes']) ? 'is-invalid' : '' ?>" value="<?= e($form['notes']) ?>" maxlength="255" placeholder="e.g. Call when at the gate">
            <div class="invalid-feedback"><?= e($errors['notes'] ?? '') ?></div>
          </div>
        </div>
      </div>

      <div class="card card-body">
        <h2 class="h5 mb-3"><i class="bi bi-phone"></i> Payment method</h2>
        <div class="row g-2">
          <?php foreach (PAYMENT_METHODS as $key => $label): ?>
            <div class="col-sm-6">
              <input type="radio" class="btn-check" name="payment_method" id="pm-<?= $key ?>" value="<?= $key ?>" <?= $form['payment_method'] === $key ? 'checked' : '' ?>>
              <label class="btn btn-outline-success w-100 py-3 pay-option" for="pm-<?= $key ?>">
                <span class="fw-semibold d-block"><?= e($label) ?></span>
                <small><?= $key === 'airtel_money' ? 'Airtel numbers 099 / 098' : 'TNM numbers 088 / 089' ?></small>
              </label>
            </div>
          <?php endforeach; ?>
        </div>
        <?php if (isset($errors['payment_method'])): ?><div class="text-danger small mt-2"><?= e($errors['payment_method']) ?></div><?php endif; ?>
        <p class="small text-muted mt-3 mb-0"><i class="bi bi-info-circle"></i> After placing the order you will confirm the payment on the next page. <strong>This is a simulated payment – no real money is taken.</strong></p>
      </div>
    </div>

    <div class="col-lg-5">
      <div class="card card-body summary-card">
        <h2 class="h5">Your order</h2>
        <ul class="list-unstyled small mb-3">
          <?php foreach ($lines as $line): ?>
            <li class="d-flex justify-content-between py-1 border-bottom">
              <span><?= (int) $line['quantity'] ?> × <?= e($line['name']) ?></span>
              <span><?= mwk($line['line_total']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
        <dl class="row mb-0" id="totals" data-subtotal="<?= $subtotal - $discount ?>" data-free-from="<?= FREE_DELIVERY_FROM ?>">
          <dt class="col-7 fw-normal">Subtotal</dt><dd class="col-5 text-end"><?= mwk($subtotal) ?></dd>
          <?php if ($discount > 0): ?>
            <dt class="col-7 fw-normal text-success">Discount (<?= e($coupon['code']) ?>)</dt><dd class="col-5 text-end text-success">-<?= mwk($discount) ?></dd>
          <?php endif; ?>
          <dt class="col-7 fw-normal">Delivery</dt><dd class="col-5 text-end" id="delivery-fee"><?= mwk(delivery_fee($form['city'], $subtotal - $discount)) ?></dd>
        </dl>
        <hr>
        <div class="d-flex justify-content-between fs-5 fw-bold"><span>Total to pay</span><span id="grand-total"><?= mwk($subtotal - $discount + delivery_fee($form['city'], $subtotal - $discount)) ?></span></div>
        <button class="btn btn-success btn-lg w-100 mt-3">Place order</button>
        <a href="<?= url('cart.php') ?>" class="btn btn-link w-100">Back to cart</a>
      </div>
    </div>
  </form>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
