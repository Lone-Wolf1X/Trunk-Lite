# Trunk Lite REST API v1

Base URL (Dev): `http://localhost/Trunk%20Lite/api/v1`  
Base URL (Prod): `https://your-domain.com/api/v1`

## Authentication
- **JWT Bearer Token** (`Authorization: Bearer <token>`)
- Customer JWT expiry: **7 days** (`role: "customer"`)
- Seller JWT expiry: **30 days** (`role: "seller"`, `sub: vendor_id`)
- Admin JWT expiry: **30 days** (`role: "admin"`, `sub: admin_id`)

## Rate Limits (per IP / 60s)
- Strict Auth (`login`, `register`, `otp/*`, `set-password`): **5 req/min**
- Session Auth (`refresh`, `me`, `logout`) & Orders: **30 req/min**
- Cart, Customer, Wishlist, Seller, Admin: **60 req/min**
- Public Catalog (`products`, `categories`, `campaigns`): **120 req/min**

## Response Format
- Success: `{"ok": true, "message": "...", "data": {...}}` (or top-level resource fields for auth/cart/orders)
- Error: `{"ok": false, "message": "...", "errors": {...}}`
- Status Codes: `200`, `201`, `400`, `401`, `403`, `404`, `409`, `422`, `429`, `500`

## Endpoints Summary

### Auth
- `POST /auth/register`, `POST /auth/login`, `POST /auth/otp/send`, `POST /auth/otp/verify`, `POST /auth/set-password`, `POST /auth/refresh`, `GET /auth/me`, `POST /auth/logout`
- `POST /seller/auth/login`, `GET /seller/auth/me`, `POST /seller/auth/logout`
- `POST /admin/auth/login`, `GET /admin/auth/me`, `POST /admin/auth/logout`

### Public Catalog
- `GET /products` (filters: `category`, `q`, `gender`, `min_price`, `max_price`, `on_sale`, `sort`, `page`, `per_page`)
- `GET /products/{slug}`, `GET /products/{id}/reviews`, `POST /products/{id}/reviews`
- `GET /categories`, `GET /categories/{slug}`
- `GET /campaigns`, `GET /campaigns/{slug}`

### Cart, Orders, Customer & Wishlist
- `GET /cart`, `POST /cart/add`, `PUT /cart/update`, `DELETE /cart/remove/{cart_id}`, `DELETE /cart/clear`
- `POST /orders`, `GET /orders`, `GET /orders/{id}`, `POST /orders/{id}/cancel`, `GET /orders/track?order_no=&phone=|email=`
- `GET /customer/profile`, `PUT /customer/profile`, `POST /customer/change-password`
- `GET /customer/addresses`, `POST /customer/addresses`, `PUT /customer/addresses/{id}`, `DELETE /customer/addresses/{id}`
- `GET /wishlist`, `POST /wishlist/add`, `DELETE /wishlist/remove/{product_id}`

### Seller (`role: seller`)
- `GET /seller/dashboard`
- `GET /seller/products`, `GET /seller/products/{id}`, `POST /seller/products` (multipart), `PUT /seller/products/{id}`, `DELETE /seller/products/{id}`
- `GET /seller/inventory`, `POST /seller/inventory/restock`
- `GET /seller/orders`, `PUT /seller/orders/{id}/status`
- `GET /seller/earnings`, `GET /seller/settlements`, `GET /seller/settlements/{id}`, `POST /seller/settlements/{id}/confirm`, `POST /seller/settlements/{id}/dispute`
- `GET /seller/reviews`, `POST /seller/reviews/{id}/flag`
- `GET /seller/profile`, `PUT /seller/profile`
- `GET /seller/notifications`, `POST /seller/notifications/{id}/read`

### Admin (`role: admin`)
- `GET /admin/dashboard`
- `GET /admin/sellers`, `GET /admin/sellers/{id}`, `PUT /admin/sellers/{id}/status`
- `GET /admin/kyc`, `PUT /admin/kyc/{id}/verify`
- `GET /admin/products`, `PUT /admin/products/{id}/approve`, `PUT /admin/products/{id}/reject`
- `GET /admin/settlements`, `POST /admin/settlements` (multipart), `GET /admin/settlements/{id}`, `PUT /admin/settlements/{id}/status`
- `GET /admin/campaigns`, `POST /admin/campaigns` (multipart), `PUT /admin/campaigns/{id}`, `DELETE /admin/campaigns/{id}`
- `POST /admin/campaigns/{id}/deals`, `DELETE /admin/campaigns/{id}/deals/{deal_id}`
- `GET /admin/reviews`, `PUT /admin/reviews/{id}/approve`, `PUT /admin/reviews/{id}/reject`
- `GET /admin/customers`, `GET /admin/customers/{id}`
- `GET /admin/categories`, `POST /admin/categories`, `PUT /admin/categories/{id}`
- `GET /admin/notifications`, `POST /admin/notifications/{id}/read`

Import `postman-collection.json` in Postman to test all routes.
