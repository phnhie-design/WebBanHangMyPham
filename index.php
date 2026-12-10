<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . "/includes/db.php";

// Khoi tao gio hang va ma bao mat cho thao tac them san pham.
if (!isset($_SESSION['gio_hang']) || !is_array($_SESSION['gio_hang'])) {
    $_SESSION['gio_hang'] = [];
}

if (empty($_SESSION['csrf_cart'])) {
    $_SESSION['csrf_cart'] = bin2hex(random_bytes(32));
}

$is_logged_in = isset($_SESSION["nguoi_dung_id"]);
$ho_ten = $_SESSION["ho_ten"] ?? "";
$vai_tro = $_SESSION["vai_tro"] ?? "";

// Lấy ID danh mục con theo tên để liên kết từ menu trang chủ
// đến đúng danh sách sản phẩm, thay vì chỉ tìm kiếm từ khóa.
$menuDanhMucConIds = [];
$sqlMenuDanhMuc = "
    SELECT id, ten_danh_muc
    FROM danh_muc
    WHERE danh_muc_cha_id IN (8, 9, 10, 11, 12)
      AND trang_thai = 'hoat_dong'
";
$resultMenuDanhMuc = $conn->query($sqlMenuDanhMuc);
if ($resultMenuDanhMuc) {
    while ($rowMenu = $resultMenuDanhMuc->fetch_assoc()) {
        $tenMenu = mb_strtolower(trim($rowMenu['ten_danh_muc']), 'UTF-8');
        $menuDanhMucConIds[$tenMenu] = (int)$rowMenu['id'];
    }
}

// Tạo URL lọc theo ID danh mục con. Nếu tên chưa tồn tại trong DB,
// dùng từ khóa làm phương án dự phòng để không tạo liên kết ID=0.
function urlDanhMucConTrangChu($menuDanhMucConIds, $tenDanhMuc, $tuKhoaDuPhong = '')
{
    $key = mb_strtolower(trim($tenDanhMuc), 'UTF-8');
    if (!empty($menuDanhMucConIds[$key])) {
        return 'pages/products.php?danh_muc_con=' . (int)$menuDanhMucConIds[$key];
    }
    return 'pages/products.php?keyword=' . rawurlencode($tuKhoaDuPhong !== '' ? $tuKhoaDuPhong : $tenDanhMuc);
}

// Sản phẩm được truy vấn riêng theo từng danh mục ở phần nội dung trang chủ.

