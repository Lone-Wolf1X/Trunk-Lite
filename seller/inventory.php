<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/inventory_helpers.php';
require_seller();

$pdo = db();
$vid = (int) $_SESSION['vendor_id'];
$vUserId = (int) ($_SESSION['vendor_user_id'] ?? 0);

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $pid = (int) ($_POST['product_id'] ?? 0);

    if ($action === 'restock' && $pid > 0) {
        $qty = max(0, (int) ($_POST['qty'] ?? 0));
        $costPrice = trim((string) ($_POST['cost_price_npr'] ?? ''));
        $batchNo = trim((string) ($_POST['batch_no'] ?? ''));
        $expiryDate = trim((string) ($_POST['expiry_date'] ?? ''));
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($qty <= 0) {
            flash('error', 'Restock quantity must be greater than 0.');
            redirect('inventory.php');
        }

        try {
            $batchData = [
                'cost_price_npr' => $costPrice !== '' ? (float) $costPrice : null,
                'batch_no' => $batchNo,
                'expiry_date' => $expiryDate !== '' ? $expiryDate : null,
                'notes' => $notes,
            ];
            $reason = $notes !== '' ? $notes : ($batchNo !== '' ? "Restock batch {$batchNo}" : 'Restock');
            $res = adjust_product_stock($pdo, $pid, $vid, $qty, 'restock', $reason, $vUserId, $batchData);
            flash('success', "Restocked {$res['name']}: {$res['before']} -> {$res['after']}.");
        } catch (Throwable $e) {
            flash('error', 'Restock failed: ' . $e->getMessage());
        }
        redirect('inventory.php');
    }

    if ($action === 'adjust' && $pid > 0) {
        $qty = abs((int) ($_POST['qty'] ?? 0));
        $reasonType = (string) ($_POST['reason_type'] ?? 'correction');
        $allowedReasons = ['damage', 'lost', 'expired', 'correction'];
        if (!in_array($reasonType, $allowedReasons, true)) {
            $reasonType = 'correction';
        }
        $notes = trim((string) ($_POST['notes'] ?? ''));
        $reason = ucfirst($reasonType) . ($notes !== '' ? ': ' . $notes : '');

        if ($qty <= 0) {
            flash('error', 'Adjustment quantity must be greater than 0.');
            redirect('inventory.php');
        }

        try {
            $res = adjust_product_stock($pdo, $pid, $vid, -$qty, 'manual_adjust', $reason, $vUserId, null);
            flash('success', "Adjusted {$res['name']}: {$res['before']} -> {$res['after']} ({$reason}).");
        } catch (Throwable $e) {
            flash('error', 'Adjustment failed: ' . $e->getMessage());
        }
        redirect('inventory.php');
    }

    if ($action === 'update_threshold' && $pid > 0) {
        $lowThresh = max(0, (int) ($_POST['low_stock_threshold'] ?? 5));
        $reorderPt = max(0, (int) ($_POST['reorder_point'] ?? 10));
        $costRaw = trim((string) ($_POST['cost_price_npr'] ?? ''));
        $costVal = $costRaw !== '' ? max(0.0, (float) $costRaw) : null;

        $upd = $pdo->prepare(
            'UPDATE products
             SET low_stock_threshold = ?, reorder_point = ?, cost_price_npr = ?
             WHERE product_id = ? AND vendor_id = ?'
        );
        $upd->execute([$lowThresh, $reorderPt, $costVal, $pid, $vid]);
        if ($upd->rowCount() > 0) {
            check_and_trigger_inventory_alerts($pdo, $pid);
            flash('success', 'Inventory thresholds updated.');
        } else {
            // Even if values didn't change, ensure alerts are synced
            check_and_trigger_inventory_alerts($pdo, $pid);
            flash('success', 'Thresholds saved.');
        }
        redirect('inventory.php');
    }
}

// Fetch all seller products with expiring batch info
$prodStmt = $pdo->prepare(
    'SELECT p.product_id, p.name, p.sku, p.stock_qty, p.low_stock_threshold, p.reorder_point,
            p.price_npr, p.cost_price_npr, p.track_inventory, p.allow_backorder,
            c.name AS category_name,
            (SELECT COUNT(*) FROM inventory_batches b
             WHERE b.product_id = p.product_id AND b.quantity > 0
               AND b.expiry_date IS NOT NULL
               AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)) AS expiring_batches
     FROM products p
     LEFT JOIN categories c ON c.category_id = p.category_id
     WHERE p.vendor_id = ?
     ORDER BY p.stock_qty ASC, p.name ASC'
);
$prodStmt->execute([$vid]);
$allProducts = $prodStmt->fetchAll();

