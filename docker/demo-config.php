<?php

define('DB_HOST', 'db');
define('DB_PORT', '3306');
define('DB_NAME', 'foxdesk_demo');
define('DB_USER', 'foxdesk_demo_web');
define('DB_PASS', (string) getenv('FOXDESK_DEMO_WEB_PASSWORD'));
define('SECRET_KEY', (string) getenv('FOXDESK_DEMO_RATE_KEY'));
define('APP_DEBUG', false);
define('APP_NAME', 'FoxDesk');
define('UPLOAD_DIR', 'uploads/');
define('MAX_UPLOAD_SIZE', 8192);
define('IMAP_ENABLED', false);

date_default_timezone_set('UTC');
