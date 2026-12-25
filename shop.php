<?php
declare(strict_types=1);
$pageTitle = 'Shop — TRUNK';
require __DIR__ . '/includes/header.php';
require_once __DIR__ . '/includes/product_helpers.php';

$opts = [
    'category' => trim((string) ($_GET['category'] ?? '')),
    'q' => trim((string) ($_GET['q'] ?? '')),
    'gender' => trim((string) ($_GET['gender'] ?? '')),
    'type' => trim((string) ($_GET['type'] ?? '')),
    'min_price' => trim((string) ($_GET['min_price'] ?? '')),
    'max_price' => trim((string) ($_GET['max_price'] ?? '')),
    'on_sale' => !empty($_GET['on_sale']) ? '1' : '',
    'sort' => trim((string) ($_GET['sort'] ?? 'newest')),
    'page' => max(1, (int) ($_GET['page'] ?? 1)),
    'per_page' => 24,
];

$categories = get_categories();
$catById = [];
$catBySlug = [];
$parentCats = [];
$childrenByParent = [];

foreach ($categories as $c) {
    $cid = (int) $c['category_id'];
    $catById[$cid] = $c;
    $catBySlug[(string) $c['slug']] = $c;
    if (empty($c['parent_id'])) {
        $parentCats[] = $c;
    } else {
        $childrenByParent[(int) $c['parent_id']][] = $c;
    }
}

$selectedCat = $opts['category'] !== '' ? ($catBySlug[$opts['category']] ?? null) : null;
$selectedParent = null;
$selectedChildren = [];
$filterCategoryIds = [];

if ($selectedCat) {
    $selId = (int) $selectedCat['category_id'];
    $queue = [$selId];
    while ($queue) {
        $curr = array_shift($queue);
        if (!in_array($curr, $filterCategoryIds, true)) {
            $filterCategoryIds[] = $curr;
        }
        foreach ($childrenByParent[$curr] ?? [] as $childRow) {
            $cid = (int) $childRow['category_id'];
            if (!in_array($cid, $filterCategoryIds, true)) {
                $queue[] = $cid;
            }
        }
    }
    if (!empty($selectedCat['parent_id']) && isset($catById[(int) $selectedCat['parent_id']])) {
        $selectedParent = $catById[(int) $selectedCat['parent_id']];
        $selectedChildren = $childrenByParent[$selId] ?: ($childrenByParent[(int) $selectedParent['category_id']] ?? []);
    } else {
        $selectedChildren = $childrenByParent[$selId] ?? [];
    }
}

