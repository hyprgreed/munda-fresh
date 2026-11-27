<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (is_logged_in()) redirect('index.php');

$email = '';
$error = null;

if (is_post()) {
    verify_csrf();
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($minutes = login_locked_minutes()) {
        $error = "Too many failed attempts. Please wait $minutes minute(s) and try again.";
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        // Same message whether the email or the password is wrong, so attackers cannot find valid emails.
        if (!$user || !password_verify($password, $user['password_hash'])) {
            record_login_failure();
            $error = 'Incorrect email or password.';
        } else {
            if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            }
            login_user($user);
            flash('success', 'Welcome back, ' . explode(' ', $user['name'])[0] . '!');

            $returnTo = $_SESSION['return_to'] ?? '';
            unset($_SESSION['return_to']);
            if ($user['role'] === 'admin' && !$returnTo) redirect('admin/index.php');
            // Only follow return_to if it points inside this site
            if ($returnTo && str_starts_with($returnTo, BASE_URL . '/') && !str_contains($returnTo, '//')) {
                header('Location: ' . $returnTo);
                exit;
            }
            redirect('index.php');
        }
    }
}

$pageTitle = 'Log in';
require __DIR__ . '/includes/header.php';
?>

<div class="container my-5" style="max-width: 460px">
  <div class="card card-body p-4 shadow-sm">
    <h1 class="h3 mb-1">Log in</h1>
    <p class="text-muted">New to <?= e(APP_NAME) ?>? <a href="<?= url('register.php') ?>">Create an account</a></p>

    <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>

    <form method="post" novalidate>
      <?= csrf_field() ?>
      <div class="mb-3">
        <label for="email" class="form-label">Email</label>
        <input id="email" name="email" type="email" class="form-control" value="<?= e($email) ?>" required autocomplete="email" autofocus>
      </div>
      <div class="mb-2">
        <label for="password" class="form-label">Password</label>
        <input id="password" name="password" type="password" class="form-control" required autocomplete="current-password">
      </div>
      <div class="mb-4 text-end"><a href="<?= url('forgot_password.php') ?>" class="small">Forgot your password?</a></div>
      <button class="btn btn-success btn-lg w-100">Log in</button>
    </form>
  </div>
  <p class="text-center small text-muted mt-3">Demo customer: chikondi@example.com / Customer@123</p>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
