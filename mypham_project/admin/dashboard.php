<?php
require_once __DIR__ . '/auth.php';
require_roles(['nhan_vien', 'quan_ly', 'quan_tri']);

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =========================
   DỮ LIỆU TỔNG QUAN
========================= */
$khach_hang = 0;
$result = $conn->query("SELECT COUNT(*) AS total FROM nguoi_dung WHERE vai_tro = 'khach_hang' AND trang_thai = 'hoat_dong'");
if ($result) $khach_hang = (int)$result->fetch_assoc()['total'];

$nhan_vien = 0;
$result = $conn->query("SELECT COUNT(*) AS total FROM nguoi_dung WHERE vai_tro IN ('nhan_vien', 'quan_ly') AND trang_thai = 'hoat_dong'");
if ($result) $nhan_vien = (int)$result->fetch_assoc()['total'];

$tong_san_pham = 0;
$result = $conn->query("SELECT COUNT(*) AS total FROM san_pham");
if ($result) $tong_san_pham = (int)$result->fetch_assoc()['total'];

$tong_don_hang = 0;
$result = $conn->query("SELECT COUNT(*) AS total FROM don_hang");
if ($result) $tong_don_hang = (int)$result->fetch_assoc()['total'];

$doanh_thu = 0;
$result = $conn->query("SELECT COALESCE(SUM(tong_tien), 0) AS total FROM don_hang WHERE trang_thai = 'hoan_thanh'");
if ($result) $doanh_thu = (float)$result->fetch_assoc()['total'];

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

$vai_tro_hien_tai = $_SESSION['vai_tro'] ?? '';
$la_qtv = ($vai_tro_hien_tai === 'quan_tri');
$la_quan_ly = in_array($vai_tro_hien_tai, ['quan_ly', 'quan_tri'], true);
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
    --lb-wine: #842344;
    --lb-wine-dark: #682039;
    --lb-rose: #b94b70;
    --lb-pink: #f9e9ef;
    --lb-bg: #fff7f9;
    --lb-text: #35252c;
    --lb-muted: #8b7780;
    --lb-border: #f0dce4;
    --lb-shadow: 0 8px 24px rgba(92, 35, 58, .07);
}

* { box-sizing: border-box; }

body {
    margin: 0;
    background: var(--lb-bg);
    color: var(--lb-text);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 14px;
}

.container-fluid { padding: 0; }
.container-fluid > .row { min-height: 100vh; margin: 0; }

/* Sidebar: dùng cùng màu, kiểu chữ và tỷ lệ với categories.php */
.sidebar {
    min-height: 100vh;
    padding: 0 14px 22px !important;
    background: linear-gradient(180deg, var(--lb-wine) 0%, var(--lb-wine-dark) 100%);
    color: #fff;
    box-shadow: 5px 0 22px rgba(80, 22, 44, .10);
}
.brand {
    text-align: center;
    margin: 0 -14px 20px;
    padding: 27px 12px 23px;
    border-bottom: 1px solid rgba(255,255,255,.16);
}
.brand-name {
    margin: 0;
    color: #fff;
    font-family: Georgia, 'Times New Roman', serif;
    font-size: 30px;
    line-height: 1.35;
    font-weight: 700;
    letter-spacing: 1.4px;
}
.brand-sub {
    margin-top: 7px;
    color: rgba(255,255,255,.78);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 2.5px;
}
.menu-label {
    margin: 24px 12px 10px;
    color: rgba(255,255,255,.68);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 1.5px;
}
.sidebar a {
    display: flex;
    align-items: center;
    min-height: 44px;
    gap: 12px;
    margin: 5px 0;
    padding: 11px 14px;
    border-radius: 9px;
    color: rgba(255,255,255,.9);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: background .2s ease, transform .2s ease;
}
.sidebar a i { width: 19px; text-align: center; font-size: 16px; }
.sidebar a:hover,
.sidebar a.active {
    background: rgba(255,255,255,.17);
    color: #fff;
    transform: translateX(2px);
}

