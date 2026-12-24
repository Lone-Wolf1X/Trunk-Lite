<?php
declare(strict_types=1);

class AdminAuthController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function login(): void
    {
        $data = get_json_input();
        $username = trim((string)($data['username'] ?? $data['email'] ?? ''));
        $password = (string)($data['password'] ?? '');

        $errors = [];
        if ($username === '') {
            $errors['username'] = 'Username is required.';
        }
        if ($password === '') {
            $errors['password'] = 'Password is required.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $stmt = $this->pdo->prepare('SELECT admin_id, username, password_hash, role FROM admins WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$admin || !password_verify($password, (string)$admin['password_hash'])) {
            json_error('Invalid credentials.', 401);
        }

        $adminId = (int)$admin['admin_id'];
        $this->pdo->prepare('UPDATE admins SET last_login = NOW() WHERE admin_id = ?')->execute([$adminId]);

        $cfg = jwt_config();
        $token = encode_token([
            'sub'        => $adminId,
            'role'       => 'admin',
            'admin_role' => $admin['role'],
        ], (int)$cfg['expiry_admin']);
        $refresh = issue_refresh_token($this->pdo, $adminId, 'admin');

        json_response([
            'ok'            => true,
            'token'         => $token,
            'refresh_token' => $refresh,
            'admin'         => [
                'id'       => $adminId,
                'username' => $admin['username'],
                'role'     => $admin['role'],
            ],
        ]);
    }

    public function me(): void
    {
        require_api_auth('admin');
        $adminId = get_current_user_id();

        $stmt = $this->pdo->prepare('SELECT admin_id, username, role, last_login FROM admins WHERE admin_id = ? LIMIT 1');
        $stmt->execute([$adminId]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$admin) {
            json_error('Admin not found.', 404);
        }

        json_response([
            'ok'    => true,
            'admin' => [
                'id'         => (int)$admin['admin_id'],
                'username'   => $admin['username'],
                'role'       => $admin['role'],
                'last_login' => $admin['last_login'],
            ],
        ]);
    }

    public function logout(): void
    {
        require_api_auth('admin');
        $adminId = (int)get_current_user_id();
        revoke_refresh_tokens($this->pdo, $adminId, 'admin');

        json_response([
            'ok'      => true,
            'message' => 'Logged out',
        ]);
    }
}
