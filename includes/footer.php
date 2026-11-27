  </main>

  <footer class="site-footer mt-5 pt-5 pb-3">
    <div class="container">
      <div class="row g-4">
        <div class="col-md-5">
          <h5 class="text-white">🧺 <?= e(APP_NAME) ?></h5>
          <p><?= e(APP_TAGLINE) ?>. We buy directly from smallholder farmers around Lilongwe, Dedza and Dowa and deliver to your door.</p>
        </div>
        <div class="col-6 col-md-3">
          <h6 class="text-white">Shop</h6>
          <ul class="list-unstyled">
            <li><a href="<?= url('shop.php') ?>">All products</a></li>
            <li><a href="<?= url('cart.php') ?>">My cart</a></li>
            <li><a href="<?= url('orders.php') ?>">Track an order</a></li>
          </ul>
        </div>
        <div class="col-6 col-md-4">
          <h6 class="text-white">Contact</h6>
          <ul class="list-unstyled">
            <li><i class="bi bi-geo-alt"></i> Area 47, Lilongwe, Malawi</li>
            <li><i class="bi bi-telephone"></i> <?= e(SHOP_PHONE) ?></li>
            <li><i class="bi bi-envelope"></i> <?= e(ADMIN_EMAIL) ?></li>
          </ul>
        </div>
      </div>
      <hr class="border-secondary">
      <p class="small text-center mb-0">&copy; <?= date('Y') ?> <?= e(APP_NAME) ?> · Student project by Kumbukani Harawa · Payments on this site are simulated</p>
    </div>
  </footer>

  <div class="toast-container position-fixed bottom-0 end-0 p-3">
    <div id="app-toast" class="toast align-items-center text-bg-success border-0" role="status" aria-live="polite" aria-atomic="true">
      <div class="d-flex">
        <div class="toast-body" id="app-toast-body"></div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="<?= url('assets/js/app.js') ?>"></script>
</body>

</html>
