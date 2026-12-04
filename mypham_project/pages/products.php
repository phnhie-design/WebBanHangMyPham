
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../includes/db.php';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['gio_hang'])) {
    $_SESSION['gio_hang'] = [];
}

if (!isset($_SESSION['csrf_cart'])) {
    $_SESSION['csrf_cart'] = bin2hex(random_bytes(32));
}

$tu_khoa = trim($_GET['q'] ?? '');
$danh_muc_id = (int)($_GET['danh_muc'] ?? 0);

// Danh mục đang hoạt động
$sql_dm = "SELECT id, ten_danh_muc
           FROM danh_muc
           WHERE trang_thai = 'hoat_dong'
           ORDER BY ten_danh_muc ASC";

$result_dm = $conn->query($sql_dm);
$danh_muc_list = [];

if ($result_dm) {
    while ($row = $result_dm->fetch_assoc()) {
        $danh_muc_list[] = $row;
    }
}

// Truy vấn sản phẩm
$sql = "SELECT id, ten_san_pham, danh_muc_id, gia,
               so_luong, mo_ta, hinh_anh
        FROM san_pham
        WHERE trang_thai = 'hoat_dong'
          AND so_luong > 0";

$params = [];
$types = "";

if ($tu_khoa !== '') {
    $sql .= " AND ten_san_pham LIKE ?";
    $params[] = "%" . $tu_khoa . "%";
    $types .= "s";
}

if ($danh_muc_id > 0) {
    $sql .= " AND danh_muc_id = ?";
    $params[] = $danh_muc_id;
    $types .= "i";
}

$sql .= " ORDER BY id DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result_sp = $stmt->get_result();
$san_pham_list = [];

while ($row = $result_sp->fetch_assoc()) {
    $san_pham_list[] = $row;
}
$stmt->close();

$so_sp_gio = array_sum($_SESSION['gio_hang']);
?>

<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sản phẩm - LUMI BEAUTY</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet">

<style>
body {
    background:#fff8fb;
    font-family:Arial,sans-serif;
}
.logo {
    color:#a83263;
    font-size:27px;
    font-weight:bold;
    text-decoration:none;
}
.header {
    background:white;
    padding:20px 0;
    border-bottom:1px solid #f1dce5;
}
.product-card {
    background:white;
    border:1px solid #f1dce5;
    border-radius:15px;
    overflow:hidden;
    height:100%;
    transition:.2s;
}
.product-card:hover {
    transform:translateY(-4px);
    box-shadow:0 5px 15px rgba(0,0,0,.08);
}
.product-img {
    width:100%;
    height:240px;
    object-fit:cover;
    background:#fff0f6;
}
.product-name {
    color:#a83263;
    font-weight:bold;
    min-height:45px;
}
.price {
    color:#a83263;
    font-size:19px;
    font-weight:bold;
}
.btn-lumi {
    background:#a83263;
    color:white;
    border:none;
}
.btn-lumi:hover {
    background:#85254c;
    color:white;
}
.btn-outline-lumi {
    color:#a83263;
    border:1px solid #a83263;
}
.btn-outline-lumi:hover {
    background:#a83263;
    color:white;
}
footer {
    background:#a83263;
    color:white;
    padding:25px;
    margin-top:50px;
    text-align:center;
}
</style>
</head>

<body>

<header class="header">
<div class="container">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

<a href="../index.php" class="logo">LUMI BEAUTY</a>

<div class="d-flex gap-2 flex-wrap">
<a href="../index.php" class="btn btn-outline-lumi btn-sm">Trang chủ</a>
<a href="../cart.php" class="btn btn-lumi btn-sm">
Giỏ hàng (<?= (int)$so_sp_gio ?>)
</a>

