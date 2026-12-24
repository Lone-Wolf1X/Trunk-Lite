<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/product_helpers.php';

$cart = cart_items();
if (!$cart) {
    flash('error', 'Your bag is empty. Add an item before checkout.');
    redirect('shop.php');
}

$ids = array_map('intval', array_keys($cart));
$in = implode(',', array_fill(0, count($ids), '?'));
$stmt = db()->prepare(
    "SELECT p.*, c.commission_pct FROM products p
     JOIN categories c ON p.category_id = c.category_id
     WHERE p.product_id IN ($in) AND p.is_active = 1 AND p.approval_status = 'approved' AND c.is_active = 1"
);
$stmt->execute($ids);
$dbProducts = [];
foreach ($stmt->fetchAll() as $row) {
    $dbProducts[(int) $row['product_id']] = $row;
}

$lines = [];
$subtotal = 0.0;
$anyPayFirstOnly = false;

foreach ($cart as $pid => $qty) {
    $pid = (int) $pid;
    $qty = max(1, (int) $qty);
    if (!isset($dbProducts[$pid])) {
        continue;
    }
    $p = $dbProducts[$pid];
    attach_campaign_deal($p);
    $unitPrice = effective_price($p, $qty);
    $p['_unit_price'] = $unitPrice;
    $lineTotal = $unitPrice * $qty;
    $subtotal += $lineTotal;
    if ($p['payment_mode'] === 'pay_first') {
        $anyPayFirstOnly = true;
    }
    $lines[] = ['product' => $p, 'qty' => $qty, 'line_total' => $lineTotal];
}

if (!$lines) {
    $_SESSION['cart'] = [];
    flash('error', 'Items in your bag are no longer available.');
    redirect('shop.php');
}

$codEnabledGlobal = setting('cod_enabled', '0') === '1';
$codAllowed = $codEnabledGlobal && !$anyPayFirstOnly;
$valleyFee = (float) setting('delivery_fee_valley', '120');
$esewaNo = setting('esewa_number', '9800000001');
$khaltiNo = setting('khalti_number', '9800000002');

