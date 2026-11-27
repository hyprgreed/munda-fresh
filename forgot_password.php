<?php
require_once __DIR__ . '/includes/bootstrap.php';

$sent = false;
$email = '';
$error = null;

if (is_post()) {
    verify_csrf();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } else {
        $stmt = $pdo->prepare('SELECT id, name, email FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            // Random token goes in the email link; only its SHA-256 hash is stored in the database.
            $token = bin2hex(random_bytes(32));
            $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([$user['id']]);
            $pdo->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at, created_at) VALUES (?, ?, ?, ?)')
                ->execute([$user['id'], hash('sha256', $token), date('Y-m-d H:i:s', time() + RESET_TOKEN_MINUTES * 60), now()]);

            $link = absolute_url('reset_password.php?token=' . $token);
            send_email($user['email'], 'Reset your ' . APP_NAME . ' password',
                '<p>Hi ' . e($user['name']) . ',</p><p>We received a request to reset your password. Click the link below to choose a new one. '
                . 'The link expires in ' . RESET_TOKEN_MINUTES . ' minutes.</p>'
                . '<p><a href="' . e($link) . '" style="background:#2f7d32;color:#fff;padding:10px 16px;text-decoration:none;border-radius:4px">Reset password</a></p>'
                . '<p style="font-size:12px;color:#777">If you did not ask for this, you can ignore this email.</p>');
        }
        // Same message either way, so this page cannot be used to check which emails are registered.
        $sent = true;
    }
}

$pageTitle = 'Forgot password';
require __DIR__ . '/includes/header.php';
?>

<div class="container my-5" style="max-width: 460px">
  <div class="card card-body p-4 shadow-sm">
    <h1 class="h3">Forgot your password?</h1>
    <?php if ($sent): ?>
      <div class="alert alert-success">If an account exists for <strong><?= e($email) ?></strong>, we have sent a link to reset the password. It expires in <?= RESET_TOKEN_MINUTES ?> minutes.</div>
      <p class="small text-muted mb-0">Demo note: emails are saved to the <code>storage/mail_outbox</code> folder and can be read in Admin &gt; Email Outbox.</p>
    <?php else: ?>
      <p class="text-muted">Enter your email and we will send you a link to choose a new password.</p>
      <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
      <form method="post" novalidate>
        <?= csrf_field() ?>
        <label for="email" class="form-label">Email</label>
        <input id="email" name="email" type="email" class="form-control mb-3" value="<?= e($email) ?>" required autofocus>
        <button class="btn btn-success w-100">Send reset link</button>
      </form>
    <?php endif; ?>
    <p class="mt-3 mb-0 small"><a href="<?= url('login.php') ?>"><i class="bi bi-arrow-left"></i> Back to log in</a></p>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
