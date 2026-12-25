<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/helpers.php';
require_once __DIR__ . '/../../includes/mail_helper.php';
require_once __DIR__ . '/../../includes/email_templates.php';
if (is_file(__DIR__ . '/../../api/v1/helpers/fcm_helper.php')) {
    require_once __DIR__ . '/../../api/v1/helpers/fcm_helper.php';
}

header('Content-Type: application/json; charset=utf-8');

if (!is_admin()) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Admin authentication required.']);
    exit;
}

$pdo = db();
$adminId = (int) $_SESSION['admin_id'];

$action = (string) ($_POST['action'] ?? $_GET['action'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'GET' && $action === 'get_seller_detail') {
    $vid = (int) ($_GET['vendor_id'] ?? 0);
    if ($vid <= 0) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid vendor_id.']);
        exit;
    }

    $vStmt = $pdo->prepare(
        'SELECT v.*, vu.email, vu.last_login,
                k.kyc_id, k.seller_type, k.status AS kyc_row_status, k.citizenship_front, k.citizenship_back,
                k.company_reg_no, k.company_reg_doc, k.vat_cert_doc, k.pan_doc, k.photo_url, k.address_proof_url, k.rejection_reason,
                saa.accepted_at, saa.ip_address
         FROM vendors v
         LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id
         LEFT JOIN seller_kyc k ON v.vendor_id = k.vendor_id
         LEFT JOIN seller_agreement_acceptance saa ON saa.vendor_id = v.vendor_id
         WHERE v.vendor_id = ? LIMIT 1'
    );
    $vStmt->execute([$vid]);
    $vendor = $vStmt->fetch();
    if (!$vendor) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'error' => 'Seller not found.']);
        exit;
    }

    $catStmt = $pdo->prepare(
        'SELECT vc.category_id, vc.max_products, vc.allowed_type, c.name
         FROM vendor_categories vc
         JOIN categories c ON vc.category_id = c.category_id
         WHERE vc.vendor_id = ? ORDER BY c.sort_order ASC, c.name ASC'
    );
    $catStmt->execute([$vid]);
    $categories = $catStmt->fetchAll();

    $docStmt = $pdo->prepare('SELECT doc_type, doc_url, uploaded_at FROM seller_documents WHERE vendor_id = ? ORDER BY id DESC');
    $docStmt->execute([$vid]);
    $docs = $docStmt->fetchAll();

    // Merge legacy seller_kyc paths if missing from seller_documents
    $seen = [];
    foreach ($docs as $d) {
        $seen[$d['doc_url']] = true;
    }
    $legacy = [
        'pan' => $vendor['pan_doc'] ?? ($vendor['kyc_doc'] ?? ''),
        'citizenship_front' => $vendor['citizenship_front'] ?? '',
        'citizenship_back' => $vendor['citizenship_back'] ?? '',
        'business_reg' => $vendor['company_reg_doc'] ?? '',
        'vat' => $vendor['vat_cert_doc'] ?? '',
        'address_proof' => $vendor['address_proof_url'] ?? '',
        'photo' => $vendor['photo_url'] ?? '',
    ];
    foreach ($legacy as $lt => $lu) {
        if (!empty($lu) && empty($seen[$lu])) {
            $docs[] = ['doc_type' => $lt, 'doc_url' => $lu, 'uploaded_at' => $vendor['created_at']];
            $seen[$lu] = true;
        }
    }

    $pCount = $pdo->prepare('SELECT COUNT(*) FROM products WHERE vendor_id = ?');
    $pCount->execute([$vid]);

    echo json_encode([
        'ok' => true,
        'vendor' => $vendor,
        'categories' => $categories,
        'documents' => $docs,
        'product_count' => (int) $pCount->fetchColumn(),
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

$token = (string) ($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if ($token === '' || !hash_equals($_SESSION['_csrf'] ?? '', $token)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Invalid CSRF token.']);
    exit;
}

if ($action === 'manual_onboard_seller') {
    $biz = trim((string) ($_POST['business_name'] ?? ''));
    $owner = trim((string) ($_POST['owner_name'] ?? ''));
    $phone = preg_replace('/\s+/', '', trim((string) ($_POST['phone'] ?? '')));
    $email = trim((string) ($_POST['email'] ?? ''));
    $pass = (string) ($_POST['password'] ?? '');
    $bizType = in_array($_POST['business_type'] ?? '', ['individual', 'business', 'company'], true) ? (string) $_POST['business_type'] : 'individual';
    $pan = trim((string) ($_POST['pan_no'] ?? ''));
    $introName = trim((string) ($_POST['introducer_name'] ?? ''));
    $introAgentId = trim((string) ($_POST['introducer_agent_id'] ?? ''));
    $initialMode = ($_POST['initial_status'] ?? 'pending') === 'approved' ? 'approved' : 'pending';
    $selectedCats = array_values(array_unique(array_filter(array_map('intval', $_POST['categories'] ?? []), static function ($c) {
        return $c > 0;
    })));
    $limits = $_POST['limits'] ?? [];
    $types = $_POST['allowed_types'] ?? [];

    if ($biz === '' || $owner === '' || $phone === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($pass) < 6) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Shop name, owner, phone, valid email, and password (6+ chars) are required.']);
        exit;
    }
    if ($introName === '' || $introAgentId === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Introducer Name and Agent ID are required for admin-onboarded sellers.']);
        exit;
    }
    if (!$selectedCats) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Select at least 1 selling category.']);
        exit;
    }

    $dup = $pdo->prepare('SELECT vendor_user_id FROM vendor_users WHERE email = ? LIMIT 1');
    $dup->execute([$email]);
    if ($dup->fetch()) {
        http_response_code(409);
        echo json_encode(['ok' => false, 'error' => 'A seller account with this email already exists.']);
        exit;
    }

    $pdo->beginTransaction();
    try {
        $kycInit = $initialMode === 'approved' ? 'verified' : 'pending';
        $kycProg = $initialMode === 'approved' ? 100 : 0;
        $kycStage = $initialMode === 'approved' ? 'completed' : 'submitted';
        $pdo->prepare(
            'INSERT INTO vendors (business_name, owner_name, phone, business_type, pan_no, status, kyc_status, kyc_progress, kyc_stage, onboarding_source, onboarded_by_admin_id, introducer_name, introducer_agent_id, logo_url)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "admin", ?, ?, ?, "")'
        )->execute([
            $biz,
            $owner,
            $phone,
            $bizType,
            $pan !== '' ? $pan : null,
            $initialMode,
            $kycInit,
            $kycProg,
            $kycStage,
            $adminId,
            $introName,
            $introAgentId,
        ]);
        $newVid = (int) $pdo->lastInsertId();

        $pdo->prepare('INSERT INTO vendor_users (vendor_id, email, password_hash) VALUES (?, ?, ?)')
            ->execute([$newVid, $email, password_hash($pass, PASSWORD_DEFAULT)]);

        $insCat = $pdo->prepare('INSERT INTO vendor_categories (vendor_id, category_id, max_products, allowed_type) VALUES (?, ?, ?, ?)');
        foreach ($selectedCats as $cid) {
            $lim = max(1, (int) ($limits[$cid] ?? 30));
            $at = in_array($types[$cid] ?? 'both', ['retail', 'wholesale', 'both'], true) ? (string) $types[$cid] : 'both';
            $insCat->execute([$newVid, $cid, $lim, $at]);
        }

        $maxStep = $initialMode === 'approved' ? 6 : 3;
        $stepIns = $pdo->prepare('INSERT IGNORE INTO seller_onboarding_steps (vendor_id, step) VALUES (?, ?)');
        for ($s = 1; $s <= $maxStep; $s++) {
            $stepIns->execute([$newVid, $s]);
        }

        log_audit('admin', $adminId, 'manual_onboard_seller', "Admin onboarded {$biz} (#{$newVid}) via introducer {$introName} (Agent ID: {$introAgentId}), status={$initialMode}");
        $pdo->commit();
        echo json_encode(['ok' => true, 'message' => "Seller '{$biz}' onboarded (Agent ID: {$introAgentId})."]);
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('manual_onboard_seller error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Failed to onboard seller.']);
    }
    exit;
}

