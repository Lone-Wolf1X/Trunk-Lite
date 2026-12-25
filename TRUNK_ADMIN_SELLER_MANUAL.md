# 📘 TRUNK — Complete Admin & Seller Manual
**Made in Nepal 🇳🇵 · Trunk E-Commerce Platform · Developed & Managed by NextGen Innovations**
**Live Storefront:** `https://nextgeninnovations.com.np/trunk/`
**Admin Panel:** `https://nextgeninnovations.com.np/trunk/admin/`
**Seller Panel:** `https://nextgeninnovations.com.np/trunk/seller/`

---

## 1. 🎯 Campaigns Kaise Create Karein (3 Tarike)

Trunk me campaigns ko **3 jagah** se manage kiya jata hai — har ek ka alag role hai:

### A. Season Campaigns + Product Deals (Countdown & Special Offers)
**Path:** `Admin Panel → Campaigns` (`admin/campaigns.php`)

1. **Create Season Campaign:**
   - **Name:** e.g. `Valentine Glow 2027` ya `Dashain Mega Sale`
   - **Slug:** URL-friendly name, e.g. `valentine-glow` (open hoga `campaign.php?slug=valentine-glow`)
   - **Season Tag:** `new_year`, `valentine`, `dashain`, `tihar`, etc.
   - **Start & End Date/Time:** `Asia/Kathmandu` timezone ke hisaab se set karein (countdown timer isi `end_at` par chalta hai).
   - **Banner Image:** Recommended `1600 × 500 px` (JPG/PNG/WebP, max 5MB).
   - **Optional Video:** MP4/WebM promo video.
   - **Theme Color:** Badge aur highlight color (e.g. `#E11D48` Valentine, `#2E8B57` Trunk Green).
   - **Active:** `Checked` karein taaki storefront par **Special Season Offers** section me dikhe.
2. **Add Deals to Campaign:**
   - Campaign card par **"Manage Deals"** (`admin/campaign-deals.php?id=X`) click karein.
   - Product select karein aur **Deal Type** choose karein:
     - **Percent (`percent`):** e.g. `20` → 20% OFF
     - **Flat (`flat`):** e.g. `500` → Rs. 500 OFF
     - **Price Override (`price_override`):** e.g. `999` → direct Rs. 999 fixed deal price
   - **Max Qty per Customer** (optional) aur **Deal Start/End** set karein.
   - Save karte hi storefront, product cards, cart, checkout aur Flutter apps me **automatically deal price apply** ho jayegi.

---

### B. Hero Slider & Campaign Image Banners
**Path:** `Admin Panel → Hero & Ticker` (`admin/banners.php`)

1. **Hero Banner (Homepage Top Full-Width Slider):**
   - **Position:** `hero` select karein.
   - **Image:** `1920 × 640 px` (3:1 wide landscape) upload karein.
   - **Title & Subtitle:** Clean, short headline (e.g. `"Shop Nepal's Best Hampers"`) aur 1-line subtitle.
   - **Button Text & Link:** e.g. `"Shop Now"` → `shop.php` ya `campaign.php?slug=valentine-glow`.
   - **Start / End Date & Sort Order:** Multiple hero slides add karenge toh 5-second auto-play carousel ban jayega.
2. **Campaign Image Banner (Homepage Mid-Section):**
   - **Position:** `campaign` select karein.
   - **Image:** `1200 × 450 px` upload karein.
   - **Link:** Target category (`shop.php?category=fashion-apparel`) ya campaign page.

---

### C. Announcement Ticker (Top Scrolling News Bar)
**Path:** `Admin Panel → Hero & Ticker` (`admin/banners.php`)
- **Text:** e.g. `"🇳🇵 Free Delivery in Kathmandu Valley on Orders Above NPR 2,500!"`
- **Link (optional):** e.g. `shop.php` ya `campaign.php`
- **Start / End Date + Active:** Active date window me navbar ke upar automatically scroll hota hai.

---

### D. Seasonal Visual Effects (Snowfall, Valentine, Holi, Dashain, Tihar)
**Path:** `Admin Panel → Seasonal Effects` (`admin/seasonal-effects.php`)
- **Master Toggle:** Ek click me poori website ke effects ON/OFF karein.
- **Date Schedule:** Har festival/season ke liye `Start Date/Time` aur `End Date/Time` (`Asia/Kathmandu`), `Intensity` (`low`/`medium`/`high`), `Priority`, aur `Settle on buttons/cards` set karein.
- **Live Preview:** Bina schedule change kiye kisi bhi effect ko **Preview** button se test karein.

---

