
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

// ========================================
// 1. KIỂM TRA ĐĂNG NHẬP
// ========================================

if (!isset($_SESSION['nguoi_dung_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = (int)$_SESSION['nguoi_dung_id'];

// Tạo CSRF token
if (empty($_SESSION['csrf_orders'])) {
    $_SESSION['csrf_orders'] = bin2hex(random_bytes(32));
}

$thong_bao = '';
$loai_thong_bao = 'success';

// ========================================
// 2. XỬ LÝ HỦY ĐƠN HÀNG
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_orders'],
            $_POST['csrf_token']
        )
    ) {
        $thong_bao = 'Phiên làm việc không hợp lệ. Vui lòng thử lại.';
        $loai_thong_bao = 'danger';

    } else {

        $don_hang_id = (int)($_POST['don_hang_id'] ?? 0);

        if ($don_hang_id <= 0) {

            $thong_bao = 'Mã đơn hàng không hợp lệ.';
            $loai_thong_bao = 'danger';

        } else {

            try {

                $conn->begin_transaction();

                // Khóa đơn hàng để tránh xử lý đồng thời
                $stmt = $conn->prepare(
                    "SELECT id, trang_thai, kho_da_xu_ly
                     FROM don_hang
                     WHERE id = ?
                     AND nguoi_dung_id = ?
                     FOR UPDATE"
                );

                $stmt->bind_param(
                    "ii",
                    $don_hang_id,
                    $user_id
                );

                $stmt->execute();

                $don_hang = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$don_hang) {
                    throw new Exception('Không tìm thấy đơn hàng.');
                }

                // Chỉ cho phép hủy đơn đang chờ xác nhận
                if ($don_hang['trang_thai'] !== 'cho_xac_nhan') {
                    throw new Exception(
                        'Chỉ có thể hủy đơn hàng đang chờ xác nhận.'
                    );
                }

                // ========================================
                // HOÀN LẠI SỐ LƯỢNG SẢN PHẨM TRONG KHO
                // ========================================

                if ((int)$don_hang['kho_da_xu_ly'] === 1) {

                    $stmt = $conn->prepare(
                        "SELECT san_pham_id, so_luong
                         FROM chi_tiet_don_hang
                         WHERE don_hang_id = ?"
                    );

                    $stmt->bind_param("i", $don_hang_id);
                    $stmt->execute();

                    $chi_tiet = $stmt->get_result()->fetch_all(
                        MYSQLI_ASSOC
                    );

                    $stmt->close();

                    foreach ($chi_tiet as $ct) {

                        $san_pham_id = (int)$ct['san_pham_id'];
                        $so_luong = (int)$ct['so_luong'];

                        if ($san_pham_id <= 0 || $so_luong <= 0) {
                            throw new Exception(
                                'Thông tin sản phẩm trong đơn hàng không hợp lệ.'
                            );
                        }

                        $stmt = $conn->prepare(
                            "UPDATE san_pham
                             SET so_luong = so_luong + ?
                             WHERE id = ?"
                        );

                        $stmt->bind_param(
                            "ii",
                            $so_luong,
                            $san_pham_id
                        );

                        $stmt->execute();

                        if ($stmt->affected_rows !== 1) {
                            $stmt->close();

                            throw new Exception(
                                'Không thể hoàn lại số lượng sản phẩm trong kho.'
                            );
                        }

                        $stmt->close();
                    }
                }

                // ========================================
                // CẬP NHẬT TRẠNG THÁI ĐƠN HÀNG
                // ========================================

                $stmt = $conn->prepare(
                    "UPDATE don_hang
                     SET trang_thai = 'da_huy',
                         kho_da_xu_ly = 0
                     WHERE id = ?
                     AND nguoi_dung_id = ?
                     AND trang_thai = 'cho_xac_nhan'"
                );

                $stmt->bind_param(
                    "ii",
                    $don_hang_id,
                    $user_id
                );

                $stmt->execute();

                if ($stmt->affected_rows !== 1) {
                    $stmt->close();

                    throw new Exception(
                        'Không thể cập nhật trạng thái đơn hàng.'
                    );
                }

                $stmt->close();

                // Hoàn tất giao dịch
                $conn->commit();

                $thong_bao = 'Hủy đơn hàng thành công. Số lượng sản phẩm đã được hoàn lại kho.';
                $loai_thong_bao = 'success';

            } catch (Throwable $ex) {

                $conn->rollback();

                $thong_bao = $ex->getMessage();
                $loai_thong_bao = 'danger';
            }
        }
    }
}

