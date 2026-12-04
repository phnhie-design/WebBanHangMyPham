<?php
require_once __DIR__ . '/auth.php';

require_roles([
    'nhan_vien',
    'quan_ly',
    'quan_tri'
]);
function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* =========================
   THỐNG KÊ KHÁCH HÀNG
========================= */
$khach_hang = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM nguoi_dung
    WHERE vai_tro = 'khach_hang'
      AND trang_thai = 'hoat_dong'
");

if ($result) {
    $khach_hang = (int)$result->fetch_assoc()['total'];
}

/* =========================
   THỐNG KÊ NHÂN VIÊN
========================= */
$nhan_vien = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM nguoi_dung
    WHERE vai_tro IN ('nhan_vien', 'quan_ly')
      AND trang_thai = 'hoat_dong'
");

if ($result) {
    $nhan_vien = (int)$result->fetch_assoc()['total'];
}

/* =========================
   THỐNG KÊ SẢN PHẨM
========================= */
$tong_san_pham = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM san_pham
");

if ($result) {
    $tong_san_pham = (int)$result->fetch_assoc()['total'];
}

/* =========================
   THỐNG KÊ ĐƠN HÀNG
========================= */
$tong_don_hang = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM don_hang
");

if ($result) {
    $tong_don_hang = (int)$result->fetch_assoc()['total'];
}

/* =========================
   DOANH THU
   CHỈ ĐƠN HOÀN THÀNH
========================= */
$doanh_thu = 0;

