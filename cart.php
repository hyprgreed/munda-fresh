<?php
require_once __DIR__ . '/includes/bootstrap.php';

$_SESSION['cart'] = $_SESSION['cart'] ?? [];

// ---------- Handle cart actions (normal form posts and Ajax) ----------
if (is_post()) {
    verify_csrf();
    $action    = $_POST['action'] ?? '';
    $productId = int_param($_POST['product_id'] ?? 0);
    $quantity  = int_param($_POST['quantity'] ?? 1, 1);
    $message   = '';
    $ok        = true;

    if ($action === 'add' || $action === 'update') {
        $stmt = $pdo->prepare('SELECT id, name, stock FROM products WHERE id = ? AND is_active = 1');
        $stmt->execute([$productId]);
        $product = $stmt->fetch();

        if (!$product) {
            $ok = false;
            $message = 'That product is no longer available.';
        } else {
            $current = $_SESSION['cart'][$productId] ?? 0;
            $wanted  = $action === 'add' ? $current + max(1, $quantity) : $quantity;

            if ($wanted < 1) {
                unset($_SESSION['cart'][$productId]);
                $message = $product['name'] . ' removed from your cart.';
            } elseif ($wanted > $product['stock']) {
                $_SESSION['cart'][$productId] = (int) $product['stock'];
                $ok = $product['stock'] > 0;
                $message = 'Sorry, only ' . (int) $product['stock'] . ' of ' . $product['name'] . ' in stock. Your cart has been adjusted.';
                if ($product['stock'] < 1) unset($_SESSION['cart'][$productId]);
            } else {
                $_SESSION['cart'][$productId] = $wanted;
                $message = $action === 'add' ? $product['name'] . ' added to your cart.' : 'Cart updated.';
            }
        }
    } elseif ($action === 'remove') {
        unset($_SESSION['cart'][$productId]);
        $message = 'Item removed from your cart.';
    } elseif ($action === 'clear') {
        $_SESSION['cart'] = [];
        unset($_SESSION['coupon']);
        $message = 'Your cart is now empty.';
    } elseif ($action === 'apply_coupon') {
        $code = strtoupper(trim((string) ($_POST['coupon'] ?? '')));
        $result = check_coupon($code, cart_subtotal(cart_lines()));
        if (isset($result['error'])) {
            $ok = false;
            $message = $result['error'];
            unset($_SESSION['coupon']);
        } else {
            $_SESSION['coupon'] = $result['coupon']['code'];
            $message = 'Coupon ' . $result['coupon']['code'] . ' applied: you save ' . mwk($result['discount']) . '.';
        }
    } elseif ($action === 'remove_coupon') {
        unset($_SESSION['coupon']);
        $message = 'Coupon removed.';
    }

    if (is_ajax()) {
        json_response(['success' => $ok, 'message' => $message, 'cart_count' => cart_count()]);
    }
    flash($ok ? 'success' : 'warning', $message);
    $back = $_POST['return'] ?? '';
    redirect($back === 'checkout' ? 'checkout.php' : 'cart.php');
}

// ---------- Show the cart ----------
$lines    = cart_lines();
$subtotal = cart_subtotal($lines);
$discount = 0;
$couponError = null;
if (!empty($_SESSION['coupon'])) {
    $result = check_coupon($_SESSION['coupon'], $subtotal);
    if (isset($result['error'])) {
        $couponError = $result['error'];
        unset($_SESSION['coupon']);
    } else {
        $discount = $result['discount'];
    }
}
$afterDiscount = $subtotal - $discount;

$pageTitle = 'Your cart';
require __DIR__ . '/includes/header.php';
?>

