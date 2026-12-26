<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/voucher_loyalty_helper.php';

class VoucherLoyaltyController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function vouchers(): void
    {
        $cid = null;
        $token = function_exists('get_token_from_header') ? get_token_from_header() : null;
        if ($token) {
            $payload = verify_token($token);
            if ($payload && ($payload['role'] ?? 'customer') === 'customer' && !empty($payload['sub'])) {
                $cid = (int) $payload['sub'];
            }
        }
        $rows = voucher_list_for_customer($this->pdo, $cid);
        json_success('Vouchers fetched.', ['vouchers' => $rows]);
    }

    public function collectVoucher(int $voucherId): void
    {
        require_api_auth('customer');
        $cid = (int) get_current_user_id();
        $res = voucher_collect($this->pdo, $voucherId, $cid);
        if (empty($res['ok'])) {
            json_error((string) ($res['message'] ?? 'Could not collect voucher.'), 422);
        }
        json_success((string) $res['message']);
    }

    public function loyalty(): void
    {
        require_api_auth('customer');
        $cid = (int) get_current_user_id();
        json_success('Loyalty status fetched.', loyalty_get_status($this->pdo, $cid));
    }

    public function checkin(): void
    {
        require_api_auth('customer');
        $cid = (int) get_current_user_id();
        $res = loyalty_checkin($this->pdo, $cid);
        if (empty($res['ok'])) {
            json_error((string) ($res['message'] ?? 'Already checked in today.'), 422);
        }
        json_success((string) $res['message'], [
            'earned_points' => (int) $res['earned_points'],
            'status'        => $res['status'],
        ]);
    }

    public function spin(): void
    {
        require_api_auth('customer');
        $cid = (int) get_current_user_id();
        $res = loyalty_spin_and_win($this->pdo, $cid);
        if (empty($res['ok'])) {
            json_error((string) ($res['message'] ?? 'Spin not available yet.'), 422);
        }
        json_success((string) $res['message'], [
            'reward_type'  => $res['reward_type'],
            'reward_label' => $res['reward_label'],
            'points_won'   => (int) $res['points_won'],
            'status'       => $res['status'],
        ]);
    }
}
