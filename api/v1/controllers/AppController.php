<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/includes/app_release_helper.php';

class AppController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function version(): void
    {
        $appKey = strtolower(trim((string) ($_GET['app'] ?? 'customer')));
        if (!in_array($appKey, ['customer', 'seller'], true)) {
            $appKey = 'customer';
        }
        $currentCode = max(0, (int) ($_GET['current_code'] ?? 0));

        $release = get_latest_app_release($this->pdo, $appKey);
        if (!$release) {
            json_success('No release published yet.', [
                'app_key'             => $appKey,
                'latest_version_code' => $currentCode,
                'latest_version_name' => null,
                'update_available'    => false,
                'force_update'        => false,
                'apk_url'             => null,
                'sha256'              => null,
                'file_size_bytes'     => 0,
                'release_notes'       => null,
                'download_page_url'   => app_release_public_url('download-app.php'),
            ]);
        }

        $latestCode = (int) $release['version_code'];
        $updateAvailable = $currentCode > 0 ? ($latestCode > $currentCode) : true;

        json_success('Latest release fetched.', [
            'app_key'             => $appKey,
            'latest_version_code' => $latestCode,
            'latest_version_name' => (string) $release['version_name'],
            'update_available'    => $updateAvailable,
            'force_update'        => (int) $release['force_update'] === 1,
            'apk_url'             => app_release_public_url((string) $release['apk_path']),
            'sha256'              => (string) $release['sha256_hash'],
            'file_size_bytes'     => (int) $release['file_size_bytes'],
            'release_notes'       => $release['release_notes'] ? (string) $release['release_notes'] : null,
            'published_at'        => (string) $release['created_at'],
            'download_page_url'   => app_release_public_url('download-app.php'),
        ]);
    }
}
