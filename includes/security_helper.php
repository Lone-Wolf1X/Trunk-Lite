<?php
declare(strict_types=1);

function hash_password_strong(string $plain): string
{
    if (defined('PASSWORD_ARGON2ID')) {
        return password_hash($plain, PASSWORD_ARGON2ID, [
            'memory_cost' => 65536,
            'time_cost'   => 4,
            'threads'     => 1,
        ]);
    }
    return password_hash($plain, PASSWORD_BCRYPT);
}

function verify_and_upgrade_password(PDO $pdo, string $plain, string $storedHash, string $table, string $pkCol, int $id): bool
{
    if ($storedHash === '' || !password_verify($plain, $storedHash)) {
        return false;
    }
    $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
    $allowedTables = ['admins', 'customers', 'vendor_users'];
    $allowedPks = ['admin_id', 'customer_id', 'id'];
    if (
        password_needs_rehash($storedHash, $algo)
        && in_array($table, $allowedTables, true)
        && in_array($pkCol, $allowedPks, true)
        && $id > 0
    ) {
        try {
            $newHash = hash_password_strong($plain);
            $pdo->prepare("UPDATE {$table} SET password_hash = ? WHERE {$pkCol} = ?")
                ->execute([$newHash, $id]);
        } catch (Throwable $e) {
            // Non-fatal
        }
    }
    return true;
}

function current_admin_rbac_role(): string
{
    return (string) ($_SESSION['admin_rbac_role'] ?? 'super_admin');
}

function require_rbac_role(array $allowedRoles): void
{
    $role = current_admin_rbac_role();
    if ($role === 'super_admin') {
        return;
    }
    if (!in_array($role, $allowedRoles, true)) {
        http_response_code(403);
        exit('403 Forbidden: Your admin role (' . htmlspecialchars($role, ENT_QUOTES, 'UTF-8') . ') does not have permission for this module.');
    }
}