.main-content {
    min-width: 0;
    padding: 32px clamp(18px, 3vw, 42px);
    font-family: Arial, Helvetica, sans-serif;
}
.report-heading-row {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 15px;
    flex-wrap: wrap;
    margin-bottom: 25px;
}
.eyebrow {
    margin-bottom: 8px;
    color: var(--lb-rose);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 2px;
}
.page-title {
    margin: 0 !important;
    color: var(--lb-wine);
    font-family: Georgia, 'Times New Roman', serif;
    font-size: clamp(25px, 2.2vw, 32px);
    font-weight: 700;
    letter-spacing: -.3px;
}
.page-description {
    margin: 8px 0 0;
    color: var(--lb-muted);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 14px;
}
.report-date {
    padding-top: 8px;
    color: #51434a;
    font-family: Arial, Helvetica, sans-serif;
    font-size: 14px;
    white-space: nowrap;
}

.report-panel, .panel, .stat-card, .status-card {
    border: 1px solid var(--lb-border);
    border-radius: 15px;
    background: #fff;
    box-shadow: var(--lb-shadow);
}
.report-panel { margin-bottom: 24px; padding: 23px; }
.report-panel h5, .report-panel h4, .panel-title {
    color: var(--lb-wine);
    font-family: Georgia, 'Times New Roman', serif;
    font-size: 19px;
    font-weight: 700;
}
.report-panel p, .panel-subtitle {
    color: var(--lb-muted);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 14px;
}
.section-heading {
    margin: 28px 0 15px;
    color: var(--lb-wine);
    font-family: Georgia, 'Times New Roman', serif;
    font-size: 25px;
    font-weight: 700;
}

.stat-card {
    height: 100%;
    padding: 21px !important;
    overflow: hidden;
    transition: transform .2s ease, box-shadow .2s ease;
}
.stat-card:hover, .status-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 28px rgba(92, 35, 58, .10);
}
.stat-card h6, .status-card .status-label {
    margin-bottom: 11px;
    color: var(--lb-muted);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 13px;
    font-weight: 600;
}
.stat-card h3, .status-card .status-number {
    margin: 0;
    color: var(--lb-wine);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 29px;
    font-weight: 700;
}
.status-card { height: 100%; padding: 18px; }
.status-card .status-label { min-height: 32px; }
.status-card .status-number { margin: 7px 0; }

