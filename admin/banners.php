<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/helpers.php';
require_admin();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'add_banner') {
        $title = trim((string) ($_POST['title'] ?? ''));
        $subtitle = trim((string) ($_POST['subtitle'] ?? ''));
        $btnText = trim((string) ($_POST['button_text'] ?? ''));
        $linkUrl = safe_url((string) ($_POST['link_url'] ?? ''), 'shop.php');
        $position = ($_POST['position'] ?? 'hero') === 'campaign' ? 'campaign' : 'hero';
        $start = trim((string) ($_POST['start_date'] ?? ''));
        $end = trim((string) ($_POST['end_date'] ?? ''));
        $sort = (int) ($_POST['sort_order'] ?? 0);

        $hasUpload = !empty($_FILES['image']['name']);
        $imgPath = $hasUpload ? safe_upload_image($_FILES['image'], 'banners') : 'assets/images/banner.png';
        if ($hasUpload && $imgPath === null) {
            flash('error', 'Invalid banner image (JPG, PNG, or WebP max 5MB).');
            redirect('banners.php');
        }
        if ($title === '') {
            flash('error', 'Banner title is required.');
            redirect('banners.php');
        }

        $pdo->prepare(
            'INSERT INTO banners (image_path, title, subtitle, button_text, link_url, position, start_date, end_date, sort_order, is_active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
        )->execute([
            $imgPath,
            $title,
            $subtitle !== '' ? $subtitle : null,
            $btnText !== '' ? $btnText : null,
            $linkUrl,
            $position,
            $start !== '' ? $start : null,
            $end !== '' ? $end : null,
            $sort,
        ]);
        flash('success', 'Banner added.');
        redirect('banners.php');
    }

    if ($action === 'toggle_banner') {
        $id = (int) ($_POST['banner_id'] ?? 0);
        $active = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;
        $pdo->prepare('UPDATE banners SET is_active = ? WHERE banner_id = ?')->execute([$active, $id]);
        flash('success', 'Banner updated.');
        redirect('banners.php');
    }

    if ($action === 'delete_banner') {
        $id = (int) ($_POST['banner_id'] ?? 0);
        $pdo->prepare('DELETE FROM banners WHERE banner_id = ?')->execute([$id]);
        flash('success', 'Banner deleted.');
        redirect('banners.php');
    }

    if ($action === 'add_announcement') {
        $text = trim((string) ($_POST['text'] ?? ''));
        $linkUrl = trim((string) ($_POST['link_url'] ?? ''));
        $safeLink = $linkUrl !== '' ? safe_url($linkUrl, '') : '';
        $start = trim((string) ($_POST['start_date'] ?? ''));
        $end = trim((string) ($_POST['end_date'] ?? ''));

        if ($text === '') {
            flash('error', 'Announcement text is required.');
            redirect('banners.php');
        }

        $pdo->prepare(
            'INSERT INTO announcements (text, link_url, start_date, end_date, is_active) VALUES (?, ?, ?, ?, 1)'
        )->execute([$text, $safeLink !== '' ? $safeLink : null, $start !== '' ? $start : null, $end !== '' ? $end : null]);
        flash('success', 'Announcement added to ticker.');
        redirect('banners.php');
    }

    if ($action === 'toggle_announcement') {
        $id = (int) ($_POST['announcement_id'] ?? 0);
        $active = (int) ($_POST['is_active'] ?? 0) === 1 ? 1 : 0;
        $pdo->prepare('UPDATE announcements SET is_active = ? WHERE announcement_id = ?')->execute([$active, $id]);
        flash('success', 'Announcement updated.');
        redirect('banners.php');
    }
}

$banners = $pdo->query('SELECT * FROM banners ORDER BY position ASC, sort_order ASC, banner_id DESC')->fetchAll();
$announcements = $pdo->query('SELECT * FROM announcements ORDER BY announcement_id DESC')->fetchAll();

$pageTitle = 'Banners & Announcements — TRUNK Admin';
require __DIR__ . '/../includes/header.php';
?>

