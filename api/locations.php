<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

$type = (string) ($_GET['type'] ?? 'provinces');
$province = trim((string) ($_GET['province'] ?? ''));
$district = trim((string) ($_GET['district'] ?? ''));
$lang = ($_GET['lang'] ?? 'en') === 'ne' ? 'ne' : 'en';

function nepal_province_en(string $np): string
{
    $np = trim($np);
    static $map = [
        'कोशी प्रदेश' => 'Koshi Province',
        'मधेश प्रदेश' => 'Madhesh Province',
        'बागमती प्रदेश' => 'Bagmati Province',
        'गण्डकी प्रदेश' => 'Gandaki Province',
        'लुम्बिनी प्रदेश' => 'Lumbini Province',
        'कर्णाली प्रदेश' => 'Karnali Province',
        'सुदूरपश्चिम प्रदेश' => 'Sudurpashchim Province',
    ];
    return $map[$np] ?? $np;
}

function nepal_district_en(string $np): string
{
    static $map = [
        'ताप्लेजुङ' => 'Taplejung', 'पाँचथर' => 'Panchthar', 'इलाम' => 'Ilam', 'झापा' => 'Jhapa',
        'मोरङ' => 'Morang', 'सुनसरी' => 'Sunsari', 'धनकुटा' => 'Dhankuta', 'तेह्रथुम' => 'Terhathum',
        'संखुवासभा' => 'Sankhuwasabha', 'भोजपुर' => 'Bhojpur', 'सोलुखुम्बु' => 'Solukhumbu', 'ओखलढुंगा' => 'Okhaldhunga',
        'खोटाङ' => 'Khotang', 'उदयपुर' => 'Udayapur', 'सप्तरी' => 'Saptari', 'सिराहा' => 'Siraha',
        'धनुषा' => 'Dhanusha', 'महोत्तरी' => 'Mahottari', 'सर्लाही' => 'Sarlahi', 'रौतहट' => 'Rautahat',
        'बारा' => 'Bara', 'पर्सा' => 'Parsa', 'दोलखा' => 'Dolakha', 'सिन्धुपाल्चोक' => 'Sindhupalchok',
        'रसुवा' => 'Rasuwa', 'धादिङ' => 'Dhading', 'नुवाकोट' => 'Nuwakot', 'काठमाण्डौ' => 'Kathmandu',
        'भक्तपुर' => 'Bhaktapur', 'ललितपुर' => 'Lalitpur', 'काभ्रेपलाञ्चोक' => 'Kavrepalanchok', 'रामेछाप' => 'Ramechhap',
        'सिन्धुली' => 'Sindhuli', 'मकवानपुर' => 'Makwanpur', 'चितवन' => 'Chitwan', 'गोरखा' => 'Gorkha',
        'मनाङ' => 'Manang', 'मुस्ताङ' => 'Mustang', 'म्याग्दी' => 'Myagdi', 'कास्की' => 'Kaski',
        'लमजुङ' => 'Lamjung', 'तनहुँ' => 'Tanahun', 'नवलपरासी पूर्व' => 'Nawalparasi East', 'स्याङ्जा' => 'Syangja',
        'पर्वत' => 'Parbat', 'बागलुङ' => 'Baglung', 'बाग्लुङ' => 'Baglung', 'रुकुम पूर्व' => 'Rukum East', 'रोल्पा' => 'Rolpa',
        'प्यूठान' => 'Pyuthan', 'प्युठान' => 'Pyuthan', 'गुल्मी' => 'Gulmi', 'अर्घाखाँची' => 'Arghakhanchi', 'पाल्पा' => 'Palpa',
        'नवलपरासी पश्चिम' => 'Nawalparasi West', 'नवलपरासी (बर्दघाट सुस्ता पश्चिम)' => 'Nawalparasi West',
        'रुपन्देही' => 'Rupandehi', 'रूपन्देही' => 'Rupandehi', 'कपिलवस्तु' => 'Kapilvastu',
        'दाङ' => 'Dang', 'बाँके' => 'Banke', 'बर्दिया' => 'Bardiya', 'रुकुम पश्चिम' => 'Rukum West',
        'सल्यान' => 'Salyan', 'डोल्पा' => 'Dolpa', 'जुम्ला' => 'Jumla', 'मुगु' => 'Mugu',
        'हुम्ला' => 'Humla', 'कालिकोट' => 'Kalikot', 'जाजरकोट' => 'Jajarkot', 'दैलेख' => 'Dailekh',
        'सुर्खेत' => 'Surkhet', 'बाजुरा' => 'Bajura', 'बझाङ' => 'Bajhang', 'दार्चुला' => 'Darchula',
        'बैतडी' => 'Baitadi', 'डडेल्धुरा' => 'Dadeldhura', 'डडेलधुरा' => 'Dadeldhura', 'डोटी' => 'Doti', 'अछाम' => 'Achham',
        'कैलाली' => 'Kailali', 'कञ्चनपुर' => 'Kanchanpur',
        'काठमाडौ' => 'Kathmandu', 'काठमाण्डौ' => 'Kathmandu',
        'नवलपरासी (बर्दघाट सुस्ता पूर्व)' => 'Nawalparasi East',
        'स्याङजा' => 'Syangja',
    ];
    $k = preg_replace('/[\x{200B}-\x{200D}\x{FEFF}]/u', '', trim($np));
    return $map[$k] ?? $k;
}

