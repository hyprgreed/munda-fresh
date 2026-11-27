<?php
require_once __DIR__ . '/includes/bootstrap.php';

// Logging out is a POST with a CSRF token, so another site cannot log users out with a link.
if (is_post()) {
    verify_csrf();
    $wasAdmin = is_admin();
    logout_user();
    flash('success', 'You have been logged out.');
    redirect($wasAdmin ? 'admin/login.php' : 'index.php');
}
redirect('index.php');
