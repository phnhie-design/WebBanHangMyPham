
<?php
require_once __DIR__ . '/auth.php';

// Chỉ quản lý và quản trị viên được xem báo cáo thống kê.
require_permission('reports', 'view');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Bộ lọc thời gian
$tu_ngay = isset($_GET['tu_ngay']) && is_string($_GET['tu_ngay'])
    ? $_GET['tu_ngay']
    : date('Y-m-01');
$den_ngay = isset($_GET['den_ngay']) && is_string($_GET['den_ngay'])
    ? $_GET['den_ngay']
    : date('Y-m-d');

$ngay_hop_le = function ($date) {
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
};

if (
    !$ngay_hop_le($tu_ngay) ||
    !$ngay_hop_le($den_ngay) ||
    $tu_ngay > $den_ngay
) {
    $tu_ngay = date('Y-m-01');
    $den_ngay = date('Y-m-d');
}

$tu_moc = $tu_ngay . ' 00:00:00';
$den_moc = date(
    'Y-m-d H:i:s',
    strtotime($den_ngay . ' +1 day')
);

// THỐNG KÊ ĐƠN HÀNG
$stmt = $conn->prepare(
    "SELECT
        COUNT(*) AS tong_don,
        SUM(trang_thai = 'cho_xac_nhan') AS don_cho,
        SUM(trang_thai = 'da_xac_nhan') AS don_xac_nhan,
        SUM(trang_thai = 'dang_giao') AS don_dang_giao,
        SUM(trang_thai = 'hoan_thanh') AS don_hoan_thanh,
        SUM(trang_thai = 'da_huy') AS don_da_huy
     FROM don_hang
     WHERE ngay_dat >= ? AND ngay_dat < ?"
);

$stmt->bind_param("ss", $tu_moc, $den_moc);
$stmt->execute();

$don_hang = $stmt->get_result()->fetch_assoc();
$stmt->close();

// DOANH THU VÀ TIỀN GIẢM
$stmt = $conn->prepare(
    "SELECT
        COALESCE(SUM(tong_tien), 0) AS doanh_thu,
        COALESCE(SUM(tien_giam), 0) AS tong_tien_giam
     FROM don_hang
     WHERE trang_thai = 'hoan_thanh'
       AND ngay_dat >= ?
       AND ngay_dat < ?"
);

$stmt->bind_param("ss", $tu_moc, $den_moc);
$stmt->execute();

$doanh_thu = $stmt->get_result()->fetch_assoc();
$stmt->close();

// SẢN PHẨM BÁN CHẠY
$stmt = $conn->prepare(
    "SELECT
        ct.san_pham_id,
        ct.ten_san_pham,
        SUM(ct.so_luong) AS tong_so_luong,
        SUM(ct.thanh_tien) AS tong_gia_tri
     FROM chi_tiet_don_hang ct
     INNER JOIN don_hang dh
        ON ct.don_hang_id = dh.id
     WHERE dh.trang_thai = 'hoan_thanh'
       AND dh.ngay_dat >= ?
       AND dh.ngay_dat < ?
     GROUP BY ct.san_pham_id, ct.ten_san_pham
     ORDER BY tong_so_luong DESC
     LIMIT 10"
);

$stmt->bind_param("ss", $tu_moc, $den_moc);
$stmt->execute();

$san_pham_ban_chay = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// DOANH THU THEO THÁNG
$stmt = $conn->prepare(
    "SELECT
        DATE_FORMAT(ngay_dat, '%Y-%m') AS thang,
        SUM(tong_tien) AS doanh_thu
     FROM don_hang
     WHERE trang_thai = 'hoan_thanh'
       AND ngay_dat >= ?
       AND ngay_dat < ?
     GROUP BY DATE_FORMAT(ngay_dat, '%Y-%m')
     ORDER BY thang ASC"
);

$stmt->bind_param("ss", $tu_moc, $den_moc);
$stmt->execute();

$doanh_thu_theo_thang = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

