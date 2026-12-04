
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once "includes/db.php";

$loi = "";
$email = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {

    $email = trim($_POST["email"] ?? "");
    $mat_khau = $_POST["mat_khau"] ?? "";

    if ($email == "" || $mat_khau == "") {
        $loi = "Vui lòng nhập email và mật khẩu.";
    } else {

        $stmt = $conn->prepare(
            "SELECT id, ho_ten, email, mat_khau, vai_tro, trang_thai
             FROM nguoi_dung
             WHERE email = ?
             LIMIT 1"
        );

        if (!$stmt) {
            $loi = "Lỗi truy vấn cơ sở dữ liệu.";
        } else {

            $stmt->bind_param("s", $email);
            $stmt->execute();

            $result = $stmt->get_result();
            $nguoi_dung = $result->fetch_assoc();

            if (
                $nguoi_dung &&
                password_verify(
                    $mat_khau,
                    $nguoi_dung["mat_khau"]
                )
            ) {

                if (
                    isset($nguoi_dung["trang_thai"]) &&
                    $nguoi_dung["trang_thai"] !== "hoat_dong"
                ) {
                    $loi = "Tài khoản của bạn hiện không hoạt động.";
                } else {

                    session_regenerate_id(true);

                    $_SESSION["nguoi_dung_id"] = $nguoi_dung["id"];
                    $_SESSION["ho_ten"] = $nguoi_dung["ho_ten"];
                    $_SESSION["email"] = $nguoi_dung["email"];
                    $_SESSION["vai_tro"] = $nguoi_dung["vai_tro"];

                    switch ($nguoi_dung["vai_tro"]) {

                        case "quan_tri":
                        case "quan_ly":
                        case "nhan_vien":
                            header("Location: admin/dashboard.php");
                            exit;

                        case "khach_hang":
                            header("Location: index.php");
                            exit;

                        default:
                            session_unset();
                            session_destroy();
                            $loi = "Vai trò tài khoản không hợp lệ.";
                    }
                }

            } else {
                $loi = "Email hoặc mật khẩu không chính xác.";
            }

            $stmt->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Đăng nhập - LUMI BEAUTY</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link rel="stylesheet"
          href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            min-height: 100vh;
            font-family: 'Segoe UI', Arial, sans-serif;
            background:
                radial-gradient(circle at 10% 10%, #ffe0ed, transparent 35%),
                radial-gradient(circle at 90% 90%, #f8d6e5, transparent 35%),
                #fff8fb;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 35px 15px;
        }

        a {
            text-decoration: none;
        }

        .login-wrapper {
            width: 100%;
            max-width: 1050px;
            min-height: 620px;
            display: grid;
            grid-template-columns: 1fr 1fr;
            background: rgba(255, 255, 255, 0.92);
            border-radius: 28px;
            overflow: hidden;
            box-shadow: 0 25px 70px rgba(157, 58, 105, 0.16);
            border: 1px solid rgba(255, 255, 255, 0.9);
        }

        /* BÊN TRÁI - THƯƠNG HIỆU */

        .login-banner {
            position: relative;
            overflow: hidden;
            padding: 55px 45px;
            background:
                linear-gradient(145deg, rgba(139, 35, 83, 0.88), rgba(225, 91, 151, 0.82)),
                url('https://images.unsplash.com/photo-1596462502278-27bfdc403348?auto=format&fit=crop&w=1000&q=85');

            background-size: cover;
            background-position: center;
            color: white;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .login-banner::before {
            content: "";
            position: absolute;
            width: 350px;
            height: 350px;
            border: 1px solid rgba(255,255,255,0.25);
            border-radius: 50%;
            right: -130px;
            top: -100px;
        }

        .login-banner::after {
            content: "";
            position: absolute;
            width: 250px;
            height: 250px;
            border: 1px solid rgba(255,255,255,0.2);
            border-radius: 50%;
            left: -100px;
            bottom: -100px;
        }

        .banner-content {
            position: relative;
            z-index: 2;
        }

        .brand-name {
            font-family: Georgia, serif;
            font-size: 34px;
            font-weight: bold;
            letter-spacing: 3px;
            color: white;
        }

        .brand-subtitle {
            font-size: 11px;
            letter-spacing: 5px;
            margin-top: 5px;
            opacity: 0.85;
        }

        .banner-title {
            font-family: Georgia, serif;
            font-size: 42px;
            line-height: 1.25;
            margin-top: 90px;
            margin-bottom: 20px;
        }

        .banner-description {
            font-size: 15px;
            line-height: 1.9;
            color: rgba(255,255,255,0.9);
            max-width: 350px;
        }

        .banner-bottom {
            position: relative;
            z-index: 2;
            font-size: 13px;
            letter-spacing: 1px;
            color: rgba(255,255,255,0.85);
        }

        /* BÊN PHẢI - FORM ĐĂNG NHẬP */

        .login-form-area {
            padding: 55px 55px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }

        .form-heading {
            margin-bottom: 35px;
        }

        .form-heading .small-title {
            color: #d45b91;
            font-size: 12px;
            font-weight: bold;
            letter-spacing: 3px;
            text-transform: uppercase;
        }

        .form-heading h2 {
            color: #53263d;
            font-family: Georgia, serif;
            font-size: 36px;
            font-weight: bold;
            margin-top: 12px;
            margin-bottom: 10px;
        }

        .form-heading p {
            color: #999;
            font-size: 14px;
        }

        .form-label {
            font-size: 13px;
            font-weight: 600;
            color: #66364e;
            margin-bottom: 9px;
        }

        .input-group-custom {
            position: relative;
            margin-bottom: 23px;
        }

        .input-group-custom .input-icon {
            position: absolute;
            left: 17px;
            top: 50%;
            transform: translateY(-50%);
            color: #d16a98;
            font-size: 18px;
            z-index: 3;
        }

        .input-custom {
            width: 100%;
            height: 54px;
            border: 1px solid #f0dce6;
            border-radius: 13px;
            padding: 12px 48px;
            background: #fffafd;
            outline: none;
            color: #53263d;
            font-size: 14px;
            transition: 0.3s;
        }

        .input-custom:focus {
            border-color: #d45b91;
            background: white;
            box-shadow: 0 0 0 4px rgba(212, 91, 145, 0.1);
        }

        .input-custom::placeholder {
            color: #c2a9b5;
        }

        .toggle-password {
            position: absolute;
            right: 15px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #bd8ba3;
            font-size: 18px;
            cursor: pointer;
            z-index: 4;
        }

        .login-options {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 3px 0 25px;
            font-size: 13px;
        }

        .form-check-label {
            color: #806879;
        }

        .form-check-input:checked {
            background-color: #d45b91;
            border-color: #d45b91;
        }

        .forgot-link {
            color: #d45b91;
            font-weight: 600;
        }

        .btn-login {
            width: 100%;
            height: 54px;
            border: none;
            border-radius: 13px;
            color: white;
            font-size: 15px;
            font-weight: bold;
            letter-spacing: 1px;
            background: linear-gradient(110deg, #b83270, #ed83b0);
            box-shadow: 0 8px 20px rgba(190, 54, 116, 0.23);
            transition: 0.3s;
        }

        .btn-login:hover {
            transform: translateY(-3px);
            box-shadow: 0 12px 25px rgba(190, 54, 116, 0.3);
            color: white;
        }

        .register-text {
            text-align: center;
            color: #947b89;
            font-size: 14px;
            margin-top: 28px;
        }

        .register-text a {
            color: #c23d7b;
            font-weight: bold;
        }

        .back-home {
            text-align: center;
            margin-top: 20px;
            font-size: 13px;
            color: #a18b97;
        }

        .back-home a {
            color: #c23d7b;
            font-weight: 600;
        }

        .error-message {
            border: none;
            border-left: 4px solid #dc3545;
            border-radius: 10px;
            background: #fff0f1;
            color: #a12b3a;
            font-size: 13px;
        }

        .decoration {
            position: absolute;
            color: rgba(255,255,255,0.6);
            font-size: 30px;
        }

        .decoration-one {
            top: 35%;
            right: 12%;
        }

        .decoration-two {
            bottom: 25%;
            left: 12%;
            font-size: 20px;
        }

        /* RESPONSIVE */

        @media (max-width: 768px) {
            body {
                padding: 20px 12px;
            }

            .login-wrapper {
                grid-template-columns: 1fr;
                max-width: 470px;
                min-height: auto;
            }

            .login-banner {
                min-height: 230px;
                padding: 28px;
            }

            .brand-name {
                font-size: 27px;
            }

            .banner-title {
                font-size: 27px;
                margin-top: 30px;
                margin-bottom: 8px;
            }

            .banner-description {
                font-size: 12px;
            }

            .banner-bottom {
                display: none;
            }

            .login-form-area {
                padding: 35px 25px;
            }

            .form-heading h2 {
                font-size: 30px;
            }
        }

    </style>

</head>

<body>

<div class="login-wrapper">

    <!-- BÊN TRÁI: GIỚI THIỆU THƯƠNG HIỆU -->

    <div class="login-banner">

        <div class="banner-content">

            <div class="brand-name">
                LUMI BEAUTY
            </div>

            <div class="brand-subtitle">
                BEAUTY • SKINCARE • LIFESTYLE
            </div>

            <div class="banner-title">
                Vẻ đẹp bắt đầu<br>
                từ sự yêu thương.
            </div>

            <p class="banner-description">
                Khám phá thế giới mỹ phẩm chính hãng,
                chăm sóc làn da và nâng niu vẻ đẹp
                tự nhiên của bạn mỗi ngày.
            </p>

        </div>

        <div class="banner-bottom">
            <i class="bi bi-stars"></i>
            BEAUTY IS YOUR OWN KIND OF MAGIC
        </div>

        <span class="decoration decoration-one">
            ✦
        </span>

        <span class="decoration decoration-two">
            ✧
        </span>

    </div>


    <!-- BÊN PHẢI: FORM ĐĂNG NHẬP -->

    <div class="login-form-area">

        <div class="form-heading">

            <div class="small-title">
                Welcome back
            </div>

            <h2>Đăng nhập</h2>

            <p>
                Chào mừng bạn quay trở lại với LUMI BEAUTY!
            </p>

        </div>


        <!-- THÔNG BÁO LỖI -->

        <?php if ($loi != ""): ?>

            <div class="alert error-message" role="alert">

                <i class="bi bi-exclamation-circle-fill me-2"></i>

                <?php echo htmlspecialchars($loi, ENT_QUOTES, 'UTF-8'); ?>

            </div>

        <?php endif; ?>


        <form method="POST" action="">

            <!-- EMAIL -->

            <label class="form-label">
                Địa chỉ Email
            </label>

            <div class="input-group-custom">

                <i class="bi bi-envelope input-icon"></i>

                <input
                    type="email"
                    name="email"
                    class="input-custom"
                    placeholder="Nhập địa chỉ email của bạn"
                    value="<?php echo htmlspecialchars($email, ENT_QUOTES, 'UTF-8'); ?>"
                    autocomplete="username"
                    required
                >

            </div>


            <!-- MẬT KHẨU -->

            <label class="form-label">
                Mật khẩu
            </label>

            <div class="input-group-custom">

                <i class="bi bi-lock input-icon"></i>

                <input
                    type="password"
                    name="mat_khau"
                    id="mat_khau"
                    class="input-custom"
                    placeholder="Nhập mật khẩu của bạn"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="toggle-password"
                    onclick="togglePassword()"
                    aria-label="Hiện hoặc ẩn mật khẩu"
                >
                    <i class="bi bi-eye" id="eyeIcon"></i>
                </button>

            </div>


            <!-- GHI NHỚ -->

            <div class="login-options">

                <div class="form-check">

                    <input
                        class="form-check-input"
                        type="checkbox"
                        id="remember"
                    >

                    <label class="form-check-label" for="remember">
                        Ghi nhớ tôi
                    </label>

                </div>

            </div>


            <!-- NÚT ĐĂNG NHẬP -->

            <button type="submit" class="btn-login">

                <i class="bi bi-box-arrow-in-right me-2"></i>

                ĐĂNG NHẬP

            </button>

        </form>


        <!-- ĐĂNG KÝ -->

        <div class="register-text">

            Chưa có tài khoản?

            <a href="register.php">
                Đăng ký ngay
            </a>

        </div>


        <!-- QUAY VỀ TRANG CHỦ -->

        <div class="back-home">

            <a href="index.php">

                <i class="bi bi-arrow-left me-1"></i>

                Quay về trang chủ

            </a>

        </div>

    </div>

</div>


<script>

    function togglePassword() {

        const password = document.getElementById("mat_khau");
        const eyeIcon = document.getElementById("eyeIcon");

        if (password.type === "password") {

            password.type = "text";

            eyeIcon.classList.remove("bi-eye");
            eyeIcon.classList.add("bi-eye-slash");

        } else {

            password.type = "password";

            eyeIcon.classList.remove("bi-eye-slash");
            eyeIcon.classList.add("bi-eye");

        }

    }

</script>

</body>
</html>