// Compute KPIs
$totalSkus = count($allProducts);
$lowStockCount = 0;
$outOfStockCount = 0;
$expiringCount = 0;
$totalStockValue = 0.0;

foreach ($allProducts as $p) {
    $stk = (int) $p['stock_qty'];
    $thresh = max(1, (int) $p['low_stock_threshold']);
    $unitCost = $p['cost_price_npr'] !== null ? (float) $p['cost_price_npr'] : (float) $p['price_npr'];
    $totalStockValue += max(0, $stk) * $unitCost;

    if ($stk <= 0) {
        $outOfStockCount++;
    } elseif ($stk <= $thresh) {
        $lowStockCount++;
    }
    if ((int) $p['expiring_batches'] > 0) {
        $expiringCount++;
    }
}

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="seller-inventory-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['SKU', 'Product Name', 'Category', 'Stock Qty', 'Cost Price (NPR)', 'Retail Price (NPR)', 'Stock Value (NPR)', 'Low Stock Threshold', 'Reorder Point', 'Status']);
    foreach ($allProducts as $p) {
        $stk = (int) $p['stock_qty'];
        $thresh = max(1, (int) $p['low_stock_threshold']);
        $unitCost = $p['cost_price_npr'] !== null ? (float) $p['cost_price_npr'] : (float) $p['price_npr'];
        $val = max(0, $stk) * $unitCost;
        $status = $stk <= 0 ? 'Out of Stock' : ($stk <= $thresh ? 'Low Stock' : 'In Stock');
        fputcsv($out, [
            $p['sku'],
            $p['name'],
            $p['category_name'] ?? '',
            $stk,
            $p['cost_price_npr'] !== null ? number_format((float) $p['cost_price_npr'], 2, '.', '') : '',
            number_format((float) $p['price_npr'], 2, '.', ''),
            number_format($val, 2, '.', ''),
            $thresh,
            (int) $p['reorder_point'],
            $status,
        ]);
    }
    fclose($out);
    exit;
}

// Filter by tab
$tab = (string) ($_GET['tab'] ?? 'all');
if (!in_array($tab, ['all', 'low', 'out', 'expiring'], true)) {
    $tab = 'all';
}
$search = trim((string) ($_GET['q'] ?? ''));

$filteredProducts = array_filter($allProducts, static function (array $p) use ($tab, $search): bool {
    $stk = (int) $p['stock_qty'];
    $thresh = max(1, (int) $p['low_stock_threshold']);
    if ($tab === 'low' && !($stk > 0 && $stk <= $thresh)) {
        return false;
    }
    if ($tab === 'out' && $stk > 0) {
        return false;
    }
    if ($tab === 'expiring' && (int) $p['expiring_batches'] <= 0) {
        return false;
    }
    if ($search !== '') {
        $hay = strtolower($p['name'] . ' ' . $p['sku']);
        if (strpos($hay, strtolower($search)) === false) {
            return false;
        }
    }
    return true;
});

// Open alerts count
$alertCountStmt = $pdo->prepare('SELECT COUNT(*) FROM inventory_alerts WHERE vendor_id = ? AND resolved_at IS NULL');
$alertCountStmt->execute([$vid]);
$openAlertsCount = (int) $alertCountStmt->fetchColumn();

// Preload recent logs & batches per product for History modal
$logsByProd = [];
$logsStmt = $pdo->prepare(
    'SELECT product_id, change_type, quantity_before, quantity_change, quantity_after, reason, created_at
     FROM inventory_logs
     WHERE vendor_id = ?
     ORDER BY log_id DESC LIMIT 300'
);
$logsStmt->execute([$vid]);
foreach ($logsStmt->fetchAll() as $lg) {
    $pIdKey = (int) $lg['product_id'];
    if (!isset($logsByProd[$pIdKey])) {
        $logsByProd[$pIdKey] = [];
    }
    if (count($logsByProd[$pIdKey]) < 15) {
        $logsByProd[$pIdKey][] = $lg;
    }
}

$batchesByProd = [];
$batchStmt = $pdo->prepare(
    'SELECT product_id, batch_no, quantity, cost_price_npr, expiry_date, received_at, notes
     FROM inventory_batches
     WHERE vendor_id = ?
     ORDER BY id DESC LIMIT 300'
);
$batchStmt->execute([$vid]);
foreach ($batchStmt->fetchAll() as $b) {
    $pIdKey = (int) $b['product_id'];
    if (!isset($batchesByProd[$pIdKey])) {
        $batchesByProd[$pIdKey] = [];
    }
    if (count($batchesByProd[$pIdKey]) < 15) {
        $batchesByProd[$pIdKey][] = $b;
    }
}