function devanagari_to_roman(string $str): string
{
    static $vowels = ['अ'=>'a','आ'=>'aa','इ'=>'i','ई'=>'i','उ'=>'u','ऊ'=>'u','ए'=>'e','ऐ'=>'ai','ओ'=>'o','औ'=>'au','ऋ'=>'ri'];
    static $matras = ['ा'=>'a','ि'=>'i','ी'=>'i','ु'=>'u','ू'=>'u','े'=>'e','ै'=>'ai','ो'=>'o','ौ'=>'au','ृ'=>'ri','ं'=>'n','ँ'=>'n','ः'=>'h'];
    static $cons = [
        'क'=>'k','ख'=>'kh','ग'=>'g','घ'=>'gh','ङ'=>'ng','च'=>'ch','छ'=>'chh','ज'=>'j','झ'=>'jh','ञ'=>'ny',
        'ट'=>'t','ठ'=>'th','ड'=>'d','ढ'=>'dh','ण'=>'n','त'=>'t','थ'=>'th','द'=>'d','ध'=>'dh','न'=>'n',
        'प'=>'p','फ'=>'ph','ब'=>'b','भ'=>'bh','म'=>'m','य'=>'y','र'=>'r','ल'=>'l','व'=>'w','श'=>'sh',
        'ष'=>'sh','स'=>'s','ह'=>'h','क्ष'=>'ksh','त्र'=>'tr','ज्ञ'=>'gy',
    ];
    $str = str_replace(['महानगरपालिका', 'उपमहानगरपालिका', 'नगरपालिका', 'गाउँपालिका'], [' Metropolitan City', ' Sub-Metropolitan City', ' Municipality', ' Rural Municipality'], $str);
    $chars = preg_split('//u', $str, -1, PREG_SPLIT_NO_EMPTY);
    $out = '';
    $n = count($chars);
    for ($i = 0; $i < $n; $i++) {
        $ch = $chars[$i];
        $next = $chars[$i + 1] ?? '';
        if (isset($cons[$ch])) {
            $out .= $cons[$ch];
            if ($next === '्') {
                $i++;
            } elseif (!isset($matras[$next]) && $next !== ' ' && $next !== '') {
                $out .= 'a';
            }
        } elseif (isset($vowels[$ch])) {
            $out .= $vowels[$ch];
        } elseif (isset($matras[$ch])) {
            $out .= $matras[$ch];
        } else {
            $out .= $ch;
        }
    }
    return ucwords(trim(preg_replace('/\s+/', ' ', $out)));
}

