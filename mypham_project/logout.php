
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Xoa session
$_SESSION = [];

// Huy session
session_destroy();

// Quay ve trang chu
header("Location: index.php");
exit;
?>