$pageTitle = 'Inventory Management — TRUNK Seller';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
      <div>
        <h1 class="h3 fw-bold mb-0">Inventory <span class="text-trunk-gradient">Management</span></h1>
        <small class="text-muted">Track stock levels, batches, expirations, and low-stock thresholds</small>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <a href="inventory-alerts.php" class="btn btn-outline-warning btn-sm text-dark fw-semibold">
          <i class="bi bi-bell-fill me-1"></i>Alerts
          <?php if ($openAlertsCount > 0): ?>
            <span class="badge bg-danger ms-1"><?= $openAlertsCount ?></span>
          <?php endif; ?>
        </a>
        <a href="inventory.php?export=csv" class="btn btn-trunk-outline btn-sm">
          <i class="bi bi-download me-1"></i>Export CSV
        </a>
      </div>
    </div>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm h-100">
          <div class="small text-muted fw-semibold">Total SKUs</div>
          <div class="fs-3 fw-bold mt-1" style="color:var(--trunk-blue);"><?= $totalSkus ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm h-100">
          <div class="small text-muted fw-semibold">Low Stock</div>
          <div class="fs-3 fw-bold text-warning mt-1"><?= $lowStockCount ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm h-100">
          <div class="small text-muted fw-semibold">Out of Stock</div>
          <div class="fs-3 fw-bold text-danger mt-1"><?= $outOfStockCount ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="bg-white border rounded-4 p-3 shadow-sm h-100">
          <div class="small text-muted fw-semibold">Total Stock Value</div>
          <div class="fs-4 fw-bold mt-1" style="color:var(--trunk-emerald);"><?= money($totalStockValue) ?></div>
        </div>
      </div>
    </div>

    <div class="bg-white border rounded-4 p-3 p-md-4 shadow-sm">
      <!-- Tabs & Search -->
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
        <ul class="nav nav-pills small gap-1">
          <li class="nav-item">
            <a class="nav-link <?= $tab === 'all' ? 'active' : 'text-dark' ?>" href="inventory.php?tab=all">All (<?= $totalSkus ?>)</a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?= $tab === 'low' ? 'active' : 'text-dark' ?>" href="inventory.php?tab=low">Low Stock (<?= $lowStockCount ?>)</a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?= $tab === 'out' ? 'active' : 'text-dark' ?>" href="inventory.php?tab=out">Out of Stock (<?= $outOfStockCount ?>)</a>
          </li>
          <li class="nav-item">
            <a class="nav-link <?= $tab === 'expiring' ? 'active' : 'text-dark' ?>" href="inventory.php?tab=expiring">Expiring Soon (<?= $expiringCount ?>)</a>
          </li>
        </ul>

        <form method="get" action="inventory.php" class="d-flex gap-2">
          <input type="hidden" name="tab" value="<?= e($tab) ?>">
          <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search SKU or product..." class="form-control form-control-sm rounded-pill" style="width:220px;">
          <button type="submit" class="btn btn-trunk-outline btn-sm rounded-pill px-3">Filter</button>
        </form>
      </div>

      <div class="table-responsive">
        <table class="table align-middle small mb-0">
          <thead>
            <tr>
              <th>SKU / Product</th>
              <th>Stock</th>
              <th>Cost Price</th>
              <th>Stock Value</th>
              <th>Threshold</th>
              <th>Status</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$filteredProducts): ?>
              <tr><td colspan="7" class="text-center text-muted py-4">No products match this filter.</td></tr>
            <?php endif; ?>
            <?php foreach ($filteredProducts as $p):
              $pid = (int) $p['product_id'];
              $stk = (int) $p['stock_qty'];
              $thresh = max(1, (int) $p['low_stock_threshold']);
              $cost = $p['cost_price_npr'] !== null ? (float) $p['cost_price_npr'] : null;
              $val = max(0, $stk) * ($cost !== null ? $cost : (float) $p['price_npr']);
            ?>
              <tr>
                <td>
                  <div class="fw-bold"><?= e($p['name']) ?></div>
                  <code class="text-muted"><?= e($p['sku']) ?></code>
                  <?php if ((int) $p['expiring_batches'] > 0): ?>
                    <span class="badge bg-info text-dark ms-1">Expiring Batch</span>
                  <?php endif; ?>
                </td>
                <td class="fw-bold fs-6"><?= $stk ?></td>
                <td><?= $cost !== null ? money($cost) : '<span class="text-muted">—</span>' ?></td>
                <td class="fw-semibold"><?= money($val) ?></td>
                <td>
                  <span class="text-muted">Low &le; <?= $thresh ?></span><br>
                  <small class="text-muted">Reorder: <?= (int) $p['reorder_point'] ?></small>
                </td>
                <td>
                  <?php if ($stk <= 0): ?>
                    <span class="badge bg-danger">Out of Stock</span>
                  <?php elseif ($stk <= $thresh): ?>
                    <span class="badge bg-warning text-dark">Low Stock</span>
                  <?php else: ?>
                    <span class="badge bg-success">In Stock</span>
                  <?php endif; ?>
                </td>
                <td class="text-end">
                  <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                    <button type="button" class="btn btn-success btn-sm py-0 px-2"
                            onclick="openRestockModal(<?= $pid ?>, <?= e(json_encode($p['name'])) ?>, <?= e(json_encode($cost !== null ? (string) $cost : '')) ?>)">
                      <i class="bi bi-plus-circle me-1"></i>Restock
                    </button>
                    <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2"
                            onclick="openAdjustModal(<?= $pid ?>, <?= e(json_encode($p['name'])) ?>, <?= $stk ?>)">
                      <i class="bi bi-dash-circle me-1"></i>Adjust
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2"
                            onclick="openThresholdModal(<?= $pid ?>, <?= e(json_encode($p['name'])) ?>, <?= $thresh ?>, <?= (int) $p['reorder_point'] ?>, <?= e(json_encode($cost !== null ? (string) $cost : '')) ?>)">
                      <i class="bi bi-sliders"></i>
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2"
                            onclick="openHistoryModal(<?= $pid ?>, <?= e(json_encode($p['name'])) ?>)">
                      <i class="bi bi-clock-history"></i>
                    </button>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</section>