function resolve_location_table(PDO $pdo): ?string
{
    foreach (['nepal_locations', 'operation_hub_blacklisting.nepal_locations'] as $table) {
        try {
            $pdo->query("SELECT 1 FROM {$table} LIMIT 1");
            return $table;
        } catch (Throwable $e) {
            // Try next source
        }
    }
    return null;
}

function load_locations_json(): array
{
    static $rows = null;
    if ($rows !== null) {
        return $rows;
    }
    $path = __DIR__ . '/../database/nepal_locations.json';
    if (!is_file($path)) {
        $rows = [];
        return $rows;
    }
    $decoded = json_decode((string) file_get_contents($path), true);
    $rows = is_array($decoded) ? $decoded : [];
    return $rows;
}

function query_locations_from_db(PDO $pdo, string $table, string $type, string $province, string $district, string $lang): ?array
{
    if ($type === 'provinces') {
        $rows = $pdo->query(
            "SELECT TRIM(province_np) AS np, MAX(COALESCE(NULLIF(TRIM(province_en), ''), '')) AS en
             FROM {$table}
             GROUP BY TRIM(province_np)
             ORDER BY MIN(id) ASC"
        )->fetchAll();

        return array_map(static function ($r) use ($lang) {
            $en = $r['en'] !== '' ? $r['en'] : nepal_province_en($r['np']);
            $label = $lang === 'ne' ? $r['np'] : $en;
            return ['value' => $label, 'label' => $label];
        }, $rows);
    }

    if ($type === 'districts' && $province !== '') {
        $stmt = $pdo->prepare(
            "SELECT TRIM(district_np) AS np, MAX(COALESCE(NULLIF(TRIM(district_en), ''), '')) AS en
             FROM {$table}
             WHERE TRIM(province_np) = ? OR TRIM(province_en) = ?
             GROUP BY TRIM(district_np)
             ORDER BY MIN(id) ASC"
        );
        $stmt->execute([$province, $province]);
        $rows = $stmt->fetchAll();

        // Fallback if table has empty province_en and client passed English province name
        if (!$rows) {
            $all = $pdo->query(
                "SELECT TRIM(province_np) AS p_np, TRIM(district_np) AS np, MAX(COALESCE(NULLIF(TRIM(district_en), ''), '')) AS en
                 FROM {$table}
                 GROUP BY TRIM(province_np), TRIM(district_np)
                 ORDER BY MIN(id) ASC"
            )->fetchAll();
            $rows = array_values(array_filter($all, static fn ($r) => nepal_province_en($r['p_np']) === $province));
        }

        return array_map(static function ($r) use ($lang) {
            $en = $r['en'] !== '' ? $r['en'] : nepal_district_en($r['np']);
            $label = $lang === 'ne' ? $r['np'] : $en;
            return ['value' => $label, 'label' => $label];
        }, $rows);
    }

    if ($type === 'municipalities' && $province !== '' && $district !== '') {
        $stmt = $pdo->prepare(
            "SELECT TRIM(municipality_vdc_np) AS np, COALESCE(NULLIF(TRIM(municipality_vdc_en), ''), '') AS en, ward_count
             FROM {$table}
             WHERE (TRIM(province_np) = ? OR TRIM(province_en) = ?)
               AND (TRIM(district_np) = ? OR TRIM(district_en) = ?)
             ORDER BY np ASC"
        );
        $stmt->execute([$province, $province, $district, $district]);
        $rows = $stmt->fetchAll();

        if (!$rows) {
            $all = $pdo->query(
                "SELECT TRIM(province_np) AS p_np, TRIM(district_np) AS d_np, TRIM(municipality_vdc_np) AS np,
                        COALESCE(NULLIF(TRIM(municipality_vdc_en), ''), '') AS en, ward_count
                 FROM {$table}
                 ORDER BY np ASC"
            )->fetchAll();
            $rows = array_values(array_filter($all, static function ($r) use ($province, $district) {
                $pOk = $r['p_np'] === $province || nepal_province_en($r['p_np']) === $province;
                $dOk = $r['d_np'] === $district || nepal_district_en($r['d_np']) === $district;
                return $pOk && $dOk;
            }));
        }

        return array_map(static function ($r) use ($lang) {
            $en = $r['en'] !== '' ? $r['en'] : devanagari_to_roman($r['np']);
            $label = $lang === 'ne' ? $r['np'] : $en;
            return [
                'value' => $label,
                'label' => $label,
                'ward_count' => max(1, (int) $r['ward_count']),
            ];
        }, $rows);
    }

    return null;
}

