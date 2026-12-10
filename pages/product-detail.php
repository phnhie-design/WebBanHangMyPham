<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!isset($_SESSION['gio_hang']) || !is_array($_SESSION['gio_hang'])) {
    $_SESSION['gio_hang'] = [];
}

// Token bảo vệ thao tác thêm sản phẩm vào giỏ hàng.
if (empty($_SESSION['csrf_cart'])) {
    $_SESSION['csrf_cart'] = bin2hex(random_bytes(32));
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$id = $id ? (int)$id : 0;

if ($id <= 0) {
    http_response_code(404);
    exit('Đường dẫn sản phẩm không hợp lệ.');
}

/*
 * Lấy đầy đủ thông tin sản phẩm.
 * gia vẫn được giữ để tương thích với giỏ hàng/đơn hàng hiện tại.
 */
$sqlProduct = "
    SELECT
        id, ten_san_pham, danh_muc_id, gia,
        gia_goc, gia_khuyen_mai,
        so_luong, mo_ta, hinh_anh,
        thuong_hieu, dung_tich, xuat_xu,
        thanh_phan, cong_dung, huong_dan_su_dung, loai_da
    FROM san_pham
    WHERE id = ?
      AND trang_thai IN ('dang_ban', 'hoat_dong')
    LIMIT 1
";

$stmt = $conn->prepare($sqlProduct);
if (!$stmt) {
    http_response_code(500);
    exit('Không thể tải thông tin sản phẩm. Vui lòng thử lại sau.');
}

$stmt->bind_param('i', $id);
$stmt->execute();
$sp = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$sp) {
    http_response_code(404);
    exit('Sản phẩm không tồn tại hoặc đã ngừng bán.');
}

$so_sp_gio = array_sum(array_map('intval', $_SESSION['gio_hang']));

/* Xác định giá bán thực tế và mức giảm giá. */
$giaHienTai = (float)($sp['gia'] ?? 0);
$giaGoc = (float)($sp['gia_goc'] ?? 0);
$giaKhuyenMai = (float)($sp['gia_khuyen_mai'] ?? 0);

$coKhuyenMai = (
    $giaKhuyenMai > 0 &&
    $giaGoc > 0 &&
    $giaKhuyenMai < $giaGoc
);

if ($coKhuyenMai) {
    $giaHienTai = $giaKhuyenMai;
} elseif ($giaHienTai <= 0 && $giaGoc > 0) {
    $giaHienTai = $giaGoc;
}

$phanTramGiam = $coKhuyenMai
    ? (int)round((1 - ($giaKhuyenMai / $giaGoc)) * 100)
    : 0;

/* Đường dẫn ảnh: hỗ trợ URL đầy đủ và đường dẫn tương đối trong assets/images. */
$img = trim((string)($sp['hinh_anh'] ?? ''));
if ($img === '') {
    $imageUrl = '../assets/images/no-image.png';
} elseif (preg_match('~^https?://~i', $img)) {
    $imageUrl = $img;
} else {
    $img = ltrim(str_replace('\\', '/', $img), '/');
    if (strpos($img, 'assets/images/') === 0) {
        $imageUrl = '../' . $img;
    } else {
        $imageUrl = '../assets/images/' . $img;
    }
}

/* Điểm và danh sách đánh giá đã mua hàng, đơn hàng hoàn thành. */
$tongDanhGia = 0;
$diemTrungBinh = 0;
$reviews = [];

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
if ($stmtRating) {
    $stmtRating->bind_param('i', $id);
    $stmtRating->execute();
    $ratingInfo = $stmtRating->get_result()->fetch_assoc() ?: [];
    $tongDanhGia = (int)($ratingInfo['tong_danh_gia'] ?? 0);
    $diemTrungBinh = (float)($ratingInfo['diem_trung_binh'] ?? 0);
    $stmtRating->close();
}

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
if ($stmtReviews) {
    $stmtReviews->bind_param('i', $id);
    $stmtReviews->execute();
    $reviewResult = $stmtReviews->get_result();
    while ($row = $reviewResult->fetch_assoc()) {
        $reviews[] = $row;
    }
    $stmtReviews->close();
}

