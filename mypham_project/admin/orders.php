
<?php
require_once __DIR__ . '/auth.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['csrf_admin_orders'])) {
    $_SESSION['csrf_admin_orders'] = bin2hex(random_bytes(32));
}

$thong_bao = '';
$loai_thong_bao = 'success';

$trang_thai_hop_le = [
    'cho_xac_nhan',
    'da_xac_nhan',
    'dang_giao',
    'hoan_thanh',
    'da_huy'
];

$ten_trang_thai = [
    'cho_xac_nhan' => 'Chờ xác nhận',
    'da_xac_nhan' => 'Đã xác nhận',
    'dang_giao' => 'Đang giao',
    'hoan_thanh' => 'Hoàn thành',
    'da_huy' => 'Đã hủy'
];


// XỬ LÝ CẬP NHẬT ĐƠN HÀNG
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = isset($_POST['don_hang_id']) && is_scalar($_POST['don_hang_id'])
        ? (int)$_POST['don_hang_id']
        : 0;

    $trang_thai_moi = isset($_POST['trang_thai']) && is_string($_POST['trang_thai'])
        ? $_POST['trang_thai']
        : '';

    $csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (
        $csrfToken === '' ||
        !isset($_SESSION['csrf_admin_orders']) ||
        !hash_equals($_SESSION['csrf_admin_orders'], $csrfToken)
    ) {
        $thong_bao = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
        $loai_thong_bao = 'danger';

    } elseif (
        $id <= 0 ||
        !in_array($trang_thai_moi, $trang_thai_hop_le, true)
    ) {
        $thong_bao = 'Thông tin cập nhật không hợp lệ.';
        $loai_thong_bao = 'danger';

    } else {

        $da_bat_dau_giao_dich = false;

        try {
            $conn->begin_transaction();
            $da_bat_dau_giao_dich = true;

            // 1. Khóa đơn hàng để tránh hai nhân viên xử lý cùng lúc
            $stmt = $conn->prepare(
                "SELECT id, trang_thai, kho_da_xu_ly
                 FROM don_hang
                 WHERE id = ?
                 FOR UPDATE"
            );

            $stmt->bind_param("i", $id);
            $stmt->execute();

            $dh = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$dh) {
                throw new Exception('Không tìm thấy đơn hàng.');
            }

            $trang_thai_cu = $dh['trang_thai'];
            $kho_da_xu_ly = (int)$dh['kho_da_xu_ly'];

            // 2. Không cho phép cập nhật đơn đã kết thúc
            if (
                $trang_thai_cu === 'hoan_thanh' ||
                $trang_thai_cu === 'da_huy'
            ) {
                throw new Exception(
                    'Đơn hàng đã kết thúc, không thể cập nhật.'
                );
            }

            // 3. Kiểm tra luồng chuyển trạng thái
            $luong_hop_le = [
                'cho_xac_nhan' => [
                    'da_xac_nhan',
                    'da_huy'
                ],
                'da_xac_nhan' => [
                    'dang_giao',
                    'da_huy'
                ],
                'dang_giao' => [
                    'hoan_thanh'
                ]
            ];

            if (
                !in_array(
                    $trang_thai_moi,
                    $luong_hop_le[$trang_thai_cu] ?? [],
                    true
                )
            ) {
                throw new Exception(
                    'Không thể chuyển từ trạng thái hiện tại sang trạng thái đã chọn.'
                );
            }

            // 4. Khi xác nhận đơn: kiểm tra và trừ kho
            if (
                $trang_thai_moi === 'da_xac_nhan' &&
                $kho_da_xu_ly === 0
            ) {

                $stmt = $conn->prepare(
                    "SELECT san_pham_id, so_luong
                     FROM chi_tiet_don_hang
                     WHERE don_hang_id = ?
                     FOR UPDATE"
                );

                $stmt->bind_param("i", $id);
                $stmt->execute();

                $chi_tiet = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();

                if (empty($chi_tiet)) {
                    throw new Exception(
                        'Đơn hàng không có sản phẩm để xử lý.'
                    );
                }

                foreach ($chi_tiet as $ct) {

                    $san_pham_id = (int)$ct['san_pham_id'];
                    $so_luong = (int)$ct['so_luong'];

                    if ($san_pham_id <= 0 || $so_luong <= 0) {
                        throw new Exception(
                            'Chi tiết sản phẩm trong đơn hàng không hợp lệ.'
                        );
                    }

                    // Khóa sản phẩm và kiểm tra tồn kho
                    $stmt = $conn->prepare(
                        "SELECT so_luong
                         FROM san_pham
                         WHERE id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param("i", $san_pham_id);
                    $stmt->execute();

                    $san_pham = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (!$san_pham) {
                        throw new Exception(
                            'Không tìm thấy sản phẩm có mã #' . $san_pham_id
                        );
                    }

                    if ((int)$san_pham['so_luong'] < $so_luong) {
                        throw new Exception(
                            'Sản phẩm #' . $san_pham_id .
                            ' không đủ số lượng trong kho.'
                        );
                    }

                    // Trừ kho, đồng thời kiểm tra điều kiện tồn kho
                    $stmt = $conn->prepare(
                        "UPDATE san_pham
                         SET so_luong = so_luong - ?
                         WHERE id = ?
                         AND so_luong >= ?"
                    );

                    $stmt->bind_param(
                        "iii",
                        $so_luong,
                        $san_pham_id,
                        $so_luong
                    );

                    $stmt->execute();

                    if ($stmt->affected_rows !== 1) {
                        $stmt->close();

                        throw new Exception(
                            'Không thể cập nhật tồn kho sản phẩm #' .
                            $san_pham_id
                        );
                    }

                    $stmt->close();
                }

                // Đánh dấu kho đã được xử lý
                $kho_da_xu_ly = 1;
            }

            // 5. Khi hủy đơn: hoàn kho nếu trước đó đã trừ kho
            if ($trang_thai_moi === 'da_huy') {

                if ($kho_da_xu_ly === 1) {

                    $stmt = $conn->prepare(
                        "SELECT san_pham_id, so_luong
                         FROM chi_tiet_don_hang
                         WHERE don_hang_id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param("i", $id);
                    $stmt->execute();

                    $chi_tiet = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $stmt->close();

                    foreach ($chi_tiet as $ct) {

                        $san_pham_id = (int)$ct['san_pham_id'];
                        $so_luong = (int)$ct['so_luong'];

                        if ($san_pham_id <= 0 || $so_luong <= 0) {
                            throw new Exception(
                                'Chi tiết sản phẩm không hợp lệ khi hoàn kho.'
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
                                'Không thể hoàn kho sản phẩm #' .
                                $san_pham_id
                            );
                        }

                        $stmt->close();
                    }
                }

                // Đánh dấu kho không còn được giữ cho đơn này
                $kho_da_xu_ly = 0;
            }

            // 6. Cập nhật trạng thái và tình trạng xử lý kho
            $stmt = $conn->prepare(
                "UPDATE don_hang
                 SET trang_thai = ?,
                     kho_da_xu_ly = ?
                 WHERE id = ?"
            );

            $stmt->bind_param(
                "sii",
                $trang_thai_moi,
                $kho_da_xu_ly,
                $id
            );

            $stmt->execute();
            $stmt->close();

            // 7. Hoàn tất toàn bộ giao dịch
            $conn->commit();
            $da_bat_dau_giao_dich = false;

            $thong_bao = 'Cập nhật đơn hàng và tồn kho thành công.';
            $loai_thong_bao = 'success';

        } catch (Throwable $ex) {

            if ($da_bat_dau_giao_dich) {
                $conn->rollback();
            }

            $thong_bao = $ex->getMessage();
            $loai_thong_bao = 'danger';
        }
    }
}

