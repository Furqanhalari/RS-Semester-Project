<?php
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_httponly', 1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('DB_HOST', 'localhost');
define('DB_PORT', '3306');
define('DB_NAME', 'news_recommender');
define('DB_USER', 'root');
define('DB_PASSWORD', '');

define('BASE_URL', 'http://localhost/RS/web');
define('SESSION_NAME', 'news_sess');
?>
