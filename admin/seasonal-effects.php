<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/seasonal_helpers.php';
require_admin();

$pdo = db();
$types = seasonal_effect_types();

function parse_ktm_datetime(string $raw): string
{
    $raw = trim($raw);
    if ($raw === '') {
        return '';
    }
    $raw = str_replace('T', ' ', $raw);
    if (strlen($raw) === 16) {
        $raw .= ':00';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $raw, new DateTimeZone('Asia/Kathmandu'));
    return $dt ? $dt->format('Y-m-d H:i:s') : '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_global') {
        $enabled = isset($_POST['seasonal_effects_enabled']) ? '1' : '0';
        $override = (string) ($_POST['seasonal_override'] ?? 'auto');
        if ($override !== 'auto' && !isset($types[$override])) {
            $override = 'auto';
        }
        $stmt = $pdo->prepare(
            'INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $stmt->execute(['seasonal_effects_enabled', $enabled]);
        $stmt->execute(['seasonal_override', $override]);
        flash('success', 'Global seasonal effect settings saved.');
        redirect('seasonal-effects.php');
    }

    if ($action === 'save_schedule') {
        $effectId = (int) ($_POST['effect_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $effectType = (string) ($_POST['effect_type'] ?? 'snow');
        $startAt = parse_ktm_datetime((string) ($_POST['start_at'] ?? ''));
        $endAt = parse_ktm_datetime((string) ($_POST['end_at'] ?? ''));
        $intensity = in_array($_POST['intensity'] ?? 'medium', ['low', 'medium', 'high'], true) ? (string) $_POST['intensity'] : 'medium';
        $priority = max(1, min(100, (int) ($_POST['priority'] ?? 10)));
        $accumulate = isset($_POST['accumulate']) ? 1 : 0;
        $showOnMobile = isset($_POST['show_on_mobile']) ? 1 : 0;
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($name === '' || !isset($types[$effectType]) || $startAt === '' || $endAt === '' || $endAt < $startAt) {
            flash('danger', 'Please provide a valid name, effect type, and end date after start date.');
            redirect('seasonal-effects.php' . ($effectId ? '?edit=' . $effectId : ''));
        }

        if ($effectId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE seasonal_effects
                 SET name = ?, effect_type = ?, start_at = ?, end_at = ?, intensity = ?,
                     accumulate = ?, show_on_mobile = ?, priority = ?, is_active = ?
                 WHERE effect_id = ?'
            );
            $stmt->execute([$name, $effectType, $startAt, $endAt, $intensity, $accumulate, $showOnMobile, $priority, $isActive, $effectId]);
            flash('success', 'Seasonal schedule updated.');
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO seasonal_effects (name, effect_type, start_at, end_at, intensity, accumulate, show_on_mobile, priority, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$name, $effectType, $startAt, $endAt, $intensity, $accumulate, $showOnMobile, $priority, $isActive]);
            flash('success', 'New seasonal schedule added.');
        }
        redirect('seasonal-effects.php');
    }

    if ($action === 'toggle') {
        $effectId = (int) ($_POST['effect_id'] ?? 0);
        if ($effectId > 0) {
            $pdo->prepare('UPDATE seasonal_effects SET is_active = 1 - is_active WHERE effect_id = ?')->execute([$effectId]);
            flash('success', 'Schedule status toggled.');
        }
        redirect('seasonal-effects.php');
    }

    if ($action === 'delete') {
        $effectId = (int) ($_POST['effect_id'] ?? 0);
        if ($effectId > 0) {
            $pdo->prepare('DELETE FROM seasonal_effects WHERE effect_id = ?')->execute([$effectId]);
            flash('success', 'Schedule deleted.');
        }
        redirect('seasonal-effects.php');
    }
}

$editId = (int) ($_GET['edit'] ?? 0);
$editRow = null;
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM seasonal_effects WHERE effect_id = ? LIMIT 1');
    $st->execute([$editId]);
    $editRow = $st->fetch() ?: null;
}

$schedules = $pdo->query('SELECT * FROM seasonal_effects ORDER BY start_at ASC, priority DESC')->fetchAll();
$masterEnabled = setting('seasonal_effects_enabled', '1') === '1';
$override = setting('seasonal_override', 'auto');
$nowKtm = seasonal_now_ktm();
$currentEffect = active_seasonal_effect();