## 2. 💸 Discounts, Offers, Pricing Rules & Vouchers Kaise Handle Karein

### A. Automatic Pricing Priority Order
Trunk me jab ek hi product par multiple discounts lag sakte hain, toh system **ye exact priority order** follow karta hai (aur `min_price_npr` floor se kabhi neeche nahi jaata):

1. **Campaign Deal** (`campaign_deals` — active date window me highest priority)
2. **Quantity Pricing Tiers** (`pricing_tiers` — e.g. Buy 1–4 @ Rs. 100, Buy 5–9 @ Rs. 95, Buy 10+ @ Rs. 90)
3. **Wholesale Price** (`is_wholesale = 1` aur `qty >= wholesale_min_qty`)
4. **Product Offer Price** (`offer_price_npr`, jab `offer_start` ≤ today ≤ `offer_end`)
5. **Admin Dynamic Pricing Rules** (`pricing_rules` — highest priority matching rule apply hota hai)
6. **Base Retail Price** (`price_npr`)

> **Price Floor Protection:** Agar product par `min_price_npr` set hai, toh discount lagne ke baad bhi final price `min_price_npr` se kam nahi hoga.

---

### B. Discounts Banane ke 4 Tarike

1. **Single Product Offer (Seller / Admin):**
   - `Seller Panel → Products` (`seller/products.php`) ya `Admin → Products` me product edit karein.
   - **MRP** (e.g. `1500` — strikethrough dikhega), **Price** (`1200`), **Offer Price** (`999`), aur **Offer Start / End Date** daalein.
   - Har price change `price_history` me automatically log hota hai.

2. **Quantity Tier Pricing (Buy More, Save More):**
   - `Seller Panel → Products` me **Pricing Type = `Tiered`** chunein.
   - Tiers add karein (e.g. `min_qty: 5, max_qty: 9, price_npr: 950, label: "Buy 5+ Save 5%"`).
   - Product detail page, cart, checkout, aur Flutter apps me quantity badhate hi rate automatically update ho jata hai.

3. **Global / Category / Loyalty Pricing Rules (Admin Only):**
   - **Path:** `Admin Panel → Pricing Rules` (`admin/pricing-rules.php`)
   - **Rule Types:**
     - `category_discount`: Kisi specific category par % off (e.g. Beauty 10% OFF).
     - `bulk_discount`: Minimum quantity par % off (e.g. Buy 5+ get 15% OFF).
     - `season_discount`: Season dates ke dauran automatic discount.
     - `first_order`: Naye customer ke **first order** par automatic discount.
     - `loyalty`: Returning/loyal customers (`silver`/`gold`/`platinum` tier based on `customer_loyalty.total_spent_npr`) ke liye automatic discount.
   - **Priority:** Higher number pehle apply hota hai (ek time par 1 best matching rule lagta hai).

4. **Wholesale MOQ Discount:**
   - Product me `is_wholesale = 1`, `wholesale_min_qty` (e.g. `10`), aur `wholesale_price_npr` set karein.

---

### C. Vouchers & Payment Verification Kaise Handle Karein

Trunk me abhi **Pay First (Manual QR + Voucher Upload)** aur **COD (Admin Controlled)** system chalta hai (koi third-party online gateway dependency nahi hai):

1. **Customer Checkout (`checkout.php` / `trunk_app`):**
   - Customer payment QR scan karke ya **eSewa / Khalti** number par exact `total_npr` transfer karta hai.
   - Checkout / Payment screen par customer **Name, Phone, Transaction Ref (`txn_ref`), aur Payment Voucher / Screenshot** upload karta hai.
   - Order `payment_status = 'under_verification'` aur `order_status = 'pending'` par rehta hai.
   - **Rule:** Jab tak payment verify nahi hota (`payment_status = 'verified'`), `pay_first` order dispatch/pack nahi ho sakta (database trigger enforced).

2. **Admin Payment Verification (`Admin Panel → Orders & Verify` → `admin/order-view.php?id=X`):**
   - Uploaded voucher/receipt image open karke bank/eSewa/Khalti statement se match karein.
   - **Duplicate Check:** System duplicate `txn_ref` ko automatically block karta hai.
   - **Confirm Payment** click karte hi:
     - `payment_status = 'verified'`
     - `order_status` automatically `confirmed` ho jata hai
     - Customer aur Seller dono ko **in-app + FCM push notification** milta hai.

> **Note on Promo / Coupon Codes:** Abhi platform par automatic discounts (**Campaign Deals, Pricing Rules, Tiers, Offers, First-Order & Loyalty**) built-in hain. Agar future me text-based coupon codes (e.g. `DASHAIN20`) chahiye hon, toh alag `coupons` module add kiya ja sakta hai.

