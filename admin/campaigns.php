<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../includes/image_helper.php';
require_once __DIR__ . '/../includes/campaign_helpers.php';
if (is_file(__DIR__ . '/../api/v1/helpers/fcm_helper.php')) {
    require_once __DIR__ . '/../api/v1/helpers/fcm_helper.php';
}
require_admin();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create' || $action === 'update') {
        $id = (int) ($_POST['campaign_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $rawSlug = trim((string) ($_POST['slug'] ?? ''));
        $slug = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '-', $rawSlug !== '' ? $rawSlug : $name), '-'));
        $seasonTag = trim((string) ($_POST['season_tag'] ?? ''));
        $desc = trim((string) ($_POST['description'] ?? ''));
        $startAt = str_replace('T', ' ', (string) ($_POST['start_at'] ?? ''));
        $endAt = str_replace('T', ' ', (string) ($_POST['end_at'] ?? ''));
        $themeColor = (string) ($_POST['theme_color'] ?? '#2E8B57');
        $isActive = isset($_POST['is_active']) ? 1 : 0;
        $videoUrl = safe_url((string) ($_POST['video_url'] ?? ''), '');

        if ($name === '' || $seasonTag === '' || $startAt === '' || $endAt === '') {
            flash('error', 'Name, season tag, start, and end dates are required.');
            redirect('campaigns.php');
        }
        if (strtotime($endAt) <= strtotime($startAt)) {
            flash('error', 'End date must be after start date.');
            redirect('campaigns.php');
        }

        $bannerUrl = null;
        $bannerThumb = null;
        if (!empty($_FILES['banner']['tmp_name'])) {
            try {
                $opt = upload_and_optimize_image($_FILES['banner'], 'campaigns', 1600, 400);
                $bannerUrl = $opt['path'];
                $bannerThumb = $opt['thumb'];
            } catch (Throwable $e) {
                flash('error', 'Banner upload failed: ' . $e->getMessage());
                redirect('campaigns.php');
            }
        }
        if (!empty($_FILES['video']['tmp_name'])) {
            $upVid = safe_upload_video($_FILES['video'], 'campaigns/videos');
            if ($upVid) {
                $videoUrl = $upVid;
            }
        }

        try {
            if ($action === 'create') {
                $pdo->prepare(
                    'INSERT INTO season_campaigns (name, slug, season_tag, description, banner_url, banner_webp, video_url, start_at, end_at, is_active, theme_color)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([$name, $slug, $seasonTag, $desc ?: null, $bannerUrl ?: 'assets/images/banner.png', $bannerThumb, $videoUrl ?: null, $startAt, $endAt, $isActive, $themeColor]);
                $campaignId = (int) $pdo->lastInsertId();
                if ($isActive === 1) {
                    $offerBody = $desc !== '' ? mb_substr($desc, 0, 140) : "Explore {$name} offers now on TRUNK!";
                    if (function_exists('send_fcm_to_role')) {
                        @send_fcm_to_role($pdo, 'customer', "New Offer: {$name}", $offerBody, [
                            'type' => 'offer',
                            'link' => '/campaign/' . $slug,
                        ]);
                    }
                }
                flash('success', "Season campaign '{$name}' created.");
            } else {
                $campaignId = $id;
                $pdo->prepare(
                    'UPDATE season_campaigns SET name = ?, slug = ?, season_tag = ?, description = ?, video_url = COALESCE(NULLIF(?, ""), video_url), start_at = ?, end_at = ?, is_active = ?, theme_color = ? WHERE id = ?'
                )->execute([$name, $slug, $seasonTag, $desc ?: null, $videoUrl, $startAt, $endAt, $isActive, $themeColor, $id]);
                if ($bannerUrl) {
                    $pdo->prepare('UPDATE season_campaigns SET banner_url = ?, banner_webp = ? WHERE id = ?')->execute([$bannerUrl, $bannerThumb, $id]);
                }
                flash('success', "Season campaign '{$name}' updated.");
            }

            $pdo->prepare('DELETE FROM campaign_categories WHERE campaign_id = ?')->execute([$campaignId]);
            $insCat = $pdo->prepare('INSERT IGNORE INTO campaign_categories (campaign_id, category_id) VALUES (?, ?)');
            foreach ($_POST['categories'] ?? [] as $cid) {
                $insCat->execute([$campaignId, (int) $cid]);
            }
        } catch (PDOException $e) {
            flash('error', 'Could not save campaign (slug may already exist).');
        }
        redirect('campaigns.php');
    }

    if ($action === 'delete') {
        $pdo->prepare('DELETE FROM season_campaigns WHERE id = ?')->execute([(int) ($_POST['campaign_id'] ?? 0)]);
        flash('success', 'Campaign deleted.');
        redirect('campaigns.php');
    }
}

$campaigns = $pdo->query(
    'SELECT sc.*,
            (SELECT COUNT(*) FROM campaign_deals cd WHERE cd.campaign_id = sc.id AND cd.is_active = 1) AS deal_count,
            (SELECT COUNT(*) FROM campaign_categories cc WHERE cc.campaign_id = sc.id) AS category_count
     FROM season_campaigns sc
     ORDER BY sc.start_at DESC'
)->fetchAll();

$allCategories = $pdo->query('SELECT * FROM categories WHERE is_active = 1 ORDER BY sort_order ASC, name ASC')->fetchAll();