// Đếm số sản phẩm trong giỏ hàng
$so_luong_gio_hang = 0;
if (!empty($_SESSION['gio_hang']) && is_array($_SESSION['gio_hang'])) {
    foreach ($_SESSION['gio_hang'] as $item) {
        if (is_array($item)) {
            $so_luong_gio_hang += (int)($item['so_luong'] ?? $item['quantity'] ?? 0);
        } else {
            $so_luong_gio_hang += (int)$item;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>LUMI BEAUTY | Mỹ phẩm & chăm sóc sắc đẹp</title>
<meta name="description" content="LUMI BEAUTY - Không gian mua sắm mỹ phẩm và chăm sóc sắc đẹp.">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

<style>

/* TIÊU ĐỀ TỪNG NHÓM SẢN PHẨM */
.product-category-section {
    padding: 10px 0 25px;
}

.category-heading {
    display: flex;
    justify-content: space-between;
    align-items: end;
    gap: 15px;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid #f0e1e9;
}

.category-heading h2 {
    font-family: Georgia, serif;
    font-size: clamp(25px, 3vw, 34px);
    color: #432c39;
    font-weight: 700;
    margin: 8px 0;
}

.category-heading p {
    color: #887681;
    font-size: 13px;
    margin: 0;
}

.category-view-all {
    color: #d63384;
    font-size: 13px;
    font-weight: 700;
    white-space: nowrap;
    padding-bottom: 5px;
}

.category-view-all:hover {
    color: #a91e62;
}

@media(max-width: 575px) {
    .category-heading {
        align-items: start;
        flex-direction: column;
    }
}

:root {
    --pink: #d63384;
    --pink-dark: #a91e62;
    --pink-soft: #fff0f6;
    --ink: #352630;
    --muted: #887681;
    --line: #f0e1e9;
    --wine: #54283e;
}

* {
    box-sizing: border-box;
}

html {
    scroll-behavior: smooth;
}

body {
    margin: 0;
    color: var(--ink);
    font-family: 'Segoe UI', Arial, sans-serif;
    background: #fff;
}

a {
    text-decoration: none;
}

/* HEADER */
.site-header {
    background: #fff;
    position: relative;
    z-index: 1000;
    border-bottom: 1px solid #f3e8ed;
}

.header-main {
    padding: 18px 0;
}

.brand {
    display: inline-flex;
    align-items: center;
    color: var(--pink);
    font-size: clamp(23px, 2.1vw, 36px);
    font-weight: 800;
    letter-spacing: 2px;
    white-space: nowrap;
    line-height: 1;
}

.search-form .form-control {
    height: 54px;
    border: 1px solid #ead9e1;
    border-right: 0;
    border-radius: 30px 0 0 30px;
    padding: 0 24px;
    font-size: 16px;
    box-shadow: none;
}

.search-form .form-control:focus {
    border-color: #e7a3c2;
}

.search-form .btn {
    min-width: 112px;
    border: 0;
    border-radius: 0 30px 30px 0;
    background: var(--pink);
    color: #fff;
    font-size: 16px;
}

.search-form .btn:hover {
    background: var(--pink-dark);
}

.header-actions {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    gap: 19px;
    white-space: nowrap;
}

.header-action {
    color: #342b30;
    font-size: 15px;
    transition: .2s;
}

.header-action:hover {
    color: var(--pink);
}

.cart-link {
    position: relative;
}

.cart-count {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    border-radius: 20px;
    background: var(--pink);
    color: white;
    font-size: 11px;
    margin-left: 3px;
    vertical-align: top;
}

/* MENU */
.main-nav {
    border-top: 1px solid #f8f0f4;
    background: #fff;
}

.main-nav .navbar-nav {
    gap: 30px;
}

.main-nav .nav-link {
    padding: 15px 4px !important;
    color: #493640;
    font-size: 14px;
    font-weight: 650;
    transition: .2s;
}

.main-nav .nav-link:hover,
.main-nav .nav-link.active {
    color: var(--pink);
}

.main-nav .navbar-toggler {
    border: 1px solid var(--line);
    box-shadow: none;
}

.main-nav .dropdown-menu {
    border: 1px solid #f1dce6;
    border-radius: 14px;
    box-shadow: 0 16px 40px #54283e18;
    padding: 17px;
    min-width: 280px;
}

.mega-menu {
    width: min(900px, 94vw);
    left: 50% !important;
    transform: translateX(-50%);
    padding: 24px !important;
}

.mega-title {
    font-size: 13px;
    font-weight: 800;
    color: var(--pink-dark);
    text-transform: uppercase;
    letter-spacing: .5px;
    margin-bottom: 9px;
}

.mega-menu a.sub-link {
    display: block;
    padding: 5px 0;
    color: #67545e;
    font-size: 13px;
}

.mega-menu a.sub-link:hover {
    color: var(--pink);
    padding-left: 4px;
}

/* BANNER */
.hero-section {
    padding: 24px 0 10px;
}

.hero-carousel {
    overflow: hidden;
    border-radius: 20px;
    box-shadow: 0 15px 45px #6f385019;
}

.hero-carousel .carousel-item {
    height: clamp(300px, 37vw, 510px);
    background: #fcebf2;
}

.hero-carousel img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.hero-carousel .carousel-control-prev,
.hero-carousel .carousel-control-next {
    width: 7%;
    opacity: 1;
}

.hero-carousel .carousel-control-prev-icon,
.hero-carousel .carousel-control-next-icon {
    width: 48px;
    height: 48px;
    padding: 12px;
    border-radius: 50%;
    background-color: #fff;
    background-size: 45%;
    filter: none;
    box-shadow: 0 5px 20px #3c1b2b35;
}

.hero-carousel .carousel-indicators {
    margin-bottom: 17px;
    gap: 7px;
}

.hero-carousel .carousel-indicators [data-bs-target] {
    width: 9px;
    height: 9px;
    border: 0;
    border-radius: 50%;
    background: #fff;
    opacity: .65;
}

.hero-carousel .carousel-indicators .active {
    width: 27px;
    border-radius: 20px;
    background: var(--pink);
    opacity: 1;
}

/* SẢN PHẨM */
.section-wrap {
    padding: 45px 0 65px;
}

.section-heading {
    text-align: center;
    margin-bottom: 28px;
}

.section-kicker {
    color: var(--pink);
    font-size: 11px;
    font-weight: 800;
    letter-spacing: 2.4px;
    text-transform: uppercase;
}

.section-heading h1,
.section-heading h2 {
    font-family: Georgia, serif;
    font-size: clamp(27px, 3vw, 38px);
    font-weight: 700;
    margin: 8px 0;
    color: #432c39;
}

.section-heading p {
    font-size: 14px;
    color: var(--muted);
    margin: 0;
}

.product-card {
    height: 100%;
    border: 1px solid #f1e5eb;
    border-radius: 15px;
    background: #fff;
    overflow: hidden;
    transition: transform .25s, box-shadow .25s;
}

.product-card:hover {
    transform: translateY(-6px);
    box-shadow: 0 15px 35px #6b2b4815;
}

.product-image-wrap {
    height: 245px;
    position: relative;
    display: block;
    background: #fff7fa;
    overflow: hidden;
}

.product-image-wrap img {
    width: 100%;
    height: 100%;
    object-fit: contain;
    padding: 18px;
    transition: transform .35s;
}

.product-card:hover .product-image-wrap img {
    transform: scale(1.05);
}

.product-badge {
    position: absolute;
    top: 13px;
    left: 13px;
    background: #fff0f6;
    color: var(--pink-dark);
    padding: 6px 10px;
    border-radius: 20px;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: .5px;
}

.product-info {
    padding: 16px;
}

/* TÊN SẢN PHẨM */
.product-name {
    min-height: 44px;
    color: #49313d;
    font-family: "Segoe UI", sans-serif;
    font-size: 14px;
    font-weight: 600;
    line-height: 1.6;
    letter-spacing: 0.15px;
    margin-bottom: 8px;
    transition: color .25s ease;
}

.product-card:hover .product-name {
    color: #c34d80;
}

.product-price {
    color: var(--pink-dark);
    font-size: 18px;
    font-weight: 800;
    margin: 8px 0 4px;
}

/* GIÁ GỐC VÀ GIÁ KHUYẾN MÃI TRÊN THẺ SẢN PHẨM */
.product-price-box {
    margin: 8px 0 10px;
    min-height: 48px;
}
.product-price {
    color: var(--pink-dark);
    font-size: 18px;
    font-weight: 800;
    margin: 0 0 3px;
}
.product-old-price {
    display: inline-block;
    color: #9b8b93;
    font-size: 12px;
    text-decoration: line-through;
    margin-right: 6px;
}
.product-discount {
    display: inline-block;
    padding: 3px 7px;
    border-radius: 20px;
    background: #fff0f6;
    color: #b42368;
    font-size: 10px;
    font-weight: 800;
    vertical-align: 1px;
}
.product-promo-note {
    display: block;
    color: #c04478;
    font-size: 10px;
    margin-top: 2px;
}

.product-stock {
    font-size: 11px;
    color: #8d7d85;
    margin-bottom: 12px;
}

.btn-product {
    display: block;
    text-align: center;
    border: 1px solid #e8b5cc;
    border-radius: 25px;
    color: var(--pink-dark);
    font-size: 12px;
    font-weight: 700;
    padding: 9px 12px;
    transition: .2s;
}

.btn-product:hover {
    background: var(--pink);
    border-color: var(--pink);
    color: white;
}

.btn-all {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    border-radius: 28px;
    background: var(--pink);
    color: white;
    padding: 12px 25px;
    font-size: 13px;
    font-weight: 700;
}.btn-all:hover {
    background: var(--pink-dark);
    color: white;
}

.empty-products {
    padding: 45px 15px;
    text-align: center;
    border: 1px dashed #e8cbd9;
    border-radius: 15px;
    color: var(--muted);
}

/* FOOTER */
.footer {
    background: #34212d;
    color: #f9edf3;
    padding: 52px 0 0;
    margin-top: 15px;
}

.footer-brand {
    font-size: 25px;
    font-weight: 800;
    letter-spacing: 1.5px;
    color: #ff8fbd;
}

.footer p,
.footer a {
    color: #d9c6d0;
    font-size: 13px;
    line-height: 1.9;
}

.footer a:hover {
    color: #ff9fc6;
}

.footer h6 {
    color: #fff;
    font-size: 13px;
    font-weight: 800;
    letter-spacing: .6px;
    margin: 5px 0 15px;
}

.footer-bottom {
    border-top: 1px solid #ffffff20;
    margin-top: 32px;
    padding: 18px 0;
    text-align: center;
    color: #c5aeb9;
    font-size: 11px;
}

/* RESPONSIVE */
@media(min-width: 992px) {
    .main-nav .dropdown:hover > .dropdown-menu {
        display: block;
        margin-top: 0;
    }
}

@media(max-width: 991.98px) {
    .header-actions {
        gap: 12px;
    }

    .header-action {
        font-size: 13px;
    }

    .main-nav .navbar-nav {
        gap: 5px;
    }

    .mega-menu {
        position: static !important;
        transform: none;
        width: 100%;
        box-shadow: none;
    }

    .hero-carousel .carousel-item {
        height: 380px;
    }
}

@media(max-width: 767.98px) {
    .header-main {
        padding: 14px 0;
    }

    .brand {
        font-size: 24px;
    }

    .header-actions {
        gap: 12px;
    }

    .header-action {
        font-size: 12px;
    }

    .search-row {
        margin-top: 14px;
    }

    .search-form .form-control {
        height: 45px;
        font-size: 13px;
        padding: 0 16px;
    }

    .search-form .btn {
        min-width: 78px;
        font-size: 13px;
    }

    .hero-section {
        padding-top: 14px;
    }

    .hero-carousel {
        border-radius: 12px;
    }

    .hero-carousel .carousel-item {
        height: 270px;
    }

    .hero-carousel .carousel-control-prev-icon,
    .hero-carousel .carousel-control-next-icon {
        width: 34px;
        height: 34px;
    }

    .section-wrap {
        padding: 35px 0 45px;
    }

    .product-image-wrap {
        height: 190px;
    }

    .product-info {
        padding: 12px;
    }

    .product-name {
        font-size: 12px;
        min-height: 52px;
    }

    .product-price {
        font-size: 15px;
    }

    .footer {
        padding-top: 38px;
    }
}

@media(max-width: 420px) {
    .brand {
        font-size: 21px;
        letter-spacing: 1px;
    }

    .header-actions {
        gap: 9px;
    }

    .header-action {
        font-size: 11px;
    }

    .hero-carousel .carousel-item {
        height: 220px;
    }

    .product-image-wrap {
        height: 160px;
    }
}


/* ===== CAN CHINH GIAO DIEN ===== */
.header-main > .row {
    min-height: 72px;
}
.search-row {
    min-width: 0;
}
.header-actions {
    flex-wrap: wrap;
}
.main-nav .navbar-nav {
    justify-content: center;
}
.mega-menu {
    max-width: 1100px;
}
.mega-menu > .row {
    row-gap: 22px;
}
.hero-section .container {
    max-width: 1320px;
}
.hero-carousel {
    background: #fff5f8;
}
.hero-carousel .carousel-item {
    height: clamp(260px, 34vw, 460px);
}
.hero-carousel img {
    object-position: center;
}
.section-wrap {
    padding-top: 48px;
}
.product-category-section {
    padding: 26px 24px 30px;
    margin-bottom: 34px !important;
    border: 1px solid #f3e7ed;
    border-radius: 20px;
    background: #fff;
}
.category-heading {
    align-items: center;
    margin-bottom: 22px;
}
.category-heading h2 {
    font-size: clamp(24px, 2.5vw, 32px);
}
.product-card {
    display: flex;
    flex-direction: column;
    min-height: 100%;
}
.product-image-wrap {
    height: 250px;
    flex: 0 0 250px;
}
.product-info {
    display: flex;
    flex: 1;
    flex-direction: column;
}
.product-name {
    min-height: 44px;
}
.product-price {
    margin-top: auto;
    padding-top: 8px;
}
.product-stock {
    min-height: 18px;
}
.btn-product {
    margin-top: auto;
}
.empty-products {
    background: #fff8fb;
}
.footer {
    margin-top: 0;
}
@media (max-width: 991.98px) {
    .product-category-section {
        padding: 22px 18px 25px;
    }
    .product-image-wrap {
        height: 220px;
        flex-basis: 220px;
    }
}
@media (max-width: 767.98px) {
    .header-actions {
        justify-content: flex-end;
        gap: 8px;
    }
    .product-category-section {
        padding: 18px 12px 22px;
        border-radius: 14px;
    }
    .product-image-wrap {
        height: 185px;
        flex-basis: 185px;
    }
}
@media (max-width: 420px) {
    .product-image-wrap {
        height: 155px;
        flex-basis: 155px;
    }
    .product-image-wrap img {
        padding: 10px;
    }
}


/* NUT MUA HANG TREN THE SAN PHAM */
.product-category-name {
    color: #b36b83;
    font-size: 12px;
    margin-bottom: 6px;
}

.product-buy-form {
    margin-top: auto;
    margin-bottom: 9px;
}

.btn-buy-product {
    display: block;
    width: 100%;
    border: 1px solid var(--pink);
    border-radius: 25px;
    background: var(--pink);
    color: #fff;
    font-size: 12px;
    font-weight: 700;
    padding: 10px 12px;
    transition: .2s;
}

.btn-buy-product:hover {
    background: var(--pink-dark);
    border-color: var(--pink-dark);
}

.btn-buy-product:disabled {
    background: #c9c2c6;
    border-color: #c9c2c6;
    cursor: not-allowed;
}

.product-info .btn-product {
    margin-top: 0;
}

.product-add-cart-form {
    margin: 0;
}

.product-add-cart-form .btn-product {
    width: 100%;
    background: #fff;
    cursor: pointer;
}

.product-add-cart-form .btn-product:disabled {
    color: #999;
    border-color: #c9c2c6;
    cursor: not-allowed;
}

/* DANH MỤC CON TRÊN TRANG CHỦ */
.subcategory-section {
    margin-top: 30px;
}

.subcategory-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 12px;
    margin-bottom: 17px;
    padding-bottom: 10px;
    border-bottom: 1px solid #f2e5eb;
}

.subcategory-heading h3 {
    margin: 0;
    color: #54283e;
    font-size: 19px;
    font-weight: 750;
}

.subcategory-heading a {
    color: #d63384;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}

.subcategory-heading a:hover {
    color: #a91e62;
}

.subcategory-section .product-card {
    height: 100%;
}

.subcategory-section .product-image-wrap {
    display: block;
}

.subcategory-section .product-image-wrap img {
    object-fit: contain;
}

@media(max-width: 575px) {
    .subcategory-heading h3 {
        font-size: 16px;
    }

    .subcategory-section {
        margin-top: 23px;
    }
}

</style>
</head>

<body>

<!-- HEADER -->
<header class="site-header">
    <div class="container header-main">
        <div class="row align-items-center g-3">

            <div class="col-6 col-lg-3">
                <a href="index.php" class="brand">LUMI BEAUTY</a>
            </div>

            <div class="col-6 col-lg-3 order-lg-3">
                <div class="header-actions">

                    <?php if ($is_logged_in && $vai_tro === 'khach_hang'): ?>

                        <div class="dropdown">
                            <a href="#" class="header-action dropdown-toggle" data-bs-toggle="dropdown">
                                <?= htmlspecialchars($ho_ten, ENT_QUOTES, 'UTF-8') ?>
                            </a>

                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="pages/profile.php">Tài khoản của tôi</a></li>
                                <li><a class="dropdown-item" href="my_orders.php">Đơn hàng của tôi</a></li>
                                <li><a class="dropdown-item" href="logout.php">Đăng xuất</a></li>
                            </ul>
                        </div>

                    <?php elseif (!$is_logged_in): ?>

                        <a class="header-action" href="login.php">Đăng nhập</a>
                        <a class="header-action" href="register.php">Đăng ký</a>

                    <?php else: ?>

                        <a class="header-action" href="logout.php">Đăng xuất</a>

                    <?php endif; ?>

                    <a class="header-action cart-link" href="cart.php">
                        Giỏ hàng
                        <span class="cart-count"><?= (int)$so_luong_gio_hang ?></span>
                    </a>

                </div>
            </div>

            <div class="col-12 col-lg-6 order-lg-2 search-row">
                <form action="pages/products.php" method="GET" class="search-form">
                    <div class="input-group">
                        <input
                            type="text"
                            name="keyword"
                            class="form-control"
                            placeholder="Tìm kiếm mỹ phẩm..."
                            aria-label="Tìm kiếm mỹ phẩm"
                        >

                        <button class="btn" type="submit">Tìm kiếm</button>
                    </div>
                </form>
            </div>

        </div>
    </div>

    <!-- MENU -->
    <nav class="navbar navbar-expand-lg main-nav">
        <div class="container">

            <button
                class="navbar-toggler ms-auto"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainMenu"
                aria-controls="mainMenu"
                aria-expanded="false"
                aria-label="Mở menu"
            >
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse justify-content-center" id="mainMenu">
                <ul class="navbar-nav align-items-lg-center">

                    <li class="nav-item">
                        <a class="nav-link active" href="index.php">Trang chủ</a>
                    </li>

                    <li class="nav-item dropdown">

                        <a
                            class="nav-link dropdown-toggle"
                            href="pages/products.php"
                            role="button"
                            data-bs-toggle="dropdown"
                            aria-expanded="false"
                        >
                            Sản phẩm
                        </a>

                        <div class="dropdown-menu mega-menu">
                            <div class="row g-4">

                                <!-- SKIN CARE -->
                                <div class="col-12 col-md">
                                    <div class="mega-title">Skin Care</div>

                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Sữa rửa mặt', 'Sua rua mat'), ENT_QUOTES, 'UTF-8') ?>">Sữa rửa mặt</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Toner'), ENT_QUOTES, 'UTF-8') ?>">Toner</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Serum'), ENT_QUOTES, 'UTF-8') ?>">Serum</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Kem dưỡng ẩm', 'Kem duong am'), ENT_QUOTES, 'UTF-8') ?>">Kem dưỡng ẩm</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Kem chống nắng', 'Kem chong nang'), ENT_QUOTES, 'UTF-8') ?>">Kem chống nắng</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Mặt nạ', 'Mat na'), ENT_QUOTES, 'UTF-8') ?>">Mặt nạ</a>
                                </div>

                                <!-- MAKEUP -->
                                <div class="col-12 col-md">
                                    <div class="mega-title">Makeup</div>

                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Kem nền', 'Kem nen'), ENT_QUOTES, 'UTF-8') ?>">Kem nền</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Phấn phủ', 'Phan phu'), ENT_QUOTES, 'UTF-8') ?>">Phấn phủ</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Son môi', 'Son moi'), ENT_QUOTES, 'UTF-8') ?>">Son môi</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Má hồng', 'Ma hong'), ENT_QUOTES, 'UTF-8') ?>">Má hồng</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Kẻ mắt', 'Ke mat'), ENT_QUOTES, 'UTF-8') ?>">Kẻ mắt</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Mascara'), ENT_QUOTES, 'UTF-8') ?>">Mascara</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Bảng màu mắt', 'Bang mau mat'), ENT_QUOTES, 'UTF-8') ?>">Bảng màu mắt</a>
                                </div>

                                <!-- BODY & HAIR -->
                                <div class="col-12 col-md">
                                    <div class="mega-title">Chăm sóc cơ thể & tóc</div>

                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Sữa tắm', 'Sua tam'), ENT_QUOTES, 'UTF-8') ?>">Sữa tắm</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Tẩy tế bào chết body', 'Tay te bao chet body'), ENT_QUOTES, 'UTF-8') ?>">Tẩy tế bào chết body</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Dưỡng thể', 'Duong the'), ENT_QUOTES, 'UTF-8') ?>">Dưỡng thể</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Dầu gội', 'Dau goi'), ENT_QUOTES, 'UTF-8') ?>">Dầu gội</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Dầu xả', 'Dau xa'), ENT_QUOTES, 'UTF-8') ?>">Dầu xả</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Tinh dầu dưỡng tóc', 'Tinh dau duong toc'), ENT_QUOTES, 'UTF-8') ?>">Tinh dầu dưỡng tóc</a>
                                </div>

                                <!-- PERFUME -->
                                <div class="col-12 col-md">
                                    <div class="mega-title">Nước hoa & hương thơm</div>

                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Nước hoa chiết', 'Nuoc hoa chiet'), ENT_QUOTES, 'UTF-8') ?>">Nước hoa chiết</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Nước hoa fullsize', 'Nuoc hoa fullsize'), ENT_QUOTES, 'UTF-8') ?>">Nước hoa fullsize</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Body mist', 'Body mist'), ENT_QUOTES, 'UTF-8') ?>">Xịt Body Mist</a>
                                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Nến thơm', 'Nen thom'), ENT_QUOTES, 'UTF-8') ?>">Nến thơm</a>
                                </div>

                <!-- ACCESSORIES -->
                <div class="col-12 col-md">
                    <div class="mega-title">Dụng cụ & phụ kiện</div>

                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Cọ trang điểm', 'Co trang diem'), ENT_QUOTES, 'UTF-8') ?>">Cọ trang điểm</a>
                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Bông mút', 'Bong mut'), ENT_QUOTES, 'UTF-8') ?>">Bông mút</a>
                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Kẹp bấm mi', 'Kep bam mi'), ENT_QUOTES, 'UTF-8') ?>">Kẹp bấm mi</a>
                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Máy rửa mặt', 'May rua mat'), ENT_QUOTES, 'UTF-8') ?>">Máy rửa mặt</a>
                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Bông tẩy trang', 'Bong tay trang'), ENT_QUOTES, 'UTF-8') ?>">Bông tẩy trang</a>
                    <a class="sub-link" href="<?= htmlspecialchars(urlDanhMucConTrangChu($menuDanhMucConIds, 'Hộp/set quà tặng làm đẹp', 'Set qua tang'), ENT_QUOTES, 'UTF-8') ?>">Hộp/set quà tặng làm đẹp</a>
                </div>

                            </div>
                        </div>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="pages/promotions.php">Khuyến mãi</a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="#lien-he">Liên hệ</a>
                    </li>

                </ul>
            </div>
        </div>
    </nav>
