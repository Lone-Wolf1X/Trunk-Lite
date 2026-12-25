<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/campaign_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/image_helper.php';
require_once dirname(__DIR__, 3) . '/includes/order_flow_helper.php';

class AdminController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    private function adminId(): int
    {
        require_api_auth('admin');
        return (int)get_current_user_id();
    }

    private function audit(int $adminId, string $action, string $details): void
    {
        $this->pdo->prepare(
            "INSERT INTO audit_logs (actor_type, actor_id, action, details) VALUES ('admin', ?, ?, ?)"
        )->execute([$adminId, $action, $details]);
    }

    public function dashboard(): void
    {
        $this->adminId();

        $rev = (float)$this->pdo->query("SELECT COALESCE(SUM(total_npr), 0) FROM orders WHERE order_status = 'delivered'")->fetchColumn();
        $comm = (float)$this->pdo->query("SELECT COALESCE(SUM(commission_npr), 0) FROM order_items")->fetchColumn();
        $totSellers = (int)$this->pdo->query("SELECT COUNT(*) FROM vendors")->fetchColumn();
        $pendSellers = (int)$this->pdo->query("SELECT COUNT(*) FROM vendors WHERE status = 'pending'")->fetchColumn();
        $totProds = (int)$this->pdo->query("SELECT COUNT(*) FROM products WHERE is_active = 1")->fetchColumn();
        $pendProds = (int)$this->pdo->query("SELECT COUNT(*) FROM products WHERE approval_status = 'pending'")->fetchColumn();
        $dispSet = (int)$this->pdo->query("SELECT COUNT(*) FROM settlements WHERE status = 'disputed'")->fetchColumn();
        $pendRev = (int)$this->pdo->query("SELECT COUNT(*) FROM product_reviews WHERE status = 'pending'")->fetchColumn();
        $actCamp = (int)$this->pdo->query("SELECT COUNT(*) FROM season_campaigns WHERE is_active = 1 AND start_at <= NOW() AND end_at >= NOW()")->fetchColumn();

        $rev30 = $this->pdo->query(
            "SELECT DATE(created_at) AS date, SUM(total_npr) AS total
             FROM orders WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND order_status != 'cancelled'
             GROUP BY DATE(created_at) ORDER BY date ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $ordStatus = $this->pdo->query(
            "SELECT order_status AS status, COUNT(*) AS count FROM orders GROUP BY order_status"
        )->fetchAll(PDO::FETCH_ASSOC);

        $setMed = $this->pdo->query(
            "SELECT medium, COUNT(*) AS count, SUM(amount_npr) AS total FROM settlements GROUP BY medium"
        )->fetchAll(PDO::FETCH_ASSOC);

        $recentSet = $this->pdo->query(
            "SELECT s.settlement_id, s.settlement_no, s.amount_npr, s.medium, s.status, s.created_at, v.business_name
             FROM settlements s JOIN vendors v ON v.vendor_id = s.vendor_id
             ORDER BY s.created_at DESC LIMIT 10"
        )->fetchAll(PDO::FETCH_ASSOC);

        $recentPend = $this->pdo->query(
            "SELECT p.product_id, p.name, p.price_npr, p.created_at, v.business_name
             FROM products p LEFT JOIN vendors v ON v.vendor_id = p.vendor_id
             WHERE p.approval_status = 'pending' ORDER BY p.created_at DESC LIMIT 5"
        )->fetchAll(PDO::FETCH_ASSOC);

        json_success('Admin dashboard fetched.', [
            'kpis' => [
                'total_revenue_npr'    => $rev,
                'total_commission_npr' => $comm,
                'total_sellers'        => $totSellers,
                'pending_sellers'      => $pendSellers,
                'total_products'       => $totProds,
                'pending_products'     => $pendProds,
                'disputed_settlements' => $dispSet,
                'pending_reviews'      => $pendRev,
                'active_campaigns'     => $actCamp,
            ],
            'charts' => [
                'revenue_last_30_days'  => $rev30,
                'orders_by_status'      => $ordStatus,
                'settlements_by_medium' => $setMed,
            ],
            'recent_activity' => [
                'settlements'      => $recentSet,
                'pending_products' => $recentPend,
            ],
        ]);
    }

    public function sellers(): void
    {
        $this->adminId();
        $status = trim((string)($_GET['status'] ?? ''));
        $kyc = trim((string)($_GET['kyc_status'] ?? ''));
        $q = trim((string)($_GET['q'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = ['1=1'];
        $params = [];
        if ($status !== '') {
            $where[] = 'v.status = :st';
            $params[':st'] = $status;
        }
        if ($kyc !== '') {
            $where[] = 'v.kyc_status = :kyc';
            $params[':kyc'] = $kyc;
        }
        if ($q !== '') {
            $where[] = '(v.business_name LIKE :q OR v.owner_name LIKE :q OR v.phone LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        $whereSql = implode(' AND ', $where);

        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM vendors v WHERE $whereSql");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT v.*, vu.email FROM vendors v LEFT JOIN vendor_users vu ON vu.vendor_id = v.vendor_id
             WHERE $whereSql ORDER BY v.created_at DESC LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        json_success('Sellers fetched.', [
            'sellers'    => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'pagination' => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function showSeller(int $vendorId): void
    {
        $this->adminId();
        $stmt = $this->pdo->prepare(
            'SELECT v.*, vu.email FROM vendors v LEFT JOIN vendor_users vu ON vu.vendor_id = v.vendor_id WHERE v.vendor_id = ? LIMIT 1'
        );
        $stmt->execute([$vendorId]);
        $vendor = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$vendor) {
            json_error('Seller not found.', 404);
        }

        $kyc = $this->pdo->prepare('SELECT * FROM seller_kyc WHERE vendor_id = ? ORDER BY created_at DESC LIMIT 1');
        $kyc->execute([$vendorId]);

        $sets = $this->pdo->prepare('SELECT * FROM settlements WHERE vendor_id = ? ORDER BY created_at DESC LIMIT 10');
        $sets->execute([$vendorId]);

        $prodCnt = $this->pdo->prepare('SELECT COUNT(*) FROM products WHERE vendor_id = ?');
        $prodCnt->execute([$vendorId]);

        json_success('Seller fetched.', [
            'seller'         => $vendor,
            'kyc'            => $kyc->fetch(PDO::FETCH_ASSOC) ?: null,
            'settlements'    => $sets->fetchAll(PDO::FETCH_ASSOC),
            'products_count' => (int)$prodCnt->fetchColumn(),
        ]);
    }

    public function updateSellerStatus(int $vendorId): void
    {
        $adminId = $this->adminId();
        $data = get_json_input();
        $status = trim((string)($data['status'] ?? ''));
        $reason = trim((string)($data['reason'] ?? ''));

        if (!in_array($status, ['pending', 'approved', 'suspended'], true)) {
            json_error('Invalid status.', 422, ['status' => 'Allowed: pending, approved, suspended.']);
        }

        $upd = $this->pdo->prepare('UPDATE vendors SET status = ? WHERE vendor_id = ?');
        $upd->execute([$status, $vendorId]);
        if ($upd->rowCount() === 0) {
            $chk = $this->pdo->prepare('SELECT 1 FROM vendors WHERE vendor_id = ? LIMIT 1');
            $chk->execute([$vendorId]);
            if (!$chk->fetchColumn()) {
                json_error('Seller not found.', 404);
            }
        }

        $this->pdo->prepare("INSERT INTO notifications (user_id, role, type, title, body) VALUES (?, 'seller', 'seller_status', 'Account status updated', ?)")
            ->execute([$vendorId, "Your seller status is now {$status}." . ($reason !== '' ? " Reason: {$reason}" : '')]);
        $this->audit($adminId, 'seller_status_update', "vendor_id={$vendorId}, status={$status}");

        json_response(['ok' => true, 'message' => 'Status updated']);
    }

    public function kycList(): void
    {
        $this->adminId();
        $status = trim((string)($_GET['status'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = $status !== '' ? 'k.status = :st' : '1=1';
        $params = $status !== '' ? [':st' => $status] : [];

        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM seller_kyc k WHERE $where");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT k.*, v.business_name, v.owner_name, v.phone
             FROM seller_kyc k JOIN vendors v ON v.vendor_id = k.vendor_id
             WHERE $where ORDER BY k.created_at DESC LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        json_success('KYC records fetched.', [
            'kyc_records' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'pagination'  => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function verifyKyc(int $kycId): void
    {
        $adminId = $this->adminId();
        $data = get_json_input();
        $status = trim((string)($data['status'] ?? ''));
        $reason = trim((string)($data['reason'] ?? ''));

        if (!in_array($status, ['verified', 'rejected'], true)) {
            json_error('Invalid status.', 422, ['status' => 'Allowed: verified, rejected.']);
        }

        $stmt = $this->pdo->prepare('SELECT * FROM seller_kyc WHERE kyc_id = ? LIMIT 1');
        $stmt->execute([$kycId]);
        $kyc = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$kyc) {
            json_error('KYC record not found.', 404);
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                'UPDATE seller_kyc SET status = ?, verified_by = ?, verified_at = NOW(), rejection_reason = ? WHERE kyc_id = ?'
            )->execute([$status, $adminId, $reason !== '' ? $reason : null, $kycId]);

            $vendorId = (int)$kyc['vendor_id'];
            if ($status === 'verified') {
                $this->pdo->prepare("UPDATE vendors SET status = 'approved', kyc_status = 'verified' WHERE vendor_id = ?")
                    ->execute([$vendorId]);
            } else {
                $this->pdo->prepare("UPDATE vendors SET kyc_status = 'rejected' WHERE vendor_id = ?")
                    ->execute([$vendorId]);
            }

            $this->pdo->prepare("INSERT INTO notifications (user_id, role, type, title, body) VALUES (?, 'seller', 'kyc_reviewed', 'KYC reviewed', ?)")
                ->execute([$vendorId, "Your KYC status is {$status}."]);
            $this->audit($adminId, 'kyc_verify', "kyc_id={$kycId}, vendor_id={$vendorId}, status={$status}");
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        json_response(['ok' => true, 'message' => 'KYC processed']);
    }

    public function products(): void
    {
        $this->adminId();
        $status = trim((string)($_GET['approval_status'] ?? ''));
        $cat = trim((string)($_GET['category'] ?? ''));
        $vid = isset($_GET['vendor_id']) && $_GET['vendor_id'] !== '' ? (int)$_GET['vendor_id'] : null;
        $q = trim((string)($_GET['q'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = ['1=1'];
        $params = [];
        if ($status !== '') {
            $where[] = 'p.approval_status = :st';
            $params[':st'] = $status;
        }
        if ($cat !== '') {
            $where[] = '(c.slug = :cat OR c.category_id = :cat_id)';
            $params[':cat'] = $cat;
            $params[':cat_id'] = (int)$cat;
        }
        if ($vid !== null) {
            $where[] = 'p.vendor_id = :vid';
            $params[':vid'] = $vid;
        }
        if ($q !== '') {
            $where[] = '(p.name LIKE :q OR p.sku LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }
        $whereSql = implode(' AND ', $where);

        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM products p JOIN categories c ON c.category_id = p.category_id WHERE $whereSql");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT p.*, c.name AS category_name, v.business_name AS seller_name
             FROM products p
             JOIN categories c ON c.category_id = p.category_id
             LEFT JOIN vendors v ON v.vendor_id = p.vendor_id
             WHERE $whereSql ORDER BY p.created_at DESC LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        json_success('Admin products fetched.', [
            'products'   => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'pagination' => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function approveProduct(int $productId): void
    {
        $adminId = $this->adminId();
        $stmt = $this->pdo->prepare('SELECT product_id, vendor_id, name FROM products WHERE product_id = ? LIMIT 1');
        $stmt->execute([$productId]);
        $prod = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            json_error('Product not found.', 404);
        }

        $this->pdo->prepare(
            "UPDATE products SET approval_status = 'approved', approved_by = ?, approved_at = NOW(), rejection_reason = NULL WHERE product_id = ?"
        )->execute([$adminId, $productId]);

        if (!empty($prod['vendor_id'])) {
            $this->pdo->prepare("INSERT INTO notifications (user_id, role, type, title, body) VALUES (?, 'seller', 'product_approved', 'Product approved', ?)")
                ->execute([(int)$prod['vendor_id'], "Your product '{$prod['name']}' is now live."]);
            send_fcm_to_user($this->pdo, (int)$prod['vendor_id'], 'seller', 'Product Approved', "{$prod['name']} is now live", [
                'type'       => 'product_approved',
                'product_id' => (string)$productId,
                'link'       => '/seller/products',
            ]);
        }
        $this->audit($adminId, 'product_approve', "product_id={$productId}");

        json_response(['ok' => true, 'message' => 'Product approved']);
    }

    public function rejectProduct(int $productId): void
    {
        $adminId = $this->adminId();
        $data = get_json_input();
        $reason = trim((string)($data['reason'] ?? 'Does not meet listing guidelines.'));

        $stmt = $this->pdo->prepare('SELECT product_id, vendor_id, name FROM products WHERE product_id = ? LIMIT 1');
        $stmt->execute([$productId]);
        $prod = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            json_error('Product not found.', 404);
        }

        $this->pdo->prepare(
            "UPDATE products SET approval_status = 'rejected', rejection_reason = ? WHERE product_id = ?"
        )->execute([$reason, $productId]);

        if (!empty($prod['vendor_id'])) {
            $this->pdo->prepare("INSERT INTO notifications (user_id, role, type, title, body) VALUES (?, 'seller', 'product_rejected', 'Product rejected', ?)")
                ->execute([(int)$prod['vendor_id'], "Your product '{$prod['name']}' was rejected: {$reason}"]);
            send_fcm_to_user($this->pdo, (int)$prod['vendor_id'], 'seller', 'Product Rejected', "{$prod['name']}: {$reason}", [
                'type'       => 'product_approved',
                'product_id' => (string)$productId,
                'link'       => '/seller/products',
            ]);
        }
        $this->audit($adminId, 'product_reject', "product_id={$productId}, reason={$reason}");

        json_response(['ok' => true, 'message' => 'Product rejected']);
    }

    public function settlements(): void
    {
        $this->adminId();
        $status = trim((string)($_GET['status'] ?? ''));
        $medium = trim((string)($_GET['medium'] ?? ''));
        $vid = isset($_GET['vendor_id']) && $_GET['vendor_id'] !== '' ? (int)$_GET['vendor_id'] : null;
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = ['1=1'];
        $params = [];
        if ($status !== '') {
            $where[] = 's.status = :st';
            $params[':st'] = $status;
        }
        if ($medium !== '') {
            $where[] = 's.medium = :med';
            $params[':med'] = $medium;
        }
        if ($vid !== null) {
            $where[] = 's.vendor_id = :vid';
            $params[':vid'] = $vid;
        }
        $whereSql = implode(' AND ', $where);

        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM settlements s WHERE $whereSql");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT s.*, v.business_name FROM settlements s JOIN vendors v ON v.vendor_id = s.vendor_id
             WHERE $whereSql ORDER BY s.created_at DESC LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['proof_url'] = image_full_url($r['proof_path']);
        }
        unset($r);

        json_success('Settlements fetched.', [
            'settlements' => $rows,
            'pagination'  => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function createSettlement(): void
    {
        $adminId = $this->adminId();
        $in = !empty($_POST) ? $_POST : get_json_input();

        $vendorId = (int)($in['vendor_id'] ?? 0);
        $amount = (float)($in['amount_npr'] ?? 0);
        $medium = trim((string)($in['medium'] ?? ''));

        $allowedMediums = ['cheque', 'online_transfer', 'connect_ips', 'esewa', 'khalti', 'bank_deposit', 'cash'];
        $errors = [];
        if ($vendorId <= 0) {
            $errors['vendor_id'] = 'vendor_id is required.';
        }
        if ($amount <= 0) {
            $errors['amount_npr'] = 'amount_npr must be greater than 0.';
        }
        if (!in_array($medium, $allowedMediums, true)) {
            $errors['medium'] = 'Invalid settlement medium.';
        }
        if (empty($_FILES['proof']) || ($_FILES['proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors['proof'] = 'Proof file (JPG/PNG/WebP/PDF) is required.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $vStmt = $this->pdo->prepare('SELECT vendor_id, status, pending_balance FROM vendors WHERE vendor_id = ? LIMIT 1');
        $vStmt->execute([$vendorId]);
        $vendor = $vStmt->fetch(PDO::FETCH_ASSOC);
        if (!$vendor || $vendor['status'] !== 'approved') {
            json_error('Approved seller not found.', 404);
        }
        if ($amount > (float)$vendor['pending_balance']) {
            json_error('Settlement amount exceeds seller pending balance (' . $vendor['pending_balance'] . ').', 400);
        }

        $proofPath = api_upload_proof($_FILES['proof'], 'proofs');
        $settlementNo = generate_settlement_no($this->pdo);

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare(
                "INSERT INTO settlements (
                    settlement_no, vendor_id, amount_npr, medium, status, reference_no,
                    bank_name, cheque_date, transaction_date, proof_path, proof_type, notes,
                    period_from, period_to, created_by
                 ) VALUES (?, ?, ?, ?, 'processing', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            )->execute([
                $settlementNo,
                $vendorId,
                $amount,
                $medium,
                trim((string)($in['reference_no'] ?? '')) ?: null,
                trim((string)($in['bank_name'] ?? '')) ?: null,
                !empty($in['cheque_date']) ? $in['cheque_date'] : null,
                !empty($in['transaction_date']) ? $in['transaction_date'] : null,
                $proofPath,
                trim((string)($in['proof_type'] ?? 'receipt')),
                trim((string)($in['notes'] ?? '')) ?: null,
                !empty($in['period_from']) ? $in['period_from'] : null,
                !empty($in['period_to']) ? $in['period_to'] : null,
                $adminId,
            ]);
            $settlementId = (int)$this->pdo->lastInsertId();

            $this->pdo->prepare('UPDATE vendors SET pending_balance = pending_balance - ? WHERE vendor_id = ?')
                ->execute([$amount, $vendorId]);

            $this->pdo->prepare("INSERT INTO notifications (user_id, role, type, title, body) VALUES (?, 'seller', 'settlement_created', 'New settlement initiated', ?)")
                ->execute([$vendorId, "Settlement {$settlementNo} of NPR {$amount} via {$medium} is processing."]);
            $this->audit($adminId, 'settlement_create', "settlement_id={$settlementId}, vendor_id={$vendorId}, amount={$amount}");
            $this->pdo->commit();
            send_fcm_to_user($this->pdo, $vendorId, 'seller', 'Settlement Created', "NPR {$amount} via {$medium}", [
                'type'          => 'settlement_created',
                'settlement_id' => (string)$settlementId,
                'link'          => "/seller/settlements/{$settlementId}",
            ]);
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        $stmt = $this->pdo->prepare('SELECT * FROM settlements WHERE settlement_id = ? LIMIT 1');
        $stmt->execute([$settlementId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $row['proof_url'] = image_full_url($row['proof_path']);

        json_response(['ok' => true, 'message' => 'Settlement created', 'settlement' => $row], 201);
    }

    public function showSettlement(int $settlementId): void
    {
        $this->adminId();
        $stmt = $this->pdo->prepare(
            'SELECT s.*, v.business_name, v.owner_name, v.phone FROM settlements s JOIN vendors v ON v.vendor_id = s.vendor_id WHERE s.settlement_id = ? LIMIT 1'
        );
        $stmt->execute([$settlementId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            json_error('Settlement not found.', 404);
        }
        $row['proof_url'] = image_full_url($row['proof_path']);
        json_success('Settlement fetched.', ['settlement' => $row]);
    }

    public function updateSettlementStatus(int $settlementId): void
    {
        $adminId = $this->adminId();
        $data = get_json_input();
        $status = trim((string)($data['status'] ?? ''));
        $notes = trim((string)($data['notes'] ?? ''));

        if (!in_array($status, ['pending', 'processing', 'completed', 'failed', 'rejected', 'disputed'], true)) {
            json_error('Invalid status.', 422);
        }

        $stmt = $this->pdo->prepare('SELECT * FROM settlements WHERE settlement_id = ? LIMIT 1');
        $stmt->execute([$settlementId]);
        $s = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$s) {
            json_error('Settlement not found.', 404);
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE settlements SET status = ?, notes = COALESCE(NULLIF(?, ""), notes) WHERE settlement_id = ?')
                ->execute([$status, $notes, $settlementId]);

            if ($status === 'failed' && $s['status'] !== 'failed') {
                $this->pdo->prepare('UPDATE vendors SET pending_balance = pending_balance + ? WHERE vendor_id = ?')
                    ->execute([(float)$s['amount_npr'], (int)$s['vendor_id']]);
            }

            $this->audit($adminId, 'settlement_status', "settlement_id={$settlementId}, status={$status}");
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        json_response(['ok' => true, 'message' => 'Settlement updated']);
    }

    public function campaigns(): void
    {
        $this->adminId();
        $rows = $this->pdo->query(
            "SELECT sc.*, (SELECT COUNT(*) FROM campaign_deals cd WHERE cd.campaign_id = sc.id) AS deal_count
             FROM season_campaigns sc ORDER BY sc.created_at DESC"
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['banner_full_url'] = image_full_url($r['banner_webp'] ?: $r['banner_url']);
        }
        unset($r);

        json_success('Campaigns fetched.', ['campaigns' => $rows]);
    }

    public function createCampaign(): void
    {
        $this->adminId();
        $in = !empty($_POST) ? $_POST : get_json_input();
        $name = trim((string)($in['name'] ?? ''));
        $slug = trim((string)($in['slug'] ?? ''));
        $seasonTag = trim((string)($in['season_tag'] ?? 'seasonal'));
        $startAt = trim((string)($in['start_at'] ?? ''));
        $endAt = trim((string)($in['end_at'] ?? ''));

        if ($name === '' || $startAt === '' || $endAt === '') {
            json_error('Validation failed.', 422, ['name' => 'name, start_at, and end_at are required.']);
        }
        if ($slug === '') {
            $slug = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        }

        $bannerUrl = null;
        $bannerWebp = null;
        if (!empty($_FILES['banner']) && ($_FILES['banner']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $up = upload_and_optimize_image($_FILES['banner'], 'campaigns', 1600, 400);
            $bannerUrl = $up['path'];
            $bannerWebp = $up['path'];
        }
        $videoUrl = null;
        if (!empty($_FILES['video']) && ($_FILES['video']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $videoUrl = safe_upload_video($_FILES['video'], 'campaigns/videos');
        }

        $this->pdo->prepare(
            'INSERT INTO season_campaigns (name, slug, season_tag, description, banner_url, banner_webp, video_url, start_at, end_at, is_active, theme_color)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $name,
            $slug,
            $seasonTag,
            trim((string)($in['description'] ?? '')),
            $bannerUrl,
            $bannerWebp,
            $videoUrl,
            $startAt,
            $endAt,
            isset($in['is_active']) ? (int)$in['is_active'] : 1,
            trim((string)($in['theme_color'] ?? '#2E8B57')),
        ]);
        $cid = (int)$this->pdo->lastInsertId();

        if (!empty($in['category_ids']) && is_array($in['category_ids'])) {
            $insCat = $this->pdo->prepare('INSERT IGNORE INTO campaign_categories (campaign_id, category_id) VALUES (?, ?)');
            foreach ($in['category_ids'] as $catId) {
                $insCat->execute([$cid, (int)$catId]);
            }
        }

        $stmt = $this->pdo->prepare('SELECT * FROM season_campaigns WHERE id = ? LIMIT 1');
        $stmt->execute([$cid]);
        json_response(['ok' => true, 'campaign' => $stmt->fetch(PDO::FETCH_ASSOC)], 201);
    }

    public function updateCampaign(int $campaignId): void
    {
        $this->adminId();
        $stmt = $this->pdo->prepare('SELECT * FROM season_campaigns WHERE id = ? LIMIT 1');
        $stmt->execute([$campaignId]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            json_error('Campaign not found.', 404);
        }

        $in = !empty($_POST) ? $_POST : get_json_input();
        $this->pdo->prepare(
            'UPDATE season_campaigns SET name = ?, description = ?, start_at = ?, end_at = ?, is_active = ?, theme_color = ? WHERE id = ?'
        )->execute([
            trim((string)($in['name'] ?? $existing['name'])),
            array_key_exists('description', $in) ? trim((string)$in['description']) : $existing['description'],
            trim((string)($in['start_at'] ?? $existing['start_at'])),
            trim((string)($in['end_at'] ?? $existing['end_at'])),
            isset($in['is_active']) ? (int)$in['is_active'] : (int)$existing['is_active'],
            trim((string)($in['theme_color'] ?? $existing['theme_color'])),
            $campaignId,
        ]);

        $stmt->execute([$campaignId]);
        json_response(['ok' => true, 'message' => 'Updated', 'campaign' => $stmt->fetch(PDO::FETCH_ASSOC)]);
    }

    public function deleteCampaign(int $campaignId): void
    {
        $this->adminId();
        $del = $this->pdo->prepare('DELETE FROM season_campaigns WHERE id = ?');
        $del->execute([$campaignId]);
        if ($del->rowCount() === 0) {
            json_error('Campaign not found.', 404);
        }
        json_response(['ok' => true, 'message' => 'Deleted']);
    }

    public function addCampaignDeal(int $campaignId): void
    {
        $this->adminId();
        $data = get_json_input();
        $productId = (int)($data['product_id'] ?? 0);
        $dealType = trim((string)($data['deal_type'] ?? 'percent'));
        $dealValue = (float)($data['deal_value'] ?? 0);
        $maxQty = isset($data['max_qty_per_customer']) ? (int)$data['max_qty_per_customer'] : null;

        if ($productId <= 0 || $dealValue <= 0 || !in_array($dealType, ['percent', 'flat', 'price_override'], true)) {
            json_error('Validation failed.', 422);
        }

        $cStmt = $this->pdo->prepare('SELECT id, start_at, end_at FROM season_campaigns WHERE id = ? LIMIT 1');
        $cStmt->execute([$campaignId]);
        $camp = $cStmt->fetch(PDO::FETCH_ASSOC);
        if (!$camp) {
            json_error('Campaign not found.', 404);
        }

        $pStmt = $this->pdo->prepare('SELECT product_id, category_id, price_npr FROM products WHERE product_id = ? LIMIT 1');
        $pStmt->execute([$productId]);
        $prod = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$prod) {
            json_error('Product not found.', 404);
        }

        $catCnt = $this->pdo->prepare('SELECT COUNT(*) FROM campaign_categories WHERE campaign_id = ?');
        $catCnt->execute([$campaignId]);
        if ((int)$catCnt->fetchColumn() > 0) {
            $chkCat = $this->pdo->prepare('SELECT 1 FROM campaign_categories WHERE campaign_id = ? AND category_id = ? LIMIT 1');
            $chkCat->execute([$campaignId, (int)$prod['category_id']]);
            if (!$chkCat->fetchColumn()) {
                json_error('Product category is not assigned to this campaign.', 400);
            }
        }

        $dealPrice = calculate_deal_price((float)$prod['price_npr'], $dealType, $dealValue);
        $this->pdo->prepare(
            'INSERT INTO campaign_deals (campaign_id, product_id, deal_type, deal_value, deal_price_npr, max_qty_per_customer, start_at, end_at, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE deal_type=VALUES(deal_type), deal_value=VALUES(deal_value), deal_price_npr=VALUES(deal_price_npr), is_active=1'
        )->execute([$campaignId, $productId, $dealType, $dealValue, $dealPrice, $maxQty, $camp['start_at'], $camp['end_at']]);

        $id = (int)$this->pdo->lastInsertId();
        json_response(['ok' => true, 'deal' => ['id' => $id, 'campaign_id' => $campaignId, 'product_id' => $productId, 'deal_price_npr' => $dealPrice]], 201);
    }

    public function removeCampaignDeal(int $campaignId, int $dealId): void
    {
        $this->adminId();
        $del = $this->pdo->prepare('DELETE FROM campaign_deals WHERE id = ? AND campaign_id = ?');
        $del->execute([$dealId, $campaignId]);
        if ($del->rowCount() === 0) {
            json_error('Deal not found.', 404);
        }
        json_response(['ok' => true, 'message' => 'Deal removed']);
    }

    public function reviews(): void
    {
        $this->adminId();
        $status = trim((string)($_GET['status'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = $status !== '' ? 'r.status = :st' : '1=1';
        $params = $status !== '' ? [':st' => $status] : [];

        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM product_reviews r WHERE $where");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT r.*, p.name AS product_name FROM product_reviews r JOIN products p ON p.product_id = r.product_id
             WHERE $where ORDER BY r.created_at DESC LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        json_success('Reviews fetched.', [
            'reviews'    => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'pagination' => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function approveReview(int $reviewId): void
    {
        $this->adminId();
        $upd = $this->pdo->prepare("UPDATE product_reviews SET status = 'approved' WHERE review_id = ?");
        $upd->execute([$reviewId]);
        if ($upd->rowCount() === 0) {
            $chk = $this->pdo->prepare('SELECT 1 FROM product_reviews WHERE review_id = ? LIMIT 1');
            $chk->execute([$reviewId]);
            if (!$chk->fetchColumn()) {
                json_error('Review not found.', 404);
            }
        }
        json_response(['ok' => true, 'message' => 'Review approved']);
    }

    public function rejectReview(int $reviewId): void
    {
        $this->adminId();
        $upd = $this->pdo->prepare("UPDATE product_reviews SET status = 'rejected' WHERE review_id = ?");
        $upd->execute([$reviewId]);
        if ($upd->rowCount() === 0) {
            $chk = $this->pdo->prepare('SELECT 1 FROM product_reviews WHERE review_id = ? LIMIT 1');
            $chk->execute([$reviewId]);
            if (!$chk->fetchColumn()) {
                json_error('Review not found.', 404);
            }
        }
        json_response(['ok' => true, 'message' => 'Review rejected']);
    }

    public function customers(): void
    {
        $this->adminId();
        $q = trim((string)($_GET['q'] ?? ''));
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = 'c.deleted_at IS NULL' . ($q !== '' ? ' AND (c.full_name LIKE :q OR c.email LIKE :q OR c.phone LIKE :q)' : '');
        $params = $q !== '' ? [':q' => '%' . $q . '%'] : [];

        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM customers c WHERE $where");
        $cnt->execute($params);
        $total = (int)$cnt->fetchColumn();

        $stmt = $this->pdo->prepare(
            "SELECT c.customer_id, c.full_name, c.email, c.phone, c.is_active, c.created_at,
                    (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.customer_id) AS order_count,
                    (SELECT COALESCE(SUM(o.total_npr), 0) FROM orders o WHERE o.customer_id = c.customer_id AND o.order_status != 'cancelled') AS total_spent
             FROM customers c WHERE $where ORDER BY c.created_at DESC LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        json_success('Customers fetched.', [
            'customers'  => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'pagination' => ['total' => $total, 'pages' => max(1, (int)ceil($total / $perPage)), 'page' => $page, 'per_page' => $perPage],
        ]);
    }

    public function showCustomer(int $customerId): void
    {
        $this->adminId();
        $stmt = $this->pdo->prepare(
            'SELECT customer_id, full_name, email, phone, is_active, created_at FROM customers WHERE customer_id = ? AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([$customerId]);
        $cust = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cust) {
            json_error('Customer not found.', 404);
        }

        $ord = $this->pdo->prepare('SELECT order_id, order_number, total_npr, order_status, payment_status, created_at FROM orders WHERE customer_id = ? ORDER BY created_at DESC');
        $ord->execute([$customerId]);

        json_success('Customer fetched.', [
            'customer' => $cust,
            'orders'   => $ord->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    public function categories(): void
    {
        $this->adminId();
        $rows = $this->pdo->query(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM categories ch WHERE ch.parent_id = c.category_id) AS child_count,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.category_id) AS product_count
             FROM categories c ORDER BY c.sort_order ASC, c.name ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        json_success('Categories fetched.', ['categories' => $rows]);
    }

    public function createCategory(): void
    {
        $this->adminId();
        $data = get_json_input();
        $name = trim((string)($data['name'] ?? ''));
        $slug = trim((string)($data['slug'] ?? ''));

        if ($name === '') {
            json_error('Validation failed.', 422, ['name' => 'name is required.']);
        }
        if ($slug === '') {
            $slug = strtolower(trim((string)preg_replace('/[^a-zA-Z0-9]+/', '-', $name), '-'));
        }

        $this->pdo->prepare(
            'INSERT INTO categories (parent_id, name, slug, sort_order, commission_pct, category_type, is_seasonal, season_tag, wholesale_min_qty, wholesale_discount_pct, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        )->execute([
            !empty($data['parent_id']) ? (int)$data['parent_id'] : null,
            $name,
            $slug,
            (int)($data['sort_order'] ?? 0),
            (float)($data['commission_pct'] ?? 10.0),
            in_array($data['category_type'] ?? 'both', ['retail', 'wholesale', 'both'], true) ? $data['category_type'] : 'both',
            !empty($data['is_seasonal']) ? 1 : 0,
            !empty($data['season_tag']) ? trim((string)$data['season_tag']) : null,
            max(1, (int)($data['wholesale_min_qty'] ?? 10)),
            (float)($data['wholesale_discount_pct'] ?? 0),
        ]);

        $id = (int)$this->pdo->lastInsertId();
        $stmt = $this->pdo->prepare('SELECT * FROM categories WHERE category_id = ? LIMIT 1');
        $stmt->execute([$id]);

        json_response(['ok' => true, 'category' => $stmt->fetch(PDO::FETCH_ASSOC)], 201);
    }

    public function updateCategory(int $categoryId): void
    {
        $this->adminId();
        $stmt = $this->pdo->prepare('SELECT * FROM categories WHERE category_id = ? LIMIT 1');
        $stmt->execute([$categoryId]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            json_error('Category not found.', 404);
        }

        $data = get_json_input();
        $this->pdo->prepare(
            'UPDATE categories SET name = ?, sort_order = ?, commission_pct = ?, category_type = ?, is_active = ? WHERE category_id = ?'
        )->execute([
            trim((string)($data['name'] ?? $existing['name'])),
            isset($data['sort_order']) ? (int)$data['sort_order'] : (int)$existing['sort_order'],
            isset($data['commission_pct']) ? (float)$data['commission_pct'] : (float)$existing['commission_pct'],
            trim((string)($data['category_type'] ?? $existing['category_type'])),
            isset($data['is_active']) ? (int)$data['is_active'] : (int)$existing['is_active'],
            $categoryId,
        ]);

        $stmt->execute([$categoryId]);
        json_response(['ok' => true, 'message' => 'Updated', 'category' => $stmt->fetch(PDO::FETCH_ASSOC)]);
    }

    public function notifications(): void
    {
        $this->adminId();
        $rows = $this->pdo->query("SELECT * FROM notifications WHERE role = 'admin' ORDER BY created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        $unread = (int)$this->pdo->query("SELECT COUNT(*) FROM notifications WHERE role = 'admin' AND is_read = 0")->fetchColumn();
        json_success('Notifications fetched.', ['notifications' => $rows, 'unread_count' => $unread]);
    }

    public function markNotificationRead(int $notificationId): void
    {
        $this->adminId();
        $upd = $this->pdo->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND role = 'admin'");
        $upd->execute([$notificationId]);
        if ($upd->rowCount() === 0) {
            json_error('Notification not found.', 404);
        }
        json_response(['ok' => true, 'message' => 'Marked as read']);
    }

    public function showOrder(int $orderId): void
    {
        $this->adminId();
        $stmt = $this->pdo->prepare(
            'SELECT o.*, c.full_name AS customer_name, c.email AS customer_email, c.phone AS customer_phone
             FROM orders o LEFT JOIN customers c ON c.customer_id = o.customer_id
             WHERE o.order_id = ? LIMIT 1'
        );
        $stmt->execute([$orderId]);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            json_error('Order not found.', 404);
        }

        $itemsStmt = $this->pdo->prepare(
            'SELECT oi.*, v.business_name AS seller_name
             FROM order_items oi LEFT JOIN vendors v ON v.vendor_id = oi.vendor_id
             WHERE oi.order_id = ?'
        );
        $itemsStmt->execute([$orderId]);

        $payStmt = $this->pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY created_at DESC');
        $payStmt->execute([$orderId]);

        $histStmt = $this->pdo->prepare(
            'SELECT id, old_status, new_status, changed_by, changed_by_role, reason, created_at
             FROM order_status_history WHERE order_id = ? ORDER BY created_at ASC, id ASC'
        );
        $histStmt->execute([$orderId]);

        json_success('Order fetched.', [
            'order'           => $order,
            'items'           => $itemsStmt->fetchAll(PDO::FETCH_ASSOC),
            'payments'        => $payStmt->fetchAll(PDO::FETCH_ASSOC),
            'tracking_events' => get_tracking_events($this->pdo, $orderId),
            'status_history'  => $histStmt->fetchAll(PDO::FETCH_ASSOC),
        ]);
    }

    public function updateOrderStatus(int $orderId): void
    {
        $adminId = $this->adminId();
        $data = get_json_input();
        $newStatus = trim((string)($data['status'] ?? $data['order_status'] ?? ''));
        if ($newStatus === '') {
            json_error('status is required.', 422);
        }
        $reason = trim((string)($data['reason'] ?? $data['note'] ?? ''));
        $extra = [
            'courier_name'      => trim((string)($data['courier_name'] ?? $data['courier'] ?? '')),
            'tracking_code'     => trim((string)($data['tracking_code'] ?? $data['tracking_id'] ?? '')),
            'tracking_url'      => trim((string)($data['tracking_url'] ?? '')),
            'delivery_estimate' => trim((string)($data['delivery_estimate'] ?? '')),
            'confirm_payment'   => !empty($data['confirm_payment']),
        ];

        $res = order_transition($this->pdo, $orderId, $newStatus, $adminId, 'admin', $reason !== '' ? $reason : null, $extra);
        if (!$res['ok']) {
            json_error($res['message'], 422);
        }
        $this->audit($adminId, 'order_status_updated', "Order #{$orderId} -> {$res['status']}");
        json_response(['ok' => true, 'message' => $res['message'], 'order_status' => $res['status']]);
    }

    public function confirmPayment(int $orderId): void
    {
        $adminId = $this->adminId();
        $data = get_json_input();
        $reason = trim((string)($data['note'] ?? 'Payment confirmed by admin via API'));

        $res = order_transition($this->pdo, $orderId, 'confirmed', $adminId, 'admin', $reason, ['confirm_payment' => true]);
        if (!$res['ok']) {
            json_error($res['message'], 422);
        }
        $this->audit($adminId, 'order_payment_confirmed', "Order #{$orderId} payment verified & confirmed");
        json_response(['ok' => true, 'message' => $res['message'], 'order_status' => $res['status'], 'payment_status' => 'verified']);
    }

    public function cancelOrder(int $orderId): void
    {
        $adminId = $this->adminId();
        $data = get_json_input();
        $reason = trim((string)($data['reason'] ?? 'Cancelled by admin'));

        $res = order_transition($this->pdo, $orderId, 'cancelled', $adminId, 'admin', $reason);
        if (!$res['ok']) {
            json_error($res['message'], 422);
        }
        $this->audit($adminId, 'order_cancelled', "Order #{$orderId} cancelled: {$reason}");
        json_response(['ok' => true, 'message' => $res['message'], 'order_status' => $res['status']]);
    }
}
