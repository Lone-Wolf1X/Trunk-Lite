<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/otp_helper.php';
require_once __DIR__ . '/../includes/mail_helper.php';
require_once __DIR__ . '/../includes/email_templates.php';
require_once __DIR__ . '/../includes/image_helper.php';

$pdo = db();

// Auto-cleanup incomplete seller onboarding drafts older than 24 hours
try {
    $expiredVids = $pdo->query(
        "SELECT v.vendor_id
         FROM vendors v
         WHERE v.status = 'pending'
           AND v.kyc_status = 'pending'
           AND v.created_at < (NOW() - INTERVAL 24 HOUR)
           AND (SELECT COUNT(DISTINCT s.step) FROM seller_onboarding_steps s WHERE s.vendor_id = v.vendor_id) < 6"
    )->fetchAll(PDO::FETCH_COLUMN);
    foreach ($expiredVids as $evid) {
        $evid = (int) $evid;
        if ($evid > 0) {
            $pdo->prepare('DELETE FROM seller_onboarding_steps WHERE vendor_id = ?')->execute([$evid]);
            $pdo->prepare('DELETE FROM seller_documents WHERE vendor_id = ?')->execute([$evid]);
            $pdo->prepare('DELETE FROM vendor_categories WHERE vendor_id = ?')->execute([$evid]);
            $pdo->prepare('DELETE FROM vendor_users WHERE vendor_id = ?')->execute([$evid]);
            $pdo->prepare('DELETE FROM vendors WHERE vendor_id = ?')->execute([$evid]);
        }
    }
} catch (Throwable $e) {
}

$vid = is_seller() ? (int) $_SESSION['vendor_id'] : 0;

// If logged-in incomplete seller's 24h window expired, reset session and start fresh
if ($vid > 0) {
    $expChk = $pdo->prepare('SELECT status, kyc_status, created_at FROM vendors WHERE vendor_id = ? LIMIT 1');
    $expChk->execute([$vid]);
    $expRow = $expChk->fetch(PDO::FETCH_ASSOC);
    $cntChk = $pdo->prepare('SELECT COUNT(DISTINCT step) FROM seller_onboarding_steps WHERE vendor_id = ?');
    $cntChk->execute([$vid]);
    $doneCnt = (int) $cntChk->fetchColumn();
    if (!$expRow || ($expRow['status'] === 'pending' && $expRow['kyc_status'] === 'pending' && $doneCnt < 6 && strtotime((string) $expRow['created_at']) < (time() - 86400))) {
        unset($_SESSION['vendor_id'], $_SESSION['vendor_user_id'], $_SESSION['vendor_name'], $_SESSION['seller_ua_hash'], $_SESSION['seller_last_activity']);
        $vid = 0;
        flash('error', 'Your 24-hour onboarding window expired and incomplete data was cleared. Please start again.');
        redirect('onboarding.php');
    }
}

// Determine current step (1..6)
$requestedStep = (int) ($_GET['step'] ?? $_POST['step'] ?? 0);
if ($vid === 0) {
    $step = 1;
} else {
    $completedStmt = $pdo->prepare('SELECT step FROM seller_onboarding_steps WHERE vendor_id = ? ORDER BY step ASC');
    $completedStmt->execute([$vid]);
    $completedSteps = array_map('intval', $completedStmt->fetchAll(PDO::FETCH_COLUMN));
    $maxCompleted = $completedSteps ? max($completedSteps) : 1;
    $defaultStep = min(6, $maxCompleted + 1);
    $step = ($requestedStep >= 2 && $requestedStep <= 6) ? $requestedStep : $defaultStep;
}

$vendor = null;
$sellerDocs = [];
if ($vid > 0) {
    $vStmt = $pdo->prepare('SELECT v.*, vu.email FROM vendors v LEFT JOIN vendor_users vu ON v.vendor_id = vu.vendor_id WHERE v.vendor_id = ? LIMIT 1');
    $vStmt->execute([$vid]);
    $vendor = $vStmt->fetch();
    if (!$vendor) {
        unset($_SESSION['vendor_id'], $_SESSION['vendor_user_id'], $_SESSION['vendor_name']);
        redirect('onboarding.php');
    }
    $dStmt = $pdo->prepare('SELECT doc_type, doc_url FROM seller_documents WHERE vendor_id = ? ORDER BY id DESC');
    $dStmt->execute([$vid]);
    foreach ($dStmt->fetchAll() as $dr) {
        if (!isset($sellerDocs[$dr['doc_type']])) {
            $sellerDocs[$dr['doc_type']] = $dr['doc_url'];
        }
    }
}

function mark_onboarding_step(PDO $pdo, int $vendorId, int $stepNum): void
{
    $pdo->prepare('INSERT IGNORE INTO seller_onboarding_steps (vendor_id, step) VALUES (?, ?)')
        ->execute([$vendorId, $stepNum]);
}