// Load existing Guest ID & saved addresses
$existingGuest = null;
$savedAddresses = [];
$guestId = current_guest_id();
if ($guestId !== null) {
    $gStmt = db()->prepare('SELECT * FROM customers WHERE customer_id = ? AND deleted_at IS NULL LIMIT 1');
    $gStmt->execute([$guestId]);
    $existingGuest = $gStmt->fetch() ?: null;

    if ($existingGuest) {
        $aStmt = db()->prepare('SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, address_id DESC');
        $aStmt->execute([$guestId]);
        $savedAddresses = $aStmt->fetchAll();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $selectedAddrId = (int) ($_POST['saved_address_id'] ?? 0);
    $shipName = trim((string) ($_POST['ship_name'] ?? ''));
    $shipPhone = preg_replace('/\s+/', '', trim((string) ($_POST['ship_phone'] ?? '')));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $province = trim((string) ($_POST['province'] ?? ''));
    $district = trim((string) ($_POST['district'] ?? ''));
    $municipality = trim((string) ($_POST['municipality'] ?? ''));
    $wardNo = (int) ($_POST['ward_no'] ?? 0);
    $locationBrief = trim((string) ($_POST['location_brief'] ?? ''));
    $giftMessage = trim((string) ($_POST['gift_message'] ?? ''));
    $saveAddress = isset($_POST['save_address']);
    $zone = ($_POST['delivery_zone'] ?? 'valley') === 'outside' ? 'outside' : 'valley';
    $requestedPay = ($_POST['payment_type'] ?? 'pay_first') === 'cod' ? 'cod' : 'pay_first';

    // If user picked a saved address from Address Book, populate from DB
    if ($selectedAddrId > 0 && $guestId !== null) {
        $saStmt = db()->prepare('SELECT * FROM customer_addresses WHERE address_id = ? AND customer_id = ? LIMIT 1');
        $saStmt->execute([$selectedAddrId, $guestId]);
        $sa = $saStmt->fetch();
        if ($sa) {
            $shipName = $sa['recipient_name'];
            $shipPhone = $sa['phone'];
            $province = $sa['province'];
            $district = $sa['district'];
            $municipality = $sa['municipality'];
            $wardNo = (int) $sa['ward_no'];
            $locationBrief = $sa['location_brief'];
        }
    }

    $errors = [];
    if ($shipName === '' || $shipPhone === '' || $province === '' || $district === '' || $municipality === '' || $wardNo <= 0 || $locationBrief === '') {
        $errors[] = 'Name, phone, province, district, municipality, ward number, and delivery location brief are required.';
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address (or leave it blank).';
    }

    // Stock check (including hamper component items)
    $hCheckStmt = db()->prepare(
        'SELECT hi.quantity, p.name, p.stock_qty
         FROM hamper_items hi
         JOIN products p ON hi.item_id = p.product_id
         WHERE hi.hamper_id = ?'
    );
    foreach ($lines as $line) {
        $p = $line['product'];
        if ($p['product_type'] === 'hamper') {
            $hCheckStmt->execute([(int) $p['product_id']]);
            $comps = $hCheckStmt->fetchAll();
            if ($comps) {
                foreach ($comps as $comp) {
                    $need = max(1, (int) $comp['quantity']) * $line['qty'];
                    if ((int) $comp['stock_qty'] < $need) {
                        $errors[] = "Not enough stock for {$p['name']} (component {$comp['name']} low).";
                    }
                }
                continue;
            }
        }
        if ((int) $p['stock_qty'] < $line['qty']) {
            $errors[] = "Only {$p['stock_qty']} left in stock for {$p['name']}.";
        }
    }

    $paymentType = ($requestedPay === 'cod' && $codAllowed) ? 'cod' : 'pay_first';
    $deliveryFee = $zone === 'outside' ? 250.0 : ($subtotal >= 2000 ? 0.0 : $valleyFee);
    $total = $subtotal + $deliveryFee;

    // Manual Pay First voucher / ref handling right on checkout
    $payMethod = (string) ($_POST['pay_method'] ?? 'bank_qr');
    if (!in_array($payMethod, ['bank_qr', 'esewa', 'khalti', 'bank_transfer'], true)) {
        $payMethod = 'bank_qr';
    }
    $txnRef = trim((string) ($_POST['transaction_ref'] ?? ''));
    $hasUpload = !empty($_FILES['proof_image']['name']);
    $proofPath = $hasUpload ? safe_upload_image($_FILES['proof_image'], 'proofs') : null;

    if ($hasUpload && $proofPath === null) {
        $errors[] = 'Invalid voucher file. Please upload a JPG, PNG, or WebP screenshot (max 5MB).';
    }

    if ($paymentType === 'pay_first' && $txnRef !== '') {
        $dupStmt = db()->prepare('SELECT payment_id FROM payments WHERE txn_ref = ? LIMIT 1');
        $dupStmt->execute([$txnRef]);
        if ($dupStmt->fetchColumn()) {
            $errors[] = "Transaction reference '{$txnRef}' has already been used. Please enter a unique reference.";
        }
    }

    if ($errors) {
        foreach ($errors as $err) {
            flash('error', $err);
        }
        redirect('checkout.php');
    }

    $shipCity = $district;
    $shipAddress = "{$municipality} - Ward {$wardNo}, {$province}";

    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Assign or reuse Unique Guest ID (customers.customer_id)
        $customerId = null;
        $cStmt = $pdo->prepare('SELECT customer_id FROM customers WHERE phone = ? AND deleted_at IS NULL LIMIT 1');
        $cStmt->execute([$shipPhone]);
        $foundId = $cStmt->fetchColumn();
        if ($foundId) {
            $customerId = (int) $foundId;
        } elseif ($email !== '') {
            $eStmt = $pdo->prepare('SELECT customer_id FROM customers WHERE email = ? AND deleted_at IS NULL LIMIT 1');
            $eStmt->execute([$email]);
            $foundEmailId = $eStmt->fetchColumn();
            if ($foundEmailId) {
                $customerId = (int) $foundEmailId;
            }
        }

        if ($customerId === null) {
            $insC = $pdo->prepare('INSERT INTO customers (full_name, email, phone) VALUES (?, ?, ?)');
            $insC->execute([$shipName, $email !== '' ? $email : null, $shipPhone]);
            $customerId = (int) $pdo->lastInsertId();
        }

        // Save to Address Book if requested & not already picked from saved addresses
        if ($saveAddress && $selectedAddrId === 0) {
            $pdo->prepare(
                'INSERT INTO customer_addresses
                 (customer_id, label, recipient_name, phone, province, district, municipality, ward_no, location_brief, is_default)
                 VALUES (?, "Home", ?, ?, ?, ?, ?, ?, ?, 1)'
            )->execute([$customerId, $shipName, $shipPhone, $province, $district, $municipality, $wardNo, $locationBrief]);
        }

        $orderNumber = 'TRK-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $hasProof = ($txnRef !== '' || $proofPath !== null);
        $paymentStatus = $paymentType === 'cod'
            ? 'cod_pending'
            : ($hasProof ? 'under_verification' : 'awaiting_proof');

        $insO = $pdo->prepare(
            'INSERT INTO orders
             (order_number, customer_id, order_source, ship_name, ship_phone, ship_city, ship_address, landmark, gift_message,
              subtotal_npr, discount_npr, delivery_fee_npr, total_npr, payment_type, payment_status, order_status)
             VALUES (?, ?, "web", ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?, ?, "pending")'
        );
        $insO->execute([
            $orderNumber,
            $customerId,
            $shipName,
            $shipPhone,
            $shipCity,
            $shipAddress,
            $locationBrief,
            $giftMessage !== '' ? $giftMessage : null,
            $subtotal,
            $deliveryFee,
            $total,
            $paymentType,
            $paymentStatus,
        ]);
        $orderId = (int) $pdo->lastInsertId();

        $insItem = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, vendor_id, product_name, quantity, unit_price_npr, line_total_npr, commission_npr, seller_earning_npr)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($lines as $line) {
            $p = $line['product'];
            $vid = !empty($p['vendor_id']) ? (int) $p['vendor_id'] : null;
            $commPct = (float) ($p['commission_pct'] ?? 10.0);
            $comm = $vid !== null ? round($line['line_total'] * ($commPct / 100), 2) : 0.0;
            $earn = $vid !== null ? round($line['line_total'] - $comm, 2) : 0.0;
            $insItem->execute([
                $orderId,
                (int) $p['product_id'],
                $vid,
                $p['name'],
                $line['qty'],
                (float) ($p['_unit_price'] ?? $p['price_npr']),
                $line['line_total'],
                $comm,
                $earn,
            ]);
        }

        deduct_order_stock($pdo, $lines);

        if ($paymentType === 'pay_first' && $hasProof) {
            $pdo->prepare(
                'INSERT INTO payments (order_id, method, amount_npr, txn_ref, proof_path)
                 VALUES (?, ?, ?, ?, ?)'
            )->execute([$orderId, $payMethod, $total, $txnRef !== '' ? $txnRef : null, $proofPath]);
        }

        $logNote = 'Order placed (' . guest_code($customerId) . ')' . ($hasProof ? ' with payment voucher' : '');
        $pdo->prepare('INSERT INTO order_logs (order_id, note) VALUES (?, ?)')
            ->execute([$orderId, $logNote]);

        $oRowStmt = $pdo->prepare('SELECT order_id, order_number, created_at FROM orders WHERE order_id = ? LIMIT 1');
        $oRowStmt->execute([$orderId]);
        $createdOrder = $oRowStmt->fetch();

        $pdo->commit();

        $assignedGuestCode = set_guest_identity($customerId);
        $_SESSION['cart'] = [];

        if ($paymentType === 'pay_first' && !$hasProof) {
            $payToken = payment_token($createdOrder);
            flash('success', "Order {$orderNumber} placed! Guest ID: {$assignedGuestCode}. Please upload your payment voucher below.");
            redirect('payment.php?order_no=' . urlencode($orderNumber) . '&token=' . urlencode($payToken));
        }

        // If guest provided an email and hasn't set an account password yet, prompt Email OTP verification
        if (empty($_SESSION['customer_id']) && $email !== '') {
            $pwChk = $pdo->prepare('SELECT password_hash FROM customers WHERE customer_id = ? LIMIT 1');
            $pwChk->execute([$customerId]);
            if (!$pwChk->fetchColumn()) {
                $_SESSION['pending_customer'] = [
                    'customer_id' => $customerId,
                    'name' => $shipName,
                    'email' => $email,
                    'phone' => $shipPhone,
                    'order_id' => $orderId,
                    'order_number' => $orderNumber,
                ];
                unset($_SESSION['otp_sent'], $_SESSION['otp_verified']);
                flash('success', "Order {$orderNumber} placed! Verify your email to create an account and track all orders.");
                redirect('customer-verify.php');
            }
        }

        flash('success', "Order {$orderNumber} placed! Payment is Pending Verification & Order Confirmation is Awaiting. Guest ID: {$assignedGuestCode}");
        redirect('track.php?guest_id=' . urlencode($assignedGuestCode) . '&phone=' . urlencode($shipPhone));
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('TRUNK checkout error: ' . $e->getMessage());
        flash('error', 'Could not place order. Please check your details and try again.');
        redirect('checkout.php');
    }
}