</header>

<!-- THÔNG BÁO ĐĂNG KÝ THÀNH CÔNG -->
<?php if (!empty($_SESSION['thong_bao_dang_ky'])): ?>

    <div class="container mt-3">
        <div class="alert alert-success alert-dismissible fade show" role="alert">

            <i class="bi bi-check-circle-fill me-2"></i>

            <?= htmlspecialchars($_SESSION['thong_bao_dang_ky'], ENT_QUOTES, 'UTF-8') ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Đóng"
            ></button>

        </div>
    </div>

    <?php unset($_SESSION['thong_bao_dang_ky']); ?>

<?php endif; ?>


<main>

    <!-- BANNER 5 ẢNH -->
    <section class="hero-section">
        <div class="container">

            <div
                id="lumiHero"
                class="carousel slide hero-carousel"
                data-bs-ride="carousel"
                data-bs-interval="4500"
            >

                <div class="carousel-indicators">

                    <button type="button" data-bs-target="#lumiHero" data-bs-slide-to="0"
                        class="active" aria-current="true" aria-label="Banner 1"></button>

                    <button type="button" data-bs-target="#lumiHero" data-bs-slide-to="1"
                        aria-label="Banner 2"></button>

                    <button type="button" data-bs-target="#lumiHero" data-bs-slide-to="2"
                        aria-label="Banner 3"></button>

                    <button type="button" data-bs-target="#lumiHero" data-bs-slide-to="3"
                        aria-label="Banner 4"></button>

                    <button type="button" data-bs-target="#lumiHero" data-bs-slide-to="4"
                        aria-label="Banner 5"></button>

                </div>

                <div class="carousel-inner">

                    <div class="carousel-item active">
                        <img
                            src="https://images.unsplash.com/photo-1611930022073-b7a4ba5fcccd?auto=format&fit=crop&w=1800&q=90"
                            alt="Bộ sưu tập chăm sóc da LUMI BEAUTY"
                        >
                    </div>

                    <div class="carousel-item">
                        <img
                            src="https://images.unsplash.com/photo-1596462502278-27bfdc403348?auto=format&fit=crop&w=1800&q=90"
                            alt="Bộ sưu tập trang điểm"
                        >
                    </div>

                    <div class="carousel-item">
                        <img
                            src="https://images.unsplash.com/photo-1601049541289-9b1b7bbbfe19?auto=format&fit=crop&w=1800&q=90"
                            alt="Sản phẩm chăm sóc sắc đẹp"
                        >
                    </div>

                    <div class="carousel-item">
                        <img
                            src="https://images.unsplash.com/photo-1594035910387-fea47794261f?auto=format&fit=crop&w=1800&q=90"
                            alt="Nước hoa và hương thơm"
                        >
                    </div>

                    <div class="carousel-item">
                        <img
                            src="https://images.unsplash.com/photo-1523293182086-7651a899d37f?auto=format&fit=crop&w=1800&q=90"
                            alt="Không gian làm đẹp LUMI BEAUTY"
                        >
                    </div>

                </div>

                <button
                    class="carousel-control-prev"
                    type="button"
                    data-bs-target="#lumiHero"
                    data-bs-slide="prev"
                    aria-label="Ảnh trước"
                >
                    <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                </button>

                <button
                    class="carousel-control-next"
                    type="button"
                    data-bs-target="#lumiHero"
                    data-bs-slide="next"
                    aria-label="Ảnh tiếp theo"
                >
                    <span class="carousel-control-next-icon" aria-hidden="true"></span>
                </button>

            </div>
        </div>
    </section>    <!-- DANH SÁCH SẢN PHẨM -->



