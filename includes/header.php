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
$nguoiDungId = $daDangNhap ? (int)$_SESSION['nguoi_dung_id'] : 0;

// header.php nằm trong /includes nên db.php ở thư mục cha.
if (!isset($conn) || !($conn instanceof mysqli)) {
    $dbFile = dirname(__DIR__) . '/db.php';
    if (is_file($dbFile)) require_once $dbFile;
}

// Lấy 5 danh mục cha và danh mục con.
$danhMucHeader = [];
if (isset($conn) && $conn instanceof mysqli) {
    $sqlCha = "SELECT id, ten_danh_muc FROM danh_muc
               WHERE id IN (8,9,10,11,12) AND trang_thai = 'hoat_dong'
               ORDER BY FIELD(id,8,9,10,11,12)";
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
}

// Lấy thông báo mới nhất của đúng khách hàng đang đăng nhập.
$thongBaoHeader = [];
$soThongBaoChuaDoc = 0;
if ($daDangNhap && isset($conn) && $conn instanceof mysqli) {
    $stCount = $conn->prepare("SELECT COUNT(*) AS tong FROM thong_bao WHERE nguoi_dung_id = ? AND da_doc = 0");
    if ($stCount) {
        $stCount->bind_param('i', $nguoiDungId);
        $stCount->execute();
        $rowCount = $stCount->get_result()->fetch_assoc();
        $soThongBaoChuaDoc = (int)($rowCount['tong'] ?? 0);
        $stCount->close();
    }

    $stTb = $conn->prepare("SELECT id, tieu_de, noi_dung, loai, lien_ket, da_doc, ngay_tao
                            FROM thong_bao WHERE nguoi_dung_id = ?
                            ORDER BY ngay_tao DESC, id DESC LIMIT 10");
    if ($stTb) {
        $stTb->bind_param('i', $nguoiDungId);
        $stTb->execute();
        $rsTb = $stTb->get_result();
        while ($tb = $rsTb->fetch_assoc()) $thongBaoHeader[] = $tb;
        $stTb->close();
    }
}

$tenHienThi = trim((string)(
    $_SESSION['ho_ten'] ?? $_SESSION['ten_nguoi_dung'] ?? $_SESSION['ten_dang_nhap'] ?? 'Tài khoản'
));
if ($tenHienThi === '') $tenHienThi = 'Tài khoản';

if (!function_exists('headerE')) {
    function headerE($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

$trangSanPham = in_array($currentPage, ['products.php', 'product-detail.php', 'san_pham.php', 'chi_tiet_san_pham.php'], true);
$trangKhuyenMai = $currentPage === 'promotions.php';
$csrfThongBao = $_SESSION['csrf_thong_bao'] ?? bin2hex(random_bytes(32));
$_SESSION['csrf_thong_bao'] = $csrfThongBao;
?>

<link rel="stylesheet" href="<?= headerE($baseUrl) ?>/assets/css/header.css?v=20261210-notification">
<style>
.lumi-notification{position:relative;display:inline-flex;align-items:center;margin-right:10px}
.lumi-notification-trigger{position:relative;border:0;background:transparent;color:inherit;cursor:pointer;font-size:22px;padding:8px 10px;border-radius:12px}
.lumi-notification-trigger:hover{background:#fff0f5}
.lumi-notification-badge{position:absolute;top:0;right:0;min-width:18px;height:18px;padding:0 4px;border-radius:20px;background:#e53965;color:#fff;font:700 11px/18px Arial;text-align:center}
.lumi-notification-menu{display:none;position:absolute;right:0;top:calc(100% + 10px);width:min(360px, calc(100vw - 30px));max-height:420px;overflow:auto;background:#fff;border:1px solid #f1dce4;border-radius:15px;box-shadow:0 12px 35px rgba(60,20,35,.16);z-index:10000;color:#34232b}
.lumi-notification.is-open .lumi-notification-menu{display:block}
.lumi-notification-heading{padding:14px 16px;border-bottom:1px solid #f4e8ed;font-weight:700;display:flex;justify-content:space-between;align-items:center}
.lumi-notification-item{display:block;padding:12px 16px;text-decoration:none;color:#34232b;border-bottom:1px solid #f7edf1}
.lumi-notification-item:hover{background:#fff7fa}
.lumi-notification-item.is-unread{background:#fff0f5}
.lumi-notification-title{font-weight:700;font-size:13px;margin-bottom:4px}
.lumi-notification-content{font-size:12px;line-height:1.5;color:#6f5c65;overflow-wrap:anywhere}
.lumi-notification-time{font-size:11px;color:#9b8790;margin-top:5px}
.lumi-notification-empty{padding:22px 16px;text-align:center;color:#887780;font-size:13px}
@media(max-width:600px){.lumi-notification{margin-right:2px}.lumi-notification-menu{right:-110px}}
</style>

<header id="lumi-site-header" class="lumi-header">
    <div class="lumi-header-top">
        <div class="lumi-header-container lumi-header-top-inner">
            <a href="<?= headerE($baseUrl) ?>/index.php" class="lumi-logo" aria-label="LUMI BEAUTY - Trang chủ">
                <span class="lumi-logo-main">LUMI BEAUTY</span>
                <span class="lumi-logo-sub">YOUR BEAUTY DESTINATION</span>
            </a>

            <form class="lumi-search" action="<?= headerE($baseUrl) ?>/pages/products.php" method="GET" role="search">
                <input type="search" name="q" placeholder="Tìm kiếm mỹ phẩm..." aria-label="Tìm kiếm mỹ phẩm" value="<?= headerE($_GET['q'] ?? '') ?>">
                <button type="submit">Tìm kiếm</button>
            </form>

            <div class="lumi-actions">
                <?php if ($daDangNhap): ?>
                    <div class="lumi-notification" id="lumi-notification">
                        <button class="lumi-notification-trigger" type="button" aria-label="Thông báo" aria-expanded="false">
                            <span aria-hidden="true">🔔</span>
                            <span class="lumi-notification-badge" id="lumi-notification-count" <?= $soThongBaoChuaDoc > 0 ? '' : 'hidden' ?>><?= $soThongBaoChuaDoc > 99 ? '99+' : $soThongBaoChuaDoc ?></span>
                        </button>
                        <div class="lumi-notification-menu" role="menu">
                            <div class="lumi-notification-heading"><span>Thông báo</span><span id="lumi-notification-subcount"><?= $soThongBaoChuaDoc ?> chưa đọc</span></div>
                            <div id="lumi-notification-list">
                                <?php if (!$thongBaoHeader): ?>
                                    <div class="lumi-notification-empty">Bạn chưa có thông báo nào.</div>
                                <?php else: ?>
                                    <?php foreach ($thongBaoHeader as $tb): ?>
                                        <?php $linkTb = trim((string)($tb['lien_ket'] ?? '')); if ($linkTb === '') $linkTb = $baseUrl . '/my_orders.php'; elseif (!preg_match('~^(https?://|/)~i', $linkTb)) $linkTb = $baseUrl . '/' . ltrim($linkTb, '/'); ?>
                                        <a class="lumi-notification-item <?= (int)$tb['da_doc'] === 0 ? 'is-unread' : '' ?>" href="<?= headerE($linkTb) ?>" data-notification-id="<?= (int)$tb['id'] ?>">
                                            <div class="lumi-notification-title"><?= headerE($tb['tieu_de']) ?></div>
                                            <div class="lumi-notification-content"><?= headerE($tb['noi_dung']) ?></div>
                                            <div class="lumi-notification-time"><?= headerE($tb['ngay_tao']) ?></div>
                                        </a>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="lumi-account">
                        <button class="lumi-account-trigger" type="button" aria-expanded="false" aria-haspopup="true">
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
                <a href="<?= headerE($baseUrl) ?>/pages/products.php" class="lumi-nav-dropdown-link <?= $trangSanPham ? 'is-active' : '' ?>">Sản phẩm <span class="lumi-nav-arrow"></span></a>
                <div class="lumi-mega-menu">
                    <div class="lumi-mega-heading"><span>KHÁM PHÁ SẢN PHẨM</span><a href="<?= headerE($baseUrl) ?>/pages/products.php">Xem tất cả sản phẩm →</a></div>
                    <?php if (!empty($danhMucHeader)): ?>
                        <div class="lumi-mega-grid">
                            <?php foreach ($danhMucHeader as $dmHeader): ?>
                                <section class="lumi-mega-column">
                                    <a class="lumi-mega-parent" href="<?= headerE($baseUrl) ?>/pages/products.php?danh_muc=<?= (int)$dmHeader['id'] ?>"><span class="lumi-mega-parent-icon">✦</span><span><?= headerE($dmHeader['ten_danh_muc']) ?></span></a>
                                    <?php if (!empty($dmHeader['danh_muc_con'])): ?>
                                        <ul class="lumi-mega-children">
                                            <?php foreach ($dmHeader['danh_muc_con'] as $dmCon): ?>
                                                <li><a href="<?= headerE($baseUrl) ?>/pages/products.php?danh_muc=<?= (int)$dmHeader['id'] ?>&amp;danh_muc_con=<?= (int)$dmCon['id'] ?>"><?= headerE($dmCon['ten_danh_muc']) ?></a></li>
                                            <?php endforeach; ?>
                                        </ul>
                                    <?php else: ?><p class="lumi-mega-no-child">Khám phá các sản phẩm</p><?php endif; ?>
                                </section>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?><div class="lumi-mega-empty">Chưa có danh mục sản phẩm. Hãy thêm danh mục trong trang quản trị để hiển thị tại đây.</div><?php endif; ?>
                </div>
            </div>
            <a href="<?= headerE($baseUrl) ?>/pages/promotions.php" class="<?= $trangKhuyenMai ? 'is-active' : '' ?>">Khuyến mãi</a>
            <a href="<?= headerE($baseUrl) ?>/pages/contact.php" class="<?= $currentPage === 'contact.php' ? 'is-active' : '' ?>">Liên hệ</a>
        </nav>
    </div>
</header>

<script>
(function () {
    const header = document.getElementById('lumi-site-header');
    if (!header) return;

    const account = header.querySelector('.lumi-account');
    const accountTrigger = header.querySelector('.lumi-account-trigger');
    if (account && accountTrigger) {
        accountTrigger.addEventListener('click', function (event) {
            event.stopPropagation();
            const opened = account.classList.toggle('is-open');
            accountTrigger.setAttribute('aria-expanded', opened ? 'true' : 'false');
        });
    }

    const notification = document.getElementById('lumi-notification');
    if (notification) {
        const trigger = notification.querySelector('.lumi-notification-trigger');
        const list = document.getElementById('lumi-notification-list');
        const count = document.getElementById('lumi-notification-count');
        const subcount = document.getElementById('lumi-notification-subcount');
        const apiUrl = '<?= headerE($baseUrl) ?>/includes/notifications_api.php';
        const csrf = <?= json_encode($csrfThongBao) ?>;

        trigger.addEventListener('click', function (event) {
            event.stopPropagation();
            const opened = notification.classList.toggle('is-open');
            trigger.setAttribute('aria-expanded', opened ? 'true' : 'false');
        });

        function escapeHtml(value) {
            return String(value ?? '').replace(/[&<>"']/g, function (char) {
                return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[char];
            });
        }
        function renderNotifications(data) {
            const unread = Number(data.unread || 0);
            count.textContent = unread > 99 ? '99+' : String(unread);
            count.hidden = unread < 1;
            subcount.textContent = unread + ' chưa đọc';
            if (!Array.isArray(data.items) || data.items.length === 0) {
                list.innerHTML = '<div class="lumi-notification-empty">Bạn chưa có thông báo nào.</div>';
                return;
            }
            list.innerHTML = data.items.map(function (item) {
                let href = item.lien_ket || '<?= headerE($baseUrl) ?>/my_orders.php';
                if (!/^(https?:\/\/|\/)/i.test(href)) href = '<?= headerE($baseUrl) ?>/' + href.replace(/^\/+/, '');
                return '<a class="lumi-notification-item ' + (Number(item.da_doc) === 0 ? 'is-unread' : '') + '" href="' + escapeHtml(href) + '" data-notification-id="' + Number(item.id) + '">' +
                    '<div class="lumi-notification-title">' + escapeHtml(item.tieu_de) + '</div>' +
                    '<div class="lumi-notification-content">' + escapeHtml(item.noi_dung) + '</div>' +
                    '<div class="lumi-notification-time">' + escapeHtml(item.ngay_tao) + '</div></a>';
            }).join('');
        }
        async function refreshNotifications() {
            try {
                const response = await fetch(apiUrl + '?action=list', {credentials: 'same-origin', cache: 'no-store'});
                if (!response.ok) return;
                const data = await response.json();
                if (data.success) renderNotifications(data);
            } catch (error) { /* Giữ nguyên giao diện nếu mạng tạm thời lỗi. */ }
        }
        list.addEventListener('click', async function (event) {
            const link = event.target.closest('a[data-notification-id]');
            if (!link) return;
            const id = Number(link.dataset.notificationId);
            if (id > 0) {
                event.preventDefault();
                try {
                    await fetch(apiUrl, {
                        method: 'POST', credentials: 'same-origin',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: new URLSearchParams({action: 'read', id: String(id), csrf: csrf})
                    });
                } finally {
                    window.location.href = link.href;
                }
            }
        });
        refreshNotifications();
        window.setInterval(refreshNotifications, 10000);
    }

    document.addEventListener('click', function (event) {
        if (account && !account.contains(event.target)) {
            account.classList.remove('is-open');
            if (accountTrigger) accountTrigger.setAttribute('aria-expanded', 'false');
        }
        if (notification && !notification.contains(event.target)) {
            notification.classList.remove('is-open');
            const trigger = notification.querySelector('.lumi-notification-trigger');
            if (trigger) trigger.setAttribute('aria-expanded', 'false');
        }
    });
})();
</script>