// TÌM KIẾM VÀ LỌC ĐƠN HÀNG
$tu_khoa = isset($_GET['tu_khoa']) && is_string($_GET['tu_khoa'])
    ? trim($_GET['tu_khoa'])
    : '';

$loc_trang_thai = isset($_GET['trang_thai']) && is_string($_GET['trang_thai'])
    ? $_GET['trang_thai']
    : '';

$sql = "SELECT *
        FROM don_hang
        WHERE 1=1";

$params = [];
$types = '';

if ($tu_khoa !== '' && ctype_digit($tu_khoa)) {
    $sql .= " AND id = ?";
    $params[] = (int)$tu_khoa;
    $types .= 'i';
}

if (
    in_array($loc_trang_thai, $trang_thai_hop_le, true)
) {
    $sql .= " AND trang_thai = ?";
    $params[] = $loc_trang_thai;
    $types .= 's';
}

$sql .= " ORDER BY ngay_dat DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$don_hangs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Quản lý đơn hàng - LUMI BEAUTY</title>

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

        .card {
            border: none;
            border-radius: 14px;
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
            Quản lý đơn hàng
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

    <div class="card shadow-sm p-4 mb-4">

        <form method="GET" class="row g-3">

            <div class="col-md-5">

                <input
                    type="text"
                    name="tu_khoa"
                    class="form-control"
                    placeholder="Nhập mã đơn hàng"
                    value="<?= e($tu_khoa) ?>"
                >

            </div>

            <div class="col-md-4">

                <select name="trang_thai" class="form-select">

                    <option value="">Tất cả trạng thái</option>

                    <?php foreach ($ten_trang_thai as $key => $value): ?>

                        <option
                            value="<?= e($key) ?>"
                            <?= $loc_trang_thai === $key ? 'selected' : '' ?>
                        >
                            <?= e($value) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="col-md-3">

                <button class="btn btn-danger w-100">
                    Tìm kiếm
                </button>

            </div>

        </form>

    </div>

    <div class="card shadow-sm p-3">

        <div class="table-responsive">

            <table class="table table-bordered table-hover align-middle">

                <thead>
                    <tr>
                        <th>Mã đơn</th>
                        <th>Người nhận</th>
                        <th>Số điện thoại</th>
                        <th>Địa chỉ</th>
                        <th>Tổng tiền</th>
                        <th>Ngày đặt</th>
                        <th>Trạng thái</th>
                        <th>Cập nhật</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($don_hangs)): ?>

                    <tr>
                        <td colspan="8" class="text-center">
                            Không có đơn hàng.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($don_hangs as $dh): ?>

                        <tr>

                            <td>
                                #<?= (int)$dh['id'] ?>
                            </td>

                            <td>
                                <?= e($dh['ho_ten_nguoi_nhan']) ?>
                            </td>

                            <td>
                                <?= e($dh['so_dien_thoai']) ?>
                            </td>

                            <td>
                                <?= e($dh['dia_chi']) ?>
                            </td>

                            <td>
                                <?= number_format(
                                    $dh['tong_tien'],
                                    0,
                                    ',',
                                    '.'
                                ) ?> đ
                            </td>

                            <td>
                                <?= e($dh['ngay_dat']) ?>
                            </td>

                            <td>
                                <?= e(
                                    $ten_trang_thai[$dh['trang_thai']]
                                    ?? $dh['trang_thai']
                                ) ?>
                            </td>

                            <td>

                                <?php if (
                                    in_array(
                                        $dh['trang_thai'],
                                        ['cho_xac_nhan', 'da_xac_nhan', 'dang_giao'],
                                        true
                                    )
                                ): ?>

                                    <form method="POST">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_admin_orders']) ?>"
                                        >

                                        <input
                                            type="hidden"
                                            name="don_hang_id"
                                            value="<?= (int)$dh['id'] ?>"
                                        >

                                        <select
                                            name="trang_thai"
                                            class="form-select form-select-sm mb-2"
                                            required
                                        >

                                            <?php
                                            $lua_chon = [
                                                'cho_xac_nhan' => ['da_xac_nhan', 'da_huy'],
                                                'da_xac_nhan' => ['dang_giao', 'da_huy'],
                                                'dang_giao' => ['hoan_thanh']
                                            ];
                                            ?>

                                            <?php foreach (
                                                $lua_chon[$dh['trang_thai']] ?? []
                                                as $key
                                            ): ?>

                                                <option value="<?= e($key) ?>">
                                                    <?= e($ten_trang_thai[$key]) ?>
                                                </option>

                                            <?php endforeach; ?>

                                        </select>

                                        <button
                                            type="submit"
                                            class="btn btn-danger btn-sm w-100"
                                        >
                                            Cập nhật
                                        </button>

                                    </form>

                                <?php else: ?>

                                    <span class="text-muted">
                                        Đã kết thúc
                                    </span>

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
