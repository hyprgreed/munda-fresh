<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

$id = int_param($_GET['id'] ?? 0);
$product = null;
if ($id) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $product = $stmt->fetch();
    if (!$product) {
        flash('danger', 'Product not found.');
        redirect('admin/products.php');
    }
}

$form = $product ?: [
    'name' => '', 'category_id' => '', 'description' => '', 'price' => '', 'unit' => '',
    'stock' => 0, 'low_stock_threshold' => 5, 'is_active' => 1, 'image' => null,
];
$errors = [];
$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();

/**
 * Validate and save an uploaded image. Returns the relative path, or null if nothing was uploaded.
 * Checks the real file type (not the file name), limits the size, and gives it a random name.
 * If the GD extension is available, the image is resized to max 800px and saved as WebP to keep pages fast.
 */
function save_product_image(array $file, array &$errors): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK) { $errors['image'] = 'The image could not be uploaded (error ' . (int) $file['error'] . ').'; return null; }
    if ($file['size'] > 2 * 1024 * 1024)  { $errors['image'] = 'The image must be smaller than 2 MB.'; return null; }

    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $info = @getimagesize($file['tmp_name']);
    $mime = class_exists('finfo') ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : ($info['mime'] ?? '');
    if (!isset($allowed[$mime]) || !$info) {
        $errors['image'] = 'Only JPG, PNG or WebP images are allowed.';
        return null;
    }

    $dir = ROOT_PATH . '/uploads/products';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    $name = bin2hex(random_bytes(8));

    if (function_exists('imagecreatefromstring') && function_exists('imagewebp')) {
        $src = imagecreatefromstring(file_get_contents($file['tmp_name']));
        if ($src) {
            $w = imagesx($src); $h = imagesy($src);
            $scale = min(1, 800 / max($w, $h));
            $dst = imagecreatetruecolor((int) round($w * $scale), (int) round($h * $scale));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), $w, $h);
            imagewebp($dst, "$dir/$name.webp", 80);
            imagedestroy($src); imagedestroy($dst);
            return "uploads/products/$name.webp";
        }
    }
    // No GD: keep the original file
    $path = "uploads/products/$name." . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], ROOT_PATH . '/' . $path)) {
        $errors['image'] = 'Could not save the image. Check that the uploads/products folder is writable.';
        return null;
    }
    return $path;
}

