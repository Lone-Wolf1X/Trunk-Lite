# TRUNK — Vouchers, Discount Codes & Loyalty Points Manual

> **Platform:** Trunk Lite (Made in Nepal 🇳🇵 • Developed & Managed by NextGen Innovations)

---

## 1. How Vouchers Work (End-to-End Flow)

```
Admin creates Voucher + Rules  ──►  Invites Sellers  ──►  Seller selects Products
                                                                  │
Customer collects Voucher in App ◄────────────────────────────────┘
          │
          ▼
Applies Voucher Code at Checkout  ──►  Server validates rules & discounts total
```

### Step 1: Admin Creates a Voucher (`admin/vouchers.php`)
1. Go to **Admin Panel → Vouchers & Points**.
2. Fill in:
   - **Voucher Code:** e.g., `NEPAL100`, `WELCOME50`, `VALENTINE15` (uppercase, no spaces).
   - **Type & Value:** `Fixed (NPR)` or `Percent (%)` (+ optional `Max Discount` cap for percent vouchers).
   - **Min Order (NPR):** Minimum eligible cart subtotal required.
   - **Start & End Date:** Optional schedule window.
   - **Usage Rules:**
     - **Customer Rule:**
       - `All Customers` — Anyone who collects the voucher.
       - `First Order Only` — Valid only if the customer has 0 completed/active orders.
       - `Min Login Streak` — Requires at least *N* consecutive daily check-in days.
     - **Payment Rule:**
       - `Any Payment` — Works on both COD & Pay First.
       - `Pay First (QR/Bank) Only` — Encourages prepaid orders.
       - `COD Only` — Cash on Delivery only.
3. Choose **Invite All Approved Sellers** or **Select Specific Sellers** and click **Create & Send Seller Requests**.

### Step 2: Seller Opts In Products (`seller/vouchers.php`)
1. Seller receives a notification and opens **Seller Panel → Vouchers**.
2. Seller views the Admin voucher details, checks the specific **approved products** they want to include, and clicks **Apply to Selected Products**.
   *(If no products are linked yet, the voucher applies globally unless product restrictions are added.)*

### Step 3: Customer Collects & Redeems (`trunk_app`)
1. Customer opens **Profile → Daily Rewards & Vouchers** (`/rewards`).
2. Customer taps **Collect** on any active voucher (a voucher **must** be collected before checkout!).
3. At **Checkout**, customer enters the collected **Voucher Code** and taps **Place Order** — the backend verifies ownership, date window, minimum spend, customer/payment rules, and participating products automatically.

---

## 2. Daily Login Streak, Spin & Win & Loyalty Points

### Earning Points
| Action | Points Earned |
|---|---|
| **First Login / Signup Bonus** | **+1,000 points** (one-time) |
| **Day 1 Check-in** | **+100 points** |
| **Consecutive Daily Streak** | **2× per day** (`100 → 200 → 400 → 800 → 1600 → 3200 → 6400` max/day) |
| **Missed a Day** | Streak resets to Day 1 (`100 points`) |
| **3-Day Streak Spin & Win** | Unlocks every 3 consecutive days (**Day 3, Day 6, Day 9...**) — win **+250 to +1,000 bonus points** or a **free collectible voucher**! |

### Redeeming Points (Targeted Products Only)
- **Conversion Rate:** `1,000 points = NPR 1` (`Rs. 1`).
- **Targeted Products Only:** Admin enables **Enable Points** on specific products under **Admin Panel → Vouchers & Points → Targeted Products for Loyalty Points Redemption**.
- At **Checkout**, if the customer has `≥ 1,000 points` and their cart contains at least one targeted product, they can toggle **Redeem Points** to discount the eligible targeted subtotal.

---

## 3. Other Discount Mechanisms in TRUNK

| Mechanism | Where to Configure | Priority |
|---|---|---|
| **Campaign Deals** | **Admin → Campaigns** | Highest (flash/seasonal deal price) |
| **Wholesale Tier Pricing** | **Seller → Product Edit / Pricing** | Applies when `qty >= wholesale_min_qty` |
| **Quantity Pricing Tiers** | **Seller → Pricing & Rules** | Applies by quantity brackets (`5–10`, `11+`) |
| **Offer Price** | **Seller → Product Upload (`offer_price_npr`)** | Standard sale price below MRP |
| **Vouchers & Loyalty Points** | **Admin → Vouchers & Points** | Applied at Checkout on top of cart subtotal |
