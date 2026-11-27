<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$errors = [];
$editId = int_param($_GET['edit'] ?? 0);

if (is_post()) {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    $id = int_param($_POST['id'] ?? 0);

    if ($action === 'save') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $slug = slugify($name);

        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) $errors['name'] = 'Enter a category name (2–80 characters).';
        if (mb_strlen($description) > 255) $errors['description'] = 'Description can be at most 255 characters.';
        $dup = $pdo->prepare('SELECT id FROM categories WHERE slug = ? AND id <> ?');
        $dup->execute([$slug, $id]);
        if ($dup->fetch()) $errors['name'] = 'A category with this name already exists.';

        if (!$errors) {
            if ($id) {
                $pdo->prepare('UPDATE categories SET name = ?, slug = ?, description = ? WHERE id = ?')->execute([$name, $slug, $description ?: null, $id]);
                flash('success', 'Category updated.');
            } else {
                $pdo->prepare('INSERT INTO categories (name, slug, description) VALUES (?, ?, ?)')->execute([$name, $slug, $description ?: null]);
                flash('success', 'Category added.');
            }
            redirect('admin/categories.php');
        }
        $editId = $id;
    } elseif ($action === 'delete') {
        $count = $pdo->prepare('SELECT COUNT(*) FROM products WHERE category_id = ?');
        $count->execute([$id]);
        if ($count->fetchColumn() > 0) {
            flash('danger', 'This category still has products. Move or delete them first.');
        } else {
            $pdo->prepare('DELETE FROM categories WHERE id = ?')->execute([$id]);
            flash('success', 'Category deleted.');
        }
        redirect('admin/categories.php');
    }
}

$categories = $pdo->query('SELECT c.*, (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count FROM categories c ORDER BY c.name')->fetchAll();
$editing = null;
foreach ($categories as $c) {
    if ((int) $c['id'] === $editId) $editing = $c;
}
$formName = $_POST['name'] ?? ($editing['name'] ?? '');
$formDesc = $_POST['description'] ?? ($editing['description'] ?? '');

$pageTitle = 'Categories';
require __DIR__ . '/includes/header.php';
?>

<h1 class="h3 mb-4">Categories</h1>
<div class="row g-4">
  <div class="col-lg-7">
    <div class="table-responsive">
      <table class="table align-middle">
        <thead class="table-light"><tr><th>Name</th><th>Description</th><th class="text-center">Products</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
          <?php foreach ($categories as $c): ?>
            <tr class="<?= $editing && $editing['id'] == $c['id'] ? 'table-warning' : '' ?>">
              <td class="fw-semibold"><?= e($c['name']) ?></td>
              <td class="small text-muted"><?= e($c['description']) ?></td>
              <td class="text-center"><?= (int) $c['product_count'] ?></td>
              <td class="text-end text-nowrap">
                <a href="<?= url('admin/categories.php?edit=' . (int) $c['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i></a>
                <form method="post" class="d-inline">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                  <button class="btn btn-sm btn-outline-danger" data-confirm="Delete the category <?= e($c['name']) ?>?" <?= $c['product_count'] > 0 ? 'disabled title="Has products"' : '' ?>><i class="bi bi-trash"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="col-lg-5">
    <form method="post" class="card card-body" novalidate>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save">
      <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>">
      <h2 class="h5"><?= $editing ? 'Edit category' : 'Add a category' ?></h2>
      <div class="mb-3">
        <label for="name" class="form-label">Name</label>
        <input id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" value="<?= e($formName) ?>" required maxlength="80">
        <div class="invalid-feedback"><?= e($errors['name'] ?? '') ?></div>
      </div>
      <div class="mb-3">
        <label for="description" class="form-label">Description</label>
        <textarea id="description" name="description" class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>" rows="3" maxlength="255"><?= e($formDesc) ?></textarea>
        <div class="invalid-feedback"><?= e($errors['description'] ?? '') ?></div>
      </div>
      <div class="d-flex gap-2">
        <button class="btn btn-success"><?= $editing ? 'Save changes' : 'Add category' ?></button>
        <?php if ($editing): ?><a href="<?= url('admin/categories.php') ?>" class="btn btn-link">Cancel</a><?php endif; ?>
      </div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
