
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . "/includes/db.php";

// ========================================
// 1. KIỂM TRA ĐĂNG NHẬP
// ========================================
if (!isset($_SESSION['nguoi_dung_id'])) {
    header("Location: login.php");
    exit;
}

$nguoi_dung_id = (int)$_SESSION['nguoi_dung_id'];

if (!isset($_SESSION['csrf_profile'])) {
    $_SESSION['csrf_profile'] = bin2hex(random_bytes(32));
}

$thong_bao = "";
$loi = "";

// ========================================
// 2. LẤY THÔNG TIN TÀI KHOẢN
// ========================================
$stmt = $conn->prepare(
    "SELECT id, ho_ten, email, so_dien_thoai, mat_khau
     FROM nguoi_dung
     WHERE id = ?
     LIMIT 1"
);

$stmt->bind_param("i", $nguoi_dung_id);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

$stmt->close();

if (!$user) {
    session_unset();
    session_destroy();

    header("Location: login.php");
    exit;
}

// ========================================
// 3. XỬ LÝ CẬP NHẬT
// ========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['cap_nhat'])) {

    if (!isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_profile'], $_POST['csrf_token'])) {

        $loi = "Yêu cầu không hợp lệ. Vui lòng thử lại.";

    } else {

        $ho_ten = trim($_POST['ho_ten'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $so_dien_thoai = trim($_POST['so_dien_thoai'] ?? '');

        $mat_khau_hien_tai = $_POST['mat_khau_hien_tai'] ?? '';
        $mat_khau_moi = $_POST['mat_khau_moi'] ?? '';
        $xac_nhan_mat_khau = $_POST['xac_nhan_mat_khau'] ?? '';

        // Kiểm tra dữ liệu
        if ($ho_ten === '') {
            $loi = "Vui lòng nhập họ tên.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $loi = "Email không hợp lệ.";
        } elseif ($so_dien_thoai !== ''
            && !preg_match('/^[0-9]{9,15}$/', $so_dien_thoai)) {

            $loi = "Số điện thoại phải từ 9 đến 15 chữ số.";

        } else {

            // Kiểm tra email trùng
            $stmt = $conn->prepare(
                "SELECT id
                 FROM nguoi_dung
                 WHERE email = ?
                   AND id <> ?
                 LIMIT 1"
            );

            $stmt->bind_param("si", $email, $nguoi_dung_id);
            $stmt->execute();

            $email_result = $stmt->get_result();
            $email_trung = $email_result->num_rows > 0;

            $stmt->close();

            if ($email_trung) {
                $loi = "Email này đã được sử dụng bởi tài khoản khác.";
            }
        }

        // ========================================
        // KIỂM TRA ĐỔI MẬT KHẨU
        // ========================================
        $doi_mat_khau = false;

        if ($loi === '' &&
            ($mat_khau_hien_tai !== ''
             || $mat_khau_moi !== ''
             || $xac_nhan_mat_khau !== '')) {

            if ($mat_khau_hien_tai === ''
                || $mat_khau_moi === ''
                || $xac_nhan_mat_khau === '') {

                $loi = "Vui lòng nhập đầy đủ thông tin đổi mật khẩu.";

            } elseif (!password_verify(
                $mat_khau_hien_tai,
                $user['mat_khau']
            )) {

                $loi = "Mật khẩu hiện tại không chính xác.";

            } elseif (strlen($mat_khau_moi) < 6
                || strlen($mat_khau_moi) > 20) {

                $loi = "Mật khẩu mới phải từ 6 đến 20 ký tự.";

            } elseif ($mat_khau_moi !== $xac_nhan_mat_khau) {

                $loi = "Mật khẩu xác nhận không khớp.";

            } else {

                $doi_mat_khau = true;
            }
        }

        // ========================================
        // CẬP NHẬT DATABASE
        // ========================================
        if ($loi === '') {

            if ($doi_mat_khau) {

                $mat_khau_hash = password_hash(
                    $mat_khau_moi,
                    PASSWORD_DEFAULT
                );

                $stmt = $conn->prepare(
                    "UPDATE nguoi_dung
                     SET ho_ten = ?,
                         email = ?,
                         so_dien_thoai = ?,
                         mat_khau = ?
                     WHERE id = ?"
                );

                $stmt->bind_param(
                    "ssssi",
                    $ho_ten,
                    $email,
                    $so_dien_thoai,
                    $mat_khau_hash,
                    $nguoi_dung_id
                );

            } else {

                $stmt = $conn->prepare(
                    "UPDATE nguoi_dung
                     SET ho_ten = ?,
                         email = ?,
                         so_dien_thoai = ?
                     WHERE id = ?"
                );

                $stmt->bind_param(
                    "sssi",
                    $ho_ten,
                    $email,
                    $so_dien_thoai,
                    $nguoi_dung_id
                );
            }

            if ($stmt->execute()) {

                $stmt->close();

                // Cập nhật session
                $_SESSION['ho_ten'] = $ho_ten;
                $_SESSION['email'] = $email;

                // Lấy lại dữ liệu mới nhất
                $stmt = $conn->prepare(
                    "SELECT id, ho_ten, email, so_dien_thoai, mat_khau
                     FROM nguoi_dung
                     WHERE id = ?
                     LIMIT 1"
                );

                $stmt->bind_param("i", $nguoi_dung_id);
                $stmt->execute();

                $result = $stmt->get_result();
                $user = $result->fetch_assoc();

                $stmt->close();

                $thong_bao = "Cập nhật thông tin tài khoản thành công.";

                // Xóa dữ liệu mật khẩu trên form
                $mat_khau_hien_tai = "";
                $mat_khau_moi = "";
                $xac_nhan_mat_khau = "";

            } else {

                $loi = "Không thể cập nhật tài khoản.";
                $stmt->close();
            }
        }
    }
}

// ========================================
// 4. HÀM ESCAPE
// ========================================
function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Tài khoản của tôi - LUMI BEAUTY</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <style>

        body {
            background: #fff8fb;
            font-family: Arial, sans-serif;
            color: #333;
        }

        .header {
            background: white;
            padding: 20px 0;
            border-bottom: 1px solid #f1dce5;
        }

        .logo {
            color: #a83263;
            font-size: 28px;
            font-weight: bold;
            text-decoration: none;
        }

        .page-title {
            color: #a83263;
            font-weight: bold;
        }

        .profile-card {
            background: white;
            border: 1px solid #f1dce5;
            border-radius: 15px;
            padding: 30px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.04);
        }

        .btn-lumi {
            background: #a83263;
            color: white;
            border: none;
        }

        .btn-lumi:hover {
            background: #85254c;
            color: white;
        }

        .btn-outline-lumi {
            color: #a83263;
            border: 1px solid #a83263;
        }

        .btn-outline-lumi:hover {
            background: #a83263;
            color: white;
        }

        .form-label {
            font-weight: bold;
        }

        .section-title {
            color: #a83263;
            font-weight: bold;
        }

        footer {
            background: #a83263;
            color: white;
            padding: 25px;
            margin-top: 50px;
            text-align: center;
        }

    </style>

