<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/payment_methods_helper.php';
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $confirmPass = (string) ($_POST['confirm_password'] ?? '');

    if (!verify_admin_password($pdo, $adminId, $confirmPass)) {
        flash('error', 'Admin password verification failed. Please enter your current password to modify payment settings.');
        redirect('payment-methods.php');
    }

    if ($action === 'toggle_cod') {
        $codVal = isset($_POST['cod_enabled']) ? '1' : '0';
        $pdo->prepare(
            'INSERT INTO site_settings (setting_key, setting_value) VALUES ("cod_enabled", ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        )->execute([$codVal]);

        log_audit('admin', $adminId, 'payment_cod_updated', 'cod_enabled=' . $codVal, 'settings', null);
        flash('success', 'Cash on Delivery (COD) turned ' . ($codVal === '1' ? 'ON' : 'OFF') . '.');
        redirect('payment-methods.php');
    }

    if ($action === 'save_method') {
        $methodId = (int) ($_POST['method_id'] ?? 0);
        $type = ($_POST['type'] ?? 'wallet') === 'bank' ? 'bank' : 'wallet';
        $code = strtolower(trim((string) ($_POST['code'] ?? ($type === 'bank' ? 'bank_transfer' : 'bank_qr'))));
        if (!in_array($code, ['esewa', 'khalti', 'bank_qr', 'bank_transfer'], true)) {
            $code = $type === 'bank' ? 'bank_transfer' : 'bank_qr';
        }
        $title = trim((string) ($_POST['title'] ?? ''));
        $accName = trim((string) ($_POST['account_name'] ?? ''));
        $accNumber = trim((string) ($_POST['account_number'] ?? ''));
        $branch = trim((string) ($_POST['branch_name'] ?? ''));
        $instructions = trim((string) ($_POST['instructions'] ?? ''));
        $sortOrder = (int) ($_POST['sort_order'] ?? 0);
        $isActive = isset($_POST['is_active']) ? 1 : 0;

        if ($title === '' || $accName === '' || $accNumber === '') {
            flash('error', 'Title, Account Name, and Wallet ID / Account Number are required.');
            redirect('payment-methods.php' . ($methodId > 0 ? '?edit=' . $methodId : ''));
        }

        $existing = $methodId > 0 ? get_payment_method_by_id($pdo, $methodId) : null;
        $qrPath = $existing['qr_image_path'] ?? null;

        if (!empty($_FILES['qr_image']['name'])) {
            $uploaded = safe_upload_image($_FILES['qr_image'], 'qr', 5242880);
            if ($uploaded === null) {
                flash('error', 'Invalid QR image. Upload a JPG, PNG, or WebP up to 5 MB.');
                redirect('payment-methods.php' . ($methodId > 0 ? '?edit=' . $methodId : ''));
            }
            $qrPath = $uploaded;
        }
        if (isset($_POST['remove_qr'])) {
            $qrPath = null;
        }

        if ($existing) {
            $pdo->prepare(
                'UPDATE payment_methods
                 SET type = ?, code = ?, title = ?, account_name = ?, account_number = ?,
                     branch_name = ?, qr_image_path = ?, instructions = ?, is_active = ?, sort_order = ?
                 WHERE method_id = ?'
            )->execute([
                $type,
                $code,
                $title,
                $accName,
                $accNumber,
                $type === 'bank' && $branch !== '' ? $branch : null,
                $qrPath,
                $instructions !== '' ? $instructions : null,
                $isActive,
                $sortOrder,
                $methodId,
            ]);
            log_audit('admin', $adminId, 'payment_method_updated', "{$title} ({$type}) active={$isActive}", 'payment_methods', $methodId);
            flash('success', "Updated payment method: {$title}");
        } else {
            $pdo->prepare(
                'INSERT INTO payment_methods
                 (type, code, title, account_name, account_number, branch_name, qr_image_path, instructions, is_active, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $type,
                $code,
                $title,
                $accName,
                $accNumber,
                $type === 'bank' && $branch !== '' ? $branch : null,
                $qrPath,
                $instructions !== '' ? $instructions : null,
                $isActive,
                $sortOrder,
            ]);
            $newId = (int) $pdo->lastInsertId();
            log_audit('admin', $adminId, 'payment_method_created', "{$title} ({$type}) active={$isActive}", 'payment_methods', $newId);
            flash('success', "Added payment method: {$title}");
        }
        redirect('payment-methods.php');
    }

    if ($action === 'toggle_method') {
        $methodId = (int) ($_POST['method_id'] ?? 0);
        $pm = get_payment_method_by_id($pdo, $methodId);
        if ($pm) {
            $next = (int) $pm['is_active'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE payment_methods SET is_active = ? WHERE method_id = ?')->execute([$next, $methodId]);
            log_audit('admin', $adminId, 'payment_method_toggled', "{$pm['title']} -> active={$next}", 'payment_methods', $methodId);
            flash('success', "{$pm['title']} " . ($next ? 'enabled' : 'disabled') . '.');
        }
        redirect('payment-methods.php');
    }

    if ($action === 'delete_method') {
        $methodId = (int) ($_POST['method_id'] ?? 0);
        $pm = get_payment_method_by_id($pdo, $methodId);
        if ($pm) {
            $pdo->prepare('DELETE FROM payment_methods WHERE method_id = ?')->execute([$methodId]);
            log_audit('admin', $adminId, 'payment_method_deleted', "{$pm['title']} ({$pm['account_number']})", 'payment_methods', $methodId);
            flash('success', "Deleted payment method: {$pm['title']}");
        }
        redirect('payment-methods.php');
    }
}

$methods = get_payment_methods($pdo, false);
$editId = (int) ($_GET['edit'] ?? 0);
$editMethod = $editId > 0 ? get_payment_method_by_id($pdo, $editId) : null;
$codEnabled = setting('cod_enabled', '0') === '1';

$pendingVerifyCount = (int) $pdo->query("SELECT COUNT(*) FROM orders WHERE payment_type = 'pay_first' AND payment_status IN ('awaiting_proof','under_verification') AND order_status NOT IN ('cancelled','rto')")->fetchColumn();

$pageTitle = 'Payment Configuration — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Security &amp; Payouts</div>
        <h1 class="h3 fw-bold mb-0">Payment <span class="text-trunk-gradient">Configuration</span></h1>
        <p class="small text-muted mb-0">Manage COD availability, digital wallets, bank transfer details &amp; QR codes synced live to Website and Android App. Every change requires password confirmation &amp; is audit logged.</p>
      </div>
      <div class="d-flex gap-2">
        <a href="orders.php?queue=needs_verify" class="btn btn-trunk btn-sm">
          <i class="bi bi-shield-check me-1"></i>Verification Queue
          <span class="badge bg-white text-success ms-1"><?= $pendingVerifyCount ?></span>
        </a>
        <a href="audit-logs.php" class="btn btn-trunk-outline btn-sm">Audit Logs &rarr;</a>
      </div>
    </div>

    <!-- COD Master Switch -->
    <form method="post" action="payment-methods.php" class="bg-white border rounded-4 p-4 shadow-sm mb-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="toggle_cod">
      <div class="row g-3 align-items-end">
        <div class="col-md-5">
          <div class="form-check form-switch p-3 rounded-3 border" style="background:var(--trunk-mint-bg);">
            <input class="form-check-input ms-0 me-2" type="checkbox" name="cod_enabled" value="1" id="pmCodSwitch" <?= $codEnabled ? 'checked' : '' ?>>
            <label class="form-check-label fw-bold" for="pmCodSwitch">Cash on Delivery (COD) Enabled</label>
            <div class="small text-muted">When OFF, customers only see Prepayment (Wallets &amp; Bank Transfer).</div>
          </div>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Confirm Admin Password *</label>
          <input type="password" name="confirm_password" placeholder="Enter current admin password" class="form-control rounded-3" required autocomplete="current-password">
        </div>
        <div class="col-md-3">
          <button type="submit" class="btn btn-trunk w-100">Update COD Setting</button>
        </div>
      </div>
    </form>

    <div class="row g-4">
      <!-- Add / Edit Wallet or Bank Account -->
      <div class="col-lg-5">
        <form method="post" action="payment-methods.php" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 shadow-sm d-grid gap-3">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="save_method">
          <input type="hidden" name="method_id" value="<?= (int) ($editMethod['method_id'] ?? 0) ?>">

          <div class="d-flex justify-content-between align-items-center">
            <h2 class="h5 fw-bold mb-0"><?= $editMethod ? 'Edit Payment Method' : 'Add Wallet / Bank Account' ?></h2>
            <?php if ($editMethod): ?>
              <a href="payment-methods.php" class="small text-muted">Cancel Edit</a>
            <?php endif; ?>
          </div>

          <div class="row g-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Category *</label>
              <?php $curType = (string) ($editMethod['type'] ?? 'wallet'); ?>
              <select name="type" id="pmTypeSelect" class="form-select form-select-sm rounded-3">
                <option value="wallet" <?= $curType === 'wallet' ? 'selected' : '' ?>>Digital Wallet</option>
                <option value="bank" <?= $curType === 'bank' ? 'selected' : '' ?>>Bank Transfer</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Provider Type *</label>
              <?php $curCode = (string) ($editMethod['code'] ?? 'esewa'); ?>
              <select name="code" class="form-select form-select-sm rounded-3">
                <option value="esewa" <?= $curCode === 'esewa' ? 'selected' : '' ?>>eSewa</option>
                <option value="khalti" <?= $curCode === 'khalti' ? 'selected' : '' ?>>Khalti</option>
                <option value="bank_qr" <?= $curCode === 'bank_qr' ? 'selected' : '' ?>>Fonepay / Wallet QR</option>
                <option value="bank_transfer" <?= $curCode === 'bank_transfer' ? 'selected' : '' ?>>Bank Account / Transfer</option>
              </select>
            </div>
          </div>

          <div>
            <label class="form-label small fw-semibold">Display Title * <span class="text-muted fw-normal">(e.g. eSewa, Khalti, NIC Asia Bank)</span></label>
            <input type="text" name="title" value="<?= e((string) ($editMethod['title'] ?? '')) ?>" required class="form-control form-control-sm rounded-3">
          </div>

          <div class="row g-2">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Account Holder Name *</label>
              <input type="text" name="account_name" value="<?= e((string) ($editMethod['account_name'] ?? 'TRUNK Store')) ?>" required class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Wallet ID / Account No. *</label>
              <input type="text" name="account_number" value="<?= e((string) ($editMethod['account_number'] ?? '')) ?>" required class="form-control form-control-sm rounded-3">
            </div>
          </div>

          <div id="pmBranchWrap" class="<?= $curType === 'bank' ? '' : 'd-none' ?>">
            <label class="form-label small fw-semibold">Bank Branch Name</label>
            <input type="text" name="branch_name" value="<?= e((string) ($editMethod['branch_name'] ?? '')) ?>" placeholder="e.g. New Baneshwor Branch, Kathmandu" class="form-control form-control-sm rounded-3">
          </div>

          <div>
            <label class="form-label small fw-semibold">Upload QR Code Image (JPG, PNG, WebP)</label>
            <input type="file" name="qr_image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm rounded-3">
            <?php if (!empty($editMethod['qr_image_path'])): ?>
              <div class="d-flex align-items-center gap-3 mt-2 p-2 border rounded-3 bg-light">
                <img src="../<?= e((string) $editMethod['qr_image_path']) ?>" alt="QR" style="width:56px;height:56px;object-fit:contain;">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="remove_qr" value="1" id="pmRemoveQr">
                  <label class="form-check-label small text-danger" for="pmRemoveQr">Remove existing QR</label>
                </div>
              </div>
            <?php endif; ?>
          </div>

          <div>
            <label class="form-label small fw-semibold">Instructions for Customer</label>
            <textarea name="instructions" rows="2" placeholder="Pay exact order total and put Order # in remarks..." class="form-control form-control-sm rounded-3"><?= e((string) ($editMethod['instructions'] ?? '')) ?></textarea>
          </div>

          <div class="row g-2 align-items-center">
            <div class="col-4">
              <label class="form-label small fw-semibold">Sort Order</label>
              <input type="number" name="sort_order" value="<?= (int) ($editMethod['sort_order'] ?? 0) ?>" class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-8 pt-3">
              <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" name="is_active" value="1" id="pmActiveSwitch" <?= !isset($editMethod) || (int) $editMethod['is_active'] === 1 ? 'checked' : '' ?>>
                <label class="form-check-label small fw-semibold" for="pmActiveSwitch">Active on Website &amp; App</label>
              </div>
            </div>
          </div>

          <div class="p-3 rounded-3 border bg-warning bg-opacity-10">
            <label class="form-label small fw-bold mb-1"><i class="bi bi-shield-lock me-1"></i>Admin Password Re-entry Required *</label>
            <input type="password" name="confirm_password" placeholder="Enter your current admin password" required class="form-control form-control-sm rounded-3 bg-white" autocomplete="current-password">
          </div>

          <button type="submit" class="btn btn-trunk btn-sm rounded-pill py-2">
            <?= $editMethod ? 'Update Payment Method' : 'Save Payment Method' ?>
          </button>
        </form>
      </div>

      <!-- Configured Methods List -->
      <div class="col-lg-7">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3">Configured Wallets &amp; Bank Accounts (<?= count($methods) ?>)</h2>
          <?php if (!$methods): ?>
            <p class="small text-muted mb-0">No prepayment wallets or bank accounts configured yet.</p>
          <?php else: ?>
            <div class="d-grid gap-3">
              <?php foreach ($methods as $m): ?>
                <div class="border rounded-4 p-3 d-flex flex-wrap justify-content-between align-items-start gap-3 <?= (int) $m['is_active'] === 1 ? '' : 'bg-light opacity-75' ?>">
                  <div class="d-flex gap-3 align-items-start">
                    <?php if (!empty($m['qr_image_path'])): ?>
                      <a href="../<?= e((string) $m['qr_image_path']) ?>" target="_blank" rel="noopener">
                        <img src="../<?= e((string) $m['qr_image_path']) ?>" alt="QR" class="rounded-3 border bg-white p-1" style="width:72px;height:72px;object-fit:contain;">
                      </a>
                    <?php else: ?>
                      <div class="rounded-3 border bg-light d-grid text-muted small" style="width:72px;height:72px;place-items:center;">No QR</div>
                    <?php endif; ?>
                    <div>
                      <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                        <span class="badge <?= $m['type'] === 'bank' ? 'bg-primary' : 'bg-success' ?> text-uppercase"><?= e($m['type']) ?></span>
                        <strong class="fs-6"><?= e($m['title']) ?></strong>
                        <span class="badge <?= (int) $m['is_active'] === 1 ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-secondary' ?>">
                          <?= (int) $m['is_active'] === 1 ? 'Active' : 'Disabled' ?>
                        </span>
                      </div>
                      <div class="small">
                        <strong>Account Name:</strong> <?= e($m['account_name']) ?><br>
                        <strong>ID / Number:</strong> <code><?= e($m['account_number']) ?></code>
                        <?php if (!empty($m['branch_name'])): ?>
                          &middot; <strong>Branch:</strong> <?= e($m['branch_name']) ?>
                        <?php endif; ?>
                      </div>
                      <?php if (!empty($m['instructions'])): ?>
                        <div class="small text-muted mt-1"><?= e($m['instructions']) ?></div>
                      <?php endif; ?>
                    </div>
                  </div>
                  <div class="d-flex flex-wrap gap-1">
                    <a href="payment-methods.php?edit=<?= (int) $m['method_id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-2 rounded-pill">Edit</a>
                    <button type="button"
                            class="btn btn-outline-secondary btn-sm py-0 px-2 rounded-pill"
                            onclick="openPmConfirmModal('toggle_method', <?= (int) $m['method_id'] ?>, <?= e(json_encode(((int) $m['is_active'] === 1 ? 'Disable ' : 'Enable ') . $m['title'])) ?>)">
                      <?= (int) $m['is_active'] === 1 ? 'Disable' : 'Enable' ?>
                    </button>
                    <button type="button"
                            class="btn btn-outline-danger btn-sm py-0 px-2 rounded-pill"
                            onclick="openPmConfirmModal('delete_method', <?= (int) $m['method_id'] ?>, <?= e(json_encode('Delete ' . $m['title'])) ?>)">
                      Delete
                    </button>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Password Re-entry Confirmation Modal for Toggle / Delete -->
<div class="modal fade" id="pmConfirmModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="post" action="payment-methods.php" class="modal-content rounded-4 border-0 shadow">
      <?= csrf_field() ?>
      <input type="hidden" name="action" id="pmModalAction">
      <input type="hidden" name="method_id" id="pmModalMethodId">
      <div class="modal-header">
        <h5 class="modal-title fw-bold" id="pmModalTitle">Confirm Payment Change</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted mb-3">Re-enter your Admin password to authorize this change (recorded in audit logs).</p>
        <input type="password" name="confirm_password" placeholder="Current Admin Password" class="form-control rounded-3" required autocomplete="current-password">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light btn-sm rounded-pill" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-trunk btn-sm rounded-pill px-3">Confirm</button>
      </div>
    </form>
  </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
  const typeSel = document.getElementById('pmTypeSelect');
  const branchWrap = document.getElementById('pmBranchWrap');
  const syncBranch = () => {
    if (!typeSel || !branchWrap) return;
    branchWrap.classList.toggle('d-none', typeSel.value !== 'bank');
  };
  typeSel?.addEventListener('change', syncBranch);
  syncBranch();
});

function openPmConfirmModal(action, methodId, title) {
  document.getElementById('pmModalAction').value = action;
  document.getElementById('pmModalMethodId').value = String(methodId);
  document.getElementById('pmModalTitle').textContent = title;
  new bootstrap.Modal(document.getElementById('pmConfirmModal')).show();
}
</script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