function tien($value) {
    return number_format((float)$value, 0, ',', '.') . ' đ';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Báo cáo thống kê - LUMI BEAUTY</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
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
    <?php if (has_permission('reports', 'view') || has_permission('orders', 'view')): ?>
        <a href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i>Dashboard</a>
    <?php endif; ?>

    <div class="menu-label">QUẢN LÝ HỆ THỐNG</div>
    <?php if (($_SESSION['vai_tro'] ?? '') === 'quan_tri'): ?>
        <a href="accounts.php"><i class="bi bi-person-gear"></i>Quản lý nhân sự</a>
    <?php endif; ?>
    <?php if (has_permission('customers', 'view')): ?>
        <a href="customers.php"><i class="bi bi-people"></i>Quản lý khách hàng</a>
    <?php endif; ?>
    <?php if (has_permission('products', 'view')): ?>
        <a href="products.php"><i class="bi bi-bag"></i>Quản lý sản phẩm</a>
    <?php endif; ?>
    <?php if (has_permission('categories', 'view')): ?>
        <a href="categories.php"><i class="bi bi-tags"></i>Quản lý danh mục</a>
    <?php endif; ?>
    <?php if (has_permission('orders', 'view')): ?>
        <a href="orders.php"><i class="bi bi-receipt"></i>Quản lý đơn hàng</a>
    <?php endif; ?>
    <?php if (has_permission('inventory', 'view')): ?>
        <a href="inventory.php"><i class="bi bi-box-seam"></i>Quản lý kho hàng</a>
    <?php endif; ?>
    <?php if (has_permission('promotions', 'view')): ?>
        <a href="promotions.php"><i class="bi bi-ticket-perforated"></i>Quản lý khuyến mãi</a>
    <?php endif; ?>
    <?php if (has_permission('reports', 'view')): ?>
        <a href="reports.php" class="active"><i class="bi bi-bar-chart-line"></i>Báo cáo thống kê</a>
    <?php endif; ?>
    <?php if (($_SESSION['vai_tro'] ?? '') === 'quan_tri'): ?>
        <a href="accounts.php"><i class="bi bi-person-badge"></i>Quản lý tài khoản</a>
    <?php endif; ?>
    <a href="logout.php"><i class="bi bi-box-arrow-right"></i>Đăng xuất</a>
</div>

<div class="col-md-10 main-content">
    <header class="report-heading-row">
        <div>
            <div class="eyebrow">LUMI BEAUTY · ADMIN PANEL</div>
            <h2 class="page-title">Báo cáo và thống kê</h2>
            <p class="page-description">Theo dõi doanh thu, tình trạng đơn hàng và hiệu quả kinh doanh</p>
        </div>
        <div class="report-date"><i class="bi bi-calendar3 me-2"></i><?= date('d/m/Y') ?></div>
    </header>

    <section class="report-panel mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="mb-1">Bộ lọc thời gian báo cáo</h5>
                <p class="text-muted mb-0">Chọn khoảng thời gian để xem số liệu kinh doanh</p>
            </div>
            <i class="bi bi-calendar-range" style="font-size:25px;color:#c58da2"></i>
        </div>
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="tu_ngay">Từ ngày</label>
                <input id="tu_ngay" type="date" name="tu_ngay" class="form-control" value="<?= e($tu_ngay) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="den_ngay">Đến ngày</label>
                <input id="den_ngay" type="date" name="den_ngay" class="form-control" value="<?= e($den_ngay) ?>" required>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-pink flex-grow-1"><i class="bi bi-search me-1"></i>Xem báo cáo</button>
                <a href="reports.php" class="btn btn-reset">Đặt lại</a>
            </div>
        </form>
    </section>

    <h3 class="section-heading">Tổng quan kinh doanh</h3>
    <section class="row g-3 mb-4">
        <div class="col-md-4"><div class="card stat-card report-stat p-3 h-100">
            <h6>Doanh thu đơn hoàn thành</h6>
            <h3><?= tien($doanh_thu['doanh_thu'] ?? 0) ?></h3>
        </div></div>
        <div class="col-md-4"><div class="card stat-card report-stat p-3 h-100">
            <h6>Tổng số tiền giảm</h6>
            <h3><?= tien($doanh_thu['tong_tien_giam'] ?? 0) ?></h3>
        </div></div>
        <div class="col-md-4"><div class="card stat-card report-stat p-3 h-100">
            <h6>Tổng số đơn hàng</h6>
            <h3><?= (int)($don_hang['tong_don'] ?? 0) ?></h3>
        </div></div>
    </section>

    <h3 class="section-heading">Thống kê đơn hàng</h3>
    <?php
        $cac_trang_thai = [
            'don_cho' => 'Chờ xác nhận',
            'don_xac_nhan' => 'Đã xác nhận',
            'don_dang_giao' => 'Đang giao',
            'don_hoan_thanh' => 'Hoàn thành',
            'don_da_huy' => 'Đã hủy'
        ];
    ?>
    <section class="row g-3 mb-4">
        <?php foreach ($cac_trang_thai as $key => $label): ?>
            <div class="col-6 col-md"><div class="status-card">
                <div class="status-label"><?= e($label) ?></div>
                <div class="status-number"><?= (int)($don_hang[$key] ?? 0) ?></div>
                <small class="text-muted">Đơn hàng</small>
            </div></div>
        <?php endforeach; ?>
    </section>

    <section class="report-panel mb-4">
        <div class="mb-3">
            <h5 class="mb-1">Doanh thu theo tháng</h5>
            <p class="text-muted mb-0">Tổng doanh thu từ các đơn hàng đã hoàn thành trong khoảng thời gian đã chọn</p>
        </div>
        <div class="table-responsive">
            <table class="table table-hover report-table">
                <thead><tr><th>Tháng</th><th>Doanh thu</th></tr></thead>
                <tbody>
                <?php if (empty($doanh_thu_theo_thang)): ?>
                    <tr><td colspan="2" class="text-center empty-state">Chưa có dữ liệu doanh thu.</td></tr>
                <?php else: ?>
                    <?php foreach ($doanh_thu_theo_thang as $thang): ?>
                        <tr>
                            <td><?= e($thang['thang']) ?></td>
                            <td class="money"><?= tien($thang['doanh_thu']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="report-panel mb-4">
        <div class="mb-3">
            <h5 class="mb-1">Top 10 sản phẩm bán chạy</h5>
            <p class="text-muted mb-0">Sản phẩm được mua nhiều nhất trong các đơn hàng đã hoàn thành</p>
        </div>
        <div class="table-responsive">
            <table class="table table-hover report-table">
                <thead>
                    <tr><th>STT</th><th>Mã sản phẩm</th><th>Tên sản phẩm</th><th>Số lượng bán</th><th>Giá trị bán</th></tr>
                </thead>
                <tbody>
                <?php if (empty($san_pham_ban_chay)): ?>
                    <tr><td colspan="5" class="text-center empty-state">Chưa có dữ liệu sản phẩm bán chạy.</td></tr>
                <?php else: ?>
                    <?php foreach ($san_pham_ban_chay as $index => $sp): ?>
                        <tr>
                            <td><?= $index + 1 ?></td>
                            <td><?= (int)$sp['san_pham_id'] ?></td>
                            <td><?= e($sp['ten_san_pham']) ?></td>
                            <td><?= (int)$sp['tong_so_luong'] ?></td>
                            <td class="money"><?= tien($sp['tong_gia_tri']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
    </div>
</div>
</body>
</html>
