<?php
declare(strict_types=1);
require_once __DIR__ . '/config/helpers.php';

$pdo = db();
$guestId = current_guest_id();

// Allow unlocking profile via Guest ID + Phone
if (isset($_GET['guest_id'], $_GET['phone'])) {
    $cid = parse_guest_code((string) $_GET['guest_id']);
    $ph = preg_replace('/\s+/', '', trim((string) $_GET['phone']));
    if ($cid !== null && $ph !== '') {
        $st = $pdo->prepare('SELECT customer_id FROM customers WHERE customer_id = ? AND phone = ? AND deleted_at IS NULL LIMIT 1');
        $st->execute([$cid, $ph]);
        if ($st->fetchColumn()) {
            set_guest_identity($cid);
            $guestId = $cid;
        } else {
            flash('error', 'No profile found for that Guest ID and Phone.');
        }
    }
}

$customer = null;
if ($guestId !== null) {
    $cStmt = $pdo->prepare('SELECT * FROM customers WHERE customer_id = ? AND deleted_at IS NULL LIMIT 1');
    $cStmt->execute([$guestId]);
    $customer = $cStmt->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $customer) {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add_address') {
        $label = trim((string) ($_POST['label'] ?? 'Home'));
        $recName = trim((string) ($_POST['recipient_name'] ?? ''));
        $phone = preg_replace('/\s+/', '', trim((string) ($_POST['phone'] ?? '')));
        $province = trim((string) ($_POST['province'] ?? ''));
        $district = trim((string) ($_POST['district'] ?? ''));
        $municipality = trim((string) ($_POST['municipality'] ?? ''));
        $wardNo = (int) ($_POST['ward_no'] ?? 0);
        $brief = trim((string) ($_POST['location_brief'] ?? ''));
        $isDef = isset($_POST['is_default']) ? 1 : 0;

        if ($recName === '' || $phone === '' || $province === '' || $district === '' || $municipality === '' || $wardNo <= 0 || $brief === '') {
            flash('error', 'All address fields (Province, District, Municipality, Ward, and Delivery Brief) are required.');
            redirect('profile.php');
        }

        if ($isDef === 1) {
            $pdo->prepare('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?')->execute([$guestId]);
        }

        $pdo->prepare(
            'INSERT INTO customer_addresses
             (customer_id, label, recipient_name, phone, province, district, municipality, ward_no, location_brief, is_default)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$guestId, $label !== '' ? $label : 'Home', $recName, $phone, $province, $district, $municipality, $wardNo, $brief, $isDef]);

        flash('success', 'Address saved to your Address Book!');
        redirect('profile.php');
    }

    if ($action === 'delete_address') {
        $addrId = (int) ($_POST['address_id'] ?? 0);
        $pdo->prepare('DELETE FROM customer_addresses WHERE address_id = ? AND customer_id = ?')
            ->execute([$addrId, $guestId]);
        flash('success', 'Address removed.');
        redirect('profile.php');
    }
}

$addresses = [];
$ordersCount = 0;
if ($customer) {
    $aStmt = $pdo->prepare('SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, address_id DESC');
    $aStmt->execute([$guestId]);
    $addresses = $aStmt->fetchAll();

    $oStmt = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE customer_id = ?');
    $oStmt->execute([$guestId]);
    $ordersCount = (int) $oStmt->fetchColumn();
}

