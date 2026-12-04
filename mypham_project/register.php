<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/includes/db.php';

// ========================================
// 1. HÀM HỖ TRỢ
// ========================================

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function kiemTraTrung($conn, $cot, $gia_tri) {
    $sql = "SELECT id FROM nguoi_dung WHERE $cot = ? LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $gia_tri);
    $stmt->execute();
    $stmt->store_result();

    $ton_tai = $stmt->num_rows > 0;
    $stmt->close();

    return $ton_tai;
}

function xoaOtpDangKy() {
    unset($_SESSION['otp_dang_ky']);
}

// Khởi tạo biến
$loi = '';
$thong_bao = '';
$ho_ten = '';
$email = '';
$so_dien_thoai = '';
$otp_demo_display = '';

if (empty($_SESSION['csrf_register'])) {
    $_SESSION['csrf_register'] = bin2hex(random_bytes(32));
}

// Lấy thông tin đăng ký đang chờ xác nhận
$otp_pending = $_SESSION['otp_dang_ky'] ?? null;

if ($otp_pending && time() <= $otp_pending['het_han']) {
    $otp_demo_display = $otp_pending['ma_demo'] ?? '';
}

// ========================================
// 2. XỬ LÝ FORM
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Kiểm tra CSRF
    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_register'],
            $_POST['csrf_token']
        )
    ) {
        $loi = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';

    } else {

        $action = $_POST['action'] ?? '';

        // A. GỬI OTP MÔ PHỎNG
        if ($action === 'send_otp') {

            $ho_ten = trim($_POST['ho_ten'] ?? '');
            $email = strtolower(trim($_POST['email'] ?? ''));
            $so_dien_thoai = trim($_POST['so_dien_thoai'] ?? '');

            $mat_khau = $_POST['mat_khau'] ?? '';
            $xac_nhan_mat_khau = $_POST['xac_nhan_mat_khau'] ?? '';

            if ($ho_ten === '' || mb_strlen($ho_ten, 'UTF-8') < 2) {
                $loi = 'Vui lòng nhập họ tên hợp lệ.';
            }

            elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $loi = 'Địa chỉ email không hợp lệ.';
            }

            elseif (!preg_match(
                '/^[a-zA-Z0-9]+(?:\.[a-zA-Z0-9]+)*@gmail\.com$/i',
                $email
            )) {
                $loi = 'Vui lòng nhập Gmail hợp lệ. Tên Gmail chỉ được dùng chữ cái, số và dấu chấm.';
            }

            else {
                $ten_gmail = explode('@', $email)[0];

                if (strlen($ten_gmail) < 6 || strlen($ten_gmail) > 30) {
                    $loi = 'Tên Gmail phải có từ 6 đến 30 ký tự.';
                }
            }

            // Kiểm tra số điện thoại
            if ($loi === '') {
                if (!preg_match('/^0[0-9]{9}$/', $so_dien_thoai)) {
                    $loi = 'Số điện thoại phải có đúng 10 chữ số và bắt đầu bằng số 0.';
                }
            }

            // Kiểm tra mật khẩu
            if ($loi === '') {
                if (strlen($mat_khau) < 8) {
                    $loi = 'Mật khẩu phải có ít nhất 8 ký tự.';
                }
                elseif ($mat_khau !== $xac_nhan_mat_khau) {
                    $loi = 'Mật khẩu xác nhận không khớp.';
                }
            }

            // Kiểm tra Gmail và số điện thoại trùng
            if ($loi === '') {
                if (kiemTraTrung($conn, 'email', $email)) {
                    $loi = 'Gmail này đã được đăng ký.';
                }
                elseif (kiemTraTrung($conn, 'so_dien_thoai', $so_dien_thoai)) {
                    $loi = 'Số điện thoại này đã được sử dụng để đăng ký tài khoản.';
                }
            }

            // Tạo OTP mô phỏng
            if ($loi === '') {

                $ma_otp = (string)random_int(100000, 999999);

                $mat_khau_ma_hoa = password_hash(
                    $mat_khau,
                    PASSWORD_DEFAULT
                );

                $_SESSION['otp_dang_ky'] = [
                    'ho_ten' => $ho_ten,
                    'email' => $email,
                    'so_dien_thoai' => $so_dien_thoai,
                    'mat_khau' => $mat_khau_ma_hoa,
                    'otp_hash' => password_hash(
                        $ma_otp,
                        PASSWORD_DEFAULT
                    ),
                    'ma_demo' => $ma_otp,
                    'het_han' => time() + 300,
                    'so_lan_sai' => 0,
                    'gui_lai_sau' => time() + 60
                ];

                $otp_demo_display = $ma_otp;

                $thong_bao = 'Đã tạo mã OTP mô phỏng. Vui lòng nhập mã để xác nhận đăng ký.';
            }
        }

        // B. GỬI LẠI OTP MÔ PHỎNG
        elseif ($action === 'resend_otp') {

            if (empty($_SESSION['otp_dang_ky'])) {
                $loi = 'Không tìm thấy thông tin đăng ký. Vui lòng đăng ký lại.';

            } else {

                $pending = $_SESSION['otp_dang_ky'];

                if (time() > $pending['het_han']) {

                    xoaOtpDangKy();
                    $loi = 'Mã OTP đã hết hạn. Vui lòng đăng ký lại.';

                } elseif (time() < $pending['gui_lai_sau']) {

                    $con_lai = $pending['gui_lai_sau'] - time();
                    $loi = 'Vui lòng đợi ' . $con_lai . ' giây trước khi tạo mã mới.';

                } else {

                    $ma_otp = (string)random_int(100000, 999999);

                    $_SESSION['otp_dang_ky']['otp_hash'] =
                        password_hash($ma_otp, PASSWORD_DEFAULT);

                    $_SESSION['otp_dang_ky']['ma_demo'] = $ma_otp;
                    $_SESSION['otp_dang_ky']['het_han'] = time() + 300;
                    $_SESSION['otp_dang_ky']['so_lan_sai'] = 0;
                    $_SESSION['otp_dang_ky']['gui_lai_sau'] = time() + 60;

                    $otp_demo_display = $ma_otp;
                    $thong_bao = 'Đã tạo mã OTP mô phỏng mới.';
                }
            }
        }

        // C. XÁC NHẬN OTP VÀ TẠO TÀI KHOẢN
        elseif ($action === 'verify_otp') {

            $ma_nhap = trim($_POST['ma_otp'] ?? '');

            if (empty($_SESSION['otp_dang_ky'])) {
                $loi = 'Không tìm thấy thông tin đăng ký. Vui lòng đăng ký lại.';

            } else {

                $pending = $_SESSION['otp_dang_ky'];

                if (time() > $pending['het_han']) {

                    xoaOtpDangKy();
                    $loi = 'Mã OTP đã hết hạn. Vui lòng đăng ký lại.';

                } elseif ($pending['so_lan_sai'] >= 5) {

                    xoaOtpDangKy();
                    $loi = 'Bạn đã nhập sai OTP quá 5 lần. Vui lòng đăng ký lại.';

                } elseif (!preg_match('/^[0-9]{6}$/', $ma_nhap)) {

                    $_SESSION['otp_dang_ky']['so_lan_sai']++;
                    $loi = 'Mã OTP phải gồm đúng 6 chữ số.';

                } elseif (!password_verify($ma_nhap, $pending['otp_hash'])) {

                    $_SESSION['otp_dang_ky']['so_lan_sai']++;
                    $loi = 'Mã OTP không chính xác. Vui lòng kiểm tra lại.';

                } else {

                    try {

                        // Kiểm tra lại Gmail và số điện thoại
                        if (
                            kiemTraTrung($conn, 'email', $pending['email']) ||
                            kiemTraTrung($conn, 'so_dien_thoai', $pending['so_dien_thoai'])
                        ) {
                            throw new Exception(
                                'Gmail hoặc số điện thoại vừa được sử dụng bởi tài khoản khác.'
                            );
                        }

                        $vai_tro = 'khach_hang';

                        $stmt = $conn->prepare(
                            "INSERT INTO nguoi_dung
                            (ho_ten, email, mat_khau, so_dien_thoai, vai_tro)
                            VALUES (?, ?, ?, ?, ?)"
                        );

                        $stmt->bind_param(
                            "sssss",
                            $pending['ho_ten'],
                            $pending['email'],
                            $pending['mat_khau'],
                            $pending['so_dien_thoai'],
                            $vai_tro
                        );

                        if (!$stmt->execute()) {
                            throw new Exception(
                                'Không thể tạo tài khoản. Vui lòng thử lại.'
                            );
                        }

                        $stmt->close();

                        xoaOtpDangKy();

                        $_SESSION['thong_bao_dang_ky'] =
                            'Đăng ký tài khoản thành công! Vui lòng đăng nhập để tiếp tục.';

                        header('Location: index.php');
                        exit;

                    } catch (Throwable $ex) {
                        $loi = $ex->getMessage();
                    }
                }
            }
        }
    }
}

