"""
End-to-end tests for Munda Fresh (Python + Playwright).
Runs a real browser through the whole customer and admin journey and checks the results.

Usage (see tests/README.md):
    python tests/to_sqlite.py database/munda_fresh.sql /tmp/mf.sqlite
    MF_DSN=sqlite:/tmp/mf.sqlite php -S 127.0.0.1:8090 -t .
    python tests/e2e_test.py
"""
import re, os, glob, sys
from playwright.sync_api import sync_playwright
BASE=os.environ.get("BASE_URL","http://127.0.0.1:8090")
ROOT=os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
CHROME=os.environ.get("CHROME_PATH")  # optional: use an installed Chrome instead of Playwright's browser
MK=os.environ.get("LOCAL_BOOTSTRAP_DIR")  # optional: serve Bootstrap from a local folder when offline
results=[]; problems=[]
def check(name, cond, info=""):
    results.append((name, bool(cond), info)); 
    if not cond: print("FAIL:", name, info)
def route(r):
    if not MK: return r.continue_()
    u=r.request.url
    if u.endswith("bootstrap.min.css"): r.fulfill(path=MK+"css/bootstrap.min.css", content_type="text/css")
    elif u.endswith("bootstrap.bundle.min.js"): r.fulfill(path=MK+"js/bootstrap.bundle.min.js", content_type="application/javascript")
    else: r.fulfill(body="", content_type="text/css")
def watch(pg):
    pg.on("pageerror", lambda e: problems.append("JS: "+str(e)))
    pg.on("dialog", lambda d: d.accept())
    def resp(r):
        if r.url.startswith(BASE) and r.status>=500: problems.append(f"HTTP {r.status} {r.url}")
    pg.on("response", resp)
def php_errors(pg, where):
    html=pg.content()
    m=re.search(r"(Warning|Fatal error|Notice|Deprecated|Uncaught)</b>:|(Warning|Fatal error|Notice|Deprecated): .* in /", html)
    if m: problems.append(f"PHP error on {where}: {html[m.start():m.start()+300]}")
def go(pg, path):
    pg.goto(BASE+path); php_errors(pg, path)
def latest_email(subject_part):
    for f in sorted(glob.glob(os.path.join(ROOT,"storage/mail_outbox/*.html")), reverse=True):
        t=open(f).read()
        if subject_part in t.split("\n")[0]: return t
    return None

