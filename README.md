# Trunk — Made in Nepal 🇳🇵 (E-Commerce Platform: Web + REST API v1 + Flutter)

> **Trunk E-Commerce Platform · Developed & Managed by [NextGen Innovations](https://nextgeninnovations.com.np/)** — Built and operated in Nepal.

## Directory Structure

```text
Trunk Lite/
├── admin/                  # Admin panel (dashboard, sellers, KYC, products, settlements, campaigns)
├── seller/                 # Seller panel (onboarding, products, bulk upload, inventory, orders, settlements)
├── legal/                  # Legal & compliance pages (terms, privacy, seller agreement, returns, shipping)
├── api/
│   ├── v1/                 # Versioned REST API v1 (JWT + JSON for Flutter app)
│   │   ├── config/         # CORS, database, JWT config
│   │   ├── controllers/    # Auth, Product, Category, Campaign, Cart, Order, Customer, Wishlist, Seller, Admin
│   │   ├── helpers/        # Response, JWT, auth, validation, formatters, order helpers
│   │   ├── middleware/     # IP rate limiter & JWT auth middleware
│   │   ├── README.md       # API v1 documentation
│   │   └── postman-collection.json
│   └── *.php               # Storefront/web AJAX & legacy endpoints
├── config/                 # Core PHP config, PDO db(), helpers, PHPMailer config
├── includes/               # Shared UI partials, product/campaign/image/OTP/mail/bulk helpers
├── assets/                 # CSS, JS, images, uploads
├── database/
│   ├── schema.sql          # Base MVP schema
│   ├── migrations/         # Incremental SQL migrations (v2 – v12)
│   └── seeds/              # Seed scripts (e.g. seed_categories.php)
├── trunk_app/              # Flutter mobile app (Android & iOS)
├── backups/                # Automated DB + uploads backup script & archives (gitignored)
├── logs/                   # Runtime error logs (gitignored)
├── index.php, shop.php, product.php, campaign.php, cart.php, checkout.php, payment.php, track.php
└── customer-*.php          # Customer web auth & account pages
```

## Quick Notes
- **Payment Modes:** Cash on Delivery (COD) and manual QR / voucher proof (`pay_first`). Online payment gateways (eSewa / Khalti) are deferred to Phase 5C.
- **Health Check:** `GET /health.php` (web) and `GET /api/v1/health` (API).
