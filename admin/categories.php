<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/pagination_helper.php';
require_admin();

$pdo = db();

function make_slug(string $text): string
{
    $slug = strtolower(trim((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $text), '-'));
    return $slug !== '' ? $slug : 'cat-' . bin2hex(random_bytes(3));
}

function resolve_cat_level_path(PDO $pdo, ?int $parentId, string $name): array
{
    if ($parentId === null) {
        return ['ok' => true, 'level' => 1, 'full_path' => $name];
    }
    $st = $pdo->prepare('SELECT category_id, parent_id, name, level, full_path FROM categories WHERE category_id = ? LIMIT 1');
    $st->execute([$parentId]);
    $p = $st->fetch(PDO::FETCH_ASSOC);
    if (!$p) {
        return ['ok' => true, 'level' => 1, 'full_path' => $name];
    }
    $pLevel = (int) ($p['level'] ?? ($p['parent_id'] ? 2 : 1));
    if ($pLevel >= 3) {
        return ['ok' => false, 'error' => 'Maximum category depth is 3 levels (Main > Sub > Child).'];
    }
    $pPath = trim((string) ($p['full_path'] ?? $p['name']));
    return ['ok' => true, 'level' => $pLevel + 1, 'full_path' => $pPath . ' > ' . $name];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $shortDesc = trim((string) ($_POST['short_description'] ?? ''));
        $metaTitle = trim((string) ($_POST['meta_title'] ?? ''));
        $metaDesc = trim((string) ($_POST['meta_description'] ?? ''));
        $parentId = !empty($_POST['parent_id']) ? (int) $_POST['parent_id'] : null;
        $catType = in_array($_POST['category_type'] ?? '', ['retail', 'wholesale', 'both'], true) ? (string) $_POST['category_type'] : 'both';
        $seasonTag = trim((string) ($_POST['season_tag'] ?? ''));
        $isSeasonal = (isset($_POST['is_seasonal']) || $seasonTag !== '') ? 1 : 0;
        $moq = max(1, (int) ($_POST['wholesale_min_qty'] ?? 10));
        $comm = max(0, min(50, (float) ($_POST['commission_pct'] ?? 10)));
        $defComm = max(0, min(50, (float) ($_POST['default_commission_pct'] ?? $comm)));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $featured = isset($_POST['featured']) ? 1 : 0;
        $showInNavbar = isset($_POST['show_in_navbar']) ? 1 : 0;
        $requiresLogo = isset($_POST['requires_logo']) ? 1 : 0;
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '') {
            flash('error', 'Category name is required.');
            redirect('categories.php');
        }
        $meta = resolve_cat_level_path($pdo, $parentId, $name);
        if (!$meta['ok']) {
            flash('error', $meta['error']);
            redirect('categories.php');
        }
        $slug = make_slug($name);
        try {
            $pdo->prepare(
                'INSERT INTO categories (
                    parent_id, level, full_path, name, short_description, meta_title, meta_description, slug,
                    sort_order, commission_pct, default_commission_pct, category_type,
                    is_seasonal, season_tag, wholesale_min_qty,
                    featured, show_in_navbar, requires_logo, is_active
                 ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $parentId,
                $meta['level'],
                $meta['full_path'],
                $name,
                $shortDesc !== '' ? $shortDesc : null,
                $metaTitle !== '' ? $metaTitle : null,
                $metaDesc !== '' ? $metaDesc : null,
                $slug,
                $sortOrder,
                $comm,
                $defComm,
                $catType,
                $isSeasonal,
                $seasonTag !== '' ? $seasonTag : null,
                $moq,
                $featured,
                $showInNavbar,
                $requiresLogo,
                $isActive,
            ]);
            flash('success', "Category '{$name}' added.");
        } catch (PDOException $e) {
            flash('error', 'Category with that name/slug already exists.');
        }
        redirect('categories.php');
    }

    if ($action === 'update') {
        $catId = (int) ($_POST['category_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $shortDesc = trim((string) ($_POST['short_description'] ?? ''));
        $metaTitle = trim((string) ($_POST['meta_title'] ?? ''));
        $metaDesc = trim((string) ($_POST['meta_description'] ?? ''));
        $parentId = !empty($_POST['parent_id']) ? (int) $_POST['parent_id'] : null;
        if ($parentId === $catId) {
            $parentId = null;
        }
        $catType = in_array($_POST['category_type'] ?? '', ['retail', 'wholesale', 'both'], true) ? (string) $_POST['category_type'] : 'both';
        $seasonTag = trim((string) ($_POST['season_tag'] ?? ''));
        $isSeasonal = (isset($_POST['is_seasonal']) || $seasonTag !== '') ? 1 : 0;
        $moq = max(1, (int) ($_POST['wholesale_min_qty'] ?? 10));
        $comm = max(0, min(50, (float) ($_POST['commission_pct'] ?? 10)));
        $defComm = max(0, min(50, (float) ($_POST['default_commission_pct'] ?? $comm)));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $featured = isset($_POST['featured']) ? 1 : 0;
        $showInNavbar = isset($_POST['show_in_navbar']) ? 1 : 0;
        $requiresLogo = isset($_POST['requires_logo']) ? 1 : 0;
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($catId > 0 && $name !== '') {
            $meta = resolve_cat_level_path($pdo, $parentId, $name);
            if (!$meta['ok']) {
                flash('error', $meta['error']);
                redirect('categories.php');
            }
            $pdo->prepare(
                'UPDATE categories SET
                    parent_id = ?, level = ?, full_path = ?, name = ?, short_description = ?, meta_title = ?, meta_description = ?,
                    sort_order = ?, commission_pct = ?, default_commission_pct = ?, category_type = ?,
                    is_seasonal = ?, season_tag = ?, wholesale_min_qty = ?,
                    featured = ?, show_in_navbar = ?, requires_logo = ?, is_active = ?
                 WHERE category_id = ?'
            )->execute([
                $parentId,
                $meta['level'],
                $meta['full_path'],
                $name,
                $shortDesc !== '' ? $shortDesc : null,
                $metaTitle !== '' ? $metaTitle : null,
                $metaDesc !== '' ? $metaDesc : null,
                $sortOrder,
                $comm,
                $defComm,
                $catType,
                $isSeasonal,
                $seasonTag !== '' ? $seasonTag : null,
                $moq,
                $featured,
                $showInNavbar,
                $requiresLogo,
                $isActive,
                $catId,
            ]);
            flash('success', "Category '{$name}' updated.");
        }
        redirect('categories.php');
    }

    if ($action === 'bulk') {
        $bulkAction = (string) ($_POST['bulk_action'] ?? '');
        $ids = array_values(array_filter(array_map('intval', (array) ($_POST['category_ids'] ?? [])), function ($id) {
            return $id > 0;
        }));
        if (!$ids) {
            flash('error', 'Select at least one category for bulk action.');
            redirect('categories.php');
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sqlMap = [
            'activate' => "UPDATE categories SET is_active = 1 WHERE category_id IN ({$placeholders})",
            'deactivate' => "UPDATE categories SET is_active = 0 WHERE category_id IN ({$placeholders})",
            'feature' => "UPDATE categories SET featured = 1 WHERE category_id IN ({$placeholders})",
            'unfeature' => "UPDATE categories SET featured = 0 WHERE category_id IN ({$placeholders})",
        ];
        if (isset($sqlMap[$bulkAction])) {
            $pdo->prepare($sqlMap[$bulkAction])->execute($ids);
            flash('success', 'Updated ' . count($ids) . ' categor' . (count($ids) === 1 ? 'y' : 'ies') . '.');
        } else {
            flash('error', 'Invalid bulk action.');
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

// Build parent-child tree
$parents = [];
$childrenByParent = [];
$byId = [];
foreach ($categories as $c) {
    $byId[(int) $c['category_id']] = $c;
}
foreach ($categories as $c) {
    if (empty($c['parent_id']) || !isset($byId[(int) $c['parent_id']])) {
        $parents[] = $c;
    } else {
        $childrenByParent[(int) $c['parent_id']][] = $c;
    }
}

$treeRows = [];
foreach ($parents as $p) {
    $p['_depth'] = 0;
    $treeRows[] = $p;
    $pid = (int) $p['category_id'];
    if (!empty($childrenByParent[$pid])) {
        foreach ($childrenByParent[$pid] as $ch) {
            $ch['_depth'] = 1;
            $treeRows[] = $ch;
        }
    }
}

$catPage = trunk_paginate(count($treeRows), (int) ($_GET['page'] ?? 1), 20);
$pagedTreeRows = array_slice($treeRows, $catPage['offset'], $catPage['per_page']);

$pageTitle = 'Categories — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Admin Panel</div>
        <h1 class="h3 fw-bold mb-1">Categories <span class="text-trunk-gradient">(Tree · SEO · Retail / Wholesale)</span></h1>
        <p class="small text-muted mb-0">Manage parent-child categories, navbar visibility, featured storefront grid, SEO metadata, and bulk status.</p>
      </div>
      <span class="badge rounded-pill bg-light text-dark border px-3 py-2"><?= count($categories) ?> total categories</span>
    </div>

    <div class="row g-4">
      <div class="col-lg-4">
        <form method="post" action="categories.php" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add">
          <h2 class="h5 fw-bold mb-3">Add Category</h2>

          <div class="mb-2">
            <label class="form-label small fw-semibold">Category Name *</label>
            <input type="text" name="name" class="form-control form-control-sm rounded-3" placeholder="e.g. Traditional Wear" required>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold">Short Description</label>
            <input type="text" name="short_description" maxlength="255" class="form-control form-control-sm rounded-3" placeholder="Shown on category header & cards">
          </div>

          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Parent (optional)</label>
              <select name="parent_id" class="form-select form-select-sm rounded-3">
                <option value="">Top Level (Parent)</option>
                <?php foreach ($parents as $pc): ?>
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
              <label class="form-label small fw-semibold">Default MOQ</label>
              <input type="number" name="wholesale_min_qty" value="10" min="1" class="form-control form-control-sm rounded-3">
            </div>
          </div>

          <div class="row g-2 mb-2">
            <div class="col-4">
              <label class="form-label small fw-semibold">Comm %</label>
              <input type="number" step="0.5" name="commission_pct" value="10" class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-4">
              <label class="form-label small fw-semibold">Default %</label>
              <input type="number" step="0.5" name="default_commission_pct" value="10" class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-4">
              <label class="form-label small fw-semibold">Order</label>
              <input type="number" name="sort_order" value="10" class="form-control form-control-sm rounded-3">
            </div>
          </div>

          <div class="mb-2">
            <label class="form-label small fw-semibold">Meta Title (SEO)</label>
            <input type="text" name="meta_title" maxlength="200" class="form-control form-control-sm rounded-3" placeholder="Optional SEO title">
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Meta Description (SEO)</label>
            <textarea name="meta_description" rows="2" class="form-control form-control-sm rounded-3" placeholder="Optional SEO description"></textarea>
          </div>

          <div class="row g-2 mb-3 small">
            <div class="col-6">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="addActive" checked>
                <label class="form-check-label" for="addActive">Active</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="featured" value="1" id="addFeatured">
                <label class="form-check-label" for="addFeatured">Featured</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="is_seasonal" value="1" id="addSeasonal">
                <label class="form-check-label" for="addSeasonal">Seasonal</label>
              </div>
            </div>
            <div class="col-6">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="show_in_navbar" value="1" id="addNavbar" checked>
                <label class="form-check-label" for="addNavbar">Show in Navbar</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="requires_logo" value="1" id="addReqLogo" checked>
                <label class="form-check-label" for="addReqLogo">Requires Logo</label>
              </div>
            </div>
          </div>

          <button type="submit" class="btn btn-trunk w-100">Add Category</button>
        </form>
      </div>

      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
          <form method="post" action="categories.php" id="bulkCatForm" class="d-flex flex-wrap align-items-center justify-content-between gap-2 pb-3 mb-3 border-bottom">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="bulk">
            <div class="d-flex align-items-center gap-2">
              <input type="checkbox" class="form-check-input" id="selectAllCats" title="Select all">
              <label for="selectAllCats" class="small fw-semibold mb-0">Bulk Actions:</label>
              <select name="bulk_action" class="form-select form-select-sm rounded-3" style="width:auto;" required>
                <option value="">Choose...</option>
                <option value="activate">Activate Selected</option>
                <option value="deactivate">Deactivate Selected</option>
                <option value="feature">Mark Featured</option>
                <option value="unfeature">Remove Featured</option>
              </select>
              <button type="submit" class="btn btn-trunk-outline btn-sm">Apply</button>
            </div>
            <span class="small text-muted">Click <strong>Edit</strong> on any row to update SEO, flags, or parent.</span>
          </form>

          <div class="table-responsive">
            <table class="table align-middle mb-0 small">
              <thead>
                <tr>
                  <th style="width:30px;"></th>
                  <th>Category Tree &amp; Slug</th>
                  <th>Type / Season</th>
                  <th>Flags</th>
                  <th>Comm%</th>
                  <th>Prods</th>
                  <th>Status</th>
                  <th style="width:70px;"></th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($pagedTreeRows as $c): ?>
                  <?php
                    $isChild = ($c['_depth'] ?? 0) > 0;
                    $catJson = htmlspecialchars((string) json_encode([
                        'category_id' => (int) $c['category_id'],
                        'parent_id' => $c['parent_id'] !== null ? (int) $c['parent_id'] : '',
                        'name' => (string) $c['name'],
                        'short_description' => (string) ($c['short_description'] ?? ''),
                        'meta_title' => (string) ($c['meta_title'] ?? ''),
                        'meta_description' => (string) ($c['meta_description'] ?? ''),
                        'category_type' => (string) ($c['category_type'] ?? 'both'),
                        'season_tag' => (string) ($c['season_tag'] ?? ''),
                        'is_seasonal' => (int) ($c['is_seasonal'] ?? 0),
                        'commission_pct' => (string) ($c['commission_pct'] ?? '10.00'),
                        'default_commission_pct' => (string) ($c['default_commission_pct'] ?? $c['commission_pct'] ?? '10.00'),
                        'wholesale_min_qty' => (int) ($c['wholesale_min_qty'] ?? 10),
                        'sort_order' => (int) ($c['sort_order'] ?? 0),
                        'featured' => (int) ($c['featured'] ?? 0),
                        'show_in_navbar' => (int) ($c['show_in_navbar'] ?? 1),
                        'requires_logo' => (int) ($c['requires_logo'] ?? 1),
                        'is_active' => (int) ($c['is_active'] ?? 1),
                    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
                  ?>
                  <tr class="<?= (int) $c['is_active'] === 0 ? 'table-light text-muted' : '' ?>">
                    <td>
                      <input type="checkbox" class="form-check-input cat-bulk-chk" name="category_ids[]" value="<?= (int) $c['category_id'] ?>" form="bulkCatForm">
                    </td>
                    <td>
                      <div class="<?= $isChild ? 'ps-3 border-start border-2 border-success-subtle' : '' ?>">
                        <div class="fw-semibold <?= $isChild ? '' : 'text-dark' ?>">
                          <?= $isChild ? '<span class="text-muted me-1">&lfloor;</span>' : '' ?>
                          <?= e($c['name']) ?>
                          <span class="text-muted fw-normal" style="font-size:.72rem;">(#<?= (int) $c['sort_order'] ?>)</span>
                        </div>
                        <div class="text-muted" style="font-size:.72rem;">
                          <code><?= e($c['slug']) ?></code>
                          <?php if (!empty($c['short_description'])): ?>
                            &middot; <?= e(mb_strimwidth((string) $c['short_description'], 0, 52, '...')) ?>
                          <?php endif; ?>
                        </div>
                      </div>
                    </td>
                    <td>
                      <span class="badge bg-light text-dark border"><?= e(ucfirst((string) $c['category_type'])) ?></span>
                      <?php if (!empty($c['is_seasonal']) || !empty($c['season_tag'])): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                          <?= e($c['season_tag'] ? ucfirst(str_replace('_', ' ', (string) $c['season_tag'])) : 'Seasonal') ?>
                        </span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <div class="d-flex flex-wrap gap-1">
                        <?php if ((int) ($c['featured'] ?? 0) === 1): ?>
                          <span class="badge bg-success-subtle text-success-emphasis">Featured</span>
                        <?php endif; ?>
                        <?php if ((int) ($c['show_in_navbar'] ?? 0) === 1): ?>
                          <span class="badge bg-info-subtle text-info-emphasis">Navbar</span>
                        <?php endif; ?>
                        <?php if ((int) ($c['requires_logo'] ?? 0) === 1): ?>
                          <span class="badge bg-secondary-subtle text-secondary-emphasis">Logo</span>
                        <?php endif; ?>
                      </div>
                    </td>
                    <td>
                      <div><?= e((string) $c['commission_pct']) ?>%</div>
                      <div class="text-muted" style="font-size:.7rem;">def <?= e((string) ($c['default_commission_pct'] ?? $c['commission_pct'])) ?>%</div>
                    </td>
                    <td><?= (int) $c['product_count'] ?></td>
                    <td>
                      <?php if ((int) $c['is_active'] === 1): ?>
                        <span class="badge bg-success rounded-pill">Active</span>
                      <?php else: ?>
                        <span class="badge bg-secondary rounded-pill">Inactive</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <button type="button" class="btn btn-trunk-outline btn-sm py-1 px-2 edit-cat-btn" data-cat="<?= $catJson ?>">
                        Edit
                      </button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?= trunk_render_pagination($catPage) ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Edit Category Modal -->
<div class="modal fade" id="editCategoryModal" tabindex="-1" aria-labelledby="editCategoryModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-scrollable">
    <form method="post" action="categories.php" class="modal-content rounded-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update">
      <input type="hidden" name="category_id" id="editCatId">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="editCategoryModalLabel">Edit Category</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Category Name *</label>
            <input type="text" name="name" id="editCatName" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Parent Category</label>
            <select name="parent_id" id="editCatParent" class="form-select form-select-sm rounded-3">
              <option value="">Top Level (Parent)</option>
              <?php foreach ($parents as $pc): ?>
                <option value="<?= (int) $pc['category_id'] ?>"><?= e($pc['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Short Description</label>
            <input type="text" name="short_description" id="editCatShortDesc" maxlength="255" class="form-control form-control-sm rounded-3">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Type</label>
            <select name="category_type" id="editCatType" class="form-select form-select-sm rounded-3">
              <option value="both">Retail &amp; Wholesale</option>
              <option value="retail">Retail Only</option>
              <option value="wholesale">Wholesale Only</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Season Tag</label>
            <select name="season_tag" id="editCatSeasonTag" class="form-select form-select-sm rounded-3">
              <option value="">None</option>
              <option value="new_year">New Year</option>
              <option value="valentine">Valentine</option>
              <option value="dashain">Dashain</option>
              <option value="tihar">Tihar</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Sort Order</label>
            <input type="number" name="sort_order" id="editCatSort" class="form-control form-control-sm rounded-3">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Commission %</label>
            <input type="number" step="0.5" name="commission_pct" id="editCatComm" class="form-control form-control-sm rounded-3">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Default Commission %</label>
            <input type="number" step="0.5" name="default_commission_pct" id="editCatDefComm" class="form-control form-control-sm rounded-3">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Wholesale MOQ</label>
            <input type="number" min="1" name="wholesale_min_qty" id="editCatMoq" class="form-control form-control-sm rounded-3">
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Meta Title (SEO)</label>
            <input type="text" name="meta_title" id="editCatMetaTitle" maxlength="200" class="form-control form-control-sm rounded-3">
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Meta Description (SEO)</label>
            <textarea name="meta_description" id="editCatMetaDesc" rows="2" class="form-control form-control-sm rounded-3"></textarea>
          </div>
          <div class="col-12">
            <div class="d-flex flex-wrap gap-3 small pt-1">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editCatActive">
                <label class="form-check-label" for="editCatActive">Active</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="featured" value="1" id="editCatFeatured">
                <label class="form-check-label" for="editCatFeatured">Featured</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="show_in_navbar" value="1" id="editCatNavbar">
                <label class="form-check-label" for="editCatNavbar">Show in Navbar</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="requires_logo" value="1" id="editCatReqLogo">
                <label class="form-check-label" for="editCatReqLogo">Requires Logo</label>
              </div>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="is_seasonal" value="1" id="editCatSeasonal">
                <label class="form-check-label" for="editCatSeasonal">Seasonal</label>
              </div>
            </div>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-trunk btn-sm">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
  var selectAll = document.getElementById('selectAllCats');
  if (selectAll) {
    selectAll.addEventListener('change', function () {
      document.querySelectorAll('.cat-bulk-chk').forEach(function (cb) {
        cb.checked = selectAll.checked;
      });
    });
  }

  var modalEl = document.getElementById('editCategoryModal');
  if (!modalEl) return;
  var bsModal = null;
  document.querySelectorAll('.edit-cat-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var data = JSON.parse(btn.getAttribute('data-cat') || '{}');
      document.getElementById('editCatId').value = data.category_id || '';
      document.getElementById('editCatName').value = data.name || '';
      document.getElementById('editCatParent').value = data.parent_id !== '' && data.parent_id !== null ? String(data.parent_id) : '';
      document.getElementById('editCatShortDesc').value = data.short_description || '';
      document.getElementById('editCatType').value = data.category_type || 'both';
      document.getElementById('editCatSeasonTag').value = data.season_tag || '';
      document.getElementById('editCatSort').value = data.sort_order ?? 0;
      document.getElementById('editCatComm').value = data.commission_pct ?? '10.00';
      document.getElementById('editCatDefComm').value = data.default_commission_pct ?? '10.00';
      document.getElementById('editCatMoq').value = data.wholesale_min_qty ?? 10;
      document.getElementById('editCatMetaTitle').value = data.meta_title || '';
      document.getElementById('editCatMetaDesc').value = data.meta_description || '';
      document.getElementById('editCatActive').checked = Number(data.is_active) === 1;
      document.getElementById('editCatFeatured').checked = Number(data.featured) === 1;
      document.getElementById('editCatNavbar').checked = Number(data.show_in_navbar) === 1;
      document.getElementById('editCatReqLogo').checked = Number(data.requires_logo) === 1;
      document.getElementById('editCatSeasonal').checked = Number(data.is_seasonal) === 1;

      if (!bsModal && window.bootstrap) {
        bsModal = new bootstrap.Modal(modalEl);
      }
      if (bsModal) bsModal.show();
    });
  });
});
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