$pageTitle = 'Seasonal Effects & Schedule — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Storefront Atmosphere</div>
        <h1 class="h3 fw-bold mb-1">Nepal <span class="text-trunk-gradient">Seasonal Effects</span></h1>
        <div class="small text-muted">
          Nepal time (Asia/Kathmandu): <strong><?= e($nowKtm) ?></strong>
          &middot; Active now:
          <?php if ($currentEffect): ?>
            <span class="badge bg-success-subtle text-success border border-success-subtle">
              <i class="bi <?= e($types[$currentEffect['type']]['icon'] ?? 'bi-stars') ?> me-1"></i>
              <?= e($currentEffect['name']) ?> (<?= e($types[$currentEffect['type']]['label'] ?? $currentEffect['type']) ?>)
            </span>
          <?php else: ?>
            <span class="badge bg-secondary-subtle text-secondary">Off (No active effect)</span>
          <?php endif; ?>
        </div>
      </div>
      <div class="d-flex gap-2">
        <a href="../index.php" target="_blank" class="btn btn-outline-success btn-sm rounded-3">
          <i class="bi bi-box-arrow-up-right me-1"></i>View Live Storefront
        </a>
      </div>
    </div>

    <div class="row g-4">
      <div class="col-lg-4 d-grid gap-4 align-content-start">
        <!-- Global Master Control -->
        <form method="post" action="seasonal-effects.php" class="bg-white border rounded-4 p-4 shadow-sm d-grid gap-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_global">
          <h2 class="h6 fw-bold mb-0"><i class="bi bi-power me-2 text-success"></i>Master Toggle &amp; Override</h2>

          <div class="form-check form-switch p-3 rounded-3 border" style="background:var(--trunk-mint-bg);">
            <input class="form-check-input ms-0 me-2" type="checkbox" name="seasonal_effects_enabled" value="1" id="fxMasterSwitch" <?= $masterEnabled ? 'checked' : '' ?>>
            <label class="form-check-label fw-bold" for="fxMasterSwitch">Enable Seasonal Effects</label>
            <div class="small text-muted">Turn OFF anytime to disable all animations across the storefront.</div>
          </div>

          <div>
            <label class="form-label small fw-semibold">Mode / Override</label>
            <select name="seasonal_override" class="form-select rounded-3">
              <option value="auto" <?= $override === 'auto' ? 'selected' : '' ?>>Auto — Follow Date Schedule Below (Recommended)</option>
              <?php foreach ($types as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= $override === $key ? 'selected' : '' ?>>Force: <?= e($meta['label']) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">Use "Force" only when testing or overriding the calendar manually.</div>
          </div>

          <button type="submit" class="btn btn-trunk btn-sm">Save Master Settings</button>
        </form>

        <!-- Add / Edit Schedule -->
        <form method="post" action="seasonal-effects.php" class="bg-white border rounded-4 p-4 shadow-sm d-grid gap-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_schedule">
          <input type="hidden" name="effect_id" value="<?= (int) ($editRow['effect_id'] ?? 0) ?>">

          <div class="d-flex justify-content-between align-items-center">
            <h2 class="h6 fw-bold mb-0">
              <i class="bi bi-calendar-event me-2 text-success"></i><?= $editRow ? 'Edit Schedule' : 'Add Date Schedule' ?>
            </h2>
            <?php if ($editRow): ?>
              <a href="seasonal-effects.php" class="small text-decoration-none">Cancel edit</a>
            <?php endif; ?>
          </div>

          <div>
            <label class="form-label small fw-semibold">Schedule Name</label>
            <input type="text" name="name" required value="<?= e((string) ($editRow['name'] ?? '')) ?>" placeholder="e.g. Valentine Week 2027" class="form-control rounded-3">
          </div>

          <div>
            <label class="form-label small fw-semibold">Nepal Season / Festival Effect</label>
            <select name="effect_type" class="form-select rounded-3">
              <?php $selType = (string) ($editRow['effect_type'] ?? 'snow'); ?>
              <?php foreach ($types as $key => $meta): ?>
                <option value="<?= e($key) ?>" <?= $selType === $key ? 'selected' : '' ?>><?= e($meta['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="row g-2">
            <div class="col-12">
              <label class="form-label small fw-semibold">Start Date &amp; Time (Kathmandu)</label>
              <?php $sVal = $editRow ? str_replace(' ', 'T', substr((string) $editRow['start_at'], 0, 16)) : date('Y-m-d\TH:i'); ?>
              <input type="datetime-local" name="start_at" required value="<?= e($sVal) ?>" class="form-control rounded-3">
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold">End Date &amp; Time (Kathmandu)</label>
              <?php $eVal = $editRow ? str_replace(' ', 'T', substr((string) $editRow['end_at'], 0, 16)) : date('Y-m-d\T23:59', strtotime('+7 days')); ?>
              <input type="datetime-local" name="end_at" required value="<?= e($eVal) ?>" class="form-control rounded-3">
            </div>
          </div>

          <div class="row g-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Intensity</label>
              <?php $selInt = (string) ($editRow['intensity'] ?? 'medium'); ?>
              <select name="intensity" class="form-select rounded-3">
                <option value="low" <?= $selInt === 'low' ? 'selected' : '' ?>>Low (Light)</option>
                <option value="medium" <?= $selInt === 'medium' ? 'selected' : '' ?>>Medium</option>
                <option value="high" <?= $selInt === 'high' ? 'selected' : '' ?>>High (Rich)</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Priority</label>
              <input type="number" name="priority" min="1" max="100" value="<?= (int) ($editRow['priority'] ?? 40) ?>" class="form-control rounded-3">
              <div class="form-text">Higher wins on overlap.</div>
            </div>
          </div>

          <div class="d-grid gap-2 pt-1">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="accumulate" id="fxAcc" <?= ($editRow ? (int) $editRow['accumulate'] : 1) ? 'checked' : '' ?>>
              <label class="form-check-label small" for="fxAcc">Settle on buttons &amp; cards (melt/drip effect)</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="show_on_mobile" id="fxMob" <?= ($editRow ? (int) $editRow['show_on_mobile'] : 1) ? 'checked' : '' ?>>
              <label class="form-check-label small" for="fxMob">Show on mobile devices</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="is_active" id="fxAct" <?= ($editRow ? (int) $editRow['is_active'] : 1) ? 'checked' : '' ?>>
              <label class="form-check-label small" for="fxAct">Schedule enabled</label>
            </div>
          </div>

          <button type="submit" class="btn btn-trunk"><?= $editRow ? 'Update Schedule' : 'Add Schedule' ?></button>
        </form>
      </div>

      <!-- Schedules Table + Preview Grid -->
      <div class="col-lg-8 d-grid gap-4 align-content-start">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h6 fw-bold mb-0"><i class="bi bi-calendar3 me-2 text-success"></i>Scheduled Nepal Seasons &amp; Festivals (<?= count($schedules) ?>)</h2>
          </div>

          <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>Name &amp; Effect</th>
                  <th>Date Window (KTM)</th>
                  <th>Settings</th>
                  <th>Status</th>
                  <th class="text-end">Actions</th>
                </tr>
              </thead>
              <tbody>
                <?php if (!$schedules): ?>
                  <tr><td colspan="5" class="text-center text-muted py-4">No schedules yet. Add one on the left.</td></tr>
                <?php endif; ?>
                <?php foreach ($schedules as $row): ?>
                  <?php
                    $tMeta = $types[$row['effect_type']] ?? ['label' => $row['effect_type'], 'icon' => 'bi-stars'];
                    $isLive = ((int) $row['is_active'] === 1) && ($row['start_at'] <= $nowKtm) && ($row['end_at'] >= $nowKtm);
                    $isUpcoming = ((int) $row['is_active'] === 1) && ($row['start_at'] > $nowKtm);
                  ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e((string) $row['name']) ?></div>
                      <div class="small text-muted">
                        <i class="bi <?= e($tMeta['icon']) ?> me-1"></i><?= e($tMeta['label']) ?>
                      </div>
                    </td>
                    <td class="small">
                      <div><?= e(substr((string) $row['start_at'], 0, 16)) ?></div>
                      <div class="text-muted">to <?= e(substr((string) $row['end_at'], 0, 16)) ?></div>
                    </td>
                    <td class="small">
                      <span class="badge bg-light text-dark border"><?= e(ucfirst((string) $row['intensity'])) ?></span>
                      <span class="badge bg-light text-dark border">P<?= (int) $row['priority'] ?></span>
                      <?php if ((int) $row['accumulate'] === 1): ?>
                        <span class="badge bg-info-subtle text-info-emphasis">Settle</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <?php if ((int) $row['is_active'] !== 1): ?>
                        <span class="badge bg-secondary-subtle text-secondary">Off</span>
                      <?php elseif ($isLive): ?>
                        <span class="badge bg-success">LIVE NOW</span>
                      <?php elseif ($isUpcoming): ?>
                        <span class="badge bg-primary-subtle text-primary">Upcoming</span>
                      <?php else: ?>
                        <span class="badge bg-light text-muted border">Ended</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                      <a href="../index.php?effect_preview=<?= urlencode((string) $row['effect_type']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm" title="Preview">
                        <i class="bi bi-eye"></i>
                      </a>
                      <a href="seasonal-effects.php?edit=<?= (int) $row['effect_id'] ?>" class="btn btn-outline-primary btn-sm" title="Edit">
                        <i class="bi bi-pencil"></i>
                      </a>
                      <form method="post" action="seasonal-effects.php" class="d-inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="effect_id" value="<?= (int) $row['effect_id'] ?>">
                        <button type="submit" class="btn btn-outline-warning btn-sm" title="Toggle On/Off">
                          <i class="bi bi-power"></i>
                        </button>
                      </form>
                      <form method="post" action="seasonal-effects.php" class="d-inline" onsubmit="return confirm('Delete this schedule?');">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="effect_id" value="<?= (int) $row['effect_id'] ?>">
                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete">
                          <i class="bi bi-trash"></i>
                        </button>
                      </form>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Quick Preview All 10 Nepal Effects -->
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h6 fw-bold mb-3"><i class="bi bi-magic me-2 text-success"></i>Preview Any Effect Live (Admin Only)</h2>
          <div class="row g-2">
            <?php foreach ($types as $key => $meta): ?>
              <div class="col-md-6">
                <a href="../index.php?effect_preview=<?= urlencode($key) ?>" target="_blank" class="d-flex align-items-center justify-content-between p-2.5 border rounded-3 text-decoration-none text-dark bg-light-subtle">
                  <div class="pe-2">
                    <div class="small fw-bold"><i class="bi <?= e($meta['icon']) ?> me-1 text-success"></i><?= e($meta['label']) ?></div>
                    <div class="text-muted" style="font-size:11px;"><?= e($meta['hint']) ?></div>
                  </div>
                  <span class="badge bg-success-subtle text-success">Preview</span>
                </a>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
