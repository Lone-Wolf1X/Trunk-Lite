# Trunk E-Commerce — Google Play Store Upload Guide

> **Platform:** Trunk Lite (Made in Nepal 🇳🇵 • Developed & Managed by NextGen Innovations)  
> **Apps:**
> - **Customer App (`trunk_app`)** — Package: `com.trunk.trunk_app` (Public listing)
> - **Seller App (`trunk_seller`)** — Package: `com.trunk.seller` (Unlisted / Private store management)

---

## 1. Prerequisites

1. **Google Play Console Account** (`https://play.google.com/console`) — One-time \$25 registration fee + identity verification.
2. **Release Keystore (`.jks`)** — Play Store rejects debug-signed builds. Never lose your release keystore or password!
3. **Store Assets Ready:**
   - App Icon: `512 × 512 px` PNG (32-bit, no alpha)
   - Feature Graphic: `1024 × 500 px` PNG/JPG
   - Phone Screenshots: Minimum **2** (recommended **4–6**) `1080 × 1920` or `9:16` screenshots (use the **Welcome Tour** in Profile + Home + Product Detail + Checkout)
   - Short Description (max 80 chars) + Full Description (max 4000 chars)
4. **Live Legal URLs (Already Live):**
   - Privacy Policy: `https://nextgeninnovations.com.np/trunk/legal/privacy.php`
   - Terms of Service: `https://nextgeninnovations.com.np/trunk/legal/terms.php`
   - Refund / Return Policy: `https://nextgeninnovations.com.np/trunk/legal/returns.php`
   - Contact / Support: `https://nextgeninnovations.com.np/trunk/legal/contact.php`

---

## 2. Step 1 — Generate Release Keystores (One-Time)

Keep your keystores **outside** the git repo (e.g., `~/keystores/`), and back them up in a password manager / encrypted drive.

```bash
mkdir -p ~/keystores

# 1. Customer App keystore
keytool -genkey -v \
  -keystore ~/keystores/trunk-customer-release.jks \
  -keyalg RSA -keysize 2048 -validity 10000 \
  -alias trunk_customer

# 2. Seller App keystore
keytool -genkey -v \
  -keystore ~/keystores/trunk-seller-release.jks \
  -keyalg RSA -keysize 2048 -validity 10000 \
  -alias trunk_seller
```

### Extract Release SHA-1 & SHA-256 (Required for Google Sign-In)

```bash
keytool -list -v \
  -keystore ~/keystores/trunk-customer-release.jks \
  -alias trunk_customer | grep -E "SHA1:|SHA256:"
```

Add both **SHA-1** and **SHA-256** to **Firebase Console → `trunk1-c733f` → Project Settings → Your Apps → `com.trunk.trunk_app` → Add fingerprint**, then re-download `google-services.json` into `trunk_app/android/app/google-services.json`.

> **Important (Play App Signing):** When Google Play App Signing is enabled, Google also generates an **App signing key certificate** in **Play Console → Setup → App signing**. Copy that **App signing SHA-1 & SHA-256** and add it to Firebase Console too, otherwise Google Sign-In will fail on Play Store downloads!

---

## 3. Step 2 — Configure Release Signing in Gradle

### A. Customer App (`trunk_app`)
Create `trunk_app/android/key.properties` (already gitignored):

```properties
storePassword=YOUR_STORE_PASSWORD
keyPassword=YOUR_KEY_PASSWORD
keyAlias=trunk_customer
storeFile=/Users/abhisekpaswan/keystores/trunk-customer-release.jks
```

In `trunk_app/android/app/build.gradle`, load `key.properties` above `android { ... }` and set `signingConfigs.release`, then point `buildTypes.release` to `signingConfig signingConfigs.release`.

### B. Seller App (`trunk_seller`)
Create `trunk_seller/android/key.properties`:

```properties
storePassword=YOUR_STORE_PASSWORD
keyPassword=YOUR_KEY_PASSWORD
keyAlias=trunk_seller
storeFile=/Users/abhisekpaswan/keystores/trunk-seller-release.jks
```

Update `trunk_seller/android/app/build.gradle` `buildTypes.release` to use `signingConfigs.release`.

---

## 4. Step 3 — Build Signed `.aab` (App Bundle)

Play Store requires `.aab` (Android App Bundle), not `.apk`. Increment `--build-number` on every upload.

### Customer App (`trunk_app`)
```bash
cd "/Applications/XAMPP/xamppfiles/htdocs/Trunk Lite/trunk_app"
/Users/abhisekpaswan/flutter/bin/flutter clean
/Users/abhisekpaswan/flutter/bin/flutter pub get
/Users/abhisekpaswan/flutter/bin/flutter build appbundle --release --build-name=1.0.2 --build-number=4
```
Output: `trunk_app/build/app/outputs/bundle/release/app-release.aab`

### Seller App (`trunk_seller`)
```bash
cd "/Applications/XAMPP/xamppfiles/htdocs/Trunk Lite/trunk_seller"
/Users/abhisekpaswan/flutter/bin/flutter clean
/Users/abhisekpaswan/flutter/bin/flutter pub get
/Users/abhisekpaswan/flutter/bin/flutter build appbundle --release --build-name=1.0.2 --build-number=4
```
Output: `trunk_seller/build/app/outputs/bundle/release/app-release.aab`

---

## 5. Step 4 — Google Play Console Setup

Repeat for **Customer App (`trunk_app`)** and **Seller App (`trunk_seller`)**:

1. **Create App:**
   - **Customer App:** Name: `Trunk — Online Shopping Nepal` | App | Free | Public.
   - **Seller App:** Name: `Trunk Seller` | App | Free. After publishing, go to **Setup → Advanced settings → Managed Google Play / Unlisted app** if you want it unlisted (accessible only via direct link to registered sellers).
2. **App Content Checklist (Mandatory):**
   - **Privacy Policy:** `https://nextgeninnovations.com.np/trunk/legal/privacy.php`
   - **App Access:**
     - For `trunk_app`: Select *"All or some functionality is restricted"* and provide a **demo customer account** (email + password) so Google reviewers can test Cart, Checkout, and Profile.
     - For `trunk_seller`: Provide a **demo approved seller account** (email + password) so reviewers can inspect Dashboard, Products, and Orders.
   - **Ads:** No ads (`No, my app does not contain ads`).
   - **Content Rating (IARC):** Complete questionnaire (E-commerce / Marketplace, no violence/gambling).
   - **Target Audience:** `18 and over` (or `13+` — avoid selecting under-13 to skip Families Policy audit).
   - **Data Safety Form:**
     - Data collected: Name, Email, Phone number, Address, Order history, Photos (payment proof / review photos / product photos), Device Push Token (FCM).
     - Encrypted in transit: **Yes** (HTTPS).
     - Account/Data deletion URL: `https://nextgeninnovations.com.np/trunk/legal/contact.php` (or in-app/support deletion request).
3. **Store Listing:**
   - Upload App Icon (`512×512`), Feature Graphic (`1024×500`), and 4–6 Phone Screenshots.
4. **Release:**
   - Go to **Testing → Closed testing** (or **Production** if your account has no 12-tester requirement) → **Create new release** → Upload `app-release.aab` → Add release notes → **Review & Rollout**.

---

## 6. Quick Pre-Upload Checklist

- [ ] Release keystore backed up safely outside repo
- [ ] Release SHA-1 + SHA-256 added to Firebase (`com.trunk.trunk_app`)
- [ ] `flutter analyze` & `flutter test` pass (0 errors) on both apps
- [ ] Demo test credentials added in Play Console **App Access**
- [ ] Privacy Policy & Data Safety completed
