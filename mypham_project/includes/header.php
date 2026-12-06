
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$baseUrl = '/mypham_project';

$currentPage = basename($_SERVER['PHP_SELF'] ?? '');

$tongSoLuongGioHang = 0;

if (!empty($_SESSION['gio_hang']) && is_array($_SESSION['gio_hang'])) {
    foreach ($_SESSION['gio_hang'] as $soLuong) {
        $tongSoLuongGioHang += max(0, (int)$soLuong);
    }
}

$daDangNhap = isset($_SESSION['nguoi_dung_id']);

function headerE($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$sanPhamActive = in_array(
    $currentPage,
    ['san_pham.php', 'chi_tiet_san_pham.php'],
    true
);
?>

<link rel="stylesheet"
      href="<?php echo headerE($baseUrl); ?>/assets/css/header.css">

<header class="main-header">

    <div class="header-container">

        <!-- LOGO -->
        <a href="<?php echo headerE($baseUrl); ?>/index.php" class="logo">
            <span class="logo-main">LUMI</span>
            <span class="logo-sub">BEAUTY</span>
        </a>

        <!-- MENU -->
        <nav class="main-nav">

            <a
                href="<?php echo headerE($baseUrl); ?>/index.php"
                class="<?php echo $currentPage === 'index.php' ? 'active' : ''; ?>"
            >
                Trang chủ
            </a>

            <a
                href="<?php echo headerE($baseUrl); ?>/san_pham.php"
                class="<?php echo $sanPhamActive ? 'active' : ''; ?>"
            >
                Sản phẩm
            </a>

            <a href="<?php echo headerE($baseUrl); ?>/san_pham.php">
                Thương hiệu
            </a>

            <a href="<?php echo headerE($baseUrl); ?>/san_pham.php">
                Khuyến mãi
            </a>

            <a
                href="<?php echo headerE($baseUrl); ?>/lien_he.php"
                class="<?php echo $currentPage === 'lien_he.php' ? 'active' : ''; ?>"
            >
                Liên hệ
            </a>

        </nav>

        <!-- CHỨC NĂNG -->
        <div class="header-actions">

            <a
                href="<?php echo headerE($baseUrl); ?>/cart.php"
                class="header-cart"
            >
                Giỏ hàng

                <span class="cart-count">
                    <?php echo $tongSoLuongGioHang; ?>
                </span>
            </a>

            <?php if ($daDangNhap): ?>

                <a
                    href="<?php echo headerE($baseUrl); ?>/tai_khoan.php"
                    class="header-account"
                >
                    Tài khoản
                </a>

            <?php else: ?>

                <a
                    href="<?php echo headerE($baseUrl); ?>/dang_nhap.php"
                    class="header-account"
                >
                    Đăng nhập
                </a>

            <?php endif; ?>

        </div>

    </div>

</header>
