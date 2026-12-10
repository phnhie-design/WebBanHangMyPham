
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
// Lấy điểm đánh giá trung bình và số lượt đánh giá hợp lệ
$sqlRating = "
    SELECT COUNT(*) AS tong_danh_gia,
           COALESCE(AVG(dg.so_sao), 0) AS diem_trung_binh
    FROM danh_gia_san_pham dg
    WHERE dg.san_pham_id = ?
      AND EXISTS (
          SELECT 1
          FROM don_hang dh
          WHERE dh.id = dg.don_hang_id
            AND dh.nguoi_dung_id = dg.nguoi_dung_id
            AND dh.trang_thai = 'hoan_thanh'
            AND EXISTS (
                SELECT 1
                FROM chi_tiet_don_hang ct
                WHERE ct.don_hang_id = dh.id
                  AND ct.san_pham_id = dg.san_pham_id
            )
      )
";

$stmtRating = $conn->prepare($sqlRating);
$stmtRating->bind_param("i", $id);
$stmtRating->execute();
$ratingInfo = $stmtRating->get_result()->fetch_assoc();
$stmtRating->close();

$tongDanhGia = (int)($ratingInfo['tong_danh_gia'] ?? 0);
$diemTrungBinh = (float)($ratingInfo['diem_trung_binh'] ?? 0);

// Lấy danh sách đánh giá hợp lệ
$sqlReviews = "
    SELECT dg.so_sao, dg.noi_dung, dg.ngay_tao
    FROM danh_gia_san_pham dg
    WHERE dg.san_pham_id = ?
      AND EXISTS (
          SELECT 1
          FROM don_hang dh
          WHERE dh.id = dg.don_hang_id
            AND dh.nguoi_dung_id = dg.nguoi_dung_id
            AND dh.trang_thai = 'hoan_thanh'
            AND EXISTS (
                SELECT 1
                FROM chi_tiet_don_hang ct
                WHERE ct.don_hang_id = dh.id
                  AND ct.san_pham_id = dg.san_pham_id
            )
      )
    ORDER BY dg.ngay_tao DESC
";

$stmtReviews = $conn->prepare($sqlReviews);
$stmtReviews->bind_param("i", $id);
$stmtReviews->execute();
$reviews = $stmtReviews->get_result();

// DÁN ĐOẠN PHP LẤY ĐÁNH GIÁ Ở ĐÂY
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
.review-section {
    background: white;
    border: 1px solid #f1dce5;
    border-radius: 18px;
    padding: 30px;
    margin-top: 30px;
}

.review-summary {
    background: #fff0f6;
    border-radius: 15px;
    padding: 22px;
}

.review-score {
    color: #a83263;
    font-size: 38px;
    font-weight: bold;
}

.review-stars {
    color: #f4b400;
    letter-spacing: 3px;
    font-size: 19px;
}

.review-item {
    border-bottom: 1px solid #f1dce5;
    padding: 20px 0;
}

.review-item:last-child {
    border-bottom: none;
}

.review-date {
    color: #999;
    font-size: 13px;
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
<!-- PHẦN ĐÁNH GIÁ SẢN PHẨM -->
<section class="review-section">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
        <div>
            <h3 class="fw-bold mb-1" style="color:#a83263">
                Đánh giá sản phẩm
            </h3>
            <p class="text-muted mb-0">
                Chia sẻ cảm nhận của bạn về sản phẩm
            </p>
        </div>

        <span class="badge rounded-pill px-3 py-2"
              style="background:#fff0f6;color:#a83263;font-size:14px">
            <?= $tongDanhGia ?> đánh giá
        </span>
    </div>

    <div class="review-summary mb-4">
        <div class="row align-items-center">

            <div class="col-md-4 text-center">
                <div class="review-score">
                    <?= number_format($diemTrungBinh, 1) ?>/5
                </div>

                <div class="review-stars">
                    <?php
                    for ($i = 1; $i <= 5; $i++) {
                        echo $i <= round($diemTrungBinh) ? '★' : '☆';
                    }
                    ?>
                </div>

                <div class="text-muted mt-2">
                    Điểm đánh giá trung bình
                </div>
            </div>

            <div class="col-md-8 mt-3 mt-md-0">
                <h6 class="fw-bold" style="color:#a83263">
                    Cảm nhận từ khách hàng
                </h6>

                <p class="text-muted mb-0">
                    Đánh giá được hiển thị sau khi đơn hàng hoàn thành
                    và khách hàng đã nhận sản phẩm.
                </p>
            </div>

        </div>
    </div>

    <?php if ($tongDanhGia > 0): ?>

        <?php while ($review = $reviews->fetch_assoc()): ?>

            <div class="review-item">

                <div class="d-flex justify-content-between flex-wrap gap-2">

                    <div>
                        <strong style="color:#a83263">
                            Khách hàng đã mua
                        </strong>

                        <div class="review-stars mt-1">
                            <?php
                            for ($i = 1; $i <= 5; $i++) {
                                echo $i <= (int)$review['so_sao'] ? '★' : '☆';
                            }
                            ?>
                        </div>
                    </div>

                    <div class="review-date">
                        <?= e(date(
                            'd/m/Y',
                            strtotime($review['ngay_tao'])
                        )) ?>
                    </div>

                </div>

                <p class="mt-3 mb-0" style="white-space:pre-line">
                    <?= e($review['noi_dung']) ?>
                </p>

                <div class="mt-2">
                    <span class="badge"
                          style="background:#e8f7ee;color:#198754">
                        <i class="bi bi-patch-check-fill"></i>
                        Đã mua và nhận hàng
                    </span>
                </div>

            </div>

        <?php endwhile; ?>

    <?php else: ?>

        <div class="text-center py-5">
            <div style="font-size:45px;color:#e8a6bf">☆</div>

            <h5 class="fw-bold mt-2">
                Chưa có đánh giá nào
            </h5>

            <p class="text-muted mb-0">
                Hãy là khách hàng đầu tiên chia sẻ cảm nhận về sản phẩm này!
            </p>
        </div>

    <?php endif; ?>

</section>
</main>

<footer>
<h5>LUMI BEAUTY</h5>
<p class="mb-0">Chăm sóc sắc đẹp - Tỏa sáng mỗi ngày</p>
</footer>

</body>
</html>
