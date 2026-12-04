
<?php
require_once __DIR__ . '/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['csrf_promotions'])) {
    $_SESSION['csrf_promotions'] = bin2hex(random_bytes(32));
}

$thong_bao = '';
$loai_thong_bao = 'success';

$loai_giam_hop_le = ['phan_tram', 'tien_mat'];

$id_sua = (int)($_GET['edit'] ?? 0);
$khuyen_mai_sua = null;

// Lấy dữ liệu khuyến mãi cần sửa
if ($id_sua > 0) {
    $stmt = $conn->prepare(
        "SELECT * FROM khuyen_mai WHERE id = ?"
    );

    $stmt->bind_param("i", $id_sua);
    $stmt->execute();

    $khuyen_mai_sua = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$khuyen_mai_sua) {
        $id_sua = 0;
    }
}

// XỬ LÝ THÊM / SỬA / NGỪNG KHUYẾN MÃI
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_promotions'],
            $_POST['csrf_token']
        )
    ) {
        $thong_bao = 'Phiên làm việc không hợp lệ.';
        $loai_thong_bao = 'danger';

    } else {

        $hanh_dong = $_POST['hanh_dong'] ?? '';

        try {

            // NGỪNG HOẠT ĐỘNG
            if ($hanh_dong === 'ngung') {

                $id = (int)($_POST['id'] ?? 0);

                if ($id <= 0) {
                    throw new Exception('Mã khuyến mãi không hợp lệ.');
                }

                $stmt = $conn->prepare(
                    "UPDATE khuyen_mai
                     SET trang_thai = 'ngung_hoat_dong'
                     WHERE id = ?"
                );

                $stmt->bind_param("i", $id);
                $stmt->execute();

                if ($stmt->affected_rows >= 0) {
                    $thong_bao = 'Đã ngừng chương trình khuyến mãi.';
                }

                $stmt->close();

            // THÊM HOẶC CẬP NHẬT
            } elseif (
                $hanh_dong === 'them' ||
                $hanh_dong === 'sua'
            ) {

                $id = (int)($_POST['id'] ?? 0);

                $ten = trim($_POST['ten_khuyen_mai'] ?? '');
                $ma = strtoupper(trim($_POST['ma_khuyen_mai'] ?? ''));
                $mo_ta = trim($_POST['mo_ta'] ?? '');

                $loai = $_POST['loai_giam'] ?? '';

                $gia_tri = (float)($_POST['gia_tri'] ?? 0);
                $don_toi_thieu = (float)($_POST['don_hang_toi_thieu'] ?? 0);

                $ngay_bat_dau = $_POST['ngay_bat_dau'] ?? '';
                $ngay_ket_thuc = $_POST['ngay_ket_thuc'] ?? '';

                $trang_thai = $_POST['trang_thai'] ?? 'hoat_dong';

                if ($ten === '') {
                    throw new Exception('Vui lòng nhập tên khuyến mãi.');
                }

                if (
                    mb_strlen($ten) > 150 ||
                    mb_strlen($ma) > 50
                ) {
                    throw new Exception('Tên hoặc mã khuyến mãi quá dài.');
                }

                if (
                    $ma !== '' &&
                    !preg_match('/^[A-Z0-9_-]+$/', $ma)
                ) {
                    throw new Exception(
                        'Mã khuyến mãi chỉ được chứa chữ, số, dấu gạch ngang và gạch dưới.'
                    );
                }

                if (!in_array($loai, $loai_giam_hop_le, true)) {
                    throw new Exception('Loại giảm giá không hợp lệ.');
                }

                if ($gia_tri <= 0 || $don_toi_thieu < 0) {
                    throw new Exception('Giá trị giảm hoặc đơn tối thiểu không hợp lệ.');
                }

                if ($loai === 'phan_tram' && $gia_tri > 100) {
                    throw new Exception('Giảm theo phần trăm không được vượt quá 100%.');
                }

                if (
                    !in_array(
                        $trang_thai,
                        ['hoat_dong', 'ngung_hoat_dong'],
                        true
                    )
                ) {
                    throw new Exception('Trạng thái không hợp lệ.');
                }

                if ($ngay_bat_dau === '' || $ngay_ket_thuc === '') {
                    throw new Exception('Vui lòng chọn thời gian khuyến mãi.');
                }

                $bat_dau = strtotime($ngay_bat_dau);
                $ket_thuc = strtotime($ngay_ket_thuc);

                if (!$bat_dau || !$ket_thuc || $ket_thuc <= $bat_dau) {
                    throw new Exception('Ngày kết thúc phải sau ngày bắt đầu.');
                }

                $ngay_bat_dau_sql = date('Y-m-d H:i:s', $bat_dau);
                $ngay_ket_thuc_sql = date('Y-m-d H:i:s', $ket_thuc);

                // Kiểm tra mã khuyến mãi trùng
                if ($ma !== '') {

                    if ($hanh_dong === 'sua') {

                        $stmt = $conn->prepare(
                            "SELECT id
                             FROM khuyen_mai
                             WHERE ma_khuyen_mai = ?
                             AND id <> ?
                             LIMIT 1"
                        );

                        $stmt->bind_param("si", $ma, $id);

                    } else {

                        $stmt = $conn->prepare(
                            "SELECT id
                             FROM khuyen_mai
                             WHERE ma_khuyen_mai = ?
                             LIMIT 1"
                        );

                        $stmt->bind_param("s", $ma);
                    }

                    $stmt->execute();
                    $trung_ma = $stmt->get_result()->num_rows > 0;
                    $stmt->close();

                    if ($trung_ma) {
                        throw new Exception('Mã khuyến mãi đã tồn tại.');
                    }
                }

                // CẬP NHẬT
                if ($hanh_dong === 'sua') {

                    if ($id <= 0) {
                        throw new Exception('ID khuyến mãi không hợp lệ.');
                    }

                    $stmt = $conn->prepare(
                        "UPDATE khuyen_mai SET
                            ten_khuyen_mai = ?,
                            ma_khuyen_mai = NULLIF(?, ''),
                            mo_ta = NULLIF(?, ''),
                            loai_giam = ?,
                            gia_tri = ?,
                            don_hang_toi_thieu = ?,
                            ngay_bat_dau = ?,
                            ngay_ket_thuc = ?,
                            trang_thai = ?
                         WHERE id = ?"
                    );

                    $stmt->bind_param(
                        "ssssddsssi",
                        $ten,
                        $ma,
                        $mo_ta,
                        $loai,
                        $gia_tri,
                        $don_toi_thieu,
                        $ngay_bat_dau_sql,
                        $ngay_ket_thuc_sql,
                        $trang_thai,
                        $id
                    );

                    $stmt->execute();
                    $stmt->close();

                    $thong_bao = 'Cập nhật khuyến mãi thành công.';

                // THÊM MỚI
                } else {

                    $stmt = $conn->prepare(
                        "INSERT INTO khuyen_mai (
                            ten_khuyen_mai,
                            ma_khuyen_mai,
                            mo_ta,
                            loai_giam,
                            gia_tri,
                            don_hang_toi_thieu,
                            ngay_bat_dau,
                            ngay_ket_thuc,
                            trang_thai
                        )
                        VALUES (
                            ?, NULLIF(?, ''), NULLIF(?, ''),
                            ?, ?, ?, ?, ?, ?
                        )"
                    );

                    $stmt->bind_param(
                        "ssssddsss",
                        $ten,
                        $ma,
                        $mo_ta,
                        $loai,
                        $gia_tri,
                        $don_toi_thieu,
                        $ngay_bat_dau_sql,
                        $ngay_ket_thuc_sql,
                        $trang_thai
                    );

                    $stmt->execute();
                    $stmt->close();

                    $thong_bao = 'Thêm khuyến mãi thành công.';
                }

                $id_sua = 0;
                $khuyen_mai_sua = null;

            } else {
                throw new Exception('Thao tác không hợp lệ.');
            }

        } catch (Throwable $ex) {

            $thong_bao = $ex->getMessage();
            $loai_thong_bao = 'danger';
        }
    }
}

