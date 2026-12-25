<?php
declare(strict_types=1);

class NotificationController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function registerDevice(): void
    {
        require_api_auth();
        $userId = (int)get_current_user_id();
        $role = (string)(get_current_user_role() ?? 'customer');

        $data = get_json_input();
        $fcmToken = trim((string)($data['fcm_token'] ?? ''));
        $deviceType = strtolower(trim((string)($data['device_type'] ?? 'android')));

        $errors = [];
        if ($fcmToken === '') {
            $errors['fcm_token'] = 'fcm_token is required.';
        }
        if (!in_array($deviceType, ['android', 'ios', 'web'], true)) {
            $errors['device_type'] = 'device_type must be android, ios, or web.';
        }
        if ($errors !== []) {
            json_error('Validation failed.', 422, $errors);
        }

        $this->pdo->prepare(
            'INSERT INTO device_tokens (user_id, role, fcm_token, device_type)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), role = VALUES(role), device_type = VALUES(device_type), updated_at = NOW()'
        )->execute([$userId, $role, $fcmToken, $deviceType]);

        json_response(['ok' => true, 'message' => 'Device registered']);
    }

    public function listNotifications(): void
    {
        require_api_auth();
        $userId = (int)get_current_user_id();
        $role = (string)(get_current_user_role() ?? 'customer');

        $unreadOnly = !empty($_GET['unread_only']);
        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(50, (int)($_GET['per_page'] ?? 20)));
        $offset = ($page - 1) * $perPage;

        $where = 'role = :role AND (user_id IS NULL OR user_id = :uid)' . ($unreadOnly ? ' AND is_read = 0' : '');
        $cnt = $this->pdo->prepare("SELECT COUNT(*) FROM notifications WHERE $where");
        $cnt->execute([':role' => $role, ':uid' => $userId]);
        $total = (int)$cnt->fetchColumn();

        $unr = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE role = :role AND (user_id IS NULL OR user_id = :uid) AND is_read = 0');
        $unr->execute([':role' => $role, ':uid' => $userId]);

        $stmt = $this->pdo->prepare(
            "SELECT notification_id AS id, type, title, body, link, is_read, created_at
             FROM notifications WHERE $where ORDER BY created_at DESC LIMIT :lim OFFSET :off"
        );
        $stmt->bindValue(':role', $role);
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id'] = (int)$r['id'];
            $r['is_read'] = (bool)$r['is_read'];
        }
        unset($r);

        json_success('Notifications fetched.', [
            'notifications' => $rows,
            'unread_count'  => (int)$unr->fetchColumn(),
            'pagination'    => [
                'total'    => $total,
                'pages'    => max(1, (int)ceil($total / $perPage)),
                'page'     => $page,
                'per_page' => $perPage,
            ],
        ]);
    }

    public function markRead(int $notificationId): void
    {
        require_api_auth();
        $userId = (int)get_current_user_id();
        $role = (string)(get_current_user_role() ?? 'customer');

        $upd = $this->pdo->prepare(
            'UPDATE notifications SET is_read = 1 WHERE notification_id = ? AND role = ? AND (user_id IS NULL OR user_id = ?)'
        );
        $upd->execute([$notificationId, $role, $userId]);
        if ($upd->rowCount() === 0) {
            json_error('Notification not found.', 404);
        }

        json_response(['ok' => true, 'message' => 'Marked as read']);
    }

    public function markAllRead(): void
    {
        require_api_auth();
        $userId = (int)get_current_user_id();
        $role = (string)(get_current_user_role() ?? 'customer');

        $this->pdo->prepare(
            'UPDATE notifications SET is_read = 1 WHERE role = ? AND (user_id IS NULL OR user_id = ?) AND is_read = 0'
        )->execute([$role, $userId]);

        json_response(['ok' => true, 'message' => 'All notifications marked as read']);
    }
}
