<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../includes/db.php';

function profileE($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (empty($_SESSION['nguoi_dung_id'])) {
    header('Location: ../login.php');
    exit;
}

$userId = (int) $_SESSION['nguoi_dung_id'];
$errors = [];
$success = '';

if (empty($_SESSION['csrf_profile'])) {
    $_SESSION['csrf_profile'] = bin2hex(random_bytes(32));
}

// Lấy thông tin tài khoản hiện tại
$stmt = $conn->prepare('SELECT id, ho_ten, email, so_dien_thoai, mat_khau FROM nguoi_dung WHERE id = ? LIMIT 1');
$stmt->bind_param('i', $userId);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    session_unset();
    session_destroy();
    header('Location: ../login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    if (!hash_equals($_SESSION['csrf_profile'], $token)) {
        $errors[] = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang và thử lại.';
    }

    $hoTen = trim((string)($_POST['ho_ten'] ?? ''));
    $soDienThoai = trim((string)($_POST['so_dien_thoai'] ?? ''));
    $matKhauHienTai = (string)($_POST['mat_khau_hien_tai'] ?? '');
    $matKhauMoi = (string)($_POST['mat_khau_moi'] ?? '');
    $xacNhanMatKhau = (string)($_POST['xac_nhan_mat_khau'] ?? '');

    if ($hoTen === '' || mb_strlen($hoTen, 'UTF-8') < 2 || mb_strlen($hoTen, 'UTF-8') > 100) {
        $errors[] = 'Họ và tên phải từ 2 đến 100 ký tự.';
    }
    if ($soDienThoai !== '' && !preg_match('/^0[0-9]{9}$/', $soDienThoai)) {
        $errors[] = 'Số điện thoại phải gồm 10 chữ số và bắt đầu bằng số 0.';
    }

    $doiMatKhau = ($matKhauHienTai !== '' || $matKhauMoi !== '' || $xacNhanMatKhau !== '');
    if ($doiMatKhau) {
        if ($matKhauHienTai === '' || $matKhauMoi === '' || $xacNhanMatKhau === '') {
            $errors[] = 'Để đổi mật khẩu, bạn cần nhập đủ cả 3 ô mật khẩu.';
        } elseif (!password_verify($matKhauHienTai, $user['mat_khau'])) {
            $errors[] = 'Mật khẩu hiện tại không chính xác.';
        } elseif (strlen($matKhauMoi) < 8 || strlen($matKhauMoi) > 72) {
            $errors[] = 'Mật khẩu mới phải từ 8 đến 72 ký tự.';
        } elseif ($matKhauMoi !== $xacNhanMatKhau) {
            $errors[] = 'Mật khẩu xác nhận không khớp.';
        }
    }

    if (!$errors) {
        if ($doiMatKhau) {
            $hash = password_hash($matKhauMoi, PASSWORD_DEFAULT);
            $update = $conn->prepare('UPDATE nguoi_dung SET ho_ten = ?, so_dien_thoai = ?, mat_khau = ? WHERE id = ?');
            $update->bind_param('sssi', $hoTen, $soDienThoai, $hash, $userId);
        } else {
            $update = $conn->prepare('UPDATE nguoi_dung SET ho_ten = ?, so_dien_thoai = ? WHERE id = ?');
            $update->bind_param('ssi', $hoTen, $soDienThoai, $userId);
        }

        if ($update->execute()) {
            $success = 'Thông tin tài khoản đã được cập nhật thành công.';
            $update->close();
            $stmt = $conn->prepare('SELECT id, ho_ten, email, so_dien_thoai, mat_khau FROM nguoi_dung WHERE id = ? LIMIT 1');
            $stmt->bind_param('i', $userId);
            $stmt->execute();
            $user = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            $_SESSION['ho_ten'] = $user['ho_ten'];
            $_SESSION['csrf_profile'] = bin2hex(random_bytes(32));
        } else {
            $errors[] = 'Không thể cập nhật tài khoản. Vui lòng thử lại.';
            $update->close();
        }
    }
}

