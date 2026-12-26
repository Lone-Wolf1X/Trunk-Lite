<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/delivery_helpers.php';
require_admin();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_global') {
        $threshold = max(0, (int) ($_POST['free_delivery_threshold'] ?? 5000));
        $defFee = max(0, (int) ($_POST['default_delivery_fee'] ?? 150));
        $restrict = isset($_POST['restrict_delivery_to_zones']) ? '1' : '0';
        $enforceProd = isset($_POST['enforce_product_delivery_zones']) ? '1' : '0';
        $delegateSellers = isset($_POST['delegate_orders_to_sellers']) ? '1' : '0';

        $upd = $pdo->prepare(
            'INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $upd->execute(['free_delivery_threshold', (string) $threshold]);
        $upd->execute(['default_delivery_fee', (string) $defFee]);
        $upd->execute(['restrict_delivery_to_zones', $restrict]);
        $upd->execute(['enforce_product_delivery_zones', $enforceProd]);
        $upd->execute(['delegate_orders_to_sellers', $delegateSellers]);

        log_audit('admin', (int) $_SESSION['admin_id'], 'delivery_global_updated', "threshold={$threshold}, default_fee={$defFee}, restrict={$restrict}, enforce_prod={$enforceProd}, delegate_sellers={$delegateSellers}", 'settings', null);
        flash('success', 'Global delivery & operations rules saved.');
        redirect('delivery-zones.php');
    }

    if ($action === 'save_zone') {
        $province = trim((string) ($_POST['province'] ?? ''));
        $district = trim((string) ($_POST['district'] ?? ''));
        $municipality = trim((string) ($_POST['municipality'] ?? ''));
        $charge = max(0.0, (float) ($_POST['charge_npr'] ?? 150));
        $freeRule = in_array($_POST['free_rule'] ?? '', ['always_free', 'free_above', 'always_paid'], true)
            ? (string) $_POST['free_rule']
            : 'free_above';
        $freeAboveRaw = trim((string) ($_POST['free_above_npr'] ?? ''));
        $freeAbove = $freeAboveRaw !== '' ? max(0.0, (float) $freeAboveRaw) : global_free_delivery_threshold();
        $startDate = trim((string) ($_POST['free_start_date'] ?? ''));
        $endDate = trim((string) ($_POST['free_end_date'] ?? ''));
        $isAllowed = isset($_POST['is_allowed']) ? 1 : 0;
        $notes = trim((string) ($_POST['notes'] ?? ''));

        if ($province === '') {
            flash('error', 'Please select at least a Province.');
            redirect('delivery-zones.php');
        }

        $label = $municipality !== ''
            ? $municipality . ($district !== '' ? ', ' . $district : '')
            : ($district !== '' ? $district . ' District' : $province . ' (All)');

        $pdo->prepare(
            'INSERT INTO delivery_zones
             (province, district, municipality, label, charge_npr, free_rule, free_above_npr, free_start_date, free_end_date, is_allowed, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               label = VALUES(label),
               charge_npr = VALUES(charge_npr),
               free_rule = VALUES(free_rule),
               free_above_npr = VALUES(free_above_npr),
               free_start_date = VALUES(free_start_date),
               free_end_date = VALUES(free_end_date),
               is_allowed = VALUES(is_allowed),
               notes = VALUES(notes)'
        )->execute([
            $province,
            $district,
            $municipality,
            $label,
            $charge,
            $freeRule,
            $freeAbove,
            $startDate !== '' ? $startDate : null,
            $endDate !== '' ? $endDate : null,
            $isAllowed,
            $notes !== '' ? $notes : null,
        ]);

        log_audit('admin', (int) $_SESSION['admin_id'], 'delivery_zone_saved', "{$label} | fee={$charge} | rule={$freeRule} | allowed={$isAllowed}", 'delivery_zones', null);
        flash('success', "Saved delivery rule for {$label}.");
        redirect('delivery-zones.php');
    }

    if ($action === 'toggle_zone') {
        $zid = (int) ($_POST['zone_id'] ?? 0);
        $pdo->prepare('UPDATE delivery_zones SET is_allowed = IF(is_allowed = 1, 0, 1) WHERE zone_id = ?')->execute([$zid]);
        flash('success', 'Delivery location status toggled.');
        redirect('delivery-zones.php');
    }

    if ($action === 'delete_zone') {
        $zid = (int) ($_POST['zone_id'] ?? 0);
        $pdo->prepare('DELETE FROM delivery_zones WHERE zone_id = ?')->execute([$zid]);
        flash('success', 'Delivery location removed.');
        redirect('delivery-zones.php');
    }
}

