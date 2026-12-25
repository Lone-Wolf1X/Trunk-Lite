<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/pricing_helpers.php';

class PricingController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function sellerRules(): void
    {
        require_api_auth('seller');
        $rules = get_active_pricing_rules($this->pdo, null);
        json_success('Active pricing rules fetched.', ['rules' => $rules]);
    }

    public function updatePricingType(int $productId): void
    {
        require_api_auth('seller');
        $vid = (int) get_current_user_id();

        $chk = $this->pdo->prepare('SELECT product_id FROM products WHERE product_id = ? AND vendor_id = ? LIMIT 1');
        $chk->execute([$productId, $vid]);
        if (!$chk->fetch()) {
            json_error('Product not found.', 404);
        }

        $data = get_json_input();
        $pricingType = in_array($data['pricing_type'] ?? 'fixed', ['fixed', 'tiered', 'dynamic'], true)
            ? (string) $data['pricing_type']
            : 'fixed';
        $autoPrice = !empty($data['auto_price_enabled']) ? 1 : 0;
        $minFloor = isset($data['min_price_npr']) && $data['min_price_npr'] !== '' ? max(0, (float) $data['min_price_npr']) : null;

        $this->pdo->prepare(
            'UPDATE products SET pricing_type = ?, auto_price_enabled = ?, min_price_npr = ? WHERE product_id = ? AND vendor_id = ?'
        )->execute([$pricingType, $autoPrice, $minFloor, $productId, $vid]);

        json_success('Pricing configuration updated.', [
            'product_id'         => $productId,
            'pricing_type'       => $pricingType,
            'auto_price_enabled' => (bool) $autoPrice,
            'min_price_npr'      => $minFloor,
        ]);
    }

    public function adminRules(): void
    {
        require_api_auth('admin');
        $rows = $this->pdo->query(
            'SELECT r.*, c.name AS category_name
             FROM pricing_rules r
             LEFT JOIN categories c ON c.category_id = r.category_id
             ORDER BY r.priority DESC, r.id DESC'
        )->fetchAll(PDO::FETCH_ASSOC);
        json_success('Pricing rules fetched.', ['rules' => $rows]);
    }

    public function adminCreateRule(): void
    {
        require_api_auth('admin');
        $adminId = (int) get_current_user_id();
        $d = get_json_input();
        $name = trim((string) ($d['name'] ?? ''));
        $type = (string) ($d['rule_type'] ?? 'category_discount');
        if ($name === '' || !in_array($type, ['category_discount', 'bulk_discount', 'season_discount', 'first_order', 'loyalty'], true)) {
            json_error('Valid name and rule_type are required.', 422);
        }

        $this->pdo->prepare(
            'INSERT INTO pricing_rules (name, rule_type, category_id, discount_pct, flat_discount_npr, min_qty, max_qty, min_order_npr, start_at, end_at, priority, is_active, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $name,
            $type,
            !empty($d['category_id']) ? (int) $d['category_id'] : null,
            (float) ($d['discount_pct'] ?? 0),
            isset($d['flat_discount_npr']) ? (float) $d['flat_discount_npr'] : null,
            max(1, (int) ($d['min_qty'] ?? 1)),
            isset($d['max_qty']) && $d['max_qty'] !== '' ? (int) $d['max_qty'] : null,
            isset($d['min_order_npr']) ? (float) $d['min_order_npr'] : null,
            !empty($d['start_at']) ? (string) $d['start_at'] : null,
            !empty($d['end_at']) ? (string) $d['end_at'] : null,
            (int) ($d['priority'] ?? 10),
            isset($d['is_active']) ? (int) (bool) $d['is_active'] : 1,
            $adminId,
        ]);

        json_success('Pricing rule created.', ['id' => (int) $this->pdo->lastInsertId()], 201);
    }

    public function adminUpdateRule(int $id): void
    {
        require_api_auth('admin');
        $d = get_json_input();
        $st = $this->pdo->prepare('SELECT * FROM pricing_rules WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $rule = $st->fetch(PDO::FETCH_ASSOC);
        if (!$rule) {
            json_error('Pricing rule not found.', 404);
        }

        $this->pdo->prepare(
            'UPDATE pricing_rules SET name = ?, discount_pct = ?, min_qty = ?, max_qty = ?, start_at = ?, end_at = ?, priority = ?, is_active = ? WHERE id = ?'
        )->execute([
            trim((string) ($d['name'] ?? $rule['name'])),
            isset($d['discount_pct']) ? (float) $d['discount_pct'] : (float) $rule['discount_pct'],
            isset($d['min_qty']) ? max(1, (int) $d['min_qty']) : (int) $rule['min_qty'],
            array_key_exists('max_qty', $d) ? ($d['max_qty'] !== null ? (int) $d['max_qty'] : null) : $rule['max_qty'],
            array_key_exists('start_at', $d) ? $d['start_at'] : $rule['start_at'],
            array_key_exists('end_at', $d) ? $d['end_at'] : $rule['end_at'],
            isset($d['priority']) ? (int) $d['priority'] : (int) $rule['priority'],
            isset($d['is_active']) ? (int) (bool) $d['is_active'] : (int) $rule['is_active'],
            $id,
        ]);

        json_success('Pricing rule updated.');
    }

    public function adminDeleteRule(int $id): void
    {
        require_api_auth('admin');
        $this->pdo->prepare('DELETE FROM pricing_rules WHERE id = ?')->execute([$id]);
        json_success('Pricing rule deleted.');
    }

    public function adminOverview(): void
    {
        require_api_auth('admin');
        $rows = $this->pdo->query(
            'SELECT p.product_id, p.sku, p.name, p.price_npr, p.mrp_npr, p.offer_price_npr,
                    p.pricing_type, p.min_price_npr, c.name AS category_name, v.business_name AS seller_name,
                    (SELECT COUNT(*) FROM pricing_tiers pt WHERE pt.product_id = p.product_id) AS tier_count
             FROM products p
             LEFT JOIN categories c ON c.category_id = p.category_id
             LEFT JOIN vendors v ON v.vendor_id = p.vendor_id
             ORDER BY p.product_id DESC LIMIT 100'
        )->fetchAll(PDO::FETCH_ASSOC);
        json_success('Pricing overview fetched.', ['products' => $rows]);
    }
}
