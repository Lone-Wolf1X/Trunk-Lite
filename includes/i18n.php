<?php
declare(strict_types=1);

function current_lang(): string
{
    if (isset($_GET['lang']) && in_array($_GET['lang'], ['en', 'ne'], true)) {
        $lang = $_GET['lang'];
        $_SESSION['lang'] = $lang;
        setcookie('trunk_lang', $lang, [
            'expires' => time() + 86400 * 365,
            'path' => '/',
            'samesite' => 'Lax',
        ]);
        return $lang;
    }
    if (!empty($_SESSION['lang']) && in_array($_SESSION['lang'], ['en', 'ne'], true)) {
        return $_SESSION['lang'];
    }
    if (!empty($_COOKIE['trunk_lang']) && in_array($_COOKIE['trunk_lang'], ['en', 'ne'], true)) {
        return $_COOKIE['trunk_lang'];
    }
    return 'en';
}

function lang_switch_url(string $targetLang): string
{
    $params = $_GET;
    $params['lang'] = $targetLang;
    $path = strtok((string) ($_SERVER['REQUEST_URI'] ?? 'index.php'), '?');
    return $path . '?' . http_build_query($params);
}

function __(string $key): string
{
    static $dict = [
        'en' => [
            'home' => 'Home',
            'shop' => 'Shop',
            'track_order' => 'Track Order',
            'profile' => 'Profile',
            'about' => 'About',
            'contact' => 'Contact',
            'bag' => 'Bag',
            'search_placeholder' => 'Search hampers...',
            'shop_collection' => 'Shop Collection',
            'browse' => 'Browse',
            'shop_by_category' => 'Shop by Category',
            'featured' => 'Featured',
            'latest_hampers' => 'Latest Hampers & Picks',
            'see_all' => 'See All',
            'add_to_bag' => 'Add to Bag',
            'add' => 'Add',
            'guest_checkout' => 'Guest Checkout',
            'delivery_address' => '1. Delivery Address',
            'payment_section' => '2. Scan QR / eSewa / Khalti & Upload Voucher',
            'place_order' => 'Place Order & Submit Voucher',
            'order_summary' => 'Order Summary',
            'subtotal' => 'Subtotal',
            'total_payable' => 'Total Payable',
            'seller_portal' => 'Seller Portal',
            'admin_portal' => 'Admin Portal',
            'whatsapp_chat' => 'Chat on WhatsApp',
        ],
        'ne' => [
            'home' => 'गृहपृष्ठ',
            'shop' => 'पसल',
            'track_order' => 'अर्डर ट्र्याक',
            'profile' => 'प्रोफाइल',
            'about' => 'हाम्रो बारेमा',
            'contact' => 'सम्पर्क',
            'bag' => 'झोला',
            'search_placeholder' => 'ह्याम्पर खोज्नुहोस्...',
            'shop_collection' => 'सङ्ग्रह हेर्नुहोस्',
            'browse' => 'छान्नुहोस्',
            'shop_by_category' => 'वर्ग अनुसार किन्नुहोस्',
            'featured' => 'विशेष',
            'latest_hampers' => 'नयाँ ह्याम्पर र सामग्रीहरू',
            'see_all' => 'सबै हेर्नुहोस्',
            'add_to_bag' => 'झोलामा थप्नुहोस्',
            'add' => 'थप्नुहोस्',
            'guest_checkout' => 'अतिथि चेकआउट',
            'delivery_address' => '१. डेलिभरी ठेगाना',
            'payment_section' => '२. QR / eSewa / Khalti भुक्तानी र भौचर अपलोड',
            'place_order' => 'अर्डर पक्का गर्नुहोस्',
            'order_summary' => 'अर्डर विवरण',
            'subtotal' => 'जम्मा रकम',
            'total_payable' => 'तिर्नुपर्ने कुल रकम',
            'seller_portal' => 'विक्रेता पोर्टल',
            'admin_portal' => 'एडमिन पोर्टल',
            'whatsapp_chat' => 'व्हाट्सएपमा कुरा गर्नुहोस्',
        ],
    ];
    $lang = current_lang();
    return $dict[$lang][$key] ?? $dict['en'][$key] ?? $key;
}
