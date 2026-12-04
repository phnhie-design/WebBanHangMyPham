
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/includes/db.php';

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

// Kiểm tra đăng nhập
if (!isset($_SESSION['nguoi_dung_id'])) {
    header('Location: login.php');
    exit;
}

// Kiểm tra đơn hàng vừa đặt
if (empty($_SESSION['don_hang_moi'])) {
    header('Location: index.php');
    exit;
}

$id = (int)$_SESSION['don_hang_moi'];
$user_id = (int)$_SESSION['nguoi_dung_id'];

// Lấy thông tin đơn hàng của đúng khách hàng
$stmt = $conn->prepare(
    "SELECT
        id,
        ho_ten_nguoi_nhan,
        so_dien_thoai,
        dia_chi,
        tong_tien,
        tien_giam,
        ma_khuyen_mai_ap_dung,
        phuong_thuc_thanh_toan,
        trang_thai,
        ngay_dat
     FROM don_hang
     WHERE id = ? AND nguoi_dung_id = ?
     LIMIT 1"
);

$stmt->bind_param("ii", $id, $user_id);
$stmt->execute();

$don_hang = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$don_hang) {
    unset($_SESSION['don_hang_moi']);
    header('Location: index.php');
    exit;
}

// Lấy chi tiết sản phẩm của đơn hàng
$stmt = $conn->prepare(
    "SELECT
        ten_san_pham,
        gia,
        so_luong,
        thanh_tien
     FROM chi_tiet_don_hang
     WHERE don_hang_id = ?"
);

$stmt->bind_param("i", $id);
$stmt->execute();

$chi_tiet = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

// Chỉ xóa session sau khi đã lấy đầy đủ dữ liệu
unset($_SESSION['don_hang_moi']);

// Trạng thái đơn hàng
$trang_thai_text = [
    'cho_xac_nhan' => 'Chờ xác nhận',
    'da_xac_nhan' => 'Đã xác nhận',
    'dang_giao' => 'Đang giao hàng',
    'hoan_thanh' => 'Hoàn thành',
    'da_huy' => 'Đã hủy'
];

$trang_thai = $don_hang['trang_thai'];

$ten_trang_thai = $trang_thai_text[$trang_thai]
    ?? 'Không xác định';

// Phương thức thanh toán
$phuong_thuc_text = [
    'cod' => 'Thanh toán khi nhận hàng (COD)',
    'chuyen_khoan' => 'Chuyển khoản ngân hàng'
];

$phuong_thuc = $phuong_thuc_text[
    $don_hang['phuong_thuc_thanh_toan']
] ?? $don_hang['phuong_thuc_thanh_toan'];

$tong_tien = (float)$don_hang['tong_tien'];
$tien_giam = (float)$don_hang['tien_giam'];

// Tổng tiền sau giảm = tổng tiền thực tế khách phải trả
$tong_tien_ban_dau = $tong_tien + $tien_giam;
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Đặt hàng thành công - LUMI BEAUTY</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <style>
        body {
            background: #fdf5f8;
        }

        .lumi {
            color: #a83263;
        }

        .btn-lumi {
            background: #a83263;
            color: white;
            border: none;
        }

        .btn-lumi:hover {
            background: #87244e;
            color: white;
        }

        .success-icon {
            width: 75px;
            height: 75px;
            background: #e7f7ed;
            color: #198754;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 40px;
            margin: 0 auto 20px;
        }

        .card {
            border: none;
            border-radius: 16px;
        }

        .info-label {
            color: #777;
        }

        .total {
            font-size: 22px;
            font-weight: bold;
        }
    </style>
</head>

<body>