function query_locations_from_json(string $type, string $province, string $district, string $lang): ?array
{
    $all = load_locations_json();
    if (!$all) {
        return null;
    }

    if ($type === 'provinces') {
        $seen = [];
        $out = [];
        foreach ($all as $r) {
            $np = trim((string) ($r['province_np'] ?? ''));
            if ($np === '' || isset($seen[$np])) {
                continue;
            }
            $seen[$np] = true;
            $en = trim((string) ($r['province_en'] ?? '')) ?: nepal_province_en($np);
            $label = $lang === 'ne' ? $np : $en;
            $out[] = ['value' => $label, 'label' => $label];
        }
        return $out;
    }

    if ($type === 'districts' && $province !== '') {
        $seen = [];
        $out = [];
        foreach ($all as $r) {
            $pNp = trim((string) ($r['province_np'] ?? ''));
            $pEn = trim((string) ($r['province_en'] ?? '')) ?: nepal_province_en($pNp);
            if ($pNp !== $province && $pEn !== $province) {
                continue;
            }
            $dNp = trim((string) ($r['district_np'] ?? ''));
            if ($dNp === '' || isset($seen[$dNp])) {
                continue;
            }
            $seen[$dNp] = true;
            $dEn = trim((string) ($r['district_en'] ?? '')) ?: nepal_district_en($dNp);
            $label = $lang === 'ne' ? $dNp : $dEn;
            $out[] = ['value' => $label, 'label' => $label];
        }
        return $out;
    }

    if ($type === 'municipalities' && $province !== '' && $district !== '') {
        $out = [];
        foreach ($all as $r) {
            $pNp = trim((string) ($r['province_np'] ?? ''));
            $pEn = trim((string) ($r['province_en'] ?? '')) ?: nepal_province_en($pNp);
            $dNp = trim((string) ($r['district_np'] ?? ''));
            $dEn = trim((string) ($r['district_en'] ?? '')) ?: nepal_district_en($dNp);
            if (($pNp !== $province && $pEn !== $province) || ($dNp !== $district && $dEn !== $district)) {
                continue;
            }
            $mNp = trim((string) ($r['municipality_vdc_np'] ?? ''));
            $mEn = trim((string) ($r['municipality_vdc_en'] ?? '')) ?: devanagari_to_roman($mNp);
            $label = $lang === 'ne' ? $mNp : $mEn;
            $out[] = [
                'value' => $label,
                'label' => $label,
                'ward_count' => max(1, (int) ($r['ward_count'] ?? 1)),
            ];
        }
        usort($out, static fn ($a, $b) => strcmp($a['label'], $b['label']));
        return $out;
    }

    return null;
}

try {
    if (!in_array($type, ['provinces', 'districts', 'municipalities'], true)) {
        echo json_encode(['ok' => false, 'error' => 'Invalid parameters']);
        exit;
    }
    if ($type === 'districts' && $province === '') {
        echo json_encode(['ok' => false, 'error' => 'Province parameter is required']);
        exit;
    }
    if ($type === 'municipalities' && ($province === '' || $district === '')) {
        echo json_encode(['ok' => false, 'error' => 'Province and district parameters are required']);
        exit;
    }

    $data = null;
    try {
        $pdo = db();
        $table = resolve_location_table($pdo);
        if ($table !== null) {
            $data = query_locations_from_db($pdo, $table, $type, $province, $district, $lang);
        }
    } catch (Throwable $dbErr) {
        // Fall back to bundled JSON dataset
    }

    if (!$data) {
        $data = query_locations_from_json($type, $province, $district, $lang);
    }

    if ($data === null) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Could not load locations']);
        exit;
    }

    echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not load locations']);
}
