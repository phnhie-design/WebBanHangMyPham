
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/includes/db.php';
$conn->set_charset('utf8mb4');

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function money_vn($value) {
    return number_format((float)$value, 0, ',', '.') . '₫';
}

/**
 * Kiểm tra và tính voucher ở phía máy chủ.
 * $lock=true chỉ dùng trong giao dịch tạo đơn để khóa dòng khuyến mãi.
 */
function tinhVoucher(mysqli $conn, string $code, int $userId, float $subtotal, bool $lock = false): array {
    $code = strtoupper(trim($code));
    if ($code === '') return [null, 0.0, ''];

    $sql = "SELECT id, ten_khuyen_mai, ma_khuyen_mai, loai_giam, gia_tri,
                   don_hang_toi_thieu, ngay_bat_dau, ngay_ket_thuc, trang_thai,
                   giam_toi_da, so_luong_ma, luot_da_dung, moi_khach_mot_lan
            FROM khuyen_mai
            WHERE ma_khuyen_mai = ?
            LIMIT 1" . ($lock ? " FOR UPDATE" : "");
    $st = $conn->prepare($sql);
    $st->bind_param('s', $code);
    $st->execute();
    $voucher = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$voucher) return [null, 0.0, 'Mã khuyến mãi không tồn tại.'];
    if ($voucher['trang_thai'] !== 'hoat_dong') return [null, 0.0, 'Mã khuyến mãi hiện đã ngừng hoạt động.'];

    $now = time();
    if (strtotime($voucher['ngay_bat_dau']) > $now) return [null, 0.0, 'Mã khuyến mãi chưa đến thời gian áp dụng.'];
    if (strtotime($voucher['ngay_ket_thuc']) < $now) return [null, 0.0, 'Mã khuyến mãi đã hết hạn.'];
    if ($subtotal < (float)$voucher['don_hang_toi_thieu']) {
        return [null, 0.0, 'Đơn hàng chưa đạt giá trị tối thiểu để sử dụng mã này.'];
    }

    $limit = (int)$voucher['so_luong_ma'];
    if ($limit > 0 && (int)$voucher['luot_da_dung'] >= $limit) {
        return [null, 0.0, 'Mã khuyến mãi đã hết lượt sử dụng.'];
    }

    if ((int)$voucher['moi_khach_mot_lan'] === 1) {
        $st = $conn->prepare("SELECT id FROM lich_su_su_dung_voucher WHERE khuyen_mai_id = ? AND nguoi_dung_id = ? LIMIT 1");
        $voucherId = (int)$voucher['id'];
        $st->bind_param('ii', $voucherId, $userId);
        $st->execute();
        $used = $st->get_result()->num_rows > 0;
        $st->close();
        if ($used) return [null, 0.0, 'Bạn đã sử dụng mã khuyến mãi này trước đó.'];
    }

    $value = (float)$voucher['gia_tri'];
    if ($voucher['loai_giam'] === 'phan_tram') {
        $discount = $subtotal * $value / 100;
    } elseif ($voucher['loai_giam'] === 'tien_mat') {
        $discount = $value;
    } else {
        return [null, 0.0, 'Loại giảm giá của mã không hợp lệ.'];
    }

    if ($voucher['giam_toi_da'] !== null && (float)$voucher['giam_toi_da'] > 0) {
        $discount = min($discount, (float)$voucher['giam_toi_da']);
    }
    $discount = round(min(max(0, $discount), $subtotal), 2);
    if ($discount <= 0) return [null, 0.0, 'Mã khuyến mãi không tạo ra giá trị giảm hợp lệ.'];

    return [$voucher, $discount, 'Áp dụng mã thành công.'];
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
$voucherCode = isset($_SESSION['lumi_checkout_voucher_code']) && is_string($_SESSION['lumi_checkout_voucher_code'])
    ? $_SESSION['lumi_checkout_voucher_code'] : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'place_order'
    && isset($_POST['ma_voucher']) && is_string($_POST['ma_voucher'])) {
    $voucherCode = strtoupper(trim($_POST['ma_voucher']));
}
$voucherPreview = null;
$voucherDiscount = 0.0;
$voucherMessage = '';