<div class="container py-5">

    <div class="card shadow-sm p-4 p-md-5">

        <!-- THÔNG BÁO THÀNH CÔNG -->
        <div class="text-center">

            <div class="success-icon">
                ✓
            </div>

            <h2 class="lumi">
                Đặt hàng thành công!
            </h2>

            <p class="text-muted mt-3">
                Cảm ơn bạn đã mua hàng tại LUMI BEAUTY.
                Đơn hàng của bạn đã được ghi nhận.
            </p>

            <h5 class="mt-4">
                Mã đơn hàng:
                <span class="lumi">
                    #<?= (int)$don_hang['id'] ?>
                </span>
            </h5>

        </div>

        <hr class="my-4">

        <!-- THÔNG TIN GIAO HÀNG -->
        <h5 class="lumi mb-3">
            Thông tin nhận hàng
        </h5>

        <div class="row g-3">

            <div class="col-md-6">
                <div class="info-label">Người nhận</div>
                <strong>
                    <?= e($don_hang['ho_ten_nguoi_nhan']) ?>
                </strong>
            </div>

            <div class="col-md-6">
                <div class="info-label">Số điện thoại</div>
                <strong>
                    <?= e($don_hang['so_dien_thoai']) ?>
                </strong>
            </div>

            <div class="col-12">
                <div class="info-label">Địa chỉ giao hàng</div>
                <strong>
                    <?= e($don_hang['dia_chi']) ?>
                </strong>
            </div>

            <div class="col-md-6">
                <div class="info-label">Phương thức thanh toán</div>
                <strong>
                    <?= e($phuong_thuc) ?>
                </strong>
            </div>

            <div class="col-md-6">
                <div class="info-label">Ngày đặt hàng</div>
                <strong>
                    <?= e($don_hang['ngay_dat']) ?>
                </strong>
            </div>

            <div class="col-md-6">
                <div class="info-label">Trạng thái đơn hàng</div>
                <strong class="text-warning">
                    <?= e($ten_trang_thai) ?>
                </strong>
            </div>

            <?php if (!empty($don_hang['ma_khuyen_mai_ap_dung'])): ?>
                <div class="col-md-6">
                    <div class="info-label">Mã khuyến mãi</div>
                    <strong class="text-success">
                        <?= e($don_hang['ma_khuyen_mai_ap_dung']) ?>
                    </strong>
                </div>
            <?php endif; ?>

        </div>

        <hr class="my-4">

        <!-- CHI TIẾT ĐƠN HÀNG -->
        <h5 class="lumi mb-3">
            Chi tiết đơn hàng
        </h5>

        <?php if (!empty($chi_tiet)): ?>

            <?php foreach ($chi_tiet as $sp): ?>

                <div class="d-flex justify-content-between align-items-center mb-3">

                    <div>
                        <strong>
                            <?= e($sp['ten_san_pham']) ?>
                        </strong>

                        <div class="text-muted small">
                            <?= number_format($sp['gia'], 0, ',', '.') ?> đ
                            ×
                            <?= (int)$sp['so_luong'] ?>
                        </div>
                    </div>

                    <strong>
                        <?= number_format($sp['thanh_tien'], 0, ',', '.') ?> đ
                    </strong>

                </div>

            <?php endforeach; ?>

        <?php else: ?>

            <p class="text-muted">
                Không có thông tin chi tiết sản phẩm.
            </p>

        <?php endif; ?>

        <hr class="my-3">

        <!-- TỔNG TIỀN -->
        <div class="d-flex justify-content-between mb-2">
            <span>Tổng tiền sản phẩm</span>

            <span>
                <?= number_format(
                    $tong_tien_ban_dau,
                    0,
                    ',',
                    '.'
                ) ?> đ
            </span>
        </div>

        <div class="d-flex justify-content-between mb-2">
            <span>Tiền giảm giá</span>

            <span class="text-success">
                -<?= number_format(
                    $tien_giam,
                    0,
                    ',',
                    '.'
                ) ?> đ
            </span>
        </div>

        <hr>

        <div class="d-flex justify-content-between align-items-center">

            <strong>
                Khách cần thanh toán
            </strong>

            <strong class="lumi total">
                <?= number_format(
                    $tong_tien,
                    0,
                    ',',
                    '.'
                ) ?> đ
            </strong>

        </div>

        <!-- NÚT ĐIỀU HƯỚNG -->
        <div class="text-center mt-4">

            <a
                href="my_orders.php"
                class="btn btn-lumi px-4 py-2 me-2"
            >
                Xem đơn hàng
            </a>

            <a
                href="index.php"
                class="btn btn-outline-secondary px-4 py-2"
            >
                Tiếp tục mua sắm
            </a>

        </div>

    </div>

</div>

</body>
</html>
