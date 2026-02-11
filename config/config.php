<?php
// Application configuration
define('APP_NAME', 'Sistem Peminjaman Barang');
define('APP_URL', 'http://localhost/rentitem');
define('APP_VERSION', '1.0.0');

// Session configuration
define('SESSION_LIFETIME', 86400); // 24 hours
define('REMEMBER_LIFETIME', 2592000); // 30 days

// File upload configuration
define('UPLOAD_PATH', 'uploads/items/');
define('MAX_FILE_SIZE', 5242880); // 5MB
define('ALLOWED_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif']);

// Pagination
define('ITEMS_PER_PAGE', 12);
define('BORROWS_PER_PAGE', 10);

// Security
define('HASH_ALGO', PASSWORD_DEFAULT);
define('TOKEN_LENGTH', 32);

// Timezone
date_default_timezone_set('Asia/Jakarta');

// Error reporting
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Start session
session_start();

// Include core files first
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notification.php';
?>