function save_seller_doc(PDO $pdo, int $vendorId, string $docType, string $docUrl): void
{
    $pdo->prepare('DELETE FROM seller_documents WHERE vendor_id = ? AND doc_type = ?')
        ->execute([$vendorId, $docType]);
    $pdo->prepare('INSERT INTO seller_documents (vendor_id, doc_type, doc_url) VALUES (?, ?, ?)')
        ->execute([$vendorId, $docType, $docUrl]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $postStep = (int) ($_POST['step'] ?? 1);
    $subAction = (string) ($_POST['sub_action'] ?? '');

    // ---------------------------------------------------------
    // STEP 1: Account + Email OTP Verification
    // ---------------------------------------------------------
    if ($postStep === 1 && $vid === 0) {
        if ($subAction === 'send_otp' || $subAction === 'resend_otp') {
            if ($subAction === 'resend_otp' && !empty($_SESSION['onboarding_step1'])) {
                $s1 = $_SESSION['onboarding_step1'];
                $email = (string) $s1['email'];
                $phone = (string) $s1['phone'];
                $ownerName = (string) $s1['owner_name'];
            } else {
                $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
                $email = strtolower(trim((string) ($_POST['email'] ?? '')));
                $phone = preg_replace('/\s+/', '', trim((string) ($_POST['phone'] ?? '')));
                $password = (string) ($_POST['password'] ?? '');
                $confirm = (string) ($_POST['password_confirm'] ?? '');

                if ($ownerName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    flash('error', 'Please enter a valid full name and email address.');
                    redirect('onboarding.php');
                }
                if (!preg_match('/^98\d{8}$/', $phone)) {
                    flash('error', 'Please enter a valid 10-digit Nepal mobile number starting with 98 (98XXXXXXXX).');
                    redirect('onboarding.php');
                }
                if (strlen($password) < 8 || $password !== $confirm) {
                    flash('error', 'Password must be at least 8 characters and match confirmation.');
                    redirect('onboarding.php');
                }

                $dup = $pdo->prepare('SELECT vendor_user_id FROM vendor_users WHERE email = ? LIMIT 1');
                $dup->execute([$email]);
                if ($dup->fetchColumn()) {
                    flash('error', 'This email is already registered as a seller. Please login instead.');
                    redirect('onboarding.php');
                }

                $_SESSION['onboarding_step1'] = [
                    'owner_name' => $ownerName,
                    'email' => $email,
                    'phone' => $phone,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ];
            }

            if (!can_send_otp($pdo, $email)) {
                flash('error', 'Please wait 60 seconds before requesting another OTP.');
                redirect('onboarding.php');
            }

            $otp = create_otp($pdo, $email, $phone, 'seller_verify');
            $sent = send_mail($email, $ownerName, 'TRUNK Seller Verification Code', otp_email_html($otp, $ownerName));
            if ($sent) {
                flash('success', 'A 6-digit verification code has been sent to ' . $email . '.');
            } else {
                flash('error', 'OTP generated, but email delivery failed. Please check SMTP settings or try again.');
            }
            redirect('onboarding.php');
        }

        if ($subAction === 'verify_otp') {
            $s1 = $_SESSION['onboarding_step1'] ?? null;
            $otp = preg_replace('/\D/', '', trim((string) ($_POST['otp'] ?? '')));
            if (!$s1 || strlen($otp) !== 6) {
                flash('error', 'Please enter the 6-digit OTP sent to your email.');
                redirect('onboarding.php');
            }
            if (!verify_otp($pdo, (string) $s1['email'], $otp, 'seller_verify')) {
                flash('error', 'Invalid or expired OTP. Please try again.');
                redirect('onboarding.php');
            }

            $pdo->beginTransaction();
            try {
                $tempBiz = $s1['owner_name'] . "'s Shop";
                $pdo->prepare(
                    'INSERT INTO vendors (business_name, owner_name, phone, status, kyc_status, logo_url)
                     VALUES (?, ?, ?, "pending", "pending", "")'
                )->execute([$tempBiz, $s1['owner_name'], $s1['phone']]);
                $newVid = (int) $pdo->lastInsertId();

                $pdo->prepare('INSERT INTO vendor_users (vendor_id, email, password_hash) VALUES (?, ?, ?)')
                    ->execute([$newVid, $s1['email'], $s1['password_hash']]);

                mark_onboarding_step($pdo, $newVid, 1);
                log_audit('seller', $newVid, 'seller_step1_account', 'Verified email OTP and created pending seller account');
                $pdo->commit();

                session_regenerate_id(true);
                $vuId = (int) $pdo->query('SELECT LAST_INSERT_ID()')->fetchColumn();
                // Fetch exact vendor_user_id
                $vuStmt = $pdo->prepare('SELECT vendor_user_id FROM vendor_users WHERE vendor_id = ? LIMIT 1');
                $vuStmt->execute([$newVid]);
                $_SESSION['vendor_user_id'] = (int) $vuStmt->fetchColumn();
                $_SESSION['vendor_id'] = $newVid;
                $_SESSION['vendor_name'] = $tempBiz;
                $_SESSION['seller_ua_hash'] = hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? 'cli'));
                $_SESSION['seller_last_activity'] = time();
                unset($_SESSION['onboarding_step1']);

                flash('success', 'Email verified! Now complete your shop profile and upload your mandatory shop logo.');
                redirect('onboarding.php?step=2');
            } catch (Throwable $e) {
                $pdo->rollBack();
                error_log('Onboarding step 1 error: ' . $e->getMessage());
                flash('error', 'Could not create seller account. Email may already be registered.');
                redirect('onboarding.php');
            }
        }

        if ($subAction === 'reset_step1') {
            unset($_SESSION['onboarding_step1']);
            redirect('onboarding.php');
        }
    }

    // Steps 2-6 require authenticated seller session
    if ($vid <= 0) {
        flash('error', 'Please complete Step 1 first.');
        redirect('onboarding.php');
    }

    // ---------------------------------------------------------
    // STEP 2: Shop Info + MANDATORY Logo Upload
    // ---------------------------------------------------------
    if ($postStep === 2) {
        $shopName = trim((string) ($_POST['business_name'] ?? ''));
        $shortDesc = trim((string) ($_POST['short_description'] ?? ''));
        $bizType = in_array($_POST['business_type'] ?? '', ['individual', 'business', 'company'], true)
            ? (string) $_POST['business_type']
            : 'individual';
        $estYearRaw = trim((string) ($_POST['established_year'] ?? ''));
        $estYear = ($estYearRaw !== '' && ctype_digit($estYearRaw)) ? (int) $estYearRaw : null;
        $website = trim((string) ($_POST['website_url'] ?? ''));
        $fb = trim((string) ($_POST['social_facebook'] ?? ''));
        $ig = trim((string) ($_POST['social_instagram'] ?? ''));
        $tt = trim((string) ($_POST['social_tiktok'] ?? ''));

        if ($shopName === '') {
            flash('error', 'Shop / Business Name is required.');
            redirect('onboarding.php?step=2');
        }
        if ($estYear !== null && ($estYear < 1900 || $estYear > (int) date('Y'))) {
            flash('error', 'Please enter a valid established year.');
            redirect('onboarding.php?step=2');
        }
        if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) {
            flash('error', 'Website URL must be a valid URL (including https://).');
            redirect('onboarding.php?step=2');
        }

        $logoUrl = (string) ($vendor['logo_url'] ?? '');
        $logoWebp = (string) ($vendor['logo_webp'] ?? '');
        if (!empty($_FILES['logo']['name'])) {
            if (($_FILES['logo']['size'] ?? 0) > 2 * 1024 * 1024) {
                flash('error', 'Shop logo must be 2MB or smaller (JPG, PNG, or WebP).');
                redirect('onboarding.php?step=2');
            }
            try {
                $uploadedLogo = upload_and_optimize_image($_FILES['logo'], 'sellers', 800, 300, 82);
                $logoUrl = $uploadedLogo['path'];
                $logoWebp = $uploadedLogo['thumb'];
                save_seller_doc($pdo, $vid, 'logo', $logoUrl);
            } catch (Throwable $e) {
                flash('error', 'Logo upload failed: ' . $e->getMessage());
                redirect('onboarding.php?step=2');
            }
        }
        if ($logoUrl === '') {
            flash('error', 'A Shop Logo (JPG/PNG/WebP, max 2MB) is mandatory.');
            redirect('onboarding.php?step=2');
        }

        $bannerUrl = (string) ($vendor['banner_url'] ?? '');
        if (!empty($_FILES['banner']['name'])) {
            try {
                $uploadedBanner = upload_and_optimize_image($_FILES['banner'], 'sellers', 1600, 400, 82);
                $bannerUrl = $uploadedBanner['path'];
                save_seller_doc($pdo, $vid, 'banner', $bannerUrl);
            } catch (Throwable $e) {
                flash('error', 'Banner upload failed: ' . $e->getMessage());
                redirect('onboarding.php?step=2');
            }
        }

        $pdo->prepare(
            'UPDATE vendors
             SET business_name = ?, short_description = ?, business_type = ?, established_year = ?,
                 website_url = ?, social_facebook = ?, social_instagram = ?, social_tiktok = ?,
                 logo_url = ?, logo_webp = ?, banner_url = ?
             WHERE vendor_id = ?'
        )->execute([
            $shopName,
            $shortDesc !== '' ? mb_substr($shortDesc, 0, 255) : null,
            $bizType,
            $estYear,
            $website !== '' ? $website : null,
            $fb !== '' ? $fb : null,
            $ig !== '' ? $ig : null,
            $tt !== '' ? $tt : null,
            $logoUrl,
            $logoWebp !== '' ? $logoWebp : null,
            $bannerUrl !== '' ? $bannerUrl : null,
            $vid,
        ]);

        $_SESSION['vendor_name'] = $shopName;
        mark_onboarding_step($pdo, $vid, 2);
        flash('success', 'Shop information & logo saved!');
        redirect('onboarding.php?step=3');
    }

    // ---------------------------------------------------------
    // STEP 3: Categories (Parent -> Children Tree)
    // ---------------------------------------------------------
    if ($postStep === 3) {
        $catIds = array_values(array_unique(array_filter(array_map('intval', $_POST['categories'] ?? []), function ($id) {
            return $id > 0;
        })));
        $catTypes = $_POST['cat_types'] ?? [];

        if (!$catIds) {
            flash('error', 'Please select at least 1 category you want to sell in.');
            redirect('onboarding.php?step=3');
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM vendor_categories WHERE vendor_id = ?')->execute([$vid]);
            $ins = $pdo->prepare('INSERT INTO vendor_categories (vendor_id, category_id, max_products, allowed_type) VALUES (?, ?, 30, ?)');
            foreach ($catIds as $cid) {
                $at = in_array($catTypes[$cid] ?? 'both', ['retail', 'wholesale', 'both'], true)
                    ? (string) $catTypes[$cid]
                    : 'both';
                $ins->execute([$vid, $cid, $at]);
            }
            mark_onboarding_step($pdo, $vid, 3);
            $isReturnedFlow = (($vendor['kyc_stage'] ?? '') === 'returned');
            if ($isReturnedFlow) {
                $nextStage = ((int) ($vendor['kyc_progress'] ?? 0) >= 50) ? 'docs_verified' : 'submitted';
                $pdo->prepare('UPDATE vendors SET kyc_stage = ?, status = "pending", status_reason = NULL WHERE vendor_id = ?')
                    ->execute([$nextStage, $vid]);
                $shopName = (string) ($vendor['business_name'] ?? 'Seller');
                notify_panel('admin', null, 'seller_kyc', 'Seller Updated Categories', "{$shopName} resubmitted selling categories after return.", '/admin/seller-hub.php#pending');
                log_audit('seller', $vid, 'seller_categories_resubmitted', "Resubmitted Step 3 categories after admin return for {$shopName}");
                $pdo->commit();
                $sellerEmail = trim((string) ($vendor['email'] ?? ''));
                unset($_SESSION['vendor_user_id'], $_SESSION['vendor_id'], $_SESSION['vendor_name'], $_SESSION['seller_ua_hash'], $_SESSION['seller_last_activity']);
                $_SESSION['onboarding_submitted'] = [
                    'shop_name' => $shopName,
                    'email' => $sellerEmail,
                    'email_sent' => false,
                ];
                flash('success', 'Updated categories resubmitted for Admin verification!');
                redirect('onboarding.php?submitted=1');
            }
            $pdo->commit();
            flash('success', 'Selling categories saved!');
            redirect('onboarding.php?step=4');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Could not save categories. Please try again.');
            redirect('onboarding.php?step=3');
        }
    }

    // ---------------------------------------------------------
    // STEP 4: Business Details & KYC Documents
    // ---------------------------------------------------------
    if ($postStep === 4) {
        $bizType = in_array($vendor['business_type'] ?? '', ['individual', 'business', 'company'], true)
            ? (string) $vendor['business_type']
            : 'individual';
        $panNo = trim((string) ($_POST['pan_no'] ?? ''));
        $citNo = trim((string) ($_POST['citizenship_no'] ?? ''));
        $regNo = trim((string) ($_POST['registration_no'] ?? ''));
        $vatNo = trim((string) ($_POST['vat_no'] ?? ''));
        $addrLine1 = trim((string) ($_POST['address_line1'] ?? ''));
        $addrCity = trim((string) ($_POST['address_city'] ?? ''));
        $addrProv = trim((string) ($_POST['address_province'] ?? ''));
        $contactPerson = trim((string) ($_POST['contact_person'] ?? ''));
        $contactPhone = preg_replace('/\s+/', '', trim((string) ($_POST['contact_person_phone'] ?? '')));
        $contactRole = trim((string) ($_POST['contact_person_role'] ?? ''));

        $errors = [];
        if ($panNo === '') {
            $errors[] = 'PAN Number is required.';
        }
        if ($bizType === 'individual' && $citNo === '') {
            $errors[] = 'Citizenship Number is required for individual sellers.';
        }
        if ($bizType !== 'individual' && $regNo === '') {
            $errors[] = 'Business / Company Registration Number is required.';
        }
        if ($addrLine1 === '' || $addrCity === '' || $addrProv === '') {
            $errors[] = 'Complete business address (street, city, province) is required.';
        }
        if ($contactPerson === '' || $contactPhone === '') {
            $errors[] = 'Primary contact person name and phone are required.';
        }

        $docFields = [
            'pan' => 'pan_doc',
            'citizenship_front' => 'citizenship_front',
            'citizenship_back' => 'citizenship_back',
            'business_reg' => 'business_reg_doc',
            'vat' => 'vat_cert_doc',
        ];
        $uploadedDocs = $sellerDocs;
        foreach ($docFields as $docType => $inputName) {
            if (!empty($_FILES[$inputName]['name'])) {
                $path = safe_upload_proof($_FILES[$inputName], 'kyc');
                if ($path === null) {
                    $errors[] = 'Invalid file for ' . str_replace('_', ' ', $docType) . ' (JPG/PNG/WebP/PDF max 5MB).';
                } else {
                    $uploadedDocs[$docType] = $path;
                }
            }
        }

        if (empty($uploadedDocs['pan'])) {
            $errors[] = 'PAN document upload is mandatory.';
        }
        if ($bizType === 'individual') {
            if (empty($uploadedDocs['citizenship_front']) || empty($uploadedDocs['citizenship_back'])) {
                $errors[] = 'Both Citizenship Front and Back documents are required for individual sellers.';
            }
        } else {
            if (empty($uploadedDocs['business_reg'])) {
                $errors[] = 'Business / Company Registration certificate is required.';
            }
        }

        if ($errors) {
            foreach ($errors as $err) {
                flash('error', $err);
            }
            redirect('onboarding.php?step=4');
        }

        $pdo->beginTransaction();
        try {
            foreach ($docFields as $docType => $inputName) {
                if (!empty($_FILES[$inputName]['name']) && !empty($uploadedDocs[$docType])) {
                    save_seller_doc($pdo, $vid, $docType, $uploadedDocs[$docType]);
                }
            }

            $pdo->prepare(
                'UPDATE vendors
                 SET pan_no = ?, citizenship_no = ?, registration_no = ?, vat_no = ?, kyc_doc = ?,
                     address_line1 = ?, address_city = ?, address_province = ?,
                     contact_person = ?, contact_person_phone = ?, contact_person_role = ?
                 WHERE vendor_id = ?'
            )->execute([
                $panNo,
                $citNo !== '' ? $citNo : null,
                $regNo !== '' ? $regNo : null,
                $vatNo !== '' ? $vatNo : null,
                $uploadedDocs['pan'],
                $addrLine1,
                $addrCity,
                $addrProv,
                $contactPerson,
                $contactPhone,
                $contactRole !== '' ? $contactRole : null,
                $vid,
            ]);

            $kycSellerType = $bizType === 'individual' ? 'individual' : 'business';
            $addrText = trim($addrLine1 . ', ' . $addrCity . ', ' . $addrProv);
            $pdo->prepare(
                'INSERT INTO seller_kyc
                 (vendor_id, seller_type, citizenship_no, citizenship_front, citizenship_back, company_reg_no, company_reg_doc, vat_no, vat_cert_doc, pan_no, pan_doc, address_text, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "submitted")
                 ON DUPLICATE KEY UPDATE
                   seller_type = VALUES(seller_type),
                   citizenship_no = VALUES(citizenship_no),
                   citizenship_front = COALESCE(VALUES(citizenship_front), citizenship_front),
                   citizenship_back = COALESCE(VALUES(citizenship_back), citizenship_back),
                   company_reg_no = VALUES(company_reg_no),
                   company_reg_doc = COALESCE(VALUES(company_reg_doc), company_reg_doc),
                   vat_no = VALUES(vat_no),
                   vat_cert_doc = COALESCE(VALUES(vat_cert_doc), vat_cert_doc),
                   pan_no = VALUES(pan_no),
                   pan_doc = VALUES(pan_doc),
                   address_text = VALUES(address_text),
                   status = "submitted"'
            )->execute([
                $vid,
                $kycSellerType,
                $citNo !== '' ? $citNo : null,
                $uploadedDocs['citizenship_front'] ?? null,
                $uploadedDocs['citizenship_back'] ?? null,
                $regNo !== '' ? $regNo : null,
                $uploadedDocs['business_reg'] ?? null,
                $vatNo !== '' ? $vatNo : null,
                $uploadedDocs['vat'] ?? null,
                $panNo,
                $uploadedDocs['pan'],
                $addrText,
            ]);

            mark_onboarding_step($pdo, $vid, 4);
            $pdo->commit();
            flash('success', 'Business & KYC documents saved!');
            redirect('onboarding.php?step=5');
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('Onboarding step 4 error: ' . $e->getMessage());
            flash('error', 'Failed to save KYC details.');
            redirect('onboarding.php?step=4');
        }
    }

    // ---------------------------------------------------------
    // STEP 5: Bank Details
    // ---------------------------------------------------------
    if ($postStep === 5) {
        $bankName = trim((string) ($_POST['bank_name'] ?? ''));
        $accName = trim((string) ($_POST['bank_account_name'] ?? ''));
        $accNo = trim((string) ($_POST['bank_account_no'] ?? ''));
        $branch = trim((string) ($_POST['bank_branch'] ?? ''));
        $cips = trim((string) ($_POST['connectips_id'] ?? ''));
        $esewa = trim((string) ($_POST['esewa_id'] ?? ''));

        if ($bankName === '' || $accName === '' || $accNo === '' || $branch === '') {
            flash('error', 'Bank name, account holder name, account number, and branch are required.');
            redirect('onboarding.php?step=5');
        }

        if (!empty($_FILES['bank_statement']['name'])) {
            $bankDoc = safe_upload_proof($_FILES['bank_statement'], 'kyc');
            if ($bankDoc === null) {
                flash('error', 'Invalid bank statement/cheque file (JPG/PNG/WebP/PDF max 5MB).');
                redirect('onboarding.php?step=5');
            }
            save_seller_doc($pdo, $vid, 'bank_statement', $bankDoc);
        }

        $pdo->prepare(
            'UPDATE vendors SET bank_name = ?, bank_account_name = ?, bank_account_no = ?, bank_branch = ?, connectips_id = ?, esewa_id = ? WHERE vendor_id = ?'
        )->execute([$bankName, $accName, $accNo, $branch, $cips !== '' ? $cips : null, $esewa !== '' ? $esewa : null, $vid]);

        $pdo->prepare(
            'UPDATE seller_kyc SET bank_name = ?, bank_account_name = ?, bank_account_no = ?, bank_branch = ? WHERE vendor_id = ?'
        )->execute([$bankName, $accName, $accNo, $branch, $vid]);

        mark_onboarding_step($pdo, $vid, 5);
        flash('success', 'Bank & payout details saved!');
        redirect('onboarding.php?step=6');
    }

    // ---------------------------------------------------------
    // STEP 6: Terms & Agreement
    // ---------------------------------------------------------
    if ($postStep === 6) {
        if (($_POST['accept_terms'] ?? '') !== '1') {
            flash('error', 'You must read and accept the TRUNK Seller Agreement to submit your application.');
            redirect('onboarding.php?step=6');
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO seller_agreement_acceptance (vendor_id, agreement_version, ip_address, user_agent) VALUES (?, "1.0", ?, ?)')
                ->execute([$vid, $_SERVER['REMOTE_ADDR'] ?? null, substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250)]);

            mark_onboarding_step($pdo, $vid, 6);
            $shopName = (string) ($vendor['business_name'] ?? 'New Seller');
            notify_panel('admin', null, 'seller_kyc', 'New Seller Application Submitted', "{$shopName} completed onboarding & KYC for review.", '/admin/seller-hub.php#pending');
            if (is_file(__DIR__ . '/../api/v1/helpers/fcm_helper.php')) {
                require_once __DIR__ . '/../api/v1/helpers/fcm_helper.php';
                @send_fcm_to_role($pdo, 'admin', 'New Seller Application', "{$shopName} completed onboarding & KYC.", ['link' => '/admin/seller-hub.php#pending']);
            }
            log_audit('seller', $vid, 'seller_onboarding_complete', "Completed 6-step onboarding for {$shopName}");
            $pdo->commit();

            $sellerEmail = trim((string) ($vendor['email'] ?? ''));
            if ($sellerEmail === '') {
                $emStmt = $pdo->prepare('SELECT email FROM vendor_users WHERE vendor_id = ? LIMIT 1');
                $emStmt->execute([$vid]);
                $sellerEmail = trim((string) $emStmt->fetchColumn());
            }
            $ownerName = trim((string) ($vendor['owner_name'] ?? 'Seller'));
            $emailSent = false;
            if ($sellerEmail !== '') {
                $emailSent = send_mail(
                    $sellerEmail,
                    $ownerName,
                    'TRUNK Seller Profile Submitted for Review',
                    seller_submitted_email_html($ownerName, $shopName)
                );
            }

            unset($_SESSION['vendor_user_id'], $_SESSION['vendor_id'], $_SESSION['vendor_name']);
            $_SESSION['onboarding_submitted'] = [
                'shop_name' => $shopName,
                'email' => $sellerEmail,
                'email_sent' => $emailSent,
            ];

            flash('success', 'Profile submitted for review! Confirmation sent to your email.');
            redirect('onboarding.php?submitted=1');
        } catch (Throwable $e) {
            $pdo->rollBack();
            flash('error', 'Could not record agreement acceptance.');
            redirect('onboarding.php?step=6');
        }
    }
}

