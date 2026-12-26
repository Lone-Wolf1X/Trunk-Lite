# Trunk E-Commerce — Apple iPhone Testing Guide (Step 0 to Installed)

> **Platform:** Trunk Lite (Made in Nepal 🇳🇵 • Developed & Managed by NextGen Innovations)  
> **iOS Bundle IDs:**
> - **Customer App (`trunk_app`):** `com.trunk.trunkApp`
> - **Seller App (`trunk_seller`):** `com.trunk.trunkSeller`

> [!IMPORTANT]
> **Why iOS Cannot Direct-Install `.ipa` Files Like Android `.apk`:**  
> Unlike Android (where you can download and install a `.apk` from your server), Apple blocks installing `.ipa` files from a website on normal iPhones. To test on your own iPhone for **free**, use **Part A (USB Cable via Mac + Xcode)** below. To share wirelessly with other iPhone testers, use **Part C (TestFlight)**.

---

## Part A — Step 0 to Installed on Your Physical iPhone (Free, USB Cable)

### Step 0: Prepare Your Mac (One-Time Setup)
1. Install **Xcode** from the **Mac App Store**.
2. Open Xcode once to accept the license agreement and let it download iOS platform components.
3. Run these commands in Mac Terminal:
   ```bash
   sudo xcode-select --switch /Applications/Xcode.app/Contents/Developer
   sudo xcodebuild -runFirstLaunch
   brew install cocoapods
   ```

### Step 1: Prepare Your iPhone
1. Connect your **iPhone** to your Mac via Lightning / USB-C cable.
2. On the iPhone popup, tap **Trust This Computer** and enter your passcode.
3. Enable **Developer Mode** on iPhone (iOS 16+):
   - Open **Settings → Privacy & Security → Developer Mode → ON** (your iPhone will restart once).

### Step 2: Configure Free Signing in Xcode (One-Time Per App)
1. Open the **Customer App** Xcode workspace *(always open `.xcworkspace`, NOT `.xcodeproj`)*:
   ```bash
   open "/Applications/XAMPP/xamppfiles/htdocs/Trunk Lite/trunk_app/ios/Runner.xcworkspace"
   ```
2. In Xcode left sidebar, click **Runner** → **Signing & Capabilities** tab.
3. Check **Automatically manage signing**.
4. In **Team**, click **Add an Account...**, sign in with your normal **Apple ID**, then select **Your Name (Personal Team)**.
5. If Xcode shows an error that `com.trunk.trunkApp` is unavailable on a Personal Team, temporarily change **Bundle Identifier** to `com.nextgen.trunkApp.test`.
6. Repeat the same steps for **Seller App**:
   ```bash
   open "/Applications/XAMPP/xamppfiles/htdocs/Trunk Lite/trunk_seller/ios/Runner.xcworkspace"
   ```
   *(Temporary Bundle Identifier if needed: `com.nextgen.trunkSeller.test`.)*

### Step 3: Install on iPhone from Terminal
1. Check your connected iPhone Device ID:
   ```bash
   /Users/abhisekpaswan/flutter/bin/flutter devices
   ```
   *(Copy the iPhone device ID shown, e.g. `00008110-...`.)*

2. **Install Customer App (`trunk_app`):**
   ```bash
   cd "/Applications/XAMPP/xamppfiles/htdocs/Trunk Lite/trunk_app"
   /Users/abhisekpaswan/flutter/bin/flutter pub get
   cd ios && pod install && cd ..
   /Users/abhisekpaswan/flutter/bin/flutter run --release -d <YOUR_IPHONE_DEVICE_ID>
   ```

3. **Install Seller App (`trunk_seller`):**
   ```bash
   cd "/Applications/XAMPP/xamppfiles/htdocs/Trunk Lite/trunk_seller"
   /Users/abhisekpaswan/flutter/bin/flutter pub get
   cd ios && pod install && cd ..
   /Users/abhisekpaswan/flutter/bin/flutter run --release -d <YOUR_IPHONE_DEVICE_ID>
   ```

### Step 4: Trust Developer Certificate on iPhone (First Time Only)
- If iPhone shows **"Untrusted Developer"** when tapping the app icon:
  1. Go to **Settings → General → VPN & Device Management**.
  2. Tap **Apple Development: \<your email\>** → **Trust**.
