# 🧪 TRUNK — Fresh End-to-End Testing Guide (From 0)
**Made in Nepal 🇳🇵 · Trunk E-Commerce Platform · Developed & Managed by NextGen Innovations**
**Live Storefront:** `https://nextgeninnovations.com.np/trunk/`
**Admin Panel:** `https://nextgeninnovations.com.np/trunk/admin/`
**Seller Panel:** `https://nextgeninnovations.com.np/trunk/seller/`

> **Database State:** Live server (`trunk_lite`) ab **0-state** par reset hai — saare demo products, orders, sellers, customers, campaigns, banners, settlements aur logs clean hain. **Admin account, 180 active categories (`26 L1 + 135 L2 + 19 L3`), `site_settings`, aur `seasonal_effects`** intact hain.

---

## Step 1: Admin Login & Basic Store Setup (5 min)
1. Open `https://nextgeninnovations.com.np/trunk/admin/login.php`
   - Username: `admin`
2. **Store Settings (`admin/settings.php`):**
   - Check `COD` switch (OFF by default), `WhatsApp Number`, `Valley Delivery Fee` (e.g. `120`), `eSewa Number`, `Khalti Number`, `Unpaid Order Expiry`.
3. **Hero Banner & Ticker (`admin/banners.php`):**
   - Add **1 Hero Banner** (`position = hero`, image `1920×640 px`, title, subtitle, button `"Shop Now"`, link `shop.php`).
   - Add **1 Announcement** (`text = "🇳🇵 Free Delivery on Orders Above NPR 2,500!"`, active dates).
   - **Verify:** `https://nextgeninnovations.com.np/trunk/` par scrolling ticker + framed hero banner dikhe.
4. **Seasonal Effects (`admin/seasonal-effects.php`):**
   - Master toggle ON/OFF test karein.
   - Storefront par Snowfall (buttons/cards par barf jama + melt/drip) aur `?effect_preview=valentine` (Admin preview) test karein.
5. **Categories (`admin/categories.php`):**
   - 26 L1 + 135 L2 + 19 L3 tree verify karein.
   - Ek L4 category add karne ki koshish karein → **blocked** ("Maximum category depth is 3 levels").

---

## Step 2: Seller 6-Step Onboarding & Admin KYC Approval (10 min)
1. Open `https://nextgeninnovations.com.np/trunk/seller/onboarding.php`
   - **Step 1 (Account):** Name, email, `98XXXXXXXX` phone, password → Email OTP verify karein.
   - **Step 2 (Shop Info):** Shop name, description, **Mandatory Logo upload** (bina logo submit karne par error aana chahiye), business type (`individual` / `business` / `company`).
   - **Step 3 (Categories):** L1 → L2 → L3 tree me se 2–3 categories select karein (Retail/Wholesale/Both).
   - **Step 4 (Business & KYC):** Citizenship/Registration no, PAN, Nepal Province/District address, aur KYC docs upload karein.
   - **Step 5 (Bank Details):** Bank name, account name, account no, branch, eSewa/ConnectIPS.
   - **Step 6 (Agreement):** Terms scroll karke accept karein → Submit → Seller dashboard par **"Pending Approval"** banner dikhe.
2. **Admin Seller Hub (`admin/seller-hub.php#pending`):**
   - Overview tab par KPIs + charts dekhein.
   - Pending tab me seller detail modal kholkar logo + KYC docs zoom karke dekhein.
   - **Verify KYC / Approve** click karein → Seller ko in-app + FCM push notification jayega.
3. **Seller Profile (`seller/profile.php`):**
   - Logo remove karne ki koshish → blocked (mandatory); logo replace & bank edit test karein.

---

## Step 3: Product Upload, Dynamic Pricing & Admin Approval (10 min)
1. **Seller Web (`seller/products.php`) OR Seller App (`trunk_seller`):**
   - Assigned category me **Product 1 (Fixed Price)** create karein (1000×1000 square image, MRP `1500`, Price `1200`, Offer `999`, Stock `15`).
   - **Product 2 (Tiered Pricing):** `pricing_type = tiered`, tiers add karein (e.g. `min_qty=3, price=900`, `min_qty=5, price=850`), `min_price_npr = 800`.
   - **Bulk CSV (`seller/products-bulk.php`):** Template download karke 2–3 products bulk upload test karein.
   - **Verify:** Jab tak admin approve na kare, ye products storefront par **nahi** dikhne chahiye!
2. **Admin Review (`admin/products.php` → `admin/product-review.php?id=X`):**
   - Ek product **Approve & Publish** karein, ek product **Reject** (reason ke saath) karein.
   - **Verify:** Approved product storefront & Customer App (`trunk_app`) par turant dikhe.

---

## Step 4: Season Campaigns & Admin Pricing Rules (5 min)
1. **Season Campaign (`admin/campaigns.php`):**
   - Campaign create karein (`name`, `slug`, `season_tag = valentine`, `1600×500` banner, active dates).
   - **Manage Deals (`admin/campaign-deals.php`):** Approved product par `20%` deal lagayein.
   - **Verify:** Homepage par "Special Season Offers" countdown + `campaign.php?slug=...` + product card par deal badge & deal price dikhe.
