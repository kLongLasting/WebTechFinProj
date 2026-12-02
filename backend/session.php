<?php

function start_secure_session(): void
{
    // Prevent duplicate session initialization.
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    // Detect HTTPS.
    $isHttps = !empty($_SERVER['HTTPS']) &&
               strtolower($_SERVER['HTTPS']) !== 'off';

    // Configure session security.
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    // Configure secure session cookies.
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    // Create or resume the session.
    session_start();
}