.form-label {
    margin-bottom: 8px;
    color: #634653;
    font-family: Arial, Helvetica, sans-serif;
    font-size: 13px;
    font-weight: 700;
}
.form-control, .form-select {
    min-height: 42px;
    border: 1px solid #e8d5dd;
    border-radius: 9px;
    color: var(--lb-text);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 14px;
    box-shadow: none !important;
}
.form-control:focus, .form-select:focus {
    border-color: var(--lb-rose);
    box-shadow: 0 0 0 3px rgba(185,75,112,.12) !important;
}
.btn {
    min-height: 38px;
    border-radius: 9px;
    font-family: Arial, Helvetica, sans-serif;
    font-size: 13px;
    font-weight: 600;
}
.btn-pink, .btn-lumi {
    padding: 10px 17px;
    border: 1px solid var(--lb-wine);
    background: var(--lb-wine);
    color: #fff;
}
.btn-pink:hover, .btn-pink:focus, .btn-lumi:hover {
    border-color: var(--lb-wine-dark);
    background: var(--lb-wine-dark);
    color: #fff;
}
.btn-reset {
    border: 1px solid #d9cbd1;
    background: #fff;
    color: #66565d;
}
.btn-reset:hover { background: #fbf1f5; color: var(--lb-wine); }

.table-responsive { border-radius: 10px; }
.table {
    margin-bottom: 0;
    color: var(--lb-text);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 13px;
}
.table thead th, .report-table thead th {
    padding: 14px 12px;
    border-bottom: 1px solid var(--lb-border);
    background: #fbf1f5;
    color: var(--lb-wine);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}
.table tbody td, .report-table tbody td {
    padding: 14px 12px;
    border-color: #f4e8ed;
    color: var(--lb-text);
    font-family: Arial, Helvetica, sans-serif;
    font-size: 13px;
    vertical-align: middle;
}
.table-hover tbody tr:hover { background: #fff9fb; }
.money { color: var(--lb-wine); font-weight: 700; white-space: nowrap; }
.empty-state { color: var(--lb-muted) !important; padding: 25px !important; }
.alert { border: 1px solid #f0cbd6; border-radius: 10px; }

@media (max-width: 768px) {
    .sidebar { min-height: auto; }
    .main-content { padding: 22px 16px; }
    .report-panel { padding: 16px; }
    .report-heading-row { display: block; }
    .report-date { padding-top: 12px; }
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


.sidebar a i { width:19px; text-align:center; font-size:16px; margin-right:8px; }
@media (max-width: 767.98px) {
    .container-fluid > .row { display:block; }
    .sidebar { min-height:auto; }
    .sidebar .brand { margin-bottom:8px; }
    .sidebar a { display:inline-flex; min-height:36px; margin:3px 2px; padding:8px 10px; font-size:12px; }
}

</style>
</head>
<body>
<div class="container-fluid">
<div class="row">
<div class="col-md-2 sidebar p-0">
    <div class="brand">
        <div class="brand-name">LUMI<br>BEAUTY</div>
        <div class="brand-sub">ADMINISTRATION</div>
    </div>
    <div class="menu-label">TỔNG QUAN</div>
    <a href="dashboard.php" class="active"><i class="bi bi-grid-1x2-fill"></i>Dashboard</a>
    <div class="menu-label">QUẢN LÝ HỆ THỐNG</div>
    <?php if ($la_qtv): ?><a href="accounts.php"><i class="bi bi-person-gear"></i>Quản lý nhân sự</a><?php endif; ?>
    <a href="customers.php"><i class="bi bi-people"></i>Quản lý khách hàng</a>
    <a href="products.php"><i class="bi bi-bag"></i>Quản lý sản phẩm</a>
    <?php if ($la_quan_ly): ?><a href="categories.php"><i class="bi bi-tags"></i>Quản lý danh mục</a><?php endif; ?>
    <a href="orders.php"><i class="bi bi-receipt"></i>Quản lý đơn hàng</a>
    <a href="inventory.php"><i class="bi bi-box-seam"></i>Quản lý kho hàng</a>
    <?php if ($la_quan_ly): ?>
        <a href="promotions.php"><i class="bi bi-ticket-perforated"></i>Quản lý khuyến mãi</a>
        <a href="reports.php"><i class="bi bi-bar-chart-line"></i>Báo cáo thống kê</a>
    <?php endif; ?>
    <?php if ($la_qtv): ?><a href="accounts.php"><i class="bi bi-person-gear"></i>Quản lý tài khoản</a><?php endif; ?>
    <div class="menu-label">TÀI KHOẢN</div>
    <a href="../index.php" target="_blank"><i class="bi bi-globe2"></i>Xem website</a>
    <a href="logout.php"><i class="bi bi-box-arrow-right"></i>Đăng xuất</a>
</div>
<div class="col-md-10 main-content">
    <header class="report-heading-row">
        <div>
            <div class="eyebrow">LUMI BEAUTY · ADMIN PANEL</div>
            <h2 class="page-title">Tổng quan hệ thống</h2>
            <p class="page-description">Theo dõi hoạt động kinh doanh và vận hành cửa hàng</p>
        </div>
        <div class="report-date"><i class="bi bi-calendar3 me-2"></i><?= h(date('d/m/Y')) ?></div>
    </header>

    <section class="mb-4">
        <div class="d-flex justify-content-between align-items-end mb-3"><div><h2 class="dashboard-panel-title">Chỉ số hoạt động</h2><div class="dashboard-panel-hint">Tổng hợp dữ liệu hiện có trong hệ thống</div></div></div>
        <div class="row g-3">
            <div class="col-6 col-xl-3"><div class="dashboard-stat-card"><div class="dashboard-stat-top"><span class="dashboard-stat-label">Khách hàng hoạt động</span><span class="dashboard-stat-icon"><i class="bi bi-people"></i></span></div><div class="dashboard-stat-value"><?= number_format($khach_hang) ?></div><div class="dashboard-stat-note">Tài khoản khách hàng đang hoạt động</div></div></div>
            <div class="col-6 col-xl-3"><div class="dashboard-stat-card"><div class="dashboard-stat-top"><span class="dashboard-stat-label">Sản phẩm</span><span class="dashboard-stat-icon"><i class="bi bi-bag-heart"></i></span></div><div class="dashboard-stat-value"><?= number_format($tong_san_pham) ?></div><div class="dashboard-stat-note">Tổng sản phẩm trong hệ thống</div></div></div>
            <div class="col-6 col-xl-3"><div class="dashboard-stat-card"><div class="dashboard-stat-top"><span class="dashboard-stat-label">Đơn hàng</span><span class="dashboard-stat-icon"><i class="bi bi-receipt"></i></span></div><div class="dashboard-stat-value"><?= number_format($tong_don_hang) ?></div><div class="dashboard-stat-note">Tổng đơn hàng đã ghi nhận</div></div></div>
            <div class="col-6 col-xl-3"><div class="dashboard-stat-card"><div class="dashboard-stat-top"><span class="dashboard-stat-label">Doanh thu tích lũy</span><span class="dashboard-stat-icon"><i class="bi bi-cash-coin"></i></span></div><div class="dashboard-stat-value" style="font-size:clamp(18px,2vw,25px)"><?= number_format($doanh_thu) ?></div><div class="dashboard-stat-note">VNĐ · Chỉ tính đơn hoàn thành</div></div></div>
        </div>
    </section>

    <section class="mb-4"><div class="row g-3">
        <div class="col-md-4"><div class="dashboard-quick-card"><div><div class="dashboard-quick-title">Đơn hàng chờ xác nhận</div><div class="dashboard-quick-number"><?= number_format($don_cho) ?></div><a class="dashboard-quick-link" href="orders.php">Xem đơn hàng <i class="bi bi-arrow-right"></i></a></div><span class="dashboard-quick-icon"><i class="bi bi-clock-history"></i></span></div></div>
        <div class="col-md-4"><div class="dashboard-quick-card"><div><div class="dashboard-quick-title">Sản phẩm tồn kho thấp (≤ 5)</div><div class="dashboard-quick-number"><?= number_format($san_pham_het) ?></div><a class="dashboard-quick-link" href="inventory.php">Kiểm tra kho <i class="bi bi-arrow-right"></i></a></div><span class="dashboard-quick-icon"><i class="bi bi-box-seam"></i></span></div></div>
        <div class="col-md-4"><div class="dashboard-quick-card"><div><div class="dashboard-quick-title">Nhân sự hoạt động</div><div class="dashboard-quick-number"><?= number_format($nhan_vien) ?></div><?php if ($la_qtv): ?><a class="dashboard-quick-link" href="accounts.php">Quản lý nhân sự <i class="bi bi-arrow-right"></i></a><?php else: ?><span class="sub-text">Nhân viên và quản lý</span><?php endif; ?></div><span class="dashboard-quick-icon"><i class="bi bi-person-badge"></i></span></div></div>
    </div></section>

    <section class="dashboard-panel mb-4"><div class="dashboard-panel-head"><div><h2 class="dashboard-panel-title">Doanh thu theo tháng</h2><div class="dashboard-panel-hint">Thống kê các đơn hàng hoàn thành trong năm <?= h($nam) ?></div></div><span class="date-chip">Năm <?= h($nam) ?></span></div><div class="dashboard-chart-wrap"><canvas id="revenueChart"></canvas></div></section>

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
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