$zones = $pdo->query('SELECT * FROM delivery_zones ORDER BY is_allowed DESC, province ASC, district ASC, municipality ASC')->fetchAll(PDO::FETCH_ASSOC);
$globalThreshold = (int) global_free_delivery_threshold();
$globalFee = (int) default_delivery_fee();
$restrictMode = is_delivery_restricted_to_zones();

$pageTitle = 'Delivery Locations & Charges — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Shipping &amp; Coverage</div>
        <h1 class="h3 fw-bold mb-0">Delivery <span class="text-trunk-gradient">Locations &amp; Charges</span></h1>
        <p class="small text-muted mb-0">Control where TRUNK delivers, which locations get free delivery (or NPR <?= number_format($globalThreshold) ?>+ threshold), and when charges apply.</p>
      </div>
      <a href="settings.php" class="btn btn-trunk-outline btn-sm">Store Settings &rarr;</a>
    </div>

    <!-- Global Rules -->
    <?php
      $enforceProdZones = is_product_delivery_zones_enforced();
      $delegateOrders = is_seller_order_delegation_enabled();
    ?>
    <form method="post" action="delivery-zones.php" class="bg-white border rounded-4 p-4 shadow-sm mb-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="save_global">
      <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <span class="badge <?= $restrictMode ? 'bg-warning text-dark' : 'bg-success-subtle text-success border border-success-subtle' ?> px-3 py-2">
          <?= $restrictMode ? 'Zone-Restricted Delivery Active' : '🇳🇵 All-Nepal Delivery Active (Default — Admin Reviews Orders)' ?>
        </span>
        <span class="small text-muted">Keep future switches OFF until logistics &amp; seller delegation are ready.</span>
      </div>
      <div class="row g-3 align-items-end">
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Global Free Delivery Threshold (NPR)</label>
          <input type="number" name="free_delivery_threshold" value="<?= $globalThreshold ?>" min="0" class="form-control rounded-3">
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Default Delivery Fee (NPR)</label>
          <input type="number" name="default_delivery_fee" value="<?= $globalFee ?>" min="0" class="form-control rounded-3">
        </div>
        <div class="col-md-4 d-grid gap-2">
          <div class="form-check form-switch p-2 px-3 rounded-3 border bg-light m-0">
            <input class="form-check-input ms-0 me-2" type="checkbox" name="restrict_delivery_to_zones" value="1" id="restrictSwitch" <?= $restrictMode ? 'checked' : '' ?>>
            <label class="form-check-label small fw-bold" for="restrictSwitch">Restrict checkout to configured zones only</label>
          </div>
          <div class="form-check form-switch p-2 px-3 rounded-3 border bg-light m-0">
            <input class="form-check-input ms-0 me-2" type="checkbox" name="enforce_product_delivery_zones" value="1" id="enforceProdSwitch" <?= $enforceProdZones ? 'checked' : '' ?>>
            <label class="form-check-label small fw-semibold" for="enforceProdSwitch">Enforce Product-Specific Zones (Future)</label>
          </div>
          <div class="form-check form-switch p-2 px-3 rounded-3 border bg-light m-0">
            <input class="form-check-input ms-0 me-2" type="checkbox" name="delegate_orders_to_sellers" value="1" id="delegateOrdersSwitch" <?= $delegateOrders ? 'checked' : '' ?>>
            <label class="form-check-label small fw-semibold" for="delegateOrdersSwitch">Delegate Order Processing to Sellers (Future)</label>
          </div>
        </div>
        <div class="col-md-2">
          <button type="submit" class="btn btn-trunk w-100 py-2">Save Rules</button>
        </div>
      </div>
    </form>

    <div class="row g-4">
      <!-- Add / Update Location Rule -->
      <div class="col-lg-4">
        <form method="post" action="delivery-zones.php" class="bg-white border rounded-4 p-4 shadow-sm d-grid gap-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_zone">
          <h2 class="h5 fw-bold mb-0">Configure Delivery Location</h2>
          <div id="dzLocationError" class="alert alert-danger small py-2 rounded-3 d-none mb-0"></div>

          <div>
            <label class="form-label small fw-semibold">Province *</label>
            <select name="province" id="dzProvince" class="form-select form-select-sm rounded-3" required></select>
          </div>
          <div>
            <label class="form-label small fw-semibold">District (leave blank for entire Province)</label>
            <select name="district" id="dzDistrict" class="form-select form-select-sm rounded-3"></select>
          </div>
          <div>
            <label class="form-label small fw-semibold">Municipality / VDC (leave blank for entire District)</label>
            <select name="municipality" id="dzMunicipality" class="form-select form-select-sm rounded-3"></select>
            <select id="dzWard_no" class="d-none"></select>
          </div>

          <div class="row g-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Delivery Charge (NPR)</label>
              <input type="number" name="charge_npr" value="120" min="0" step="1" class="form-control form-control-sm rounded-3" required>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Free Above (NPR)</label>
              <input type="number" name="free_above_npr" value="<?= $globalThreshold ?>" min="0" step="1" class="form-control form-control-sm rounded-3">
            </div>
          </div>

          <div>
            <label class="form-label small fw-semibold">Free Delivery Rule</label>
            <select name="free_rule" class="form-select form-select-sm rounded-3">
              <option value="free_above">Free on Orders &ge; Free-Above Amount (default NPR <?= number_format($globalThreshold) ?>+)</option>
              <option value="always_free">Always Free Delivery in this Location</option>
              <option value="always_paid">Always Charge in this Location (no free delivery)</option>
            </select>
          </div>

          <div class="row g-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Free Active From (opt.)</label>
              <input type="date" name="free_start_date" class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Free Active Until (opt.)</label>
              <input type="date" name="free_end_date" class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-12">
              <div class="form-text" style="font-size:.72rem;">Leave dates blank to always apply the selected rule; set dates to make free delivery active only during that window (outside those dates, the Delivery Charge applies).</div>
            </div>
          </div>

          <input type="text" name="notes" placeholder="Internal note (optional)" class="form-control form-control-sm rounded-3">

          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="is_allowed" value="1" id="dzAllowedSwitch" checked>
            <label class="form-check-label small fw-semibold" for="dzAllowedSwitch">Delivery Allowed in this Location</label>
          </div>

          <button type="submit" class="btn btn-trunk btn-sm rounded-pill">Save Location Rule</button>
        </form>
      </div>

      <!-- Saved Locations Table -->
      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 fw-bold mb-0">Configured Locations (<?= count($zones) ?>)</h2>
            <span class="badge <?= $restrictMode ? 'bg-warning text-dark' : 'bg-success' ?> rounded-pill">
              <?= $restrictMode ? 'Restricted: Configured Locations Only' : 'Open: All Areas (Fallback NPR ' . $globalFee . ')' ?>
            </span>
          </div>

          <?php if (!$zones): ?>
            <p class="small text-muted mb-0">No delivery locations configured yet. Add your first serviceable district or municipality on the left.</p>
          <?php else: ?>
            <div class="table-responsive">
              <table class="table table-sm align-middle small mb-0">
                <thead>
                  <tr>
                    <th>Location</th>
                    <th>Charge</th>
                    <th>Free Delivery Rule</th>
                    <th>Date Window</th>
                    <th>Status</th>
                    <th>Actions</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($zones as $z): ?>
                    <tr>
                      <td>
                        <div class="fw-bold"><?= e($z['label'] ?: $z['province']) ?></div>
                        <div class="text-muted" style="font-size:.75rem;">
                          <?= e($z['province']) ?>
                          <?= $z['district'] !== '' ? ' &rsaquo; ' . e($z['district']) : ' &rsaquo; All Districts' ?>
                          <?= $z['municipality'] !== '' ? ' &rsaquo; ' . e($z['municipality']) : '' ?>
                        </div>
                      </td>
                      <td class="fw-semibold"><?= money($z['charge_npr']) ?></td>
                      <td>
                        <?php if ($z['free_rule'] === 'always_free'): ?>
                          <span class="badge bg-success-subtle text-success border border-success-subtle">Always Free</span>
                        <?php elseif ($z['free_rule'] === 'always_paid'): ?>
                          <span class="badge bg-danger-subtle text-danger border border-danger-subtle">Always Charge</span>
                        <?php else: ?>
                          <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Free &ge; <?= money($z['free_above_npr'] ?: $globalThreshold) ?></span>
                        <?php endif; ?>
                      </td>
                      <td class="text-muted">
                        <?php if (!empty($z['free_start_date']) || !empty($z['free_end_date'])): ?>
                          <?= e($z['free_start_date'] ?: 'Any') ?> &rarr; <?= e($z['free_end_date'] ?: 'Any') ?>
                        <?php else: ?>
                          Always
                        <?php endif; ?>
                      </td>
                      <td>
                        <span class="badge <?= (int) $z['is_allowed'] === 1 ? 'bg-success' : 'bg-secondary' ?>">
                          <?= (int) $z['is_allowed'] === 1 ? 'Allowed' : 'Blocked' ?>
                        </span>
                      </td>
                      <td>
                        <div class="d-flex gap-1">
                          <form method="post" action="delivery-zones.php" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="toggle_zone">
                            <input type="hidden" name="zone_id" value="<?= (int) $z['zone_id'] ?>">
                            <button type="submit" class="btn btn-outline-primary btn-sm py-0 px-2 rounded-pill">
                              <?= (int) $z['is_allowed'] === 1 ? 'Block' : 'Allow' ?>
                            </button>
                          </form>
                          <form method="post" action="delivery-zones.php" class="m-0">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete_zone">
                            <input type="hidden" name="zone_id" value="<?= (int) $z['zone_id'] ?>">
                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2 rounded-pill">Delete</button>
                          </form>
                        </div>
                      </td>
                    </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<script src="../assets/js/locations.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  // Reuse Nepal locations API cleanly from /admin/ via relative ../api/locations.php
  const provEl = document.getElementById('dzProvince');
  const distEl = document.getElementById('dzDistrict');
  const munEl = document.getElementById('dzMunicipality');
  const errEl = document.getElementById('dzLocationError');
  const setOpts = (el, items, placeholder) => {
    el.innerHTML = `<option value="">${placeholder}</option>`;
    items.forEach(it => {
      const opt = document.createElement('option');
      opt.value = it.value;
      opt.textContent = it.label;
      el.appendChild(opt);
    });
  };
  const getJson = async (url) => {
    const r = await fetch(url);
    const j = await r.json();
    if (!r.ok || !j.ok) throw new Error(j.error || 'Could not load locations');
    return j.data || [];
  };
  getJson('../api/locations.php?type=provinces&lang=en')
    .then(rows => setOpts(provEl, rows, 'Select Province'))
    .catch(e => { errEl.textContent = e.message; errEl.classList.remove('d-none'); });

  provEl.addEventListener('change', () => {
    setOpts(distEl, [], '-- Entire Province --');
    setOpts(munEl, [], '-- Entire District --');
    if (!provEl.value) return;
    getJson('../api/locations.php?type=districts&lang=en&province=' + encodeURIComponent(provEl.value))
      .then(rows => setOpts(distEl, rows, '-- Entire Province --'));
  });
  distEl.addEventListener('change', () => {
    setOpts(munEl, [], '-- Entire District --');
    if (!provEl.value || !distEl.value) return;
    getJson('../api/locations.php?type=municipalities&lang=en&province=' + encodeURIComponent(provEl.value) + '&district=' + encodeURIComponent(distEl.value))
      .then(rows => setOpts(munEl, rows, '-- Entire District --'));
  });
});
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
