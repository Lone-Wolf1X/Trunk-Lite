<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/payment_methods_helper.php';
require_once __DIR__ . '/../includes/app_release_helper.php';
require_admin();

$pdo = db();
$adminId = (int) ($_SESSION['admin_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $adminPassword = (string) ($_POST['admin_password'] ?? '');

    if (!verify_admin_password($pdo, $adminId, $adminPassword)) {
        flash('error', 'Incorrect Admin password. Security verification failed.');
        redirect('app-releases.php');
    }

    if ($action === 'publish') {
        $appKey = ($_POST['app_key'] ?? 'customer') === 'seller' ? 'seller' : 'customer';
        $versionCode = (int) ($_POST['version_code'] ?? 0);
        $versionName = trim((string) ($_POST['version_name'] ?? ''));
        $notes = trim((string) ($_POST['release_notes'] ?? ''));
        $forceUpdate = isset($_POST['force_update']) ? 1 : 0;
        $sourceMode = (string) ($_POST['source_mode'] ?? 'upload');

        if ($versionCode <= 0 || $versionName === '') {
            flash('error', 'Version Code (integer > 0) and Version Name (e.g. 1.0.2) are required.');
            redirect('app-releases.php');
        }

        $apkPath = '';
        $fileSize = 0;
        $sha256 = '';

        if ($sourceMode === 'existing') {
            $existingRel = trim((string) ($_POST['existing_apk'] ?? ''));
            $baseName = basename($existingRel);
            $abs = dirname(__DIR__) . '/assets/uploads/apk/' . $baseName;
            if ($baseName === '' || strtolower(pathinfo($baseName, PATHINFO_EXTENSION)) !== 'apk' || !is_file($abs)) {
                flash('error', 'Selected APK file was not found in assets/uploads/apk/.');
                redirect('app-releases.php');
            }
            $apkPath = 'assets/uploads/apk/' . $baseName;
            $fileSize = (int) filesize($abs);
            $sha256 = (string) hash_file('sha256', $abs);
        } elseif ($sourceMode === 'url') {
            $apkPath = trim((string) ($_POST['external_url'] ?? ''));
            $sha256 = strtolower(trim((string) ($_POST['manual_sha256'] ?? '')));
            if (!preg_match('#^https://#i', $apkPath)) {
                flash('error', 'External APK URL must start with https:// for security.');
                redirect('app-releases.php');
            }
            if (!preg_match('/^[a-f0-9]{64}$/', $sha256)) {
                flash('error', 'A valid 64-character SHA-256 checksum is required for external APK URLs.');
                redirect('app-releases.php');
            }
        } else {
            $up = store_uploaded_apk($_FILES['apk_file'] ?? [], $appKey, $versionName);
            if (empty($up['ok'])) {
                flash('error', (string) ($up['message'] ?? 'APK upload failed.'));
                redirect('app-releases.php');
            }
            $apkPath = (string) $up['path'];
            $fileSize = (int) $up['size'];
            $sha256 = (string) $up['sha256'];
        }

        $pdo->prepare(
            'INSERT INTO app_releases (app_key, version_code, version_name, apk_path, file_size_bytes, sha256_hash, release_notes, force_update, is_active, uploaded_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)'
        )->execute([$appKey, $versionCode, $versionName, $apkPath, $fileSize, $sha256, $notes !== '' ? $notes : null, $forceUpdate, $adminId]);

        audit_log($pdo, $adminId, 'admin', 'app_release_published', 'app_releases', (int) $pdo->lastInsertId(), "Published {$appKey} v{$versionName} ({$versionCode})");
        flash('success', "Published {$appKey} APK v{$versionName} (build {$versionCode}). SHA-256 verified!");
        redirect('app-releases.php');
    }

    if ($action === 'toggle') {
        $releaseId = (int) ($_POST['release_id'] ?? 0);
        if ($releaseId > 0) {
            $pdo->prepare('UPDATE app_releases SET is_active = 1 - is_active WHERE release_id = ?')->execute([$releaseId]);
            audit_log($pdo, $adminId, 'admin', 'app_release_toggled', 'app_releases', $releaseId, 'Toggled APK release active flag');
            flash('success', 'Release status updated.');
        }
        redirect('app-releases.php');
    }
}

$releases = list_app_releases($pdo);
$serverApks = list_uploaded_apk_files();
$maxUpload = ini_get('upload_max_filesize') ?: 'unknown';
$maxPost = ini_get('post_max_size') ?: 'unknown';

$pageTitle = 'Android App Releases — Admin';
require __DIR__ . '/../includes/header.php';
?>

<div class="container-fluid py-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.1em;">Mobile App Distribution</div>
      <h1 class="h3 fw-bold mb-0">Android <span class="text-trunk-gradient">APK Releases</span></h1>
    </div>
    <a href="../download-app.php" target="_blank" class="btn btn-outline-success rounded-pill btn-sm">
      <i class="bi bi-box-arrow-up-right me-1"></i>Open Public Download Page
    </a>
  </div>

  <div class="row g-4">
    <div class="col-lg-5">
      <div class="bg-white border rounded-4 p-4 shadow-sm">
        <h2 class="h5 fw-bold mb-1">Publish New APK Release</h2>
        <p class="small text-muted mb-3">
          In-app updater aur website download page automatically latest active build serve karte hain.
          <br>PHP Upload Limit: <code><?= e($maxUpload) ?></code> (Post: <code><?= e($maxPost) ?></code>)
        </p>

        <form method="post" action="app-releases.php" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="publish">

          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label small fw-semibold">App Target</label>
              <select name="app_key" class="form-select rounded-3">
                <option value="customer">Customer App (trunk_app)</option>
                <option value="seller">Seller App (trunk_seller)</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Source Mode</label>
              <select name="source_mode" id="apkSourceMode" class="form-select rounded-3">
                <option value="upload">Upload .apk File</option>
                <option value="existing">Pick Server File (assets/uploads/apk)</option>
                <option value="url">External HTTPS APK URL</option>
              </select>
            </div>
          </div>

          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label small fw-semibold">Version Code *</label>
              <input type="number" name="version_code" min="1" required placeholder="e.g. 2" class="form-control rounded-3">
              <div class="form-text">Must be higher than previous build.</div>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Version Name *</label>
              <input type="text" name="version_name" required placeholder="e.g. 1.0.1" class="form-control rounded-3">
            </div>
          </div>

          <div id="modeUploadBox" class="mb-3">
            <label class="form-label small fw-semibold">APK File (.apk)</label>
            <input type="file" name="apk_file" accept=".apk,application/vnd.android.package-archive" class="form-control rounded-3">
          </div>

          <div id="modeExistingBox" class="mb-3 d-none">
            <label class="form-label small fw-semibold">Select Uploaded Server APK</label>
            <select name="existing_apk" class="form-select rounded-3">
              <?php if (!$serverApks): ?>
                <option value="">No .apk files in assets/uploads/apk/</option>
              <?php else: ?>
                <?php foreach ($serverApks as $f): ?>
                  <option value="<?= e($f['name']) ?>"><?= e($f['name']) ?> (<?= e(format_bytes_human((int) $f['size'])) ?>)</option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
            <div class="form-text">Upload large APKs via <code>scp</code> to <code>assets/uploads/apk/</code> if needed.</div>
          </div>

          <div id="modeUrlBox" class="mb-3 d-none">
            <label class="form-label small fw-semibold">HTTPS APK URL</label>
            <input type="url" name="external_url" placeholder="https://..." class="form-control rounded-3 mb-2">
            <label class="form-label small fw-semibold">SHA-256 Checksum (64 hex chars)</label>
            <input type="text" name="manual_sha256" maxlength="64" placeholder="64-char sha256..." class="form-control rounded-3">
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Release Notes</label>
            <textarea name="release_notes" rows="3" placeholder="What changed in this build..." class="form-control rounded-3"></textarea>
          </div>

          <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="force_update" value="1" id="forceUpdateChk">
            <label class="form-check-label small fw-semibold" for="forceUpdateChk">Force update dialog on older versions</label>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold text-danger">Confirm Admin Password *</label>
            <input type="password" name="admin_password" required placeholder="Re-enter your admin password" class="form-control rounded-3">
          </div>

          <button type="submit" class="btn btn-trunk w-100">
            <i class="bi bi-cloud-upload me-1"></i>Publish Release
          </button>
        </form>
      </div>
    </div>

    <div class="col-lg-7">
      <div class="bg-white border rounded-4 p-4 shadow-sm">
        <h2 class="h5 fw-bold mb-3">Published Releases</h2>
        <?php if (!$releases): ?>
          <div class="text-muted small py-4 text-center">No APK releases published yet.</div>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table align-middle small">
              <thead>
                <tr>
                  <th>App / Version</th>
                  <th>Size &amp; SHA-256</th>
                  <th>Status</th>
                  <th class="text-end">Action</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($releases as $r): ?>
                  <tr>
                    <td>
                      <span class="badge bg-light text-dark border text-uppercase mb-1"><?= e((string) $r['app_key']) ?></span>
                      <div class="fw-bold">v<?= e((string) $r['version_name']) ?> <span class="text-muted">(build <?= (int) $r['version_code'] ?>)</span></div>
                      <?php if (!empty($r['release_notes'])): ?>
                        <div class="text-muted" style="max-width:240px;"><?= e((string) $r['release_notes']) ?></div>
                      <?php endif; ?>
                      <div class="text-muted"><?= e((string) $r['created_at']) ?></div>
                    </td>
                    <td>
                      <div><?= e(format_bytes_human((int) $r['file_size_bytes'])) ?></div>
                      <code class="d-inline-block text-truncate" style="max-width:150px;" title="<?= e((string) $r['sha256_hash']) ?>"><?= e(substr((string) $r['sha256_hash'], 0, 16)) ?>...</code>
                    </td>
                    <td>
                      <?php if ((int) $r['is_active'] === 1): ?>
                        <span class="badge bg-success-subtle text-success">Active</span>
                      <?php else: ?>
                        <span class="badge bg-secondary-subtle text-secondary">Inactive</span>
                      <?php endif; ?>
                      <?php if ((int) $r['force_update'] === 1): ?>
                        <span class="badge bg-warning-subtle text-warning-emphasis d-block mt-1">Force</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-end">
                      <form method="post" action="app-releases.php" class="d-inline-flex gap-1 align-items-center">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="release_id" value="<?= (int) $r['release_id'] ?>">
                        <input type="password" name="admin_password" required placeholder="Password" class="form-control form-control-sm" style="width:105px;">
                        <button type="submit" class="btn btn-sm btn-outline-secondary"><?= (int) $r['is_active'] === 1 ? 'Disable' : 'Enable' ?></button>
                      </form>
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

<script>
(function () {
  const sel = document.getElementById('apkSourceMode');
  const uBox = document.getElementById('modeUploadBox');
  const eBox = document.getElementById('modeExistingBox');
  const lBox = document.getElementById('modeUrlBox');
  const sync = () => {
    const v = sel?.value || 'upload';
    uBox?.classList.toggle('d-none', v !== 'upload');
    eBox?.classList.toggle('d-none', v !== 'existing');
    lBox?.classList.toggle('d-none', v !== 'url');
  };
  sel?.addEventListener('change', sync);
  sync();
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