function hienThiThongTin($value) {
    $value = trim((string)($value ?? ''));
    return $value !== '' ? nl2br(e($value)) : '<span class="text-muted">Đang cập nhật</span>';
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($sp['ten_san_pham']) ?> - LUMI BEAUTY</title>
<meta name="description" content="<?= e(mb_substr(strip_tags((string)($sp['mo_ta'] ?? '')), 0, 155, 'UTF-8')) ?>">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
:root{--lumi:#a83263;--lumi-dark:#85254c;--lumi-soft:#fff0f6;--lumi-line:#f1dce5;--lumi-gold:#c99b45}
*{box-sizing:border-box}
body{background:linear-gradient(180deg,#fff8fb 0%,#fff 45%,#fff8fb 100%);font-family:Arial,sans-serif;color:#44343b}
.site-header{background:rgba(255,255,255,.96);border-bottom:1px solid var(--lumi-line);box-shadow:0 5px 22px rgba(168,50,99,.05)}
.logo{color:var(--lumi);font-size:27px;font-weight:800;letter-spacing:1.5px;text-decoration:none}
.logo small{display:block;font-size:9px;letter-spacing:3px;color:#b78b9d;text-align:center}
.btn-lumi{background:var(--lumi);color:#fff;border:1px solid var(--lumi);font-weight:700}
.btn-lumi:hover{background:var(--lumi-dark);border-color:var(--lumi-dark);color:#fff}
.btn-outline-lumi{color:var(--lumi);border:1px solid var(--lumi);font-weight:600}
.btn-outline-lumi:hover{background:var(--lumi);color:#fff}
.breadcrumb-lumi a{color:var(--lumi);text-decoration:none}
.detail-card,.info-card,.review-section{background:#fff;border:1px solid var(--lumi-line);border-radius:22px;box-shadow:0 12px 35px rgba(122,44,76,.06)}
.detail-card{padding:clamp(18px,3vw,36px)}
.product-image-frame{position:relative;background:radial-gradient(circle at 50% 35%,#fff 0,#fff4f8 72%);border:1px solid #f8e5ed;border-radius:19px;min-height:350px;display:flex;align-items:center;justify-content:center;padding:18px;overflow:hidden}
.product-img{width:100%;height:440px;max-height:58vh;object-fit:contain}
.discount-badge{position:absolute;top:16px;left:16px;background:#c73568;color:#fff;border-radius:30px;padding:8px 13px;font-weight:800;box-shadow:0 5px 14px #c7356840}
.product-brand{color:#a8798e;font-size:12px;font-weight:800;letter-spacing:2px;text-transform:uppercase}
.product-title{font-size:clamp(24px,3vw,34px);font-weight:800;color:#71304c;line-height:1.3}
.price-current{font-size:32px;font-weight:800;color:var(--lumi)}
.price-old{font-size:17px;color:#999;text-decoration:line-through}
.promo-note{color:#b33b68;font-size:13px;font-weight:600}
.meta-pill{display:inline-flex;align-items:center;gap:6px;background:#fff4f8;border:1px solid #f7e1ea;color:#8e4967;border-radius:30px;padding:7px 11px;font-size:13px;margin:4px 4px 4px 0}
.section-title{color:#77334f;font-size:21px;font-weight:800}
.info-table{width:100%;border-collapse:collapse}
.info-table tr{border-bottom:1px solid #f5e8ee}
.info-table tr:last-child{border-bottom:0}
.info-table th{width:34%;padding:13px 10px 13px 0;color:#8e6275;font-weight:700;vertical-align:top}
.info-table td{padding:13px 0;color:#51434a;line-height:1.7}
.info-card,.review-section{padding:26px;margin-top:24px}
.review-summary{background:var(--lumi-soft);border-radius:17px;padding:22px}
.review-score{font-size:40px;font-weight:800;color:var(--lumi)}
.review-stars{color:#e5aa32;letter-spacing:3px;font-size:19px}
.review-item{padding:20px 0;border-bottom:1px solid #f2e4eb}
.review-item:last-child{border-bottom:0}
.review-date{color:#999;font-size:13px}
.quantity-input{max-width:130px;border:1px solid #e8c9d7;border-radius:10px;padding:10px}
footer{background:#7f2e50;color:#fff;padding:30px 15px;margin-top:55px;text-align:center}
@media(max-width:767px){.product-img{height:330px}.product-image-frame{min-height:280px}.detail-card{padding:16px}.price-current{font-size:27px}.info-card,.review-section{padding:19px}}
</style>
</head>
<body>

<header class="site-header py-3">
    <div class="container d-flex justify-content-between align-items-center flex-wrap gap-3">
        <a href="../index.php" class="logo">LUMI BEAUTY<small>YOUR BEAUTY DESTINATION</small></a>
        <nav class="d-flex gap-2 flex-wrap">
            <a href="../index.php" class="btn btn-outline-lumi btn-sm"><i class="bi bi-house-door me-1"></i>Trang chủ</a>
            <a href="products.php" class="btn btn-outline-lumi btn-sm"><i class="bi bi-grid me-1"></i>Sản phẩm</a>
            <a href="../cart.php" class="btn btn-lumi btn-sm"><i class="bi bi-bag me-1"></i>Giỏ hàng (<?= (int)$so_sp_gio ?>)</a>
        </nav>
    </div>
</header>

<main class="container py-4 py-lg-5">
    <div class="breadcrumb-lumi mb-4 small">
        <a href="../index.php">Trang chủ</a>
        <span class="text-muted mx-2">/</span>
        <a href="products.php">Sản phẩm</a>
        <span class="text-muted mx-2">/</span>
        <span class="text-secondary"><?= e($sp['ten_san_pham']) ?></span>
    </div>

    <section class="detail-card">
        <div class="row g-4 g-lg-5 align-items-start">
            <div class="col-lg-6">
                <div class="product-image-frame">
                    <?php if ($coKhuyenMai): ?>
                        <span class="discount-badge">-<?= $phanTramGiam ?>%</span>
                    <?php endif; ?>
                    <img src="<?= e($imageUrl) ?>"
                         class="product-img"
                         alt="<?= e($sp['ten_san_pham']) ?>"
                         onerror="this.onerror=null;this.src='../assets/images/no-image.png';">
                </div>
            </div>

            <div class="col-lg-6">
                <?php if (!empty($sp['thuong_hieu'])): ?>
                    <div class="product-brand mb-2"><?= e($sp['thuong_hieu']) ?></div>
                <?php else: ?>
                    <div class="product-brand mb-2">LUMI BEAUTY COLLECTION</div>
                <?php endif; ?>

                <h1 class="product-title"><?= e($sp['ten_san_pham']) ?></h1>

                <div class="d-flex align-items-center flex-wrap gap-2 mt-3">
                    <span class="price-current"><?= number_format($giaHienTai, 0, ',', '.') ?> đ</span>
                    <?php if ($coKhuyenMai): ?>
                        <span class="price-old"><?= number_format($giaGoc, 0, ',', '.') ?> đ</span>
                        <span class="badge rounded-pill text-bg-danger">Tiết kiệm <?= number_format($giaGoc - $giaKhuyenMai, 0, ',', '.') ?> đ</span>
                    <?php endif; ?>
                </div>
                <?php if ($coKhuyenMai): ?>
                    <div class="promo-note mt-1"><i class="bi bi-stars me-1"></i>Giá ưu đãi đang được áp dụng cho sản phẩm này.</div>
                <?php endif; ?>

                <div class="mt-3">
                    <span class="meta-pill"><i class="bi bi-star-fill" style="color:#e5aa32"></i><?= number_format($diemTrungBinh, 1) ?>/5 (<?= $tongDanhGia ?> đánh giá)</span>
                    <?php if ((int)$sp['so_luong'] > 0): ?>
                        <span class="meta-pill text-success"><i class="bi bi-check-circle-fill"></i>Còn hàng: <?= (int)$sp['so_luong'] ?></span>
                    <?php else: ?>
                        <span class="meta-pill text-danger"><i class="bi bi-x-circle-fill"></i>Tạm hết hàng</span>
                    <?php endif; ?>
                </div>

                <?php if (!empty($sp['mo_ta'])): ?>
                    <div class="mt-4">
                        <h2 class="section-title">Giới thiệu sản phẩm</h2>
                        <div class="text-secondary" style="white-space:pre-line;line-height:1.8"><?= e($sp['mo_ta']) ?></div>
                    </div>
                <?php endif; ?>

                <?php if ((int)$sp['so_luong'] > 0): ?>
                    <form action="../cart.php" method="POST" class="mt-4">
                        <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_cart']) ?>">
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="san_pham_id" value="<?= (int)$sp['id'] ?>">
                        <label for="so_luong" class="form-label fw-bold">Chọn số lượng</label>
                        <div class="d-flex align-items-center flex-wrap gap-3">
                            <input id="so_luong" type="number" name="so_luong" class="quantity-input"
                                   value="1" min="1" max="<?= (int)$sp['so_luong'] ?>" required>
                            <button type="submit" class="btn btn-lumi btn-lg">
                                <i class="bi bi-bag-plus me-2"></i>Thêm vào giỏ hàng
                            </button>
                            <a href="../cart.php" class="btn btn-outline-lumi btn-lg">Xem giỏ hàng</a>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="alert alert-danger mt-4 mb-0">Sản phẩm hiện đã hết hàng. Bạn vui lòng quay lại sau.</div>
                <?php endif; ?>

                <div class="mt-4 small text-muted">
                    <i class="bi bi-shield-check me-1" style="color:#a83263"></i>
                    Thông tin sản phẩm được cung cấp để khách hàng tham khảo trước khi đặt mua.
                </div>
            </div>
        </div>
    </section>

    <section class="info-card">
        <h2 class="section-title mb-3"><i class="bi bi-card-list me-2"></i>Thông tin chi tiết sản phẩm</h2>
        <table class="info-table">
            <tr><th>Thương hiệu</th><td><?= hienThiThongTin($sp['thuong_hieu'] ?? '') ?></td></tr>
            <tr><th>Dung tích / Phân loại</th><td><?= hienThiThongTin($sp['dung_tich'] ?? '') ?></td></tr>
            <tr><th>Xuất xứ</th><td><?= hienThiThongTin($sp['xuat_xu'] ?? '') ?></td></tr>
            <tr><th>Loại da phù hợp</th><td><?= hienThiThongTin($sp['loai_da'] ?? '') ?></td></tr>
            <tr><th>Thành phần</th><td><?= hienThiThongTin($sp['thanh_phan'] ?? '') ?></td></tr>
            <tr><th>Công dụng</th><td><?= hienThiThongTin($sp['cong_dung'] ?? '') ?></td></tr>
            <tr><th>Hướng dẫn sử dụng</th><td><?= hienThiThongTin($sp['huong_dan_su_dung'] ?? '') ?></td></tr>
        </table>
    </section>

    <section class="review-section">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
            <div>
                <h2 class="section-title mb-1">Đánh giá sản phẩm</h2>
                <p class="text-muted mb-0">Cảm nhận từ khách hàng đã mua và nhận sản phẩm.</p>
            </div>
            <span class="badge rounded-pill px-3 py-2" style="background:#fff0f6;color:#a83263;font-size:14px">
                <?= $tongDanhGia ?> đánh giá
            </span>
        </div>

        <div class="review-summary mb-3">
            <div class="row align-items-center">
                <div class="col-md-4 text-center">
                    <div class="review-score"><?= number_format($diemTrungBinh, 1) ?>/5</div>
                    <div class="review-stars">
                        <?php for ($i = 1; $i <= 5; $i++): ?>
                            <?= $i <= round($diemTrungBinh) ? '★' : '☆' ?>
                        <?php endfor; ?>
                    </div>
                    <div class="text-muted mt-2">Điểm đánh giá trung bình</div>
                </div>
                <div class="col-md-8 mt-3 mt-md-0">
                    <strong style="color:#a83263">Đánh giá đã xác thực</strong>
                    <p class="text-muted mb-0 mt-1">Chỉ hiển thị đánh giá gắn với đơn hàng đã hoàn thành và có sản phẩm tương ứng.</p>
                </div>
            </div>
        </div>

        <?php if ($reviews): ?>
            <?php foreach ($reviews as $review): ?>
                <article class="review-item">
                    <div class="d-flex justify-content-between flex-wrap gap-2">
                        <div>
                            <strong style="color:#a83263">Khách hàng đã mua</strong>
                            <div class="review-stars mt-1">
                                <?php for ($i = 1; $i <= 5; $i++): ?>
                                    <?= $i <= (int)$review['so_sao'] ? '★' : '☆' ?>
                                <?php endfor; ?>
                            </div>
                        </div>
                        <time class="review-date">
                            <?= !empty($review['ngay_tao']) ? e(date('d/m/Y', strtotime($review['ngay_tao']))) : '' ?>
                        </time>
                    </div>
                    <?php if (trim((string)($review['noi_dung'] ?? '')) !== ''): ?>
                        <p class="mt-3 mb-2" style="white-space:pre-line"><?= e($review['noi_dung']) ?></p>
                    <?php endif; ?>
                    <span class="badge" style="background:#e8f7ee;color:#198754">
                        <i class="bi bi-patch-check-fill me-1"></i>Đã mua và nhận hàng
                    </span>
                </article>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="text-center py-5">
                <div style="font-size:45px;color:#e8a6bf">☆</div>
                <h3 class="h5 fw-bold mt-2">Chưa có đánh giá nào</h3>
                <p class="text-muted mb-0">Hãy là khách hàng đầu tiên chia sẻ cảm nhận về sản phẩm này!</p>
            </div>
        <?php endif; ?>
    </section>
</main>

<footer>
    <h5 class="fw-bold mb-2">LUMI BEAUTY</h5>
    <p class="mb-0">Chăm sóc sắc đẹp - Tỏa sáng mỗi ngày</p>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
