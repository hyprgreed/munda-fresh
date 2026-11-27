<?php
require_once __DIR__ . '/includes/bootstrap.php';

// ---------- Read and validate the filters from the URL ----------
$q        = trim((string) ($_GET['q'] ?? ''));
$category = trim((string) ($_GET['category'] ?? ''));
$min      = ($_GET['min'] ?? '') !== '' ? max(0, (float) $_GET['min']) : null;
$max      = ($_GET['max'] ?? '') !== '' ? max(0, (float) $_GET['max']) : null;
$inStock  = !empty($_GET['in_stock']);
$sort     = $_GET['sort'] ?? 'popular';
$page     = max(1, int_param($_GET['page'] ?? 1, 1));

$sorts = [
    'popular'    => ['Most popular', 'COALESCE(s.sold, 0) DESC, p.name'],
    'newest'     => ['Newest', 'p.created_at DESC, p.id DESC'],
    'price_asc'  => ['Price: low to high', 'p.price ASC'],
    'price_desc' => ['Price: high to low', 'p.price DESC'],
    'rating'     => ['Best rated', 'avg_rating DESC, review_count DESC'],
    'name'       => ['Name A–Z', 'p.name ASC'],
];
if (!isset($sorts[$sort])) $sort = 'popular';

// ---------- Build the WHERE clause with placeholders (no user input in SQL text) ----------
$where  = ['p.is_active = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(p.name LIKE ? OR p.description LIKE ? OR c.name LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if ($category !== '') {
    $where[] = 'c.slug = ?';
    $params[] = $category;
}
if ($min !== null) { $where[] = 'p.price >= ?'; $params[] = $min; }
if ($max !== null) { $where[] = 'p.price <= ?'; $params[] = $max; }
if ($inStock)      { $where[] = 'p.stock > 0'; }

$soldJoin = " LEFT JOIN (SELECT oi.product_id, SUM(oi.quantity) AS sold
                         FROM order_items oi JOIN orders o ON o.id = oi.order_id
                         WHERE o.payment_status = 'paid' GROUP BY oi.product_id) s ON s.product_id = p.id ";
$whereSql = ' WHERE ' . implode(' AND ', $where);

// Count for pagination
$countStmt = $pdo->prepare('SELECT COUNT(*) FROM products p JOIN categories c ON c.id = p.category_id' . $whereSql);
$countStmt->execute($params);
$total = (int) $countStmt->fetchColumn();
$pages = max(1, (int) ceil($total / PRODUCTS_PER_PAGE));
$page  = min($page, $pages);
$offset = ($page - 1) * PRODUCTS_PER_PAGE;

$stmt = $pdo->prepare(product_select_sql() . $soldJoin . $whereSql .
    ' ORDER BY ' . $sorts[$sort][1] . ' LIMIT ' . PRODUCTS_PER_PAGE . ' OFFSET ' . $offset);
$stmt->execute($params);
$products = $stmt->fetchAll();

$categories = $pdo->query('SELECT name, slug FROM categories ORDER BY name')->fetchAll();
$currentCategory = null;
foreach ($categories as $c) {
    if ($c['slug'] === $category) $currentCategory = $c;
}

/** Link to the same page with some filters changed. */
function shop_link(array $changes): string
{
    $params = array_merge($_GET, $changes);
    $params = array_filter($params, fn($v) => $v !== null && $v !== '');
    return url('shop.php' . ($params ? '?' . http_build_query($params) : ''));
}

$wish = wishlist_ids();
$pageTitle = $currentCategory ? $currentCategory['name'] : ($q !== '' ? 'Search: ' . $q : 'Shop');
require __DIR__ . '/includes/header.php';
?>

