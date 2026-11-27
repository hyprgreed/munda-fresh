<?php
require_once __DIR__ . '/../includes/bootstrap.php';
if (is_admin()) redirect('admin/index.php');

$email = '';
$error = null;

if (is_post()) {
    verify_csrf();
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($minutes = login_locked_minutes()) {
        $error = "Too many failed attempts. Please wait $minutes minute(s).";
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role = 'admin'");
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            record_login_failure();
            $error = 'Incorrect admin email or password.';
        } else {
            login_user($user);
            redirect('admin/index.php');
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin login – <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
  <link rel="stylesheet" href="<?= url('assets/css/style.css') ?>">
  <link rel="stylesheet" href="<?= url('assets/css/admin.css') ?>">
</head>

<body class="admin d-flex align-items-center min-vh-100" style="background: linear-gradient(135deg, #2f7d32, #1d2b1e)">
  <div class="container" style="max-width: 420px">
    <div class="card card-body p-4 shadow">
      <div class="text-center mb-3">
        <div class="fs-1">🧺</div>
        <h1 class="h4 mb-0"><?= e(APP_NAME) ?> Admin</h1>
        <p class="text-muted small">Staff access only</p>
      </div>
      <?php foreach (get_flashes() as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div><?php endforeach; ?>
      <?php if ($error): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label for="email" class="form-label">Admin email</label>
          <input id="email" name="email" type="email" class="form-control" value="<?= e($email) ?>" required autofocus autocomplete="username">
        </div>
        <div class="mb-3">
          <label for="password" class="form-label">Password</label>
          <input id="password" name="password" type="password" class="form-control" required autocomplete="current-password">
        </div>
        <button class="btn btn-success w-100">Log in</button>
      </form>
      <p class="text-center small mt-3 mb-0"><a href="<?= url('index.php') ?>">← Back to the shop</a></p>
    </div>
    <p class="text-center small text-white-50 mt-3">Demo admin: admin@mundafresh.mw / Admin@123</p>
  </div>
</body>

</html>
