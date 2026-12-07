<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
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

// Lấy đúng 5 danh mục cha và các danh mục con tương ứng.
$danhMucHeader = [];
$thuongHieuHeader = [];
if (!isset($conn) || !($conn instanceof mysqli)) {
    $dbFile = __DIR__ . '/db.php';
    if (is_file($dbFile)) require_once $dbFile;
}
if (isset($conn) && $conn instanceof mysqli) {
    $sqlCha = "SELECT id, ten_danh_muc FROM danh_muc
               WHERE id IN (1,2,3,4,5) AND trang_thai = 'hoat_dong'
               ORDER BY FIELD(id,1,2,3,4,5)";
    $rsCha = $conn->query($sqlCha);
    if ($rsCha) {
        while ($cha = $rsCha->fetch_assoc()) {
            $cha['danh_muc_con'] = [];
            $stCon = $conn->prepare("SELECT id, ten_danh_muc FROM danh_muc
                                     WHERE danh_muc_cha_id = ? AND trang_thai = 'hoat_dong'
                                     ORDER BY ten_danh_muc ASC");
            if ($stCon) {
                $idCha = (int)$cha['id'];
                $stCon->bind_param('i', $idCha);
                $stCon->execute();
                $rsCon = $stCon->get_result();
                while ($con = $rsCon->fetch_assoc()) $cha['danh_muc_con'][] = $con;
                $stCon->close();
            }
            $danhMucHeader[] = $cha;
        }
    }
    // Lấy danh sách thương hiệu thực tế từ sản phẩm đang kinh doanh.
    $rsThuongHieu = $conn->query("SELECT DISTINCT TRIM(thuong_hieu) AS thuong_hieu
        FROM san_pham
        WHERE trang_thai = 'dang_ban'
          AND thuong_hieu IS NOT NULL AND TRIM(thuong_hieu) <> ''
        ORDER BY thuong_hieu ASC
        LIMIT 30");
    if ($rsThuongHieu) {
        while ($rowTH = $rsThuongHieu->fetch_assoc()) {
            $thuongHieuHeader[] = $rowTH['thuong_hieu'];
        }
    }
}
$tenHienThi = trim((string)(
    $_SESSION['ho_ten']
    ?? $_SESSION['ten_nguoi_dung']
    ?? $_SESSION['ten_dang_nhap']
    ?? 'Tài khoản'
));
if ($tenHienThi === '') $tenHienThi = 'Tài khoản';

if (!function_exists('headerE')) {
    function headerE($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$trangSanPham = in_array($currentPage, [
    'products.php', 'product-detail.php', 'san_pham.php', 'chi_tiet_san_pham.php'
], true);
$trangKhuyenMai = $currentPage === 'promotions.php';
$trangThuongHieu = $currentPage === 'brands.php';
?>

<link rel="stylesheet" href="<?= headerE($baseUrl) ?>/assets/css/header.css?v=20261207-mega-exact-2">

<header id="lumi-site-header" class="lumi-header">
    <div class="lumi-header-top">
        <div class="lumi-header-container lumi-header-top-inner">
            <a href="<?= headerE($baseUrl) ?>/index.php" class="lumi-logo" aria-label="LUMI BEAUTY - Trang chủ">
                <span class="lumi-logo-main">LUMI BEAUTY</span>
                <span class="lumi-logo-sub">YOUR BEAUTY DESTINATION</span>
            </a>

            <form class="lumi-search" action="<?= headerE($baseUrl) ?>/pages/products.php" method="GET" role="search">
                <input type="search" name="q" placeholder="Tìm kiếm mỹ phẩm..." aria-label="Tìm kiếm mỹ phẩm"
                       value="<?= headerE($_GET['q'] ?? '') ?>">
                <button type="submit">Tìm kiếm</button>
            </form>

            <div class="lumi-actions">
                <?php if ($daDangNhap): ?>
                    <div class="lumi-account">
                        <button class="lumi-account-trigger" type="button"
                                aria-expanded="false" aria-haspopup="true">
                            <span class="lumi-avatar"><?= headerE(function_exists('mb_substr') ? mb_substr($tenHienThi, 0, 1, 'UTF-8') : substr($tenHienThi, 0, 1)) ?></span>
                            <span class="lumi-account-name"><?= headerE($tenHienThi) ?></span>
                            <span class="lumi-chevron" aria-hidden="true">⌄</span>
                        </button>
                        <div class="lumi-account-menu">
                            <a href="<?= headerE($baseUrl) ?>/pages/profile.php">Tài khoản của tôi</a>
                            <a href="<?= headerE($baseUrl) ?>/my_orders.php">Đơn hàng của tôi</a>
                            <a href="<?= headerE($baseUrl) ?>/logout.php" class="lumi-logout">Đăng xuất</a>
                        </div>
                    </div>
                <?php else: ?>
                    <a href="<?= headerE($baseUrl) ?>/login.php" class="lumi-login">Đăng nhập</a>
                <?php endif; ?>

                <a href="<?= headerE($baseUrl) ?>/cart.php" class="lumi-cart">
                    <span class="lumi-cart-icon" aria-hidden="true">🛍</span>
                    <span>Giỏ hàng</span>
                    <span class="lumi-cart-count"><?= (int)$tongSoLuongGioHang ?></span>
                </a>
            </div>
        </div>
    </div>

    <div class="lumi-nav-wrap">
        <nav class="lumi-nav lumi-header-container" aria-label="Điều hướng chính">
            <a href="<?= headerE($baseUrl) ?>/index.php" class="<?= $currentPage === 'index.php' ? 'is-active' : '' ?>">Trang chủ</a>
            <div class="lumi-nav-dropdown <?= $trangSanPham ? 'is-active' : '' ?>">
                <a href="<?= headerE($baseUrl) ?>/pages/products.php" class="lumi-nav-dropdown-link <?= $trangSanPham ? 'is-active' : '' ?>">
                    Sản phẩm <span class="lumi-nav-arrow">⌄</span>
                </a>
                <div class="lumi-mega-menu">
                    <div class="lumi-mega-heading">
                        <span>KHÁM PHÁ SẢN PHẨM</span>
                        <a href="<?= headerE($baseUrl) ?>/pages/products.php">Xem tất cả sản phẩm →</a>
                    </div>
                    <?php if (!empty($danhMucHeader)): ?>
                        <div class="lumi-mega-grid">
                            <?php foreach ($danhMucHeader as $dmHeader): ?>
                                <section class="lumi-mega-column">
                                    <a class="lumi-mega-parent" href="<?= headerE($baseUrl) ?>/pages/products.php?danh_muc_cha=<?= (int)$dmHeader['id'] ?>">
                                        <span class="lumi-mega-parent-icon">✦</span>
                                        <span><?= headerE($dmHeader['ten_danh_muc']) ?></span>
                                    </a>
                                    <?php if (!empty($dmHeader['danh_muc_con'])): ?>
                                        <ul class="lumi-mega-children">
                                            <?php foreach ($dmHeader['danh_muc_con'] as $dmCon): ?>
                                                <li><a href="<?= headerE($baseUrl) ?>/pages/products.php?danh_muc=<?= (int)$dmCon['id'] ?>"><?= headerE($dmCon['ten_danh_muc']) ?></a></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php else: ?>
                                        <p class="lumi-mega-no-child">Khám phá các sản phẩm</p>
                                    <?php endif; ?>
                                </section>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="lumi-mega-empty">
                            Chưa có danh mục sản phẩm. Hãy thêm danh mục trong trang quản trị để hiển thị tại đây.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <a href="<?= headerE($baseUrl) ?>/pages/promotions.php" class="<?= $trangKhuyenMai ? 'is-active' : '' ?>">Khuyến mãi</a>
            <div class="lumi-nav-dropdown lumi-brand-dropdown <?= $trangThuongHieu ? 'is-active' : '' ?>">
                <a href="<?= headerE($baseUrl) ?>/pages/brands.php" class="lumi-nav-dropdown-link <?= $trangThuongHieu ? 'is-active' : '' ?>">
                    Thương hiệu <span class="lumi-nav-arrow">⌄</span>
                </a>
                <div class="lumi-brand-menu">
                    <div class="lumi-mega-heading">
                        <span>KHÁM PHÁ THƯƠNG HIỆU</span>
                        <a href="<?= headerE($baseUrl) ?>/pages/brands.php">Xem tất cả thương hiệu →</a>
                    </div>
                    <?php if (!empty($thuongHieuHeader)): ?>
                        <div class="lumi-brand-list">
                            <?php foreach ($thuongHieuHeader as $tenTH): ?>
                                <a class="lumi-brand-item" href="<?= headerE($baseUrl) ?>/pages/brands.php?thuong_hieu=<?= rawurlencode($tenTH) ?>">
                                    <span class="lumi-brand-monogram"><?= headerE(function_exists('mb_substr') ? mb_strtoupper(mb_substr($tenTH, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr($tenTH, 0, 1))) ?></span>
                                    <span><?= headerE($tenTH) ?></span>
                                    <span class="lumi-brand-arrow">›</span>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="lumi-mega-empty">Chưa có thương hiệu trong sản phẩm đang kinh doanh.</div>
                    <?php endif; ?>
                </div>
            </div>
            <a href="<?= headerE($baseUrl) ?>/pages/contact.php" class="<?= $currentPage === 'contact.php' ? 'is-active' : '' ?>">Liên hệ</a>
        </nav>
    </div>
</header>

<script>
(function () {
    const header = document.getElementById('lumi-site-header');
    if (!header) return;

    const account = header.querySelector('.lumi-account');
    const trigger = header.querySelector('.lumi-account-trigger');

    if (account && trigger) {
        trigger.addEventListener('click', function (event) {
            event.stopPropagation();
            const opened = account.classList.toggle('is-open');
            trigger.setAttribute('aria-expanded', opened ? 'true' : 'false');
        });

        document.addEventListener('click', function (event) {
            if (!account.contains(event.target)) {
                account.classList.remove('is-open');
                trigger.setAttribute('aria-expanded', 'false');
            }
        });
    }
})();
</script>
