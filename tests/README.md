# Automated tests

`e2e_test.py` drives a real Chrome browser (with [Playwright](https://playwright.dev/python/)) through the whole site and makes 76 checks: browsing, search and filters, cart, coupons, registration, checkout, the simulated payment (success and failure), order tracking, reviews, wishlist, password reset, every admin page, security checks (CSRF, SQL injection, XSS, access control, upload validation, path traversal) and the mobile layout.

So that the tests can run without MySQL, `to_sqlite.py` copies `database/munda_fresh.sql` into a temporary SQLite database. The `MF_DSN` environment variable tells `includes/bootstrap.php` to use it. The PHP code is exactly the same as in normal use.

## Run the tests

```bash
pip install playwright
python -m playwright install chromium

python tests/to_sqlite.py database/munda_fresh.sql /tmp/mf.sqlite
MF_DSN=sqlite:/tmp/mf.sqlite php -S 127.0.0.1:8090 -t .     # leave this running
python tests/e2e_test.py                                     # in a second terminal
```

On Windows PowerShell, set the variable with `$env:MF_DSN="sqlite:C:/temp/mf.sqlite"` before `php -S`. The PHP `pdo_sqlite` extension must be enabled.

Expected result: `76/76 checks passed` and `Problems: none`. Re-create the SQLite file before each run, because the tests change the data.
