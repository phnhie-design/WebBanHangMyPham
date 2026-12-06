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
$voucherCode = '';
$voucher = null;
$discount = 0.0;
$voucherMessage = '';

/* LỊCH SỬ SỬ DỤNG VOUCHER */
$conn->query("CREATE TABLE IF NOT EXISTS lich_su_su_dung_voucher (
    id INT AUTO_INCREMENT PRIMARY KEY,
    khuyen_mai_id INT NOT NULL,
    nguoi_dung_id INT NOT NULL,
    don_hang_id INT NOT NULL,
    ma_khuyen_mai VARCHAR(100) NOT NULL,
    tien_giam DECIMAL(12,2) NOT NULL DEFAULT 0,
    ngay_su_dung DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_voucher_user_campaign (khuyen_mai_id, nguoi_dung_id),
    UNIQUE KEY uq_voucher_order (don_hang_id),
    INDEX idx_voucher_code (ma_khuyen_mai)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

function tinhVoucher(mysqli $conn, string $code, int $userId, float $subtotal, bool $lock = false): array {
    $code = trim($code);
    if ($code === '') return [null, 0.0, ''];
    if ($userId <= 0) return [null, 0.0, 'Bạn cần đăng nhập để sử dụng voucher.'];

    $sql = "SELECT * FROM khuyen_mai WHERE ma_khuyen_mai = ? LIMIT 1" . ($lock ? " FOR UPDATE" : "");
    $st = $conn->prepare($sql);
    if (!$st) return [null, 0.0, 'Không thể kiểm tra voucher lúc này.'];

    $st->bind_param('s', $code);
    $st->execute();
    $promo = $st->get_result()->fetch_assoc();
    $st->close();

    if (!$promo) return [null, 0.0, 'Mã voucher không tồn tại.'];
    if (($promo['trang_thai'] ?? '') !== 'hoat_dong') return [null, 0.0, 'Voucher hiện không hoạt động.'];

    $now = time();
    $from = strtotime((string)$promo['ngay_bat_dau']);
    $to = strtotime((string)$promo['ngay_ket_thuc']);

    if ($from !== false && $now < $from) return [null, 0.0, 'Voucher chưa đến thời gian áp dụng.'];
    if ($to !== false && $now > $to) return [null, 0.0, 'Voucher đã hết hạn.'];

    if ($subtotal < (float)$promo['don_hang_toi_thieu']) {
        return [null, 0.0, 'Đơn hàng chưa đạt giá trị tối thiểu ' . money_vn($promo['don_hang_toi_thieu']) . '.'];
    }

    $st = $conn->prepare("SELECT id FROM lich_su_su_dung_voucher WHERE khuyen_mai_id = ? AND nguoi_dung_id = ? LIMIT 1");
    $promoId = (int)$promo['id'];
    $st->bind_param('ii', $promoId, $userId);
    $st->execute();
    $used = (bool)$st->get_result()->fetch_assoc();
    $st->close();

    if ($used) return [null, 0.0, 'Bạn đã sử dụng voucher này trước đó.'];

    $type = function_exists('mb_strtolower')
        ? mb_strtolower((string)$promo['loai_giam'], 'UTF-8')
        : strtolower((string)$promo['loai_giam']);

    $value = (float)$promo['gia_tri'];

    if (
        strpos($type, '%') !== false ||
        strpos($type, 'phan_tram') !== false ||
        strpos($type, 'phần trăm') !== false ||
        strpos($type, 'percent') !== false
    ) {
        $amount = $subtotal * $value / 100;
    } else {
        $amount = $value;
    }

    if (isset($promo['giam_toi_da']) && (float)$promo['giam_toi_da'] > 0) {
        $amount = min($amount, (float)$promo['giam_toi_da']);
    }

    $amount = max(0, min($subtotal, $amount));

    if ($amount <= 0) return [null, 0.0, 'Voucher không tạo ra giá trị giảm hợp lệ.'];

    return [$promo, $amount, 'Áp dụng voucher thành công.'];
}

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
        INNER JOIN chi_tiet_don_hang ct ON ct.don_hang_id = dh.id
        LEFT JOIN san_pham sp ON sp.id = ct.san_pham_id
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
        !hash_equals($_SESSION['csrf_checkout'], $_POST['csrf_token'])
    ) {
        $error = 'Phiên làm việc hết hạn. Vui lòng tải lại trang.';

    } elseif ($userId <= 0) {
        $error = 'Vui lòng đăng nhập trước khi đặt hàng.';

    } else {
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

        } elseif (!in_array($payment, ['COD', 'Chuyển khoản ngân hàng'], true)) {
            $error = 'Phương thức thanh toán không hợp lệ.';

        } else {
            $voucherCode = isset($_POST['ma_voucher']) && is_string($_POST['ma_voucher'])
                ? trim($_POST['ma_voucher']) : '';

            try {
                $conn->begin_transaction();

                [$voucher, $discount, $voucherMessage] =
                    tinhVoucher($conn, $voucherCode, $userId, $total, true);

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
                $voucherCodeForOrder = $voucher
                    ? (string)$voucher['ma_khuyen_mai'] : null;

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

                if ($voucher) {
                    $promoId = (int)$voucher['id'];
                    $promoCode = (string)$voucher['ma_khuyen_mai'];

                    $use = $conn->prepare("
                        INSERT INTO lich_su_su_dung_voucher
                        (khuyen_mai_id, nguoi_dung_id, don_hang_id, ma_khuyen_mai, tien_giam)
                        VALUES (?, ?, ?, ?, ?)
                    ");

                    if (!$use) {
                        throw new Exception('Không thể ghi nhận lượt sử dụng voucher.');
                    }

                    $use->bind_param(
                        'iiisd',
                        $promoId,
                        $userId,
                        $orderId,
                        $promoCode,
                        $discount
                    );

                    if (!$use->execute()) {
                        $use->close();
                        throw new Exception('Voucher vừa được sử dụng hoặc đã hết lượt. Vui lòng chọn mã khác.');
                    }

                    $use->close();
                }

                $conn->commit();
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
        !hash_equals($_SESSION['csrf_review'], $_POST['csrf_token'])
    ) {
        $error = 'Phiên đánh giá không hợp lệ.';

    } elseif ($userId <= 0) {
        $error = 'Bạn cần đăng nhập để đánh giá sản phẩm.';

    } else {
        $pid = (int)($_POST['san_pham_id'] ?? 0);
        $rating = (int)($_POST['so_sao'] ?? 5);
        $content = trim($_POST['noi_dung'] ?? '');

        if ($rating < 1 || $rating > 5 || $content === '') {
            $error = 'Vui lòng chọn số sao và nhập nội dung đánh giá.';

        } else {
            /* CHỈ CHO ĐÁNH GIÁ KHI ĐƠN HÀNG HOÀN THÀNH */
            $st = $conn->prepare("
                SELECT dh.id
                FROM don_hang dh
                INNER JOIN chi_tiet_don_hang ct ON ct.don_hang_id = dh.id
                LEFT JOIN danh_gia_san_pham dg
                    ON dg.don_hang_id = dh.id
                    AND dg.san_pham_id = ct.san_pham_id
                    AND dg.nguoi_dung_id = dh.nguoi_dung_id
                WHERE dh.nguoi_dung_id = ?
                    AND dh.trang_thai = 'hoan_thanh'
                    AND dh.id = ?
                    AND ct.san_pham_id = ?
                    AND dg.id IS NULL
                LIMIT 1
            ");

            $st->bind_param('iii', $userId, $successOrderId, $pid);
            $st->execute();
            $eligible = $st->get_result()->fetch_assoc();
            $st->close();

            if (!$eligible) {
                $error = 'Bạn chỉ có thể đánh giá sản phẩm thuộc đơn hàng đã hoàn thành và chưa được đánh giá.';

            } else {
                $st = $conn->prepare("
                    INSERT INTO danh_gia_san_pham
                    (san_pham_id, nguoi_dung_id, don_hang_id, so_sao, noi_dung)
                    VALUES (?, ?, ?, ?, ?)
                ");

                $st->bind_param('iiiis', $pid, $userId, $successOrderId, $rating, $content);

                if ($st->execute()) {
                    $notice = 'Cảm ơn bạn đã đánh giá sản phẩm!';
                } else {
                    $error = 'Không thể lưu đánh giá. Vui lòng thử lại.';
                }

                $st->close();
            }
        }
    }
}/* THÔNG BÁO ĐẶT HÀNG */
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
        INNER JOIN nguoi_dung nd ON nd.id = dg.nguoi_dung_id
        WHERE dg.san_pham_id = ?
        ORDER BY dg.ngay_tao DESC
    ");

    if ($st) {
        $st->bind_param('i', $pid);
        $st->execute();
        $reviewsByProduct[$pid] = $st->get_result()->fetch_all(MYSQLI_ASSOC);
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
            INNER JOIN chi_tiet_don_hang ct ON ct.don_hang_id = dh.id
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
            $canReview[$pid] = (bool)$st->get_result()->fetch_assoc();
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

.voucher-checkout-box {
    background:#fff7fb;
    border:1px dashed #e4b6cb;
    border-radius:14px;
    padding:16px;
}

.success {
    border: 1px solid #b7e2c5;
    background: #effaf2;
    color: #23643a;
    border-radius: 12px;
    padding: 15px;
}

/* ===== LUMI BEAUTY: GIAO DIỆN THANH TOÁN LUNG LINH ===== */
body {
    background:
      radial-gradient(circle at 8% 12%, rgba(255,190,218,.30), transparent 23%),
      radial-gradient(circle at 92% 28%, rgba(224,185,255,.22), transparent 22%),
      linear-gradient(135deg,#fff8fc 0%,#fffafd 48%,#fff4f8 100%);
    background-attachment: fixed;
}

.wrap {
    position:relative;
}

.wrap::before,
.wrap::after {
    content:'✦';
    position:absolute;
    z-index:0;
    pointer-events:none;
    color:#e7a6c4;
    opacity:.65;
    text-shadow:0 0 12px #f5c6dc;
    animation:lumiTwinkle 3.2s ease-in-out infinite;
}

.wrap::before {
    top:18px;
    right:5%;
    font-size:25px;
}

.wrap::after {
    top:190px;
    left:-18px;
    font-size:17px;
    animation-delay:1.4s;
}

@keyframes lumiTwinkle {
    0%,100% {
        transform:scale(.72) rotate(0deg);
        opacity:.35;
    }
    50% {
        transform:scale(1.2) rotate(35deg);
        opacity:.95;
    }
}

.checkout-kicker {
    display:inline-flex;
    align-items:center;
    gap:8px;
    margin-bottom:12px;
    padding:7px 14px;
    border:1px solid #f2c8da;
    border-radius:30px;
    background:rgba(255,255,255,.82);
    color:#a91e62;
    font-size:12px;
    font-weight:800;
    letter-spacing:1.5px;
    box-shadow:0 5px 18px rgba(169,30,98,.08);
}

.heading {
    text-shadow:0 4px 18px rgba(169,30,98,.10);
}

.panel {
    position:relative;
    overflow:hidden;
    border:1px solid rgba(236,196,215,.9);
    border-radius:23px;
    background:rgba(255,255,255,.94);
    box-shadow:0 14px 38px rgba(121,32,68,.075), inset 0 1px 0 #fff;
    transition:transform .25s ease,box-shadow .25s ease,border-color .25s ease;
}

.panel::before {
    content:'';
    position:absolute;
    top:0;
    left:22px;
    right:22px;
    height:3px;
    border-radius:0 0 8px 8px;
    background:linear-gradient(90deg,#f8c8dd,#b52b70,#e8b8d0);
}

.panel:hover {
    transform:translateY(-3px);
    border-color:#e8b1ca;
    box-shadow:0 19px 44px rgba(121,32,68,.12);
}

.panel h4 {
    color:#792044;
    font-family:Georgia,serif;
    font-weight:700;
}

.panel h4 i {
    color:#b52b70;
}

.product-line {
    transition:background .2s ease,padding .2s ease;
    border-radius:14px;
    padding:14px 9px;
}

.product-line:hover {
    background:#fff7fb;
}

.product-line img {
    border:2px solid #fff;
    box-shadow:0 5px 17px rgba(169,30,98,.15);
    transition:transform .25s ease,box-shadow .25s ease;
}

.product-line:hover img {
    transform:scale(1.045) rotate(-1deg);
    box-shadow:0 8px 22px rgba(169,30,98,.22);
}

.price {
    color:#b02167;
}

.form-control,
.form-select {
    border:1px solid #ead2de;
    border-radius:12px;
    background-color:#fff;
    transition:border-color .2s ease,box-shadow .2s ease;
}

.form-control:focus,
.form-select:focus {
    border-color:#d66b9d;
    box-shadow:0 0 0 .22rem rgba(214,107,157,.15);
}

.form-label {
    color:#603348;
    font-weight:650;
}

.voucher-checkout-box {
    position:relative;
    overflow:hidden;
    padding:18px;
    background:linear-gradient(125deg,#fff0f7 0%,#fff9fc 55%,#fdf0ff 100%);
    border:1px dashed #d98bad;
    border-radius:18px;
    box-shadow:inset 0 0 22px rgba(232,166,197,.12);
}

.voucher-checkout-box::after {
    content:'✧';
    position:absolute;
    right:13px;
    top:3px;
    color:#d17aa3;
    font-size:29px;
    animation:lumiTwinkle 2.8s ease-in-out infinite;
}

.voucher-checkout-box .btn-outline-danger {
    border-color:#c04a7f;
    color:#a91e62;
    font-weight:700;
    border-radius:0 10px 10px 0;
}

.voucher-checkout-box .btn-outline-danger:hover {
    background:#a91e62;
    color:#fff;
}

.payment-option {
    cursor:pointer;
    background:#fff;
    transition:all .2s ease;
}

.payment-option:hover {
    border-color:#d77da5;
    background:#fff7fb;
    transform:translateX(3px);
}

.payment-option:has(input:checked) {
    border-color:#c34d82;
    background:#fff3f8;
    box-shadow:0 0 0 3px rgba(195,77,130,.08);
}

.btn-main {
    position:relative;
    overflow:hidden;
    border-radius:14px;
    background:linear-gradient(110deg,#8d174d,#c02e73 55%,#a91e62);
    box-shadow:0 8px 20px rgba(169,30,98,.22);
    transition:transform .2s ease,box-shadow .2s ease;
}

.btn-main::after {
    content:'';
    position:absolute;
    top:-50%;
    left:-70%;
    width:42%;
    height:200%;
    transform:rotate(25deg);
    background:rgba(255,255,255,.24);
    transition:left .55s ease;
}

.btn-main:hover {
    transform:translateY(-2px);
    box-shadow:0 12px 25px rgba(169,30,98,.3);
    background:linear-gradient(110deg,#7d1243,#b9276b 55%,#94184f);
}

.btn-main:hover::after {
    left:130%;
}

.success {
    border-radius:16px;
    box-shadow:0 8px 22px rgba(35,100,58,.08);
}

.tag {
    font-weight:700;
}

@media (max-width:767px) {
    .wrap {
        margin-top:22px;
    }

    .panel {
        padding:19px;
        border-radius:19px;
    }

    .product-line img {
        width:78px;
        height:78px;
    }

    .wrap::after {
        left:0;
    }
}

@media (prefers-reduced-motion:reduce) {
    *,
    *::before,
    *::after {
        animation-duration:.01ms!important;
        animation-iteration-count:1!important;
        transition-duration:.01ms!important;
    }
}
</style>
</head>

<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<main class="container wrap">

<div class="checkout-kicker">
    <i class="bi bi-stars"></i> LUMI BEAUTY <span>•</span> CHECKOUT
</div>

<h1 class="heading mb-2">
    Thông tin đặt hàng
    <i class="bi bi-stars" style="font-size:.62em;color:#d58aae"></i>
</h1>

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

<?php else: ?><div class="row g-4">

    <!-- CỘT THÔNG TIN ĐẶT HÀNG -->
    <div class="col-lg-7">

        <div class="panel mb-4">
            <h4 class="mb-4">
                <i class="bi bi-person-heart me-2"></i>
                Thông tin nhận hàng
            </h4>

            <form method="POST" id="checkoutForm">
                <input type="hidden" name="form_action" value="place_order">
                <input type="hidden" name="csrf_token"
                       value="<?= e($_SESSION['csrf_checkout']) ?>">

                <div class="mb-3">
                    <label class="form-label">Họ và tên người nhận</label>
                    <input type="text" name="ho_ten" class="form-control"
                           placeholder="Nhập họ và tên"
                           maxlength="100" required>
                </div>

                <div class="mb-3">
                    <label class="form-label">Số điện thoại</label>
                    <input type="tel" name="so_dien_thoai" class="form-control"
                           placeholder="Nhập số điện thoại"
                           maxlength="20" required>
                </div>

                <div class="mb-4">
                    <label class="form-label">Địa chỉ nhận hàng</label>
                    <textarea name="dia_chi" class="form-control" rows="3"
                              placeholder="Số nhà, đường, phường/xã, quận/huyện, tỉnh/thành"
                              maxlength="500" required></textarea>
                </div>

                <div class="detail-block">
                    <h4 class="mb-3">
                        <i class="bi bi-ticket-perforated me-2"></i>
                        Mã ưu đãi LUMI
                    </h4>

                    <div class="voucher-checkout-box mb-4">
                        <label class="form-label">
                            Nhập mã voucher của bạn
                        </label>

                        <div class="input-group">
                            <input type="text" name="ma_voucher"
                                   id="maVoucher" class="form-control"
                                   placeholder="Ví dụ: LUMI20"
                                   autocomplete="off">

                            <button type="button"
                                    class="btn btn-outline-danger"
                                    id="btnCheckVoucher">
                                Kiểm tra
                            </button>
                        </div>

                        <small class="text-muted d-block mt-2">
                            Voucher sẽ được kiểm tra lại khi bạn xác nhận đặt hàng.
                        </small>
                    </div>
                </div>

                <div class="detail-block">
                    <h4 class="mb-3">
                        <i class="bi bi-credit-card-heart me-2"></i>
                        Phương thức thanh toán
                    </h4>

                    <label class="payment-option d-flex align-items-center gap-3">
                        <input type="radio" name="payment" value="COD"
                               checked required>
                        <span>
                            <strong>Thanh toán khi nhận hàng (COD)</strong>
                            <small class="d-block text-muted">
                                Thanh toán trực tiếp cho nhân viên giao hàng.
                            </small>
                        </span>
                    </label>

                    <label class="payment-option d-flex align-items-center gap-3">
                        <input type="radio" name="payment"
                               value="Chuyển khoản ngân hàng" required>
                        <span>
                            <strong>Chuyển khoản ngân hàng</strong>
                            <small class="d-block text-muted">
                                Cửa hàng sẽ hướng dẫn thông tin chuyển khoản.
                            </small>
                        </span>
                    </label>
                </div>

                <button type="submit" class="btn btn-main w-100 mt-4">
                    <i class="bi bi-bag-heart me-2"></i>
                    XÁC NHẬN ĐẶT HÀNG
                    <i class="bi bi-stars ms-1"></i>
                </button>

            </form>
        </div>

    </div>

    <!-- CỘT ĐƠN HÀNG -->
    <div class="col-lg-5">

        <div class="panel mb-4">
            <h4 class="mb-3">
                <i class="bi bi-bag-check me-2"></i>
                Đơn hàng của bạn
            </h4>

            <?php foreach ($products as $p): ?>
                <?php
                    $image = trim((string)($p['hinh_anh'] ?? ''));
                    if ($image === '') {
                        $image = 'assets/images/no-image.png';
                    } elseif (
                        strpos($image, 'http://') !== 0 &&
                        strpos($image, 'https://') !== 0 &&
                        strpos($image, '/') !== 0
                    ) {
                        $image = 'assets/images/products/' . $image;
                    }
                ?>

                <div class="product-line">
                    <img src="<?= e($image) ?>"
                         alt="<?= e($p['ten_san_pham']) ?>"
                         onerror="this.src='assets/images/no-image.png'">

                    <div class="flex-grow-1">
                        <strong><?= e($p['ten_san_pham']) ?></strong>

                        <div class="muted small">
                            Số lượng: <?= (int)$p['qty'] ?>
                        </div>

                        <div class="price">
                            <?= money_vn($p['line_total']) ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>

            <div class="pt-3">
                <div class="d-flex justify-content-between mb-2">
                    <span class="muted">Tạm tính</span>
                    <strong><?= money_vn($total) ?></strong>
                </div>

                <div class="d-flex justify-content-between mb-2">
                    <span class="muted">Phí vận chuyển</span>
                    <strong>Được xác nhận sau</strong>
                </div>

                <div class="d-flex justify-content-between border-top pt-3 mt-3">
                    <strong>Tổng tiền hàng</strong>
                    <strong class="price fs-5">
                        <?= money_vn($total) ?>
                    </strong>
                </div>

                <small class="text-muted d-block mt-2">
                    Số tiền giảm từ voucher (nếu hợp lệ) sẽ được trừ khi tạo đơn hàng.
                </small>
            </div>
        </div>

    </div>
</div>

<?php endif; ?>

<?php if ($successOrderId > 0): ?>

    <!-- CHI TIẾT SẢN PHẨM SAU KHI ĐẶT HÀNG -->
    <div class="panel detail-block">
        <h4 class="mb-4">
            <i class="bi bi-stars me-2"></i>
            Thông tin sản phẩm đã đặt
        </h4>

        <?php foreach ($products as $p): ?>
            <?php $pid = (int)$p['id']; ?>

            <div class="row g-4 align-items-start mb-4">
                <div class="col-md-3">
                    <?php
                        $image = trim((string)($p['hinh_anh'] ?? ''));
                        if ($image === '') {
                            $image = 'assets/images/no-image.png';
                        } elseif (
                            strpos($image, 'http://') !== 0 &&
                            strpos($image, 'https://') !== 0 &&
                            strpos($image, '/') !== 0
                        ) {
                            $image = 'assets/images/products/' . $image;
                        }
                    ?>

                    <img src="<?= e($image) ?>"
                         class="img-fluid rounded-4"
                         alt="<?= e($p['ten_san_pham']) ?>"
                         onerror="this.src='assets/images/no-image.png'">
                </div>

                <div class="col-md-9">
                    <h5 class="fw-bold">
                        <?= e($p['ten_san_pham']) ?>
                    </h5>

                    <div class="price mb-2">
                        <?= money_vn($p['gia']) ?>
                    </div>

                    <?php if (!empty($p['thuong_hieu'])): ?>
                        <p class="mb-1">
                            <strong>Thương hiệu:</strong>
                            <?= e($p['thuong_hieu']) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($p['dung_tich'])): ?>
                        <p class="mb-1">
                            <strong>Dung tích:</strong>
                            <?= e($p['dung_tich']) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($p['xuat_xu'])): ?>
                        <p class="mb-1">
                            <strong>Xuất xứ:</strong>
                            <?= e($p['xuat_xu']) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($p['mo_ta'])): ?>
                        <p class="mb-1">
                            <strong>Mô tả:</strong>
                            <?= e($p['mo_ta']) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($p['thanh_phan'])): ?>
                        <p class="mb-1">
                            <strong>Thành phần:</strong>
                            <?= e($p['thanh_phan']) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($p['cong_dung'])): ?>
                        <p class="mb-1">
                            <strong>Công dụng:</strong>
                            <?= e($p['cong_dung']) ?>
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($p['huong_dan_su_dung'])): ?>
                        <p class="mb-1">
                            <strong>Hướng dẫn sử dụng:</strong>
                            <?= e($p['huong_dan_su_dung']) ?>
                        </p>
                    <?php endif; ?>
                </div>
            </div>

            <!-- ĐÁNH GIÁ SẢN PHẨM -->
            <div class="detail-block">
                <h5 class="fw-bold mb-3">
                    <i class="bi bi-chat-heart me-2"></i>
                    Đánh giá sản phẩm
                </h5>

                <?php if (!empty($canReview[$pid])): ?>

                    <form method="POST" class="mb-4">
                        <input type="hidden" name="form_action"
                               value="send_review">

                        <input type="hidden" name="csrf_token"
                               value="<?= e($_SESSION['csrf_review']) ?>">

                        <input type="hidden" name="san_pham_id"
                               value="<?= $pid ?>">

                        <div class="mb-3">
                            <label class="form-label">Chọn số sao</label>

                            <select name="so_sao" class="form-select" required>
                                <option value="5">★★★★★ - Rất hài lòng</option>
                                <option value="4">★★★★ - Hài lòng</option>
                                <option value="3">★★★ - Bình thường</option>
                                <option value="2">★★ - Chưa hài lòng</option>
                                <option value="1">★ - Không hài lòng</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Nội dung đánh giá</label>

                            <textarea name="noi_dung" class="form-control"
                                      rows="3"
                                      placeholder="Chia sẻ cảm nhận của bạn..."
                                      required></textarea>
                        </div>

                        <button type="submit" class="btn btn-main">
                            <i class="bi bi-send me-1"></i>
                            Gửi đánh giá
                        </button>
                    </form>

                <?php else: ?>

                    <p class="muted">
                        Bạn có thể đánh giá sản phẩm sau khi đơn hàng hoàn thành
                        và sản phẩm chưa được đánh giá.
                    </p>

                <?php endif; ?>

                <?php if (!empty($reviewsByProduct[$pid])): ?>

                    <h6 class="fw-bold mt-4">Đánh giá từ khách hàng</h6>

                    <?php foreach ($reviewsByProduct[$pid] as $review): ?>

                        <div class="review">
                            <div class="d-flex justify-content-between flex-wrap">
                                <strong>
                                    <?= e($review['ho_ten'] ?? 'Khách hàng') ?>
                                </strong>

                                <small class="muted">
                                    <?= e($review['ngay_tao']) ?>
                                </small>
                            </div>

                            <div class="stars">
                                <?= str_repeat('★', (int)$review['so_sao']) ?>
                                <?= str_repeat('☆', 5 - (int)$review['so_sao']) ?>
                            </div>

                            <p class="mb-0">
                                <?= nl2br(e($review['noi_dung'])) ?>
                            </p>
                        </div>

                    <?php endforeach; ?>

                <?php else: ?>

                    <p class="muted">
                        Sản phẩm chưa có đánh giá nào.
                    </p>

                <?php endif; ?>
            </div>

        <?php endforeach; ?>
    </div>

<?php endif; ?>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('btnCheckVoucher');
    const input = document.getElementById('maVoucher');

    if (btn && input) {
        btn.addEventListener('click', function () {
            input.value = input.value.trim().toUpperCase();
            input.focus();
        });
    }

    const checkoutForm = document.getElementById('checkoutForm');

    if (checkoutForm) {
        checkoutForm.addEventListener('submit', function () {
            const submitButton = checkoutForm.querySelector('button[type="submit"]');

            if (submitButton) {
                submitButton.disabled = true;
                submitButton.innerHTML =
                    '<span class="spinner-border spinner-border-sm me-2"></span>Đang xử lý đơn hàng...';
            }
        });
    }
});
</script>

</body>
</html>