// Prepare data for rendering current step
$stepLabels = [
    1 => 'Account',
    2 => 'Shop Info',
    3 => 'Categories',
    4 => 'Business & KYC',
    5 => 'Bank Details',
    6 => 'Agreement',
];

$completedSteps = [];
if ($vid > 0) {
    $cStmt = $pdo->prepare('SELECT step FROM seller_onboarding_steps WHERE vendor_id = ?');
    $cStmt->execute([$vid]);
    $completedSteps = array_map('intval', $cStmt->fetchAll(PDO::FETCH_COLUMN));
}

// Category tree for Step 3
$catTree = [];
$orphanCats = [];
$assignedCats = [];
if ($step === 3 && $vid > 0) {
    $allCats = $pdo->query('SELECT category_id, parent_id, level, name, category_type, is_seasonal FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC')->fetchAll();
    $byId = [];
    foreach ($allCats as $c) {
        $c['children'] = [];
        $byId[(int) $c['category_id']] = $c;
    }
    foreach ($byId as $cid => &$c) {
        $pid = (int) ($c['parent_id'] ?? 0);
        if ($pid > 0 && isset($byId[$pid])) {
            $byId[$pid]['children'][] = &$c;
        }
    }
    unset($c);
    foreach ($byId as $cid => $c) {
        $pid = (int) ($c['parent_id'] ?? 0);
        if ($pid === 0) {
            $catTree[] = $c;
        } elseif (!isset($byId[$pid])) {
            $orphanCats[] = $c;
        }
    }
    $aStmt = $pdo->prepare('SELECT category_id, allowed_type FROM vendor_categories WHERE vendor_id = ?');
    $aStmt->execute([$vid]);
    foreach ($aStmt->fetchAll() as $ar) {
        $assignedCats[(int) $ar['category_id']] = (string) $ar['allowed_type'];
    }
}