os.makedirs(os.path.join(ROOT,"tests","screenshots"), exist_ok=True)
with sync_playwright() as p:
    b=p.chromium.launch(executable_path=CHROME) if CHROME else p.chromium.launch()
    ctx=b.new_context(viewport={"width":1280,"height":900}); ctx.route(re.compile(r"cdn\.jsdelivr\.net"), route)
    pg=ctx.new_page(); watch(pg)

    # ---------- Browsing ----------
    go(pg,"/"); check("home shows products", pg.locator(".product-card").count()>=8)
    go(pg,"/shop.php"); check("shop paginates 12", pg.locator(".product-card").count()==12)
    go(pg,"/shop.php?page=3"); check("shop page 3 has rest", pg.locator(".product-card").count()==4)
    go(pg,"/shop.php?category=fruits"); check("category filter", pg.locator(".product-card").count()==6)
    go(pg,"/shop.php?min=4000&max=6000&sort=price_asc")
    prices=[float(re.sub(r"[^\d]","",t)) for t in pg.locator(".product-card .price").all_inner_texts()]
    check("price filter+sort", prices and all(4000<=x<=6000 for x in prices) and prices==sorted(prices), str(prices))
    go(pg,"/shop.php?q=honey"); check("keyword search", pg.locator(".product-card").count()>=1 and "Pure Honey" in pg.content())
    go(pg,"/shop.php?q=zzzzz"); check("empty search message", "No products match" in pg.content())
    go(pg,"/shop.php?q=%27%20OR%201%3D1%20--"); check("SQL injection in search is harmless", "No products match" in pg.content())
    go(pg,"/"); pg.fill("#live-search","man"); pg.wait_for_selector("#live-results a"); check("live search suggestions", "Mango" in pg.inner_text("#live-results"))
    # currency
    with pg.expect_navigation(): pg.select_option("#currency","USD")
    check("currency switch USD", "$ " in pg.inner_text(".product-card .price >> nth=0"))
    with pg.expect_navigation(): pg.select_option("#currency","MWK")

    # ---------- Guest cart ----------
    go(pg,"/product.php?slug=tomatoes"); php_errors(pg,"product")
    pg.fill("#qty","3"); pg.click("form.add-to-cart-form button"); pg.wait_for_function("document.getElementById('cart-count').textContent=='3'")
    check("ajax add to cart", pg.inner_text("#cart-count")=="3")
    go(pg,"/product.php?slug=pure-honey"); pg.fill("#qty","2"); pg.click("form.add-to-cart-form button"); pg.wait_for_function("document.getElementById('cart-count').textContent=='5'")
    go(pg,"/product.php?slug=red-beans"); pg.fill("#qty","3"); pg.click("form.add-to-cart-form button"); pg.wait_for_function("document.getElementById('cart-count').textContent=='8'")
    pg.fill("#qty","2"); pg.click("form.add-to-cart-form button"); pg.wait_for_timeout(500)
    check("server says only 3 in stock", "only 3" in pg.inner_text("#app-toast-body"), pg.inner_text("#app-toast-body"))
    check("stock limit enforced", pg.inner_text("#cart-count")=="8", pg.inner_text("#cart-count"))  # only 3 beans
    go(pg,"/cart.php"); check("cart lists 3 lines", pg.locator(".qty-form").count()==3)
    pg.fill("#q1","2"); pg.dispatch_event("#q1","change"); pg.wait_for_load_state(); check("update qty", pg.input_value("#q1")=="2")
    pg.locator("form:has(input[value=remove]):has(input[name=product_id][value='19']) button").click(); pg.wait_for_load_state()
    check("remove item", pg.locator(".qty-form").count()==2)
    pg.fill("#coupon","BADCODE"); pg.click("text=Apply"); pg.wait_for_load_state(); check("invalid coupon rejected", "not valid" in pg.content())
    pg.fill("#coupon","welcome10"); pg.click("text=Apply"); pg.wait_for_load_state(); check("coupon applied", "WELCOME10" in pg.content() and "Discount" in pg.content())
    pg.click("text=Proceed to checkout"); pg.wait_for_load_state(); check("checkout requires login", "/login.php" in pg.url)

    # ---------- Register ----------
    go(pg,"/register.php")
    pg.fill("#name","T"); pg.fill("#email","bad"); pg.fill("#phone","123"); pg.fill("#password","short"); pg.fill("#confirm","x")
    pg.evaluate("document.querySelector('form[novalidate]').noValidate=true"); 
    with pg.expect_navigation(): pg.evaluate("document.querySelector('main form').submit()")
    check("register validation errors", pg.locator(".is-invalid").count()>=4)
    pg.fill("#name","Test Student"); pg.fill("#email","chikondi@example.com"); pg.fill("#phone","0997654321"); pg.fill("#password","Secret123"); pg.fill("#confirm","Secret123")
    pg.click("main button"); pg.wait_for_load_state(); check("duplicate email rejected", "already exists" in pg.content())
    pg.fill("#email","test.student@example.com"); pg.fill("#password","Secret123"); pg.fill("#confirm","Secret123"); pg.click("main button"); pg.wait_for_load_state()
    check("registered and logged in", "Welcome to Munda Fresh" in pg.content() and "/cart.php" in pg.url, pg.url)
    check("guest cart kept after register", pg.inner_text("#cart-count")=="4", pg.inner_text("#cart-count"))

    # ---------- Checkout ----------
    pg.click("text=Proceed to checkout"); pg.wait_for_load_state()
    pg.fill("#address","")
    with pg.expect_navigation(): pg.evaluate("document.getElementById('checkout-form').submit()")
    check("checkout validation", "Enter a delivery address" in pg.content())
    pg.fill("#address","Area 25, Sector 2, House 7"); pg.select_option("#city","Blantyre")
    check("delivery fee updates by city (JS)", pg.inner_text("#delivery-fee")=="MK 5,000", pg.inner_text("#delivery-fee"))
    stock_before = None
    pg.click("text=Place order"); pg.wait_for_load_state(); php_errors(pg,"payment")
    check("redirected to payment", "/payment.php?order=MF-" in pg.url, pg.url)
    order_no = re.search(r"order=(MF-[\d-]+)", pg.url).group(1)
    check("cart emptied after order", pg.inner_text("#cart-count")=="0")
    check("order email saved", latest_email("Order "+order_no+" received") is not None)
    # payment: wrong network
    pg.click("label[for=m-tnm_mpamba]"); pg.fill("#pay-phone","0991234567"); pg.click("text=Send payment request"); pg.wait_for_load_state()
    check("network/number mismatch caught", "not on TNM Mpamba" in pg.content())
    pg.click("label[for=m-airtel_money]"); pg.fill("#pay-phone","0991234567"); pg.click("text=Send payment request"); pg.wait_for_load_state()
    pg.fill("#pin","0000"); pg.click("text=Approve payment"); pg.wait_for_load_state()
    check("simulated failure", "Payment failed" in pg.content())
    pg.click("text=Send payment request"); pg.wait_for_load_state(); pg.fill("#pin","1234"); pg.click("text=Approve payment"); pg.wait_for_load_state()
    check("payment success -> confirmation", "/order_confirmation.php" in pg.url and "Your order is confirmed" in pg.content())
    pg.screenshot(path=os.path.join(ROOT,"tests","screenshots","e2e_confirm.png"), full_page=True)
    go(pg,"/orders.php"); check("order history shows order", order_no in pg.content())
    go(pg,"/order.php?order="+order_no); check("tracking page", pg.locator(".tracker li.current").inner_text().strip().endswith("Paid"))
    # review XSS
    go(pg,"/product.php?slug=tomatoes"); pg.click("label[for=star4]", force=True); pg.fill("#comment","<script>alert('x')</script> Lovely!"); pg.click("text=Submit review"); pg.wait_for_load_state()
    check("review saved", "Thank you for your review" in pg.content())
    check("review XSS escaped", "&lt;script&gt;" in pg.content() and "<script>alert('x')" not in pg.content())
    go(pg,"/product.php?slug=watermelon"); check("cannot review unbought product", "after you have bought" in pg.content())
    # wishlist
    pg.click(".wish-btn-inline", force=True); pg.wait_for_timeout(500); go(pg,"/wishlist.php"); check("wishlist add", "Watermelon" in pg.content())
    # someone else's order
    go(pg,"/order.php?order=MF-261106-0001"); check("cannot see other customers' orders", "/orders.php" in pg.url)
    # customer cannot open admin
    go(pg,"/admin/index.php"); check("customer blocked from admin", "/admin/login.php" in pg.url)
    # CSRF
    r = pg.request.post(BASE+"/cart.php", form={"action":"clear"}); check("POST without CSRF token rejected", r.status==419, str(r.status))
    # cancel a pending order
    go(pg,"/product.php?slug=bananas"); pg.click("form.add-to-cart-form button"); pg.wait_for_timeout(400)
    go(pg,"/checkout.php"); pg.click("text=Place order"); pg.wait_for_load_state(); order2=re.search(r"order=(MF-[\d-]+)", pg.url).group(1)
    go(pg,"/order.php?order="+order2); pg.click("text=Cancel order"); pg.wait_for_load_state(); check("customer cancels unpaid order", "was cancelled" in pg.content())
    # account page
    go(pg,"/account.php"); pg.fill("#name","Test Student Two"); pg.click("text=Save details"); pg.wait_for_load_state(); check("profile update", "were saved" in pg.content())
    # logout
    pg.click("a.dropdown-toggle:has(.bi-person-circle)"); pg.click("text=Log out"); pg.wait_for_load_state(); check("logout", "logged out" in pg.content())

    # ---------- Password reset ----------
    go(pg,"/forgot_password.php"); pg.fill("#email","test.student@example.com"); pg.click("text=Send reset link"); pg.wait_for_load_state()
    check("reset requested", "we have sent a link" in pg.content())
    mail=latest_email("Reset your"); link=re.search(r'href="(http[^"]+reset_password\.php\?token=[a-f0-9]+)"', mail).group(1)
    pg.goto(link.replace("http://127.0.0.1:8090", BASE)); pg.fill("#password","NewPass456"); pg.fill("#confirm","NewPass456"); pg.click("main button"); pg.wait_for_load_state()
    check("password reset done", "password has been changed" in pg.content())
    pg.goto(link); check("reset link single-use", "invalid or has expired" in pg.content())
    go(pg,"/login.php"); pg.fill("#email","test.student@example.com"); pg.fill("#password","Secret123"); pg.click("main button"); pg.wait_for_load_state()
    check("old password rejected", "Incorrect email or password" in pg.content())
    pg.fill("#password","NewPass456"); pg.click("main button"); pg.wait_for_load_state(); check("login with new password", "Welcome back" in pg.content())
    pg.click("a.dropdown-toggle:has(.bi-person-circle)"); pg.click("text=Log out"); pg.wait_for_load_state()

    # ---------- Admin ----------
    go(pg,"/admin/login.php"); pg.fill("#email","chikondi@example.com"); pg.fill("#password","Customer@123"); pg.click("button"); pg.wait_for_load_state()
    check("customer cannot use admin login", "Incorrect admin" in pg.content())
    pg.fill("#email","admin@mundafresh.mw"); pg.fill("#password","Admin@123"); pg.click("button"); pg.wait_for_load_state()
    check("admin dashboard", "/admin/index.php" in pg.url and "Stock alerts" in pg.content()); php_errors(pg,"dashboard")
    check("low stock alert listed", "Red Kidney Beans" in pg.content() or "Green Peppers" in pg.content())
    pg.screenshot(path=os.path.join(ROOT,"tests","screenshots","e2e_admin.png"), full_page=True)
    # categories
    go(pg,"/admin/categories.php"); pg.fill("#name","Mushrooms"); pg.fill("#description","Oyster mushrooms"); pg.click("text=Add category"); pg.wait_for_load_state()
    check("add category", "Category added" in pg.content())
    # product add with image
    go(pg,"/admin/product_form.php"); pg.fill("#name","Oyster Mushrooms"); pg.select_option("#category_id", label="Mushrooms"); pg.fill("#description","Fresh oyster mushrooms."); pg.fill("#price","3500"); pg.fill("#unit","500 g"); pg.fill("#stock","10"); pg.fill("#low_stock_threshold","3")
    pg.set_input_files("#image",os.path.join(ROOT,"assets/img/products/tomatoes.webp")); pg.click("text=Add product >> nth=-1"); pg.wait_for_load_state()
    check("add product with image", "Oyster Mushrooms was added" in pg.content(), pg.url)
    imgs=glob.glob(os.path.join(ROOT,"uploads/products/*")); check("upload saved (resized)", any(f.endswith((".webp",".png")) for f in imgs), str(imgs))
    # bad upload
    open(os.path.join(ROOT,"tests","evil.php.png"),"w").write("<?php echo 1; ?>")
    go(pg,"/admin/product_form.php"); pg.fill("#name","Evil"); pg.select_option("#category_id", label="Mushrooms"); pg.fill("#price","1"); pg.fill("#unit","x"); pg.set_input_files("#image",os.path.join(ROOT,"tests","evil.php.png")); pg.click("text=Add product >> nth=-1"); pg.wait_for_load_state()
    check("fake image rejected", "Only JPG, PNG or WebP" in pg.content())
    # edit product
    go(pg,"/admin/products.php?q=Oyster"); pg.click("text=Edit"); pg.fill("#price","3800"); pg.click("text=Save changes"); pg.wait_for_load_state(); check("edit product", "was updated" in pg.content())
    go(pg,"/shop.php?q=oyster"); check("new product in shop", "MK 3,800" in pg.content())
    # delete category with product blocked; delete product
    go(pg,"/admin/products.php?q=Oyster"); pg.click("button:has(.bi-trash)"); pg.wait_for_load_state(); check("delete product", "was deleted" in pg.content())
    go(pg,"/admin/categories.php?edit=0"); pg.locator("tr:has-text('Mushrooms') button:has(.bi-trash)").click(); pg.wait_for_load_state(); check("delete empty category", "Category deleted" in pg.content())
    # order status
    go(pg,"/admin/order.php?order="+order_no); pg.select_option("#status","processing"); pg.fill("#note","Packing now"); pg.click("text=Update and notify"); pg.wait_for_load_state()
    check("status -> processing", "Being packed" in pg.content())
    pg.select_option("#status","out_for_delivery"); pg.click("text=Update and notify"); pg.wait_for_load_state()
    pg.select_option("#status","delivered"); pg.click("text=Update and notify"); pg.wait_for_load_state()
    check("status -> delivered", "No further changes" in pg.content())
    check("status email sent", latest_email("Order "+order_no+": Delivered") is not None)
    r=pg.request.post(BASE+"/admin/order.php?order="+order_no, form={"csrf_token":pg.evaluate("document.querySelector('meta[name=csrf-token]').content"),"status":"pending"})
    check("invalid status transition blocked", "cannot be changed" in r.text())
    go(pg,"/admin/orders.php?status=delivered"); check("orders filter", order_no in pg.content())
    go(pg,"/admin/customers.php"); check("customers list", "Test Student Two" in pg.content() and "Chikondi Banda" in pg.content())
    go(pg,"/admin/reports.php?from=2026-11-01&to=2026-11-30"); check("sales report", pg.locator(".bar-chart .bar").count()==30 and "Top products" in pg.content())
    r=pg.request.get(BASE+"/admin/reports.php?from=2026-11-01&to=2026-11-30&export=csv"); check("csv export", r.ok and r.text().startswith("Date,Orders"), r.text()[:60])
    pg.screenshot(path=os.path.join(ROOT,"tests","screenshots","e2e_report.png"), full_page=True)
    go(pg,"/admin/coupons.php"); pg.fill("#code","test50"); pg.select_option("#type","fixed"); pg.fill("#value","500"); pg.click("text=Create coupon"); pg.wait_for_load_state(); check("create coupon", "TEST50 created" in pg.content())
    pg.locator("tr:has-text('TEST50') button:has-text('Turn off')").click(); pg.wait_for_load_state(); check("toggle coupon", pg.locator("tr:has-text('TEST50') .badge:has-text('Off')").count()==1)
    go(pg,"/admin/outbox.php"); check("outbox lists emails", pg.locator(".list-group-item-action").count()>=5)
    pg.locator(".list-group-item-action >> nth=0").click(); pg.wait_for_load_state(); check("outbox view email", pg.locator("iframe.email-frame").count()==1)
    go(pg,"/admin/outbox.php?view=../../includes/config.php"); check("outbox path traversal blocked", "DB_PASS" not in pg.content())
    # stock restored after cancel: bananas stock should be back to 45
    go(pg,"/admin/products.php?q=Bananas"); check("stock restored after cancel", re.search(r">\s*45\s*<", pg.content()) is not None)

    # ---------- Mobile ----------
    m=b.new_context(viewport={"width":390,"height":844}, is_mobile=True); m.route(re.compile(r"cdn\.jsdelivr\.net"), route)
    mp=m.new_page(); watch(mp)
    for path,name in [("/","home"),("/shop.php","shop"),("/product.php?slug=pure-honey","product")]:
        mp.goto(BASE+path); sw=mp.evaluate("document.documentElement.scrollWidth"); check(f"mobile {name} no horizontal scroll", sw<=392, str(sw))
        mp.screenshot(path=os.path.join(ROOT,"tests","screenshots",f"mobile_{name}.png"), full_page=False)
    b.close()

ok=sum(1 for r in results if r[1]); print(f"\n{ok}/{len(results)} checks passed")
print("Problems:", problems or "none")
sys.exit(0 if ok==len(results) and not problems else 1)