<div class="container my-4">
  <nav aria-label="breadcrumb">
    <ol class="breadcrumb">
      <li class="breadcrumb-item"><a href="<?= url('index.php') ?>">Home</a></li>
      <li class="breadcrumb-item <?= $currentCategory ? '' : 'active' ?>"><?= $currentCategory ? '<a href="' . url('shop.php') . '">Shop</a>' : 'Shop' ?></li>
      <?php if ($currentCategory): ?><li class="breadcrumb-item active"><?= e($currentCategory['name']) ?></li><?php endif; ?>
    </ol>
  </nav>

  <div class="row g-4">
    <!-- Filters -->
    <aside class="col-lg-3">
      <button class="btn btn-outline-success w-100 d-lg-none mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#filters" aria-expanded="false" aria-controls="filters">
        <i class="bi bi-funnel"></i> Filters
      </button>
      <div class="collapse d-lg-block" id="filters">
        <form method="get" action="<?= url('shop.php') ?>" class="card card-body filter-card">
          <h2 class="h6">Search</h2>
          <input type="search" name="q" value="<?= e($q) ?>" class="form-control mb-3" placeholder="Keyword">

          <h2 class="h6">Category</h2>
          <select name="category" class="form-select mb-3">
            <option value="">All categories</option>
            <?php foreach ($categories as $c): ?>
              <option value="<?= e($c['slug']) ?>" <?= $c['slug'] === $category ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
          </select>

          <h2 class="h6">Price (MWK)</h2>
          <div class="d-flex gap-2 mb-3">
            <input type="number" name="min" min="0" step="100" value="<?= e($min ?? '') ?>" class="form-control" placeholder="Min" aria-label="Minimum price">
            <input type="number" name="max" min="0" step="100" value="<?= e($max ?? '') ?>" class="form-control" placeholder="Max" aria-label="Maximum price">
          </div>

          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="in_stock" value="1" id="in_stock" <?= $inStock ? 'checked' : '' ?>>
            <label class="form-check-label" for="in_stock">In stock only</label>
          </div>

          <input type="hidden" name="sort" value="<?= e($sort) ?>">
          <button class="btn btn-success w-100">Apply filters</button>
          <a href="<?= url('shop.php') ?>" class="btn btn-link w-100 mt-1">Clear all</a>
        </form>
      </div>
    </aside>

    <!-- Results -->
    <section class="col-lg-9">
      <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h1 class="h4 mb-0"><?= e($pageTitle) ?> <small class="text-muted fs-6">(<?= $total ?> product<?= $total === 1 ? '' : 's' ?>)</small></h1>
        <form method="get" action="<?= url('shop.php') ?>" class="d-flex align-items-center gap-2">
          <?php foreach ($_GET as $k => $v): if ($k === 'sort' || $k === 'page' || !is_string($v)) continue; ?>
            <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
          <?php endforeach; ?>
          <label for="sort" class="small text-muted text-nowrap">Sort by</label>
          <select name="sort" id="sort" class="form-select form-select-sm" onchange="this.form.submit()">
            <?php foreach ($sorts as $key => [$label]): ?>
              <option value="<?= $key ?>" <?= $key === $sort ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      </div>

      <?php if (!$products): ?>
        <div class="text-center py-5 border rounded bg-light">
          <div class="display-4">🔍</div>
          <h2 class="h5">No products match your search</h2>
          <p class="text-muted">Try a different keyword or remove some filters.</p>
          <a href="<?= url('shop.php') ?>" class="btn btn-success">Show all products</a>
        </div>
      <?php else: ?>
        <div class="row g-3">
          <?php foreach ($products as $p): ?>
            <div class="col-6 col-md-4"><?php include __DIR__ . '/includes/product_card.php'; ?></div>
          <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
          <nav class="mt-4" aria-label="Product pages">
            <ul class="pagination justify-content-center">
              <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="<?= shop_link(['page' => $page - 1]) ?>">Previous</a></li>
              <?php for ($i = 1; $i <= $pages; $i++): ?>
                <li class="page-item <?= $i === $page ? 'active' : '' ?>"><a class="page-link" href="<?= shop_link(['page' => $i]) ?>"><?= $i ?></a></li>
              <?php endfor; ?>
              <li class="page-item <?= $page >= $pages ? 'disabled' : '' ?>"><a class="page-link" href="<?= shop_link(['page' => $page + 1]) ?>">Next</a></li>
            </ul>
          </nav>
        <?php endif; ?>
      <?php endif; ?>
    </section>
  </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
