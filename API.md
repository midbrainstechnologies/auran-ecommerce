# E-COM Mobile API

All endpoints are `POST` (the list/read ones also accept `GET`) under `/api`.

## Setup

1. Copy the folders in this package into your Laravel project (same paths): `app/`, `config/mobile_api.php`, `database/migrations/`, `routes/api.php`.
2. Enable the API routes file in `bootstrap/app.php`:
   ```php
   ->withRouting(
       web: __DIR__.'/../routes/web.php',
       api: __DIR__.'/../routes/api.php',   // add this line
       commands: __DIR__.'/../routes/console.php',
   )
   ```
3. `.env`:
   ```
   MOBILE_API_TOKEN_MAIL=info@uniqmarketing.co.in
   MOBILE_API_TOKEN=56152814-gfjkdgvb-15281456
   # testing only, needs APP_DEBUG=true: returns the OTP in the response
   MOBILE_API_EXPOSE_OTP=true
   ```
4. `php artisan migrate` (creates `api_tokens`, `api_cart_items`, `api_cart_coupons`, `api_user_locations`; legacy tables are untouched).
5. nginx drops headers containing `_` by default. Add `underscores_in_headers on;` in the `server` block (Apache needs nothing).
6. `public/uploads/users` must be writable (photo / Aadhar / PAN uploads).

## Common rules

Every request needs headers `token_mail` and `token`. Everything except Register, Resend OTP and Login also needs `user_token` (returned by Login; `Authorization: Bearer <user_token>` also works).

Response envelope: `{ "status": true|false, "message": "...", "data": { ... } }`. Errors use HTTP 401 (bad token), 404, 409, 422 (validation, first error in `message`, all in `data.errors`), 429, 5xx.

## Endpoints

| # | Endpoint | Parameters | Notes |
|---|----------|-----------|-------|
| 1 | `/register` (form-data) | `type` (2 shopkeeper / 3 user), `name`, `email`, `mobile`, `shop_name`*, `fssai`*, `aadhar` (file), `pancard` (file), `address`, `city`, `pin_zip` | *required when type = 2. Saves the account as pending, creates a default delivery address, e-mails a 6-digit OTP. |
| 2 | `/resend-otp` | `email` or `mobile` | 60 s between sends. |
| 3 | `/login` | `email` or `mobile`, `otp`, optional `device` | Returns `user_token` + `user`. The first successful OTP activates the account. |
| 4 | `/location` | `latitude`, `longitude`, `address`, `city`, `state`, `pin_zip` | No fields = return saved location. |
| 5 | `/profile` | optional `name`, `mobile`, `shop_name`, `fssai`, `address`, `city`, `pin_zip`, `photo`, `aadhar`, `pancard` | No fields = return profile (plus cart / wishlist / order counts). Email is not editable (it is the OTP channel). |
| 6 | `/main` | – | Banners, categories, featured / bestseller / new / latest products, cart and wishlist counts. |
| 7 | `/products` | `product_id` → detail; else list with `q`, `category_id`, `subcategory_id`, `child_category_id`, `brand_id`, `min_price`, `max_price`, `in_stock`, `sort`, `page`, `per_page` | Detail returns images, options (`stock_id`), reviews, related products. |
| 8 | `/wishlist` | `action` = add (default) / remove / toggle / list, `product_id`, `stock_id` | |
| 9 | `/category` | optional `category_id`, `subcategory_id` | Category → sub → child tree. |
| 10 | `/cart` | `action` = add (default) / update / remove / clear / view, `product_id`, `stock_id`, `quantity`, `cart_item_id` | `add` adds to existing quantity; `update` sets it (0 removes). `stock_id` is optional when a product has one option. Always returns the cart with totals. |
| 11 | `/checkout` | `payment_method` = COD (default) / Online, `address_id`, `coupon_code`, `preview` | `preview=1` returns the summary only. COD places the order. Online creates a "Payment Pending" order and returns Razorpay details. |
| 12 | `/coupon` | `code` | Validates and applies to the cart. |
| 13 | `/coupon-delete` | – | |
| 14 | `/select-address` | `address_id` → select; `address1`, `name`, `mobile`, `city`, `pincode` (+`address2`, `state`, `email`) → add (or update when `address_id` also sent) and select; nothing → list | Checkout delivers to the selected address. |
| 15 | `/address-delete` | `address_id` | |
| 16 | `/order-detail` | `order_id` | Items, address, totals, timeline, tracking. |
| 17 | `/update-payment` | `order_id`, `razorpay_order_id`, `razorpay_payment_id`, `razorpay_signature` (or `payment_status=failed`) | Verifies signature and captured amount with Razorpay, then confirms the order and deducts stock. |
| 18 | `/order-list` | `status` = all / pending / processing / delivered / cancelled, `q`, `page`, `per_page` | |

## Assumptions to check (only Register's fields were visible in the docs screenshot)

- Login is passwordless: Register has no password field, so login = e-mail/mobile + OTP. The OTP goes to the account's e-mail (no SMS gateway exists in the project).
- Shopkeepers (type 2) and users (type 3) share the same catalogue prices and flow.
- Shopkeepers are activated by OTP like users; add an admin-approval step if KYC review is needed.
- The cart is stored server-side in `api_cart_items` (the legacy `cart` table only holds placed orders).
- Order creation, coupon, shipping and GST rules are the same as the website checkout; orders appear in the existing admin Orders screen.
- Not run against a live database in my environment. Please test with your data before release.