2. **Pricing Rules (`admin/pricing-rules.php`) & Overview (`admin/pricing-overview.php`):**
   - Ek `first_order` (e.g. 10% off) ya `category_discount` rule create karein.
   - `seller/pricing.php` par seller ko active platform rules + price history dikhe.

---

## Step 5: Customer Auth, Guest Checkout, Payment QR & Verification (10 min)
1. **Customer Registration (`customer-register.php`) OR Customer App (`trunk_app`):**
   - Register karte waqt Terms + Privacy + **18+ / Guardian Age Consent** check karein (optional marketing box unchecked rakhein).
   - Email OTP verify → password set → `customer-account.php`.
   - Duplicate mobile (`98XXXXXXXX`) se dobara register karne par block verify karein.
2. **Cart & Tier Pricing (`product.php` → `cart.php`):**
   - Tiered product me qty `3` aur `5` select karke tier price update verify karein.
   - `product.php` par **Liquid Heart** favorite button toggle test karein.
3. **Checkout & Pay-First QR (`checkout.php`):**
   - Address select/fill karein (Nepal Province → District → Municipality → Ward).
   - Summary me exact Subtotal + Delivery Fee (**No Hidden Fees**) verify karein.
   - Order place karein → `payment.php` par QR + eSewa/Khalti number dikhe → Customer name, phone, unique `txn_ref`, aur voucher screenshot upload karein.
   - **Verify:** `orders.payment_status = 'under_verification'`, seller isse abhi **Pack/Dispatch nahi** kar sakta!
4. **Admin Payment Verification (`admin/orders.php` → `admin/order-view.php?id=X`):**
   - Uploaded voucher dekhein → **Confirm Payment** click karein.
   - **Verify:** `payment_status = 'verified'`, `order_status` auto `confirmed`, customer + seller ko notification & FCM push mile.
   - Same `txn_ref` dobara submit karke duplicate check verify karein.

---

## Step 6: Order Lifecycle, Tracking & Auto Seller Earnings (10 min)
1. **Seller (`seller/order-view.php` OR `trunk_seller` App):**
   - `confirmed` → **Mark Packed** click karein.
   - `packed` → **Mark Dispatched** click karein → Courier (`Nepal Post` / `Pathao` / `Aramex`), Tracking Code, Delivery Estimate daalein (`tracking_url` auto-generate hoga).
   - **Add Tracking Event** (`in_transit`, `out_for_delivery` + location) add karein.
   - **Customer (`track.php` & `trunk_app` Order Detail):** 5-step timeline + courier tracking link + `order_tracking_events` timeline verify karein.
   - Seller **Mark Delivered** click karein → **Verify:** `vendors.pending_balance` aur `vendors.total_earnings` automatically credit ho jaye!

---

## Step 7: Inventory Module (Batches, Alerts, Adjust) (5 min)
1. **Seller Inventory (`seller/inventory.php` OR `trunk_seller`):**
   - Product par `low_stock_threshold = 5` set karein.
   - **Restock** (Qty `10`, Cost `600`, Batch No `B-001`, Expiry `7 days from now`).
   - **Adjust (-8)** (Reason: `damage`) → Stock `2` ho jayega → `low_stock` aur `expiry_soon` alerts automatically trigger honge + FCM push!
   - **Stock History Modal** me `Logs` aur `Batches` tabs check karein.
   - `seller/inventory-alerts.php` par alert resolve karein.
   - `admin/inventory.php` par all-sellers stock overview + CSV export check karein.

---

## Step 8: Manual Settlements & Proof Verification (5 min)
1. **Admin (`admin/settlement-new.php` → `admin/settlements.php`):**
   - Seller ka pending balance dekhein → Settlement create karein (eSewa / Bank / Cheque) + **Proof upload** karein.
2. **Seller (`seller/settlements.php` → `seller/settlement-view.php` OR `trunk_seller`):**
   - Proof image/PDF zoom karke dekhein → **Confirm Received** (ya **Raise Dispute**) test karein.

---

## Step 9: Privacy, Consent, Audit Logs & UI Polish (5 min)
1. **Cookie Banner & Policy:** Incognito window me `https://nextgeninnovations.com.np/trunk/` kholein → **Essential Only / Preferences / Accept All** banner check karein + `legal/cookies.php`.
2. **Unsubscribe & Hold-to-Delete:**
   - `unsubscribe.php` test karein.
   - `customer-account.php#privacy` par Marketing toggle (**Toggle Squash**) aur **Hold 1s to Delete My Data** button test karein.
3. **Audit Logs (`admin/audit-logs.php`) & Seller Activity (`seller/activity.php`):**
   - Check karein ki aapke upar ke saare actions (**Who, When, Action, Details, IP**) properly logged aur filterable hain!
4. **Security Quick Check:**
   - `https://nextgeninnovations.com.np/trunk/api/v1/config/firebase-service-account.json` → `403 Forbidden`
   - `https://nextgeninnovations.com.np/trunk/config/config.php` → `403 Forbidden`
