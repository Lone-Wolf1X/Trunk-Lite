<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/otp_helper.php';
require_once dirname(__DIR__, 3) . '/includes/mail_helper.php';
require_once dirname(__DIR__, 3) . '/includes/email_templates.php';
require_once dirname(__DIR__, 3) . '/includes/security_helper.php';

class AuthController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function register(): void
    {
        $data = get_json_input();
        $mobile = trim((string)($data['mobile'] ?? $data['phone'] ?? ''));
        $name = trim((string)($data['name'] ?? $data['full_name'] ?? ''));
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');

        $errors = [];
        if ($name === '') {
            $errors['name'] = 'name is required.';
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Valid email is required.';
        }
        if (!preg_match('/^98\d{8}$/', $mobile)) {
            $errors['mobile'] = 'Mobile must be 10 digits starting with 98.';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $dup = $this->pdo->prepare('SELECT customer_id, email, phone FROM customers WHERE email = ? OR phone = ? LIMIT 1');
        $dup->execute([$email, $mobile]);
        if ($existing = $dup->fetch(PDO::FETCH_ASSOC)) {
            $msg = strtolower((string)$existing['email']) === $email
                ? 'Email is already registered.'
                : 'This mobile number is already registered.';
            json_error($msg, 409);
        }

        $hash = hash_password_strong($password);
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO customers (full_name, email, phone, password_hash, email_verified_at, is_active)
                 VALUES (?, ?, ?, ?, NULL, 1)'
            );
            $stmt->execute([$name, $email, $mobile, $hash]);
            $customerId = (int)$this->pdo->lastInsertId();
        } catch (PDOException $e) {
            if ((string)$e->getCode() === '23000') {
                json_error('Email or mobile number is already registered.', 409);
            }
            throw $e;
        }

        $cfg = jwt_config();
        $token = encode_token(['sub' => $customerId, 'role' => 'customer'], (int)$cfg['expiry_customer']);
        $refresh = issue_refresh_token($this->pdo, $customerId, 'customer');

        json_response([
            'ok'            => true,
            'token'         => $token,
            'refresh_token' => $refresh,
            'customer'      => [
                'id'     => $customerId,
                'name'   => $name,
                'email'  => $email,
                'mobile' => $mobile,
            ],
        ], 201);
    }

    public function login(): void
    {
        $data = get_json_input();
        $identifier = trim((string)($data['identifier'] ?? $data['email'] ?? $data['mobile'] ?? ''));
        $password = (string)($data['password'] ?? '');

        $errors = [];
        if ($identifier === '') {
            $errors['identifier'] = 'Email or mobile is required.';
        }
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $lookupEmail = strtolower($identifier);
        $stmt = $this->pdo->prepare(
            'SELECT customer_id, full_name, email, phone, password_hash, is_active
             FROM customers
             WHERE (email = ? OR phone = ?) AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([$lookupEmail, $identifier]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        $customerId = (int)($customer['customer_id'] ?? 0);
        if (!$customer || !(int)$customer['is_active'] || empty($customer['password_hash']) || !verify_and_upgrade_password($this->pdo, $password, (string)$customer['password_hash'], 'customers', 'customer_id', $customerId)) {
            json_error('Invalid credentials.', 401);
        }
        $cfg = jwt_config();
        $token = encode_token(['sub' => $customerId, 'role' => 'customer'], (int)$cfg['expiry_customer']);
        $refresh = issue_refresh_token($this->pdo, $customerId, 'customer');

        json_response([
            'ok'            => true,
            'token'         => $token,
            'refresh_token' => $refresh,
            'customer'      => [
                'id'     => $customerId,
                'name'   => $customer['full_name'],
                'email'  => $customer['email'],
                'mobile' => $customer['phone'],
            ],
        ]);
    }

    public function googleLogin(): void
    {
        $data = get_json_input();
        $idToken = trim((string) ($data['id_token'] ?? $data['google_id_token'] ?? ''));
        if ($idToken === '') {
            json_error('Google id_token is required.', 422, ['id_token' => 'id_token is required.']);
        }

        $ctx = stream_context_create([
            'http' => [
                'method'        => 'GET',
                'timeout'       => 6,
                'ignore_errors' => true,
            ],
        ]);
        $raw = @file_get_contents('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken), false, $ctx);
        $info = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($info) || empty($info['email'])) {
            json_error('Invalid or expired Google token.', 401);
        }

        $emailVerified = ($info['email_verified'] ?? false) === true || ($info['email_verified'] ?? '') === 'true';
        $aud = (string) ($info['aud'] ?? '');
        if (!$emailVerified || ($aud !== '' && strpos($aud, '610499213867-') !== 0)) {
            json_error('Google account verification failed.', 401);
        }

        $email = strtolower(trim((string) $info['email']));
        $name = trim((string) ($info['name'] ?? explode('@', $email)[0]));
        if ($name === '') {
            $name = 'TRUNK Customer';
        }

        $stmt = $this->pdo->prepare(
            'SELECT customer_id, full_name, email, phone, is_active
             FROM customers WHERE email = ? AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([$email]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($customer) {
            if (!(int) $customer['is_active']) {
                json_error('Account is disabled. Please contact support.', 403);
            }
            $customerId = (int) $customer['customer_id'];
            $this->pdo->prepare('UPDATE customers SET email_verified_at = COALESCE(email_verified_at, NOW()) WHERE customer_id = ?')
                ->execute([$customerId]);
            $name = (string) $customer['full_name'];
            $mobile = $customer['phone'];
        } else {
            $ins = $this->pdo->prepare(
                'INSERT INTO customers (full_name, email, phone, password_hash, email_verified_at, is_active)
                 VALUES (?, ?, NULL, NULL, NOW(), 1)'
            );
            $ins->execute([$name, $email]);
            $customerId = (int) $this->pdo->lastInsertId();
            $mobile = null;
        }

        $cfg = jwt_config();
        $token = encode_token(['sub' => $customerId, 'role' => 'customer'], (int) $cfg['expiry_customer']);
        $refresh = issue_refresh_token($this->pdo, $customerId, 'customer');

        json_response([
            'ok'            => true,
            'token'         => $token,
            'refresh_token' => $refresh,
            'customer'      => [
                'id'     => $customerId,
                'name'   => $name,
                'email'  => $email,
                'mobile' => $mobile,
            ],
        ]);
    }

    public function sendOtp(): void
    {
        $data = get_json_input();
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $purpose = trim((string)($data['purpose'] ?? 'email_verify'));

        $errors = [];
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Valid email is required.';
        }
        if (!in_array($purpose, ['email_verify', 'password_reset'], true)) {
            $errors['purpose'] = 'Invalid purpose.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $limit = can_send_otp_detailed($this->pdo, $email);
        if (!$limit['allowed']) {
            if (!empty($limit['retry_after'])) {
                header('Retry-After: ' . (int) $limit['retry_after']);
            }
            json_response([
                'ok'          => false,
                'message'     => $limit['message'],
                'retry_after' => (int) ($limit['retry_after'] ?? 60),
            ], 429);
        }

        $otp = create_otp($this->pdo, $email, null, $purpose);
        $sent = send_mail(
            $email,
            'Customer',
            'Your TRUNK Verification Code',
            otp_email_html($otp, 'Customer'),
            otp_email_text($otp, 'Customer')
        );

        if (!$sent) {
            json_error('Failed to send OTP email. Please try again.', 500);
        }

        json_response([
            'ok'             => true,
            'message'        => 'OTP sent',
            'expires_in'     => OTP_VALIDITY_SECONDS,
            'resend_in'      => OTP_RESEND_COOLDOWN,
            'expires_at_utc' => otp_utc_now(OTP_VALIDITY_SECONDS),
        ]);
    }

    public function verifyOtp(): void
    {
        $data = get_json_input();
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $otp = preg_replace('/\D/', '', trim((string)($data['otp'] ?? '')));
        $purpose = trim((string)($data['purpose'] ?? 'email_verify'));

        $errors = [];
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Valid email is required.';
        }
        if (!preg_match('/^\d{6}$/', $otp)) {
            $errors['otp'] = '6-digit OTP is required.';
        }
        if (!in_array($purpose, ['email_verify', 'password_reset'], true)) {
            $errors['purpose'] = 'Invalid purpose.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $vRes = verify_otp_detailed($this->pdo, $email, $otp, $purpose, true);
        if (!$vRes['ok']) {
            $status = ($vRes['code'] ?? '') === 'locked' ? 429 : 400;
            json_response([
                'ok'                 => false,
                'message'            => $vRes['message'],
                'code'               => $vRes['code'],
                'remaining_attempts' => (int) ($vRes['remaining_attempts'] ?? 0),
            ], $status);
        }

        $vToken = issue_otp_verification_token((int) $vRes['otp_id'], $email, $purpose);
        json_response([
            'ok'                 => true,
            'verified'           => true,
            'verification_token' => $vToken,
        ]);
    }

    public function setPassword(): void
    {
        $data = get_json_input();
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $otp = preg_replace('/\D/', '', trim((string)($data['otp'] ?? '')));
        $verificationToken = trim((string)($data['verification_token'] ?? ''));
        $password = (string)($data['password'] ?? '');
        $purpose = trim((string)($data['purpose'] ?? 'email_verify'));
        $mobile = trim((string)($data['mobile'] ?? $data['phone'] ?? ''));

        $errors = [];
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Valid email is required.';
        }
        if ($verificationToken === '' && !preg_match('/^\d{6}$/', $otp)) {
            $errors['otp'] = '6-digit OTP or verification_token is required.';
        }
        if (strlen($password) < 8) {
            $errors['password'] = 'Password must be at least 8 characters.';
        }
        if ($mobile !== '' && !preg_match('/^98\d{8}$/', $mobile)) {
            $errors['mobile'] = 'Mobile must be 10 digits starting with 98.';
        }
        if (!in_array($purpose, ['email_verify', 'password_reset'], true)) {
            $errors['purpose'] = 'Invalid purpose.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $verifiedOk = false;
        if ($verificationToken !== '') {
            $verifiedOk = validate_otp_verification_token($this->pdo, $verificationToken, $email, $purpose);
            if (!$verifiedOk) {
                json_error('Verification session expired or invalidated. Please verify OTP again.', 400);
            }
        } else {
            $vRes = verify_otp_detailed($this->pdo, $email, $otp, $purpose, true);
            if (!$vRes['ok']) {
                json_response([
                    'ok'                 => false,
                    'message'            => $vRes['message'],
                    'code'               => $vRes['code'],
                    'remaining_attempts' => (int) ($vRes['remaining_attempts'] ?? 0),
                ], ($vRes['code'] ?? '') === 'locked' ? 429 : 400);
            }
        }

        $hash = hash_password_strong($password);
        $stmt = $this->pdo->prepare('SELECT customer_id, full_name, email, phone FROM customers WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $existing = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $customerId = (int)$existing['customer_id'];
            $this->pdo->prepare(
                'UPDATE customers SET password_hash = ?, email_verified_at = COALESCE(email_verified_at, NOW()), is_active = 1 WHERE customer_id = ?'
            )->execute([$hash, $customerId]);
            $name = (string)$existing['full_name'];
            $phone = $existing['phone'];
        } else {
            if ($mobile !== '') {
                $dupPhone = $this->pdo->prepare('SELECT customer_id FROM customers WHERE phone = ? LIMIT 1');
                $dupPhone->execute([$mobile]);
                if ($dupPhone->fetch()) {
                    json_error('This mobile number is already registered.', 409);
                }
            }
            $name = trim((string)($data['name'] ?? explode('@', $email)[0] ?: 'Customer'));
            $phone = $mobile !== '' ? $mobile : null;
            $this->pdo->prepare(
                'INSERT INTO customers (full_name, email, phone, password_hash, email_verified_at, is_active)
                 VALUES (?, ?, ?, ?, NOW(), 1)'
            )->execute([$name, $email, $phone, $hash]);
            $customerId = (int)$this->pdo->lastInsertId();
        }

        $cfg = jwt_config();
        $token = encode_token(['sub' => $customerId, 'role' => 'customer'], (int)$cfg['expiry_customer']);
        $refresh = issue_refresh_token($this->pdo, $customerId, 'customer');

        json_response([
            'ok'            => true,
            'token'         => $token,
            'refresh_token' => $refresh,
            'customer'      => [
                'id'     => $customerId,
                'name'   => $name,
                'email'  => $email,
                'mobile' => $phone,
            ],
        ]);
    }

    public function refresh(): void
    {
        $data = get_json_input();
        $rawToken = trim((string)($data['refresh_token'] ?? ''));
        if ($rawToken === '') {
            json_error('Validation failed.', 422, ['refresh_token' => 'refresh_token is required.']);
        }

        $row = verify_refresh_token($this->pdo, $rawToken);
        if (!$row) {
            json_error('Invalid or expired refresh token.', 401);
        }

        $role = (string)$row['role'];
        $cfg = jwt_config();
        $ttlMap = [
            'customer' => (int)$cfg['expiry_customer'],
            'seller'   => (int)$cfg['expiry_seller'],
            'admin'    => (int)$cfg['expiry_admin'],
        ];
        $ttl = $ttlMap[$role] ?? (int)$cfg['expiry_customer'];

        $token = encode_token([
            'sub'  => (int)$row['user_id'],
            'role' => $role,
        ], $ttl);

        json_response([
            'ok'    => true,
            'token' => $token,
        ]);
    }

    public function me(): void
    {
        require_api_auth('customer');
        $customerId = get_current_user_id();

        $stmt = $this->pdo->prepare(
            'SELECT customer_id, full_name, email, phone, email_verified_at, created_at
             FROM customers
             WHERE customer_id = ? AND is_active = 1 AND deleted_at IS NULL
             LIMIT 1'
        );
        $stmt->execute([$customerId]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$customer) {
            json_error('Customer not found.', 404);
        }

        json_response([
            'ok'       => true,
            'customer' => [
                'id'                => (int)$customer['customer_id'],
                'name'              => $customer['full_name'],
                'email'             => $customer['email'],
                'mobile'            => $customer['phone'],
                'email_verified_at' => $customer['email_verified_at'],
                'created_at'        => $customer['created_at'],
            ],
        ]);
    }

    public function logout(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();
        revoke_refresh_tokens($this->pdo, $customerId, 'customer');

        json_response([
            'ok'      => true,
            'message' => 'Logged out',
        ]);
    }
}
