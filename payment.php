<?php
/**
 * SIMULATED mobile money payment. No real money moves and no external service is called.
 * Flow: 1) customer confirms their mobile number  2) a fake phone screen asks for a PIN
 *       3) the order is marked as paid (or failed if the PIN is SIMULATED_FAIL_PIN).
 */
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$order = find_my_order((string) ($_GET['order'] ?? ''));
if (!$order) {
    flash('danger', 'Order not found.');
    redirect('orders.php');
}
if ($order['payment_status'] === 'paid') {
    redirect('order_confirmation.php?order=' . urlencode($order['order_number']));
}
if ($order['status'] === 'cancelled') {
    flash('warning', 'This order was cancelled and cannot be paid.');
    redirect('order.php?order=' . urlencode($order['order_number']));
}

$key   = 'payment_' . $order['order_number'];
$step  = isset($_SESSION[$key]) ? 2 : 1;
$error = null;
$phone = $order['delivery_phone'];
$method = $order['payment_method'];

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'request') {
        // Step 1 -> 2: check the number and "send" the payment prompt
        $phone  = normalise_phone((string) ($_POST['phone'] ?? ''));
        $method = (string) ($_POST['payment_method'] ?? '');
        if (!isset(PAYMENT_METHODS[$method])) {
            $error = 'Choose Airtel Money or TNM Mpamba.';
        } elseif (!valid_phone($phone)) {
            $error = 'Enter a valid mobile number, e.g. 0991234567.';
        } elseif (phone_network($phone) !== $method) {
            $error = 'That number is not on ' . PAYMENT_METHODS[$method] . '. Airtel numbers start with 09, TNM numbers with 08.';
        } else {
            $_SESSION[$key] = ['phone' => $phone, 'method' => $method, 'started' => time()];
            if ($method !== $order['payment_method']) {
                $pdo->prepare('UPDATE orders SET payment_method = ?, updated_at = ? WHERE id = ?')->execute([$method, now(), $order['id']]);
            }
            redirect('payment.php?order=' . urlencode($order['order_number']));
        }
        $step = 1;
    } elseif ($action === 'back') {
        unset($_SESSION[$key]);
        redirect('payment.php?order=' . urlencode($order['order_number']));
    } elseif ($action === 'confirm' && $step === 2) {
        // Step 2: the customer "enters their PIN" on the simulated phone
        $pin = (string) ($_POST['pin'] ?? '');
        $session = $_SESSION[$key];

        if (time() - $session['started'] > 300) {
            unset($_SESSION[$key]);
            flash('warning', 'The payment request timed out. Please try again.');
            redirect('payment.php?order=' . urlencode($order['order_number']));
        }
        if (!preg_match('/^\d{4}$/', $pin)) {
            $error = 'Your PIN must be exactly 4 digits.';
        } elseif ($pin === SIMULATED_FAIL_PIN) {
            unset($_SESSION[$key]);
            $pdo->prepare("UPDATE orders SET payment_status = 'failed', payment_phone = ?, updated_at = ? WHERE id = ?")
                ->execute([$session['phone'], now(), $order['id']]);
            add_status_history((int) $order['id'], 'pending', 'Payment failed: insufficient funds (simulated)', (int) current_user()['id']);
            flash('danger', 'Payment failed: insufficient funds on ' . $session['phone'] . '. No money was taken. You can try again.');
            redirect('payment.php?order=' . urlencode($order['order_number']));
        } else {
            unset($_SESSION[$key]);
            $prefix = $session['method'] === 'airtel_money' ? 'AM' : 'MP';
            $reference = $prefix . date('ymd') . strtoupper(bin2hex(random_bytes(3)));

            $pdo->prepare("UPDATE orders SET payment_status = 'paid', status = 'paid', payment_method = ?, payment_phone = ?, payment_reference = ?, updated_at = ? WHERE id = ?")
                ->execute([$session['method'], $session['phone'], $reference, now(), $order['id']]);
            add_status_history((int) $order['id'], 'paid', 'Payment received via ' . PAYMENT_METHODS[$session['method']] . ' (ref ' . $reference . ')', (int) current_user()['id']);

            $order = find_my_order($order['order_number']);
            send_email(current_user()['email'], 'Payment received for ' . $order['order_number'],
                '<p>Hi ' . e(current_user()['name']) . ',</p><p>We have received your payment of <b>' . mwk($order['total']) . '</b> '
                . 'via ' . e(PAYMENT_METHODS[$order['payment_method']]) . '. Reference: <b>' . e($reference) . '</b>.</p>'
                . order_email_summary($order, order_items((int) $order['id']))
                . '<p>We will let you know when your order is on its way. <a href="' . e(absolute_url('order.php?order=' . urlencode($order['order_number']))) . '">Track your order</a></p>');

            redirect('order_confirmation.php?order=' . urlencode($order['order_number']));
        }
    }
}

