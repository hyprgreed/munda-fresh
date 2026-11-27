    </main>
  </div>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // Ask before destructive actions (delete, cancel)
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-confirm]');
      if (btn && !confirm(btn.dataset.confirm)) e.preventDefault();
    });
  </script>
</body>

</html>