<div class="container my-4">
  <h1 class="h3 mb-4">Your cart</h1>

  <?php if ($couponError): ?>
    <div class="alert alert-warning">Your coupon was removed: <?= e($couponError) ?></div>
  <?php endif; ?>

  <?php if (!$lines): ?>
    <div class="text-center py-5 border rounded bg-light">
      <div class="display-4">🧺</div>
      <h2 class="h5">Your cart is empty</h2>
      <p class="text-muted">Add some fresh produce to get started.</p>
      <a href="<?= url('shop.php') ?>" class="btn btn-success">Start shopping</a>
    </div>
  <?php else: ?>
    <div class="row g-4">
      <div class="col-lg-8">
        <div class="card">
          <ul class="list-group list-group-flush">
            <?php foreach ($lines as $line): ?>
              <li class="list-group-item py-3">
                <div class="row align-items-center g-2">
                  <div class="col-3 col-md-2">
                    <img src="<?= e(product_image($line['image'])) ?>" alt="" class="img-fluid rounded" width="500" height="500">
                  </div>
                  <div class="col-9 col-md-4">
                    <a href="<?= url('product.php?slug=' . urlencode($line['slug'])) ?>" class="fw-semibold text-reset"><?= e($line['name']) ?></a>
                    <div class="small text-muted"><?= money($line['price']) ?> per <?= e($line['unit']) ?></div>
                  </div>
                  <div class="col-6 col-md-3">
                    <form method="post" class="d-flex gap-1 qty-form">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="update">
                      <input type="hidden" name="product_id" value="<?= (int) $line['id'] ?>">
                      <label class="visually-hidden" for="q<?= (int) $line['id'] ?>">Quantity for <?= e($line['name']) ?></label>
                      <input type="number" id="q<?= (int) $line['id'] ?>" name="quantity" value="<?= (int) $line['quantity'] ?>" min="0" max="<?= (int) $line['stock'] ?>" class="form-control form-control-sm qty-input auto-submit">
                      <button class="btn btn-sm btn-outline-secondary" aria-label="Update quantity"><i class="bi bi-arrow-repeat"></i></button>
                    </form>
                  </div>
                  <div class="col-4 col-md-2 text-end fw-semibold"><?= money($line['line_total']) ?></div>
                  <div class="col-2 col-md-1 text-end">
                    <form method="post">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="remove">
                      <input type="hidden" name="product_id" value="<?= (int) $line['id'] ?>">
                      <button class="btn btn-sm btn-link text-danger" aria-label="Remove <?= e($line['name']) ?>"><i class="bi bi-trash"></i></button>
                    </form>
                  </div>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
        <div class="d-flex justify-content-between mt-3">
          <a href="<?= url('shop.php') ?>" class="btn btn-outline-success"><i class="bi bi-arrow-left"></i> Continue shopping</a>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="clear">
            <button class="btn btn-outline-danger" data-confirm="Remove everything from your cart?">Empty cart</button>
          </form>
        </div>
      </div>

      <div class="col-lg-4">
        <div class="card card-body summary-card">
          <h2 class="h5">Order summary</h2>
          <dl class="row mb-0">
            <dt class="col-7 fw-normal">Subtotal (<?= cart_count() ?> items)</dt><dd class="col-5 text-end"><?= money($subtotal) ?></dd>
            <?php if ($discount > 0): ?>
              <dt class="col-7 fw-normal text-success">Discount (<?= e($_SESSION['coupon']) ?>)</dt><dd class="col-5 text-end text-success">-<?= money($discount) ?></dd>
            <?php endif; ?>
            <dt class="col-7 fw-normal">Delivery</dt>
            <dd class="col-5 text-end"><?= $afterDiscount >= FREE_DELIVERY_FROM ? '<span class="text-success">Free</span>' : 'From ' . money(min(DELIVERY_FEES)) ?></dd>
          </dl>
          <hr>
          <div class="d-flex justify-content-between fs-5 fw-bold"><span>Total</span><span><?= money($afterDiscount) ?><?= $afterDiscount < FREE_DELIVERY_FROM ? ' + delivery' : '' ?></span></div>
          <?php if ($afterDiscount < FREE_DELIVERY_FROM): ?>
            <div class="small text-muted mt-1">Add <?= money(FREE_DELIVERY_FROM - $afterDiscount) ?> more for free delivery.</div>
          <?php endif; ?>

          <form method="post" class="mt-3">
            <?= csrf_field() ?>
            <?php if (!empty($_SESSION['coupon'])): ?>
              <input type="hidden" name="action" value="remove_coupon">
              <div class="d-flex justify-content-between align-items-center">
                <span><i class="bi bi-tag-fill text-success"></i> <strong><?= e($_SESSION['coupon']) ?></strong> applied</span>
                <button class="btn btn-sm btn-link text-danger">Remove</button>
              </div>
            <?php else: ?>
              <input type="hidden" name="action" value="apply_coupon">
              <label for="coupon" class="form-label small">Coupon code</label>
              <div class="input-group">
                <input type="text" id="coupon" name="coupon" class="form-control text-uppercase" placeholder="e.g. WELCOME10" maxlength="30" required>
                <button class="btn btn-outline-success">Apply</button>
              </div>
            <?php endif; ?>
          </form>

          <a href="<?= url('checkout.php') ?>" class="btn btn-success btn-lg w-100 mt-3">Proceed to checkout</a>
          <?php if (current_currency() !== 'MWK'): ?>
            <p class="small text-muted mt-2 mb-0">Prices shown in <?= e(current_currency()) ?> are approximate. You pay in Malawi Kwacha.</p>
          <?php endif; ?>
        </div>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
