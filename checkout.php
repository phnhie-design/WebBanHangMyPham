
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/includes/db.php';
$conn->set_charset('utf8mb4');

// Bảo đảm các cột theo dõi thanh toán tồn tại trước khi sử dụng.
$paymentColumns = [
    'payment_status' => "ALTER TABLE don_hang ADD COLUMN payment_status VARCHAR(30) NOT NULL DEFAULT 'cho_thanh_toan'",
    'payment_confirmed_at' => "ALTER TABLE don_hang ADD COLUMN payment_confirmed_at DATETIME NULL DEFAULT NULL"
];
foreach ($paymentColumns as $columnName => $alterSql) {
    $columnCheck = $conn->query("SHOW COLUMNS FROM don_hang LIKE '" . $conn->real_escape_string($columnName) . "'");
    if ($columnCheck && $columnCheck->num_rows === 0) {
        if (!$conn->query($alterSql)) {
            throw new RuntimeException('Không thể khởi tạo cấu trúc thanh toán: ' . $conn->error);
        }
    }
}


function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function money_vn($value) {
    return number_format((float)$value, 0, ',', '.') . '₫';
}

if (empty($_SESSION['csrf_checkout'])) {
    $_SESSION['csrf_checkout'] = bin2hex(random_bytes(32));
}

if (empty($_SESSION['csrf_review'])) {
    $_SESSION['csrf_review'] = bin2hex(random_bytes(32));
}

