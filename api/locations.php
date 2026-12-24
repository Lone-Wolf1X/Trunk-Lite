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
    return match ($np) {
        'कोशी प्रदेश' => 'Koshi Province',
        'मधेश प्रदेश' => 'Madhesh Province',
        'बागमती प्रदेश' => 'Bagmati Province',
        'गण्डकी प्रदेश' => 'Gandaki Province',
        'लुम्बिनी प्रदेश' => 'Lumbini Province',
        'कर्णाली प्रदेश' => 'Karnali Province',
        'सुदूरपश्चिम प्रदेश' => 'Sudurpashchim Province',
        default => $np,
    };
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
        'पर्वत' => 'Parbat', 'बागलुङ' => 'Baglung', 'रुकुम पूर्व' => 'Rukum East', 'रोल्पा' => 'Rolpa',
        'प्यूठान' => 'Pyuthan', 'गुल्मी' => 'Gulmi', 'अर्घाखाँची' => 'Arghakhanchi', 'पाल्पा' => 'Palpa',
        'नवलपरासी पश्चिम' => 'Nawalparasi West', 'रुपन्देही' => 'Rupandehi', 'कपिलवस्तु' => 'Kapilvastu',
        'दाङ' => 'Dang', 'बाँके' => 'Banke', 'बर्दिया' => 'Bardiya', 'रुकुम पश्चिम' => 'Rukum West',
        'सल्यान' => 'Salyan', 'डोल्पा' => 'Dolpa', 'जुम्ला' => 'Jumla', 'मुगु' => 'Mugu',
        'हुम्ला' => 'Humla', 'कालिकोट' => 'Kalikot', 'जाजरकोट' => 'Jajarkot', 'दैलेख' => 'Dailekh',
        'सुर्खेत' => 'Surkhet', 'बाजुरा' => 'Bajura', 'बझाङ' => 'Bajhang', 'दार्चुला' => 'Darchula',
        'बैतडी' => 'Baitadi', 'डडेल्धुरा' => 'Dadeldhura', 'डोटी' => 'Doti', 'अछाम' => 'Achham',
        'कैलाली' => 'Kailali', 'कञ्चनपुर' => 'Kanchanpur',
    ];
    $k = trim($np);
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
    $str = str_replace(['महानगरपालिका', 'उपमहानगरपालिका', 'नगरपालिका', 'गाउँपालिका'], ['Metropolitan City', 'Sub-Metropolitan City', 'Municipality', 'Rural Municipality'], $str);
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

$pdo = db();

try {
    if ($type === 'provinces') {
        $rows = $pdo->query(
            'SELECT DISTINCT TRIM(province_np) AS np, COALESCE(NULLIF(province_en, ""), "") AS en
             FROM operation_hub_blacklisting.nepal_locations
             ORDER BY id ASC'
        )->fetchAll();
        $data = array_map(static function ($r) use ($lang) {
            $en = $r['en'] !== '' ? $r['en'] : nepal_province_en($r['np']);
            return ['value' => $r['np'], 'label' => $lang === 'ne' ? $r['np'] : $en];
        }, $rows);
        echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($type === 'districts' && $province !== '') {
        $stmt = $pdo->prepare(
            'SELECT DISTINCT TRIM(district_np) AS np, COALESCE(NULLIF(district_en, ""), "") AS en
             FROM operation_hub_blacklisting.nepal_locations
             WHERE TRIM(province_np) = ? OR province_en = ?
             ORDER BY np ASC'
        );
        $stmt->execute([$province, $province]);
        $data = array_map(static function ($r) use ($lang) {
            $en = $r['en'] !== '' ? $r['en'] : nepal_district_en($r['np']);
            return ['value' => $r['np'], 'label' => $lang === 'ne' ? $r['np'] : $en];
        }, $stmt->fetchAll());
        echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($type === 'municipalities' && $province !== '' && $district !== '') {
        $stmt = $pdo->prepare(
            'SELECT TRIM(municipality_vdc_np) AS np, COALESCE(NULLIF(municipality_vdc_en, ""), "") AS en, ward_count
             FROM operation_hub_blacklisting.nepal_locations
             WHERE (TRIM(province_np) = ? OR province_en = ?)
               AND (TRIM(district_np) = ? OR district_en = ?)
             ORDER BY np ASC'
        );
        $stmt->execute([$province, $province, $district, $district]);
        $data = array_map(static function ($r) use ($lang) {
            $en = $r['en'] !== '' ? $r['en'] : devanagari_to_roman($r['np']);
            return [
                'value' => $lang === 'ne' ? $r['np'] : $en,
                'label' => $lang === 'ne' ? $r['np'] : $en,
                'ward_count' => (int) $r['ward_count'],
            ];
        }, $stmt->fetchAll());
        echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Invalid parameters']);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not load locations']);
}
