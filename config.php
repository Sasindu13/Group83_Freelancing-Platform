<?php
/**
 * Application configuration.
 * Change the database settings to match  MySQL  server.
 */

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3308');          // WAMP: Mysql  3308
define('DB_NAME', 'freelancer');
define('DB_USER', 'root');
define('DB_PASS', '');

define('APP_NAME', 'AI FreelanceHub');

// URL path of this folder on the web server, without a trailing slash.
// e.g. http://localhost/sasindu  ->  '/sasindu'   |   site root  ->  ''
define('BASE_URL', '/Group83_Freelancing-Platform');

define('CURRENCY', '$');

date_default_timezone_set('Asia/Colombo');