// ========================================
// 3. LỌC TRẠNG THÁI ĐƠN HÀNG
// ========================================

$trang_thai_loc = $_GET['trang_thai'] ?? '';

$cac_trang_thai = [
    'cho_xac_nhan',
    'da_xac_nhan',
    'dang_giao',
    'hoan_thanh',
    'da_huy'
];

if (!in_array($trang_thai_loc, $cac_trang_thai, true)) {
    $trang_thai_loc = '';
}

// ========================================
// 4. LẤY DANH SÁCH ĐƠN HÀNG
// ========================================

if ($trang_thai_loc !== '') {

    $stmt = $conn->prepare(
        "SELECT *
         FROM don_hang
         WHERE nguoi_dung_id = ?
         AND trang_thai = ?
         ORDER BY ngay_dat DESC"
    );

    $stmt->bind_param(
        "is",
        $user_id,
        $trang_thai_loc
    );

} else {

    $stmt = $conn->prepare(
        "SELECT *
         FROM don_hang
         WHERE nguoi_dung_id = ?
         ORDER BY ngay_dat DESC"
    );

    $stmt->bind_param("i", $user_id);
}

$stmt->execute();

$don_hangs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// ========================================
// 5. LẤY CHI TIẾT SẢN PHẨM TỪNG ĐƠN HÀNG
// ========================================

$chi_tiet_don_hang = [];

$stmt = $conn->prepare(
    "SELECT
        don_hang_id,
        ten_san_pham,
        gia,
        so_luong,
        thanh_tien
     FROM chi_tiet_don_hang
     WHERE don_hang_id = ?
     ORDER BY id ASC"
);