<?php
// ============================================
// DANH MỤC CHA
// ============================================

$nhom_san_pham = [];

$sqlDanhMucCha = "
    SELECT id, ten_danh_muc, mo_ta
    FROM danh_muc
    WHERE id IN (8, 9, 10, 11, 12)
      AND danh_muc_cha_id IS NULL
      AND trang_thai = 'hoat_dong'
    ORDER BY FIELD(id, 8, 9, 10, 11, 12)
";

$resultDanhMucCha = $conn->query($sqlDanhMucCha);

if ($resultDanhMucCha) {
    while ($row = $resultDanhMucCha->fetch_assoc()) {
        $nhom_san_pham[] = $row;
    }
}

// ============================================
// ÁNH XẠ DANH MỤC CŨ VÀ MỚI
// ============================================

$mapDanhMucCha = [
    8  => [1, 8],   // Skin Care
    9  => [2, 9],   // Makeup
    10 => [10],     // Body & Hair
    11 => [11],     // Perfume
    12 => [12]      // Tools & Accessories
];

// ============================================
// LẤY DANH MỤC CON CỦA TỪNG NHÓM
// ============================================

function layDanhMucConTrangChu($conn, $idChaList)
{
    if (empty($idChaList)) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($idChaList), '?'));
    $types = str_repeat('i', count($idChaList));

    $sql = "
        SELECT id, ten_danh_muc
        FROM danh_muc
        WHERE danh_muc_cha_id IN ($placeholders)
          AND trang_thai = 'hoat_dong'
        ORDER BY id ASC
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return [];
    }

    $stmt->bind_param($types, ...$idChaList);
    $stmt->execute();

    $result = $stmt->get_result();
    $danhMucCon = $result
        ? $result->fetch_all(MYSQLI_ASSOC)
        : [];

    $stmt->close();

    return $danhMucCon;
}