$pageTitle = 'Guest Checkout — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Guest Checkout</div>
      <h1 class="h2 fw-bold mb-1">Delivery &amp; <span class="text-trunk-gradient">Manual Payment</span></h1>
      <?php if ($existingGuest): ?>
        <p class="small text-muted mb-0">
          Unique Guest ID: <span class="badge rounded-pill" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);"><?= e(guest_code((int) $existingGuest['customer_id'])) ?></span>
          &middot; <a href="profile.php" class="text-decoration-none fw-semibold">Manage Address Book</a>
        </p>
      <?php else: ?>
        <p class="small text-muted mb-0">No login required — you'll get a Unique Guest ID to track your order and save addresses.</p>
      <?php endif; ?>
    </div>

    <div class="row g-4">
      <div class="col-lg-7">
        <form method="post" action="checkout.php" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>

          <h2 class="h5 fw-bold mb-3">1. Delivery Address</h2>

          <?php if ($savedAddresses): ?>
            <div class="mb-3 p-3 rounded-3 border" style="background:var(--trunk-mint-bg);">
              <label class="form-label small fw-bold mb-2"><i class="bi bi-bookmark-check me-1"></i>Use Saved Address Book</label>
              <select name="saved_address_id" id="savedAddressSelect" class="form-select form-select-sm rounded-3">
                <option value="0">-- Enter a new address below --</option>
                <?php foreach ($savedAddresses as $sa): ?>
                  <option value="<?= (int) $sa['address_id'] ?>" <?= (int) $sa['is_default'] === 1 ? 'selected' : '' ?>>
                    [<?= e($sa['label']) ?>] <?= e($sa['recipient_name']) ?> — <?= e($sa['municipality']) ?>-<?= (int) $sa['ward_no'] ?>, <?= e($sa['district']) ?> (<?= e($sa['location_brief']) ?>)
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          <?php else: ?>
            <input type="hidden" name="saved_address_id" value="0">
          <?php endif; ?>

          <div id="newAddressFields" class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Customer Name *</label>
              <input type="text" name="ship_name" id="shipNameInput" value="<?= e($existingGuest['full_name'] ?? '') ?>" class="form-control rounded-3" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Phone Number *</label>
              <input type="tel" name="ship_phone" id="shipPhoneInput" value="<?= e($existingGuest['phone'] ?? '') ?>" placeholder="98XXXXXXXX" class="form-control rounded-3" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Email (optional)</label>
              <input type="email" name="email" value="<?= e($existingGuest['email'] ?? '') ?>" placeholder="you@example.com" class="form-control rounded-3">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Delivery Zone *</label>
              <select name="delivery_zone" id="deliveryZone" class="form-select rounded-3">
                <option value="valley">Kathmandu Valley (Pathao — <?= $subtotal >= 2000 ? 'Free' : money($valleyFee) ?>)</option>
                <option value="outside">Outside Valley (NCM — NPR 250.00)</option>
              </select>
            </div>

            <div class="col-md-6">
              <label class="form-label small fw-semibold">Province *</label>
              <select name="province" id="province" class="form-select rounded-3" required></select>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">District *</label>
              <select name="district" id="district" class="form-select rounded-3" required></select>
            </div>
            <div class="col-md-8">
              <label class="form-label small fw-semibold">Municipality / VDC *</label>
              <select name="municipality" id="municipality" class="form-select rounded-3" required></select>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Ward No. *</label>
              <select name="ward_no" id="ward_no" class="form-select rounded-3" required></select>
            </div>

            <div class="col-12">
              <label class="form-label small fw-semibold">Delivery Location Brief (Tole / Landmark / Directions) *</label>
              <textarea name="location_brief" id="locationBriefInput" rows="2" placeholder="e.g. Imadol, near Ganesh Mandir, 2nd house on left..." class="form-control rounded-3" required></textarea>
            </div>
            <div class="col-12">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="save_address" value="1" id="saveAddrCheck" checked>
                <label class="form-check-label small" for="saveAddrCheck">Save this address to my Guest Address Book</label>
              </div>
            </div>
          </div>

          <div class="mt-3">
            <label class="form-label small fw-semibold">Gift Note (optional)</label>
            <input type="text" name="gift_message" maxlength="255" placeholder="Short message to include on the gift card..." class="form-control rounded-3">
          </div>

          <hr class="my-4">
          <h2 class="h5 fw-bold mb-3">2. Scan QR / eSewa / Khalti &amp; Upload Voucher</h2>

          <div class="rounded-4 p-3 p-md-4 mb-3 border" style="background:var(--trunk-mint-bg);border-color:#c6e6d2 !important;">
            <div class="row g-3 align-items-center">
              <div class="col-sm-5 text-center">
                <div class="bg-white p-2 rounded-3 border d-inline-block">
                  <!-- Crisp Random Demo Store QR SVG -->
                  <svg width="130" height="130" viewBox="0 0 29 29" xmlns="http://www.w3.org/2000/svg" shape-rendering="crispEdges" aria-label="TRUNK Payment QR">
                    <rect width="29" height="29" fill="#ffffff"/>
                    <path fill="#1F2D26" d="M1,1h7v7h-7z M2,2v5h5v-5z M3,3h3v3h-3z M21,1h7v7h-7z M22,2v5h5v-5z M23,3h3v3h-3z M1,21h7v7h-7z M2,22v5h5v-5z M3,23h3v3h-3z"/>
                    <path fill="#2E8B57" d="M10,2h2v2h-2z M14,1h3v2h-3z M11,5h4v2h-4z M17,4h2v3h-2z M10,9h2v3h-2z M14,8h3v3h-3z M19,10h2v2h-2z M23,10h4v2h-4z M2,10h3v2h-3z M7,12h2v4h-2z M11,13h4v3h-4z M17,14h2v3h-2z M21,14h3v2h-3z M26,13h2v4h-2z M3,15h3v3h-3z M9,18h3v2h-3z M14,18h2v4h-2z M18,19h4v2h-4z M24,18h3v3h-3z M10,22h2v5h-2z M14,24h3v3h-3z M19,23h3v2h-3z M24,23h4v4h-4z M20,27h3v1h-3z"/>
                  </svg>
                </div>
                <div class="small fw-bold mt-1" style="color:var(--trunk-blue);">Scan Fonepay / Bank QR</div>
              </div>
              <div class="col-sm-7">
                <div class="small fw-bold text-uppercase mb-2" style="color:var(--trunk-emerald);">Manual Wallet Numbers</div>
                <div class="bg-white rounded-3 p-2 px-3 border mb-2 d-flex justify-content-between align-items-center">
                  <span class="small fw-bold text-success">eSewa</span>
                  <code class="fs-6 fw-bold text-dark"><?= e($esewaNo) ?></code>
                </div>
                <div class="bg-white rounded-3 p-2 px-3 border mb-2 d-flex justify-content-between align-items-center">
                  <span class="small fw-bold" style="color:#5c2d91;">Khalti</span>
                  <code class="fs-6 fw-bold text-dark"><?= e($khaltiNo) ?></code>
                </div>
                <div class="small text-muted">Pay the total shown on the right, then upload your voucher/screenshot below.</div>
              </div>
            </div>
          </div>

          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Paid Via</label>
              <select name="pay_method" class="form-select rounded-3">
                <option value="bank_qr">Fonepay / Bank QR</option>
                <option value="esewa">eSewa</option>
                <option value="khalti">Khalti</option>
                <option value="bank_transfer">Bank Transfer</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Transaction Ref / Remarks</label>
              <input type="text" name="transaction_ref" placeholder="e.g. TXN123456" class="form-control rounded-3">
            </div>
            <div class="col-12">
              <label class="form-label small fw-semibold">Upload Payment Voucher / Screenshot (JPG, PNG, WebP)</label>
              <input type="file" name="proof_image" accept="image/jpeg,image/png,image/webp" class="form-control rounded-3">
              <div class="form-text">Order will be placed as <strong>Payment Pending &amp; Awaiting Confirmation</strong> until verified.</div>
            </div>
          </div>

          <?php if ($codAllowed): ?>
            <div class="mt-3 p-2 px-3 border rounded-3">
              <label class="form-check-label small fw-semibold d-flex align-items-center gap-2">
                <input type="radio" name="payment_type" value="pay_first" class="form-check-input" checked> Pay First (QR / eSewa / Khalti)
                <input type="radio" name="payment_type" value="cod" class="form-check-input ms-3"> Cash on Delivery (COD)
              </label>
            </div>
          <?php else: ?>
            <input type="hidden" name="payment_type" value="pay_first">
          <?php endif; ?>

          <button type="submit" class="btn btn-trunk w-100 mt-4 py-2 snow-cap">
            Place Order &amp; Submit Voucher <i class="bi bi-check2-circle ms-1"></i>
          </button>
        </form>
      </div>

      <div class="col-lg-5">
        <div class="bg-white border rounded-4 p-4 shadow-sm sticky-top" style="top:84px;">
          <h2 class="h5 fw-bold mb-3">Order Summary</h2>
          <div class="d-grid gap-2 mb-3">
            <?php foreach ($lines as $line): ?>
              <div class="d-flex justify-content-between small">
                <span><?= e($line['product']['name']) ?> &times; <?= (int) $line['qty'] ?></span>
                <span class="fw-semibold"><?= money($line['line_total']) ?></span>
              </div>
            <?php endforeach; ?>
          </div>
          <hr>
          <div class="d-flex justify-content-between small mb-2">
            <span class="text-muted">Subtotal</span>
            <span class="fw-semibold"><?= money($subtotal) ?></span>
          </div>
          <div class="d-flex justify-content-between small mb-2">
            <span class="text-muted">Estimated Delivery</span>
            <span id="estDelivery"><?= $subtotal >= 2000 ? 'Free' : money($valleyFee) ?></span>
          </div>
          <div class="d-flex justify-content-between fw-bold fs-5 pt-2 border-top" style="color:var(--trunk-blue);">
            <span>Total Payable</span>
            <span id="estTotal"><?= money($subtotal + ($subtotal >= 2000 ? 0 : $valleyFee)) ?></span>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<script src="assets/js/locations.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  window.initNepalAddressPicker('');

  const sub = <?= json_encode($subtotal) ?>;
  const valleyFee = <?= json_encode($subtotal >= 2000 ? 0.0 : $valleyFee) ?>;
  const sel = document.getElementById('deliveryZone');
  const fmt = n => 'NPR ' + Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  sel?.addEventListener('change', () => {
    const fee = sel.value === 'outside' ? 250 : valleyFee;
    document.getElementById('estDelivery').textContent = fee === 0 ? 'Free' : fmt(fee);
    document.getElementById('estTotal').textContent = fmt(sub + fee);
  });

  // Toggle required on new address inputs when a saved address is selected
  const savedSel = document.getElementById('savedAddressSelect');
  const newBox = document.getElementById('newAddressFields');
  const syncSaved = () => {
    if (!savedSel || !newBox) return;
    const usingSaved = savedSel.value !== '0';
    newBox.style.display = usingSaved ? 'none' : '';
    newBox.querySelectorAll('[name]').forEach(el => {
      if (el.id === 'shipNameInput' || el.id === 'shipPhoneInput' || el.id === 'province' || el.id === 'district' || el.id === 'municipality' || el.id === 'ward_no' || el.id === 'locationBriefInput') {
        el.required = !usingSaved;
      }
    });
  };
  savedSel?.addEventListener('change', syncSaved);
  syncSaved();

  // Auto-draft non-sensitive checkout fields in sessionStorage so refresh doesn't lose typing
  const draftKey = 'trunk_checkout_draft';
  const form = document.querySelector('form[action="checkout.php"]');
  const draftFields = ['ship_name', 'ship_phone', 'email', 'location_brief', 'gift_message', 'transaction_ref', 'delivery_zone', 'pay_method'];
  try {
    const saved = JSON.parse(sessionStorage.getItem(draftKey) || '{}');
    draftFields.forEach(name => {
      const el = form?.querySelector(`[name="${name}"]`);
      if (el && saved[name] && !el.value) el.value = saved[name];
    });
    form?.addEventListener('input', () => {
      const data = {};
      draftFields.forEach(name => {
        const el = form.querySelector(`[name="${name}"]`);
        if (el) data[name] = el.value;
      });
      sessionStorage.setItem(draftKey, JSON.stringify(data));
    });
    form?.addEventListener('submit', () => sessionStorage.removeItem(draftKey));
  } catch (_) {}
});
</script>

<?php require __DIR__ . '/includes/footer.php'; ?>
