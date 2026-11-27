<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();

$user = current_user();
$errors = [];

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'profile') {
        $name  = trim((string) ($_POST['name'] ?? ''));
        $phone = normalise_phone((string) ($_POST['phone'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) $errors['name'] = 'Enter your full name.';
        if (!valid_phone($phone)) $errors['phone'] = 'Enter a valid Malawian phone number.';
        if (!$errors) {
            $pdo->prepare('UPDATE users SET name = ?, phone = ? WHERE id = ?')->execute([$name, $phone, $user['id']]);
            flash('success', 'Your details were saved.');
            redirect('account.php');
        }
    } elseif ($action === 'password') {
        $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute([$user['id']]);
        $hash = $stmt->fetchColumn();
        $current = (string) ($_POST['current'] ?? '');
        $new     = (string) ($_POST['new'] ?? '');
        if (!password_verify($current, $hash)) $errors['current'] = 'Your current password is not correct.';
        if ($problem = password_problem($new)) $errors['new'] = $problem;
        if ($new !== (string) ($_POST['confirm'] ?? '')) $errors['confirm'] = 'The two passwords do not match.';
        if (!$errors) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            session_regenerate_id(true);
            flash('success', 'Your password was changed.');
            redirect('account.php');
        }
    }
}

$pageTitle = 'My account';
require __DIR__ . '/includes/header.php';
?>

<div class="container my-4" style="max-width: 900px">
  <h1 class="h3 mb-4">My account</h1>
  <div class="row g-4">
    <div class="col-md-6">
      <form method="post" class="card card-body" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="profile">
        <h2 class="h5">Personal details</h2>
        <div class="mb-3">
          <label class="form-label" for="email">Email</label>
          <input id="email" class="form-control" value="<?= e($user['email']) ?>" disabled>
        </div>
        <div class="mb-3">
          <label class="form-label" for="name">Full name</label>
          <input id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" value="<?= e($_POST['name'] ?? $user['name']) ?>" required>
          <div class="invalid-feedback"><?= e($errors['name'] ?? '') ?></div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="phone">Phone</label>
          <input id="phone" name="phone" type="tel" class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>" value="<?= e($_POST['phone'] ?? $user['phone']) ?>" required>
          <div class="invalid-feedback"><?= e($errors['phone'] ?? '') ?></div>
        </div>
        <button class="btn btn-success">Save details</button>
        <p class="small text-muted mt-3 mb-0">Member since <?= e(date('F Y', strtotime($user['created_at']))) ?></p>
      </form>
    </div>
    <div class="col-md-6">
      <form method="post" class="card card-body" novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="password">
        <h2 class="h5">Change password</h2>
        <div class="mb-3">
          <label class="form-label" for="current">Current password</label>
          <input id="current" name="current" type="password" class="form-control <?= isset($errors['current']) ? 'is-invalid' : '' ?>" required autocomplete="current-password">
          <div class="invalid-feedback"><?= e($errors['current'] ?? '') ?></div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="new">New password</label>
          <input id="new" name="new" type="password" class="form-control <?= isset($errors['new']) ? 'is-invalid' : '' ?>" required autocomplete="new-password">
          <div class="invalid-feedback"><?= e($errors['new'] ?? '') ?></div>
        </div>
        <div class="mb-3">
          <label class="form-label" for="confirm">Confirm new password</label>
          <input id="confirm" name="confirm" type="password" class="form-control <?= isset($errors['confirm']) ? 'is-invalid' : '' ?>" required autocomplete="new-password">
          <div class="invalid-feedback"><?= e($errors['confirm'] ?? '') ?></div>
        </div>
        <button class="btn btn-outline-success">Change password</button>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
