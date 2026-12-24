<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();

function make_slug(string $text): string
{
    $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $text), '-'));
    return $slug !== '' ? $slug : 'cat-' . bin2hex(random_bytes(3));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $parentId = !empty($_POST['parent_id']) ? (int) $_POST['parent_id'] : null;
        $catType = in_array($_POST['category_type'] ?? '', ['retail', 'wholesale', 'both'], true) ? $_POST['category_type'] : 'both';
        $seasonTag = trim((string) ($_POST['season_tag'] ?? ''));
        $isSeasonal = $seasonTag !== '' ? 1 : 0;
        $moq = max(1, (int) ($_POST['wholesale_min_qty'] ?? 10));
        $comm = max(0, min(50, (float) ($_POST['commission_pct'] ?? 10)));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);

        if ($name === '') {
            flash('error', 'Category name is required.');
            redirect('categories.php');
        }
        $slug = make_slug($name);
        try {
            $pdo->prepare(
                'INSERT INTO categories (parent_id, name, slug, sort_order, commission_pct, category_type, is_seasonal, season_tag, wholesale_min_qty, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
            )->execute([$parentId, $name, $slug, $sortOrder, $comm, $catType, $isSeasonal, $seasonTag !== '' ? $seasonTag : null, $moq]);
            flash('success', "Category '{$name}' added.");
        } catch (PDOException $e) {
            flash('error', 'Category with that name/slug already exists.');
        }
        redirect('categories.php');
    }

    if ($action === 'update') {
        $catId = (int) ($_POST['category_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $catType = in_array($_POST['category_type'] ?? '', ['retail', 'wholesale', 'both'], true) ? $_POST['category_type'] : 'both';
        $seasonTag = trim((string) ($_POST['season_tag'] ?? ''));
        $isSeasonal = $seasonTag !== '' ? 1 : 0;
        $comm = max(0, min(50, (float) ($_POST['commission_pct'] ?? 10)));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($catId > 0 && $name !== '') {
            $pdo->prepare(
                'UPDATE categories SET name = ?, sort_order = ?, commission_pct = ?, category_type = ?, is_seasonal = ?, season_tag = ?, is_active = ? WHERE category_id = ?'
            )->execute([$name, $sortOrder, $comm, $catType, $isSeasonal, $seasonTag !== '' ? $seasonTag : null, $isActive, $catId]);
            flash('success', "Category '{$name}' updated.");
        }
        redirect('categories.php');
    }
}

$categories = $pdo->query(
    'SELECT c.*, pc.name AS parent_name, COUNT(p.product_id) AS product_count
     FROM categories c
     LEFT JOIN categories pc ON c.parent_id = pc.category_id
     LEFT JOIN products p ON c.category_id = p.category_id
     GROUP BY c.category_id
     ORDER BY c.sort_order ASC, c.name ASC'
)->fetchAll();

$pageTitle = 'Categories — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Admin Panel</div>
      <h1 class="h3 fw-bold mb-1">Categories <span class="text-trunk-gradient">(Retail / Wholesale / Season)</span></h1>
      <p class="small text-muted mb-0">Disabling a category hides its products on the storefront without deleting them.</p>
    </div>

    <div class="row g-4">
      <div class="col-lg-4">
        <form method="post" action="categories.php" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <h2 class="h5 fw-bold mb-3">Add Category</h2>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Category Name *</label>
            <input type="text" name="name" class="form-control form-control-sm rounded-3" placeholder="e.g. Wholesale Beauty" required>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Parent (optional)</label>
              <select name="parent_id" class="form-select form-select-sm rounded-3">
                <option value="">Top Level</option>
                <?php foreach ($categories as $pc): ?>
                  <option value="<?= (int) $pc['category_id'] ?>"><?= e($pc['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Type</label>
              <select name="category_type" class="form-select form-select-sm rounded-3">
                <option value="both">Retail &amp; Wholesale</option>
                <option value="retail">Retail Only</option>
                <option value="wholesale">Wholesale Only</option>
              </select>
            </div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Season Tag</label>
              <select name="season_tag" class="form-select form-select-sm rounded-3">
                <option value="">None</option>
                <option value="new_year">New Year</option>
                <option value="valentine">Valentine</option>
                <option value="dashain">Dashain</option>
                <option value="tihar">Tihar</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Commission %</label>
              <input type="number" step="0.5" name="commission_pct" value="10" class="form-control form-control-sm rounded-3">
            </div>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label small fw-semibold">Default MOQ</label>
              <input type="number" name="wholesale_min_qty" value="10" min="1" class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Sort Order</label>
              <input type="number" name="sort_order" value="10" class="form-control form-control-sm rounded-3">
            </div>
          </div>
          <button type="submit" class="btn btn-trunk w-100">Add Category</button>
        </form>
      </div>

      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
          <div class="table-responsive">
            <table class="table align-middle mb-0 small">
              <thead>
                <tr>
                  <th>Name &amp; Slug</th>
                  <th>Type</th>
                  <th>Season</th>
                  <th style="width:76px;">Comm%</th>
                  <th style="width:68px;">Order</th>
                  <th style="width:60px;">Prods</th>
                  <th style="width:60px;">Active</th>
                  <th style="width:65px;"></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($categories as $c): ?>
                  <tr>
                    <form method="post" action="categories.php">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="update">
                      <input type="hidden" name="category_id" value="<?= (int) $c['category_id'] ?>">
                      <td>
                        <input type="text" name="name" value="<?= e($c['name']) ?>" class="form-control form-control-sm rounded-3 mb-1" required>
                        <span class="text-muted" style="font-size:.72rem;">
                          <?= !empty($c['parent_name']) ? e($c['parent_name']) . ' &rsaquo; ' : '' ?><code><?= e($c['slug']) ?></code>
                        </span>
                      </td>
                      <td>
                        <select name="category_type" class="form-select form-select-sm rounded-3">
                          <?php foreach (['both', 'retail', 'wholesale'] as $tp): ?>
                            <option value="<?= e($tp) ?>" <?= $c['category_type'] === $tp ? 'selected' : '' ?>><?= e(ucfirst($tp)) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </td>
                      <td>
                        <select name="season_tag" class="form-select form-select-sm rounded-3">
                          <option value="">None</option>
                          <?php foreach (['new_year', 'valentine', 'dashain', 'tihar'] as $st): ?>
                            <option value="<?= e($st) ?>" <?= ($c['season_tag'] ?? '') === $st ? 'selected' : '' ?>><?= e(ucfirst(str_replace('_', ' ', $st))) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </td>
                      <td><input type="number" step="0.5" name="commission_pct" value="<?= e((string) $c['commission_pct']) ?>" class="form-control form-control-sm rounded-3"></td>
                      <td><input type="number" name="sort_order" value="<?= (int) $c['sort_order'] ?>" class="form-control form-control-sm rounded-3"></td>
                      <td><?= (int) $c['product_count'] ?></td>
                      <td><input class="form-check-input" type="checkbox" name="is_active" value="1" <?= (int) $c['is_active'] === 1 ? 'checked' : '' ?>></td>
                      <td><button type="submit" class="btn btn-trunk-outline btn-sm py-1 px-2">Save</button></td>
                    </form>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
