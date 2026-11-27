<?php
/**
 * Munda Fresh – configuration.
 * Change the database settings below to match your XAMPP/WAMP setup.
 */

// ---------- Database (MySQL / MariaDB) ----------
const DB_HOST = 'localhost';
const DB_NAME = 'munda_fresh';
const DB_USER = 'root';
const DB_PASS = '';

// ---------- Shop settings ----------
const APP_NAME    = 'Munda Fresh';
const APP_TAGLINE = 'Farm-fresh produce delivered across Malawi';
const ADMIN_EMAIL = 'admin@mundafresh.mw';   // receives stock alerts and new-order emails
const SHOP_PHONE  = '+265 999 000 001';

// Delivery fee per city in MWK. Orders at or above FREE_DELIVERY_FROM get free delivery.
const DELIVERY_FEES = [
    'Lilongwe' => 2500,
    'Blantyre' => 5000,
    'Zomba'    => 5000,
    'Mzuzu'    => 6000,
];
const FREE_DELIVERY_FROM = 50000;

// Simulated payment: entering this PIN makes the payment fail ("insufficient funds"),
// so the failure path can be demonstrated. Any other 4-digit PIN succeeds.
const SIMULATED_FAIL_PIN = '0000';

// Password reset links stay valid for this many minutes.
const RESET_TOKEN_MINUTES = 30;

// Login throttling: after this many failed attempts, wait LOGIN_LOCK_MINUTES.
const LOGIN_MAX_ATTEMPTS = 5;
const LOGIN_LOCK_MINUTES = 10;

// Products per page in the catalogue.
const PRODUCTS_PER_PAGE = 12;

// Set to true to also try PHP's mail() function. Every email is always saved to
// storage/mail_outbox/ (viewable in Admin > Email Outbox) so the site works without a mail server.
const SEND_REAL_EMAIL = false;

date_default_timezone_set('Africa/Blantyre');
