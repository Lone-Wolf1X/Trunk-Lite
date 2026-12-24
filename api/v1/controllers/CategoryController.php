<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/campaign_helpers.php';

class CategoryController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function index(): void
    {
        $withChildren = ($_GET['with_children'] ?? '1') !== '0';

        $stmt = $this->pdo->query(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM products p
                     WHERE p.category_id = c.category_id
                       AND p.is_active = 1
                       AND p.approval_status = 'approved') AS product_count
             FROM categories c
             WHERE c.is_active = 1
             ORDER BY c.sort_order ASC, c.name ASC"
        );
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $formatted = [];
        $byId = [];
        foreach ($rows as $row) {
            $id = (int)$row['category_id'];
            $item = [
                'id'            => $id,
                'name'          => $row['name'],
                'slug'          => $row['slug'],
                'icon_path'     => $row['icon_path'],
                'icon_url'      => image_full_url($row['icon_path']),
                'parent_id'     => $row['parent_id'] !== null ? (int)$row['parent_id'] : null,
                'category_type' => $row['category_type'],
                'is_seasonal'   => (bool)$row['is_seasonal'],
                'season_tag'    => $row['season_tag'],
                'sort_order'    => (int)$row['sort_order'],
                'commission_pct'=> (float)$row['commission_pct'],
                'product_count' => (int)$row['product_count'],
                'child_count'   => 0,
            ];
            if ($withChildren) {
                $item['children'] = [];
            }
            $byId[$id] = $item;
        }

        if ($withChildren) {
            foreach ($byId as $id => $item) {
                if ($item['parent_id'] !== null && isset($byId[$item['parent_id']])) {
                    $byId[$item['parent_id']]['children'][] = $item;
                    $byId[$item['parent_id']]['child_count']++;
                } else {
                    $formatted[] = &$byId[$id];
                }
            }
            // Refresh references after children populated
            $tree = [];
            foreach ($byId as $item) {
                if ($item['parent_id'] === null || !isset($byId[$item['parent_id']])) {
                    $tree[] = $item;
                }
            }
            $formatted = $tree;
        } else {
            $formatted = array_values($byId);
        }

        json_success('Categories fetched.', ['categories' => $formatted]);
    }

    public function show(string $slug): void
    {
        $stmt = $this->pdo->prepare("SELECT * FROM categories WHERE slug = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$slug]);
        $cat = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cat) {
            json_error('Category not found.', 404);
        }

        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(48, (int)($_GET['per_page'] ?? 24)));
        $res = search_products_paginated([
            'category' => $slug,
            'sort'     => trim((string)($_GET['sort'] ?? 'newest')),
            'page'     => $page,
            'per_page' => $perPage,
        ]);

        $products = array_map(
            fn(array $p): array => format_api_product($this->pdo, $p, true),
            $res['products']
        );
        $pages = (int)$res['pages'];

        json_success('Category fetched.', [
            'category' => [
                'id'            => (int)$cat['category_id'],
                'name'          => $cat['name'],
                'slug'          => $cat['slug'],
                'icon_path'     => $cat['icon_path'],
                'icon_url'      => image_full_url($cat['icon_path']),
                'parent_id'     => $cat['parent_id'] !== null ? (int)$cat['parent_id'] : null,
                'category_type' => $cat['category_type'],
                'is_seasonal'   => (bool)$cat['is_seasonal'],
                'season_tag'    => $cat['season_tag'],
            ],
            'products'   => $products,
            'pagination' => [
                'total'     => (int)$res['total'],
                'pages'     => $pages,
                'page'      => (int)$res['page'],
                'per_page'  => (int)$res['per_page'],
                'next_page' => $res['page'] < $pages ? $res['page'] + 1 : null,
                'prev_page' => $res['page'] > 1 ? $res['page'] - 1 : null,
            ],
        ]);
    }
}