</head>

<body>

<!-- ========================================
     HEADER
======================================== -->
<header class="header">

    <div class="container">

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

            <a href="index.php" class="logo">
                LUMI BEAUTY
            </a>

            <div class="d-flex gap-2 flex-wrap">

                <a href="index.php"
                   class="btn btn-outline-lumi btn-sm">
                    Trang chủ
                </a>

                <a href="my_orders.php"
                   class="btn btn-outline-lumi btn-sm">
                    Đơn hàng
                </a>

                <a href="logout.php"
                   class="btn btn-lumi btn-sm">
                    Đăng xuất
                </a>

            </div>

        </div>

    </div>

</header>

<!-- ========================================
     MAIN
======================================== -->
<main class="container py-5">

    <h2 class="page-title mb-2">
        Tài khoản của tôi
    </h2>

    <p class="text-muted mb-4">
        Quản lý thông tin cá nhân và mật khẩu của bạn.
    </p>

    <?php if ($thong_bao !== ''): ?>

        <div class="alert alert-success">
            <?= e($thong_bao) ?>
        </div>

    <?php endif; ?>

    <?php if ($loi !== ''): ?>

        <div class="alert alert-danger">
            <?= e($loi) ?>
        </div>

    <?php endif; ?>

    <div class="profile-card">

        <form method="POST">

            <input type="hidden"
                   name="csrf_token"
                   value="<?= e($_SESSION['csrf_profile']) ?>">

            <!-- THÔNG TIN CÁ NHÂN -->
            <h5 class="section-title mb-4">
                Thông tin cá nhân
            </h5>

            <div class="row">

                <div class="col-md-6 mb-3">

                    <label class="form-label">
                        Họ và tên
                    </label>

                    <input type="text"
                           name="ho_ten"
                           class="form-control"
                           required
                           maxlength="100"
                           value="<?= e($user['ho_ten']) ?>">

                </div>

                <div class="col-md-6 mb-3">

                    <label class="form-label">
                        Email
                    </label>

                    <input type="email"
                           name="email"
                           class="form-control"
                           required
                           value="<?= e($user['email']) ?>">

                </div>

                <div class="col-md-6 mb-3">

                    <label class="form-label">
                        Số điện thoại
                    </label>

                    <input type="text"
                           name="so_dien_thoai"
                           class="form-control"
                           maxlength="15"
                           value="<?= e($user['so_dien_thoai'] ?? '') ?>">

                </div>

            </div>

            <hr class="my-4">

            <!-- ĐỔI MẬT KHẨU -->
            <h5 class="section-title mb-3">
                Đổi mật khẩu
            </h5>

            <p class="text-muted">
                Nếu không muốn đổi mật khẩu, hãy để trống cả 3 ô.
            </p>

            <div class="row">

                <div class="col-md-4 mb-3">

                    <label class="form-label">
                        Mật khẩu hiện tại
                    </label>

                    <input type="password"
                           name="mat_khau_hien_tai"
                           class="form-control"
                           autocomplete="current-password">

                </div>

                <div class="col-md-4 mb-3">

                    <label class="form-label">
                        Mật khẩu mới
                    </label>

                    <input type="password"
                           name="mat_khau_moi"
                           class="form-control"
                           minlength="6"
                           maxlength="20"
                           autocomplete="new-password">

                </div>

                <div class="col-md-4 mb-3">

                    <label class="form-label">
                        Xác nhận mật khẩu mới
                    </label>

                    <input type="password"
                           name="xac_nhan_mat_khau"
                           class="form-control"
                           minlength="6"
                           maxlength="20"
                           autocomplete="new-password">

                </div>

            </div>

            <hr class="my-4">

            <!-- BUTTON -->
            <div class="d-flex justify-content-between flex-wrap gap-2">

                <a href="index.php"
                   class="btn btn-outline-lumi">
                    Quay lại trang chủ
                </a>

                <button type="submit"
                        name="cap_nhat"
                        class="btn btn-lumi px-4">
                    Cập nhật tài khoản
                </button>

            </div>

        </form>

    </div>

</main>

<!-- ========================================
     FOOTER
======================================== -->
<footer>

    <h5>LUMI BEAUTY</h5>

    <p class="mb-0">
        Chăm sóc sắc đẹp - Tỏa sáng mỗi ngày
    </p>

</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>

</html>
