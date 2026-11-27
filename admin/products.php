<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_admin();

// ---------- Delete a product ----------
if (is_post() && ($_POST['action'] ?? '') === 'delete') {
    verify_csrf();
    $id = int_param($_POST['id'] ?? 0);
    $stmt = $pdo->prepare('SELECT name, image FROM products WHERE id = ?');
    $stmt->execute([$id]);
    if ($product = $stmt->fetch()) {
        // Past orders keep the product name and price (order_items.product_id becomes NULL).
        $pdo->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);
        if ($product['image'] && str_starts_with($product['image'], 'uploads/products/')) {
            @unlink(ROOT_PATH . '/' . $product['image']);
        }
        flash('success', $product['name'] . ' was deleted.');
    }
    redirect('admin/products.php');
}

// ---------- List with search and filters ----------
$q      = trim((string) ($_GET['q'] ?? ''));
$cat    = int_param($_GET['category'] ?? 0);
$filter = $_GET['filter'] ?? '';

$where = ['1 = 1'];
$params = [];
if ($q !== '')          { $where[] = 'p.name LIKE ?'; $params[] = "%$q%"; }
if ($cat > 0)           { $where[] = 'p.category_id = ?'; $params[] = $cat; }
if ($filter === 'low')  { $where[] = 'p.stock <= p.low_stock_threshold'; }
if ($filter === 'hidden') { $where[] = 'p.is_active = 0'; }

$stmt = $pdo->prepare('SELECT p.*, c.name AS category_name FROM products p JOIN categories c ON c.id = p.category_id WHERE ' . implode(' AND ', $where) . ' ORDER BY p.name');
$stmt->execute($params);
$products = $stmt->fetchAll();
$categories = $pdo->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();

$pageTitle = 'Products';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Products <small class="text-muted fs-6">(<?= count($products) ?>)</small></h1>
  <a href="<?= url('admin/product_form.php') ?>" class="btn btn-success"><i class="bi bi-plus-lg"></i> Add product</a>
</div>

<form class="row g-2 mb-3" method="get">
  <div class="col-sm-4"><input type="search" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Search by name" aria-label="Search products"></div>
  <div class="col-sm-3">
    <select name="category" class="form-select" aria-label="Category">
      <option value="">All categories</option>
      <?php foreach ($categories as $c): ?><option value="<?= (int) $c['id'] ?>" <?= $cat === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
    </select>
  </div>
  <div class="col-sm-3">
    <select name="filter" class="form-select" aria-label="Show">
      <option value="">All products</option>
      <option value="low" <?= $filter === 'low' ? 'selected' : '' ?>>Low stock only</option>
      <option value="hidden" <?= $filter === 'hidden' ? 'selected' : '' ?>>Hidden only</option>
    </select>
  </div>
  <div class="col-sm-2"><button class="btn btn-outline-success w-100">Filter</button></div>
</form>

<div class="table-responsive">
  <table class="table align-middle">
    <thead class="table-light"><tr><th></th><th>Name</th><th>Category</th><th class="text-end">Price</th><th class="text-center">Stock</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
    <tbody>
      <?php if (!$products): ?><tr><td colspan="7" class="text-center text-muted py-4">No products found.</td></tr><?php endif; ?>
      <?php foreach ($products as $p): ?>
        <tr>
          <td><img src="<?= e(product_image($p['image'])) ?>" alt="" class="thumb"></td>
          <td><strong><?= e($p['name']) ?></strong><div class="small text-muted">per <?= e($p['unit']) ?></div></td>
          <td><?= e($p['category_name']) ?></td>
          <td class="text-end"><?= mwk($p['price']) ?></td>
          <td class="text-center">
            <?php if ($p['stock'] <= $p['low_stock_threshold']): ?>
              <span class="badge <?= $p['stock'] == 0 ? 'bg-danger' : 'bg-warning text-dark' ?>" title="Alert level <?= (int) $p['low_stock_threshold'] ?>"><?= (int) $p['stock'] ?></span>
            <?php else: ?><?= (int) $p['stock'] ?><?php endif; ?>
          </td>
          <td><?= $p['is_active'] ? '<span class="badge text-bg-success">Visible</span>' : '<span class="badge text-bg-secondary">Hidden</span>' ?></td>
          <td class="text-end text-nowrap">
            <a href="<?= url('admin/product_form.php?id=' . (int) $p['id']) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-pencil"></i> Edit</a>
            <form method="post" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
              <button class="btn btn-sm btn-outline-danger" data-confirm="Delete <?= e($p['name']) ?>? This cannot be undone. (Tip: you can hide it instead.)"><i class="bi bi-trash"></i></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