// ============================================
// LẤY SẢN PHẨM RIÊNG CHO TỪNG DANH MỤC CON
// ============================================

function laySanPhamTheoDanhMucCon($conn, $idDanhMucCon)
{
    $sql = "
        SELECT
            sp.id,
            sp.ten_san_pham,
            sp.danh_muc_id,
            sp.gia,
            sp.gia_goc,
            sp.gia_khuyen_mai,
            sp.so_luong,
            sp.hinh_anh,
            sp.thuong_hieu,
            dm.ten_danh_muc AS ten_danh_muc_con
        FROM san_pham sp
        INNER JOIN danh_muc dm
            ON dm.id = sp.danh_muc_id
        WHERE sp.danh_muc_id = ?
          AND sp.trang_thai = 'dang_ban'
        ORDER BY sp.ngay_tao DESC, sp.id DESC
        LIMIT 4
    ";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        return [];
    }

    $stmt->bind_param('i', $idDanhMucCon);
    $stmt->execute();

    $result = $stmt->get_result();

    $sanPham = $result
        ? $result->fetch_all(MYSQLI_ASSOC)
        : [];

    $stmt->close();

    return $sanPham;
}
?>

<!-- ==========================================
     HIỂN THỊ SẢN PHẨM THEO TỪNG DANH MỤC CON