<!-- Restock Modal -->
<div class="modal fade" id="restockModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="inventory.php" class="modal-content rounded-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="restock">
      <input type="hidden" name="product_id" id="restock_pid">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Restock: <span id="restock_pname"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body d-grid gap-2">
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label small fw-semibold">Quantity to Add *</label>
            <input type="number" name="qty" min="1" value="10" class="form-control form-control-sm" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Cost Price (NPR)</label>
            <input type="number" step="0.01" min="0" name="cost_price_npr" id="restock_cost" class="form-control form-control-sm">
          </div>
        </div>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label small fw-semibold">Batch No</label>
            <input type="text" name="batch_no" placeholder="e.g. B-2026-01" class="form-control form-control-sm">
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Expiry Date</label>
            <input type="date" name="expiry_date" class="form-control form-control-sm">
          </div>
        </div>
        <div>
          <label class="form-label small fw-semibold">Notes</label>
          <input type="text" name="notes" placeholder="Supplier / invoice note" class="form-control form-control-sm">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success btn-sm">Confirm Restock</button>
      </div>
    </form>
  </div>
</div>

<!-- Adjust Modal -->
<div class="modal fade" id="adjustModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="inventory.php" class="modal-content rounded-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="adjust">
      <input type="hidden" name="product_id" id="adjust_pid">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Deduct / Adjust: <span id="adjust_pname"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body d-grid gap-2">
        <div class="small text-muted">Current Stock: <strong id="adjust_current"></strong></div>
        <div class="row g-2">
          <div class="col-6">
            <label class="form-label small fw-semibold">Quantity to Deduct *</label>
            <input type="number" name="qty" min="1" value="1" class="form-control form-control-sm" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Reason *</label>
            <select name="reason_type" class="form-select form-select-sm" required>
              <option value="damage">Damage</option>
              <option value="lost">Lost / Missing</option>
              <option value="expired">Expired</option>
              <option value="correction">Stock Correction</option>
            </select>
          </div>
        </div>
        <div>
          <label class="form-label small fw-semibold">Notes</label>
          <input type="text" name="notes" placeholder="Optional details" class="form-control form-control-sm">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-danger btn-sm">Apply Deduction</button>
      </div>
    </form>
  </div>
</div>