foreach ($don_hangs as $dh) {

    $id_dh = (int)$dh['id'];

    $stmt->bind_param("i", $id_dh);
    $stmt->execute();

    $chi_tiet_don_hang[$id_dh] =
        $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$stmt->close();

// ========================================
// 6. HÀM HIỂN THỊ TRẠNG THÁI
// ========================================

function tenTrangThai($status) {

    $map = [
        'cho_xac_nhan' => 'Chờ xác nhận',
        'da_xac_nhan' => 'Đã xác nhận',
        'dang_giao' => 'Đang giao hàng',
        'hoan_thanh' => 'Hoàn thành',
        'da_huy' => 'Đã hủy'
    ];

    return $map[$status] ?? $status;
}

function mauTrangThai($status) {

    $map = [
        'cho_xac_nhan' => 'warning',
        'da_xac_nhan' => 'info',
        'dang_giao' => 'primary',
        'hoan_thanh' => 'success',
        'da_huy' => 'danger'
    ];

    return $map[$status] ?? 'secondary';
}

?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Đơn hàng của tôi - LUMI BEAUTY</title>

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

        .order-card {
            border: none;
            border-radius: 14px;
            margin-bottom: 20px;
        }

        .order-title {
            font-weight: bold;
            color: #a83263;
        }

        .product-row {
            border-bottom: 1px solid #eee;
            padding: 10px 0;
        }

        .total-price {
            color: #a83263;
            font-size: 20px;
            font-weight: bold;
        }

        .filter-active {
            background: #a83263;
            color: white;
            border-color: #a83263;
        }

    </style>

</head>

<body>

<div class="container py-5">

    <!-- TIÊU ĐỀ -->
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <h2 class="lumi">
            Đơn hàng của tôi
        </h2>

        <a href="index.php" class="btn btn-outline-secondary">
            Tiếp tục mua sắm
        </a>

    </div>

    <!-- THÔNG BÁO -->
    <?php if ($thong_bao !== ''): ?>

        <div class="alert alert-<?= e($loai_thong_bao) ?>">
            <?= e($thong_bao) ?>
        </div>

    <?php endif; ?>

    <!-- BỘ LỌC -->
    <div class="mb-4 d-flex flex-wrap gap-2">

        <a
            href="my_orders.php"
            class="btn btn-sm <?= $trang_thai_loc === '' ? 'filter-active' : 'btn-outline-secondary' ?>"
        >
            Tất cả
        </a>

        <?php foreach ($cac_trang_thai as $status): ?>

            <a
                href="?trang_thai=<?= e($status) ?>"
                class="btn btn-sm <?= $trang_thai_loc === $status ? 'filter-active' : 'btn-outline-secondary' ?>"
            >
                <?= e(tenTrangThai($status)) ?>
            </a>

        <?php endforeach; ?>

    </div>

    <!-- DANH SÁCH ĐƠN HÀNG -->
    <?php if (empty($don_hangs)): ?>

        <div class="alert alert-info">
            Bạn chưa có đơn hàng nào trong mục này.
        </div>

    <?php else: ?>

        <?php foreach ($don_hangs as $dh): ?>

            <?php
                $id_dh = (int)$dh['id'];

                $chi_tiet = $chi_tiet_don_hang[$id_dh] ?? [];

                $tong_tien = (float)$dh['tong_tien'];
                $tien_giam = (float)($dh['tien_giam'] ?? 0);

                $tong_tien_ban_dau = $tong_tien + $tien_giam;

                $ma_khuyen_mai = $dh['ma_khuyen_mai_ap_dung'] ?? '';
            ?>

            <div class="card order-card shadow-sm p-4">

                <!-- THÔNG TIN ĐƠN HÀNG -->
                <div class="d-flex justify-content-between flex-wrap gap-2">

                    <div>

                        <h5 class="order-title">
                            Đơn hàng #<?= $id_dh ?>
                        </h5>

                        <small class="text-muted">
                            Ngày đặt:
                            <?= e($dh['ngay_dat']) ?>
                        </small>

                    </div>

                    <div>

                        <span class="badge bg-<?= e(mauTrangThai($dh['trang_thai'])) ?>">
                            <?= e(tenTrangThai($dh['trang_thai'])) ?>
                        </span>

                    </div>

                </div>

                <hr>

                <!-- THÔNG TIN NGƯỜI NHẬN -->
                <h6 class="lumi mb-3">
                    Thông tin nhận hàng
                </h6>

                <p>
                    <strong>Người nhận:</strong>
                    <?= e($dh['ho_ten_nguoi_nhan']) ?>
                </p>

                <p>
                    <strong>Số điện thoại:</strong>
                    <?= e($dh['so_dien_thoai']) ?>
                </p>

                <p>
                    <strong>Địa chỉ:</strong>
                    <?= e($dh['dia_chi']) ?>
                </p>

                <p>
                    <strong>Thanh toán:</strong>

                    <?= $dh['phuong_thuc_thanh_toan'] === 'cod'
                        ? 'Thanh toán khi nhận hàng (COD)'
                        : 'Chuyển khoản ngân hàng' ?>
                </p>

                <!-- CHI TIẾT SẢN PHẨM -->
                <hr>

                <h6 class="lumi mb-2">
                    Sản phẩm đã đặt
                </h6>

                <?php if (!empty($chi_tiet)): ?>

                    <?php foreach ($chi_tiet as $ct): ?>

                        <div class="d-flex justify-content-between align-items-center product-row">

                            <div>

                                <strong>
                                    <?= e($ct['ten_san_pham']) ?>
                                </strong>

                                <div class="small text-muted">

                                    <?= number_format(
                                        $ct['gia'],
                                        0,
                                        ',',
                                        '.'
                                    ) ?> đ

                                    × <?= (int)$ct['so_luong'] ?>

                                </div>

                            </div>

                            <strong>
                                <?= number_format(
                                    $ct['thanh_tien'],
                                    0,
                                    ',',
                                    '.'
                                ) ?> đ
                            </strong>

                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <p class="text-muted">
                        Không có thông tin sản phẩm.
                    </p>

                <?php endif; ?>

                <!-- TỔNG TIỀN -->
                <hr>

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

                    <span>Mã khuyến mãi</span>

                    <span class="text-success">
                        <?= $ma_khuyen_mai !== ''
                            ? e($ma_khuyen_mai)
                            : 'Không sử dụng' ?>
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

                    <strong>Khách cần thanh toán</strong>

                    <strong class="total-price">
                        <?= number_format(
                            $tong_tien,
                            0,
                            ',',
                            '.'
                        ) ?> đ
                    </strong>

                </div>

                <!-- NÚT HỦY ĐƠN -->
                <?php if ($dh['trang_thai'] === 'cho_xac_nhan'): ?>

                    <form
                        method="POST"
                        class="mt-3"
                        onsubmit="return confirm('Bạn có chắc chắn muốn hủy đơn hàng này không?');"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_orders']) ?>"
                        >

                        <input
                            type="hidden"
                            name="don_hang_id"
                            value="<?= $id_dh ?>"
                        >

                        <button
                            type="submit"
                            class="btn btn-outline-danger btn-sm"
                        >
                            Hủy đơn hàng
                        </button>

                    </form>

                <?php endif; ?>

            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

</body>
</html>
