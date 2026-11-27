# Munda Fresh – Farm-Produce E-Commerce Website

**Student:** Kumbukani Harawa  
**Course project:** Design and Develop an E-Commerce Website  
**Repository:** https://github.com/hyprgreed/munda-fresh

Munda Fresh ("munda" means farm or garden in Chichewa) is an online shop for a small farm-produce seller in Lilongwe, Malawi. Customers can browse fresh vegetables, fruit, grains, honey and eggs, pay with (simulated) Airtel Money or TNM Mpamba, and track their delivery. The owner manages products, orders, customers and sales from an admin panel.

## Features

### Customer side
- Registration, login, logout and password reset (emailed, time-limited, single-use link)
- Product catalogue with 6 categories, images, prices per unit and descriptions
- Search and filtering by keyword, category, price range and stock, plus sorting and pagination
- Live search suggestions while typing (Ajax)
- Product details page with ratings, reviews and related products
- Shopping cart: add (Ajax, no page reload), update quantity, remove, view total
- Checkout with delivery details and a delivery fee by city (free over MK 50,000)
- **Simulated mobile money payment** (Airtel Money / TNM Mpamba). No real transactions.
- Order confirmation, order history and an order tracking timeline; unpaid orders can be cancelled

### Admin side
- Separate, secure admin login (admin role only)
- Add, edit and delete products (with image upload) and categories
- View orders, filter them, and update the order status (the customer is emailed)
- View registered customers with order counts and total spend
- Sales report: orders and revenue by date, top products, payment methods, CSV export

### Extra features
1. Product reviews and star ratings (only for customers who bought the product)
2. Wishlist
3. Discount coupon codes (percentage or fixed, with minimum order, expiry and usage limit)
4. Email notifications: welcome, order placed, payment received, status changes, password reset
5. Stock-level alerts on the dashboard and by email to the admin
6. Multi-currency display (MWK, USD, ZAR)

## Technology

| Layer | Used |
|---|---|
| Front end | HTML5, CSS3, JavaScript (no framework), Bootstrap 5.3, Bootstrap Icons |
| Back end | PHP 8 (plain PHP, no framework), PDO |
| Database | MySQL / MariaDB |
| Version control | Git |

No WordPress, WooCommerce, Shopify or ready-made e-commerce template was used. All shop logic is in this repository.

## Setup (XAMPP on Windows, macOS or Linux)

1. Install [XAMPP](https://www.apachefriends.org/) with **PHP 8.0 or newer**. Start **Apache** and **MySQL**.
2. Copy the `munda-fresh` folder into `C:\xampp\htdocs\` (or `/opt/lampp/htdocs/`).
3. Open http://localhost/phpmyadmin, create a database called **`munda_fresh`** (collation `utf8mb4_general_ci`), select it, open **Import**, choose `database/munda_fresh.sql` and click **Go**.
4. If your MySQL user is not `root` with an empty password, edit `includes/config.php`.
5. Open **http://localhost/munda-fresh/**.

The site loads Bootstrap from a CDN, so the computer needs internet access for the styling.

### Demo accounts

| Role | Email | Password |
|---|---|---|
| Admin | admin@mundafresh.mw | Admin@123 |
| Customer | chikondi@example.com | Customer@123 |

The admin panel is at http://localhost/munda-fresh/admin/.

### Things to try in a demo
- **Coupons:** `WELCOME10` (10% off over MK 10,000), `FRESH2000` (MK 2,000 off over MK 20,000), `XMAS15`.
- **Payment:** any 4-digit PIN succeeds. PIN **0000** simulates "insufficient funds" to show the failure path. Airtel numbers start with 09 and TNM numbers with 08.
- **Emails:** XAMPP has no mail server, so every email is saved to `storage/mail_outbox/` and can be read in **Admin › Email outbox**. That is where the password reset link appears. Set `SEND_REAL_EMAIL` to `true` in `config.php` if a mail server is configured.
- **Stock alerts:** Red Kidney Beans, Avocados and Green Peppers start below their alert level.
- **Sales report:** the sample data has 38 orders from 6–26 November 2026.

## Project structure

```
munda-fresh/
├── index.php, shop.php, product.php, cart.php, checkout.php, payment.php,
│   order_confirmation.php, orders.php, order.php, wishlist.php, account.php,
│   register.php, login.php, logout.php, forgot_password.php, reset_password.php, set_currency.php
├── api/search.php            live search suggestions (JSON)
├── admin/                    admin panel pages (+ includes/ for the admin layout)
├── includes/                 config, database connection, helper functions, mailer, layout
├── assets/css, js, img       styles, JavaScript, product images (WebP)
├── uploads/products/         images uploaded by the admin (scripts blocked)
├── storage/mail_outbox/      saved emails (web access blocked)
├── database/munda_fresh.sql  database script (schema + sample data)
├── docs/                     proposal, analysis and design document, diagrams, wireframes
└── tests/                    automated end-to-end tests
```

## Security measures

- Passwords hashed with `password_hash()` (bcrypt) and checked with `password_verify()`
- Every database query uses PDO prepared statements, so there is no SQL injection
- All output is escaped with `htmlspecialchars()`, preventing XSS
- CSRF token on every form and Ajax request; logout is a POST
- Session ID regenerated on login, HttpOnly + SameSite cookies, 2-hour idle timeout
- Login throttling (5 failed attempts locks login for 10 minutes)
- Server-side validation of every input, with clear error messages next to each field
- Role check on every admin page; customers can only see their own orders
- Reset tokens are random, stored only as a SHA-256 hash, expire after 30 minutes and work once
- Uploads: real file type checked, 2 MB limit, random file names, PHP blocked in `uploads/`
- `.htaccess` blocks web access to `includes/`, `storage/` and `database/`
- Stock is reserved with a conditional `UPDATE … WHERE stock >= ?` inside a transaction, so two customers cannot buy the last item

## Testing

See `tests/README.md`. The automated browser test makes 76 checks across the customer and admin journeys, including security checks, and all pass. Manual test cases are listed in the analysis and design document.

## Credits and references

- [Bootstrap 5.3](https://getbootstrap.com/) and [Bootstrap Icons](https://icons.getbootstrap.com/) – MIT licence
- Product pictures generated from [Noto Emoji](https://github.com/googlefonts/noto-emoji) by Google – Apache 2.0 licence
- [PHP Manual](https://www.php.net/manual/en/) – PDO, password hashing, sessions
- [OWASP Cheat Sheet Series](https://cheatsheetseries.owasp.org/) – CSRF, XSS, password storage, file upload guidance
- [MDN Web Docs](https://developer.mozilla.org/) – Fetch API and form validation
- AI assistance: parts of the code and documentation were drafted with Claude (Anthropic), then reviewed, tested and explained by the author. _Edit this line to describe how you used it._