========================================== -->

<section class="section-wrap">
    <div class="container">

        <?php foreach ($nhom_san_pham as $nhom): ?>

            <?php
                $idCha = (int)$nhom['id'];

                $idChaList = $mapDanhMucCha[$idCha] ?? [$idCha];

                $danhMucConList = layDanhMucConTrangChu(
                    $conn,
                    $idChaList
                );
            ?>

            <div class="product-category-section">

                <!-- TIÊU ĐỀ DANH MỤC CHA -->
                <div class="category-heading">
                    <div>
                        <span class="section-kicker">
                            LUMI BEAUTY COLLECTION
                        </span>

                        <h2>
                            <?= htmlspecialchars(
                                $nhom['ten_danh_muc'],
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </h2>

                        <p>
                            <?= htmlspecialchars(
                                $nhom['mo_ta'] ?? 'Khám phá bộ sưu tập làm đẹp tại LUMI BEAUTY',
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </p>
                    </div>

                    <a
                        href="pages/products.php?danh_muc=<?= $idCha ?>"
                        class="category-view-all"
                    >
                        Xem tất cả
                        <i class="bi bi-arrow-right"></i>
                    </a>
                </div>

                <!-- CÁC DANH MỤC CON -->
                <?php if (!empty($danhMucConList)): ?>

                    <?php foreach ($danhMucConList as $danhMucCon): ?>

                        <?php
                            $idDanhMucCon = (int)$danhMucCon['id'];

                            $dsSanPham = laySanPhamTheoDanhMucCon(
                                $conn,
                                $idDanhMucCon
                            );
                        ?>

                        <div class="subcategory-section">

                            <!-- TÊN DANH MỤC CON -->
                            <div class="subcategory-heading">

                                <h3>
                                    <?= htmlspecialchars(
                                        $danhMucCon['ten_danh_muc'],
                                        ENT_QUOTES,
                                        'UTF-8'
                                    ) ?>
                                </h3>

                                <a
                                    href="pages/products.php?danh_muc=<?= $idCha ?>&danh_muc_con=<?= $idDanhMucCon ?>"
                                >
                                    Xem tất cả
                                    <i class="bi bi-arrow-right"></i>
                                </a>

                            </div>

                            <!-- DANH SÁCH SẢN PHẨM -->
                            <?php if (!empty($dsSanPham)): ?>

                                <div class="row g-3 g-lg-4">

                                    <?php foreach ($dsSanPham as $sp): ?>

                                        <?php
                                            $tenSP = htmlspecialchars(
                                                $sp['ten_san_pham'],
                                                ENT_QUOTES,
                                                'UTF-8'
                                            );

                                            $hinhAnh = trim(
                                                (string)($sp['hinh_anh'] ?? '')
                                            );

                                            $hinhAnh = str_replace(
                                                '\\',
                                                '/',
                                                $hinhAnh
                                            );

                                            if (
                                                $hinhAnh !== '' &&
                                                strpos($hinhAnh, '/') === false
                                            ) {
                                                $hinhAnh = 'products/' . $hinhAnh;
                                            }

                                            $cacDoanDuongDan = array_map(
                                                'rawurlencode',
                                                explode('/', $hinhAnh)
                                            );

                                            $duongDanAnh = 'assets/images/' .
                                                implode('/', $cacDoanDuongDan);
                                        ?>

                                        <div class="col-6 col-md-4 col-lg-3">

                                            <article class="product-card">

                                                <!-- HÌNH ẢNH -->
                                                <a
                                                    href="pages/product-detail.php?id=<?= (int)$sp['id'] ?>"
                                                    class="product-image-wrap"
                                                >

                                                    <span class="product-badge">
                                                        LUMI BEAUTY
                                                    </span>

                                                    <?php if ($hinhAnh !== ''): ?>

                                                        <img
                                                            src="<?= htmlspecialchars(
                                                                $duongDanAnh,
                                                                ENT_QUOTES,
                                                                'UTF-8'
                                                            ) ?>"
                                                            alt="<?= $tenSP ?>"
                                                            loading="lazy"
                                                            onerror="this.onerror=null;this.src='https://placehold.co/600x600/fff0f6/a91e62?text=LUMI+BEAUTY';"
                                                        >

                                                    <?php else: ?>

                                                        <img
                                                            src="https://placehold.co/600x600/fff0f6/a91e62?text=LUMI+BEAUTY"
                                                            alt="Chưa có hình ảnh"
                                                            loading="lazy"
                                                        >

                                                    <?php endif; ?>

                                                </a>

                                                <!-- THÔNG TIN SẢN PHẨM -->
                                                <div class="product-info">

                                                    <div class="product-category-name">
                                                        <?= htmlspecialchars(
                                                            $danhMucCon['ten_danh_muc'],
                                                            ENT_QUOTES,
                                                            'UTF-8'
                                                        ) ?>
                                                    </div>

                                                    <div class="product-name">
                                                        <?= $tenSP ?>
                                                    </div>

                                                    <?php
                                                        $giaHienTai = (float)($sp['gia'] ?? 0);
                                                        $giaGoc = (float)($sp['gia_goc'] ?? 0);
                                                        $giaKhuyenMai = (float)($sp['gia_khuyen_mai'] ?? 0);

                                                        $dangGiamGia = (
                                                            $giaKhuyenMai > 0 &&
                                                            $giaGoc > 0 &&
                                                            $giaKhuyenMai < $giaGoc
                                                        );

                                                        if ($dangGiamGia) {
                                                            $giaHienThi = $giaKhuyenMai;
                                                            $phanTramGiam = (int)round(
                                                                (($giaGoc - $giaKhuyenMai) / $giaGoc) * 100
                                                            );
                                                        } else {
                                                            $giaHienThi = $giaHienTai;
                                                            $phanTramGiam = 0;
                                                        }
                                                    ?>

                                                    <div class="product-price-box">
                                                        <div class="product-price">
                                                            <?= number_format($giaHienThi, 0, ',', '.') ?>₫
                                                        </div>

                                                        <?php if ($dangGiamGia): ?>
                                                            <div>
                                                                <span class="product-old-price">
                                                                    <?= number_format($giaGoc, 0, ',', '.') ?>₫
                                                                </span>
                                                                <span class="product-discount">
                                                                    -<?= $phanTramGiam ?>%
                                                                </span>
                                                            </div>
                                                            <small class="product-promo-note">
                                                                <i class="bi bi-tags-fill"></i>
                                                                Giá ưu đãi
                                                            </small>
                                                        <?php endif; ?>
                                                    </div>

                                                    <div class="product-stock">

                                                        <?php if ((int)$sp['so_luong'] > 0): ?>

                                                            <i class="bi bi-check-circle text-success"></i>
                                                            Còn hàng

                                                        <?php else: ?>

                                                            <i class="bi bi-x-circle text-danger"></i>
                                                            Tạm hết hàng

                                                        <?php endif; ?>

                                                    </div>

                                                    <!-- MUA NGAY -->
                                                    <form
                                                        method="POST"
                                                        action="cart.php"
                                                        class="product-buy-form"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= htmlspecialchars(
                                                                $_SESSION['csrf_cart'],
                                                                ENT_QUOTES,
                                                                'UTF-8'
                                                            ) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="action"
                                                            value="buy_now"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="san_pham_id"
                                                            value="<?= (int)$sp['id'] ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="so_luong"
                                                            value="1"
                                                        >

                                                        <button
                                                            type="submit"
                                                            class="btn-buy-product"
                                                            <?= (int)$sp['so_luong'] <= 0 ? 'disabled' : '' ?>
                                                        >
                                                            <i class="bi bi-bag-check"></i>
                                                            Mua ngay
                                                        </button>

                                                    </form>

                                                    <!-- THÊM GIỎ HÀNG -->
                                                    <form
                                                        method="POST"
                                                        action="cart.php"
                                                        class="product-add-cart-form"
                                                    >

                                                        <input
                                                            type="hidden"
                                                            name="csrf_token"
                                                            value="<?= htmlspecialchars(
                                                                $_SESSION['csrf_cart'],
                                                                ENT_QUOTES,
                                                                'UTF-8'
                                                            ) ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="action"
                                                            value="add"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="san_pham_id"
                                                            value="<?= (int)$sp['id'] ?>"
                                                        >

                                                        <input
                                                            type="hidden"
                                                            name="so_luong"
                                                            value="1"
                                                        >

                                                        <button
                                                            type="submit"
                                                            class="btn-product"
                                                            <?= (int)$sp['so_luong'] <= 0 ? 'disabled' : '' ?>
                                                        >
                                                            <i class="bi bi-cart-plus"></i>
                                                            Thêm giỏ hàng
                                                        </button>

                                                    </form>

                                                </div>

                                            </article>

                                        </div>

                                    <?php endforeach; ?>

                                </div>

                            <?php else: ?>

                                <div class="empty-products">
                                    Danh mục này hiện chưa có sản phẩm.
                                </div>

                            <?php endif; ?>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <div class="empty-products">
                        Chưa có danh mục con trong nhóm này.
                    </div>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    </div>
