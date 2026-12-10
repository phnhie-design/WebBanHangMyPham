
<?php
/**
 * LUMI BEAUTY
 * GIAO DIỆN QUẢN TRỊ DÙNG CHUNG
 */

/* =========================================
   1. HÀM HIỂN THỊ HEADER VÀ SIDEBAR
========================================= */

if (!function_exists('lb_admin_header')) {

    function lb_admin_header($pageTitle = 'Quản trị hệ thống', $activePage = '')
    {
        $hoTen = $_SESSION['ho_ten'] ?? 'Quản trị viên';
        $vaiTro = $_SESSION['vai_tro'] ?? '';

        // Chuyển mã vai trò thành tên hiển thị
        $tenVaiTro = [
            'nhan_vien' => 'Nhân viên',
            'quan_ly' => 'Quản lý',
            'quan_tri' => 'Quản trị viên'
        ];

        $vaiTroHienThi = $tenVaiTro[$vaiTro] ?? 'Tài khoản quản trị';

        // Danh sách menu
        $menus = [
            [
                'label' => 'TỔNG QUAN',
                'items' => [
                    [
                        'key' => 'dashboard',
                        'name' => 'Tổng quan',
                        'icon' => 'bi-grid-1x2',
                        'url' => 'dashboard.php'
                    ]
                ]
            ],

            [
                'label' => 'QUẢN LÝ BÁN HÀNG',
                'items' => [
                    [
                        'key' => 'customers',
                        'name' => 'Khách hàng',
                        'icon' => 'bi-people',
                        'url' => 'customers.php'
                    ],
                    [
                        'key' => 'products',
                        'name' => 'Sản phẩm',
                        'icon' => 'bi-bag-heart',
                        'url' => 'products.php'
                    ],
                    [
                        'key' => 'categories',
                        'name' => 'Danh mục',
                        'icon' => 'bi-grid',
                        'url' => 'categories.php'
                    ],
                    [
                        'key' => 'orders',
                        'name' => 'Đơn hàng',
                        'icon' => 'bi-receipt',
                        'url' => 'orders.php'
                    ],
                    [
                        'key' => 'inventory',
                        'name' => 'Kho hàng',
                        'icon' => 'bi-box-seam',
                        'url' => 'inventory.php'
                    ],
                    [
                        'key' => 'promotions',
                        'name' => 'Khuyến mãi',
                        'icon' => 'bi-tags',
                        'url' => 'promotions.php'
                    ]
                ]
            ],

            [
                'label' => 'QUẢN LÝ HỆ THỐNG',
                'items' => [
                    [
                        'key' => 'accounts',
                        'name' => 'Tài khoản',
                        'icon' => 'bi-person-gear',
                        'url' => 'accounts.php'
                    ],
                    [
                        'key' => 'reports',
                        'name' => 'Báo cáo và thống kê',
                        'icon' => 'bi-bar-chart',
                        'url' => 'reports.php'
                    ]
                ]
            ]
        ];
?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        <?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>
        | LUMI BEAUTY
    </title>

    <!-- Bootstrap 5 -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- Bootstrap Icons -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
        rel="stylesheet"
    >

    <!-- CSS quản trị dùng chung -->
    <link
        rel="stylesheet"
        href="assets/admin.css"
    >

</head>

<body>

<!-- =====================================
     2. SIDEBAR
===================================== -->

<aside class="lb-sidebar" id="lbSidebar">

    <!-- LOGO -->
    <div class="lb-brand">

        <div class="lb-brand-logo">
            <i class="bi bi-flower1"></i>
        </div>

        <div>
            <div class="lb-brand-name">
                LUMI BEAUTY
            </div>

            <div class="lb-brand-sub">
                ADMINISTRATION
            </div>
        </div>

    </div>


    <!-- DANH SÁCH MENU -->
    <nav class="lb-menu">

        <?php foreach ($menus as $group): ?>

            <div class="lb-menu-label">
                <?= htmlspecialchars($group['label'], ENT_QUOTES, 'UTF-8') ?>
            </div>

            <?php foreach ($group['items'] as $item): ?>

                <a
                    href="<?= htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8') ?>"
                    class="<?= $activePage === $item['key'] ? 'active' : '' ?>"
                >

                    <i class="bi <?= htmlspecialchars($item['icon'], ENT_QUOTES, 'UTF-8') ?>"></i>

                    <span>
                        <?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?>
                    </span>

                </a>

            <?php endforeach; ?>

        <?php endforeach; ?>

    </nav>


    <!-- CUỐI SIDEBAR -->
    <div class="lb-sidebar-bottom">

        <a href="logout.php"
           onclick="return confirm('Bạn có chắc chắn muốn đăng xuất?');">

            <i class="bi bi-box-arrow-left"></i>

            Đăng xuất

        </a>

    </div>

</aside>


<!-- =====================================
     3. KHU VỰC NỘI DUNG CHÍNH
===================================== -->

<main class="lb-main">

    <div class="lb-content">

        <!-- HEADER -->
        <header class="lb-topbar">

            <div class="lb-topbar-left">

                <button
                    type="button"
                    class="btn btn-light d-md-none"
                    id="lbMenuButton"
                    aria-label="Mở menu"
                >
                    <i class="bi bi-list fs-4"></i>
                </button>

                <div class="lb-topbar-title">
                    <?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?>
                </div>

            </div>


            <!-- THÔNG TIN TÀI KHOẢN -->
            <div class="lb-topbar-right">

                <div class="lb-user-info">

                    <div class="lb-user-avatar">
                        <i class="bi bi-person-fill"></i>
                    </div>

                    <div>

                        <div class="lb-user-name">
                            <?= htmlspecialchars($hoTen, ENT_QUOTES, 'UTF-8') ?>
                        </div>

                        <div class="lb-user-role">
                            <?= htmlspecialchars($vaiTroHienThi, ENT_QUOTES, 'UTF-8') ?>
                        </div>

                    </div>

                </div>

            </div>

        </header>


        <!-- BẮT ĐẦU NỘI DUNG TRANG -->

<?php
    }
}


/* =========================================
   4. HÀM FOOTER
========================================= */

if (!function_exists('lb_admin_footer')) {

    function lb_admin_footer()
    {
?>

        <!-- FOOTER -->
        <footer class="text-center py-4 mt-4">

            <div class="small" style="color: #9b8490;">

                © <?= date('Y') ?> LUMI BEAUTY.

                All rights reserved.

            </div>

            <div class="small mt-1" style="color: #b49ba6;">

                Hệ thống quản lý cửa hàng mỹ phẩm

            </div>

        </footer>

    </div>

</main>


<!-- =====================================
     5. JAVASCRIPT
===================================== -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

// Mở và đóng sidebar trên điện thoại
const menuButton = document.getElementById('lbMenuButton');

const sidebar = document.getElementById('lbSidebar');

if (menuButton && sidebar) {

    menuButton.addEventListener('click', function () {

        sidebar.classList.toggle('show');

    });

}

// Nhấn bên ngoài sidebar để đóng menu trên điện thoại
document.addEventListener('click', function (event) {

    if (
        window.innerWidth <= 767 &&
        sidebar &&
        menuButton &&
        !sidebar.contains(event.target) &&
        !menuButton.contains(event.target)
    ) {

        sidebar.classList.remove('show');

    }

});

</script>

</body>
</html>

<?php
    }
}
?>
