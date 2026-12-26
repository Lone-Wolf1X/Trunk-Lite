<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/product_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/campaign_helpers.php';
require_once dirname(__DIR__, 3) . '/includes/cache_helper.php';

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
        $featuredOnly = isset($_GET['featured']) && $_GET['featured'] !== '' && $_GET['featured'] !== '0';

        $rows = cache_remember('api_active_categories_v1', 120, function (): array {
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
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        });

        $byId = [];
        foreach ($rows as $row) {
            $id = (int)$row['category_id'];
            $item = [
                'id'                => $id,
                'name'              => $row['name'],
                'short_description' => $row['short_description'] ?? null,
                'slug'              => $row['slug'],
                'icon_path'         => $row['icon_path'],
                'icon_url'          => image_full_url($row['icon_path']),
                'banner_url'        => image_full_url($row['banner_path'] ?? null),
                'parent_id'         => $row['parent_id'] !== null ? (int)$row['parent_id'] : null,
                'level'             => (int)($row['level'] ?? 1),
                'full_path'         => $row['full_path'] ?? $row['name'],
                'category_type'     => $row['category_type'],
                'is_seasonal'       => (bool)$row['is_seasonal'],
                'season_tag'        => $row['season_tag'],
                'is_featured'       => (bool)($row['featured'] ?? false),
                'sort_order'        => (int)$row['sort_order'],
                'commission_pct'    => (float)$row['commission_pct'],
                'product_count'     => (int)$row['product_count'],
                'child_count'       => 0,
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
                    $byId[$item['parent_id']]['product_count'] += $item['product_count'];
                }
            }
            $formatted = [];
            foreach ($byId as $item) {
                if ($item['parent_id'] === null || !isset($byId[$item['parent_id']])) {
                    if ($featuredOnly && !$item['is_featured']) {
                        continue;
                    }
                    $formatted[] = $item;
                }
            }
        } else {
            $formatted = [];
            foreach ($byId as $item) {
                if ($featuredOnly && !$item['is_featured']) {
                    continue;
                }
                $formatted[] = $item;
            }
        }

        json_success('Categories fetched.', ['categories' => $formatted]);
    }

    public function children(string $slug): void
    {
        $stmt = $this->pdo->prepare("SELECT * FROM categories WHERE slug = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$slug]);
        $parent = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$parent) {
            json_error('Category not found.', 404);
        }

        $cStmt = $this->pdo->prepare(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM products p
                     WHERE p.category_id = c.category_id
                       AND p.is_active = 1
                       AND p.approval_status = 'approved') AS product_count
             FROM categories c
             WHERE c.parent_id = ? AND c.is_active = 1
             ORDER BY c.sort_order ASC, c.name ASC"
        );
        $cStmt->execute([(int)$parent['category_id']]);
        $children = array_map(static function (array $row): array {
            return [
                'id'                => (int)$row['category_id'],
                'name'              => $row['name'],
                'short_description' => $row['short_description'] ?? null,
                'slug'              => $row['slug'],
                'icon_path'         => $row['icon_path'],
                'icon_url'          => image_full_url($row['icon_path']),
                'parent_id'         => (int)$row['parent_id'],
                'category_type'     => $row['category_type'],
                'is_seasonal'       => (bool)$row['is_seasonal'],
                'season_tag'        => $row['season_tag'],
                'sort_order'        => (int)$row['sort_order'],
                'product_count'     => (int)$row['product_count'],
            ];
        }, $cStmt->fetchAll(PDO::FETCH_ASSOC));

        json_success('Subcategories fetched.', [
            'parent' => [
                'id'        => (int)$parent['category_id'],
                'name'      => $parent['name'],
                'slug'      => $parent['slug'],
                'icon_url'  => image_full_url($parent['icon_path']),
            ],
            'children' => $children,
        ]);
    }

    public function show(string $slug): void
    {
        $stmt = $this->pdo->prepare("SELECT * FROM categories WHERE slug = ? AND is_active = 1 LIMIT 1");
        $stmt->execute([$slug]);
        $cat = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$cat) {
            json_error('Category not found.', 404);
        }

        $catId = (int)$cat['category_id'];
        // Collect L2 and L3 descendants for product listing
        $allCatsStmt = $this->pdo->query(
            "SELECT c.*,
                    (SELECT COUNT(*) FROM products p
                     WHERE p.category_id = c.category_id
                       AND p.is_active = 1
                       AND p.approval_status = 'approved') AS product_count
             FROM categories c WHERE c.is_active = 1 ORDER BY c.sort_order ASC, c.name ASC"
        );
        $byParent = [];
        foreach ($allCatsStmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if ($r['parent_id'] !== null) {
                $byParent[(int)$r['parent_id']][] = $r;
            }
        }
        $catIds = [$catId];
        $queue = [$catId];
        while ($queue) {
            $curr = array_shift($queue);
            foreach ($byParent[$curr] ?? [] as $sub) {
                $sid = (int)$sub['category_id'];
                if (!in_array($sid, $catIds, true)) {
                    $catIds[] = $sid;
                    $queue[] = $sid;
                }
            }
        }
        $childRows = $byParent[$catId] ?? [];

        $children = [];
        foreach ($childRows as $cr) {
            $cid = (int)$cr['category_id'];
            $children[] = [
                'id'            => $cid,
                'name'          => $cr['name'],
                'slug'          => $cr['slug'],
                'level'         => (int)($cr['level'] ?? 2),
                'full_path'     => $cr['full_path'] ?? $cr['name'],
                'icon_path'     => $cr['icon_path'],
                'icon_url'      => image_full_url($cr['icon_path']),
                'parent_id'     => $catId,
                'product_count' => (int)$cr['product_count'],
            ];
        }

        $page = max(1, (int)($_GET['page'] ?? 1));
        $perPage = max(1, min(48, (int)($_GET['per_page'] ?? 24)));
        $sortKey = trim((string)($_GET['sort'] ?? 'newest'));
        $sortMap = [
            'newest'     => 'p.product_id DESC',
            'price_asc'  => 'COALESCE(p.offer_price_npr, p.price_npr) ASC',
            'price_desc' => 'COALESCE(p.offer_price_npr, p.price_npr) DESC',
            'name_asc'   => 'p.name ASC',
            'popular'    => '(SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = "approved") DESC, p.product_id DESC',
        ];
        $sortSql = $sortMap[$sortKey] ?? $sortMap['newest'];

        $placeholders = implode(',', array_fill(0, count($catIds), '?'));
        $cntStmt = $this->pdo->prepare(
            "SELECT COUNT(*)
             FROM products p
             JOIN categories c ON c.category_id = p.category_id
             WHERE p.is_active = 1 AND p.approval_status = 'approved' AND c.is_active = 1
               AND p.category_id IN ($placeholders)"
        );
        $cntStmt->execute($catIds);
        $total = (int)$cntStmt->fetchColumn();
        $pages = max(1, (int)ceil($total / $perPage));
        if ($page > $pages) {
            $page = $pages;
        }
        $offset = ($page - 1) * $perPage;

        $pStmt = $this->pdo->prepare(
            "SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                    (SELECT COALESCE(pi.thumb_url, pi.image_path) FROM product_images pi
                     WHERE pi.product_id = p.product_id
                     ORDER BY pi.is_primary DESC, pi.sort_order ASC, pi.image_id ASC LIMIT 1) AS primary_image,
                    (SELECT AVG(r.rating) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = 'approved') AS avg_rating,
                    (SELECT COUNT(*) FROM product_reviews r WHERE r.product_id = p.product_id AND r.status = 'approved') AS review_count
             FROM products p
             JOIN categories c ON c.category_id = p.category_id
             WHERE p.is_active = 1 AND p.approval_status = 'approved' AND c.is_active = 1
               AND p.category_id IN ($placeholders)
             ORDER BY $sortSql
             LIMIT ? OFFSET ?"
        );
        $idx = 1;
        foreach ($catIds as $idVal) {
            $pStmt->bindValue($idx++, $idVal, PDO::PARAM_INT);
        }
        $pStmt->bindValue($idx++, $perPage, PDO::PARAM_INT);
        $pStmt->bindValue($idx, $offset, PDO::PARAM_INT);
        $pStmt->execute();
        $rawProducts = $pStmt->fetchAll(PDO::FETCH_ASSOC);

        $products = array_map(
            fn(array $p): array => format_api_product($this->pdo, $p, true),
            $rawProducts
        );

        json_success('Category fetched.', [
            'category' => [
                'id'                => $catId,
                'name'              => $cat['name'],
                'short_description' => $cat['short_description'] ?? null,
                'slug'              => $cat['slug'],
                'icon_path'         => $cat['icon_path'],
                'icon_url'          => image_full_url($cat['icon_path']),
                'parent_id'         => $cat['parent_id'] !== null ? (int)$cat['parent_id'] : null,
                'category_type'     => $cat['category_type'],
                'is_seasonal'       => (bool)$cat['is_seasonal'],
                'season_tag'        => $cat['season_tag'],
                'children'          => $children,
            ],
            'products'   => $products,
            'pagination' => [
                'total'     => $total,
                'pages'     => $pages,
                'page'      => $page,
                'per_page'  => $perPage,
                'next_page' => $page < $pages ? $page + 1 : null,
                'prev_page' => $page > 1 ? $page - 1 : null,
            ],
        ]);
    }
}