<section class="py-4">
  <div class="container-fluid px-3 px-lg-4">
    <div class="mb-4">
      <div class="small fw-bold text-uppercase" style="color:var(--trunk-emerald);letter-spacing:.12em;">Admin Panel</div>
      <h1 class="h3 fw-bold mb-1">Banners &amp; <span class="text-trunk-gradient">Announcements</span></h1>
    </div>

    <div class="row g-4 mb-5">
      <div class="col-lg-4">
        <form method="post" action="banners.php" enctype="multipart/form-data" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_banner">
          <h2 class="h5 fw-bold mb-3">Add Hero / Campaign Banner</h2>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Title *</label>
            <input type="text" name="title" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Subtitle</label>
            <input type="text" name="subtitle" class="form-control form-control-sm rounded-3">
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Button Text</label>
              <input type="text" name="button_text" placeholder="Shop Now" class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">Position</label>
              <select name="position" class="form-select form-select-sm rounded-3">
                <option value="hero">Hero Slider</option>
                <option value="campaign">Campaign Banner</option>
              </select>
            </div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-8">
              <label class="form-label small fw-semibold">Link URL</label>
              <input type="text" name="link_url" value="shop.php" class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-4">
              <label class="form-label small fw-semibold">Sort</label>
              <input type="number" name="sort_order" value="1" class="form-control form-control-sm rounded-3">
            </div>
          </div>
          <div class="row g-2 mb-2">
            <div class="col-6">
              <label class="form-label small fw-semibold">Start Date</label>
              <input type="date" name="start_date" class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">End Date</label>
              <input type="date" name="end_date" class="form-control form-control-sm rounded-3">
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label small fw-semibold">Banner Image (JPG/PNG/WebP)</label>
            <input type="file" name="image" accept="image/jpeg,image/png,image/webp" class="form-control form-control-sm rounded-3">
          </div>
          <button type="submit" class="btn btn-trunk w-100">Add Banner</button>
        </form>
      </div>

      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3">Active &amp; Scheduled Banners</h2>
          <div class="d-grid gap-3">
            <?php foreach ($banners as $b): ?>
              <div class="border rounded-3 p-3 d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-3">
                  <img src="../<?= e($b['image_path']) ?>" alt="" class="rounded-2" style="width:72px;height:48px;object-fit:cover;">
                  <div>
                    <div class="fw-bold small"><?= e($b['title']) ?> <span class="badge bg-light text-dark border text-uppercase"><?= e($b['position']) ?></span></div>
                    <div class="text-muted" style="font-size:.75rem;">Link: <?= e($b['link_url'] ?? '-') ?> &middot; Sort: <?= (int) $b['sort_order'] ?></div>
                  </div>
                </div>
                <div class="d-flex gap-2">
                  <form method="post" action="banners.php" class="m-0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="toggle_banner">
                    <input type="hidden" name="banner_id" value="<?= (int) $b['banner_id'] ?>">
                    <input type="hidden" name="is_active" value="<?= (int) $b['is_active'] === 1 ? '0' : '1' ?>">
                    <button type="submit" class="btn btn-sm rounded-pill <?= (int) $b['is_active'] === 1 ? 'btn-success' : 'btn-outline-secondary' ?>">
                      <?= (int) $b['is_active'] === 1 ? 'Active' : 'Disabled' ?>
                    </button>
                  </form>
                  <form method="post" action="banners.php" class="m-0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="delete_banner">
                    <input type="hidden" name="banner_id" value="<?= (int) $b['banner_id'] ?>">
                    <button type="submit" class="btn btn-outline-danger btn-sm rounded-pill">Delete</button>
                  </form>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>

    <div class="row g-4">
      <div class="col-lg-4">
        <form method="post" action="banners.php" class="bg-white border rounded-4 p-4 shadow-sm">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_announcement">
          <h2 class="h5 fw-bold mb-3">Add Ticker Announcement</h2>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Ticker Text *</label>
            <input type="text" name="text" class="form-control form-control-sm rounded-3" required>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Link URL (optional)</label>
            <input type="text" name="link_url" placeholder="shop.php" class="form-control form-control-sm rounded-3">
          </div>
          <div class="row g-2 mb-3">
            <div class="col-6">
              <label class="form-label small fw-semibold">Start Date</label>
              <input type="date" name="start_date" class="form-control form-control-sm rounded-3">
            </div>
            <div class="col-6">
              <label class="form-label small fw-semibold">End Date</label>
              <input type="date" name="end_date" class="form-control form-control-sm rounded-3">
            </div>
          </div>
          <button type="submit" class="btn btn-trunk w-100">Add Announcement</button>
        </form>
      </div>

      <div class="col-lg-8">
        <div class="bg-white border rounded-4 p-4 shadow-sm">
          <h2 class="h5 fw-bold mb-3">Ticker Announcements</h2>
          <div class="d-grid gap-2">
            <?php foreach ($announcements as $a): ?>
              <div class="border rounded-3 p-3 d-flex justify-content-between align-items-center gap-2">
                <div class="small">
                  <div class="fw-semibold"><?= e($a['text']) ?></div>
                  <div class="text-muted" style="font-size:.75rem;">Link: <?= e($a['link_url'] ?: 'None') ?></div>
                </div>
                <form method="post" action="banners.php" class="m-0">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle_announcement">
                  <input type="hidden" name="announcement_id" value="<?= (int) $a['announcement_id'] ?>">
                  <input type="hidden" name="is_active" value="<?= (int) $a['is_active'] === 1 ? '0' : '1' ?>">
                  <button type="submit" class="btn btn-sm rounded-pill <?= (int) $a['is_active'] === 1 ? 'btn-success' : 'btn-outline-secondary' ?>">
                    <?= (int) $a['is_active'] === 1 ? 'Active' : 'Disabled' ?>
                  </button>
                </form>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<?php require __DIR__ . '/../includes/footer.php'; ?>