// Lấy các voucher khách đã lưu tại trang khuyến mãi (danh sách lưu theo phiên đăng nhập).
$savedVoucherList = [];
$savedVoucherIds = array_values(array_filter(array_map('intval', array_keys(
    is_array($_SESSION['lumi_vouchers_saved'] ?? null) ? $_SESSION['lumi_vouchers_saved'] : []
)), fn($id) => $id > 0));
if ($savedVoucherIds) {
    $savedIdList = implode(',', $savedVoucherIds);
    $savedResult = $conn->query("SELECT id, ten_khuyen_mai, ma_khuyen_mai FROM khuyen_mai WHERE id IN ($savedIdList) AND ma_khuyen_mai IS NOT NULL AND trang_thai = 'hoat_dong' AND ngay_bat_dau <= NOW() AND ngay_ket_thuc >= NOW() ORDER BY ngay_ket_thuc ASC");
    if ($savedResult) {
        while ($savedRow = $savedResult->fetch_assoc()) $savedVoucherList[] = $savedRow;
    }
}

// Kiểm tra mã trước khi đặt hàng; việc tính tiền vẫn được kiểm tra lại trong giao dịch tạo đơn.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'check_voucher') {
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if (!hash_equals($_SESSION['csrf_checkout'], $token)) {
        $error = 'Phiên làm việc hết hạn. Vui lòng tải lại trang.';
    } else {
        $inputCode = isset($_POST['ma_voucher']) && is_string($_POST['ma_voucher'])
            ? strtoupper(trim($_POST['ma_voucher'])) : '';
        if ($inputCode === '') {
            unset($_SESSION['lumi_checkout_voucher_code']);
            $voucherCode = '';
            $notice = 'Đã bỏ mã khuyến mãi khỏi đơn hàng.';
        } else {
            [$checkedVoucher, $checkedDiscount, $checkedMessage] = tinhVoucher($conn, $inputCode, $userId, $total, false);
            if ($checkedVoucher) {
                $_SESSION['lumi_checkout_voucher_code'] = $inputCode;
                $voucherCode = $inputCode;
                $notice = $checkedMessage;
            } else {
                unset($_SESSION['lumi_checkout_voucher_code']);
                $voucherCode = '';
                $error = $checkedMessage;
            }
        }
    }
}