// Lấy lại dữ liệu sau khi thêm hoặc sửa
if ($id_sua > 0 && !$khuyen_mai_sua) {

    $stmt = $conn->prepare(
        "SELECT * FROM khuyen_mai WHERE id = ?"
    );

    $stmt->bind_param("i", $id_sua);
    $stmt->execute();

    $khuyen_mai_sua = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Lấy danh sách khuyến mãi
$stmt = $conn->prepare(
    "SELECT *
     FROM khuyen_mai
     ORDER BY ngay_tao DESC"
);

$stmt->execute();

$danh_sach = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

function dinhDangNgay($value) {
    return date('Y-m-d\TH:i', strtotime($value));
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Quản lý khuyến mãi - LUMI BEAUTY</title>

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
        }

        .btn-lumi:hover {
            background: #87244e;
            color: white;
        }

        .card {
            border: none;
            border-radius: 14px;
        }

        .table th {
            background: #a83263;
            color: white;
            white-space: nowrap;
        }
    </style>

</head>

<body>

<div class="container-fluid p-4">

    <div class="d-flex justify-content-between align-items-center mb-4">

        <h2 class="lumi">
            Quản lý khuyến mãi
        </h2>

        <a href="dashboard.php" class="btn btn-outline-secondary">
            Quay lại trang quản trị
        </a>

    </div>

    <?php if ($thong_bao !== ''): ?>

        <div class="alert alert-<?= e($loai_thong_bao) ?>">
            <?= e($thong_bao) ?>
        </div>

    <?php endif; ?>

    <!-- FORM THÊM / SỬA -->
    <div class="card shadow-sm p-4 mb-4">

        <h4 class="lumi mb-3">
            <?= $khuyen_mai_sua ? 'Cập nhật khuyến mãi' : 'Thêm khuyến mãi mới' ?>
        </h4>

        <form method="POST">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= e($_SESSION['csrf_promotions']) ?>"
            >

            <input
                type="hidden"
                name="hanh_dong"
                value="<?= $khuyen_mai_sua ? 'sua' : 'them' ?>"
            >

            <input
                type="hidden"
                name="id"
                value="<?= (int)($khuyen_mai_sua['id'] ?? 0) ?>"
            >

            <div class="row g-3">

                <div class="col-md-6">

                    <label class="form-label">
                        Tên chương trình khuyến mãi
                    </label>

                    <input
                        type="text"
                        name="ten_khuyen_mai"
                        class="form-control"
                        maxlength="150"
                        required
                        value="<?= e($khuyen_mai_sua['ten_khuyen_mai'] ?? '') ?>"
                    >

                </div>

                <div class="col-md-6">

                    <label class="form-label">
                        Mã khuyến mãi
                    </label>

                    <input
                        type="text"
                        name="ma_khuyen_mai"
                        class="form-control"
                        maxlength="50"
                        placeholder="Ví dụ: LUMI20"
                        value="<?= e($khuyen_mai_sua['ma_khuyen_mai'] ?? '') ?>"
                    >

                </div>

                <div class="col-md-12">

                    <label class="form-label">
                        Mô tả
                    </label>

                    <textarea
                        name="mo_ta"
                        class="form-control"
                        rows="2"
                    ><?= e($khuyen_mai_sua['mo_ta'] ?? '') ?></textarea>

                </div>

                <div class="col-md-4">

                    <label class="form-label">
                        Loại giảm giá
                    </label>

                    <select name="loai_giam" class="form-select" required>

                        <option
                            value="phan_tram"
                            <?= ($khuyen_mai_sua['loai_giam'] ?? '') === 'phan_tram' ? 'selected' : '' ?>
                        >
                            Giảm theo phần trăm
                        </option>

                        <option
                            value="tien_mat"
                            <?= ($khuyen_mai_sua['loai_giam'] ?? '') === 'tien_mat' ? 'selected' : '' ?>
                        >
                            Giảm số tiền cố định
                        </option>

                    </select>

                </div>

                <div class="col-md-4">

                    <label class="form-label">
                        Giá trị giảm
                    </label>

                    <input
                        type="number"
                        name="gia_tri"
                        class="form-control"
                        min="0.01"
                        step="0.01"
                        required
                        value="<?= e($khuyen_mai_sua['gia_tri'] ?? '') ?>"
                    >

                </div>

                <div class="col-md-4">

                    <label class="form-label">
                        Đơn hàng tối thiểu (VNĐ)
                    </label>

                    <input
                        type="number"
                        name="don_hang_toi_thieu"
                        class="form-control"
                        min="0"
                        step="1000"
                        required
                        value="<?= e($khuyen_mai_sua['don_hang_toi_thieu'] ?? '0') ?>"
                    >

                </div>

                <div class="col-md-4">

                    <label class="form-label">
                        Ngày bắt đầu
                    </label>

                    <input
                        type="datetime-local"
                        name="ngay_bat_dau"
                        class="form-control"
                        required
                        value="<?= $khuyen_mai_sua ? e(dinhDangNgay($khuyen_mai_sua['ngay_bat_dau'])) : '' ?>"
                    >

                </div>

                <div class="col-md-4">

                    <label class="form-label">
                        Ngày kết thúc
                    </label>

                    <input
                        type="datetime-local"
                        name="ngay_ket_thuc"
                        class="form-control"
                        required
                        value="<?= $khuyen_mai_sua ? e(dinhDangNgay($khuyen_mai_sua['ngay_ket_thuc'])) : '' ?>"
                    >

                </div>

                <div class="col-md-4">

                    <label class="form-label">
                        Trạng thái
                    </label>

                    <select name="trang_thai" class="form-select">

                        <option
                            value="hoat_dong"
                            <?= ($khuyen_mai_sua['trang_thai'] ?? 'hoat_dong') === 'hoat_dong' ? 'selected' : '' ?>
                        >
                            Hoạt động
                        </option>

                        <option
                            value="ngung_hoat_dong"
                            <?= ($khuyen_mai_sua['trang_thai'] ?? '') === 'ngung_hoat_dong' ? 'selected' : '' ?>
                        >
                            Ngừng hoạt động
                        </option>

                    </select>

                </div>

            </div>

            <div class="mt-4">

                <button type="submit" class="btn btn-lumi">
                    <?= $khuyen_mai_sua ? 'Lưu thay đổi' : 'Thêm khuyến mãi' ?>
                </button>

                <?php if ($khuyen_mai_sua): ?>

                    <a href="promotions.php" class="btn btn-outline-secondary">
                        Hủy sửa
                    </a>

                <?php endif; ?>

            </div>

        </form>

    </div>

    <!-- DANH SÁCH KHUYẾN MÃI -->
    <div class="card shadow-sm p-3">

        <h4 class="lumi mb-3">
            Danh sách chương trình khuyến mãi
        </h4>

        <div class="table-responsive">

            <table class="table table-bordered table-hover align-middle">

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Tên khuyến mãi</th>
                        <th>Mã giảm giá</th>
                        <th>Loại giảm</th>
                        <th>Giá trị</th>
                        <th>Đơn tối thiểu</th>
                        <th>Ngày bắt đầu</th>
                        <th>Ngày kết thúc</th>
                        <th>Trạng thái</th>
                        <th>Thao tác</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (empty($danh_sach)): ?>

                    <tr>
                        <td colspan="10" class="text-center">
                            Chưa có chương trình khuyến mãi.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($danh_sach as $km): ?>

                        <tr>

                            <td>
                                <?= (int)$km['id'] ?>
                            </td>

                            <td>
                                <?= e($km['ten_khuyen_mai']) ?>
                            </td>

                            <td>
                                <?= e($km['ma_khuyen_mai'] ?? '') ?>
                            </td>

                            <td>
                                <?= $km['loai_giam'] === 'phan_tram'
                                    ? 'Phần trăm'
                                    : 'Tiền cố định' ?>
                            </td>

                            <td>
                                <?= number_format($km['gia_tri'], 0, ',', '.') ?>
                                <?= $km['loai_giam'] === 'phan_tram' ? '%' : 'đ' ?>
                            </td>

                            <td>
                                <?= number_format(
                                    $km['don_hang_toi_thieu'],
                                    0,
                                    ',',
                                    '.'
                                ) ?> đ
                            </td>

                            <td>
                                <?= e($km['ngay_bat_dau']) ?>
                            </td>

                            <td>
                                <?= e($km['ngay_ket_thuc']) ?>
                            </td>

                            <td>

                                <?php if ($km['trang_thai'] === 'hoat_dong'): ?>

                                    <span class="badge bg-success">
                                        Hoạt động
                                    </span>

                                <?php else: ?>

                                    <span class="badge bg-secondary">
                                        Ngừng hoạt động
                                    </span>

                                <?php endif; ?>

                            </td>

                            <td>

                                <a
                                    href="promotions.php?edit=<?= (int)$km['id'] ?>"
                                    class="btn btn-warning btn-sm mb-1"
                                >
                                    Sửa
                                </a>

                                <?php if ($km['trang_thai'] === 'hoat_dong'): ?>

                                    <form method="POST" class="d-inline">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_promotions']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="hanh_dong"
                                            value="ngung"
                                        >

                                        <input
                                            type="hidden"
                                            name="id"
                                            value="<?= (int)$km['id'] ?>"
                                        >

                                        <button
                                            type="submit"
                                            class="btn btn-danger btn-sm"
                                            onclick="return confirm('Bạn có chắc muốn ngừng chương trình này?')"
                                        >
                                            Ngừng
                                        </button>

                                    </form>

                                <?php endif; ?>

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
