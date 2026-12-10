
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once "../includes/db.php";

$loi = "";
$email_nhap = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $mat_khau = $_POST["mat_khau"] ?? "";
    $email_nhap = $email;

    if ($email === "" || $mat_khau === "") {

        $loi = "Vui lòng nhập đầy đủ email và mật khẩu.";

    } else {

        $sql = "SELECT id, ho_ten, email, mat_khau, vai_tro, trang_thai
                FROM nguoi_dung
                WHERE email = ?
                LIMIT 1";

        $stmt = $conn->prepare($sql);

        if (!$stmt) {

            $loi = "Không thể thực hiện truy vấn. Vui lòng thử lại.";

        } else {

            $stmt->bind_param("s", $email);
            $stmt->execute();

            $result = $stmt->get_result();
            $nguoi_dung = $result->fetch_assoc();

            if (
                $nguoi_dung &&
                password_verify($mat_khau, $nguoi_dung["mat_khau"])
            ) {

                if ($nguoi_dung["trang_thai"] !== "hoat_dong") {

                    $loi = "Tài khoản đã bị khóa hoặc không còn hoạt động.";

                } else {

                    $vai_tro_hop_le = [
                        "nhan_vien",
                        "quan_ly",
                        "quan_tri"
                    ];

                    if (
                        in_array(
                            $nguoi_dung["vai_tro"],
                            $vai_tro_hop_le,
                            true
                        )
                    ) {

                        session_regenerate_id(true);

                        $_SESSION["nguoi_dung_id"] = $nguoi_dung["id"];
                        $_SESSION["ho_ten"] = $nguoi_dung["ho_ten"];
                        $_SESSION["email"] = $nguoi_dung["email"];
                        $_SESSION["vai_tro"] = $nguoi_dung["vai_tro"];

                        header("Location: dashboard.php");
                        exit;

                    } else {

                        $loi = "Tài khoản không có quyền truy cập khu vực nội bộ.";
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

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Đăng nhập quản trị | LUMI BEAUTY</title>

    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
          rel="stylesheet">

    <style>

        :root {
            --pink: #b85d82;
            --pink-dark: #91415f;
            --pink-light: #fff2f6;
            --ink: #392832;
            --muted: #887982;
            --line: #eadde3;
        }

        * {
            box-sizing: border-box;
        }

        body {
            min-height: 100vh;
            margin: 0;
            padding: 28px;

            display: flex;
            align-items: center;
            justify-content: center;

            font-family: "Segoe UI", Arial, sans-serif;
            color: var(--ink);

            background:
                radial-gradient(
                    circle at 10% 15%,
                    rgba(232,166,190,.25),
                    transparent 30%
                ),
                radial-gradient(
                    circle at 90% 85%,
                    rgba(184,93,130,.14),
                    transparent 28%
                ),
                #fff8fa;
        }

        /* KHUNG ĐĂNG NHẬP */

        .auth-shell {
            width: min(1080px, 100%);
            min-height: 650px;

            display: grid;
            grid-template-columns: 0.92fr 1.08fr;

            overflow: hidden;

            background: #fff;
            border: 1px solid rgba(184,93,130,.12);
            border-radius: 28px;

            box-shadow: 0 24px 75px rgba(91,43,65,.14);
        }

        /* BÊN TRÁI - BANNER */

        .visual-panel {
            position: relative;
            isolation: isolate;

            display: flex;
            flex-direction: column;
            justify-content: space-between;

            padding: 48px;
            color: #fff;

            background:
                linear-gradient(
                    145deg,
                    rgba(73,31,52,.86),
                    rgba(173,76,116,.72)
                ),
                url("https://images.unsplash.com/photo-1596462502278-27bfdc403348?auto=format&fit=crop&w=1400&q=85")
                center/cover;
        }

        .visual-panel:after {
            content: "";
            position: absolute;
            inset: 0;
            z-index: -1;

            background: linear-gradient(
                0deg,
                rgba(49,19,34,.38),
                transparent 65%
            );
        }

        .brand-lockup {
            display: flex;
            align-items: center;
            gap: 13px;
        }

        .brand-mark {
            width: 46px;
            height: 46px;

            display: grid;
            place-items: center;

            border: 1px solid rgba(255,255,255,.65);
            border-radius: 15px;

            font-size: 23px;
            background: rgba(255,255,255,.12);
        }

        .brand-name {
            font-size: 19px;
            font-weight: 750;
            letter-spacing: 3px;
        }

        .brand-caption {
            font-size: 10px;
            letter-spacing: 2.5px;
            opacity: .8;
        }

        .visual-copy {
            max-width: 390px;
        }

        .eyebrow {
            display: inline-block;

            padding: 8px 13px;
            margin-bottom: 19px;

            border: 1px solid rgba(255,255,255,.4);
            border-radius: 99px;

            font-size: 10px;
            letter-spacing: 2px;
            text-transform: uppercase;

            background: rgba(255,255,255,.1);
        }

        .visual-copy h1 {
            font-family: Georgia, serif;
            font-size: clamp(36px, 4vw, 52px);
            line-height: 1.12;
            font-weight: 500;

            margin: 0 0 18px;
        }

        .visual-copy p {
            color: rgba(255,255,255,.85);
            line-height: 1.85;
            font-size: 14px;
        }

        .visual-footer {
            font-size: 11px;
            letter-spacing: 1.5px;
            color: rgba(255,255,255,.75);
        }

        /* BÊN PHẢI - FORM */

        .form-panel {
            display: flex;
            flex-direction: column;
            justify-content: center;

            padding: 58px clamp(30px, 6vw, 72px);
        }

        .mobile-brand {
            display: none;
        }

        .form-kicker {
            color: var(--pink);
            font-size: 11px;
            font-weight: 750;
            letter-spacing: 2.5px;
            text-transform: uppercase;
            text-align: center;
        }

        .form-title {
            margin: 12px 0 9px;

            text-align: center;
            font-family: Georgia, serif;
            font-size: 35px;
            font-weight: 500;
        }

        .form-subtitle {
            color: var(--muted);
            text-align: center;
            font-size: 14px;
            margin-bottom: 28px;
        }

        /* THÔNG BÁO BẢO MẬT */

        .security-note {
            display: flex;
            gap: 12px;
            align-items: flex-start;

            padding: 15px 16px;
            margin-bottom: 25px;

            color: #795365;
            background: var(--pink-light);

            border: 1px solid #f4e1e9;
            border-radius: 14px;

            font-size: 12px;
            line-height: 1.65;
        }

        .security-note i {
            color: var(--pink);
            font-size: 17px;
        }

        /* Ô NHẬP */

        .form-label {
            color: #55434c;
            font-size: 13px;
            font-weight: 650;
            margin-bottom: 8px;
        }

        .input-wrap {
            position: relative;
        }

        .input-wrap > i {
            position: absolute;
            top: 50%;
            left: 16px;
            transform: translateY(-50%);

            color: #b18a9b;
            font-size: 17px;
            pointer-events: none;
        }

        .form-control {
            min-height: 52px;

            padding: 12px 48px 12px 46px;

            border: 1px solid var(--line);
            border-radius: 13px;

            color: var(--ink);
            font-size: 14px;
        }

        .form-control::placeholder {
            color: #b6a8af;
        }

        .form-control:focus {
            border-color: #c77b9b;

            box-shadow:
                0 0 0 4px rgba(184,93,130,.11);
        }

        /* NÚT HIỆN MẬT KHẨU */

        .toggle-password {
            position: absolute;
            top: 50%;
            right: 13px;
            transform: translateY(-50%);

            border: 0;
            background: transparent;

            color: #987987;
            padding: 5px 7px;
        }

        /* NÚT ĐĂNG NHẬP */

        .btn-submit {
            width: 100%;
            min-height: 53px;
            margin-top: 9px;

            border: 0;
            border-radius: 13px;

            color: white;

            background: linear-gradient(
                100deg,
                #c87598,
                #a64e75
            );

            font-size: 13px;
            font-weight: 750;
            letter-spacing: 1.2px;

            box-shadow: 0 9px 20px rgba(166,78,117,.2);

            transition: transform .2s, box-shadow .2s;
        }

        .btn-submit:hover {
            color: white;
            transform: translateY(-2px);

            box-shadow: 0 13px 25px rgba(166,78,117,.28);

            background: linear-gradient(
                100deg,
                #b96589,
                #91415f
            );
        }

        /* QUAY LẠI WEBSITE */

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 7px;

            color: var(--pink-dark);
            text-decoration: none;

            font-size: 13px;
            font-weight: 650;
        }

        .back-link:hover {
            color: var(--pink);
        }

        .bottom-line {
            border-top: 1px solid #f1e8ec;

            margin-top: 30px;
            padding-top: 20px;

            text-align: center;
        }

        .copyright {
            color: #b0a1a9;
            font-size: 11px;

            margin-top: 24px;
            text-align: center;
        }

        /* RESPONSIVE */

        @media (max-width: 800px) {

            body {
                padding: 15px;
            }

            .auth-shell {
                grid-template-columns: 1fr;
                min-height: auto;
                max-width: 520px;
            }

            .visual-panel {
                display: none;
            }

            .form-panel {
                padding: 42px 28px 30px;
            }

            .mobile-brand {
                display: block;

                text-align: center;
                color: var(--pink-dark);

                font-weight: 800;
                letter-spacing: 3px;

                margin-bottom: 28px;
            }

            .mobile-brand small {
                display: block;

                color: var(--muted);
                font-size: 9px;
                letter-spacing: 2px;

                margin-top: 5px;
            }
        }

        @media (max-width: 380px) {

            .form-panel {
                padding-left: 20px;
                padding-right: 20px;
            }

            .form-title {
                font-size: 30px;
            }
        }

    </style>

</head>

<body>

<div class="auth-shell">

    <!-- BÊN TRÁI: THƯƠNG HIỆU -->

    <aside class="visual-panel">

        <div class="brand-lockup">

            <div class="brand-mark">
                <i class="bi bi-flower1"></i>
            </div>

            <div>
                <div class="brand-name">
                    LUMI BEAUTY
                </div>

                <div class="brand-caption">
                    BEAUTY • CARE • CONFIDENCE
                </div>
            </div>

        </div>

        <div class="visual-copy">

            <span class="eyebrow">
                ADMINISTRATION PORTAL
            </span>

            <h1>
                Quản trị tinh tế.
                <br>
                Vận hành hiệu quả.
            </h1>

            <p>
                Không gian làm việc dành riêng cho đội ngũ
                LUMI BEAUTY. Theo dõi và quản lý hoạt động
                kinh doanh mỹ phẩm một cách tập trung, an toàn.
            </p>

        </div>

        <div class="visual-footer">
            © LUMI BEAUTY — INTERNAL SYSTEM
        </div>

    </aside>


    <!-- BÊN PHẢI: FORM ĐĂNG NHẬP -->

    <main class="form-panel">

        <div class="mobile-brand">
            LUMI BEAUTY

            <small>
                ADMINISTRATION PORTAL
            </small>
        </div>

        <div class="form-kicker">
            Welcome back
        </div>

        <h2 class="form-title">
            ĐĂNG NHẬP HỆ THỐNG
        </h2>


        <!-- THÔNG BÁO BẢO MẬT -->

        <div class="security-note">

            <i class="bi bi-shield-lock-fill"></i>

            <div>
                <strong>Khu vực được bảo vệ</strong>
            </div>

        </div>


        <!-- THÔNG BÁO LỖI -->

        <?php if ($loi !== ""): ?>

            <div class="alert alert-danger py-3" role="alert">

                <i class="bi bi-exclamation-circle me-2"></i>

                <?php
                echo htmlspecialchars(
                    $loi,
                    ENT_QUOTES,
                    "UTF-8"
                );
                ?>

            </div>

        <?php endif; ?>


        <!-- FORM ĐĂNG NHẬP -->

        <form method="POST" action="login.php">

            <!-- EMAIL -->

            <div class="mb-3">

                <label for="email" class="form-label">
                    Email tài khoản
                </label>

                <div class="input-wrap">

                    <i class="bi bi-envelope"></i>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        class="form-control"
                        autocomplete="username"
                        value="<?php
                            echo htmlspecialchars(
                                $email_nhap,
                                ENT_QUOTES,
                                "UTF-8"
                            );
                        ?>"
                        required
                    >

                </div>

            </div>


            <!-- MẬT KHẨU -->

            <div class="mb-3">

                <label for="mat_khau" class="form-label">
                    Mật khẩu
                </label>

                <div class="input-wrap">

                    <i class="bi bi-lock"></i>

                    <input
                        type="password"
                        id="mat_khau"
                        name="mat_khau"
                        class="form-control"
                        autocomplete="current-password"
                        required
                    >

                    <button
                        type="button"
                        class="toggle-password"
                        id="togglePassword"
                        aria-label="Hiện mật khẩu"
                        title="Hiện/ẩn mật khẩu"
                    >
                        <i class="bi bi-eye"></i>
                    </button>

                </div>

            </div>


            <!-- NÚT ĐĂNG NHẬP -->

            <button type="submit" class="btn btn-submit">

                ĐĂNG NHẬP

                <i class="bi bi-arrow-right ms-2"></i>

            </button>

        </form>


        <!-- QUAY LẠI WEBSITE -->

        <div class="bottom-line">

            <a href="../index.php" class="back-link">

                <i class="bi bi-arrow-left"></i>

                Quay lại website LUMI BEAUTY

            </a>

        </div>


        <div class="copyright">

            © <?php echo date("Y"); ?>
            LUMI BEAUTY. All rights reserved.

        </div>

    </main>

</div>


<!-- JAVASCRIPT HIỆN / ẨN MẬT KHẨU -->

<script>

document.getElementById("togglePassword").addEventListener(
    "click",
    function () {

        const input = document.getElementById("mat_khau");

        const icon = this.querySelector("i");

        const dangHien = input.type === "password";

        input.type = dangHien ? "text" : "password";

        icon.classList.toggle("bi-eye", !dangHien);

        icon.classList.toggle("bi-eye-slash", dangHien);

        this.setAttribute(
            "aria-label",
            dangHien ? "Ẩn mật khẩu" : "Hiện mật khẩu"
        );

    }
);

</script>

</body>
</html>