if (is_post()) {
    verify_csrf();
    $form['name']        = trim((string) ($_POST['name'] ?? ''));
    $form['category_id'] = int_param($_POST['category_id'] ?? 0);
    $form['description'] = trim((string) ($_POST['description'] ?? ''));
    $form['price']       = trim((string) ($_POST['price'] ?? ''));
    $form['unit']        = trim((string) ($_POST['unit'] ?? ''));
    $form['stock']       = trim((string) ($_POST['stock'] ?? ''));
    $form['low_stock_threshold'] = trim((string) ($_POST['low_stock_threshold'] ?? ''));
    $form['is_active']   = !empty($_POST['is_active']) ? 1 : 0;

    if (mb_strlen($form['name']) < 2 || mb_strlen($form['name']) > 120) $errors['name'] = 'Enter a product name (2–120 characters).';
    if (!in_array($form['category_id'], array_map('intval', array_column($categories, 'id')), true)) $errors['category_id'] = 'Choose a category.';
    if (!is_numeric($form['price']) || $form['price'] < 0 || $form['price'] > 10000000) $errors['price'] = 'Enter a valid price in MWK.';
    if ($form['unit'] === '' || mb_strlen($form['unit']) > 40) $errors['unit'] = 'Enter the selling unit, e.g. "1 kg" or "bunch".';
    if (filter_var($form['stock'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) $errors['stock'] = 'Stock must be a whole number, 0 or more.';
    if (filter_var($form['low_stock_threshold'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) $errors['low_stock_threshold'] = 'Enter a whole number, 0 or more.';

    // Unique slug from the name
    $slug = slugify($form['name']);
    $check = $pdo->prepare('SELECT id FROM products WHERE slug = ? AND id <> ?');
    $check->execute([$slug, $id]);
    if ($check->fetch()) $errors['name'] = 'Another product already has this name.';

    $newImage = $errors ? null : save_product_image($_FILES['image'] ?? [], $errors);

    if (!$errors) {
        $image = $newImage ?? $form['image'];
        $values = [$form['category_id'], $form['name'], $slug, $form['description'], (float) $form['price'], $form['unit'],
                   (int) $form['stock'], (int) $form['low_stock_threshold'], $image, $form['is_active'], now()];
        if ($id) {
            $pdo->prepare('UPDATE products SET category_id = ?, name = ?, slug = ?, description = ?, price = ?, unit = ?, stock = ?,
                           low_stock_threshold = ?, image = ?, is_active = ?, updated_at = ? WHERE id = ?')
                ->execute([...$values, $id]);
            if ($newImage && $product['image'] && str_starts_with($product['image'], 'uploads/products/')) {
                @unlink(ROOT_PATH . '/' . $product['image']);
            }
            flash('success', $form['name'] . ' was updated.');
        } else {
            $pdo->prepare('INSERT INTO products (category_id, name, slug, description, price, unit, stock, low_stock_threshold, image, is_active, updated_at, created_at)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([...$values, now()]);
            flash('success', $form['name'] . ' was added.');
        }
        redirect('admin/products.php');
    }
}

$pageTitle = $id ? 'Edit product' : 'Add product';
require __DIR__ . '/includes/header.php';
?>

<a href="<?= url('admin/products.php') ?>" class="small"><i class="bi bi-arrow-left"></i> Back to products</a>
<h1 class="h3 my-3"><?= e($pageTitle) ?></h1>

<?php if ($errors): ?><div class="alert alert-danger">Please fix the highlighted fields.</div><?php endif; ?>

<form method="post" enctype="multipart/form-data" class="row g-4" novalidate>
  <?= csrf_field() ?>
  <div class="col-lg-8">
    <div class="card card-body">
      <div class="row g-3">
        <div class="col-md-8">
          <label class="form-label" for="name">Product name</label>
          <input id="name" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>" value="<?= e($form['name']) ?>" required maxlength="120">
          <div class="invalid-feedback"><?= e($errors['name'] ?? '') ?></div>
        </div>
        <div class="col-md-4">
          <label class="form-label" for="category_id">Category</label>
          <select id="category_id" name="category_id" class="form-select <?= isset($errors['category_id']) ? 'is-invalid' : '' ?>" required>
            <option value="">Choose…</option>
            <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= (int) $form['category_id'] === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
          </select>
          <div class="invalid-feedback"><?= e($errors['category_id'] ?? '') ?></div>
        </div>
        <div class="col-12">
          <label class="form-label" for="description">Description</label>
          <textarea id="description" name="description" rows="4" class="form-control"><?= e($form['description']) ?></textarea>
        </div>
        <div class="col-md-4">
          <label class="form-label" for="price">Price (MWK)</label>
          <input id="price" name="price" type="number" step="0.01" min="0" class="form-control <?= isset($errors['price']) ? 'is-invalid' : '' ?>" value="<?= e($form['price']) ?>" required>
          <div class="invalid-feedback"><?= e($errors['price'] ?? '') ?></div>
        </div>
        <div class="col-md-4">
          <label class="form-label" for="unit">Selling unit</label>
          <input id="unit" name="unit" class="form-control <?= isset($errors['unit']) ? 'is-invalid' : '' ?>" value="<?= e($form['unit']) ?>" required placeholder="e.g. 1 kg" maxlength="40">
          <div class="invalid-feedback"><?= e($errors['unit'] ?? '') ?></div>
        </div>
        <div class="col-md-2 col-6">
          <label class="form-label" for="stock">Stock</label>
          <input id="stock" name="stock" type="number" min="0" class="form-control <?= isset($errors['stock']) ? 'is-invalid' : '' ?>" value="<?= e($form['stock']) ?>" required>
          <div class="invalid-feedback"><?= e($errors['stock'] ?? '') ?></div>
        </div>
        <div class="col-md-2 col-6">
          <label class="form-label" for="low_stock_threshold">Alert at</label>
          <input id="low_stock_threshold" name="low_stock_threshold" type="number" min="0" class="form-control <?= isset($errors['low_stock_threshold']) ? 'is-invalid' : '' ?>" value="<?= e($form['low_stock_threshold']) ?>" required>
          <div class="invalid-feedback"><?= e($errors['low_stock_threshold'] ?? '') ?></div>
        </div>
        <div class="col-12 form-check form-switch ms-2">
          <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" <?= $form['is_active'] ? 'checked' : '' ?>>
          <label class="form-check-label" for="is_active">Visible in the shop</label>
        </div>
      </div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card card-body">
      <label class="form-label" for="image">Product image</label>
      <img src="<?= e(product_image($form['image'])) ?>" alt="Current image" class="img-fluid rounded mb-2" id="image-preview">
      <input id="image" name="image" type="file" accept="image/jpeg,image/png,image/webp" class="form-control <?= isset($errors['image']) ? 'is-invalid' : '' ?>">
      <div class="invalid-feedback"><?= e($errors['image'] ?? '') ?></div>
      <div class="form-text">JPG, PNG or WebP, up to 2 MB. Large images are resized automatically.</div>
    </div>
    <button class="btn btn-success btn-lg w-100 mt-3"><?= $id ? 'Save changes' : 'Add product' ?></button>
  </div>
</form>

<script>
  // Show a preview of the chosen image before uploading
  document.getElementById('image').addEventListener('change', function () {
    if (this.files[0]) document.getElementById('image-preview').src = URL.createObjectURL(this.files[0]);
  });
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