if ($voucherCode !== '' && $userId > 0 && $total > 0) {
    [$voucherPreview, $voucherDiscount, $voucherMessage] = tinhVoucher($conn, $voucherCode, $userId, $total, false);
    if (!$voucherPreview) {
        unset($_SESSION['lumi_checkout_voucher_code']);
        $voucherCode = '';
        $voucherDiscount = 0.0;
    }
}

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

                $voucherCode = isset($_POST['ma_voucher']) && is_string($_POST['ma_voucher'])
                    ? strtoupper(trim($_POST['ma_voucher']))
                    : (isset($_SESSION['lumi_checkout_voucher_code']) ? (string)$_SESSION['lumi_checkout_voucher_code'] : '');
                [$voucher, $discount, $voucherMessage] = tinhVoucher(
                    $conn, $voucherCode, $userId, $total, $voucherCode !== ''
                );
                if ($voucherCode !== '' && !$voucher) {
                    throw new Exception($voucherMessage);
                }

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
                $orderTotal = max(0, $total - $discount);
                $voucherCodeForOrder = $voucher ? (string)$voucher['ma_khuyen_mai'] : null;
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
                        kho_da_xu_ly
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'cho_xac_nhan', 0)
                ");

                $st->bind_param(
                    'isssdssd',
                    $userId,
                    $name,
                    $phone,
                    $address,
                    $orderTotal,
                    $payment,
                    $voucherCodeForOrder,
                    $discount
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

                // Ghi nhận lượt dùng voucher và tăng bộ đếm trong cùng giao dịch tạo đơn.
                if ($voucher) {
                    $voucherId = (int)$voucher['id'];
                    $usedCode = (string)$voucher['ma_khuyen_mai'];
                    $st = $conn->prepare("INSERT INTO lich_su_su_dung_voucher (khuyen_mai_id, nguoi_dung_id, don_hang_id, ma_khuyen_mai, tien_giam) VALUES (?, ?, ?, ?, ?)");
                    $st->bind_param('iiisd', $voucherId, $userId, $orderId, $usedCode, $discount);
                    $st->execute();
                    $st->close();

                    $st = $conn->prepare("UPDATE khuyen_mai SET luot_da_dung = luot_da_dung + 1 WHERE id = ?");
                    $st->bind_param('i', $voucherId);
                    $st->execute();
                    $st->close();
                }

                $conn->commit();

                unset($_SESSION['lumi_checkout_voucher_code']);
                $_SESSION['gio_hang'] = [];

                $_SESSION['checkout_success'] =
                    'Đặt hàng thành công! Mã đơn hàng của bạn là #' .
                    $orderId .
                    '. Đơn hàng đang chờ cửa hàng xác nhận.';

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

        <p class="muted mb-0">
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
               name="csrf_token"
               value="<?= e($_SESSION['csrf_checkout']) ?>">

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
        <?php elseif ($notice !== ''): ?>
            <div class="alert alert-success"><?= e($notice) ?></div>
        <?php endif; ?>

        <div class="row g-4">

            <!-- CỘT TRÁI: SẢN PHẨM -->
            <section class="col-lg-6">

                <div class="panel h-100">

                    <h4 class="mb-3">
                        <i class="bi bi-bag-heart me-2"></i>
                        Sản phẩm của bạn
                    </h4>

                    <div class="rounded-3 p-3 mb-3" style="background:#fff5f9;border:1px solid #f3d6e3;">
                        <label for="ma_voucher" class="form-label fw-semibold mb-2">
                            <i class="bi bi-ticket-perforated me-1"></i> Mã khuyến mãi
                        </label>
                        <div class="input-group">
                            <input type="text" class="form-control text-uppercase" id="ma_voucher" name="ma_voucher"
                                   maxlength="50" value="<?= e($voucherCode) ?>" placeholder="Nhập mã voucher">
                            <button class="btn btn-outline-danger" type="submit" name="form_action" value="check_voucher" formnovalidate>
                                Áp dụng
                            </button>
                        </div>
                        <?php if ($savedVoucherList): ?>
                            <div class="mt-2">
                                <select class="form-select form-select-sm" id="savedVoucherSelect" onchange="document.getElementById('ma_voucher').value=this.value">
                                    <option value="">Chọn voucher đã lưu</option>
                                    <?php foreach ($savedVoucherList as $savedVoucher): ?>
                                        <option value="<?= e($savedVoucher['ma_khuyen_mai']) ?>"><?= e($savedVoucher['ma_khuyen_mai']) ?> — <?= e($savedVoucher['ten_khuyen_mai']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div class="small mt-2 <?= $error ? 'text-danger' : 'text-success' ?>">
                            <?php if ($voucherPreview): ?>
                                Đã áp dụng <?= e($voucherPreview['ma_khuyen_mai']) ?> – tiết kiệm <?= money_vn($voucherDiscount) ?>.
                            <?php elseif ($voucherCode !== ''): ?>
                                <?= e($voucherMessage ?: 'Mã không còn đủ điều kiện áp dụng.') ?>
                            <?php else: ?>
                                Nhập mã và nhấn Áp dụng để kiểm tra ưu đãi.
                            <?php endif; ?>
                        </div>
                    </div>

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

                    <?php if ($voucherPreview && $voucherDiscount > 0): ?>
                        <div class="d-flex justify-content-between mt-2 text-success">
                            <span>Giảm giá voucher (<?= e($voucherPreview['ma_khuyen_mai']) ?>)</span>
                            <strong>-<?= money_vn($voucherDiscount) ?></strong>
                        </div>
                    <?php endif; ?>

                    <div class="d-flex justify-content-between mt-2">
                        <span>Phí vận chuyển</span>
                        <span class="muted">Cửa hàng xác nhận</span>
                    </div>

                    <hr>

                    <div class="d-flex justify-content-between align-items-center">
                        <strong>Tổng tiền</strong>
                        <span class="price fs-4">
                            <?= money_vn(max(0, $total - $voucherDiscount)) ?>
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
                                Chuyển khoản ngân hàng
                            </strong>

                            <small class="d-block muted">
                                Cửa hàng sẽ hướng dẫn thông tin chuyển khoản
                                sau khi xác nhận
                            </small>
                        </span>

                    </label>

                    <button
                        type="submit"
                        name="form_action"
                        value="place_order"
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