---

## 3. 🖼️ Complete Image & Video Size Guide (All Sections)

System me `upload_and_optimize_image()` automatically JPG/PNG/WebP ko **WebP me compress** karta hai aur **square thumbnail (`-thumb.webp`)** generate karta hai. Best quality aur fast mobile loading ke liye niche diye exact dimensions use karein:

| Jagah (Section) | Recommended Size (px) | Aspect Ratio | Max File Size | Formats | Notes / Auto-Resize |
| :--- | :---: | :---: | :---: | :---: | :--- |
| **Hero Banner (Homepage Top)** | `1920 × 640` (min `1440 × 480`) | `3 : 1` (Landscape) | 5 MB | WebP, JPG, PNG | Desktop height `410px`, Mobile `310px` (`object-fit: cover`). Important subject **center-right** me rakhein kyunki text bottom-left par aata hai. |
| **Campaign Image Banner (Mid-Page)** | `1200 × 450` | `8 : 3` (Landscape) | 5 MB | WebP, JPG, PNG | `220px` height container me `cover` hota hai. |
| **Season Campaign Banner** | `1600 × 500` | `16 : 5` (Wide) | 5 MB | WebP, JPG, PNG | Server `maxWidth = 1600px` aur `400×400` thumb banata hai. |
| **Season Campaign Video** | `1280 × 720` (720p) | `16 : 9` | 15–20 MB | MP4, WebM | Mobile data par fast load ke liye H.264 MP4 compressed rakhein. |
| **Product Main & Gallery Images** | `1000 × 1000` (min `800 × 800`) | `1 : 1` (Square) | 5 MB | WebP, JPG, PNG | `.product-grid` aur Flutter `ProductCard` dono `1:1` square use karte hain. Server `maxWidth = 1200px` + `300×300` thumb banata hai. White/clean background best lagta hai. |
| **Category Icon / Image** | `256 × 256` (ya `512 × 512`) | `1 : 1` (Square) | 1 MB | PNG, WebP, SVG | Transparent PNG ya clean icon best hai. |
| **Category Banner** | `1400 × 350` | `4 : 1` (Wide) | 3 MB | WebP, JPG, PNG | `shop.php?category=...` ke header banner ke liye. |
| **Seller Shop Logo (Mandatory)** | `500 × 500` | `1 : 1` (Square) | **2 MB** | JPG, PNG, WebP | Server `maxWidth = 800px` + `300×300` thumb banata hai. Circular/rounded badge me crisp dikhne ke liye square upload karein. |
| **Seller Shop Banner (Optional)** | `1600 × 450` | `16 : 5` (Wide) | 5 MB | JPG, PNG, WebP | Server `maxWidth = 1600px` + `400×400` thumb banata hai. |
| **Brand Logo (`assets/images/logo.png`)** | `400 × 120` (transparent) | `~3 : 1` | 500 KB | PNG, WebP | Navbar me `36px` height par render hota hai. |
| **Favicons & App Icons** | `16×16`, `32×32`, `180×180` (Apple), `192×192`, `512×512` (Android) | `1 : 1` | 500 KB | PNG, ICO | `assets/images/` folder me already configured hain. |
| **KYC Documents (Citizenship, PAN, Reg, VAT)** | `1200–2000 px` wide (readable scan) | Any clear photo | **5 MB** | JPG, PNG, WebP, PDF | Text aur numbers clearly readable hone chahiye (no blur/glare). |
| **Customer Payment Voucher / Proof** | Phone screenshot (original) | Portrait / Any | 5 MB | JPG, PNG, WebP, PDF | Transaction ID, amount, aur date clearly visible honi chahiye. |
| **Admin Settlement Proof (Cheque/Bank/eSewa)** | `1200+ px` clear photo/PDF | Any | 5 MB | JPG, PNG, WebP, PDF | Seller panel me zoom viewer me check hota hai. |

---

### 💡 Quick Pro Tips for Best Visual Look
1. **Product Photos:** Hamesha **1:1 Square (`1000×1000`)** aur light/white background par upload karein — grid alignment ekdum premium dikhega.
2. **Hero Banners:** Text image ke andar mat likhein — system khud clean gradient overlay + headline + buttons image ke upar render karta hai. Clean lifestyle/product photography upload karein!
3. **File Size:** Upload se pehle heavy 10MB DSLR photos ko resize karne ki zaroorat nahi hai (bas 5MB ke andar rakhein), baaki WebP compression system khud kar leta hai.