<?php if (isset($_SESSION['nguoi_dung_id'])): ?>
<a href="../profile.php" class="btn btn-outline-lumi btn-sm">Tài khoản</a>
<a href="../my_orders.php" class="btn btn-outline-lumi btn-sm">Đơn hàng</a>
<?php else: ?>
<a href="../login.php" class="btn btn-outline-lumi btn-sm">Đăng nhập</a>
<?php endif; ?>
</div>

</div>
</div>
</header>

<main class="container py-5">

<h2 class="mb-2" style="color:#a83263;font-weight:bold">
Danh sách sản phẩm
</h2>

<p class="text-muted mb-4">
Khám phá các sản phẩm chăm sóc sắc đẹp tại LUMI BEAUTY.
</p>

<!-- TÌM KIẾM VÀ LỌC -->
<div class="bg-white p-4 rounded-4 border mb-4">

<form method="GET" class="row g-3">

<div class="col-md-6">
<label class="form-label">Tìm kiếm sản phẩm</label>
<input type="text"
       name="q"
       class="form-control"
       placeholder="Nhập tên sản phẩm..."
       value="<?= e($tu_khoa) ?>">
</div>

<div class="col-md-4">
<label class="form-label">Danh mục</label>
<select name="danh_muc" class="form-select">

<option value="0">Tất cả danh mục</option>

<?php foreach ($danh_muc_list as $dm): ?>
<option value="<?= (int)$dm['id'] ?>"
<?= $danh_muc_id === (int)$dm['id'] ? 'selected' : '' ?>>
<?= e($dm['ten_danh_muc']) ?>
</option>
<?php endforeach; ?>

</select>
</div>

<div class="col-md-2 d-flex align-items-end">
<button class="btn btn-lumi w-100">Tìm kiếm</button>
</div>

</form>
</div>

<!-- DANH SÁCH -->
<div class="row g-4">

<?php if (empty($san_pham_list)): ?>

<div class="col-12">
<div class="alert alert-warning">
Không tìm thấy sản phẩm phù hợp.
</div>
</div>

<?php else: ?>

<?php foreach ($san_pham_list as $sp): ?>

<div class="col-6 col-md-4 col-lg-3">

<div class="product-card">

<?php
$img = trim($sp['hinh_anh'] ?? '');
$image_path = '../assets/images/' . $img;
?>

<?php if ($img !== ''): ?>
<img src="<?= e($image_path) ?>"
     class="product-img"
     alt="<?= e($sp['ten_san_pham']) ?>"
     onerror="this.onerror=null;this.src='../assets/images/no-image.png';">
<?php else: ?>
<div class="product-img d-flex align-items-center justify-content-center text-muted">
Chưa có hình ảnh
</div>
<?php endif; ?>

<div class="p-3">

<div class="product-name">
<?= e($sp['ten_san_pham']) ?>
</div>

<div class="price mt-2">
<?= number_format((float)$sp['gia'],0,',','.') ?> đ
</div>

<p class="text-muted small mt-2">
Còn <?= (int)$sp['so_luong'] ?> sản phẩm
</p>

<a href="product-detail.php?id=<?= (int)$sp['id'] ?>"
   class="btn btn-outline-lumi w-100 mb-2">
Xem chi tiết
</a>

<form action="../cart.php" method="POST">

    <input type="hidden"
           name="csrf_token"
           value="<?= e($_SESSION['csrf_cart']) ?>">

    <input type="hidden"
           name="action"
           value="add">

    <input type="hidden"
           name="san_pham_id"
           value="<?= (int)$sp['id'] ?>">

    <input type="hidden"
           name="so_luong"
           value="1">

    <button type="submit" class="btn btn-lumi w-100">
        Thêm vào giỏ
    </button>

</form>

</div>
</div>
</div>

<?php endforeach; ?>

<?php endif; ?>

</div>

</main>

<footer>
<h5>LUMI BEAUTY</h5>
<p class="mb-0">Chăm sóc sắc đẹp - Tỏa sáng mỗi ngày</p>
</footer>

</body>
</html>