<!-- Threshold Modal -->
<div class="modal fade" id="thresholdModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-sm">
    <form method="post" action="inventory.php" class="modal-content rounded-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="update_threshold">
      <input type="hidden" name="product_id" id="thresh_pid">
      <div class="modal-header">
        <h5 class="modal-title fw-bold small">Thresholds: <span id="thresh_pname"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body d-grid gap-2">
        <div>
          <label class="form-label small fw-semibold">Low Stock Threshold</label>
          <input type="number" name="low_stock_threshold" id="thresh_low" min="0" class="form-control form-control-sm" required>
        </div>
        <div>
          <label class="form-label small fw-semibold">Reorder Point</label>
          <input type="number" name="reorder_point" id="thresh_reorder" min="0" class="form-control form-control-sm" required>
        </div>
        <div>
          <label class="form-label small fw-semibold">Cost Price (NPR)</label>
          <input type="number" step="0.01" min="0" name="cost_price_npr" id="thresh_cost" class="form-control form-control-sm">
        </div>
      </div>
      <div class="modal-footer">
        <button type="submit" class="btn btn-trunk btn-sm w-100">Save Thresholds</button>
      </div>
    </form>
  </div>
</div>

<!-- History Modal -->
<div class="modal fade" id="historyModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content rounded-4">
      <div class="modal-header">
        <h5 class="modal-title fw-bold">Stock History: <span id="hist_pname"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <h6 class="fw-bold small text-uppercase text-muted mb-2">Recent Inventory Logs</h6>
        <div class="table-responsive mb-4">
          <table class="table table-sm small mb-0">
            <thead><tr><th>Date</th><th>Type</th><th>Change</th><th>Before &rarr; After</th><th>Reason</th></tr></thead>
            <tbody id="hist_logs_body"></tbody>
          </table>
        </div>
        <h6 class="fw-bold small text-uppercase text-muted mb-2">Recorded Batches</h6>
        <div class="table-responsive">
          <table class="table table-sm small mb-0">
            <thead><tr><th>Batch No</th><th>Qty</th><th>Cost</th><th>Expiry</th><th>Received</th><th>Notes</th></tr></thead>
            <tbody id="hist_batches_body"></tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
const INV_LOGS = <?= json_encode($logsByProd, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const INV_BATCHES = <?= json_encode($batchesByProd, JSON_HEX_TAG | JSON_HEX_AMP) ?>;

function escHtml(s) {
  return String(s == null ? '' : s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function openRestockModal(pid, name, cost) {
  document.getElementById('restock_pid').value = pid;
  document.getElementById('restock_pname').textContent = name;
  document.getElementById('restock_cost').value = cost || '';
  new bootstrap.Modal(document.getElementById('restockModal')).show();
}

function openAdjustModal(pid, name, current) {
  document.getElementById('adjust_pid').value = pid;
  document.getElementById('adjust_pname').textContent = name;
  document.getElementById('adjust_current').textContent = current;
  new bootstrap.Modal(document.getElementById('adjustModal')).show();
}

function openThresholdModal(pid, name, low, reorder, cost) {
  document.getElementById('thresh_pid').value = pid;
  document.getElementById('thresh_pname').textContent = name;
  document.getElementById('thresh_low').value = low;
  document.getElementById('thresh_reorder').value = reorder;
  document.getElementById('thresh_cost').value = cost || '';
  new bootstrap.Modal(document.getElementById('thresholdModal')).show();
}

function openHistoryModal(pid, name) {
  document.getElementById('hist_pname').textContent = name;
  const logs = INV_LOGS[pid] || [];
  const batches = INV_BATCHES[pid] || [];

  const lb = document.getElementById('hist_logs_body');
  lb.innerHTML = logs.length === 0
    ? '<tr><td colspan="5" class="text-muted">No logs recorded yet.</td></tr>'
    : logs.map(l => {
        const ch = parseInt(l.quantity_change, 10);
        const cls = ch >= 0 ? 'text-success fw-bold' : 'text-danger fw-bold';
        return '<tr><td>' + escHtml(l.created_at) + '</td><td><span class="badge bg-light text-dark border">' + escHtml(l.change_type) + '</span></td><td class="' + cls + '">' + (ch >= 0 ? '+' : '') + ch + '</td><td>' + escHtml(l.quantity_before) + ' &rarr; ' + escHtml(l.quantity_after) + '</td><td>' + escHtml(l.reason || '') + '</td></tr>';
      }).join('');

  const bb = document.getElementById('hist_batches_body');
  bb.innerHTML = batches.length === 0
    ? '<tr><td colspan="6" class="text-muted">No batches recorded yet.</td></tr>'
    : batches.map(b => '<tr><td><code>' + escHtml(b.batch_no) + '</code></td><td>' + escHtml(b.quantity) + '</td><td>' + (b.cost_price_npr ? 'NPR ' + escHtml(b.cost_price_npr) : '—') + '</td><td>' + escHtml(b.expiry_date || '—') + '</td><td>' + escHtml(b.received_at) + '</td><td>' + escHtml(b.notes || '') + '</td></tr>').join('');

  new bootstrap.Modal(document.getElementById('historyModal')).show();
}
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