function search_shop_products(array $opts, array $filterCategoryIds): array
{
    if (empty($filterCategoryIds)) {
        return search_products_paginated($opts);
    }

    $where = ['p.is_active = 1', 'p.approval_status = "approved"', 'c.is_active = 1'];
    $params = [];

    $inPlaceholders = [];
    foreach (array_values($filterCategoryIds) as $idx => $cid) {
        $key = ':cat_id_' . $idx;
        $inPlaceholders[] = $key;
        $params[$key] = (int) $cid;
    }
    $where[] = 'c.category_id IN (' . implode(',', $inPlaceholders) . ')';

    if (!empty($opts['q'])) {
        $where[] = '(p.name LIKE :q1 OR p.description LIKE :q2 OR p.sku LIKE :q3)';
        $like = '%' . (string) $opts['q'] . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
    }
    if (!empty($opts['gender']) && in_array($opts['gender'], ['men', 'women', 'unisex'], true)) {
        $where[] = 'p.gender = :gender';
        $params[':gender'] = (string) $opts['gender'];
    }
    if (!empty($opts['type']) && $opts['type'] === 'wholesale') {
        $where[] = '(p.is_wholesale = 1 OR c.category_type = "wholesale")';
    } elseif (!empty($opts['type']) && $opts['type'] === 'retail') {
        $where[] = 'c.category_type IN ("retail", "both")';
    }
    if (isset($opts['min_price']) && $opts['min_price'] !== '' && $opts['min_price'] !== null) {
        $where[] = 'COALESCE(p.offer_price_npr, p.price_npr) >= :min_price';
        $params[':min_price'] = (float) $opts['min_price'];
    }
    if (isset($opts['max_price']) && $opts['max_price'] !== '' && $opts['max_price'] !== null) {
        $where[] = 'COALESCE(p.offer_price_npr, p.price_npr) <= :max_price';
        $params[':max_price'] = (float) $opts['max_price'];
    }
    if (!empty($opts['on_sale'])) {
        $today = ktm_today();
        $where[] = 'p.offer_price_npr IS NOT NULL AND p.offer_price_npr < p.price_npr AND (p.offer_start IS NULL OR p.offer_start <= :t1) AND (p.offer_end IS NULL OR p.offer_end >= :t2)';
        $params[':t1'] = $today;
        $params[':t2'] = $today;
    }

    $whereSql = implode(' AND ', $where);
    $sortMap = [
        'newest' => 'p.product_id DESC',
        'price_asc' => 'COALESCE(p.offer_price_npr, p.price_npr) ASC',
        'price_desc' => 'COALESCE(p.offer_price_npr, p.price_npr) DESC',
        'name_asc' => 'p.name ASC',
        'popular' => '(SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = "approved") DESC, p.product_id DESC',
    ];
    $sort = $sortMap[$opts['sort'] ?? 'newest'] ?? $sortMap['newest'];

    $perPage = max(1, min(48, (int) ($opts['per_page'] ?? 24)));
    $page = max(1, (int) ($opts['page'] ?? 1));
    $offset = ($page - 1) * $perPage;

    $pdo = db();
    $cStmt = $pdo->prepare("SELECT COUNT(*) FROM products p JOIN categories c ON c.category_id = p.category_id WHERE {$whereSql}");
    $cStmt->execute($params);
    $total = (int) $cStmt->fetchColumn();
    $pages = max(1, (int) ceil($total / $perPage));
    if ($page > $pages) {
        $page = $pages;
        $offset = ($page - 1) * $perPage;
    }

    $sql = "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                   (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                    WHERE pi.product_id = p.product_id
                    ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.image_id ASC LIMIT 1) AS primary_image,
                   (SELECT AVG(r.rating) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = 'approved') AS avg_rating,
                   (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = 'approved') AS review_count
            FROM products p
            JOIN categories c ON c.category_id = p.category_id
            WHERE {$whereSql}
            ORDER BY {$sort}
            LIMIT :limit OFFSET :offset";
    $stmt = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $stmt->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmt->execute();

    return [
        'products' => $stmt->fetchAll(),
        'total' => $total,
        'pages' => $pages,
        'page' => $page,
        'per_page' => $perPage,
    ];
}

$result = search_shop_products($opts, $filterCategoryIds);

