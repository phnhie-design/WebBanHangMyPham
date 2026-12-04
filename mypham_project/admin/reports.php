
<?php
require_once __DIR__ . '/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Bộ lọc thời gian
$tu_ngay = $_GET['tu_ngay'] ?? date('Y-m-01');
$den_ngay = $_GET['den_ngay'] ?? date('Y-m-d');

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

        .stat-card {
            background: white;
            border: none;
            border-radius: 14px;
            padding: 22px;
            height: 100%;
            box-shadow: 0 2px 10px rgba(0,0,0,0.04);
        }

        .stat-number {
            font-size: 25px;
            font-weight: bold;
            color: #a83263;
        }

        .table th {
            background: #a83263;
            color: white;
        }

    </style>

</head>

<body>

<div class="container-fluid p-4">

    <div class="d-flex justify-content-between align-items-center mb-4">

        <h2 class="lumi">
            Báo cáo và thống kê
        </h2>

        <a href="dashboard.php" class="btn btn-outline-secondary">
            Quay lại trang quản trị
        </a>

    </div>

    <!-- BỘ LỌC -->
    <div class="card border-0 shadow-sm p-4 mb-4">

        <form method="GET" class="row g-3 align-items-end">

            <div class="col-md-4">

                <label class="form-label">
                    Từ ngày
                </label>

                <input
                    type="date"
                    name="tu_ngay"
                    class="form-control"
                    value="<?= e($tu_ngay) ?>"
                    required
                >

            </div>

            <div class="col-md-4">

                <label class="form-label">
                    Đến ngày
                </label>

                <input
                    type="date"
                    name="den_ngay"
                    class="form-control"
                    value="<?= e($den_ngay) ?>"
                    required
                >

            </div>

            <div class="col-md-4">

                <button class="btn btn-danger w-100">
                    Xem báo cáo
                </button>

            </div>

        </form>

    </div>

    <!-- DOANH THU -->
    <h4 class="lumi mb-3">
        Tổng quan kinh doanh
    </h4>

    <div class="row g-3 mb-4">

        <div class="col-md-4">

            <div class="stat-card">

                <p class="text-muted mb-2">
                    Doanh thu đơn hoàn thành
                </p>

                <div class="stat-number">
                    <?= tien($doanh_thu['doanh_thu']) ?>
                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="stat-card">

                <p class="text-muted mb-2">
                    Tổng số tiền giảm
                </p>

                <div class="stat-number">
                    <?= tien($doanh_thu['tong_tien_giam']) ?>
                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="stat-card">

                <p class="text-muted mb-2">
                    Tổng số đơn hàng
                </p>

                <div class="stat-number">
                    <?= (int)$don_hang['tong_don'] ?>
                </div>

            </div>

        </div>

    </div>

    <!-- TRẠNG THÁI ĐƠN HÀNG -->
    <h4 class="lumi mb-3">
        Thống kê đơn hàng
    </h4>

    <div class="row g-3 mb-4">

        <?php
        $cac_trang_thai = [
            'don_cho' => 'Chờ xác nhận',
            'don_xac_nhan' => 'Đã xác nhận',
            'don_dang_giao' => 'Đang giao',
            'don_hoan_thanh' => 'Hoàn thành',
            'don_da_huy' => 'Đã hủy'
        ];
        ?>

        <?php foreach ($cac_trang_thai as $key => $label): ?>

            <div class="col-md-4 col-lg">

                <div class="stat-card">

                    <p class="text-muted mb-2">
                        <?= e($label) ?>
                    </p>

                    <div class="stat-number">
                        <?= (int)($don_hang[$key] ?? 0) ?>
                    </div>

                    <small class="text-muted">
                        Đơn hàng
                    </small>

                </div>

            </div>

        <?php endforeach; ?>

    </div>

    <!-- DOANH THU THEO THÁNG -->
    <div class="card border-0 shadow-sm p-4 mb-4">

        <h4 class="lumi mb-3">
            Doanh thu theo tháng
        </h4>

        <div class="table-responsive">

            <table class="table table-bordered table-hover">

                <thead>

                    <tr>
                        <th>Tháng</th>
                        <th>Doanh thu</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (empty($doanh_thu_theo_thang)): ?>

                    <tr>
                        <td colspan="2" class="text-center">
                            Chưa có dữ liệu doanh thu.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($doanh_thu_theo_thang as $thang): ?>

                        <tr>

                            <td>
                                <?= e($thang['thang']) ?>
                            </td>

                            <td class="fw-bold lumi">
                                <?= tien($thang['doanh_thu']) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

    <!-- SẢN PHẨM BÁN CHẠY -->
    <div class="card border-0 shadow-sm p-4">

        <h4 class="lumi mb-3">
            Top 10 sản phẩm bán chạy
        </h4>

        <div class="table-responsive">

            <table class="table table-bordered table-hover">

                <thead>

                    <tr>
                        <th>STT</th>
                        <th>Mã sản phẩm</th>
                        <th>Tên sản phẩm</th>
                        <th>Số lượng bán</th>
                        <th>Giá trị bán</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (empty($san_pham_ban_chay)): ?>

                    <tr>
                        <td colspan="5" class="text-center">
                            Chưa có dữ liệu sản phẩm bán chạy.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($san_pham_ban_chay as $index => $sp): ?>

                        <tr>

                            <td>
                                <?= $index + 1 ?>
                            </td>

                            <td>
                                <?= (int)$sp['san_pham_id'] ?>
                            </td>

                            <td>
                                <?= e($sp['ten_san_pham']) ?>
                            </td>

                            <td>
                                <?= (int)$sp['tong_so_luong'] ?>
                            </td>

                            <td>
                                <?= tien($sp['tong_gia_tri']) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </div>

</div>

</body>
</html>
