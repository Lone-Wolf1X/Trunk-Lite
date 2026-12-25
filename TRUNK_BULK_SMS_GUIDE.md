# 📱 Bulk SMS in Nepal — Complete Fund, Registration & Trunk Setup Guide

**Made in Nepal 🇳🇵 · Trunk E-Commerce Platform · Developed & Managed by NextGen Innovations**

---

## 1. Bulk SMS ka "Fund" (Credit & Pricing) Kya Hota Hai?

Nepal me Bulk SMS **prepaid credit wallet** par chalta hai (NTC + Ncell dono networks cover hote hain):

- **How Credits Work:** Aap SMS gateway provider ko advance payment karte hain (e.g. NPR 2,000 / 5,000 / 10,000) aur wo aapke account me **SMS Credits** add karte hain.
- **Per-SMS Cost (Nepal Market Approx):**
  - Low volume (1,000–5,000 SMS): ~**NPR 1.20 – 1.50 / SMS**
  - Medium volume (10,000–50,000 SMS): ~**NPR 0.90 – 1.15 / SMS**
  - High volume (100,000+ SMS): ~**NPR 0.70 – 0.85 / SMS**
  - _(Note: 1 standard English SMS = 160 characters; Nepali Unicode SMS = 70 characters per credit.)_
- **Sender ID (`TRUNK`):** Aapke customer ko random number ki jagah sender name **`TRUNK`** (ya `NextGen`) dikhega. Iske liye NTA / operator approval lagta hai (usually 2–5 working days).

---

## 2. Nepal ke Popular Bulk SMS Providers & Kaise Lein

1. **Sparrow SMS** (`sparrowsms.com`) — Most widely used in Nepal (NTC + Ncell, reliable OTP delivery).
2. **Aakash SMS** (`aakashsms.com`) — Simple REST API, fast onboarding, affordable packages.
3. **SOCIO / Swift Technology / MeroSMS** — Good alternatives for transactional & promotional SMS.

### Lene ke Liye Required Documents (KYC):

1. Company Registration Certificate (`NextGen Innovations Pvt. Ltd.`)
2. PAN / VAT Certifixcate
3. Authorized person's Citizenship copy
4. Signed Sender ID Request Letter (for `TRUNK`)

### Account Lene ke Steps:

1. Provider ki website par business account create karein aur documents upload karein.
2. Prepaid SMS pack (e.g. NPR 2,000–5,000 starter fund) kharidein (eSewa/Khalti/Bank transfer se ho jata hai).
3. **Sender ID (`TRUNK`)** aur **API Token (`Authorization` / `token`)** dashboard se copy karein.

---

## 3. Trunk Website & API me Bulk SMS Kaise Setup Karein

Jab aapke paas Provider API Token + Sender ID (`TRUNK`) aa jaye, toh Trunk me is tarah plug-and-play setup hota hai:

### A. Credentials Safe Config (`config/sms.local.php` — gitignored)

```php
<?php
return [
    'enabled'   => true,
    'provider'  => 'sparrow', // sparrow | aakash
    'token'     => 'YOUR_PROVIDER_API_TOKEN',
    'sender_id' => 'TRUNK',
    'endpoint'  => 'https://api.sparrowsms.com/v2/sms/',
];
```

_(`.gitignore` me `config/sms.local.php` add karein taaki token Git me kabhi na jaye.)_

### B. Helper Function (`includes/sms_helper.php`)

```php
function send_trunk_sms(string $phone98, string $message): bool {
    $cfgFile = dirname(__DIR__) . '/config/sms.local.php';
    if (!is_file($cfgFile)) return false;
    $cfg = require $cfgFile;
    if (empty($cfg['enabled']) || empty($cfg['token'])) return false;

    $phone = preg_replace('/\D/', '', $phone98);
    if (strlen($phone) === 13 && strpos($phone, '977') === 0) {
        $phone = substr($phone, 3);
    }
    if (!preg_match('/^9[78]\d{8}$/', $phone)) return false;

    $ch = curl_init($cfg['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'token' => $cfg['token'],
            'from'  => $cfg['sender_id'],
            'to'    => $phone,
            'text'  => $message,
        ]),
        CURLOPT_TIMEOUT => 8,
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $code >= 200 && $code < 300;
}
```

### C. Kahan-Kahan Trigger Karein (Best ROI — Waste SMS Bachao):

| Trigger                             | SMS Template                                                                                                   | Cost Efficiency                |
| :---------------------------------- | :------------------------------------------------------------------------------------------------------------- | :----------------------------- |
| **Order Placed**                    | `"TRUNK: Order #TRK-2026-0001 received (NPR 1,200). Track: https://nextgeninnovations.com.np/trunk/track.php"` | High trust                     |
| **Payment Verified / Confirmed**    | `"TRUNK: Payment verified for #TRK-2026-0001. Your order is confirmed!"`                                       | High trust                     |
| **Dispatched (Courier + Tracking)** | `"TRUNK: Order #TRK-2026-0001 shipped via Pathao. Tracking: PTH12345."`                                        | Reduces support calls          |
| **Delivered**                       | `"TRUNK: Order #TRK-2026-0001 delivered. Thank you for shopping Made in Nepal!"`                               | Brand recall                   |
| **Mobile OTP (Optional)**           | `"TRUNK OTP: 482910 (valid 10 mins). Do not share."`                                                           | Only when email OTP isn't used |

> **Pro Tip:** Promotional Bulk SMS sirf un customers ko bhejein jinka `marketing_opt_in = 1` hai (`customers` table), aur har promotional SMS me opt-out/unsubscribe option rakhein.
