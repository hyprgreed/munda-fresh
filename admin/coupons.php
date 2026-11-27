<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$errors = [];
$form = ['code' => '', 'type' => 'percent', 'value' => '', 'min_order' => '0', 'expires_at' => '', 'usage_limit' => ''];

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = int_param($_POST['id'] ?? 0);

    if ($action === 'add') {
        foreach ($form as $k => $v) $form[$k] = trim((string) ($_POST[$k] ?? ''));
        $form['code'] = strtoupper($form['code']);

        if (!preg_match('/^[A-Z0-9]{3,30}$/', $form['code'])) $errors['code'] = 'Use 3–30 letters or numbers, no spaces.';
        if (!in_array($form['type'], ['percent', 'fixed'], true)) $errors['type'] = 'Choose a type.';
        if (!is_numeric($form['value']) || $form['value'] <= 0 || ($form['type'] === 'percent' && $form['value'] > 100)) $errors['value'] = 'Enter a value above 0 (max 100 for a percentage).';
        if (!is_numeric($form['min_order']) || $form['min_order'] < 0) $errors['min_order'] = 'Enter 0 or more.';
        if ($form['expires_at'] !== '' && !strtotime($form['expires_at'])) $errors['expires_at'] = 'Enter a valid date.';
        if ($form['usage_limit'] !== '' && filter_var($form['usage_limit'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) $errors['usage_limit'] = 'Enter a whole number, or leave empty for no limit.';
        $dup = $pdo->prepare('SELECT id FROM coupons WHERE code = ?');
        $dup->execute([$form['code']]);
        if ($dup->fetch()) $errors['code'] = 'That code already exists.';

        if (!$errors) {
            $pdo->prepare('INSERT INTO coupons (code, type, value, min_order, expires_at, usage_limit, times_used, is_active) VALUES (?, ?, ?, ?, ?, ?, 0, 1)')
                ->execute([$form['code'], $form['type'], (float) $form['value'], (float) $form['min_order'],
                           $form['expires_at'] !== '' ? date('Y-m-d 23:59:59', strtotime($form['expires_at'])) : null,
                           $form['usage_limit'] !== '' ? (int) $form['usage_limit'] : null]);
            flash('success', 'Coupon ' . $form['code'] . ' created.');
            redirect('admin/coupons.php');
        }
    } elseif ($action === 'toggle') {
        $pdo->prepare('UPDATE coupons SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        flash('success', 'Coupon updated.');
        redirect('admin/coupons.php');
    } elseif ($action === 'delete') {
        $pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([$id]);
        flash('success', 'Coupon deleted.');
        redirect('admin/coupons.php');
    }
}

$coupons = $pdo->query('SELECT * FROM coupons ORDER BY is_active DESC, code')->fetchAll();
$pageTitle = 'Coupons';
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3 mb-4">Discount coupons</h1>
<div class="row g-4">
  <div class="col-xl-8">
    <div class="table-responsive">
      <table class="table align-middle">
        <thead class="table-light"><tr><th>Code</th><th>Discount</th><th>Min. order</th><th>Expires</th><th>Used</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
          <?php foreach ($coupons as $c):
              $expired = $c['expires_at'] && $c['expires_at'] < now(); ?>
            <tr>
              <td><code class="fs-6"><?= e($c['code']) ?></code></td>
              <td><?= $c['type'] === 'percent' ? (float) $c['value'] . '%' : mwk($c['value']) ?></td>
              <td><?= mwk($c['min_order']) ?></td>
              <td class="small"><?= $c['expires_at'] ? e(date('j M Y', strtotime($c['expires_at']))) : 'Never' ?><?= $expired ? ' <span class="badge text-bg-secondary">Expired</span>' : '' ?></td>
              <td><?= (int) $c['times_used'] ?><?= $c['usage_limit'] !== null ? ' / ' . (int) $c['usage_limit'] : '' ?></td>
              <td><?= $c['is_active'] ? '<span class="badge text-bg-success">Active</span>' : '<span class="badge text-bg-secondary">Off</span>' ?></td>
              <td class="text-end text-nowrap">
                <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                  <button class="btn btn-sm btn-outline-secondary"><?= $c['is_active'] ? 'Turn off' : 'Turn on' ?></button></form>
                <form method="post" class="d-inline"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                  <button class="btn btn-sm btn-outline-danger" data-confirm="Delete coupon <?= e($c['code']) ?>?"><i class="bi bi-trash"></i></button></form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="col-xl-4">
    <form method="post" class="card card-body" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="add">
      <h2 class="h5">New coupon</h2>
      <div class="mb-2">
        <label class="form-label" for="code">Code</label>
        <input id="code" name="code" class="form-control text-uppercase <?= isset($errors['code']) ? 'is-invalid' : '' ?>" value="<?= e($form['code']) ?>" required maxlength="30">
        <div class="invalid-feedback"><?= e($errors['code'] ?? '') ?></div>
      </div>
      <div class="row g-2 mb-2">
        <div class="col-6">
          <label class="form-label" for="type">Type</label>
          <select id="type" name="type" class="form-select">
            <option value="percent" <?= $form['type'] === 'percent' ? 'selected' : '' ?>>Percentage</option>
            <option value="fixed" <?= $form['type'] === 'fixed' ? 'selected' : '' ?>>Fixed (MWK)</option>
          </select>
        </div>
        <div class="col-6">
          <label class="form-label" for="value">Value</label>
          <input id="value" name="value" type="number" step="0.01" min="0" class="form-control <?= isset($errors['value']) ? 'is-invalid' : '' ?>" value="<?= e($form['value']) ?>" required>
          <div class="invalid-feedback"><?= e($errors['value'] ?? '') ?></div>
        </div>
      </div>
      <div class="mb-2">
        <label class="form-label" for="min_order">Minimum order (MWK)</label>
        <input id="min_order" name="min_order" type="number" min="0" class="form-control <?= isset($errors['min_order']) ? 'is-invalid' : '' ?>" value="<?= e($form['min_order']) ?>">
        <div class="invalid-feedback"><?= e($errors['min_order'] ?? '') ?></div>
      </div>
      <div class="row g-2 mb-3">
        <div class="col-6">
          <label class="form-label" for="expires_at">Expires</label>
          <input id="expires_at" name="expires_at" type="date" class="form-control <?= isset($errors['expires_at']) ? 'is-invalid' : '' ?>" value="<?= e($form['expires_at']) ?>">
          <div class="invalid-feedback"><?= e($errors['expires_at'] ?? '') ?></div>
        </div>
        <div class="col-6">
          <label class="form-label" for="usage_limit">Usage limit</label>
          <input id="usage_limit" name="usage_limit" type="number" min="1" class="form-control <?= isset($errors['usage_limit']) ? 'is-invalid' : '' ?>" value="<?= e($form['usage_limit']) ?>" placeholder="No limit">
          <div class="invalid-feedback"><?= e($errors['usage_limit'] ?? '') ?></div>
        </div>
      </div>
      <button class="btn btn-success">Create coupon</button>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