$tenHienThi = trim((string)($user['ho_ten'] ?? ''));
$kyTuDau = $tenHienThi !== '' ? mb_strtoupper(mb_substr($tenHienThi, 0, 1, 'UTF-8'), 'UTF-8') : 'L';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Tài khoản của tôi - LUMI BEAUTY</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root{--lumi:#8e244d;--dark:#70203f;--mid:#b83b68;--soft:#f8e8ef;--page:#fff7fa;--ink:#33252c;--muted:#887982;--line:#f0e3e9}
*{box-sizing:border-box}body{margin:0;background:var(--page);font-family:Arial,sans-serif;color:var(--ink)}
.topbar{background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:20}.topbar-inner{max-width:1240px;margin:auto;min-height:82px;padding:14px 22px;display:flex;align-items:center;justify-content:space-between;gap:20px}.brand{text-decoration:none;color:var(--dark);font-family:Georgia,serif;font-size:27px;font-weight:bold;letter-spacing:2px;line-height:1}.brand small{display:block;font:700 9px Arial,sans-serif;letter-spacing:4px;text-align:center;margin-top:6px;color:var(--muted)}
.navlinks{display:flex;align-items:center;gap:10px;flex-wrap:wrap}.navlinks a{text-decoration:none;border:1px solid #d9b8c6;color:var(--dark);padding:9px 15px;border-radius:9px;font-size:14px}.navlinks a.primary{background:var(--lumi);border-color:var(--lumi);color:#fff}
.page{max-width:1240px;margin:0 auto;padding:42px 22px 64px}.eyebrow{color:var(--mid);font-size:11px;font-weight:bold;letter-spacing:2px;text-transform:uppercase}.page-title{font:700 36px Georgia,serif;color:var(--dark);margin:8px 0}.lead{color:var(--muted);margin:0 0 28px}
.layout{display:grid;grid-template-columns:280px minmax(0,1fr);gap:24px;align-items:start}.side-card,.content-card{background:#fff;border:1px solid var(--line);border-radius:18px;box-shadow:0 8px 28px rgba(112,32,63,.055)}.side-card{padding:24px;position:sticky;top:104px}.avatar{width:76px;height:76px;border-radius:50%;background:linear-gradient(135deg,#f5d5e2,#e9a9c2);display:grid;place-items:center;color:var(--dark);font:700 30px Georgia,serif;margin-bottom:14px}.side-name{font-weight:bold;font-size:17px;color:var(--dark);overflow-wrap:anywhere}.side-email{font-size:13px;color:var(--muted);overflow-wrap:anywhere;margin-top:4px}.side-divider{height:1px;background:var(--line);margin:20px 0}.side-link{display:flex;align-items:center;gap:11px;padding:12px 13px;border-radius:10px;color:#62515a;text-decoration:none;margin:4px 0}.side-link.active{background:var(--soft);color:var(--dark);font-weight:bold}.side-link:hover{background:#fff1f6;color:var(--dark);transform:translateX(2px)}.side-link:focus-visible{outline:3px solid #d99ab3;outline-offset:2px}.side-link i{font-size:17px;width:20px;flex:0 0 20px}
.content-card{padding:30px}.section-heading{font:700 23px Georgia,serif;color:var(--dark);margin:0 0 6px}.section-desc{font-size:14px;color:var(--muted);margin-bottom:24px}.form-label{font-weight:600;font-size:14px;color:#493942;margin-bottom:8px}.form-control{border:1px solid #e8dce2;border-radius:10px;padding:12px 14px;min-height:46px}.form-control:focus{border-color:#c77b99;box-shadow:0 0 0 .2rem rgba(142,36,77,.1)}.readonly{background:#f8f5f6!important;color:#766a70}.section-rule{border:0;border-top:1px solid var(--line);margin:30px 0}.btn-lumi{background:var(--lumi);color:#fff;border:1px solid var(--lumi);border-radius:10px;padding:11px 20px;font-weight:600}.btn-lumi:hover{background:var(--dark);color:#fff}.btn-light-lumi{background:#fff;color:var(--dark);border:1px solid #d9b8c6;border-radius:10px;padding:11px 18px}.hint{font-size:12px;color:var(--muted);margin-top:7px}.alert{border-radius:11px}.password-note{background:#fff8fb;border:1px solid var(--line);padding:14px 16px;border-radius:11px;color:var(--muted);font-size:13px;margin-bottom:22px}
@media(max-width:850px){.layout{grid-template-columns:1fr}.side-card{position:static}.page{padding-top:30px}.content-card{padding:22px}.page-title{font-size:30px}}@media(max-width:520px){.topbar-inner{align-items:flex-start;flex-direction:column}.navlinks{width:100%}.navlinks a{flex:1;text-align:center;padding:8px 9px}.page{padding-left:14px;padding-right:14px}.content-card{padding:18px}.page-title{font-size:27px}}
</style>
</head>
<body>
<header class="topbar"><div class="topbar-inner">
<a class="brand" href="../index.php">LUMI BEAUTY<small>YOUR BEAUTY DESTINATION</small></a>
<nav class="navlinks"><a href="../index.php"><i class="bi bi-house"></i> Trang chủ</a><a href="../my_orders.php"><i class="bi bi-box-seam"></i> Đơn hàng</a><a class="primary" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Đăng xuất</a></nav>
</div></header>
<main class="page">
<div class="eyebrow">LUMI BEAUTY · TÀI KHOẢN CỦA BẠN</div>
<h1 class="page-title">Tài khoản của tôi</h1>
<p class="lead">Quản lý thông tin cá nhân và bảo mật tài khoản của bạn.</p>
<div class="layout">
<aside class="side-card">
<div class="avatar"><?= profileE($kyTuDau) ?></div>
<div class="side-name"><?= profileE($user['ho_ten']) ?></div>
<div class="side-email"><?= profileE($user['email']) ?></div>
<div class="side-divider"></div>
<a class="side-link active" href="profile.php" aria-current="page"><i class="bi bi-person-circle"></i> Thông tin tài khoản</a>
<a class="side-link" href="products.php"><i class="bi bi-grid"></i> Danh sách sản phẩm</a>
<a class="side-link" href="../my_orders.php"><i class="bi bi-bag-check"></i> Đơn hàng của tôi</a>
<a class="side-link" href="../cart.php"><i class="bi bi-cart3"></i> Giỏ hàng</a>
</aside>
<section class="content-card">
<?php if ($success !== ''): ?><div class="alert alert-success"><i class="bi bi-check-circle me-2"></i><?= profileE($success) ?></div><?php endif; ?>
<?php if ($errors): ?><div class="alert alert-danger"><div class="fw-bold mb-1">Vui lòng kiểm tra lại:</div><ul class="mb-0"><?php foreach ($errors as $error): ?><li><?= profileE($error) ?></li><?php endforeach; ?></ul></div><?php endif; ?>
<form method="POST" action="profile.php" autocomplete="off">
<input type="hidden" name="csrf_token" value="<?= profileE($_SESSION['csrf_profile']) ?>">
<h2 class="section-heading">Thông tin cá nhân</h2>
<p class="section-desc">Cập nhật thông tin để LUMI BEAUTY hỗ trợ bạn tốt hơn.</p>
<div class="row g-3">
<div class="col-md-6"><label class="form-label" for="ho_ten">Họ và tên</label><input class="form-control" id="ho_ten" name="ho_ten" maxlength="100" required value="<?= profileE($_POST['ho_ten'] ?? $user['ho_ten']) ?>"></div>
<div class="col-md-6"><label class="form-label" for="email">Email</label><input class="form-control readonly" id="email" value="<?= profileE($user['email']) ?>" readonly><div class="hint">Email được dùng làm định danh đăng nhập.</div></div>
<div class="col-md-6"><label class="form-label" for="so_dien_thoai">Số điện thoại</label><input class="form-control" id="so_dien_thoai" name="so_dien_thoai" inputmode="numeric" maxlength="10" value="<?= profileE($_POST['so_dien_thoai'] ?? $user['so_dien_thoai']) ?>" placeholder="Ví dụ: 09xxxxxxxx"></div>
</div>
<hr class="section-rule">
<h2 class="section-heading">Đổi mật khẩu</h2>
<p class="section-desc">Chỉ điền phần này khi bạn muốn thay đổi mật khẩu hiện tại.</p>
<div class="password-note"><i class="bi bi-shield-lock me-2"></i>Để bảo vệ tài khoản, hệ thống yêu cầu xác nhận mật khẩu hiện tại trước khi đổi mật khẩu mới.</div>
<div class="row g-3">
<div class="col-md-4"><label class="form-label" for="mat_khau_hien_tai">Mật khẩu hiện tại</label><input type="password" class="form-control" id="mat_khau_hien_tai" name="mat_khau_hien_tai" autocomplete="current-password"></div>
<div class="col-md-4"><label class="form-label" for="mat_khau_moi">Mật khẩu mới</label><input type="password" class="form-control" id="mat_khau_moi" name="mat_khau_moi" minlength="8" autocomplete="new-password"></div>
<div class="col-md-4"><label class="form-label" for="xac_nhan_mat_khau">Xác nhận mật khẩu mới</label><input type="password" class="form-control" id="xac_nhan_mat_khau" name="xac_nhan_mat_khau" minlength="8" autocomplete="new-password"></div>
</div>
<div class="d-flex justify-content-end gap-2 flex-wrap mt-4"><a href="../index.php" class="btn btn-light-lumi">Hủy thay đổi</a><button type="submit" class="btn btn-lumi"><i class="bi bi-save me-2"></i>Lưu thay đổi</button></div>
</form>
</section>
</div>
</main>
</body>
</html>