// Cập nhật trạng thái OTP sau khi xử lý POST
$otp_pending = $_SESSION['otp_dang_ky'] ?? null;

if ($otp_pending && time() > $otp_pending['het_han']) {
    xoaOtpDangKy();
    $otp_pending = null;
    $otp_demo_display = '';
}

?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký - LUMI BEAUTY</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            padding: 32px 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: "Segoe UI", Arial, sans-serif;
            background:
                radial-gradient(circle at 8% 12%, #ffe0ed, transparent 34%),
                radial-gradient(circle at 92% 88%, #f7d7e6, transparent 36%),
                #fff8fb;
        }

        a { text-decoration: none; }

        .register-wrapper {
            width: 100%;
            max-width: 1120px;
            min-height: 680px;
            display: grid;
            grid-template-columns: .9fr 1.1fr;
            overflow: hidden;
            border: 1px solid rgba(255,255,255,.9);
            border-radius: 28px;
            background: rgba(255,255,255,.95);
            box-shadow: 0 25px 70px rgba(157,58,105,.16);
        }

        .register-banner {
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 48px 42px;
            color: #fff;
            background:
                linear-gradient(145deg, rgba(120,31,75,.88), rgba(220,91,148,.80)),
                url("https://images.unsplash.com/photo-1596462502278-27bfdc403348?auto=format&fit=crop&w=1000&q=85");
            background-size: cover;
            background-position: center;
        }

        .register-banner::before,
        .register-banner::after {
            content: "";
            position: absolute;
            border: 1px solid rgba(255,255,255,.22);
            border-radius: 50%;
            pointer-events: none;
        }

        .register-banner::before {
            width: 360px;
            height: 360px;
            right: -150px;
            top: -110px;
        }

        .register-banner::after {
            width: 260px;
            height: 260px;
            left: -110px;
            bottom: -110px;
        }

        .banner-content, .banner-bottom {
            position: relative;
            z-index: 1;
        }

        .brand-name {
            font-family: Georgia, serif;
            font-size: 32px;
            font-weight: bold;
            letter-spacing: 3px;
        }

        .brand-subtitle {
            margin-top: 5px;
            font-size: 10px;
            letter-spacing: 4px;
            opacity: .88;
        }

        .banner-title {
            margin: 95px 0 18px;
            font-family: Georgia, serif;
            font-size: 39px;
            line-height: 1.25;
        }

        .banner-description {
            max-width: 340px;
            color: rgba(255,255,255,.9);
            font-size: 14px;
            line-height: 1.9;
        }

        .banner-bottom {
            font-size: 12px;
            letter-spacing: 1px;
            color: rgba(255,255,255,.85);
        }

        .register-form-area {
            padding: 42px 54px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .form-heading { margin-bottom: 25px; }

        .small-title {
            color: #d45b91;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 3px;
            text-transform: uppercase;
        }

        .form-heading h2 {
            margin: 9px 0;
            color: #53263d;
            font-family: Georgia, serif;
            font-size: 34px;
            font-weight: bold;
        }

        .form-heading p {
            margin: 0;
            color: #998590;
            font-size: 13px;
        }

        .form-label {
            margin-bottom: 7px;
            color: #66364e;
            font-size: 12px;
            font-weight: 650;
        }

        .field { margin-bottom: 15px; }

        .input-wrap { position: relative; }

        .input-icon {
            position: absolute;
            z-index: 2;
            top: 50%;
            left: 15px;
            transform: translateY(-50%);
            color: #d16a98;
            font-size: 16px;
        }

        .input-custom {
            width: 100%;
            height: 47px;
            padding: 10px 44px;
            border: 1px solid #f0dce6;
            border-radius: 11px;
            outline: none;
            background: #fffafd;
            color: #53263d;
            font-size: 13px;
            transition: .25s;
        }

        .input-custom:focus {
            border-color: #d45b91;
            background: #fff;
            box-shadow: 0 0 0 4px rgba(212,91,145,.09);
        }

        .input-custom::placeholder { color: #c2a9b5; }

        .toggle-password {
            position: absolute;
            z-index: 3;
            top: 50%;
            right: 13px;
            transform: translateY(-50%);
            border: 0;
            background: transparent;
            color: #bd8ba3;
            cursor: pointer;
            font-size: 17px;
        }

        .btn-register {
            width: 100%;
            min-height: 51px;
            margin-top: 7px;
            border: 0;
            border-radius: 12px;
            color: #fff;
            background: linear-gradient(110deg, #b83270, #ed83b0);
            box-shadow: 0 8px 20px rgba(190,54,116,.22);
            font-size: 13px;
            font-weight: 700;
            letter-spacing: .6px;
            transition: .25s;
        }

        .btn-register:hover {
            color: #fff;
            transform: translateY(-2px);
            box-shadow: 0 12px 24px rgba(190,54,116,.3);
        }

        .alert-custom {
            border: 0;
            border-left: 4px solid #dc3545;
            border-radius: 10px;
            background: #fff0f1;
            color: #a12b3a;
            font-size: 13px;
        }

        .alert-success-custom {
            border-left-color: #198754;
            background: #effaf3;
            color: #176b43;
        }

        .otp-summary {
            padding: 13px 15px;
            border-radius: 12px;
            background: #fff8fb;
            border: 1px solid #f3dce7;
            color: #745568;
            font-size: 13px;
        }

        .otp-box {
            margin: 16px 0 20px;
            padding: 17px;
            border: 1px dashed #d45b91;
            border-radius: 14px;
            background: linear-gradient(135deg, #fff1f7, #fffafd);
            text-align: center;
        }

        .otp-caption {
            color: #8b5570;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 1px;
        }

        .otp-code {
            margin-top: 6px;
            color: #c23d7b;
            font-size: 30px;
            font-weight: 800;
            letter-spacing: 9px;
        }

        .otp-note {
            margin-top: 12px;
            color: #9a8791;
            font-size: 11px;
            line-height: 1.6;
        }

        .secondary-btn {
            width: 100%;
            min-height: 45px;
            border: 1px solid #e8c5d6;
            border-radius: 11px;
            color: #b83270;
            background: #fff;
            font-size: 13px;
            font-weight: 600;
        }

        .secondary-btn:hover {
            background: #fff3f8;
            color: #9d285f;
        }

        .form-footer {
            margin-top: 20px;
            color: #947b89;
            font-size: 13px;
            text-align: center;
        }

        .form-footer a {
            color: #c23d7b;
            font-weight: 700;
        }

        .back-home {
            margin-top: 12px;
            font-size: 12px;
        }

        @media (max-width: 800px) {
            body { padding: 15px 10px; }

            .register-wrapper {
                max-width: 520px;
                grid-template-columns: 1fr;
                min-height: auto;
            }

            .register-banner {
                min-height: 205px;
                padding: 25px 28px;
            }

            .brand-name { font-size: 26px; }

            .banner-title {
                margin: 27px 0 8px;
                font-size: 27px;
            }

            .banner-description { font-size: 12px; }
            .banner-bottom { display: none; }

            .register-form-area { padding: 30px 25px; }
            .form-heading h2 { font-size: 29px; }
        }
    </style>
</head><body>

<div class="register-wrapper">

    <!-- BÊN TRÁI: GIỚI THIỆU THƯƠNG HIỆU -->

    <aside class="register-banner">

        <div class="banner-content">

            <div class="brand-name">
                LUMI BEAUTY
            </div>

            <div class="brand-subtitle">
                BEAUTY • SKINCARE • LIFESTYLE
            </div>

            <h1 class="banner-title">
                Bắt đầu hành trình<br>
                tỏa sáng của bạn.
            </h1>

            <p class="banner-description">
                Tạo tài khoản LUMI BEAUTY để khám phá sản phẩm làm đẹp,
                cập nhật ưu đãi và quản lý đơn hàng dễ dàng.
            </p>

        </div>

        <div class="banner-bottom">
            <i class="bi bi-stars"></i>
            YOUR BEAUTY, YOUR OWN STORY
        </div>

    </aside>


    <!-- BÊN PHẢI: FORM ĐĂNG KÝ -->

    <main class="register-form-area">

        <div class="form-heading">

            <div class="small-title">
                Join our beauty community
            </div>

            <h2>
                <?= $otp_pending ? 'Xác thực tài khoản' : 'Tạo tài khoản' ?>
            </h2>

            <p>
                <?= $otp_pending
                    ? 'Hoàn tất xác nhận để trở thành thành viên LUMI BEAUTY.'
                    : 'Điền thông tin bên dưới để gia nhập LUMI BEAUTY.' ?>
            </p>

        </div>


        <!-- THÔNG BÁO LỖI -->

        <?php if ($loi !== ''): ?>

            <div class="alert alert-custom" role="alert">

                <i class="bi bi-exclamation-circle-fill me-2"></i>

                <?= e($loi) ?>

            </div>

        <?php endif; ?>


        <!-- THÔNG BÁO THÀNH CÔNG -->

        <?php if ($thong_bao !== ''): ?>

            <div class="alert alert-custom alert-success-custom" role="alert">

                <i class="bi bi-check-circle-fill me-2"></i>

                <?= e($thong_bao) ?>

            </div>

        <?php endif; ?>


        <!-- ===================================
             FORM XÁC NHẬN OTP
        ==================================== -->

        <?php if ($otp_pending): ?>

            <div class="otp-summary mb-3">

                <div class="mb-2">

                    <i class="bi bi-envelope-heart me-2"></i>

                    <strong>Gmail:</strong>

                    <?= e($otp_pending['email']) ?>

                </div>

                <div>

                    <i class="bi bi-telephone me-2"></i>

                    <strong>Số điện thoại:</strong>

                    <?= e($otp_pending['so_dien_thoai']) ?>

                </div>

            </div>


            <!-- HIỂN THỊ OTP MÔ PHỎNG -->

            <?php if ($otp_demo_display !== ''): ?>

                <div class="otp-box">

                    <div class="otp-caption">

                        <i class="bi bi-shield-lock me-1"></i>

                        MÃ OTP MÔ PHỎNG DÀNH CHO ĐỒ ÁN

                    </div>

                    <div class="otp-code">

                        <?= e($otp_demo_display) ?>

                    </div>

                </div>

            <?php endif; ?>


            <!-- FORM NHẬP OTP -->

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_register']) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="verify_otp"
                >

                <div class="field">

                    <label class="form-label" for="ma_otp">

                        Nhập mã OTP gồm 6 chữ số

                    </label>

                    <div class="input-wrap">

                        <i class="bi bi-key input-icon"></i>

                        <input
                            type="text"
                            id="ma_otp"
                            name="ma_otp"
                            class="input-custom text-center"
                            maxlength="6"
                            pattern="[0-9]{6}"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            placeholder="Nhập mã OTP"
                            required
                        >

                    </div>

                </div>


                <button type="submit" class="btn-register">

                    <i class="bi bi-check2-circle me-2"></i>

                    XÁC NHẬN VÀ TẠO TÀI KHOẢN

                </button>

            </form>


            <!-- FORM TẠO LẠI OTP -->

            <form method="POST" class="mt-3">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_register']) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="resend_otp"
                >

                <button type="submit" class="secondary-btn">

                    <i class="bi bi-arrow-clockwise me-2"></i>

                    TẠO MÃ OTP MỚI

                </button>

            </form>


            <div class="otp-note text-center">

                Mã OTP có hiệu lực trong 5 phút.
                Bạn được nhập sai tối đa 5 lần.

            </div>


        <?php else: ?>


            <!-- ===================================
                 FORM ĐĂNG KÝ TÀI KHOẢN
            ==================================== -->

            <form method="POST">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_register']) ?>"
                >

                <input
                    type="hidden"
                    name="action"
                    value="send_otp"
                >


                <!-- HỌ VÀ TÊN -->

                <div class="field">

                    <label class="form-label" for="ho_ten">

                        Họ và tên

                    </label>

                    <div class="input-wrap">

                        <i class="bi bi-person input-icon"></i>

                        <input
                            type="text"
                            id="ho_ten"
                            name="ho_ten"
                            class="input-custom"
                            value="<?= e($ho_ten) ?>"
                            maxlength="100"
                            autocomplete="name"
                            required
                        >

                    </div>

                </div>


                <!-- GMAIL -->

                <div class="field">

                    <label class="form-label" for="email">

                        Địa chỉ Gmail

                    </label>

                    <div class="input-wrap">

                        <i class="bi bi-envelope input-icon"></i>

                        <input
                            type="email"
                            id="email"
                            name="email"
                            class="input-custom"
                            value="<?= e($email) ?>"
                            autocomplete="email"
                            required
                        >

                    </div>

                </div>


                <!-- SỐ ĐIỆN THOẠI -->

                <div class="field">

                    <label class="form-label" for="so_dien_thoai">

                        Số điện thoại

                    </label>

                    <div class="input-wrap">

                        <i class="bi bi-telephone input-icon"></i>

                        <input
                            type="tel"
                            id="so_dien_thoai"
                            name="so_dien_thoai"
                            class="input-custom"
                            value="<?= e($so_dien_thoai) ?>"
                            maxlength="10"
                            minlength="10"
                            pattern="0[0-9]{9}"
                            inputmode="numeric"
                            autocomplete="tel"
                            required
                        >

                    </div>

                </div>


                <!-- MẬT KHẨU -->

                <div class="field">

                    <label class="form-label" for="mat_khau">

                        Mật khẩu

                    </label>

                    <div class="input-wrap">

                        <i class="bi bi-lock input-icon"></i>

                        <input
                            type="password"
                            id="mat_khau"
                            name="mat_khau"
                            class="input-custom"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            onclick="togglePassword('mat_khau', 'eye1')"
                            aria-label="Hiện hoặc ẩn mật khẩu"
                        >

                            <i class="bi bi-eye" id="eye1"></i>

                        </button>

                    </div>

                </div>


                <!-- XÁC NHẬN MẬT KHẨU -->

                <div class="field">

                    <label
                        class="form-label"
                        for="xac_nhan_mat_khau"
                    >

                        Xác nhận mật khẩu

                    </label>

                    <div class="input-wrap">

                        <i class="bi bi-shield-lock input-icon"></i>

                        <input
                            type="password"
                            id="xac_nhan_mat_khau"
                            name="xac_nhan_mat_khau"
                            class="input-custom"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="toggle-password"
                            onclick="togglePassword('xac_nhan_mat_khau', 'eye2')"
                            aria-label="Hiện hoặc ẩn mật khẩu xác nhận"
                        >

                            <i class="bi bi-eye" id="eye2"></i>

                        </button>

                    </div>

                </div>


                <!-- NÚT ĐĂNG KÝ -->

                <button type="submit" class="btn-register">

                    <i class="bi bi-stars me-2"></i>

                    KIỂM TRA THÔNG TIN VÀ TẠO MÃ OTP

                </button>

            </form>

        <?php endif; ?>


        <!-- LIÊN KẾT ĐĂNG NHẬP -->

        <div class="form-footer">

            Đã có tài khoản?

            <a href="login.php">
                Đăng nhập ngay
            </a>

            <div class="back-home">

                <a href="index.php">

                    <i class="bi bi-arrow-left me-1"></i>

                    Quay về trang chủ

                </a>

            </div>

        </div>

    </main>

</div>


<!-- JAVASCRIPT HIỆN / ẨN MẬT KHẨU -->

<script>

function togglePassword(inputId, iconId) {

    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);

    if (input.type === "password") {

        input.type = "text";

        icon.classList.remove("bi-eye");
        icon.classList.add("bi-eye-slash");

    } else {

        input.type = "password";

        icon.classList.remove("bi-eye-slash");
        icon.classList.add("bi-eye");

    }

}

</script>

</body>
</html>