$pageTitle = 'Season Campaigns — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <div>
        <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Promotions</div>
        <h1 class="h3 fw-bold mb-0">Season <span class="text-trunk-gradient">Campaigns &amp; Deals</span></h1>
      </div>
      <button class="btn btn-trunk btn-sm" data-bs-toggle="modal" data-bs-target="#createModal"><i class="bi bi-plus-lg me-1"></i>New Campaign</button>
    </div>

    <div class="row g-3">
      <?php if (!$campaigns): ?>
        <div class="col-12"><div class="bg-white border rounded-4 p-5 text-center text-muted">No season campaigns yet. Click "New Campaign" to create one.</div></div>
      <?php endif; ?>
      <?php foreach ($campaigns as $c):
        $isLive = (int) $c['is_active'] === 1 && strtotime($c['start_at']) <= time() && strtotime($c['end_at']) >= time();
        $isUpcoming = (int) $c['is_active'] === 1 && strtotime($c['start_at']) > time();
      ?>
        <div class="col-lg-6">
          <div class="bg-white border rounded-4 overflow-hidden shadow-sm h-100">
            <?php if (!empty($c['banner_url'])): ?>
              <img src="../<?= e($c['banner_url']) ?>" class="w-100" style="height:160px;object-fit:cover;" alt="">
            <?php endif; ?>
            <div class="p-4">
              <div class="d-flex justify-content-between align-items-start mb-2">
                <h2 class="h5 fw-bold mb-0"><?= e($c['name']) ?></h2>
                <span class="badge <?= $isLive ? 'bg-success' : ($isUpcoming ? 'bg-info text-dark' : 'bg-secondary') ?>">
                  <?= $isLive ? 'Live' : ($isUpcoming ? 'Upcoming' : 'Ended') ?>
                </span>
              </div>
              <p class="small text-muted mb-2"><?= e($c['description'] ?? '') ?></p>
              <div class="small text-muted mb-3">
                Tag: <code><?= e($c['season_tag']) ?></code> &middot;
                <?= e(date('M d', strtotime($c['start_at']))) ?> – <?= e(date('M d, Y', strtotime($c['end_at']))) ?>
              </div>
              <div class="d-flex flex-wrap gap-2 mb-3">
                <span class="badge bg-primary"><?= (int) $c['deal_count'] ?> deals</span>
                <span class="badge bg-secondary"><?= (int) $c['category_count'] ?> categories</span>
                <?php if ($isLive): ?><span class="badge bg-warning text-dark"><?= e(countdown_text($c['end_at'])) ?></span><?php endif; ?>
              </div>
              <div class="d-flex gap-2">
                <a href="campaign-deals.php?id=<?= (int) $c['id'] ?>" class="btn btn-trunk btn-sm"><i class="bi bi-tags me-1"></i>Manage Deals</a>
                <a href="../campaign.php?slug=<?= urlencode($c['slug']) ?>" target="_blank" class="btn btn-trunk-outline btn-sm">Preview</a>
                <form method="post" action="campaigns.php" class="m-0 ms-auto" onsubmit="return confirm('Delete campaign?')">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="campaign_id" value="<?= (int) $c['id'] ?>">
                  <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash"></i></button>
                </form>
              </div>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<div class="modal fade" id="createModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="post" action="campaigns.php" enctype="multipart/form-data" class="modal-content rounded-4">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="create">
      <div class="modal-header"><h5 class="modal-title">New Season Campaign</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6"><label class="form-label small fw-semibold">Name *</label><input type="text" name="name" class="form-control form-control-sm rounded-3" required></div>
          <div class="col-md-6"><label class="form-label small fw-semibold">Slug (optional)</label><input type="text" name="slug" placeholder="valentine-2026" class="form-control form-control-sm rounded-3"></div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Season Tag *</label>
            <select name="season_tag" class="form-select form-select-sm rounded-3" required>
              <option value="new_year">New Year</option>
              <option value="valentine">Valentine</option>
              <option value="dashain">Dashain</option>
              <option value="tihar">Tihar</option>
              <option value="other">Other</option>
            </select>
          </div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Start *</label><input type="datetime-local" name="start_at" class="form-control form-control-sm rounded-3" required></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">End *</label><input type="datetime-local" name="end_at" class="form-control form-control-sm rounded-3" required></div>
          <div class="col-md-3"><label class="form-label small fw-semibold">Theme Color</label><input type="color" name="theme_color" value="#2E8B57" class="form-control form-control-color w-100"></div>
          <div class="col-md-5"><label class="form-label small fw-semibold">Banner Image</label><input type="file" name="banner" accept=".jpg,.jpeg,.png,.webp" class="form-control form-control-sm rounded-3"></div>
          <div class="col-md-4"><label class="form-label small fw-semibold">Promo Video (MP4/WebM)</label><input type="file" name="video" accept="video/mp4,video/webm" class="form-control form-control-sm rounded-3"></div>
          <div class="col-12"><label class="form-label small fw-semibold">Description</label><textarea name="description" rows="2" class="form-control form-control-sm rounded-3"></textarea></div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Categories Included in Campaign</label>
            <div class="row g-1 border rounded-3 p-2" style="max-height:140px;overflow-y:auto;">
              <?php foreach ($allCategories as $cat): ?>
                <div class="col-md-4">
                  <label class="form-check small m-0">
                    <input type="checkbox" name="categories[]" value="<?= (int) $cat['category_id'] ?>" class="form-check-input">
                    <span><?= e($cat['name']) ?></span>
                  </label>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="col-12"><label class="form-check small"><input type="checkbox" name="is_active" value="1" class="form-check-input" checked> Active</label></div>
        </div>
      </div>
      <div class="modal-footer"><button type="submit" class="btn btn-trunk">Create Campaign</button></div>
    </form>
  </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
