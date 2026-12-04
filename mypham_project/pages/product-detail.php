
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

$id = (int)($_GET['id'] ?? 0);

$stmt = $conn->prepare(
    "SELECT id, ten_san_pham, danh_muc_id, gia,
            so_luong, mo_ta, hinh_anh
     FROM san_pham
     WHERE id = ?
       AND trang_thai = 'hoat_dong'
     LIMIT 1"
);

$stmt->bind_param("i", $id);
$stmt->execute();

$result = $stmt->get_result();
$sp = $result->fetch_assoc();

$stmt->close();

if (!$sp) {
    http_response_code(404);
    exit("Sản phẩm không tồn tại hoặc đã ngừng bán.");
}

$so_sp_gio = array_sum($_SESSION['gio_hang']);
?>

<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title><?= e($sp['ten_san_pham']) ?> - LUMI BEAUTY</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet">

<style>
body {
    background:#fff8fb;
    font-family:Arial,sans-serif;
}
.header {
    background:white;
    padding:20px 0;
    border-bottom:1px solid #f1dce5;
}
.logo {
    color:#a83263;
    font-size:27px;
    font-weight:bold;
    text-decoration:none;
}
.detail-card {
    background:white;
    border:1px solid #f1dce5;
    border-radius:18px;
    padding:30px;
}
.product-img {
    width:100%;
    max-height:500px;
    object-fit:contain;
    background:#fff0f6;
    border-radius:15px;
}
.price {
    color:#a83263;
    font-size:28px;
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
<a href="products.php" class="btn btn-outline-lumi btn-sm">Sản phẩm</a>
<a href="../cart.php" class="btn btn-lumi btn-sm">
Giỏ hàng (<?= (int)$so_sp_gio ?>)
</a>
</div>

</div>
</div>
</header>

<main class="container py-5">

<div class="mb-4">
<a href="products.php" class="text-decoration-none" style="color:#a83263">
← Quay lại danh sách sản phẩm
</a>
</div>

<div class="detail-card">

<div class="row g-4">

<div class="col-md-6">

<?php
$img = trim($sp['hinh_anh'] ?? '');
?>

<?php if ($img !== ''): ?>

<img src="../assets/images/<?= e($img) ?>"
     class="product-img"
     alt="<?= e($sp['ten_san_pham']) ?>"
     onerror="this.onerror=null;this.src='../assets/images/no-image.png';">

<?php else: ?>

<div class="product-img d-flex align-items-center justify-content-center text-muted"
     style="height:350px">
Chưa có hình ảnh
</div>

<?php endif; ?>

</div>

<div class="col-md-6">

<h2 style="color:#a83263;font-weight:bold">
<?= e($sp['ten_san_pham']) ?>
</h2>

<div class="price mt-3">
<?= number_format((float)$sp['gia'],0,',','.') ?> đ
</div>

<hr>

<p>
<strong>Tình trạng:</strong>

<?php if ((int)$sp['so_luong'] > 0): ?>

<span class="text-success">
Còn hàng (<?= (int)$sp['so_luong'] ?>)
</span>

<?php else: ?>

<span class="text-danger">Hết hàng</span>

<?php endif; ?>

</p>

<div class="mt-4">

<h5 class="fw-bold">Mô tả sản phẩm</h5>

<div class="text-muted" style="white-space:pre-line">
<?= e($sp['mo_ta'] ?? 'Chưa có mô tả sản phẩm.') ?>
</div>

</div>

<?php if ((int)$sp['so_luong'] > 0): ?>

<form action="../cart.php" method="POST" class="mt-4">

<input type="hidden" name="action" value="add">

<input type="hidden"
       name="san_pham_id"
       value="<?= (int)$sp['id'] ?>">

<label class="form-label fw-bold">
Số lượng
</label>

<input type="number"
       name="so_luong"
       class="form-control mb-3"
       value="1"
       min="1"
       max="<?= (int)$sp['so_luong'] ?>"
       required
       style="max-width:150px">

<button type="submit" class="btn btn-lumi btn-lg">
Thêm vào giỏ hàng
</button>

<a href="../cart.php" class="btn btn-outline-lumi btn-lg">
Xem giỏ hàng
</a>

</form>

<?php else: ?>

<div class="alert alert-danger mt-4">
Sản phẩm hiện đã hết hàng.
</div>

<?php endif; ?>

</div>

</div>

</div>

</main>

<footer>
<h5>LUMI BEAUTY</h5>
<p class="mb-0">Chăm sóc sắc đẹp - Tỏa sáng mỗi ngày</p>
</footer>

</body>
</html>