</section>

<!-- FOOTER -->
<footer class="footer" id="lien-he">

    <div class="container">

        <div class="row g-4">

            <div class="col-lg-4 col-md-6">

                <div class="footer-brand">LUMI BEAUTY</div>

                <p class="mt-3">
                    Không gian mua sắm mỹ phẩm và chăm sóc sắc đẹp.
                    Đồng hành cùng bạn trên hành trình yêu thương bản thân mỗi ngày.
                </p>

            </div>

            <div class="col-lg-4 col-md-6">

                <h6>Hỗ trợ khách hàng</h6>

                <p><a href="pages/products.php">Sản phẩm</a></p>

                <p><a href="pages/promotions.php">Chương trình khuyến mãi</a></p>

                <p><a href="my_orders.php">Theo dõi đơn hàng</a></p>

                <p><a href="cart.php">Giỏ hàng</a></p>

            </div>

            <div class="col-lg-4 col-md-6">

                <h6>Liên hệ với chúng tôi</h6>

                <p>
                    <i class="bi bi-envelope me-2"></i>
                    support@lumibeauty.vn
                </p>

                <p>
                    <i class="bi bi-chat-heart me-2"></i>
                    LUMI BEAUTY — Beauty in every day
                </p>

                <div class="d-flex gap-3 fs-5">

                    <a href="#" aria-label="Facebook">
                        <i class="bi bi-facebook"></i>
                    </a>

                    <a href="#" aria-label="Instagram">
                        <i class="bi bi-instagram"></i>
                    </a>

                    <a href="#" aria-label="TikTok">
                        <i class="bi bi-tiktok"></i>
                    </a>

                </div>

            </div>

        </div>

        <div class="footer-bottom">
            © 2026 LUMI BEAUTY. All rights reserved.
        </div>

    </div>

</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>