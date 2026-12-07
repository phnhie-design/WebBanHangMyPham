<?php
require_once __DIR__ . '/auth.php';
require_roles(['nhan_vien', 'quan_ly', 'quan_tri']);

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* Xác định quyền trước khi truy vấn dữ liệu Dashboard */
$vai_tro_hien_tai = $_SESSION['vai_tro'] ?? '';
$la_qtv = ($vai_tro_hien_tai === 'quan_tri');
$la_quan_ly = in_array($vai_tro_hien_tai, ['quan_ly', 'quan_tri'], true);
$co_quyen_doanh_thu = function_exists('has_permission') ? has_permission('reports', 'view') : $la_quan_ly;
$co_quyen_nhan_su = function_exists('has_permission') ? has_permission('accounts', 'view') : $la_qtv;

/* =========================
   DỮ LIỆU TỔNG QUAN
========================= */
$khach_hang = 0;
$result = $conn->query("SELECT COUNT(*) AS total FROM nguoi_dung WHERE vai_tro = 'khach_hang' AND trang_thai = 'hoat_dong'");
if ($result) $khach_hang = (int)$result->fetch_assoc()['total'];

$nhan_vien = 0;
if ($co_quyen_nhan_su) {
    $result = $conn->query("SELECT COUNT(*) AS total FROM nguoi_dung WHERE vai_tro IN ('nhan_vien', 'quan_ly') AND trang_thai = 'hoat_dong'");
    if ($result) $nhan_vien = (int)$result->fetch_assoc()['total'];
}

$tong_san_pham = 0;
$result = $conn->query("SELECT COUNT(*) AS total FROM san_pham");
if ($result) $tong_san_pham = (int)$result->fetch_assoc()['total'];

$tong_don_hang = 0;
$result = $conn->query("SELECT COUNT(*) AS total FROM don_hang");
if ($result) $tong_don_hang = (int)$result->fetch_assoc()['total'];

$doanh_thu = 0;
if ($co_quyen_doanh_thu) {
    $result = $conn->query("SELECT COALESCE(SUM(tong_tien), 0) AS total FROM don_hang WHERE trang_thai = 'hoan_thanh'");
    if ($result) $doanh_thu = (float)$result->fetch_assoc()['total'];
}

$don_cho = 0;
$result = $conn->query("SELECT COUNT(*) AS total FROM don_hang WHERE trang_thai = 'cho_xac_nhan'");
if ($result) $don_cho = (int)$result->fetch_assoc()['total'];

$san_pham_het = 0;
$result = $conn->query("SELECT COUNT(*) AS total FROM san_pham WHERE so_luong <= 5");
if ($result) $san_pham_het = (int)$result->fetch_assoc()['total'];

$don_hang_moi = $conn->query("SELECT d.id, d.ngay_dat, d.tong_tien, d.trang_thai, n.ho_ten FROM don_hang d LEFT JOIN nguoi_dung n ON d.nguoi_dung_id = n.id ORDER BY d.ngay_dat DESC LIMIT 8");
$hang_sap_het = $conn->query("SELECT id, ten_san_pham, so_luong FROM san_pham WHERE so_luong <= 5 ORDER BY so_luong ASC LIMIT 8");

$nam = date('Y');
$doanh_thu_thang = array_fill(1, 12, 0);
if ($co_quyen_doanh_thu) {
    $stmt = $conn->prepare("SELECT MONTH(ngay_dat) AS thang, SUM(tong_tien) AS doanh_thu FROM don_hang WHERE trang_thai = 'hoan_thanh' AND YEAR(ngay_dat) = ? GROUP BY MONTH(ngay_dat)");
    if ($stmt) {
        $stmt->bind_param('i', $nam);
        $stmt->execute();
        $result_thang = $stmt->get_result();
        while ($row = $result_thang->fetch_assoc()) {
            $doanh_thu_thang[(int)$row['thang']] = (float)$row['doanh_thu'];
        }
        $stmt->close();
    }
}
$labels = [];
$data = [];
for ($i = 1; $i <= 12; $i++) {
    $labels[] = 'Tháng ' . $i;
    $data[] = $doanh_thu_thang[$i];
}
$labels_json = json_encode($labels, JSON_UNESCAPED_UNICODE);
$data_json = json_encode($data);