$nepalProvinces = ['Koshi', 'Madhesh', 'Bagmati', 'Gandaki', 'Lumbini', 'Karnali', 'Sudurpashchim'];

$submittedInfo = $_SESSION['onboarding_submitted'] ?? null;
$isSubmittedView = isset($_GET['submitted']);
if ($isSubmittedView && !$submittedInfo) {
    $submittedInfo = [
        'shop_name' => 'Your Seller Shop',
        'email' => '',
        'email_sent' => true,
    ];
}

$pageTitle = $isSubmittedView
    ? 'Profile Submitted for Review — TRUNK'
    : 'Seller Onboarding (Step ' . $step . ' of 6) — TRUNK';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4 py-md-5">
  <div class="container-fluid px-3 px-lg-4" style="max-width:960px;">
    <?php if ($isSubmittedView): ?>
      <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm text-center mx-auto" style="max-width:640px;">
        <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-success bg-opacity-10 text-success mb-3" style="width:72px;height:72px;font-size:2rem;">
          <i class="bi bi-hourglass-split"></i>
        </div>
        <div class="small fw-bold text-uppercase mb-1" style="color:var(--trunk-emerald);letter-spacing:.12em;">Application Received</div>
        <h1 class="h3 fw-bold mb-2">Profile Submitted for Review</h1>
        <p class="text-muted mb-3">
          <strong><?= e((string) ($submittedInfo['shop_name'] ?? 'Your Seller Shop')) ?></strong> has completed all onboarding &amp; KYC steps.
          Your account is currently <strong>Pending Admin Review</strong>.
        </p>
        <?php if (!empty($submittedInfo['email'])): ?>
          <div class="alert alert-success rounded-4 border-0 text-start small mb-4">
            <i class="bi bi-envelope-check-fill me-2"></i>
            <?php if (!empty($submittedInfo['email_sent'])): ?>
              A confirmation email has been sent to <strong><?= e((string) $submittedInfo['email']) ?></strong>.
            <?php else: ?>
              Your application for <strong><?= e((string) $submittedInfo['email']) ?></strong> has been queued for review.
            <?php endif; ?>
            Once our compliance team approves your KYC, you can sign in to the Seller Portal.
          </div>
        <?php endif; ?>
        <div class="d-flex flex-wrap justify-content-center gap-2">
          <a href="../index.php" class="btn btn-trunk rounded-pill px-4">Back to Storefront</a>
          <a href="login.php" class="btn btn-trunk-outline rounded-pill px-4">Seller Login</a>
        </div>
      </div>
    <?php else: ?>
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Seller Onboarding Wizard</div>
      <h1 class="h2 fw-bold mb-1">Become a <span class="text-trunk-gradient">TRUNK Seller</span></h1>
      <p class="small text-muted mb-0">Complete all 6 steps below. Your shop logo, KYC documents, and bank details are verified under Nepal Law.</p>
      <?php if ($vid > 0 && $vendor):
        $createdTs = strtotime((string) ($vendor['created_at'] ?? 'now'));
        $secsLeft = max(0, ($createdTs + 86400) - time());
        $hrsLeft = (int) floor($secsLeft / 3600);
        $minsLeft = (int) floor(($secsLeft % 3600) / 60);
      ?>
        <div class="alert alert-info border-0 rounded-4 d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 mb-0 small py-2 px-3">
          <span>
            <i class="bi bi-shield-check me-1"></i>
            <strong>Onboarding ID: #<?= $vid ?></strong> &middot; Progress saved automatically.
            You can resume via Seller Login anytime within 24 hours.
          </span>
          <span class="badge bg-primary rounded-pill">
            <i class="bi bi-clock me-1"></i><?= $hrsLeft ?>h <?= $minsLeft ?>m left (24h limit)
          </span>
        </div>
      <?php endif; ?>
    </div>

    <!-- Stepper -->
    <div class="bg-white border rounded-4 p-3 mb-4 shadow-sm">
      <div class="row g-2 text-center">
        <?php foreach ($stepLabels as $sNum => $sLabel):
          $isDone = in_array($sNum, $completedSteps, true);
          $isCurrent = $sNum === $step;
          $canClick = $vid > 0 && $sNum >= 2 && ($isDone || $sNum <= $step);
        ?>
          <div class="col-4 col-md-2">
            <?php if ($canClick): ?><a href="onboarding.php?step=<?= $sNum ?>" class="text-decoration-none"><?php endif; ?>
              <div class="p-2 rounded-3 border <?= $isCurrent ? 'border-success bg-success bg-opacity-10' : ($isDone ? 'border-success-subtle bg-light' : 'border-light') ?>">
                <div class="fw-bold small <?= $isCurrent || $isDone ? 'text-success' : 'text-muted' ?>">
                  <?php if ($isDone && !$isCurrent): ?><i class="bi bi-check-circle-fill me-1"></i><?php else: ?><?= $sNum ?>. <?php endif; ?>
                  <?= e($sLabel) ?>
                </div>
              </div>
            <?php if ($canClick): ?></a><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="bg-white border rounded-4 p-4 p-md-5 shadow-sm">
      <?php if ($step === 1): ?>
        <?php $s1Pending = $_SESSION['onboarding_step1'] ?? null; ?>
        <?php if (!$s1Pending): ?>
          <h2 class="h5 fw-bold mb-3">Step 1: Create Your Seller Account</h2>
          <form method="post" action="onboarding.php" class="row g-3">
            <?= csrf_field() ?>
            <input type="hidden" name="step" value="1">
            <input type="hidden" name="sub_action" value="send_otp">
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Owner Full Name *</label>
              <input type="text" name="owner_name" class="form-control rounded-3" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Login Email *</label>
              <input type="email" name="email" class="form-control rounded-3" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Mobile Number (98XXXXXXXX) *</label>
              <input type="tel" name="phone" pattern="98[0-9]{8}" placeholder="98XXXXXXXX" class="form-control rounded-3" required>
            </div>
            <div class="col-md-6"></div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Password (min 8 characters) *</label>
              <input type="password" name="password" minlength="8" class="form-control rounded-3" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Confirm Password *</label>
              <input type="password" name="password_confirm" minlength="8" class="form-control rounded-3" required>
            </div>
            <div class="col-12 pt-2 d-flex justify-content-between align-items-center">
              <span class="small text-muted">Already registered? <a href="login.php">Sign in</a></span>
              <button type="submit" class="btn btn-trunk px-4">Send Verification OTP <i class="bi bi-arrow-right ms-1"></i></button>
            </div>
          </form>
        <?php else: ?>
          <h2 class="h5 fw-bold mb-2">Step 1: Verify Your Email</h2>
          <p class="small text-muted mb-4">Enter the 6-digit OTP sent to <strong><?= e((string) $s1Pending['email']) ?></strong>.</p>
          <form method="post" action="onboarding.php" class="row g-3" style="max-width:420px;">
            <?= csrf_field() ?>
            <input type="hidden" name="step" value="1">
            <input type="hidden" name="sub_action" value="verify_otp">
            <div class="col-12">
              <label class="form-label small fw-semibold">6-Digit OTP *</label>
              <input type="text" name="otp" maxlength="6" pattern="[0-9]{6}" class="form-control form-control-lg text-center fw-bold rounded-3" placeholder="000000" required>
            </div>
            <div class="col-12 d-flex gap-2">
              <button type="submit" class="btn btn-trunk flex-grow-1">Verify &amp; Continue</button>
            </div>
          </form>
          <div class="d-flex gap-3 mt-3">
            <form method="post" action="onboarding.php" class="m-0">
              <?= csrf_field() ?>
              <input type="hidden" name="step" value="1">
              <input type="hidden" name="sub_action" value="resend_otp">
              <button type="submit" class="btn btn-link btn-sm p-0">Resend OTP</button>
            </form>
            <form method="post" action="onboarding.php" class="m-0">
              <?= csrf_field() ?>
              <input type="hidden" name="step" value="1">
              <input type="hidden" name="sub_action" value="reset_step1">
              <button type="submit" class="btn btn-link btn-sm p-0 text-muted">Change Email</button>
            </form>
          </div>
        <?php endif; ?>

      <?php elseif ($step === 2): ?>
        <h2 class="h5 fw-bold mb-3">Step 2: Shop Information &amp; Mandatory Logo</h2>
        <form method="post" action="onboarding.php" enctype="multipart/form-data" class="row g-3">
          <?= csrf_field() ?>
          <input type="hidden" name="step" value="2">
          <div class="col-md-8">
            <label class="form-label small fw-semibold">Shop / Business Name *</label>
            <input type="text" name="business_name" value="<?= e((string) ($vendor['business_name'] ?? '')) ?>" class="form-control rounded-3" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Business Type *</label>
            <select name="business_type" class="form-select rounded-3">
              <?php $bt = (string) ($vendor['business_type'] ?? 'individual'); ?>
              <option value="individual" <?= $bt === 'individual' ? 'selected' : '' ?>>Individual</option>
              <option value="business" <?= $bt === 'business' ? 'selected' : '' ?>>Sole Proprietorship / Business</option>
              <option value="company" <?= $bt === 'company' ? 'selected' : '' ?>>Pvt. Ltd. / Company</option>
            </select>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Short Description</label>
            <input type="text" name="short_description" maxlength="255" value="<?= e((string) ($vendor['short_description'] ?? '')) ?>" placeholder="What does your shop specialize in?" class="form-control rounded-3">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Shop Logo (JPG/PNG/WebP, max 2MB) *</label>
            <?php if (!empty($vendor['logo_url'])): ?>
              <div class="mb-2 d-flex align-items-center gap-2">
                <img src="../<?= e((string) $vendor['logo_url']) ?>" alt="Logo" class="rounded-3 border" style="width:56px;height:56px;object-fit:cover;">
                <span class="small text-success fw-semibold"><i class="bi bi-check-circle me-1"></i>Logo uploaded (upload below to replace)</span>
              </div>
            <?php endif; ?>
            <input type="file" name="logo" accept=".jpg,.jpeg,.png,.webp" class="form-control rounded-3" <?= empty($vendor['logo_url']) ? 'required' : '' ?>>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Shop Banner (Optional, JPG/PNG/WebP)</label>
            <?php if (!empty($vendor['banner_url'])): ?>
              <div class="mb-2">
                <img src="../<?= e((string) $vendor['banner_url']) ?>" alt="Banner" class="rounded-3 border" style="height:56px;width:120px;object-fit:cover;">
              </div>
            <?php endif; ?>
            <input type="file" name="banner" accept=".jpg,.jpeg,.png,.webp" class="form-control rounded-3">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Established Year</label>
            <input type="number" name="established_year" min="1900" max="<?= date('Y') ?>" value="<?= e((string) ($vendor['established_year'] ?? '')) ?>" class="form-control rounded-3">
          </div>
          <div class="col-md-8">
            <label class="form-label small fw-semibold">Website URL</label>
            <input type="url" name="website_url" value="<?= e((string) ($vendor['website_url'] ?? '')) ?>" placeholder="https://..." class="form-control rounded-3">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Facebook URL / Handle</label>
            <input type="text" name="social_facebook" value="<?= e((string) ($vendor['social_facebook'] ?? '')) ?>" class="form-control rounded-3">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Instagram URL / Handle</label>
            <input type="text" name="social_instagram" value="<?= e((string) ($vendor['social_instagram'] ?? '')) ?>" class="form-control rounded-3">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">TikTok URL / Handle</label>
            <input type="text" name="social_tiktok" value="<?= e((string) ($vendor['social_tiktok'] ?? '')) ?>" class="form-control rounded-3">
          </div>
          <div class="col-12 pt-2 d-flex justify-content-end">
            <button type="submit" class="btn btn-trunk px-4">Save &amp; Continue <i class="bi bi-arrow-right ms-1"></i></button>
          </div>
        </form>

      <?php elseif ($step === 3): ?>
        <h2 class="h5 fw-bold mb-2">Step 3: Select Selling Categories</h2>
        <p class="small text-muted mb-3">Choose categories that match your PAN and business registration (Retail, Wholesale, or Both).</p>
        <?php if (($vendor['kyc_stage'] ?? '') === 'returned' && !empty($vendor['status_reason'])): ?>
          <div class="alert alert-warning rounded-4 border-0 mb-3 small">
            <strong><i class="bi bi-exclamation-triangle-fill me-1"></i>Returned by Admin:</strong>
            <?= e((string) $vendor['status_reason']) ?>
          </div>
        <?php endif; ?>
        <form method="post" action="onboarding.php">
          <?= csrf_field() ?>
          <input type="hidden" name="step" value="3">
          <div class="d-grid gap-3">
            <?php foreach (array_merge($catTree, $orphanCats) as $parent):
              $pcid = (int) $parent['category_id'];
              $pChecked = isset($assignedCats[$pcid]);
              $pType = $assignedCats[$pcid] ?? 'both';
            ?>
              <div class="border rounded-4 p-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                  <label class="form-check m-0 fw-bold">
                    <input type="checkbox" name="categories[]" value="<?= $pcid ?>" class="form-check-input" <?= $pChecked ? 'checked' : '' ?>>
                    <span><?= e((string) $parent['name']) ?></span>
                    <?php if (!empty($parent['is_seasonal'])): ?><span class="badge bg-warning text-dark ms-1">Seasonal</span><?php endif; ?>
                    <?php if (($parent['category_type'] ?? '') === 'wholesale'): ?><span class="badge bg-info text-dark ms-1">Wholesale</span><?php endif; ?>
                  </label>
                  <select name="cat_types[<?= $pcid ?>]" class="form-select form-select-sm w-auto rounded-3">
                    <option value="both" <?= $pType === 'both' ? 'selected' : '' ?>>Retail &amp; Wholesale</option>
                    <option value="retail" <?= $pType === 'retail' ? 'selected' : '' ?>>Retail Only</option>
                    <option value="wholesale" <?= $pType === 'wholesale' ? 'selected' : '' ?>>Wholesale Only</option>
                  </select>
                </div>
                <?php if (!empty($parent['children'])): ?>
                  <div class="row g-2 mt-2 ps-4">
                    <?php foreach ($parent['children'] as $child):
                      $ccid = (int) $child['category_id'];
                      $cChecked = isset($assignedCats[$ccid]);
                      $cType = $assignedCats[$ccid] ?? 'both';
                    ?>
                      <div class="col-md-6">
                        <div class="border rounded-3 p-2 bg-light">
                          <div class="d-flex justify-content-between align-items-center">
                            <label class="form-check m-0 small fw-semibold">
                              <input type="checkbox" name="categories[]" value="<?= $ccid ?>" class="form-check-input" <?= $cChecked ? 'checked' : '' ?>>
                              <span><?= e((string) $child['name']) ?></span>
                            </label>
                            <select name="cat_types[<?= $ccid ?>]" class="form-select form-select-sm w-auto py-0">
                              <option value="both" <?= $cType === 'both' ? 'selected' : '' ?>>Both</option>
                              <option value="retail" <?= $cType === 'retail' ? 'selected' : '' ?>>Retail</option>
                              <option value="wholesale" <?= $cType === 'wholesale' ? 'selected' : '' ?>>Wholesale</option>
                            </select>
                          </div>
                          <?php if (!empty($child['children'])): ?>
                            <div class="d-flex flex-wrap gap-2 mt-2 ps-3 border-start">
                              <?php foreach ($child['children'] as $gchild):
                                $gcid = (int) $gchild['category_id'];
                                $gChecked = isset($assignedCats[$gcid]);
                              ?>
                                <label class="form-check m-0" style="font-size:12px;">
                                  <input type="checkbox" name="categories[]" value="<?= $gcid ?>" class="form-check-input" <?= $gChecked ? 'checked' : '' ?>>
                                  <span><?= e((string) $gchild['name']) ?></span>
                                </label>
                              <?php endforeach; ?>
                            </div>
                          <?php endif; ?>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="d-flex justify-content-between pt-4">
            <a href="onboarding.php?step=2" class="btn btn-trunk-outline">&larr; Back</a>
            <button type="submit" class="btn btn-trunk px-4">Save &amp; Continue <i class="bi bi-arrow-right ms-1"></i></button>
          </div>
        </form>

      <?php elseif ($step === 4): ?>
        <?php $bt = (string) ($vendor['business_type'] ?? 'individual'); ?>
        <h2 class="h5 fw-bold mb-2">Step 4: Business Details &amp; KYC Documents</h2>
        <p class="small text-muted mb-4">Account type: <span class="badge bg-light text-dark border text-uppercase"><?= e($bt) ?></span> (change in <a href="onboarding.php?step=2">Step 2</a> if needed).</p>
        <form method="post" action="onboarding.php" enctype="multipart/form-data" class="row g-3">
          <?= csrf_field() ?>
          <input type="hidden" name="step" value="4">

          <?php if ($bt === 'individual'): ?>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">Citizenship No. *</label>
              <input type="text" name="citizenship_no" value="<?= e((string) ($vendor['citizenship_no'] ?? '')) ?>" class="form-control rounded-3" required>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">PAN No. *</label>
              <input type="text" name="pan_no" value="<?= e((string) ($vendor['pan_no'] ?? '')) ?>" class="form-control rounded-3" required>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Citizenship Front * <?= !empty($sellerDocs['citizenship_front']) ? '<span class="text-success">(Uploaded)</span>' : '' ?></label>
              <input type="file" name="citizenship_front" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3" <?= empty($sellerDocs['citizenship_front']) ? 'required' : '' ?>>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Citizenship Back * <?= !empty($sellerDocs['citizenship_back']) ? '<span class="text-success">(Uploaded)</span>' : '' ?></label>
              <input type="file" name="citizenship_back" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3" <?= empty($sellerDocs['citizenship_back']) ? 'required' : '' ?>>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">PAN Card Doc * <?= !empty($sellerDocs['pan']) ? '<span class="text-success">(Uploaded)</span>' : '' ?></label>
              <input type="file" name="pan_doc" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3" <?= empty($sellerDocs['pan']) ? 'required' : '' ?>>
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">VAT No. (Optional — if Sole Proprietor is VAT Registered)</label>
              <input type="text" name="vat_no" value="<?= e((string) ($vendor['vat_no'] ?? '')) ?>" placeholder="9-digit VAT No (optional)" class="form-control rounded-3">
            </div>
            <div class="col-md-6">
              <label class="form-label small fw-semibold">VAT Certificate (Optional) <?= !empty($sellerDocs['vat']) ? '<span class="text-success">(Uploaded)</span>' : '' ?></label>
              <input type="file" name="vat_cert_doc" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3">
            </div>
          <?php else: ?>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Company / Business Reg. No. *</label>
              <input type="text" name="registration_no" value="<?= e((string) ($vendor['registration_no'] ?? '')) ?>" class="form-control rounded-3" required>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">PAN No. *</label>
              <input type="text" name="pan_no" value="<?= e((string) ($vendor['pan_no'] ?? '')) ?>" class="form-control rounded-3" required>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">VAT No. (Optional)</label>
              <input type="text" name="vat_no" value="<?= e((string) ($vendor['vat_no'] ?? '')) ?>" class="form-control rounded-3">
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">Registration Certificate * <?= !empty($sellerDocs['business_reg']) ? '<span class="text-success">(Uploaded)</span>' : '' ?></label>
              <input type="file" name="business_reg_doc" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3" <?= empty($sellerDocs['business_reg']) ? 'required' : '' ?>>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">PAN Document * <?= !empty($sellerDocs['pan']) ? '<span class="text-success">(Uploaded)</span>' : '' ?></label>
              <input type="file" name="pan_doc" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3" <?= empty($sellerDocs['pan']) ? 'required' : '' ?>>
            </div>
            <div class="col-md-4">
              <label class="form-label small fw-semibold">VAT Certificate (Optional) <?= !empty($sellerDocs['vat']) ? '<span class="text-success">(Uploaded)</span>' : '' ?></label>
              <input type="file" name="vat_cert_doc" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3">
            </div>
          <?php endif; ?>

          <div class="col-12 border-top pt-3 mt-2"><h3 class="h6 fw-bold mb-0">Business Address &amp; Contact Person</h3></div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Address Line 1 *</label>
            <input type="text" name="address_line1" value="<?= e((string) ($vendor['address_line1'] ?? '')) ?>" class="form-control rounded-3" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">City / Municipality *</label>
            <input type="text" name="address_city" value="<?= e((string) ($vendor['address_city'] ?? '')) ?>" class="form-control rounded-3" required>
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Province *</label>
            <select name="address_province" class="form-select rounded-3" required>
              <option value="">Select Province</option>
              <?php foreach ($nepalProvinces as $prov): ?>
                <option value="<?= e($prov) ?>" <?= ($vendor['address_province'] ?? '') === $prov ? 'selected' : '' ?>><?= e($prov) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Contact Person Name *</label>
            <input type="text" name="contact_person" value="<?= e((string) ($vendor['contact_person'] ?? $vendor['owner_name'] ?? '')) ?>" class="form-control rounded-3" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Contact Person Phone *</label>
            <input type="tel" name="contact_person_phone" value="<?= e((string) ($vendor['contact_person_phone'] ?? $vendor['phone'] ?? '')) ?>" class="form-control rounded-3" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Role / Designation</label>
            <input type="text" name="contact_person_role" value="<?= e((string) ($vendor['contact_person_role'] ?? 'Owner')) ?>" class="form-control rounded-3">
          </div>
          <div class="col-12 d-flex justify-content-between pt-2">
            <a href="onboarding.php?step=3" class="btn btn-trunk-outline">&larr; Back</a>
            <button type="submit" class="btn btn-trunk px-4">Save &amp; Continue <i class="bi bi-arrow-right ms-1"></i></button>
          </div>
        </form>

      <?php elseif ($step === 5): ?>
        <h2 class="h5 fw-bold mb-2">Step 5: Bank &amp; Payout Details</h2>
        <p class="small text-muted mb-4">All seller settlements are transferred directly to your verified Nepal bank account.</p>
        <form method="post" action="onboarding.php" enctype="multipart/form-data" class="row g-3">
          <?= csrf_field() ?>
          <input type="hidden" name="step" value="5">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Bank Name *</label>
            <input type="text" name="bank_name" value="<?= e((string) ($vendor['bank_name'] ?? '')) ?>" class="form-control rounded-3" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Account Holder Name *</label>
            <input type="text" name="bank_account_name" value="<?= e((string) ($vendor['bank_account_name'] ?? '')) ?>" class="form-control rounded-3" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Bank Account Number *</label>
            <input type="text" name="bank_account_no" value="<?= e((string) ($vendor['bank_account_no'] ?? '')) ?>" class="form-control rounded-3" required>
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Branch *</label>
            <input type="text" name="bank_branch" value="<?= e((string) ($vendor['bank_branch'] ?? '')) ?>" class="form-control rounded-3" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">ConnectIPS ID (Optional)</label>
            <input type="text" name="connectips_id" value="<?= e((string) ($vendor['connectips_id'] ?? '')) ?>" class="form-control rounded-3">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">eSewa ID (Optional)</label>
            <input type="text" name="esewa_id" value="<?= e((string) ($vendor['esewa_id'] ?? '')) ?>" class="form-control rounded-3">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Bank Statement / Cheque Photo (Optional) <?= !empty($sellerDocs['bank_statement']) ? '<span class="text-success">(Uploaded)</span>' : '' ?></label>
            <input type="file" name="bank_statement" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control rounded-3">
          </div>
          <div class="col-12 d-flex justify-content-between pt-2">
            <a href="onboarding.php?step=4" class="btn btn-trunk-outline">&larr; Back</a>
            <button type="submit" class="btn btn-trunk px-4">Save &amp; Continue <i class="bi bi-arrow-right ms-1"></i></button>
          </div>
        </form>

      <?php else: ?>
        <h2 class="h5 fw-bold mb-2">Step 6: Terms &amp; Seller Agreement</h2>
        <p class="small text-muted mb-3">Review the summary below and accept the <a href="../legal/seller-agreement.php" target="_blank" rel="noopener" class="fw-semibold">Full TRUNK Seller Agreement (v1.0)</a>.</p>
        <div class="border rounded-3 p-3 bg-light small mb-3" style="max-height:220px;overflow-y:auto;line-height:1.7;">
          <p class="fw-bold mb-1">1. Eligibility &amp; Nepal Law KYC</p>
          <p>Sellers must be Nepali citizens or legally registered businesses in Nepal and submit valid PAN, Citizenship or Company Registration, and verified bank account details under the Inland Revenue Act, 2074.</p>
          <p class="fw-bold mb-1">2. Category Assignment &amp; Product Approval</p>
          <p>Sellers may only list products within admin-assigned categories and retail/wholesale limits. New products require admin approval before going live.</p>
          <p class="fw-bold mb-1">3. Commissions &amp; Settlements</p>
          <p>Category-wise platform commissions apply on delivered orders. TRUNK settles net earnings via verified Bank Transfer, ConnectIPS, eSewa, or Cheque with uploaded proof.</p>
          <p class="fw-bold mb-1">4. Prohibited Items</p>
          <p class="mb-0">Counterfeit goods, illegal items, weapons, and expired cosmetics are strictly prohibited and result in immediate suspension.</p>
        </div>
        <form method="post" action="onboarding.php">
          <?= csrf_field() ?>
          <input type="hidden" name="step" value="6">
          <div class="form-check mb-4">
            <input type="checkbox" name="accept_terms" value="1" id="acceptTermsChk" class="form-check-input" required>
            <label for="acceptTermsChk" class="form-check-label small fw-semibold">
              I have read and agree to the <a href="../legal/seller-agreement.php" target="_blank" rel="noopener">TRUNK Seller Agreement (v1.0)</a>.
            </label>
          </div>
          <div class="d-flex justify-content-between">
            <a href="onboarding.php?step=5" class="btn btn-trunk-outline">&larr; Back</a>
            <button type="submit" class="btn btn-trunk px-4">Submit Application <i class="bi bi-check2-circle ms-1"></i></button>
          </div>
        </form>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
