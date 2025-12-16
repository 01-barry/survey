<?php
session_start();
if (!isset($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}

$userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';

$isMobile = preg_match(
    '/Mobile|Android|iPhone|iPad|iPod|iOS|Silk|Kindle|BlackBerry|Opera Mini|Opera Mobi|Windows Phone/i',
    $userAgent
);
if (isset($_GET['view'])) {
    $view = $_GET['view'];
    if ($view === 'desktop') {
        setcookie('force_view', 'desktop', time() + 3600*24);
        $isMobile = false;
    } elseif ($view === 'mobile') {
        setcookie('force_view', 'mobile', time() + 3600*24);
        $isMobile = true;
    }
}

if (!empty($_COOKIE['force_view'])) {
    $isMobile = ($_COOKIE['force_view'] === 'mobile');
}

if ($isMobile) {
    header('Location: manage_mobile.php');
    exit;
} else {
    header('Location: manage.php');
    exit;
}