$pageTitle = 'Customer Profile & Address Book — TRUNK';
require __DIR__ . '/includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:960px;">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Guest Profile</div>
      <h1 class="h2 fw-bold mb-1">Profile &amp; <span class="text-trunk-gradient">Address Book</span></h1>
    </div>

    <?php if (!$customer): ?>
      <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm" style="max-width:520px;">
        <h2 class="h5 fw-bold mb-2">Open Your Guest Profile</h2>
        <p class="small text-muted mb-3">Enter your Unique Guest ID (assigned when you place an order) and phone number to manage saved delivery addresses.</p>
        <form method="get" action="profile.php" class="d-grid gap-3">
          <input type="text" name="guest_id" placeholder="Guest ID (e.g. TRK-C00001)" class="form-control rounded-3" required>
          <input type="tel" name="phone" placeholder="Phone Number (98XXXXXXXX)" class="form-control rounded-3" required>
          <button type="submit" class="btn btn-trunk">Load My Profile</button>
        </form>
      </div>
    <?php else: ?>
      <div class="rounded-4 p-3 p-md-4 mb-4 border d-flex flex-wrap justify-content-between align-items-center gap-3" style="background:var(--trunk-mint-bg);border-color:#bde5d8 !important;">
        <div>
          <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);">Unique Guest ID: <?= e(guest_code((int) $customer['customer_id'])) ?></div>
          <div class="fs-4 fw-bold brand-font" style="color:var(--trunk-blue);"><?= e($customer['full_name']) ?></div>
          <div class="small text-muted"><?= e($customer['phone'] ?? '') ?><?= !empty($customer['email']) ? ' &middot; ' . e($customer['email']) : '' ?></div>
        </div>
        <div class="d-flex gap-2">
          <a href="track.php" class="btn btn-trunk btn-sm"><i class="bi bi-clock-history me-1"></i>My Orders (<?= $ordersCount ?>)</a>
          <a href="shop.php" class="btn btn-trunk-outline btn-sm">Shop</a>
        </div>
      </div>

      <div class="row g-4">
        <div class="col-lg-5">
          <form method="post" action="profile.php" class="bg-white border rounded-4 p-4 shadow-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="add_address">
            <h2 class="h5 fw-bold mb-3">Add New Address</h2>
            <div class="row g-2">
              <div class="col-4">
                <label class="form-label small fw-semibold">Label</label>
                <select name="label" class="form-select form-select-sm rounded-3">
                  <option value="Home">Home</option>
                  <option value="Office">Office</option>
                  <option value="Gift">Gift</option>
                </select>
              </div>
              <div class="col-8">
                <label class="form-label small fw-semibold">Recipient Name *</label>
                <input type="text" name="recipient_name" value="<?= e($customer['full_name']) ?>" class="form-control form-control-sm rounded-3" required>
              </div>
              <div class="col-12">
                <label class="form-label small fw-semibold">Phone *</label>
                <input type="tel" name="phone" value="<?= e($customer['phone'] ?? '') ?>" class="form-control form-control-sm rounded-3" required>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold">Province *</label>
                <select name="province" id="province" class="form-select form-select-sm rounded-3" required></select>
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold">District *</label>
                <select name="district" id="district" class="form-select form-select-sm rounded-3" required></select>
              </div>
              <div class="col-8">
                <label class="form-label small fw-semibold">Municipality / VDC *</label>
                <select name="municipality" id="municipality" class="form-select form-select-sm rounded-3" required></select>
              </div>
              <div class="col-4">
                <label class="form-label small fw-semibold">Ward *</label>
                <select name="ward_no" id="ward_no" class="form-select form-select-sm rounded-3" required></select>
              </div>
              <div class="col-12">
                <label class="form-label small fw-semibold">Delivery Location Brief / Landmark *</label>
                <textarea name="location_brief" rows="2" placeholder="Tole, nearby chowk, house color, or delivery instructions..." class="form-control form-control-sm rounded-3" required></textarea>
              </div>
              <div class="col-12 mt-2">
                <div class="form-check">
                  <input class="form-check-input" type="checkbox" name="is_default" value="1" id="addrDefault" checked>
                  <label class="form-check-label small" for="addrDefault">Set as default delivery address</label>
                </div>
              </div>
            </div>
            <button type="submit" class="btn btn-trunk w-100 mt-3">Save Address</button>
          </form>
        </div>

        <div class="col-lg-7">
          <div class="bg-white border rounded-4 p-4 shadow-sm">
            <h2 class="h5 fw-bold mb-3">Saved Addresses (<?= count($addresses) ?>)</h2>
            <?php if (!$addresses): ?>
              <p class="small text-muted mb-0">No saved addresses yet. Add your home, office, or gift delivery addresses on the left.</p>
            <?php else: ?>
              <div class="d-grid gap-3">
                <?php foreach ($addresses as $addr): ?>
                  <div class="border rounded-3 p-3 d-flex justify-content-between align-items-start gap-2">
                    <div>
                      <div class="d-flex align-items-center gap-2 mb-1">
                        <span class="badge rounded-pill" style="background:var(--trunk-mint-bg);color:var(--trunk-blue);"><?= e($addr['label']) ?></span>
                        <strong><?= e($addr['recipient_name']) ?></strong>
                        <span class="small text-muted">&middot; <?= e($addr['phone']) ?></span>
                        <?php if ((int) $addr['is_default'] === 1): ?>
                          <span class="badge bg-success rounded-pill">Default</span>
                        <?php endif; ?>
                      </div>
                      <div class="small text-dark">
                        <?= e($addr['municipality']) ?> - Ward <?= (int) $addr['ward_no'] ?>, <?= e($addr['district']) ?>, <?= e($addr['province']) ?>
                      </div>
                      <div class="small text-muted mt-1"><i class="bi bi-geo-alt me-1"></i><?= e($addr['location_brief']) ?></div>
                    </div>
                    <form method="post" action="profile.php" class="m-0">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="delete_address">
                      <input type="hidden" name="address_id" value="<?= (int) $addr['address_id'] ?>">
                      <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2 rounded-pill">Delete</button>
                    </form>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</section>

<script src="assets/js/locations.js"></script>
<script>document.addEventListener('DOMContentLoaded', () => window.initNepalAddressPicker(''));</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