function build_shop_qs(array $overrides = []): string
{
    $base = $_GET;
    foreach ($overrides as $k => $v) {
        if ($v === null || $v === '') {
            unset($base[$k]);
        } else {
            $base[$k] = $v;
        }
    }
    $qs = http_build_query($base);
    return $qs !== '' ? '?' . $qs : 'shop.php';
}
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4">
    <div class="row g-4">
      <aside class="col-lg-3">
        <form method="get" action="shop.php" class="bg-white border rounded-4 p-3 p-md-4 shadow-sm sticky-top" style="top:84px;">
          <input type="hidden" name="sort" value="<?= e($opts['sort']) ?>">
          <h2 class="h6 fw-bold mb-3"><i class="bi bi-funnel me-1" style="color:var(--trunk-emerald);"></i>Filters</h2>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Search</label>
            <input type="search" name="q" value="<?= e($opts['q']) ?>" placeholder="Name, SKU..." class="form-control form-control-sm rounded-3">
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Category</label>
            <select name="category" class="form-select form-select-sm rounded-3">
              <option value="">All Categories</option>
              <?php foreach ($parentCats as $pc): ?>
                <option value="<?= e($pc['slug']) ?>" <?= $opts['category'] === $pc['slug'] ? 'selected' : '' ?>><?= e($pc['name']) ?></option>
                <?php foreach ($childrenByParent[(int) $pc['category_id']] ?? [] as $cc): ?>
                  <option value="<?= e($cc['slug']) ?>" <?= $opts['category'] === $cc['slug'] ? 'selected' : '' ?>>&nbsp;&nbsp;&rsaquo; <?= e($cc['name']) ?></option>
                <?php endforeach; ?>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Order Type</label>
            <select name="type" class="form-select form-select-sm rounded-3">
              <option value="">All (Retail &amp; Wholesale)</option>
              <option value="retail" <?= $opts['type'] === 'retail' ? 'selected' : '' ?>>Retail</option>
              <option value="wholesale" <?= $opts['type'] === 'wholesale' ? 'selected' : '' ?>>Wholesale</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Gender</label>
            <select name="gender" class="form-select form-select-sm rounded-3">
              <option value="">All</option>
              <option value="unisex" <?= $opts['gender'] === 'unisex' ? 'selected' : '' ?>>Unisex</option>
              <option value="women" <?= $opts['gender'] === 'women' ? 'selected' : '' ?>>Women</option>
              <option value="men" <?= $opts['gender'] === 'men' ? 'selected' : '' ?>>Men</option>
            </select>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Price Range (NPR)</label>
            <div class="d-flex gap-2">
              <input type="number" name="min_price" value="<?= e($opts['min_price']) ?>" placeholder="Min" class="form-control form-control-sm rounded-3">
              <input type="number" name="max_price" value="<?= e($opts['max_price']) ?>" placeholder="Max" class="form-control form-control-sm rounded-3">
            </div>
          </div>

          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="on_sale" value="1" id="onSaleChk" <?= $opts['on_sale'] ? 'checked' : '' ?>>
            <label class="form-check-label small" for="onSaleChk">On Sale Only</label>
          </div>

          <button type="submit" class="btn btn-trunk btn-sm w-100">Apply Filters</button>
          <a href="shop.php" class="btn btn-link btn-sm w-100 mt-1 text-decoration-none">Reset All</a>
        </form>
      </aside>

      <div class="col-lg-9">
        <?php if ($selectedCat): ?>
          <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm mb-4">
            <nav aria-label="breadcrumb" class="mb-2">
              <ol class="breadcrumb small mb-0">
                <li class="breadcrumb-item"><a href="shop.php" class="text-decoration-none">All Products</a></li>
                <?php if ($selectedParent): ?>
                  <li class="breadcrumb-item"><a href="shop.php?category=<?= urlencode((string) $selectedParent['slug']) ?>" class="text-decoration-none"><?= e($selectedParent['name']) ?></a></li>
                <?php endif; ?>
                <li class="breadcrumb-item active" aria-current="page"><?= e($selectedCat['name']) ?></li>
              </ol>
            </nav>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
              <div>
                <h1 class="h3 fw-bold mb-1"><?= e($selectedCat['name']) ?></h1>
                <?php if (!empty($selectedCat['short_description'])): ?>
                  <p class="text-muted small mb-0"><?= e($selectedCat['short_description']) ?></p>
                <?php endif; ?>
              </div>
              <?php if (!empty($selectedCat['banner_path'])): ?>
                <img src="<?= e($selectedCat['banner_path']) ?>" alt="<?= e($selectedCat['name']) ?>" class="rounded-3 border" style="height:68px;width:140px;object-fit:cover;">
              <?php endif; ?>
            </div>
            <?php if ($selectedChildren): ?>
              <div class="d-flex flex-wrap gap-2 mt-3 pt-3 border-top">
                <?php if ($selectedParent): ?>
                  <a href="<?= e(build_shop_qs(['category' => $selectedParent['slug'], 'page' => 1])) ?>" class="btn btn-sm btn-trunk-outline rounded-pill py-1 px-3">All <?= e($selectedParent['name']) ?></a>
                <?php else: ?>
                  <a href="<?= e(build_shop_qs(['category' => $selectedCat['slug'], 'page' => 1])) ?>" class="btn btn-sm btn-trunk rounded-pill py-1 px-3">All <?= e($selectedCat['name']) ?></a>
                <?php endif; ?>
                <?php foreach ($selectedChildren as $sc): ?>
                  <a href="<?= e(build_shop_qs(['category' => $sc['slug'], 'page' => 1])) ?>" class="btn btn-sm <?= $opts['category'] === $sc['slug'] ? 'btn-trunk' : 'btn-trunk-outline' ?> rounded-pill py-1 px-3">
                    <?= e($sc['name']) ?>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
          <div>
            <?php if (!$selectedCat): ?>
              <h1 class="h3 fw-bold mb-0">Shop <span class="text-trunk-gradient">TRUNK</span></h1>
            <?php endif; ?>
            <small class="text-muted"><?= $result['total'] ?> product<?= $result['total'] === 1 ? '' : 's' ?> found (Page <?= $result['page'] ?> of <?= $result['pages'] ?>)</small>
          </div>

          <div class="d-flex align-items-center gap-2">
            <label class="small text-muted">Sort:</label>
            <select class="form-select form-select-sm rounded-pill" style="width:auto;" onchange="location.href=this.value">
              <?php
                $sorts = [
                    'newest' => 'Newest',
                    'price_asc' => 'Price: Low to High',
                    'price_desc' => 'Price: High to Low',
                    'name_asc' => 'Name: A to Z',
                    'popular' => 'Most Reviewed',
                ];
                foreach ($sorts as $sk => $sl):
              ?>
                <option value="<?= e(build_shop_qs(['sort' => $sk, 'page' => 1])) ?>" <?= $opts['sort'] === $sk ? 'selected' : '' ?>><?= e($sl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <?php if (!$result['products']): ?>
          <div class="bg-white border rounded-4 p-5 text-center shadow-sm">
            <i class="bi bi-search fs-1 text-muted"></i>
            <h2 class="h5 fw-bold mt-3">No matching products</h2>
            <p class="text-muted small mb-3">Try clearing your filters or searching another keyword.</p>
            <a href="shop.php" class="btn btn-trunk-outline btn-sm">Reset Filters</a>
          </div>
        <?php else: ?>
          <div class="product-grid">
            <?php foreach ($result['products'] as $p): ?>
              <?= render_product_card($p) ?>
            <?php endforeach; ?>
          </div>

          <?php if ($result['pages'] > 1): ?>
            <nav class="mt-4" aria-label="Product pagination">
              <ul class="pagination justify-content-center">
                <li class="page-item <?= $result['page'] <= 1 ? 'disabled' : '' ?>">
                  <a class="page-link" href="<?= e(build_shop_qs(['page' => max(1, $result['page'] - 1)])) ?>">&lsaquo;</a>
                </li>
                <?php for ($i = max(1, $result['page'] - 2); $i <= min($result['pages'], $result['page'] + 2); $i++): ?>
                  <li class="page-item <?= $i === $result['page'] ? 'active' : '' ?>">
                    <a class="page-link" href="<?= e(build_shop_qs(['page' => $i])) ?>"><?= $i ?></a>
                  </li>
                <?php endfor; ?>
                <li class="page-item <?= $result['page'] >= $result['pages'] ? 'disabled' : '' ?>">
                  <a class="page-link" href="<?= e(build_shop_qs(['page' => min($result['pages'], $result['page'] + 1)])) ?>">&rsaquo;</a>
                </li>
              </ul>
            </nav>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