/* TẠO BẢNG ĐÁNH GIÁ NẾU CHƯA CÓ */
$conn->query("
CREATE TABLE IF NOT EXISTS danh_gia_san_pham (
    id INT AUTO_INCREMENT PRIMARY KEY,
    san_pham_id INT NOT NULL,
    nguoi_dung_id INT NOT NULL,
    don_hang_id INT NOT NULL,
    so_sao TINYINT NOT NULL,
    noi_dung TEXT NOT NULL,
    ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_danhgia_donhang_sanpham
    (don_hang_id, san_pham_id, nguoi_dung_id),
    INDEX idx_danhgia_sanpham (san_pham_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$userId = (int)($_SESSION['nguoi_dung_id'] ?? 0);
$cart = $_SESSION['gio_hang'] ?? [];

$products = [];
$total = 0;
$successOrderId = (int)($_GET['success'] ?? 0);

/* LẤY SẢN PHẨM TỪ ĐƠN HÀNG ĐÃ ĐẶT */
if ($successOrderId > 0 && $userId > 0) {

    $st = $conn->prepare("
        SELECT
            ct.san_pham_id AS id,
            ct.ten_san_pham,
            ct.gia,
            ct.so_luong AS qty,
            sp.hinh_anh,
            sp.mo_ta,
            sp.thanh_phan,
            sp.cong_dung,
            sp.huong_dan_su_dung,
            sp.thuong_hieu,
            sp.dung_tich,
            sp.xuat_xu
        FROM don_hang dh
        INNER JOIN chi_tiet_don_hang ct
            ON ct.don_hang_id = dh.id
        LEFT JOIN san_pham sp
            ON sp.id = ct.san_pham_id
        WHERE dh.id = ? AND dh.nguoi_dung_id = ?
    ");

    if ($st) {
        $st->bind_param('ii', $successOrderId, $userId);
        $st->execute();

        $rs = $st->get_result();

        while ($p = $rs->fetch_assoc()) {
            $p['line_total'] = (float)$p['gia'] * (int)$p['qty'];
            $total += $p['line_total'];
            $products[] = $p;
        }

        $st->close();
    }

} else {

    /* LẤY SẢN PHẨM TỪ GIỎ HÀNG */
    if (!$cart || !is_array($cart)) {
        header('Location: cart.php');
        exit;
    }

    $ids = array_values(array_filter(
        array_map('intval', array_keys($cart)),
        fn($id) => $id > 0
    ));

    if (!$ids) {
        header('Location: cart.php');
        exit;
    }

    $idList = implode(',', $ids);

    $result = $conn->query("
        SELECT
            id, ten_san_pham, gia, so_luong,
            hinh_anh, mo_ta, thanh_phan,
            cong_dung, huong_dan_su_dung,
            thuong_hieu, dung_tich, xuat_xu, trang_thai
        FROM san_pham
        WHERE id IN ($idList)
    ");

    if ($result) {
        while ($p = $result->fetch_assoc()) {

            $pid = (int)$p['id'];
            $qty = (int)($cart[$pid] ?? 0);

            if (
                $p['trang_thai'] !== 'dang_ban' ||
                $qty < 1 ||
                (int)$p['so_luong'] < $qty
            ) {
                unset($_SESSION['gio_hang'][$pid]);
                continue;
            }

            $p['qty'] = $qty;
            $p['line_total'] = (float)$p['gia'] * $qty;

            $total += $p['line_total'];
            $products[] = $p;
        }
    }
}

if (!$products) {
    header('Location: cart.php');
    exit;
}

$notice = '';
$error = '';

/* XỬ LÝ ĐẶT HÀNG */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['form_action'] ?? '') === 'place_order'
) {

    if (
    !isset($_POST['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals(
        $_SESSION['csrf_checkout'],
        $_POST['csrf_token']
    )
) {
        $error = 'Phiên làm việc hết hạn. Vui lòng tải lại trang.';

    } elseif ($userId <= 0) {
        $error = 'Vui lòng đăng nhập trước khi đặt hàng.';

    } else {

        // Chỉ nhận dữ liệu dạng chuỗi để tránh lỗi khi dữ liệu POST không hợp lệ.
        $name = isset($_POST['ho_ten']) && is_string($_POST['ho_ten'])
            ? trim($_POST['ho_ten']) : '';

        $phone = isset($_POST['so_dien_thoai']) && is_string($_POST['so_dien_thoai'])
            ? trim($_POST['so_dien_thoai']) : '';

        $address = isset($_POST['dia_chi']) && is_string($_POST['dia_chi'])
            ? trim($_POST['dia_chi']) : '';

        $payment = isset($_POST['payment']) && is_string($_POST['payment'])
            ? $_POST['payment'] : '';

        $nameLength = function_exists('mb_strlen')
            ? mb_strlen($name, 'UTF-8') : strlen($name);

        $addressLength = function_exists('mb_strlen')
            ? mb_strlen($address, 'UTF-8') : strlen($address);

        // Chỉ cho phép ký tự thường gặp trong số điện thoại.
        $phoneDigits = preg_replace('/\D+/', '', $phone);

        if ($name === '' || $phone === '' || $address === '') {
            $error = 'Vui lòng nhập đầy đủ thông tin nhận hàng.';

        } elseif ($nameLength > 100 || $addressLength > 500) {
            $error = 'Họ tên tối đa 100 ký tự và địa chỉ tối đa 500 ký tự.';

        } elseif (
            !preg_match('/^[0-9+\s().-]+$/', $phone) ||
            strlen($phoneDigits) < 9 ||
            strlen($phoneDigits) > 15
        ) {
            $error = 'Số điện thoại không đúng định dạng. Vui lòng kiểm tra lại.';

        } elseif (!in_array(
            $payment,
            ['COD', 'Chuyển khoản ngân hàng'],
            true
        )) {
            $error = 'Phương thức thanh toán không hợp lệ.';

        } else {

            try {
                $conn->begin_transaction();

                /* KIỂM TRA LẠI SỐ LƯỢNG KHO */
                foreach ($products as $p) {

                    $pid = (int)$p['id'];
                    $qty = (int)$p['qty'];

                    $st = $conn->prepare("
                        SELECT so_luong, trang_thai
                        FROM san_pham
                        WHERE id = ?
                        FOR UPDATE
                    ");

                    $st->bind_param('i', $pid);
                    $st->execute();

                    $fresh = $st->get_result()->fetch_assoc();
                    $st->close();

                    if (
                        !$fresh ||
                        $fresh['trang_thai'] !== 'dang_ban' ||
                        (int)$fresh['so_luong'] < $qty
                    ) {
                        throw new Exception(
                            'Sản phẩm ' . $p['ten_san_pham'] .
                            ' hiện không đủ số lượng.'
                        );
                    }
                }

                /* TẠO ĐƠN HÀNG */
                $st = $conn->prepare("
                    INSERT INTO don_hang (
                        nguoi_dung_id,
                        ho_ten_nguoi_nhan,
                        so_dien_thoai,
                        dia_chi,
                        tong_tien,
                        phuong_thuc_thanh_toan,
                        ma_khuyen_mai_ap_dung,
                        tien_giam,
                        trang_thai,
                        kho_da_xu_ly,
                        payment_status,
                        payment_confirmed_at
                    )
                    VALUES (?, ?, ?, ?, ?, ?, NULL, 0, 'cho_xac_nhan', 0, ?, NULL)
                ");

                $paymentStatus = 'cho_thanh_toan';
                $st->bind_param(
                    'isssdss',
                    $userId,
                    $name,
                    $phone,
                    $address,
                    $total,
                    $payment,
                    $paymentStatus
                );

                $st->execute();
                $orderId = $conn->insert_id;
                $st->close();

                /* LƯU CHI TIẾT ĐƠN HÀNG */
                foreach ($products as $p) {

                    $pid = (int)$p['id'];
                    $pname = $p['ten_san_pham'];
                    $price = (float)$p['gia'];
                    $qty = (int)$p['qty'];
                    $line = $price * $qty;

                    $st = $conn->prepare("
                        INSERT INTO chi_tiet_don_hang (
                            don_hang_id,
                            san_pham_id,
                            ten_san_pham,
                            gia,
                            so_luong,
                            thanh_tien
                        )
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    $st->bind_param(
                        'iisdid',
                        $orderId,
                        $pid,
                        $pname,
                        $price,
                        $qty,
                        $line
                    );

                    $st->execute();
                    $st->close();
                }

                // Tạo thông báo đơn hàng cho khách trong cùng giao dịch.
                $tieuDeThongBao = 'Đặt hàng thành công';
                $noiDungThongBao = 'LUMI BEAUTY đã tiếp nhận đơn hàng #' . $orderId .
                    '. ' . ($payment === 'Chuyển khoản ngân hàng'
                        ? 'Đơn hàng đang chờ cửa hàng kiểm tra thanh toán chuyển khoản.'
                        : 'Bạn sẽ thanh toán khi nhận hàng (COD).');
                $lienKetThongBao = 'my_orders.php';
                $tb = $conn->prepare("INSERT INTO thong_bao (nguoi_dung_id, tieu_de, noi_dung, loai, lien_ket) VALUES (?, ?, ?, 'don_hang', ?)");
                if ($tb) {
                    $tb->bind_param('isss', $userId, $tieuDeThongBao, $noiDungThongBao, $lienKetThongBao);
                    $tb->execute();
                    $tb->close();
                }

                $conn->commit();

                $_SESSION['gio_hang'] = [];

                $_SESSION['checkout_success'] =
                    'Đặt hàng thành công! Mã đơn hàng của bạn là #' .
                    $orderId .
                    '. ' . ($payment === 'Chuyển khoản ngân hàng' ? 'Vui lòng chuyển khoản theo mã QR; cửa hàng sẽ xác nhận sau khi kiểm tra tiền vào.' : 'Đơn hàng đang chờ cửa hàng xác nhận.');

                // Lưu thông tin hiển thị QR sau khi chuyển hướng.
                $_SESSION['checkout_last_order'] = [
                    'order_id' => $orderId,
                    'payment' => $payment,
                    'total' => $total,
                    'status' => 'cho_xac_nhan_thanh_toan'
                ];

                header('Location: checkout.php?success=' . $orderId);
                exit;

            } catch (Throwable $ex) {

                $conn->rollback();
                $error = $ex->getMessage();
            }
        }
    }
}

/* XỬ LÝ ĐÁNH GIÁ SẢN PHẨM */
if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['form_action'] ?? '') === 'send_review'
) {

    if (
    !isset($_POST['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals(
        $_SESSION['csrf_review'],
        $_POST['csrf_token']
    )
) {
        $error = 'Phiên đánh giá không hợp lệ.';

    } elseif ($userId <= 0) {
        $error = 'Bạn cần đăng nhập để đánh giá sản phẩm.';

    } else {

        $pid = (int)($_POST['san_pham_id'] ?? 0);
        $rating = (int)($_POST['so_sao'] ?? 5);
        $content = trim($_POST['noi_dung'] ?? '');

        if (
            $rating < 1 ||
            $rating > 5 ||
            $content === ''
        ) {
            $error = 'Vui lòng chọn số sao và nhập nội dung đánh giá.';

        } else {

            /* CHỈ CHO ĐÁNH GIÁ KHI ĐƠN HÀNG HOÀN THÀNH */
            $st = $conn->prepare("
                SELECT dh.id
                FROM don_hang dh
                INNER JOIN chi_tiet_don_hang ct
                    ON ct.don_hang_id = dh.id
                LEFT JOIN danh_gia_san_pham dg
                    ON dg.don_hang_id = dh.id
                    AND dg.san_pham_id = ct.san_pham_id
                    AND dg.nguoi_dung_id = dh.nguoi_dung_id
                WHERE dh.nguoi_dung_id = ?
                    AND dh.trang_thai = 'hoan_thanh'
                    AND ct.san_pham_id = ?
                    AND dg.id IS NULL
                ORDER BY dh.id DESC
                LIMIT 1
            ");

            if (!$st) {
                $error = 'Chưa thể tải chức năng đánh giá.';

            } else {

                $st->bind_param('ii', $userId, $pid);
                $st->execute();

                $eligible = $st->get_result()->fetch_assoc();
                $st->close();

                if (!$eligible) {

                    $error =
                        'Bạn chỉ có thể đánh giá sau khi đơn hàng đã hoàn thành.';

                } else {

                    $orderId = (int)$eligible['id'];

                    $st = $conn->prepare("
                        INSERT INTO danh_gia_san_pham (
                            san_pham_id,
                            nguoi_dung_id,
                            don_hang_id,
                            so_sao,
                            noi_dung,
                            ngay_tao
                        )
                        VALUES (?, ?, ?, ?, ?, NOW())
                    ");

                    if ($st) {

                        $st->bind_param(
                            'iiiis',
                            $pid,
                            $userId,
                            $orderId,
                            $rating,
                            $content
                        );

                        if ($st->execute()) {
                            $notice = 'Cảm ơn bạn đã gửi đánh giá!';
                        } else {
                            $error = 'Không thể lưu đánh giá.';
                        }

                        $st->close();
                    }
                }
            }
        }
    }
}

/* THÔNG BÁO ĐẶT HÀNG */
$successMsg = $_SESSION['checkout_success'] ?? '';
unset($_SESSION['checkout_success']);
$lastOrderInfo = $_SESSION['checkout_last_order'] ?? [];
$showOrderQr = (int)($lastOrderInfo['order_id'] ?? 0) === $successOrderId
    && ($lastOrderInfo['payment'] ?? '') === 'Chuyển khoản ngân hàng';

/* LẤY ĐÁNH GIÁ CỦA SẢN PHẨM */
$reviewsByProduct = [];

foreach ($products as $p) {

    $pid = (int)$p['id'];

    $st = $conn->prepare("
        SELECT
            dg.so_sao,
            dg.noi_dung,
            dg.ngay_tao,
            nd.ho_ten
        FROM danh_gia_san_pham dg
        INNER JOIN nguoi_dung nd
            ON nd.id = dg.nguoi_dung_id
        WHERE dg.san_pham_id = ?
        ORDER BY dg.ngay_tao DESC
    ");

    if ($st) {
        $st->bind_param('i', $pid);
        $st->execute();

        $reviewsByProduct[$pid] =
            $st->get_result()->fetch_all(MYSQLI_ASSOC);

        $st->close();

    } else {
        $reviewsByProduct[$pid] = [];
    }
}

/* KIỂM TRA KHÁCH CÓ ĐƯỢC ĐÁNH GIÁ KHÔNG */
$canReview = [];

if ($userId > 0) {

    foreach ($products as $p) {

        $pid = (int)$p['id'];

        $st = $conn->prepare("
            SELECT dh.id
            FROM don_hang dh
            INNER JOIN chi_tiet_don_hang ct
                ON ct.don_hang_id = dh.id
            LEFT JOIN danh_gia_san_pham dg
                ON dg.don_hang_id = dh.id
                AND dg.san_pham_id = ct.san_pham_id
                AND dg.nguoi_dung_id = dh.nguoi_dung_id
            WHERE dh.nguoi_dung_id = ?
                AND dh.trang_thai = 'hoan_thanh'
                AND ct.san_pham_id = ?
                AND dg.id IS NULL
            LIMIT 1
        ");

        if ($st) {
            $st->bind_param('ii', $userId, $pid);
            $st->execute();

            $canReview[$pid] =
                (bool)$st->get_result()->fetch_assoc();

            $st->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Thanh toán - LUMI BEAUTY</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

<style>
:root {
    --pink: #a91e62;
    --wine: #792044;
    --pale: #fff4f8;
    --line: #f0dce5;
}

body {
    background: #fff8fb;
    color: #382b33;
    font-family: Arial, sans-serif;
}

.navbar {
    background: #fff;
    border-bottom: 1px solid var(--line);
}

.brand {
    font-family: Georgia, serif;
    font-weight: 700;
    letter-spacing: 2px;
    color: var(--pink);
}

.wrap {
    max-width: 1160px;
    margin: 35px auto 65px;
}

.heading {
    font-family: Georgia, serif;
    color: var(--wine);
    font-weight: 700;
}

.panel {
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 18px;
    padding: 24px;
    box-shadow: 0 8px 25px rgba(121,32,68,.05);
}

.product-line {
    display: flex;
    gap: 15px;
    align-items: center;
    padding: 13px 0;
    border-bottom: 1px solid #f5e8ee;
}

.product-line img {
    width: 100px;
    height: 100px;
    object-fit: cover;
    border-radius: 13px;
    background: var(--pale);
}

.price {
    color: var(--pink);
    font-weight: 800;
}

.form-control,
.form-select {
    border-color: #e9d3dd;
    padding: 11px;
}

.btn-main {
    background: var(--pink);
    border: 0;
    color: #fff;
    border-radius: 11px;
    padding: 12px 18px;
    font-weight: 700;
}

.btn-main:hover {
    background: #86164d;
    color: #fff;
}

.payment-option {
    border: 1px solid var(--line);
    border-radius: 12px;
    padding: 14px;
    margin-bottom: 10px;
}

.detail-block {
    border-top: 1px solid var(--line);
    padding-top: 24px;
    margin-top: 24px;
}

.review {
    border-bottom: 1px solid #f2e5eb;
    padding: 15px 0;
}

.stars {
    color: #e5a000;
    letter-spacing: 2px;
}

.muted {
    color: #887780;
}

.tag {
    background: #fff0f6;
    color: #9c285b;
    border-radius: 30px;
    padding: 5px 10px;
    font-size: 12px;
}

.success {
    border: 1px solid #b7e2c5;
    background: #effaf2;
    color: #23643a;
    border-radius: 12px;
    padding: 15px;
}
.qr-payment-box {
    border: 1px solid #f0dce5;
    background: #fff8fb;
    border-radius: 16px;
    padding: 20px;
    margin-top: 18px;
}
.qr-payment-image {
    display: block;
    width: min(100%, 330px);
    height: auto;
    margin: 12px auto;
    border: 1px solid #eee;
    border-radius: 12px;
    background: #fff;
}
.qr-detail {
    background: #fff;
    border: 1px dashed #d99ab7;
    border-radius: 10px;
    padding: 11px 14px;
    overflow-wrap: anywhere;
}
</style>
</head>

<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<main class="container wrap">

<h1 class="heading mb-2">Thông tin đặt hàng</h1>

<p class="muted mb-4">
    Kiểm tra sản phẩm, chọn phương thức thanh toán
    và hoàn tất đơn hàng.
</p>

<?php if ($successMsg): ?>
    <div class="success mb-4">
        <i class="bi bi-check-circle-fill me-2"></i>
        <?= e($successMsg) ?>
    </div>
<?php endif; ?>

<?php if ($notice): ?>
    <div class="alert alert-success">
        <?= e($notice) ?>
    </div>
<?php endif; ?>

<?php if ($error): ?>
    <div class="alert alert-danger">
        <?= e($error) ?>
    </div>
<?php endif; ?>

<?php if (isset($_GET['success'])): ?>

    <div class="panel mb-4">
        <h4 class="heading">Cảm ơn bạn đã đặt hàng!</h4>

        <p>
            Mã đơn hàng:
            <strong>#<?= (int)$_GET['success'] ?></strong>
        </p>

        <?php if ($showOrderQr): ?>
            <div class="qr-payment-box">
                <div class="text-center">
                    <span class="badge text-bg-warning">Chờ quản trị viên xác nhận thanh toán</span>
                    <h5 class="heading mt-3">Quét mã QR để chuyển khoản</h5>
                    <p class="muted small">Mở ứng dụng ngân hàng, quét mã QR bên dưới và kiểm tra kỹ thông tin trước khi chuyển.</p>
                </div>

                <img
                    class="qr-payment-image"
                    src="assets/images/qr_thanh_toan_lumi.png"
                    alt="Mã QR nhận tiền LUMI BEAUTY"
                    onerror="this.style.display='none';document.getElementById('qrMissingNotice').style.display='block';"
                >
                <div id="qrMissingNotice" class="alert alert-danger small" style="display:none">
                    Chưa tìm thấy ảnh QR. Hãy đặt ảnh QR bạn đã gửi vào thư mục assets/images/ và đặt tên là qr_thanh_toan_lumi.png.
                </div>

                <div class="row g-2 mt-2">
                    <div class="col-6">
                        <div class="qr-detail h-100">
                            <small class="muted d-block">Số tiền cần chuyển</small>
                            <strong class="price fs-5"><?= money_vn($lastOrderInfo['total'] ?? 0) ?></strong>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="qr-detail h-100">
                            <small class="muted d-block">Chủ tài khoản trên QR</small>
                            <strong>NGUYEN THI YEN NHI</strong>
                            <small class="muted d-block mt-1">Đối chiếu tên người nhận hiển thị trên ứng dụng ngân hàng trước khi chuyển.</small>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="qr-detail">
                            <small class="muted d-block">Nội dung chuyển khoản</small>
                            <strong id="qrTransferContent">LUMI<?= (int)$successOrderId ?></strong>
                            <button type="button" class="btn btn-sm btn-outline-secondary ms-2" onclick="navigator.clipboard.writeText('LUMI<?= (int)$successOrderId ?>').then(()=>this.innerText='Đã sao chép')">Sao chép</button>
                        </div>
                    </div>
                </div>
                <div class="alert alert-warning small mt-3 mb-0">
                    Sau khi chuyển khoản, vui lòng giữ lại xác nhận giao dịch. Đơn hàng vẫn ở trạng thái chờ cho đến khi nhân viên kiểm tra tiền thực nhận và xác nhận thủ công. Chỉ khi quản trị viên xác nhận đã nhận đủ tiền, hệ thống mới thông báo thanh toán thành công. QR tĩnh có thể không tự điền số tiền và nội dung; vui lòng đối chiếu trước khi chuyển.
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-info mt-3">
                <strong>Trạng thái:</strong> Đơn hàng đang chờ cửa hàng xác nhận.
                <?php if (($lastOrderInfo['payment'] ?? '') === 'COD'): ?>
                    Bạn thanh toán khi nhận hàng.
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <p class="muted mt-3 mb-0">
            Sau khi đơn hàng được giao và chuyển sang trạng thái
            Hoàn thành, bạn có thể gửi đánh giá cho sản phẩm.
        </p>

        <a href="index.php" class="btn btn-main mt-3">
            Tiếp tục mua sắm
        </a>
    </div>

<?php else: ?>

    <?php if ($userId <= 0): ?>
        <div class="alert alert-warning">
            Bạn cần <a href="dang_nhap.php">đăng nhập</a>
            trước khi xác nhận đặt hàng.
        </div>
    <?php endif; ?>

    <form method="POST" id="orderForm">

        <input type="hidden"
               name="form_action"
               value="place_order">

        <input type="hidden"
               name="csrf_token"
               value="<?= e($_SESSION['csrf_checkout']) ?>">

        <div class="row g-4">

            <!-- CỘT TRÁI: SẢN PHẨM -->
            <section class="col-lg-6">

                <div class="panel h-100">

                    <h4 class="mb-3">
                        <i class="bi bi-bag-heart me-2"></i>
                        Sản phẩm của bạn
                    </h4>

                    <?php foreach ($products as $p): ?>

                        <div class="product-line">

                            <img
                                src="<?= e(
                                    !empty($p['hinh_anh'])
                                    ? 'assets/images/'.basename($p['hinh_anh'])
                                    : 'https://placehold.co/180x180/fff0f6/a91e62?text=LUMI'
                                ) ?>"
                                alt="<?= e($p['ten_san_pham']) ?>"
                                onerror="this.onerror=null;this.src='https://placehold.co/180x180/fff0f6/a91e62?text=LUMI'"
                            >

                            <div class="flex-grow-1">

                                <div class="fw-bold">
                                    <?= e($p['ten_san_pham']) ?>
                                </div>

                                <div class="muted small mt-1">
                                    Số lượng: <?= (int)$p['qty'] ?>
                                </div>

                                <div class="price mt-2">
                                    <?= money_vn($p['gia']) ?>
                                    <span class="muted fw-normal small">
                                        / sản phẩm
                                    </span>
                                </div>

                            </div>

                            <div class="text-end fw-bold">
                                <?= money_vn($p['line_total']) ?>
                            </div>

                        </div>

                    <?php endforeach; ?>

                    <div class="d-flex justify-content-between mt-4">
                        <span>Tạm tính</span>
                        <strong><?= money_vn($total) ?></strong>
                    </div>

                    <div class="d-flex justify-content-between mt-2">
                        <span>Phí vận chuyển</span>
                        <span class="muted">
                            Cửa hàng xác nhận
                        </span>
                    </div>

                    <hr>

                    <div class="d-flex justify-content-between align-items-center">
                        <strong>Tổng tiền</strong>

                        <span class="price fs-4">
                            <?= money_vn($total) ?>
                        </span>
                    </div>

                </div>

            </section>

            <!-- CỘT PHẢI: THANH TOÁN -->
            <section class="col-lg-6">

                <div class="panel h-100">

                    <h4 class="mb-3">
                        <i class="bi bi-credit-card me-2"></i>
                        Thông tin thanh toán
                    </h4>

                    <div class="mb-3">
                        <label class="form-label">
                            Họ và tên người nhận
                        </label>

                        <input
                            class="form-control"
                            name="ho_ten"
                            maxlength="100"
                            required
                            value="<?= e($_SESSION['ho_ten'] ?? '') ?>"
                            placeholder="Nhập họ và tên"
                        >
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Số điện thoại
                        </label>

                        <input
                            class="form-control"
                            name="so_dien_thoai"
                            type="tel"
                            maxlength="20"
                            required
                            pattern="[0-9+ .()\-]{9,20}"
                            placeholder="Nhập số điện thoại"
                        >
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Địa chỉ nhận hàng
                        </label>

                        <textarea
                            class="form-control"
                            name="dia_chi"
                            rows="3"
                            maxlength="500"
                            required
                            placeholder="Số nhà, đường, phường/xã, quận/huyện, tỉnh/thành phố"
                        ></textarea>
                    </div>

                    <label class="form-label fw-semibold">
                        Phương thức thanh toán
                    </label>

                    <label class="payment-option d-flex gap-3 align-items-center">

                        <input
                            class="form-check-input mt-0"
                            type="radio"
                            name="payment"
                            value="COD"
                            checked
                        >

                        <span>
                            <i class="bi bi-truck me-2"></i>

                            <strong>
                                Thanh toán khi nhận hàng (COD)
                            </strong>

                            <small class="d-block muted">
                                Thanh toán trực tiếp khi nhận được sản phẩm
                            </small>
                        </span>

                    </label>

                    <label class="payment-option d-flex gap-3 align-items-center">

                        <input
                            class="form-check-input mt-0"
                            type="radio"
                            name="payment"
                            value="Chuyển khoản ngân hàng"
                        >

                        <span>
                            <i class="bi bi-bank me-2"></i>

                            <strong>
                                Thanh toán online
                            </strong>

                            <small class="d-block muted">
                                Quét mã QR sau khi đặt hàng để chuyển khoản
                            </small>
                        </span>

                    </label>

                    <button
                        type="submit"
                        class="btn btn-main w-100 mt-3"
                        <?= $userId <= 0 ? 'disabled' : '' ?>
                    >
                        <i class="bi bi-check2-circle me-2"></i>
                        Xác nhận đặt hàng
                    </button>

                    <p class="muted small text-center mt-3 mb-0">
                        Đơn hàng sẽ ở trạng thái chờ xác nhận
                        sau khi bạn đặt hàng.
                    </p>

                </div>

            </section>

        </div>

    </form>

<?php endif; ?>


<!-- THÔNG TIN CHI TIẾT VÀ ĐÁNH GIÁ -->
<?php foreach ($products as $p): ?>

    <?php $pid = (int)$p['id']; ?>

    <section class="panel detail-block">

        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">

            <h3 class="heading mb-0">
                Thông tin sản phẩm
            </h3>

            <span class="tag">
                <?= e($p['thuong_hieu'] ?: 'LUMI BEAUTY') ?>
            </span>

        </div>

        <h5 class="mt-3 mb-3">
            <?= e($p['ten_san_pham']) ?>
        </h5>

        <div class="row g-3">

            <div class="col-md-6">
                <h6>Mô tả sản phẩm</h6>

                <p class="muted mb-0">
                    <?= nl2br(e(
                        $p['mo_ta'] ?: 'Thông tin mô tả sản phẩm đang được cập nhật.'
                    )) ?>
                </p>
            </div>

            <div class="col-md-6">
                <h6>Công dụng</h6>

                <p class="muted mb-0">
                    <?= nl2br(e(
                        $p['cong_dung'] ?: 'Công dụng sản phẩm đang được cập nhật.'
                    )) ?>
                </p>
            </div>

            <?php if (!empty($p['thanh_phan'])): ?>
                <div class="col-md-6">
                    <h6>Thành phần</h6>

                    <p class="muted mb-0">
                        <?= nl2br(e($p['thanh_phan'])) ?>
                    </p>
                </div>
            <?php endif; ?>

            <?php if (!empty($p['huong_dan_su_dung'])): ?>
                <div class="col-md-6">
                    <h6>Hướng dẫn sử dụng</h6>

                    <p class="muted mb-0">
                        <?= nl2br(e($p['huong_dan_su_dung'])) ?>
                    </p>
                </div>
            <?php endif; ?>

            <?php if (!empty($p['dung_tich']) || !empty($p['xuat_xu'])): ?>

                <div class="col-12 small muted">

                    <?php if (!empty($p['dung_tich'])): ?>
                        Dung tích: <?= e($p['dung_tich']) ?>
                    <?php endif; ?>

                    <?php if (!empty($p['xuat_xu'])): ?>
                        Xuất xứ: <?= e($p['xuat_xu']) ?>
                    <?php endif; ?>

                </div>

            <?php endif; ?>

        </div>


        <!-- ĐÁNH GIÁ KHÁCH HÀNG -->
        <div class="detail-block">

            <h4 class="heading mb-3">
                Đánh giá và bình luận của khách hàng
            </h4>

            <?php if (!empty($reviewsByProduct[$pid])): ?>

                <?php foreach ($reviewsByProduct[$pid] as $rv): ?>

                    <div class="review">

                        <div class="d-flex justify-content-between flex-wrap gap-2">

                            <strong>
                                <?= e($rv['ho_ten']) ?>
                            </strong>

                            <small class="muted">
                                <?= e(date(
                                    'd/m/Y',
                                    strtotime($rv['ngay_tao'])
                                )) ?>
                            </small>

                        </div>

                        <div class="stars my-1">
                            <?= str_repeat('★', (int)$rv['so_sao']) ?>
                            <?= str_repeat('☆', 5 - (int)$rv['so_sao']) ?>
                        </div>

                        <p class="mb-0">
                            <?= nl2br(e($rv['noi_dung'])) ?>
                        </p>

                    </div>

                <?php endforeach; ?>

            <?php else: ?>

                <p class="muted">
                    Sản phẩm chưa có đánh giá.
                    Hãy là người đầu tiên chia sẻ trải nghiệm
                    sau khi mua hàng.
                </p>

            <?php endif; ?>


            <?php if ($userId <= 0): ?>

                <div class="alert alert-light mt-3 mb-0">
                    Đăng nhập và hoàn tất mua hàng để có thể gửi đánh giá.
                </div>

            <?php elseif (!empty($canReview[$pid])): ?>

                <form method="POST" class="mt-3">

                    <input
                        type="hidden"
                        name="form_action"
                        value="send_review"
                    >

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_review']) ?>"
                    >

                    <input
                        type="hidden"
                        name="san_pham_id"
                        value="<?= $pid ?>"
                    >

                    <label class="form-label fw-semibold">
                        Đánh giá của bạn
                    </label>

                    <select
                        class="form-select mb-2"
                        name="so_sao"
                    >
                        <option value="5">★★★★★ - Rất hài lòng</option>
                        <option value="4">★★★★☆ - Hài lòng</option>
                        <option value="3">★★★☆☆ - Bình thường</option>
                        <option value="2">★★☆☆☆ - Chưa hài lòng</option>
                        <option value="1">★☆☆☆☆ - Không hài lòng</option>
                    </select>

                    <textarea
                        class="form-control mb-2"
                        name="noi_dung"
                        rows="3"
                        required
                        placeholder="Chia sẻ cảm nhận của bạn về sản phẩm..."
                    ></textarea>

                    <button class="btn btn-main" type="submit">
                        Gửi đánh giá
                    </button>

                </form>

            <?php else: ?>

                <p class="muted small mt-3 mb-0">
                    <i class="bi bi-info-circle me-1"></i>

                    Bạn chỉ được bình luận sau khi đã mua sản phẩm
                    và đơn hàng được cập nhật trạng thái
                    <strong>Hoàn thành</strong>.
                </p>

            <?php endif; ?>

        </div>

    </section>

<?php endforeach; ?>

</main>

</body>
</html>