function trangThaiDon($status) {
    switch ($status) {
        case 'cho_xac_nhan': return 'Chờ xác nhận';
        case 'da_xac_nhan': return 'Đã xác nhận';
        case 'dang_giao': return 'Đang giao';
        case 'hoan_thanh': return 'Hoàn thành';
        case 'da_huy': return 'Đã hủy';
        default: return $status;
    }
}

?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Dashboard - LUMI BEAUTY</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<style>

:root {
    --lumi:#8e244d; --lumi-dark:#70203f; --lumi-mid:#b83b68;
    --lumi-soft:#f8e8ef; --page:#fff7fa; --ink:#33252c;
    --muted:#887982; --line:#f0e3e9; --shadow:0 8px 26px rgba(112,32,63,.07);
}
*{box-sizing:border-box}
body{margin:0;background:var(--page);font-family:Arial,sans-serif;color:var(--ink);font-size:14px}
.admin-shell{min-height:100vh}
.sidebar{
    width:258px;position:fixed;inset:0 auto 0 0;
    background:linear-gradient(180deg,#792141 0%,#651a38 100%);
    padding:25px 17px;color:#fff;z-index:1000;overflow-y:auto;
    box-shadow:5px 0 22px rgba(71,15,37,.10)
}
.brand{padding:5px 10px 25px;text-align:center;border-bottom:1px solid rgba(255,255,255,.16);margin-bottom:22px}
.brand-name{font-family:Georgia,serif;font-size:25px;font-weight:700;letter-spacing:2px}
.brand-sub{display:block;font-size:10px;letter-spacing:3px;color:#f0cbd9;margin-top:5px}
.nav-caption{font-size:10px;text-transform:uppercase;letter-spacing:1.8px;color:#e7b9ca;padding:10px 12px 8px;font-weight:700}
.side-link{display:flex;align-items:center;gap:12px;padding:11px 13px;border-radius:10px;color:#f9edf2;text-decoration:none;font-size:13px;margin:4px 0;transition:.2s}
.side-link i{font-size:17px;width:20px;text-align:center}
.side-link:hover,.side-link.active{background:rgba(255,255,255,.16);color:#fff}
.side-link.active{box-shadow:inset 3px 0 #f2c5d6}
.side-bottom{border-top:1px solid rgba(255,255,255,.16);margin-top:22px;padding-top:15px}
.main-area{margin-left:258px;min-height:100vh;padding:30px 34px 40px;min-width:0}
.topbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:28px}
.eyebrow{font-size:11px;color:var(--lumi-mid);font-weight:700;letter-spacing:2px;text-transform:uppercase}
.page-title{font-family:Georgia,serif;font-size:30px;color:var(--lumi-dark);font-weight:700;margin:5px 0 4px}
.page-subtitle{font-size:13px;color:var(--muted);margin:0}
.date-chip{padding:9px 14px;border:1px solid var(--line);border-radius:30px;background:#fff;color:var(--lumi);font:13px Arial,sans-serif;white-space:nowrap}
.dashboard-stat-card,.dashboard-panel,.dashboard-quick-card{border:1px solid rgba(240,227,233,.8);border-radius:16px;background:#fff;box-shadow:var(--shadow)}
.dashboard-stat-card{height:100%;padding:20px;overflow:hidden;transition:transform .2s ease,box-shadow .2s ease}
.dashboard-stat-card:hover,.dashboard-panel:hover{box-shadow:0 12px 28px rgba(112,32,63,.10)}
.dashboard-stat-top{display:flex;justify-content:space-between;align-items:center;gap:10px;margin-bottom:14px}
.dashboard-stat-label{color:var(--muted);font:600 12px Arial,sans-serif}
.dashboard-stat-icon,.dashboard-quick-icon{display:grid;place-items:center;width:42px;height:42px;flex-shrink:0;border-radius:13px;background:var(--lumi-soft);color:var(--lumi);font-size:19px}
.dashboard-stat-value{color:var(--lumi-dark);font:700 27px/1.2 Arial,sans-serif;margin:0 0 7px}
.dashboard-stat-note{color:#9a8a92;font:11px Arial,sans-serif}
.dashboard-quick-card{height:100%;padding:18px;display:flex;justify-content:space-between;align-items:center;gap:12px}
.dashboard-quick-title{color:var(--muted);font:600 13px Arial,sans-serif;margin-bottom:7px}
.dashboard-quick-number{color:var(--lumi-dark);font:700 25px Arial,sans-serif;margin-bottom:7px}
.dashboard-quick-link,.dashboard-panel-link{color:var(--lumi);text-decoration:none;font:700 12px Arial,sans-serif}
.dashboard-quick-link:hover,.dashboard-panel-link:hover{color:var(--lumi-mid)}
.dashboard-panel{padding:21px;margin-bottom:18px}
.dashboard-panel-head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:17px}
.dashboard-panel-title{color:var(--lumi-dark);font:700 19px Georgia,serif;margin:0}
.dashboard-panel-hint{color:var(--muted);font:11px Arial,sans-serif;margin-top:5px}
.dashboard-chart-wrap{height:300px;position:relative}
.dashboard-table{margin:0;color:var(--ink);font:12px Arial,sans-serif}
.dashboard-table thead th{padding:12px;background:#fbf0f4;color:#7a2949;border:0;font:700 11px Arial,sans-serif;white-space:nowrap}
.dashboard-table tbody td{padding:12px;border-color:#f4eaf0;color:#55464d;vertical-align:middle}
.dashboard-table tbody tr:last-child td{border-bottom:0}
.order-code{color:var(--lumi);font-weight:700}
.customer-name{color:#45343c;font-weight:600}
.sub-text{color:var(--muted);font-size:11px;margin-top:3px}
.money{color:var(--lumi-dark);font-weight:700;white-space:nowrap}
.status{display:inline-block;padding:5px 9px;border-radius:30px;font-size:11px;font-weight:700;white-space:nowrap}
.status-success{background:#e8f6ee;color:#25834f}.status-danger{background:#fdebed;color:#bd3546}
.status-info{background:#e8f3fb;color:#3476a8}.status-warning{background:#fff4dc;color:#9a6b12}
.status-default{background:#f1edf0;color:#776a72}
.stock-low{color:#a36b11;font-weight:700}.stock-out{color:#bd3546;font-weight:700}
.empty-state{text-align:center;color:var(--muted);padding:24px!important}
.mobile-menu{display:none;border:1px solid var(--line);background:#fff;color:var(--lumi);border-radius:10px;padding:8px 11px}
.sidebar-backdrop{display:none}
@media(max-width:991.98px){
 .sidebar{transform:translateX(-100%);transition:transform .25s}
 .sidebar.show{transform:translateX(0)}
 .main-area{margin-left:0;padding:24px}
 .mobile-menu{display:inline-flex}
 .sidebar-backdrop.show{display:block;position:fixed;inset:0;background:rgba(35,15,25,.38);z-index:999}
}
@media(max-width:575.98px){
 .main-area{padding:18px 14px 28px}
 .topbar{align-items:flex-start}
 .page-title{font-size:25px}
 .dashboard-stat-card{padding:16px}
 .dashboard-stat-value{font-size:23px}
 .dashboard-panel{padding:15px}
 .dashboard-panel-head{align-items:flex-start;flex-wrap:wrap}
 .dashboard-chart-wrap{height:250px}
 .dashboard-stat-value{font-size:23px}
}
/* Thành phần riêng của Dashboard, dùng chung hệ màu và font với reports.php */
.dashboard-stat-grid { margin-bottom: 24px; }
.dashboard-stat-card, .dashboard-panel, .dashboard-quick-card {
    border: 1px solid var(--lb-border);
    border-radius: 15px;
    background: #fff;
    box-shadow: var(--lb-shadow);
}
.dashboard-stat-card {
    height: 100%; padding: 21px; overflow: hidden;
    transition: transform .2s ease, box-shadow .2s ease;
}
.dashboard-stat-card:hover, .dashboard-panel:hover {
    box-shadow: 0 12px 28px rgba(92,35,58,.10);
}
.dashboard-stat-top { display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:14px; }
.dashboard-stat-label { color:var(--lb-muted); font:600 13px Arial,Helvetica,sans-serif; }
.dashboard-stat-icon, .dashboard-quick-icon {
    display:grid; place-items:center; width:42px; height:42px; flex-shrink:0;
    border-radius:13px; background:var(--lb-pink); color:var(--lb-wine); font-size:19px;
}
.dashboard-stat-value { color:var(--lb-wine); font:700 28px/1.2 Arial,Helvetica,sans-serif; margin:0 0 7px; }
.dashboard-stat-note { color:var(--lb-muted); font:12px Arial,Helvetica,sans-serif; }
.dashboard-quick-card {
    height:100%; padding:18px; display:flex; justify-content:space-between; align-items:center; gap:12px;
}
.dashboard-quick-title { color:var(--lb-muted); font:600 13px Arial,Helvetica,sans-serif; margin-bottom:7px; }
.dashboard-quick-number { color:var(--lb-wine); font:700 25px Arial,Helvetica,sans-serif; margin-bottom:7px; }
.dashboard-quick-link, .dashboard-panel-link {
    color:var(--lb-wine); text-decoration:none; font:700 12px Arial,Helvetica,sans-serif;
}
.dashboard-quick-link:hover, .dashboard-panel-link:hover { color:var(--lb-rose); }
.dashboard-panel { padding:22px; margin-bottom:24px; }
.dashboard-panel-head { display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:17px; }
.dashboard-panel-title { color:var(--lb-wine); font:700 19px Georgia,'Times New Roman',serif; margin:0; }
.dashboard-panel-hint { color:var(--lb-muted); font:13px Arial,Helvetica,sans-serif; margin-top:5px; }
.dashboard-chart-wrap { height:300px; position:relative; }
.dashboard-table { margin:0; color:var(--lb-text); font:13px Arial,Helvetica,sans-serif; }
.dashboard-table thead th {
    padding:14px 12px; background:#fbf1f5; color:var(--lb-wine);
    border-bottom:1px solid var(--lb-border); font:700 12px Arial,Helvetica,sans-serif; white-space:nowrap;
}
.dashboard-table tbody td { padding:14px 12px; border-color:#f4e8ed; vertical-align:middle; }
.dashboard-table tbody tr:last-child td { border-bottom:0; }
.order-code { color:var(--lb-wine); font-weight:700; }
.customer-name { color:#45343c; font-weight:600; }
.sub-text { color:var(--lb-muted); font-size:11px; margin-top:3px; }
.money { color:var(--lb-wine-dark); font-weight:700; white-space:nowrap; }
.status { display:inline-block; padding:5px 9px; border-radius:30px; font-size:11px; font-weight:700; white-space:nowrap; }
.status-success { background:#e8f6ee; color:#25834f; }
.status-danger { background:#fdebed; color:#bd3546; }
.status-info { background:#e8f3fb; color:#3476a8; }
.status-warning { background:#fff4dc; color:#9a6b12; }
.status-default { background:#f1edf0; color:#776a72; }
.stock-low { color:#a36b11; font-weight:700; }
.stock-out { color:#bd3546; font-weight:700; }
.empty-state { text-align:center; color:var(--lb-muted); padding:24px!important; }
.dashboard-date { padding:9px 14px; border:1px solid var(--lb-border); border-radius:30px; background:#fff; color:var(--lb-wine); font:13px Arial,Helvetica,sans-serif; white-space:nowrap; }
@media(max-width:767.98px) {
    .dashboard-panel { padding:16px; }
    .dashboard-panel-head { align-items:flex-start; flex-wrap:wrap; }
    .dashboard-chart-wrap { height:250px; }
    .dashboard-stat-value { font-size:23px; }
}


</style>
</head>
<body>
<div class="admin-shell">
    <aside class="sidebar" id="adminSidebar">
        <div class="brand">
            <div class="brand-name">LUMI BEAUTY</div>
            <span class="brand-sub">ADMINISTRATION</span>
        </div>
        <div class="nav-caption">Tổng quan</div>
        <a class="side-link active" href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i>Dashboard</a>
        <div class="nav-caption mt-3">Quản lý hệ thống</div>
        <?php if (has_permission('accounts', 'view')): ?><a class="side-link" href="accounts.php"><i class="bi bi-person-gear"></i>Quản lý nhân sự</a><?php endif; ?>
        <?php if (has_permission('customers', 'view')): ?><a class="side-link" href="customers.php"><i class="bi bi-people"></i>Quản lý khách hàng</a><?php endif; ?>
        <?php if (has_permission('products', 'view')): ?><a class="side-link" href="products.php"><i class="bi bi-bag-heart"></i>Quản lý sản phẩm</a><?php endif; ?>
        <?php if (has_permission('categories', 'view')): ?><a class="side-link" href="categories.php"><i class="bi bi-tags"></i>Quản lý danh mục</a><?php endif; ?>
        <?php if (has_permission('orders', 'view')): ?><a class="side-link" href="orders.php"><i class="bi bi-receipt"></i>Quản lý đơn hàng</a><?php endif; ?>
        <?php if (has_permission('inventory', 'view')): ?><a class="side-link" href="inventory.php"><i class="bi bi-box-seam"></i>Quản lý kho hàng</a><?php endif; ?>
        <?php if (has_permission('promotions', 'view')): ?><a class="side-link" href="promotions.php"><i class="bi bi-ticket-perforated"></i>Quản lý khuyến mãi</a><?php endif; ?>
        <?php if (has_permission('reports', 'view')): ?><a class="side-link" href="reports.php"><i class="bi bi-bar-chart-line"></i>Báo cáo thống kê</a><?php endif; ?>
        <div class="side-bottom">
            <a class="side-link" href="../index.php" target="_blank"><i class="bi bi-globe2"></i>Xem website</a>
            <a class="side-link" href="logout.php"><i class="bi bi-box-arrow-right"></i>Đăng xuất</a>
        </div>
    </aside>
    <div class="sidebar-backdrop" id="sidebarBackdrop"></div>
    <main class="main-area">
        <header class="topbar">
            <div class="d-flex align-items-start gap-3">
                <button class="mobile-menu" id="menuToggle" aria-label="Mở menu"><i class="bi bi-list fs-5"></i></button>
                <div>
                    <div class="eyebrow">Lumi Beauty · Admin panel</div>
                    <h1 class="page-title">Tổng quan hệ thống</h1>
                    <p class="page-subtitle">Theo dõi hoạt động kinh doanh và vận hành cửa hàng</p>
                </div>
            </div>
            <div class="date-chip"><i class="bi bi-calendar3 me-2"></i><?= h(date('d/m/Y')) ?></div>
        </header>

    <section class="mb-4">
        <div class="d-flex justify-content-between align-items-end mb-3"><div><h2 class="dashboard-panel-title">Chỉ số hoạt động</h2><div class="dashboard-panel-hint">Tổng hợp dữ liệu hiện có trong hệ thống</div></div></div>
        <div class="row g-3">
            <div class="col-6 col-xl-3"><div class="dashboard-stat-card"><div class="dashboard-stat-top"><span class="dashboard-stat-label">Khách hàng hoạt động</span><span class="dashboard-stat-icon"><i class="bi bi-people"></i></span></div><div class="dashboard-stat-value"><?= number_format($khach_hang) ?></div><div class="dashboard-stat-note">Tài khoản khách hàng đang hoạt động</div></div></div>
            <div class="col-6 col-xl-3"><div class="dashboard-stat-card"><div class="dashboard-stat-top"><span class="dashboard-stat-label">Sản phẩm</span><span class="dashboard-stat-icon"><i class="bi bi-bag-heart"></i></span></div><div class="dashboard-stat-value"><?= number_format($tong_san_pham) ?></div><div class="dashboard-stat-note">Tổng sản phẩm trong hệ thống</div></div></div>
            <div class="col-6 col-xl-3"><div class="dashboard-stat-card"><div class="dashboard-stat-top"><span class="dashboard-stat-label">Đơn hàng</span><span class="dashboard-stat-icon"><i class="bi bi-receipt"></i></span></div><div class="dashboard-stat-value"><?= number_format($tong_don_hang) ?></div><div class="dashboard-stat-note">Tổng đơn hàng đã ghi nhận</div></div></div>
            <?php if ($co_quyen_doanh_thu): ?><div class="col-6 col-xl-3"><div class="dashboard-stat-card"><div class="dashboard-stat-top"><span class="dashboard-stat-label">Doanh thu tích lũy</span><span class="dashboard-stat-icon"><i class="bi bi-cash-coin"></i></span></div><div class="dashboard-stat-value" style="font-size:clamp(18px,2vw,25px)"><?= number_format($doanh_thu) ?></div><div class="dashboard-stat-note">VNĐ · Chỉ tính đơn hoàn thành</div></div></div><?php endif; ?>
        </div>
    </section>

    <section class="mb-4"><div class="row g-3">
        <div class="col-md-4"><div class="dashboard-quick-card"><div><div class="dashboard-quick-title">Đơn hàng chờ xác nhận</div><div class="dashboard-quick-number"><?= number_format($don_cho) ?></div><a class="dashboard-quick-link" href="orders.php">Xem đơn hàng <i class="bi bi-arrow-right"></i></a></div><span class="dashboard-quick-icon"><i class="bi bi-clock-history"></i></span></div></div>
        <div class="col-md-4"><div class="dashboard-quick-card"><div><div class="dashboard-quick-title">Sản phẩm tồn kho thấp (≤ 5)</div><div class="dashboard-quick-number"><?= number_format($san_pham_het) ?></div><a class="dashboard-quick-link" href="inventory.php">Kiểm tra kho <i class="bi bi-arrow-right"></i></a></div><span class="dashboard-quick-icon"><i class="bi bi-box-seam"></i></span></div></div>
        <?php if ($co_quyen_nhan_su): ?><div class="col-md-4"><div class="dashboard-quick-card"><div><div class="dashboard-quick-title">Nhân sự hoạt động</div><div class="dashboard-quick-number"><?= number_format($nhan_vien) ?></div><?php if ($la_qtv): ?><a class="dashboard-quick-link" href="accounts.php">Quản lý nhân sự <i class="bi bi-arrow-right"></i></a><?php else: ?><span class="sub-text">Nhân viên và quản lý</span><?php endif; ?></div><span class="dashboard-quick-icon"><i class="bi bi-person-badge"></i></span></div></div><?php endif; ?>
    </div></section>

    <?php if ($co_quyen_doanh_thu): ?><section class="dashboard-panel mb-4"><div class="dashboard-panel-head"><div><h2 class="dashboard-panel-title">Doanh thu theo tháng</h2><div class="dashboard-panel-hint">Thống kê các đơn hàng hoàn thành trong năm <?= h($nam) ?></div></div><span class="date-chip">Năm <?= h($nam) ?></span></div><div class="dashboard-chart-wrap"><canvas id="revenueChart"></canvas></div></section><?php endif; ?>

    <section class="dashboard-panel mb-4"><div class="dashboard-panel-head"><div><h2 class="dashboard-panel-title">Đơn hàng mới nhất</h2><div class="dashboard-panel-hint">Tối đa 8 đơn hàng được ghi nhận gần đây</div></div><a href="orders.php" class="dashboard-panel-link">Xem tất cả <i class="bi bi-arrow-up-right"></i></a></div>
        <div class="table-responsive"><table class="table dashboard-table align-middle"><thead><tr><th>Mã đơn</th><th>Khách hàng</th><th>Ngày đặt</th><th>Tổng tiền</th><th>Trạng thái</th></tr></thead><tbody>
        <?php if ($don_hang_moi && $don_hang_moi->num_rows > 0): ?>
            <?php while ($row = $don_hang_moi->fetch_assoc()): ?>
                <?php $status = $row['trang_thai']; $status_class = $status === 'hoan_thanh' ? 'status-success' : ($status === 'da_huy' ? 'status-danger' : ($status === 'dang_giao' ? 'status-info' : 'status-warning')); ?>
                <tr><td><span class="order-code">#<?= (int)$row['id'] ?></span></td><td><span class="customer-name"><?= h($row['ho_ten'] ?? 'Khách hàng') ?></span></td><td><?= h($row['ngay_dat']) ?></td><td class="money"><?= number_format((float)$row['tong_tien']) ?> VNĐ</td><td><span class="status <?= h($status_class) ?>"><?= h(trangThaiDon($status)) ?></span></td></tr>
            <?php endwhile; ?>
        <?php else: ?><tr><td colspan="5" class="empty-state">Chưa có đơn hàng.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>

    <section class="dashboard-panel"><div class="dashboard-panel-head"><div><h2 class="dashboard-panel-title">Theo dõi tồn kho</h2><div class="dashboard-panel-hint">Các sản phẩm có số lượng tồn kho không quá 5</div></div><a href="inventory.php" class="dashboard-panel-link">Quản lý kho <i class="bi bi-arrow-up-right"></i></a></div>
        <div class="table-responsive"><table class="table dashboard-table align-middle"><thead><tr><th>Mã sản phẩm</th><th>Tên sản phẩm</th><th>Số lượng còn</th><th>Tình trạng</th></tr></thead><tbody>
        <?php if ($hang_sap_het && $hang_sap_het->num_rows > 0): ?>
            <?php while ($row = $hang_sap_het->fetch_assoc()): $so_luong = (int)$row['so_luong']; ?>
                <tr><td>#<?= (int)$row['id'] ?></td><td class="customer-name"><?= h($row['ten_san_pham']) ?></td><td class="<?= $so_luong <= 0 ? 'stock-out' : 'stock-low' ?>"><?= $so_luong ?></td><td><?php if ($so_luong <= 0): ?><span class="status status-danger">Hết hàng</span><?php else: ?><span class="status status-warning">Sắp hết hàng</span><?php endif; ?></td></tr>
            <?php endwhile; ?>
        <?php else: ?><tr><td colspan="4" class="empty-state">Kho hàng hiện ổn định.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <footer class="text-center pt-4"><small class="text-secondary">© <?= date('Y') ?> LUMI BEAUTY · Hệ thống quản trị</small></footer>
</main>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
(function () {
    const sidebar = document.getElementById('adminSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const toggle = document.getElementById('menuToggle');
    if (!sidebar || !backdrop || !toggle) return;
    const closeMenu = () => { sidebar.classList.remove('show'); backdrop.classList.remove('show'); };
    toggle.addEventListener('click', () => { sidebar.classList.toggle('show'); backdrop.classList.toggle('show'); });
    backdrop.addEventListener('click', closeMenu);
})();
</script>
</body>
</html>
