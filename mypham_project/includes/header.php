
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$baseUrl = '/mypham_project';
?>

<header class="main-header">
    <div class="header-container">

        <a href="<?php echo $baseUrl; ?>/index.php" class="logo">
            <span class="logo-main">LUMI</span>
            <span class="logo-sub">BEAUTY</span>
        </a>

        <nav class="main-nav">
            <a href="<?php echo $baseUrl; ?>/index.php">Trang chủ</a>

            <a href="<?php echo $baseUrl; ?>/san_pham.php"
               class="<?php echo basename($_SERVER['PHP_SELF']) === 'san_pham.php' ? 'active' : ''; ?>">
                Sản phẩm
            </a>

            <a href="<?php echo $baseUrl; ?>/san_pham.php">Thương hiệu</a>
            <a href="<?php echo $baseUrl; ?>/san_pham.php">Khuyến mãi</a>
            <a href="<?php echo $baseUrl; ?>/lien_he.php">Liên hệ</a>
        </nav>

        <div class="header-actions">
            <a href="<?php echo $baseUrl; ?>/gio_hang.php" class="header-cart">
                Giỏ hàng
            </a>

            <?php if (isset($_SESSION['nguoi_dung_id'])): ?>
                <a href="<?php echo $baseUrl; ?>/tai_khoan.php" class="header-account">
                    Tài khoản
                </a>
            <?php else: ?>
                <a href="<?php echo $baseUrl; ?>/dang_nhap.php" class="header-account">
                    Đăng nhập
                </a>
            <?php endif; ?>
        </div>

    </div>
</header>
