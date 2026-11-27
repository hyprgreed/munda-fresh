/**
 * Munda Fresh – front-end behaviour.
 * Every feature also works without JavaScript (plain form posts); this file makes it smoother.
 */
(function () {
  "use strict";

  const BASE = document.querySelector('meta[name="base-url"]')?.content || "";
  const CSRF = document.querySelector('meta[name="csrf-token"]')?.content || "";

  // ---------- Small helpers ----------
  function toast(message, ok = true) {
    const el = document.getElementById("app-toast");
    if (!el || !window.bootstrap) return alert(message);
    el.classList.toggle("text-bg-success", ok);
    el.classList.toggle("text-bg-danger", !ok);
    document.getElementById("app-toast-body").textContent = message;
    bootstrap.Toast.getOrCreateInstance(el, { delay: 2500 }).show();
  }

  async function postForm(url, formData) {
    const res = await fetch(url, {
      method: "POST",
      body: formData,
      headers: { "X-Requested-With": "XMLHttpRequest", "X-CSRF-Token": CSRF },
      credentials: "same-origin",
    });
    const data = await res.json().catch(() => ({ success: false, message: "Unexpected server response." }));
    data.status = res.status;
    return data;
  }

  function escapeHtml(text) {
    const div = document.createElement("div");
    div.textContent = String(text);
    return div.innerHTML;
  }

  // ---------- Add to cart without reloading the page ----------
  document.addEventListener("submit", async (e) => {
    const form = e.target.closest(".add-to-cart-form");
    if (!form) return;
    e.preventDefault();
    const btn = form.querySelector("button");
    btn.disabled = true;
    try {
      // getAttribute, because form.action is hidden by the <input name="action"> field
      const data = await postForm(form.getAttribute("action"), new FormData(form));
      toast(data.message, data.success);
      const badge = document.getElementById("cart-count");
      if (badge && typeof data.cart_count === "number") {
        badge.textContent = data.cart_count;
        badge.classList.add("bump");
        setTimeout(() => badge.classList.remove("bump"), 400);
      }
    } catch (err) {
      form.submit(); // fall back to a normal post
    } finally {
      btn.disabled = false;
    }
  });

  // ---------- Wishlist hearts ----------
  document.addEventListener("click", async (e) => {
    const btn = e.target.closest("[data-wishlist]");
    if (!btn) return;
    e.preventDefault();
    const fd = new FormData();
    fd.append("product_id", btn.dataset.wishlist);
    fd.append("csrf_token", CSRF);
    const data = await postForm(BASE + "/wishlist.php", fd);
    if (data.login) {
      window.location.href = BASE + "/login.php";
      return;
    }
    toast(data.message, data.success);
    if (data.success) {
      btn.classList.toggle("active", data.in_wishlist);
      btn.setAttribute("aria-pressed", data.in_wishlist ? "true" : "false");
      const icon = btn.querySelector("i");
      icon.className = "bi " + (data.in_wishlist ? "bi-heart-fill" : "bi-heart");
      const label = btn.querySelector("span");
      if (label) label.textContent = data.in_wishlist ? "In your wishlist" : "Add to wishlist";
    }
  });

  // ---------- Live search suggestions in the header ----------
  const search = document.getElementById("live-search");
  const results = document.getElementById("live-results");
  if (search && results) {
    let timer;
    let active = -1;

    search.addEventListener("input", () => {
      clearTimeout(timer);
      const q = search.value.trim();
      if (q.length < 2) {
        results.innerHTML = "";
        return;
      }
      timer = setTimeout(async () => {
        try {
          const res = await fetch(BASE + "/api/search.php?q=" + encodeURIComponent(q));
          const items = await res.json();
          active = -1;
          if (!items.length) {
            results.innerHTML = '<div class="list-group-item small text-muted">No products found</div>';
            return;
          }
          results.innerHTML = items
            .map(
              (it) => `<a href="${escapeHtml(it.url)}" class="list-group-item list-group-item-action d-flex align-items-center gap-2">
                  <img src="${escapeHtml(it.image)}" alt="" width="36" height="36" class="rounded">
                  <span class="flex-grow-1"><span class="d-block fw-semibold small">${escapeHtml(it.name)}</span>
                  <small class="text-muted">${escapeHtml(it.category)} · ${escapeHtml(it.price)}</small></span></a>`
            )
            .join("");
        } catch (err) {
          results.innerHTML = "";
        }
      }, 250);
    });

    search.addEventListener("keydown", (e) => {
      const links = results.querySelectorAll("a");
      if (!links.length) return;
      if (e.key === "ArrowDown" || e.key === "ArrowUp") {
        e.preventDefault();
        active = e.key === "ArrowDown" ? (active + 1) % links.length : (active - 1 + links.length) % links.length;
        links.forEach((a, i) => a.classList.toggle("active", i === active));
      } else if (e.key === "Enter" && active >= 0) {
        e.preventDefault();
        window.location.href = links[active].href;
      } else if (e.key === "Escape") {
        results.innerHTML = "";
      }
    });

    document.addEventListener("click", (e) => {
      if (!e.target.closest(".nav-search")) results.innerHTML = "";
    });
  }

  // ---------- Cart page: update quantity automatically when changed ----------
  document.querySelectorAll(".auto-submit").forEach((input) => {
    input.addEventListener("change", () => input.form.submit());
  });

  // ---------- Confirmation prompts for destructive buttons ----------
  document.addEventListener("click", (e) => {
    const btn = e.target.closest("[data-confirm]");
    if (btn && !confirm(btn.dataset.confirm)) e.preventDefault();
  });

  // ---------- Checkout: update delivery fee and total when the city changes ----------
  const city = document.getElementById("city");
  const totals = document.getElementById("totals");
  if (city && totals) {
    const subtotal = parseFloat(totals.dataset.subtotal);
    const freeFrom = parseFloat(totals.dataset.freeFrom);
    const fmt = (n) => "MK " + Math.round(n).toLocaleString("en-US");
    const update = () => {
      const fee = subtotal >= freeFrom ? 0 : parseFloat(city.selectedOptions[0].dataset.fee);
      document.getElementById("delivery-fee").textContent = fee === 0 ? "Free" : fmt(fee);
      document.getElementById("grand-total").textContent = fmt(subtotal + fee);
    };
    city.addEventListener("change", update);
    update();
  }

  // ---------- Bootstrap-style validation hints before submitting forms ----------
  document.querySelectorAll("form[novalidate]").forEach((form) => {
    form.addEventListener("submit", (e) => {
      if (!form.checkValidity()) {
        e.preventDefault();
        e.stopImmediatePropagation();
        form.querySelectorAll(":invalid").forEach((el) => el.classList.add("is-invalid"));
        form.querySelector(":invalid")?.focus();
      }
    });
    form.addEventListener("input", (e) => {
      if (e.target.classList.contains("is-invalid") && e.target.checkValidity()) e.target.classList.remove("is-invalid");
    });
  });
})();
