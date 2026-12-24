<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];
$preVendorId = (int) ($_GET['vendor_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $vid = (int) ($_POST['vendor_id'] ?? 0);
    $amount = round((float) ($_POST['amount_npr'] ?? 0), 2);
    $medium = (string) ($_POST['medium'] ?? 'online_transfer');
    $allowedMediums = ['cheque', 'online_transfer', 'connect_ips', 'esewa', 'khalti', 'bank_deposit', 'cash'];
    if (!in_array($medium, $allowedMediums, true)) {
        $medium = 'online_transfer';
    }
    $refNo = trim((string) ($_POST['reference_no'] ?? ''));
    $bankName = trim((string) ($_POST['bank_name'] ?? ''));
    $chequeDate = trim((string) ($_POST['cheque_date'] ?? ''));
    $txnDate = trim((string) ($_POST['transaction_date'] ?? ''));
    $proofType = trim((string) ($_POST['proof_type'] ?? 'bank_screenshot'));
    $notes = trim((string) ($_POST['notes'] ?? ''));
    $periodFrom = trim((string) ($_POST['period_from'] ?? ''));
    $periodTo = trim((string) ($_POST['period_to'] ?? ''));

    $proofPath = !empty($_FILES['proof']['name']) ? safe_upload_proof($_FILES['proof'], 'settlements') : null;
    if ($proofPath === null) {
        flash('error', 'Mandatory proof upload (JPG, PNG, WebP, or PDF max 5MB) is required.');
        redirect('settlement-new.php?vendor_id=' . $vid);
    }

    if ($vid <= 0 || $amount <= 0) {
        flash('error', 'Select a seller and enter a valid settlement amount.');
        redirect('settlement-new.php');
    }

    $pdo->beginTransaction();
    try {
        $vStmt = $pdo->prepare('SELECT vendor_id, business_name, pending_balance FROM vendors WHERE vendor_id = ? AND status = "approved" FOR UPDATE');
        $vStmt->execute([$vid]);
        $vendor = $vStmt->fetch();

        if (!$vendor) {
            throw new RuntimeException('Approved seller not found.');
        }
        if ($amount > (float) $vendor['pending_balance'] + 0.01) {
            throw new RuntimeException('Settlement amount exceeds seller pending balance (' . money($vendor['pending_balance']) . ').');
        }

        $yr = date('Y');
        $maxStmt = $pdo->prepare("SELECT MAX(settlement_no) FROM settlements WHERE settlement_no LIKE ?");
        $maxStmt->execute(["STL-{$yr}-%"]);
        $lastNo = (string) $maxStmt->fetchColumn();
        $nextSeq = $lastNo !== '' ? ((int) substr($lastNo, -4)) + 1 : 1;
        $stlNo = sprintf('STL-%s-%04d', $yr, $nextSeq);

        $pdo->prepare(
            'INSERT INTO settlements
             (settlement_no, vendor_id, amount_npr, medium, status, reference_no, bank_name, cheque_date, transaction_date, proof_path, proof_type, notes, period_from, period_to, created_by)
             VALUES (?, ?, ?, ?, "processing", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $stlNo,
            $vid,
            $amount,
            $medium,
            $refNo !== '' ? $refNo : null,
            $bankName !== '' ? $bankName : null,
            $chequeDate !== '' ? $chequeDate : null,
            $txnDate !== '' ? $txnDate : null,
            $proofPath,
            $proofType,
            $notes !== '' ? $notes : null,
            $periodFrom !== '' ? $periodFrom : null,
            $periodTo !== '' ? $periodTo : null,
            $adminId,
        ]);
        $stlId = (int) $pdo->lastInsertId();

        $pdo->prepare('UPDATE vendors SET pending_balance = pending_balance - ? WHERE vendor_id = ?')
            ->execute([$amount, $vid]);

        // Mark eligible order_items as settled up to amount
        $oiStmt = $pdo->prepare(
            'SELECT order_item_id, seller_earning_npr FROM order_items
             WHERE vendor_id = ? AND earnings_credited = 1 AND is_settled = 0
             ORDER BY order_item_id ASC'
        );
        $oiStmt->execute([$vid]);
        $rem = $amount;
        $markOi = $pdo->prepare('UPDATE order_items SET is_settled = 1, settlement_id = ? WHERE order_item_id = ?');
        foreach ($oiStmt->fetchAll() as $oi) {
            if ($rem <= 0.01) {
                break;
            }
            $markOi->execute([$stlId, (int) $oi['order_item_id']]);
            $rem -= (float) $oi['seller_earning_npr'];
        }

        log_audit('admin', $adminId, 'settlement_created', "Created {$stlNo} for {$vendor['business_name']} (" . money($amount) . " via {$medium})");
        $pdo->commit();
        flash('success', "Settlement {$stlNo} created! Waiting for seller confirmation.");
        redirect('settlement-view.php?id=' . $stlId);
    } catch (Throwable $e) {
        $pdo->rollBack();
        flash('error', $e->getMessage());
        redirect('settlement-new.php?vendor_id=' . $vid);
    }
}

$sellers = $pdo->query('SELECT vendor_id, business_name, pending_balance FROM vendors WHERE status = "approved" ORDER BY business_name ASC')->fetchAll();
$pageTitle = 'New Manual Settlement — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4" style="max-width:920px;">
    <p class="small mb-2"><a href="settlements.php" class="text-decoration-none">&larr; Back to Settlements</a></p>
    <h1 class="h3 fw-bold mb-4">Create Manual <span class="text-trunk-gradient">Settlement</span></h1>

    <form method="post" action="settlement-new.php" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 shadow-sm">
      <?= csrf_field() ?>
      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Select Approved Seller *</label>
          <select name="vendor_id" id="sellerSelect" class="form-select rounded-3" required>
            <option value="">-- Choose Seller --</option>
            <?php foreach ($sellers as $sl): ?>
              <option value="<?= (int) $sl['vendor_id'] ?>" <?= $preVendorId === (int) $sl['vendor_id'] ? 'selected' : '' ?>>
                <?= e($sl['business_name']) ?> (Pending: <?= money($sl['pending_balance']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="col-md-6">
          <div class="rounded-3 p-3 border h-100" style="background:var(--trunk-mint-bg);">
            <div class="small text-muted">Available Pending Balance</div>
            <div class="fs-4 fw-bold" id="pendingBalanceDisplay" style="color:var(--trunk-blue);">NPR 0.00</div>
            <div class="small text-muted" id="sellerBankDisplay">Select a seller to load payout details</div>
          </div>
        </div>

        <div class="col-md-4">
          <label class="form-label small fw-semibold">Settlement Amount (NPR) *</label>
          <input type="number" step="0.01" min="1" name="amount_npr" id="amountInput" class="form-control rounded-3" required>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Period From</label>
          <input type="date" name="period_from" class="form-control rounded-3">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Period To</label>
          <input type="date" name="period_to" class="form-control rounded-3">
        </div>

        <div class="col-md-4">
          <label class="form-label small fw-semibold">Payment Medium *</label>
          <select name="medium" id="mediumSelect" class="form-select rounded-3" required>
            <option value="online_transfer">Online Bank Transfer</option>
            <option value="cheque">Cheque</option>
            <option value="connect_ips">ConnectIPS</option>
            <option value="esewa">eSewa</option>
            <option value="khalti">Khalti</option>
            <option value="bank_deposit">Bank Deposit Slip</option>
            <option value="cash">Cash Receipt</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold" id="refLabel">Transaction / Reference No. *</label>
          <input type="text" name="reference_no" class="form-control rounded-3" required>
        </div>
        <div class="col-md-4" id="bankFieldWrap">
          <label class="form-label small fw-semibold">Bank Name</label>
          <input type="text" name="bank_name" class="form-control rounded-3">
        </div>
        <div class="col-md-4 d-none" id="chequeDateWrap">
          <label class="form-label small fw-semibold">Cheque Date</label>
          <input type="date" name="cheque_date" class="form-control rounded-3">
        </div>
        <div class="col-md-4" id="txnDateWrap">
          <label class="form-label small fw-semibold">Transaction Date</label>
          <input type="date" name="transaction_date" value="<?= date('Y-m-d') ?>" class="form-control rounded-3">
        </div>
        <div class="col-md-4">
          <label class="form-label small fw-semibold">Proof Type</label>
          <select name="proof_type" class="form-select rounded-3">
            <option value="bank_screenshot">Bank / Wallet Screenshot</option>
            <option value="cheque_photo">Cheque Photo</option>
            <option value="slip">Bank Deposit Slip</option>
            <option value="receipt">Cash / Payment Receipt</option>
          </select>
        </div>

        <div class="col-12">
          <label class="form-label small fw-semibold">Upload Proof (JPG, PNG, WebP, or PDF — Mandatory) *</label>
          <input type="file" name="proof" id="proofInput" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3" required>
          <img id="proofPreview" class="mt-2 rounded-3 border d-none" style="max-height:180px;">
        </div>

        <div class="col-12">
          <label class="form-label small fw-semibold">Notes</label>
          <textarea name="notes" rows="2" class="form-control rounded-3" placeholder="Optional settlement remarks..."></textarea>
        </div>
      </div>

      <button type="submit" class="btn btn-trunk mt-4 px-4">Create Settlement &amp; Upload Proof</button>
    </form>
  </div>
</section>

<script>
(() => {
  const sellerSel = document.getElementById('sellerSelect');
  const balEl = document.getElementById('pendingBalanceDisplay');
  const bankEl = document.getElementById('sellerBankDisplay');
  const amtEl = document.getElementById('amountInput');
  let maxBal = 0;

  const loadBal = () => {
    const vid = sellerSel.value;
    if (!vid) { balEl.textContent = 'NPR 0.00'; bankEl.textContent = 'Select a seller'; return; }
    fetch('ajax/seller-balance.php?vendor_id=' + encodeURIComponent(vid))
      .then(r => r.json())
      .then(res => {
        if (!res.ok) return;
        maxBal = parseFloat(res.data.pending_balance || 0);
        balEl.textContent = 'NPR ' + maxBal.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        amtEl.max = maxBal;
        bankEl.textContent = `Bank: ${res.data.bank_name || '-'} (${res.data.bank_account_no || '-'}) · eSewa: ${res.data.esewa_id || '-'}`;
      });
  };
  sellerSel.addEventListener('change', loadBal);
  if (sellerSel.value) loadBal();

  const medSel = document.getElementById('mediumSelect');
  const chequeWrap = document.getElementById('chequeDateWrap');
  const bankWrap = document.getElementById('bankFieldWrap');
  const refLabel = document.getElementById('refLabel');
  medSel.addEventListener('change', () => {
    const m = medSel.value;
    chequeWrap.classList.toggle('d-none', m !== 'cheque');
    bankWrap.classList.toggle('d-none', ['esewa', 'khalti', 'cash'].includes(m));
    refLabel.textContent = m === 'cheque' ? 'Cheque Number *' : (m === 'cash' ? 'Receipt Number *' : 'Transaction / Ref ID *');
  });

  document.getElementById('proofInput').addEventListener('change', e => {
    const f = e.target.files?.[0];
    const prev = document.getElementById('proofPreview');
    if (f && f.type.startsWith('image/')) {
      prev.src = URL.createObjectURL(f);
      prev.classList.remove('d-none');
    } else {
      prev.classList.add('d-none');
    }
  });
})();
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