$vendorIds = [];
if (!empty($_POST['vendor_ids']) && is_array($_POST['vendor_ids'])) {
    foreach ($_POST['vendor_ids'] as $id) {
        $id = (int) $id;
        if ($id > 0) {
            $vendorIds[] = $id;
        }
    }
} elseif (!empty($_POST['vendor_id'])) {
    $id = (int) $_POST['vendor_id'];
    if ($id > 0) {
        $vendorIds[] = $id;
    }
}
$vendorIds = array_values(array_unique($vendorIds));

if (!$vendorIds) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'No seller selected.']);
    exit;
}

$reason = trim((string) ($_POST['reason'] ?? ''));

$pdo->beginTransaction();
try {
    $count = 0;

    if ($action === 'approve_seller') {
        $st = $pdo->prepare('UPDATE vendors SET status = "approved", status_reason = NULL WHERE vendor_id = ?');
        foreach ($vendorIds as $vid) {
            $st->execute([$vid]);
            notify_panel('seller', $vid, 'seller_approved', 'Seller Account Approved', 'Your seller account has been approved by TRUNK Admin.', '/seller/index.php');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'Seller Account Approved!', 'Your seller account is now active on TRUNK.', ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'approve_seller', "Approved vendor #{$vid}");
            $count++;
        }
        $msg = $count . ' seller(s) approved.';
    } elseif ($action === 'reject_seller') {
        $r = $reason !== '' ? $reason : 'Application rejected by admin.';
        $stV = $pdo->prepare('UPDATE vendors SET status = "suspended", kyc_status = "rejected", kyc_progress = 0, kyc_stage = "rejected", status_reason = ? WHERE vendor_id = ?');
        $stK = $pdo->prepare('UPDATE seller_kyc SET status = "rejected", verified_by = ?, verified_at = NOW(), rejection_reason = ? WHERE vendor_id = ?');
        foreach ($vendorIds as $vid) {
            $stV->execute([$r, $vid]);
            $stK->execute([$adminId, $r, $vid]);
            notify_panel('seller', $vid, 'seller_rejected', 'Seller Application Rejected', "Reason: {$r}", '/seller/onboarding.php?step=4');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'Application Rejected', "Reason: {$r}", ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'reject_seller', "Rejected vendor #{$vid}: {$r}");
            $count++;
        }
        $msg = $count . ' seller(s) rejected.';
    } elseif ($action === 'suspend_seller') {
        $r = $reason !== '' ? $reason : 'Account suspended by admin.';
        $st = $pdo->prepare('UPDATE vendors SET status = "suspended", status_reason = ? WHERE vendor_id = ?');
        foreach ($vendorIds as $vid) {
            $st->execute([$r, $vid]);
            notify_panel('seller', $vid, 'seller_suspended', 'Seller Account Suspended', "Reason: {$r}", '/seller/index.php');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'Account Suspended', "Reason: {$r}", ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'suspend_seller', "Suspended vendor #{$vid}: {$r}");
            $count++;
        }
        $msg = $count . ' seller(s) suspended.';
    } elseif ($action === 'activate_seller') {
        $st = $pdo->prepare('UPDATE vendors SET status = "approved", status_reason = NULL WHERE vendor_id = ?');
        foreach ($vendorIds as $vid) {
            $st->execute([$vid]);
            notify_panel('seller', $vid, 'seller_activated', 'Seller Account Reactivated', 'Your seller account is active again.', '/seller/index.php');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'Account Reactivated', 'Your seller account is active again.', ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'activate_seller', "Reactivated vendor #{$vid}");
            $count++;
        }
        $msg = $count . ' seller(s) reactivated.';
    } elseif ($action === 'verify_docs') {
        $stV = $pdo->prepare('UPDATE vendors SET kyc_progress = 50, kyc_stage = "docs_verified", docs_verified_by = ?, docs_verified_at = NOW(), status_reason = NULL WHERE vendor_id = ?');
        $stK = $pdo->prepare('UPDATE seller_kyc SET status = "verified", verified_by = ?, verified_at = NOW(), rejection_reason = NULL WHERE vendor_id = ?');
        foreach ($vendorIds as $vid) {
            $stV->execute([$adminId, $vid]);
            $stK->execute([$adminId, $vid]);
            notify_panel('seller', $vid, 'kyc_docs_verified', 'Documents Verified (KYC 50% Complete)', 'Your documents are verified. Category verification against PAN & business nature is now in progress.', '/seller/login.php');
            log_audit('admin', $adminId, 'verify_docs_step1', "Step 1 verified documents (KYC 50% complete) for vendor #{$vid}");
            $count++;
        }
        $msg = 'Step 1 complete (KYC 50%): Documents verified! Now verify requested categories against PAN & business nature.';
    } elseif ($action === 'approve_categories_activate') {
        $vid = $vendorIds[0];
        $kStmt = $pdo->prepare('SELECT v.kyc_status, v.kyc_progress, v.kyc_stage, v.business_name, v.owner_name, vu.email FROM vendors v LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id WHERE v.vendor_id = ? LIMIT 1');
        $kStmt->execute([$vid]);
        $vRow = $kStmt->fetch();
        $step1Done = $vRow && ((int) ($vRow['kyc_progress'] ?? 0) >= 50 || ($vRow['kyc_stage'] ?? '') === 'docs_verified' || $vRow['kyc_status'] === 'verified');
        if (!$step1Done) {
            $pdo->rollBack();
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Complete Step 1 (Verify Documents — 50% KYC) before approving categories & activating.']);
            exit;
        }
        $selected = array_values(array_unique(array_filter(array_map('intval', $_POST['categories'] ?? []), static function ($c) {
            return $c > 0;
        })));
        if (!$selected) {
            $pdo->rollBack();
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Select at least 1 category to approve for this seller.']);
            exit;
        }
        $limits = $_POST['limits'] ?? [];
        $types = $_POST['allowed_types'] ?? [];

        $pdo->prepare('DELETE FROM vendor_categories WHERE vendor_id = ?')->execute([$vid]);
        $ins = $pdo->prepare('INSERT INTO vendor_categories (vendor_id, category_id, max_products, allowed_type) VALUES (?, ?, ?, ?)');
        foreach ($selected as $cid) {
            $lim = max(1, (int) ($limits[$cid] ?? 30));
            $at = in_array($types[$cid] ?? 'both', ['retail', 'wholesale', 'both'], true) ? (string) $types[$cid] : 'both';
            $ins->execute([$vid, $cid, $lim, $at]);
        }

        $pdo->prepare('UPDATE vendors SET status = "approved", kyc_status = "verified", kyc_progress = 100, kyc_stage = "completed", status_reason = NULL WHERE vendor_id = ?')->execute([$vid]);

        $catInfoStmt = $pdo->prepare(
            'SELECT c.name, vc.allowed_type, vc.max_products
             FROM vendor_categories vc
             JOIN categories c ON vc.category_id = c.category_id
             WHERE vc.vendor_id = ? ORDER BY c.name ASC'
        );
        $catInfoStmt->execute([$vid]);
        $approvedCats = $catInfoStmt->fetchAll();

        $sellerLoginUrl = seller_portal_url('login.php');
        notify_panel('seller', $vid, 'seller_approved', 'Congratulations! KYC 100% Verified', 'Your documents & categories are approved. Sign in to upload products!', '/seller/login.php');
        if (function_exists('send_fcm_to_user')) {
            @send_fcm_to_user($pdo, $vid, 'seller', 'KYC 100% Verified!', 'Congratulations! Your seller portal is now active.', ['link' => '/seller/login']);
        }
        $mailSent = false;
        if (!empty($vRow['email'])) {
            $mailSent = @send_mail(
                (string) $vRow['email'],
                (string) ($vRow['owner_name'] ?? 'Seller'),
                'Congratulations! Your TRUNK Seller Account is Verified & Active',
                seller_approved_email_html((string) ($vRow['owner_name'] ?? 'Seller'), (string) ($vRow['business_name'] ?? 'Your Shop'), $sellerLoginUrl, $approvedCats)
            );
        }
        log_audit('admin', $adminId, 'approve_categories_activate', "Step 2 complete (KYC 100%): approved " . count($selected) . " categories & activated vendor #{$vid}");
        $msg = 'KYC 100% Verified & Seller Activated!' . ($mailSent ? ' Congratulations email with login link sent.' : '');
    } elseif ($action === 'return_for_categories') {
        $r = $reason !== '' ? $reason : 'Requested categories do not match your PAN or registered business nature. Please update categories in Step 3.';
        $stV = $pdo->prepare('UPDATE vendors SET status = "pending", kyc_stage = "returned", status_reason = ? WHERE vendor_id = ?');
        $emStmt = $pdo->prepare('SELECT v.business_name, v.owner_name, vu.email FROM vendors v LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id WHERE v.vendor_id = ? LIMIT 1');
        $updateUrl = seller_portal_url('login.php');
        foreach ($vendorIds as $vid) {
            $stV->execute([$r, $vid]);
            $emStmt->execute([$vid]);
            $vRow = $emStmt->fetch();
            notify_panel('seller', $vid, 'kyc_returned_categories', 'Category Verification Returned', $r, '/seller/onboarding.php?step=3');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'Action Required: Update Categories', $r, ['link' => '/seller/profile']);
            }
            if ($vRow && !empty($vRow['email'])) {
                @send_mail(
                    (string) $vRow['email'],
                    (string) ($vRow['owner_name'] ?? 'Seller'),
                    'TRUNK Seller Review: Category Update Required',
                    seller_returned_email_html((string) ($vRow['owner_name'] ?? 'Seller'), (string) ($vRow['business_name'] ?? 'Your Shop'), $r, $updateUrl)
                );
            }
            log_audit('admin', $adminId, 'return_for_categories', "Returned vendor #{$vid} for category mismatch: {$r}");
            $count++;
        }
        $msg = 'Returned to ' . $count . ' seller(s) for category correction (email sent).';
    } elseif ($action === 'verify_kyc') {
        $stV = $pdo->prepare('UPDATE vendors SET kyc_status = "verified", status = "approved", status_reason = NULL WHERE vendor_id = ?');
        $stK = $pdo->prepare('UPDATE seller_kyc SET status = "verified", verified_by = ?, verified_at = NOW(), rejection_reason = NULL WHERE vendor_id = ?');
        foreach ($vendorIds as $vid) {
            $stV->execute([$vid]);
            $stK->execute([$adminId, $vid]);
            notify_panel('seller', $vid, 'kyc_verified', 'KYC Verified & Account Approved', 'Your KYC documents are verified. Welcome to TRUNK!', '/seller/index.php');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'KYC Verified!', 'Your KYC documents are verified. Welcome to TRUNK!', ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'verify_kyc', "Verified KYC for vendor #{$vid}");
            $count++;
        }
        $msg = $count . ' seller KYC verified.';
    } elseif ($action === 'reject_kyc') {
        $r = $reason !== '' ? $reason : 'Incomplete or invalid KYC documents.';
        $stV = $pdo->prepare('UPDATE vendors SET kyc_status = "rejected", kyc_progress = 0, kyc_stage = "rejected", status_reason = ? WHERE vendor_id = ?');
        $stK = $pdo->prepare('UPDATE seller_kyc SET status = "rejected", verified_by = ?, verified_at = NOW(), rejection_reason = ? WHERE vendor_id = ?');
        foreach ($vendorIds as $vid) {
            $stV->execute([$r, $vid]);
            $stK->execute([$adminId, $r, $vid]);
            notify_panel('seller', $vid, 'kyc_rejected', 'KYC Rejected', "Reason: {$r}", '/seller/onboarding.php?step=4');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'KYC Rejected', "Reason: {$r}", ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'reject_kyc', "Rejected KYC for vendor #{$vid}: {$r}");
            $count++;
        }
        $msg = $count . ' seller KYC rejected.';
    } elseif ($action === 'request_changes') {
        $r = $reason !== '' ? $reason : 'Please update your shop details or re-upload clearer KYC documents.';
        $stV = $pdo->prepare('UPDATE vendors SET status = "pending", kyc_status = "pending", kyc_stage = "returned", status_reason = ? WHERE vendor_id = ?');
        $stK = $pdo->prepare('UPDATE seller_kyc SET status = "pending", rejection_reason = ? WHERE vendor_id = ?');
        foreach ($vendorIds as $vid) {
            $stV->execute([$r, $vid]);
            $stK->execute([$r, $vid]);
            notify_panel('seller', $vid, 'kyc_changes_requested', 'Changes Requested on Application', $r, '/seller/onboarding.php?step=2');
            if (function_exists('send_fcm_to_user')) {
                @send_fcm_to_user($pdo, $vid, 'seller', 'Changes Requested', $r, ['link' => '/seller/profile']);
            }
            log_audit('admin', $adminId, 'request_changes', "Requested changes for vendor #{$vid}: {$r}");
            $count++;
        }
        $msg = 'Change request sent to ' . $count . ' seller(s).';
    } elseif ($action === 'update_categories') {
        $vid = $vendorIds[0];
        $selected = array_values(array_unique(array_filter(array_map('intval', $_POST['categories'] ?? []), function ($c) {
            return $c > 0;
        })));
        $limits = $_POST['limits'] ?? [];
        $types = $_POST['allowed_types'] ?? [];

        $pdo->prepare('DELETE FROM vendor_categories WHERE vendor_id = ?')->execute([$vid]);
        $ins = $pdo->prepare('INSERT INTO vendor_categories (vendor_id, category_id, max_products, allowed_type) VALUES (?, ?, ?, ?)');
        foreach ($selected as $cid) {
            $lim = max(1, (int) ($limits[$cid] ?? 30));
            $at = in_array($types[$cid] ?? 'both', ['retail', 'wholesale', 'both'], true) ? (string) $types[$cid] : 'both';
            $ins->execute([$vid, $cid, $lim, $at]);
        }
        if ($selected) {
            $in = implode(',', array_fill(0, count($selected), '?'));
            $hStmt = $pdo->prepare("UPDATE products SET is_active = 0 WHERE vendor_id = ? AND category_id NOT IN ($in)");
            $hStmt->execute(array_merge([$vid], $selected));
        } else {
            $pdo->prepare('UPDATE products SET is_active = 0 WHERE vendor_id = ?')->execute([$vid]);
        }
        notify_panel('seller', $vid, 'categories_updated', 'Selling Categories Updated', 'Admin updated your assigned selling categories.', '/seller/products.php');
        log_audit('admin', $adminId, 'update_categories', "Updated categories for vendor #{$vid} (" . count($selected) . ' categories)');
        $msg = 'Seller categories updated.';
    } elseif ($action === 'soft_delete_seller') {
        $stV = $pdo->prepare('UPDATE vendors SET status = "suspended", status_reason = "Archived by admin" WHERE vendor_id = ?');
        $stP = $pdo->prepare('UPDATE products SET is_active = 0 WHERE vendor_id = ?');
        foreach ($vendorIds as $vid) {
            $stV->execute([$vid]);
            $stP->execute([$vid]);
            log_audit('admin', $adminId, 'soft_delete_seller', "Soft-deleted/archived vendor #{$vid}");
            $count++;
        }
        $msg = $count . ' seller(s) archived & products hidden.';
    } else {
        $pdo->rollBack();
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Unknown action.']);
        exit;
    }

    $pdo->commit();
    echo json_encode(['ok' => true, 'message' => $msg]);
} catch (Throwable $e) {
    $pdo->rollBack();
    error_log('seller-actions error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Database error while processing action.']);
}