- You can now unplug the USB cable and test both apps on your iPhone (free Personal Team builds remain valid for 7 days; re-run Step 3 to refresh).

---

## Part B — Free Testing on iOS Simulator (Mac Only)

```bash
open -a Simulator

# Customer App
cd "/Applications/XAMPP/xamppfiles/htdocs/Trunk Lite/trunk_app"
/Users/abhisekpaswan/flutter/bin/flutter run -d ios

# Seller App
cd "/Applications/XAMPP/xamppfiles/htdocs/Trunk Lite/trunk_seller"
/Users/abhisekpaswan/flutter/bin/flutter run -d ios
```

---

## Part C — Firebase & Google Sign-In Setup for iOS

1. In **Firebase Console (`trunk1-c733f`) → Add App → iOS**, register `com.trunk.trunkApp` and `com.trunk.trunkSeller`.
2. Download **`GoogleService-Info.plist`** for each and add via Xcode (`File → Add Files to "Runner"`):
   - `trunk_app/ios/Runner/GoogleService-Info.plist`
   - `trunk_seller/ios/Runner/GoogleService-Info.plist`
3. For Google Sign-In in `trunk_app/ios/Runner/Info.plist`, add `REVERSED_CLIENT_ID` from `GoogleService-Info.plist` under `CFBundleURLSchemes`:
   ```xml
   <key>CFBundleURLTypes</key>
   <array>
     <dict>
       <key>CFBundleTypeRole</key>
       <string>Editor</string>
       <key>CFBundleURLSchemes</key>
       <array>
         <string>YOUR_REVERSED_CLIENT_ID_FROM_PLIST</string>
       </array>
     </dict>
   </array>
   ```
4. For Push Notifications (APNs), upload your Apple Developer `.p8` APNs key to **Firebase Console → Project Settings → Cloud Messaging → Apple app configuration** (requires paid Apple Developer account).

---

## Part D — TestFlight Distribution (Requires Apple Developer Program \$99/year)

1. Create App records in **App Store Connect** (`https://appstoreconnect.apple.com`).
2. Select your paid Apple Developer Team in Xcode **Signing & Capabilities** and add **Push Notifications**.
3. Build the `.ipa`:
   ```bash
   cd "/Applications/XAMPP/xamppfiles/htdocs/Trunk Lite/trunk_app"
   /Users/abhisekpaswan/flutter/bin/flutter build ipa --release --build-name=1.0.2 --build-number=5
   ```
4. Upload `build/ios/ipa/*.ipa` via **Transporter** (Mac App Store) or Xcode **Organizer**.
5. Enable **TestFlight → External Testing → Public Link** to place the iOS link on `download-app.php`.

---

## Part E — iPhone Testing Checklist

### Customer App (`trunk_app`)
- [ ] Onboarding slides (Back / Next / Start Shopping) & Snowfall effect
- [ ] Login / Register / Logout + Profile Privacy (Name & Customer ID only on main card)
- [ ] Live Search list (`/search`) → Product Detail → Seller Storefront & Chat
- [ ] Daily Check-in Streak (`1000` welcome + `100×2^n`) + 3-Day Spin & Win + Voucher Collect
- [ ] Checkout (Voucher + Loyalty Points + COD/Pay First + Upload Proof + Back navigation)
- [ ] Delivered Order → Write Review

### Seller App (`trunk_seller`)
- [ ] Seller Login & Redesigned Dashboard KPIs + Charts
- [ ] Product Upload (Save Draft with Name only vs Submit for Review with Price/Desc/Image)
- [ ] Per-product COD (`cod` / `both` / `pay_first`)
- [ ] Buyer Chats + Order Detail + Settlements

---

## Troubleshooting

| Issue | Fix |
|---|---|
| `CocoaPods not installed` | Run `brew install cocoapods`, then `cd ios && pod install` |
| `Untrusted Developer` on iPhone | **Settings → General → VPN & Device Management → Trust** |
| `Module 'firebase_core' not found` | Run `rm -rf ios/Pods ios/Podfile.lock && cd ios && pod install --repo-update` |
| Google Sign-In crashes on iOS | Add `GoogleService-Info.plist` to `Runner` target + `REVERSED_CLIENT_ID` in `Info.plist` |
