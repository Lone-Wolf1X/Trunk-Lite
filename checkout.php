<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/product_helpers.php';
require_once __DIR__ . '/includes/delivery_helpers.php';
require_once __DIR__ . '/includes/payment_methods_helper.php';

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
$freeThreshold = global_free_delivery_threshold();
$defaultDeliveryFee = default_delivery_fee();
$activeMethods = get_payment_methods(db(), true);
$wallets = array_values(array_filter($activeMethods, static fn(array $m): bool => ($m['type'] ?? '') === 'wallet'));
$banks = array_values(array_filter($activeMethods, static fn(array $m): bool => ($m['type'] ?? '') === 'bank'));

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
    $cartPids = array_map(static fn (array $l): int => (int) $l['product']['product_id'], $lines);
    $deliveryQuote = calculate_delivery_quote(db(), $subtotal, $province, $district, $municipality, $cartPids);
    if (!$deliveryQuote['deliverable']) {
        $errors[] = (string) $deliveryQuote['reason'];
    }
    $deliveryFee = (float) $deliveryQuote['fee'];
    $total = $subtotal + $deliveryFee;

    // Manual Pay First voucher / ref handling right on checkout
    $methodId = (int) ($_POST['method_id'] ?? 0);
    $selectedPm = $methodId > 0 ? get_payment_method_by_id(db(), $methodId) : null;
    $payMethod = payment_method_enum($selectedPm, (string) ($_POST['pay_method'] ?? 'bank_qr'));
    $payMethodLabel = $selectedPm ? (string) $selectedPm['title'] : strtoupper(str_replace('_', ' ', $payMethod));
    $txnRef = trim((string) ($_POST['transaction_ref'] ?? ''));
    $hasUpload = !empty($_FILES['proof_image']['name']);
    $proofPath = $hasUpload ? safe_upload_image($_FILES['proof_image'], 'proofs') : null;

    if ($hasUpload && $proofPath === null) {
        $errors[] = 'Invalid voucher file. Please upload a JPG, PNG, or WebP screenshot (max 5MB).';
    }
    if ($paymentType === 'pay_first') {
        if ($txnRef !== '' && $proofPath === null) {
            $errors[] = 'Please upload your payment screenshot along with your Transaction ID (or leave both blank to pay on the next step).';
        } elseif ($txnRef === '' && $proofPath !== null) {
            $errors[] = 'Please enter your Transaction ID along with your payment screenshot (or leave both blank to pay on the next step).';
        }
    }

    if ($paymentType === 'pay_first' && $txnRef !== '') {
        $dupStmt = db()->prepare('SELECT payment_id FROM payments WHERE txn_ref = ? LIMIT 1');
        $dupStmt->execute([$txnRef]);
        if ($dupStmt->fetchColumn()) {
            $errors[] = "Duplicate transaction ID '{$txnRef}' detected! It has already been used on another order.";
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
            try {
                $pdo->prepare(
                    'INSERT INTO payments (order_id, method_id, method, method_label, amount_npr, txn_ref, proof_path)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $orderId,
                    $selectedPm ? (int) $selectedPm['method_id'] : null,
                    $payMethod,
                    $payMethodLabel,
                    $total,
                    $txnRef !== '' ? $txnRef : null,
                    $proofPath,
                ]);
            } catch (Throwable $colErr) {
                $pdo->prepare(
                    'INSERT INTO payments (order_id, method, amount_npr, txn_ref, proof_path)
                     VALUES (?, ?, ?, ?, ?)'
                )->execute([$orderId, $payMethod, $total, $txnRef !== '' ? $txnRef : null, $proofPath]);
            }
            notify_panel(
                'admin',
                null,
                'payment_proof',
                'Payment Proof Uploaded',
                "Order {$orderNumber} ({$payMethodLabel}) awaiting verification · Ref: {$txnRef}",
                '/admin/orders.php?queue=needs_verify'
            );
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
                  <option value="<?= (int) $sa['address_id'] ?>"
                          data-province="<?= e($sa['province']) ?>"
                          data-district="<?= e($sa['district']) ?>"
                          data-municipality="<?= e($sa['municipality']) ?>"
                          <?= (int) $sa['is_default'] === 1 ? 'selected' : '' ?>>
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
            <div class="col-md-6 d-flex align-items-end">
              <div class="w-100 rounded-3 border px-3 py-2 small bg-light">
                <i class="bi bi-truck me-1 text-success"></i>
                Free delivery on orders <strong>NPR <?= number_format($freeThreshold, 0) ?>+</strong> in eligible areas.
              </div>
            </div>

            <div class="col-12">
              <div id="locationError" class="alert alert-danger small py-2 rounded-3 d-none mb-0"></div>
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
          <h2 class="h5 fw-bold mb-3">2. Payment Method &amp; Voucher</h2>

          <?php if ($codAllowed): ?>
            <div class="d-flex flex-wrap gap-3 mb-3 p-3 border rounded-3 bg-light">
              <label class="form-check-label small fw-semibold d-flex align-items-center gap-2">
                <input type="radio" name="payment_type" value="pay_first" class="form-check-input payTypeRadio" checked> Pay First (Wallet / Bank QR)
              </label>
              <label class="form-check-label small fw-semibold d-flex align-items-center gap-2">
                <input type="radio" name="payment_type" value="cod" class="form-check-input payTypeRadio"> Cash on Delivery (COD)
              </label>
            </div>
          <?php else: ?>
            <input type="hidden" name="payment_type" value="pay_first">
            <div class="small text-muted mb-3">
              <i class="bi bi-info-circle me-1"></i>Prepayment is required for this order (COD is disabled).
            </div>
          <?php endif; ?>

          <div id="payFirstFields">
            <div class="rounded-4 p-3 p-md-4 mb-3 border" style="background:var(--trunk-mint-bg);border-color:#c6e6d2 !important;">
              <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);">Active Wallets &amp; Bank Accounts</div>
                <?php if ($wallets && $banks): ?>
                  <ul class="nav nav-pills gap-1" role="tablist">
                    <li class="nav-item" role="presentation">
                      <button class="nav-link active btn-sm py-1 px-2 rounded-pill small" data-bs-toggle="pill" data-bs-target="#co-wallets" type="button">Wallets</button>
                    </li>
                    <li class="nav-item" role="presentation">
                      <button class="nav-link btn-sm py-1 px-2 rounded-pill small" data-bs-toggle="pill" data-bs-target="#co-banks" type="button">Banks</button>
                    </li>
                  </ul>
                <?php endif; ?>
              </div>

              <?php if (!$activeMethods): ?>
                <div class="small text-muted">Place your order and pay on the next step or contact support on WhatsApp.</div>
              <?php else: ?>
                <div class="tab-content">
                  <?php
                    $renderCoCards = static function (array $list): void {
                        echo '<div class="row g-2">';
                        foreach ($list as $pm) {
                            $qr = trim((string) ($pm['qr_image_path'] ?? ''));
                            $isBank = ($pm['type'] ?? '') === 'bank';
                            echo '<div class="col-md-6">';
                            echo '<div class="bg-white rounded-3 p-2 px-3 border h-100">';
                            echo '<div class="d-flex justify-content-between align-items-center mb-1">';
                            echo '<span class="small fw-bold" style="color:var(--trunk-blue);">' . e((string) $pm['title']) . '</span>';
                            echo '<button type="button" class="btn btn-sm btn-link text-decoration-none py-0 px-1 copy-acc-btn" data-copy="' . e((string) $pm['account_number']) . '"><i class="bi bi-copy me-1"></i>Copy</button>';
                            echo '</div>';
                            echo '<div class="small fw-semibold text-dark">' . e((string) $pm['account_name']) . '</div>';
                            if ($isBank && !empty($pm['branch_name'])) {
                                echo '<div class="small text-muted">Branch: ' . e((string) $pm['branch_name']) . '</div>';
                            }
                            echo '<code class="small fw-bold text-success d-block mb-1">' . e((string) $pm['account_number']) . '</code>';
                            if ($qr !== '') {
                                echo '<div class="mt-2 d-flex align-items-center gap-2">';
                                echo '<img src="' . e($qr) . '" alt="QR" class="border rounded-2" style="width:64px;height:64px;object-fit:contain;">';
                                echo '<a href="' . e($qr) . '" download="' . e((string) $pm['code']) . '-qr.png" class="btn btn-sm btn-outline-success rounded-pill py-0 px-2">Save QR</a>';
                                echo '</div>';
                            }
                            echo '</div></div>';
                        }
                        echo '</div>';
                    };
                  ?>
                  <?php if ($wallets): ?>
                    <div class="tab-pane fade show active" id="co-wallets"><?php $renderCoCards($wallets); ?></div>
                  <?php endif; ?>
                  <?php if ($banks): ?>
                    <div class="tab-pane fade <?= !$wallets ? 'show active' : '' ?>" id="co-banks"><?php $renderCoCards($banks); ?></div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
              <div class="small text-muted mt-2">Pay the exact total, then upload your screenshot &amp; transaction ID now — or leave blank to pay on the next page.</div>
            </div>

            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label small fw-semibold">Paid Via Account</label>
                <select name="method_id" class="form-select rounded-3">
                  <?php if ($activeMethods): ?>
                    <?php foreach ($activeMethods as $pm): ?>
                      <option value="<?= (int) $pm['method_id'] ?>"><?= e((string) $pm['title']) ?> (<?= e((string) $pm['account_number']) ?>)</option>
                    <?php endforeach; ?>
                  <?php else: ?>
                    <option value="0">Bank / Wallet QR</option>
                  <?php endif; ?>
                </select>
              </div>
              <div class="col-md-6">
                <label class="form-label small fw-semibold">Transaction Ref / Remarks</label>
                <input type="text" name="transaction_ref" maxlength="120" placeholder="e.g. TXN123456" class="form-control rounded-3">
              </div>
              <div class="col-12">
                <label class="form-label small fw-semibold">Upload Payment Voucher / Screenshot (JPG, PNG, WebP)</label>
                <input type="file" name="proof_image" accept="image/jpeg,image/png,image/webp" class="form-control rounded-3">
                <div class="form-text">Order stays <strong>Payment Pending Verification</strong> until Admin approves against our bank/wallet statement.</div>
              </div>
            </div>
          </div>

          <div id="deliveryQuoteBanner" class="alert alert-light border small rounded-3 py-2 mt-3 mb-0">
            <i class="bi bi-geo-alt me-1 text-success"></i>
            <span id="deliveryQuoteText">Select your delivery location to calculate exact delivery availability &amp; fee.</span>
          </div>

          <button type="submit" id="checkoutSubmitBtn" class="btn btn-trunk w-100 mt-3 py-2 snow-cap">
            Place Order &amp; Submit Voucher <i class="bi bi-check2-circle ms-1"></i>
          </button>
        </form>
      </div>

      <?php
        $initFee = $subtotal >= $freeThreshold ? 0.0 : $defaultDeliveryFee;
      ?>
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
            <span class="text-muted">Delivery Charge</span>
            <span id="estDelivery"><?= $initFee <= 0 ? 'Free' : money($initFee) ?></span>
          </div>
          <div class="d-flex justify-content-between fw-bold fs-5 pt-2 border-top" style="color:var(--trunk-blue);">
            <span>Total Payable</span>
            <span id="estTotal"><?= money($subtotal + $initFee) ?></span>
          </div>
          <div class="small text-muted mt-2" id="freeDeliveryHint">
            <?php if ($subtotal >= $freeThreshold): ?>
              <span class="text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Order qualifies for NPR <?= number_format($freeThreshold, 0) ?>+ free delivery in eligible areas.</span>
            <?php else: ?>
              Add <strong><?= money($freeThreshold - $subtotal) ?></strong> more for NPR <?= number_format($freeThreshold, 0) ?>+ free delivery in eligible areas.
            <?php endif; ?>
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
  const savedSel = document.getElementById('savedAddressSelect');
  const newBox = document.getElementById('newAddressFields');
  const provEl = document.getElementById('province');
  const distEl = document.getElementById('district');
  const munEl = document.getElementById('municipality');
  const quoteBanner = document.getElementById('deliveryQuoteBanner');
  const quoteText = document.getElementById('deliveryQuoteText');
  const submitBtn = document.getElementById('checkoutSubmitBtn');

  const refreshDeliveryQuote = async () => {
    const usingSaved = savedSel && savedSel.value !== '0';
    let prov = '', dist = '', mun = '';
    if (usingSaved) {
      const opt = savedSel.options[savedSel.selectedIndex];
      prov = opt?.dataset?.province || '';
      dist = opt?.dataset?.district || '';
      mun = opt?.dataset?.municipality || '';
    } else {
      prov = provEl?.value || '';
      dist = distEl?.value || '';
      mun = munEl?.value || '';
    }

    try {
      const url = 'api/delivery-quote.php?subtotal=' + encodeURIComponent(sub)
        + '&province=' + encodeURIComponent(prov)
        + '&district=' + encodeURIComponent(dist)
        + '&municipality=' + encodeURIComponent(mun);
      const r = await fetch(url);
      const q = await r.json();
      if (!q || !q.ok) return;

      document.getElementById('estDelivery').textContent = q.deliverable ? q.fee_formatted : 'Unavailable';
      document.getElementById('estTotal').textContent = q.deliverable ? q.total_formatted : 'Unavailable';

      if (quoteBanner && quoteText) {
        if (!q.deliverable) {
          quoteBanner.className = 'alert alert-danger small rounded-3 py-2 mt-3 mb-0';
          quoteText.textContent = q.reason;
          if (submitBtn) submitBtn.disabled = true;
        } else {
          quoteBanner.className = q.is_free
            ? 'alert alert-success small rounded-3 py-2 mt-3 mb-0'
            : 'alert alert-light border small rounded-3 py-2 mt-3 mb-0';
          quoteText.textContent = q.reason + (q.location_selected ? (' — Delivery: ' + q.fee_formatted) : '');
          if (submitBtn) submitBtn.disabled = false;
        }
      }
    } catch (_) {}
  };

  [provEl, distEl, munEl].forEach(el => el?.addEventListener('change', refreshDeliveryQuote));

  const syncSaved = () => {
    if (!savedSel || !newBox) return;
    const usingSaved = savedSel.value !== '0';
    newBox.style.display = usingSaved ? 'none' : '';
    newBox.querySelectorAll('[name]').forEach(el => {
      if (el.id === 'shipNameInput' || el.id === 'shipPhoneInput' || el.id === 'province' || el.id === 'district' || el.id === 'municipality' || el.id === 'ward_no' || el.id === 'locationBriefInput') {
        el.required = !usingSaved;
      }
    });
    refreshDeliveryQuote();
  };
  savedSel?.addEventListener('change', syncSaved);
  syncSaved();
  if (!savedSel) refreshDeliveryQuote();

  // Copy account number & Pay First / COD toggle
  document.querySelectorAll('.copy-acc-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const val = btn.getAttribute('data-copy') || '';
      if (!val || !navigator.clipboard?.writeText) return;
      navigator.clipboard.writeText(val).then(() => {
        const prev = btn.innerHTML;
        btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied';
        setTimeout(() => { btn.innerHTML = prev; }, 1600);
      });
    });
  });

  const payFields = document.getElementById('payFirstFields');
  const syncPayType = () => {
    const chosen = document.querySelector('.payTypeRadio:checked');
    if (!payFields || !chosen) return;
    payFields.style.display = chosen.value === 'cod' ? 'none' : '';
  };
  document.querySelectorAll('.payTypeRadio').forEach(r => r.addEventListener('change', syncPayType));
  syncPayType();

  // Auto-draft non-sensitive checkout fields in sessionStorage so refresh doesn't lose typing
  const draftKey = 'trunk_checkout_draft';
  const form = document.querySelector('form[action="checkout.php"]');
  const draftFields = ['ship_name', 'ship_phone', 'email', 'location_brief', 'gift_message', 'transaction_ref', 'method_id'];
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