$pending = $_SESSION[$key] ?? null;
$pageTitle = 'Pay for order ' . $order['order_number'];
require __DIR__ . '/includes/header.php';
?>

<div class="container my-4" style="max-width: 760px">
  <div class="alert alert-info small"><i class="bi bi-shield-check"></i> <strong>Simulated payment.</strong> This is a student project – no real mobile money transaction takes place. Enter any 4-digit PIN to pay, or <code><?= e(SIMULATED_FAIL_PIN) ?></code> to see a failed payment.</div>

  <div class="card card-body">
    <div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
      <div>
        <h1 class="h4 mb-0">Pay for order <?= e($order['order_number']) ?></h1>
        <small class="text-muted">Amount due</small>
      </div>
      <div class="display-6 fw-bold text-success"><?= mwk($order['total']) ?></div>
    </div>

    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

    <?php if ($step === 1): ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="request">
        <div class="row g-2 mb-3">
          <?php foreach (PAYMENT_METHODS as $k => $label): ?>
            <div class="col-6">
              <input type="radio" class="btn-check" name="payment_method" id="m-<?= $k ?>" value="<?= $k ?>" <?= $method === $k ? 'checked' : '' ?>>
              <label class="btn btn-outline-success w-100 py-3" for="m-<?= $k ?>"><?= e($label) ?></label>
            </div>
          <?php endforeach; ?>
        </div>
        <label for="pay-phone" class="form-label">Mobile money number</label>
        <input type="tel" id="pay-phone" name="phone" class="form-control form-control-lg mb-3" value="<?= e($phone) ?>" required>
        <button class="btn btn-success btn-lg w-100"><i class="bi bi-send"></i> Send payment request</button>
      </form>
    <?php else: ?>
      <div class="row align-items-center g-4">
        <div class="col-md-6">
          <h2 class="h5">Check your phone</h2>
          <p>A payment request was sent to <strong><?= e($pending['phone']) ?></strong>. Enter your <?= e(PAYMENT_METHODS[$pending['method']]) ?> PIN on the phone screen to approve it.</p>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="back">
            <button class="btn btn-outline-secondary btn-sm">Use a different number</button>
          </form>
        </div>
        <div class="col-md-6">
          <div class="fake-phone mx-auto <?= $pending['method'] ?>">
            <div class="fake-phone-screen">
              <div class="fw-bold mb-2"><?= e(PAYMENT_METHODS[$pending['method']]) ?></div>
              <p class="small mb-2">Pay <strong><?= mwk($order['total']) ?></strong> to <strong>MUNDA FRESH</strong> for order <?= e($order['order_number']) ?>?</p>
              <form method="post">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="confirm">
                <label for="pin" class="small">Enter PIN</label>
                <input type="password" id="pin" name="pin" inputmode="numeric" pattern="\d{4}" maxlength="4" class="form-control text-center fs-4 mb-2" autocomplete="off" required autofocus>
                <button class="btn btn-dark w-100">Approve payment</button>
              </form>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
