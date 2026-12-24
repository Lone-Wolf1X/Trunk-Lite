<?php
declare(strict_types=1);

class CustomerController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function profile(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();

        $stmt = $this->pdo->prepare(
            'SELECT customer_id AS id, full_name, email, phone, created_at FROM customers WHERE customer_id = ? AND deleted_at IS NULL LIMIT 1'
        );
        $stmt->execute([$customerId]);
        $customer = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$customer) {
            json_error('Customer not found.', 404);
        }

        json_response(['ok' => true, 'customer' => $customer]);
    }

    public function updateProfile(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();
        $data = get_json_input();

        $fullName = trim((string)($data['full_name'] ?? $data['name'] ?? ''));
        $phone = trim((string)($data['phone'] ?? $data['mobile'] ?? ''));

        $errors = [];
        if ($fullName === '') {
            $errors['full_name'] = 'full_name is required.';
        }
        if (!preg_match('/^98\d{8}$/', $phone)) {
            $errors['phone'] = 'Phone must be 10 digits starting with 98.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $dup = $this->pdo->prepare('SELECT customer_id FROM customers WHERE phone = ? AND customer_id != ? LIMIT 1');
        $dup->execute([$phone, $customerId]);
        if ($dup->fetchColumn()) {
            json_error('This mobile number is already registered.', 409);
        }

        $this->pdo->prepare('UPDATE customers SET full_name = ?, phone = ? WHERE customer_id = ?')
            ->execute([$fullName, $phone, $customerId]);

        $stmt = $this->pdo->prepare('SELECT customer_id AS id, full_name, email, phone, created_at FROM customers WHERE customer_id = ? LIMIT 1');
        $stmt->execute([$customerId]);

        json_response(['ok' => true, 'customer' => $stmt->fetch(PDO::FETCH_ASSOC)]);
    }

    public function changePassword(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();
        $data = get_json_input();

        $oldPass = (string)($data['old_password'] ?? '');
        $newPass = (string)($data['new_password'] ?? '');

        $errors = [];
        if ($oldPass === '') {
            $errors['old_password'] = 'old_password is required.';
        }
        if (strlen($newPass) < 8) {
            $errors['new_password'] = 'new_password must be at least 8 characters.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $stmt = $this->pdo->prepare('SELECT password_hash FROM customers WHERE customer_id = ? LIMIT 1');
        $stmt->execute([$customerId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['password_hash']) || !password_verify($oldPass, (string)$row['password_hash'])) {
            json_error('Current password is incorrect.', 401);
        }

        $this->pdo->prepare('UPDATE customers SET password_hash = ? WHERE customer_id = ?')
            ->execute([password_hash($newPass, PASSWORD_DEFAULT), $customerId]);
        revoke_refresh_tokens($this->pdo, $customerId, 'customer');

        json_response(['ok' => true, 'message' => 'Password changed']);
    }

    public function addresses(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();

        $stmt = $this->pdo->prepare(
            'SELECT * FROM customer_addresses WHERE customer_id = ? ORDER BY is_default DESC, created_at DESC'
        );
        $stmt->execute([$customerId]);

        json_response(['ok' => true, 'addresses' => $stmt->fetchAll(PDO::FETCH_ASSOC)]);
    }

    public function addAddress(): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();
        $data = get_json_input();

        $label = trim((string)($data['label'] ?? 'Home'));
        $recipient = trim((string)($data['recipient_name'] ?? $data['full_name'] ?? ''));
        $phone = trim((string)($data['phone'] ?? ''));
        $province = trim((string)($data['province'] ?? ''));
        $district = trim((string)($data['district'] ?? $data['city'] ?? ''));
        $municipality = trim((string)($data['municipality'] ?? $data['city'] ?? ''));
        $wardNo = (int)($data['ward_no'] ?? 1);
        $locationBrief = trim((string)($data['location_brief'] ?? $data['address_line1'] ?? ''));
        $isDefault = !empty($data['is_default']) ? 1 : 0;

        $errors = [];
        if ($recipient === '') {
            $errors['full_name'] = 'recipient_name/full_name is required.';
        }
        if ($phone === '') {
            $errors['phone'] = 'phone is required.';
        }
        if ($province === '') {
            $errors['province'] = 'province is required.';
        }
        if ($municipality === '') {
            $errors['city'] = 'city/municipality is required.';
        }
        if ($locationBrief === '') {
            $errors['address_line1'] = 'address_line1/location_brief is required.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        if ($isDefault) {
            $this->pdo->prepare('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?')->execute([$customerId]);
        }

        $this->pdo->prepare(
            'INSERT INTO customer_addresses (
                customer_id, label, recipient_name, phone, province,
                district, municipality, ward_no, location_brief, is_default
             ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$customerId, $label, $recipient, $phone, $province, $district, $municipality, max(1, $wardNo), $locationBrief, $isDefault]);

        $id = (int)$this->pdo->lastInsertId();
        $stmt = $this->pdo->prepare('SELECT * FROM customer_addresses WHERE address_id = ? LIMIT 1');
        $stmt->execute([$id]);

        json_response(['ok' => true, 'address' => $stmt->fetch(PDO::FETCH_ASSOC)], 201);
    }

    public function updateAddress(int $addressId): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();

        $chk = $this->pdo->prepare('SELECT * FROM customer_addresses WHERE address_id = ? AND customer_id = ? LIMIT 1');
        $chk->execute([$addressId, $customerId]);
        $existing = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$existing) {
            json_error('Address not found.', 404);
        }

        $data = get_json_input();
        $label = trim((string)($data['label'] ?? $existing['label']));
        $recipient = trim((string)($data['recipient_name'] ?? $data['full_name'] ?? $existing['recipient_name']));
        $phone = trim((string)($data['phone'] ?? $existing['phone']));
        $province = trim((string)($data['province'] ?? $existing['province']));
        $district = trim((string)($data['district'] ?? $data['city'] ?? $existing['district']));
        $municipality = trim((string)($data['municipality'] ?? $data['city'] ?? $existing['municipality']));
        $wardNo = isset($data['ward_no']) ? max(1, (int)$data['ward_no']) : (int)$existing['ward_no'];
        $locationBrief = trim((string)($data['location_brief'] ?? $data['address_line1'] ?? $existing['location_brief']));
        $isDefault = isset($data['is_default']) ? (!empty($data['is_default']) ? 1 : 0) : (int)$existing['is_default'];

        if ($isDefault) {
            $this->pdo->prepare('UPDATE customer_addresses SET is_default = 0 WHERE customer_id = ?')->execute([$customerId]);
        }

        $this->pdo->prepare(
            'UPDATE customer_addresses
             SET label = ?, recipient_name = ?, phone = ?, province = ?, district = ?,
                 municipality = ?, ward_no = ?, location_brief = ?, is_default = ?
             WHERE address_id = ? AND customer_id = ?'
        )->execute([$label, $recipient, $phone, $province, $district, $municipality, $wardNo, $locationBrief, $isDefault, $addressId, $customerId]);

        $chk->execute([$addressId, $customerId]);
        json_response(['ok' => true, 'address' => $chk->fetch(PDO::FETCH_ASSOC)]);
    }

    public function deleteAddress(int $addressId): void
    {
        require_api_auth('customer');
        $customerId = (int)get_current_user_id();

        $del = $this->pdo->prepare('DELETE FROM customer_addresses WHERE address_id = ? AND customer_id = ?');
        $del->execute([$addressId, $customerId]);
        if ($del->rowCount() === 0) {
            json_error('Address not found.', 404);
        }

        json_response(['ok' => true]);
    }
}
