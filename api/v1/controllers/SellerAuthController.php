<?php
declare(strict_types=1);

class SellerAuthController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function login(): void
    {
        $data = get_json_input();
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $password = (string)($data['password'] ?? '');

        $errors = [];
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Valid email is required.';
        }
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $stmt = $this->pdo->prepare(
            'SELECT vu.vendor_user_id, vu.vendor_id, vu.email, vu.password_hash,
                    v.business_name, v.owner_name, v.phone, v.status, v.kyc_status
             FROM vendor_users vu
             JOIN vendors v ON v.vendor_id = vu.vendor_id
             WHERE vu.email = ?
             LIMIT 1'
        );
        $stmt->execute([$email]);
        $seller = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$seller || !password_verify($password, (string)$seller['password_hash'])) {
            json_error('Invalid credentials.', 401);
        }

        if ($seller['status'] !== 'approved') {
            json_error('Seller account is not approved (' . $seller['status'] . ').', 403);
        }

        $vendorId = (int)$seller['vendor_id'];
        $this->pdo->prepare('UPDATE vendor_users SET last_login = NOW() WHERE vendor_user_id = ?')
            ->execute([(int)$seller['vendor_user_id']]);

        $cfg = jwt_config();
        $token = encode_token([
            'sub'     => $vendorId,
            'user_id' => (int)$seller['vendor_user_id'],
            'role'    => 'seller',
        ], (int)$cfg['expiry_seller']);
        $refresh = issue_refresh_token($this->pdo, $vendorId, 'seller');

        json_response([
            'ok'            => true,
            'token'         => $token,
            'refresh_token' => $refresh,
            'seller'        => [
                'id'         => $vendorId,
                'shop_name'  => $seller['business_name'],
                'owner_name' => $seller['owner_name'],
                'email'      => $seller['email'],
                'phone'      => $seller['phone'],
                'status'     => $seller['status'],
                'kyc_status' => $seller['kyc_status'],
            ],
        ]);
    }

    public function me(): void
    {
        require_api_auth('seller');
        $vendorId = get_current_user_id();

        $stmt = $this->pdo->prepare(
            'SELECT v.vendor_id, v.business_name, v.owner_name, v.phone, v.status, v.kyc_status,
                    v.total_earnings, v.total_settled, v.pending_balance, vu.email
             FROM vendors v
             JOIN vendor_users vu ON vu.vendor_id = v.vendor_id
             WHERE v.vendor_id = ?
             LIMIT 1'
        );
        $stmt->execute([$vendorId]);
        $seller = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$seller) {
            json_error('Seller not found.', 404);
        }

        json_response([
            'ok'     => true,
            'seller' => [
                'id'              => (int)$seller['vendor_id'],
                'shop_name'       => $seller['business_name'],
                'owner_name'      => $seller['owner_name'],
                'email'           => $seller['email'],
                'phone'           => $seller['phone'],
                'status'          => $seller['status'],
                'kyc_status'      => $seller['kyc_status'],
                'total_earnings'  => (float)$seller['total_earnings'],
                'total_settled'   => (float)$seller['total_settled'],
                'pending_balance' => (float)$seller['pending_balance'],
            ],
        ]);
    }

    public function logout(): void
    {
        require_api_auth('seller');
        $vendorId = (int)get_current_user_id();
        revoke_refresh_tokens($this->pdo, $vendorId, 'seller');

        json_response([
            'ok'      => true,
            'message' => 'Logged out',
        ]);
    }
}