$result = $conn->query("
    SELECT COALESCE(SUM(tong_tien), 0) AS total
    FROM don_hang
    WHERE trang_thai = 'hoan_thanh'
");

if ($result) {
    $doanh_thu = (float)$result->fetch_assoc()['total'];
}

/* =========================
   ĐƠN HÀNG CHỜ XÁC NHẬN
========================= */
$don_cho = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM don_hang
    WHERE trang_thai = 'cho_xac_nhan'
");

if ($result) {
    $don_cho = (int)$result->fetch_assoc()['total'];
}

/* =========================
   SẢN PHẨM SẮP HẾT
========================= */
$san_pham_het = 0;

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM san_pham
    WHERE so_luong <= 5
");

if ($result) {
    $san_pham_het = (int)$result->fetch_assoc()['total'];
}

/* =========================
   ĐƠN HÀNG MỚI NHẤT
========================= */
$don_hang_moi = $conn->query("
    SELECT d.id,
           d.ngay_dat,
           d.tong_tien,
           d.trang_thai,
           n.ho_ten
    FROM don_hang d
    LEFT JOIN nguoi_dung n
        ON d.nguoi_dung_id = n.id
    ORDER BY d.ngay_dat DESC
    LIMIT 8
");

/* =========================
   SẢN PHẨM SẮP HẾT HÀNG
========================= */
$hang_sap_het = $conn->query("
    SELECT id, ten_san_pham, so_luong
    FROM san_pham
    WHERE so_luong <= 5
    ORDER BY so_luong ASC
    LIMIT 8
");

/* =========================
   DOANH THU THEO THÁNG
   NĂM HIỆN TẠI
========================= */
$nam = date('Y');

$doanh_thu_thang = array_fill(1, 12, 0);

$stmt = $conn->prepare("
    SELECT MONTH(ngay_dat) AS thang,
           SUM(tong_tien) AS doanh_thu
    FROM don_hang
    WHERE trang_thai = 'hoan_thanh'
      AND YEAR(ngay_dat) = ?
    GROUP BY MONTH(ngay_dat)
");

$stmt->bind_param("i", $nam);
$stmt->execute();

$result_thang = $stmt->get_result();

while ($row = $result_thang->fetch_assoc()) {
    $doanh_thu_thang[(int)$row['thang']] =
        (float)$row['doanh_thu'];
}

$labels = [];
$data = [];

for ($i = 1; $i <= 12; $i++) {
    $labels[] = "Tháng $i";
    $data[] = $doanh_thu_thang[$i];
}

$labels_json = json_encode($labels);
$data_json = json_encode($data);

/* =========================
   HÀM TRẠNG THÁI ĐƠN
========================= */
function trangThaiDon($status) {
    switch ($status) {
        case 'cho_xac_nhan':
            return 'Chờ xác nhận';

        case 'da_xac_nhan':
            return 'Đã xác nhận';

        case 'dang_giao':
            return 'Đang giao';

        case 'hoan_thanh':
            return 'Hoàn thành';

        case 'da_huy':
            return 'Đã hủy';

        default:
            return $status;
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Dashboard - LUMI BEAUTY</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
rel="stylesheet">

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<style>

body {
    background:#f8f5f7;
    font-family:Arial,sans-serif;
}

.sidebar {
    min-height:100vh;
    background:#6f1837;
    color:white;
}

.sidebar a {
    display:block;
    color:white;
    text-decoration:none;
    padding:12px 14px;
    margin-bottom:5px;
    border-radius:8px;
}

.sidebar a:hover {
    background:#8d3452;
}

.sidebar a.active {
    background:#a44a68;
}

.stat-card {
    border:0;
    border-radius:16px;
    box-shadow:0 4px 15px rgba(0,0,0,.05);
    padding:22px;
    height:100%;
}

.stat-number {
    font-size:28px;
    font-weight:bold;
    color:#6f1837;
}

.stat-title {
    color:#666;
}

.card-custom {
    border:0;
    border-radius:16px;
    box-shadow:0 4px 15px rgba(0,0,0,.05);
}

.table th {
    background:#f2e6eb;
}

.brand {
    font-weight:bold;
    letter-spacing:1px;
}

@media(max-width:768px) {
    .sidebar {
        min-height:auto;
    }
}

</style>

</head>

<body>

<div class="container-fluid">
<div class="row">

<!-- SIDEBAR -->
<div class="col-md-2 sidebar p-3">

<div class="brand text-center mb-4">
<h4>LUMI BEAUTY</h4>
<small>ADMIN PANEL</small>
</div>

<a href="dashboard.php" class="active">Dashboard</a>
<a href="accounts.php">Quản lý nhân sự</a>
<a href="customers.php">Quản lý khách hàng</a>
<a href="products.php">Quản lý sản phẩm</a>
<a href="categories.php">Quản lý danh mục</a>
<a href="orders.php">Quản lý đơn hàng</a>
<a href="inventory.php">Quản lý kho hàng</a>
<a href="promotions.php">Quản lý khuyến mãi</a>
<a href="reports.php">Báo cáo và thống kê</a>

<hr>

<a href="../index.php">Xem website</a>
<a href="logout.php">Đăng xuất</a>

</div>

<!-- CONTENT -->
<div class="col-md-10 p-4">

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">

<div>
<h2 class="mb-1">Dashboard</h2>
<p class="text-muted mb-0">
Tổng quan hoạt động LUMI BEAUTY
</p>
</div>

<div>
<span class="badge bg-secondary">
<?= h(date('d/m/Y')) ?>
</span>
</div>

</div>

<!-- THỐNG KÊ -->
<div class="row g-3 mb-4">

<div class="col-md-6 col-xl-3">
<div class="stat-card bg-white">

<div class="stat-title">Khách hàng</div>

<div class="stat-number">
<?= number_format($khach_hang) ?>
</div>

<small class="text-muted">
Khách hàng đang hoạt động
</small>

</div>
</div>

<div class="col-md-6 col-xl-3">
<div class="stat-card bg-white">

<div class="stat-title">Sản phẩm</div>

<div class="stat-number">
<?= number_format($tong_san_pham) ?>
</div>

<small class="text-muted">
Sản phẩm trong hệ thống
</small>

</div>
</div>

<div class="col-md-6 col-xl-3">
<div class="stat-card bg-white">

<div class="stat-title">Tổng đơn hàng</div>

<div class="stat-number">
<?= number_format($tong_don_hang) ?>
</div>

<small class="text-muted">
Đơn hàng đã ghi nhận
</small>

</div>
</div>

<div class="col-md-6 col-xl-3">
<div class="stat-card bg-white">

<div class="stat-title">Doanh thu</div>

<div class="stat-number" style="font-size:22px">
<?= number_format($doanh_thu) ?>
</div>

<small class="text-muted">
VNĐ - Đơn hoàn thành
</small>

</div>
</div>

</div>

<!-- THỐNG KÊ PHỤ -->
<div class="row g-3 mb-4">

<div class="col-md-4">
<div class="card-custom bg-white p-3">

<h6>Đơn chờ xác nhận</h6>

<h3 class="text-warning">
<?= number_format($don_cho) ?>
</h3>

<a href="orders.php" class="text-decoration-none">
Xem đơn hàng →
</a>

</div>
</div>

<div class="col-md-4">
<div class="card-custom bg-white p-3">

<h6>Sản phẩm sắp hết hàng</h6>

<h3 class="text-danger">
<?= number_format($san_pham_het) ?>
</h3>

<a href="inventory.php" class="text-decoration-none">
Kiểm tra kho →
</a>

</div>
</div>

<div class="col-md-4">
<div class="card-custom bg-white p-3">

<h6>Nhân sự</h6>

<h3 class="text-primary">
<?= number_format($nhan_vien) ?>
</h3>

<a href="accounts.php" class="text-decoration-none">
Quản lý nhân sự →
</a>

</div>
</div>

</div>

<!-- BIỂU ĐỒ -->
<div class="card-custom bg-white p-4 mb-4">

<h4 class="mb-3">
Biểu đồ doanh thu năm <?= h($nam) ?>
</h4>

<div style="height:350px">
<canvas id="revenueChart"></canvas>
</div>

</div>

<!-- ĐƠN HÀNG MỚI -->
<div class="card-custom bg-white p-4 mb-4">

<h4 class="mb-3">
Đơn hàng mới nhất
</h4>

<div class="table-responsive">

<table class="table table-hover align-middle">

<thead>
<tr>
<th>Mã đơn</th>
<th>Khách hàng</th>
<th>Ngày đặt</th>
<th>Tổng tiền</th>
<th>Trạng thái</th>
</tr>
</thead>

<tbody>

<?php if ($don_hang_moi && $don_hang_moi->num_rows > 0): ?>

<?php while ($row = $don_hang_moi->fetch_assoc()): ?>

<tr>

<td>#<?= (int)$row['id'] ?></td>

<td>
<?= h($row['ho_ten'] ?? 'Khách hàng') ?>
</td>

<td>
<?= h($row['ngay_dat']) ?>
</td>

<td>
<strong>
<?= number_format((float)$row['tong_tien']) ?>
VNĐ
</strong>
</td>

<td>

<?php
$status = $row['trang_thai'];

if ($status === 'hoan_thanh') {
    $class = 'success';
} elseif ($status === 'da_huy') {
    $class = 'danger';
} elseif ($status === 'dang_giao') {
    $class = 'info';
} else {
    $class = 'warning';
}
?>

<span class="badge bg-<?= h($class) ?>">
<?= h(trangThaiDon($status)) ?>
</span>

</td>

</tr>

<?php endwhile; ?>

<?php else: ?>

<tr>
<td colspan="5" class="text-center">
Chưa có đơn hàng.
</td>
</tr>

<?php endif; ?>

</tbody>
</table>
</div>

<a href="orders.php" class="btn btn-sm btn-outline-secondary">
Xem tất cả đơn hàng
</a>

</div>

<!-- KHO -->
<div class="card-custom bg-white p-4">

<h4 class="mb-3">
Sản phẩm sắp hết hàng
</h4>

<div class="table-responsive">

<table class="table table-hover align-middle">

<thead>
<tr>
<th>ID</th>
<th>Tên sản phẩm</th>
<th>Số lượng</th>
<th>Trạng thái</th>
</tr>
</thead>

<tbody>

<?php if ($hang_sap_het && $hang_sap_het->num_rows > 0): ?>

<?php while ($row = $hang_sap_het->fetch_assoc()): ?>

<tr>

<td><?= (int)$row['id'] ?></td>

<td><?= h($row['ten_san_pham']) ?></td>

<td><?= (int)$row['so_luong'] ?></td>

<td>

<?php if ((int)$row['so_luong'] <= 0): ?>

<span class="badge bg-danger">
Hết hàng
</span>

<?php else: ?>

<span class="badge bg-warning text-dark">
Sắp hết hàng
</span>

<?php endif; ?>

</td>

</tr>

<?php endwhile; ?>

<?php else: ?>

<tr>
<td colspan="4" class="text-center">
Kho hàng hiện ổn định.
</td>
</tr>

<?php endif; ?>

</tbody>

</table>

</div>

<a href="inventory.php" class="btn btn-sm btn-outline-secondary">
Quản lý kho hàng
</a>

</div>

</div>
</div>
</div>

</body>

<script>

const labels = <?= $labels_json ?>;
const dataRevenue = <?= $data_json ?>;

const ctx = document.getElementById('revenueChart');

new Chart(ctx, {
    type: 'bar',

    data: {
        labels: labels,

        datasets: [{
            label: 'Doanh thu (VNĐ)',
            data: dataRevenue,
            borderWidth: 1,
            borderRadius: 6
        }]
    },

    options: {
        responsive: true,
        maintainAspectRatio: false,

        plugins: {
            legend: {
                display: true
            }
        },

        scales: {
            y: {
                beginAtZero: true,

                ticks: {
                    callback: function(value) {
                        return value.toLocaleString('vi-VN') + ' VNĐ';
                    }
                }
            }
        }
    }
});

</script>

</html>