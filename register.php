<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (is_logged_in()) redirect('index.php');

$form = ['name' => '', 'email' => '', 'phone' => ''];
$errors = [];

if (is_post()) {
    verify_csrf();
    $form['name']  = trim((string) ($_POST['name'] ?? ''));
    $form['email'] = strtolower(trim((string) ($_POST['email'] ?? '')));
    $form['phone'] = normalise_phone((string) ($_POST['phone'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm'] ?? '');

    if (mb_strlen($form['name']) < 2 || mb_strlen($form['name']) > 100) $errors['name'] = 'Enter your full name.';
    if (!filter_var($form['email'], FILTER_VALIDATE_EMAIL) || strlen($form['email']) > 150) $errors['email'] = 'Enter a valid email address.';
    if (!valid_phone($form['phone'])) $errors['phone'] = 'Enter a valid Malawian phone number, e.g. 0991234567.';
    if ($problem = password_problem($password)) $errors['password'] = $problem;
    if ($password !== $confirm) $errors['confirm'] = 'The two passwords do not match.';

    if (!isset($errors['email'])) {
        $exists = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        $exists->execute([$form['email']]);
        if ($exists->fetch()) $errors['email'] = 'An account with this email already exists. Try logging in.';
    }

    if (!$errors) {
        $pdo->prepare('INSERT INTO users (name, email, phone, password_hash, role, created_at) VALUES (?, ?, ?, ?, \'customer\', ?)')
            ->execute([$form['name'], $form['email'], $form['phone'], password_hash($password, PASSWORD_DEFAULT), now()]);
        $user = ['id' => $pdo->lastInsertId()];
        login_user($user);
        send_email($form['email'], 'Welcome to ' . APP_NAME, '<p>Hi ' . e($form['name']) . ',</p><p>Your account is ready. Use code <b>WELCOME10</b> for 10% off your first order over MK 10,000.</p>');
        flash('success', 'Welcome to ' . APP_NAME . ', ' . $form['name'] . '! Your account has been created.');
        redirect(cart_count() > 0 ? 'cart.php' : 'shop.php');
    }
}

$pageTitle = 'Create an account';
require __DIR__ . '/includes/header.php';
?>

<div class="container my-5" style="max-width: 520px">
  <div class="card card-body p-4 shadow-sm">
    <h1 class="h3 mb-1">Create an account</h1>
    <p class="text-muted">Already registered? <a href="<?= url('login.php') ?>">Log in</a></p>

    <form method="post" novalidate>
      <?= csrf_field() ?>
      <div class="mb-3">
        <label for="name" class="form-label">Full name</label>
        <input id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" value="<?= e($form['name']) ?>" required autocomplete="name">
        <div class="invalid-feedback"><?= e($errors['name'] ?? '') ?></div>
      </div>
      <div class="mb-3">
        <label for="email" class="form-label">Email</label>
        <input id="email" name="email" type="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" value="<?= e($form['email']) ?>" required autocomplete="email">
        <div class="invalid-feedback"><?= e($errors['email'] ?? '') ?></div>
      </div>
      <div class="mb-3">
        <label for="phone" class="form-label">Phone number</label>
        <input id="phone" name="phone" type="tel" class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>" value="<?= e($form['phone']) ?>" required placeholder="0991234567" autocomplete="tel">
        <div class="invalid-feedback"><?= e($errors['phone'] ?? '') ?></div>
      </div>
      <div class="mb-3">
        <label for="password" class="form-label">Password</label>
        <input id="password" name="password" type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" required minlength="8" autocomplete="new-password" aria-describedby="pw-help">
        <div id="pw-help" class="form-text">At least 8 characters, with a letter and a number.</div>
        <div class="invalid-feedback"><?= e($errors['password'] ?? '') ?></div>
      </div>
      <div class="mb-4">
        <label for="confirm" class="form-label">Confirm password</label>
        <input id="confirm" name="confirm" type="password" class="form-control <?= isset($errors['confirm']) ? 'is-invalid' : '' ?>" required autocomplete="new-password">
        <div class="invalid-feedback"><?= e($errors['confirm'] ?? '') ?></div>
      </div>
      <button class="btn btn-success btn-lg w-100">Create account</button>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
