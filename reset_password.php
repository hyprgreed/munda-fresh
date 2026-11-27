<?php
require_once __DIR__ . '/includes/bootstrap.php';

$token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$reset = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->prepare('SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?');
    $stmt->execute([hash('sha256', $token), now()]);
    $reset = $stmt->fetch() ?: null;
}

$errors = [];
if ($reset && is_post()) {
    verify_csrf();
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm'] ?? '');
    if ($problem = password_problem($password)) $errors['password'] = $problem;
    if ($password !== $confirm) $errors['confirm'] = 'The two passwords do not match.';

    if (!$errors) {
        $pdo->beginTransaction();
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);
        $pdo->prepare('UPDATE password_resets SET used_at = ? WHERE id = ?')->execute([now(), $reset['id']]);
        $pdo->commit();
        flash('success', 'Your password has been changed. You can now log in.');
        redirect('login.php');
    }
}

$pageTitle = 'Choose a new password';
require __DIR__ . '/includes/header.php';
?>

<div class="container my-5" style="max-width: 460px">
  <div class="card card-body p-4 shadow-sm">
    <h1 class="h3">Choose a new password</h1>
    <?php if (!$reset): ?>
      <div class="alert alert-danger">This reset link is invalid or has expired.</div>
      <a href="<?= url('forgot_password.php') ?>" class="btn btn-success">Request a new link</a>
    <?php else: ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="mb-3">
          <label for="password" class="form-label">New password</label>
          <input id="password" name="password" type="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" required minlength="8" autocomplete="new-password">
          <div class="form-text">At least 8 characters, with a letter and a number.</div>
          <div class="invalid-feedback"><?= e($errors['password'] ?? '') ?></div>
        </div>
        <div class="mb-3">
          <label for="confirm" class="form-label">Confirm new password</label>
          <input id="confirm" name="confirm" type="password" class="form-control <?= isset($errors['confirm']) ? 'is-invalid' : '' ?>" required autocomplete="new-password">
          <div class="invalid-feedback"><?= e($errors['confirm'] ?? '') ?></div>
        </div>
        <button class="btn btn-success w-100">Save new password</button>
      </form>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
