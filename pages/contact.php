<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
require_once __DIR__ . '/../includes/db.php';
$dbReady = isset($conn) && $conn instanceof mysqli;
if ($dbReady) {
    $conn->set_charset('utf8mb4');
}

if (!function_exists('contactE')) {
    function contactE($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
}

// Chỉ khách hàng đã đăng nhập mới gửi liên hệ để hệ thống tự lấy đúng hồ sơ tài khoản.
if (empty($_SESSION['nguoi_dung_id'])) {
    $_SESSION['redirect_after_login'] = '../pages/contact.php';
    header('Location: ../login.php');
    exit;
}

if (empty($_SESSION['csrf_contact'])) $_SESSION['csrf_contact'] = bin2hex(random_bytes(32));

$userId = (int) $_SESSION['nguoi_dung_id'];
$customer = null;
if ($dbReady) {
    $userStmt = $conn->prepare("SELECT id, ho_ten, email, so_dien_thoai, vai_tro, trang_thai FROM nguoi_dung WHERE id = ? LIMIT 1");
    if ($userStmt) {
        $userStmt->bind_param('i', $userId);
        $userStmt->execute();
        $customer = $userStmt->get_result()->fetch_assoc();
        $userStmt->close();
    }
}

if (!$customer || ($customer['vai_tro'] ?? '') !== 'khach_hang' || ($customer['trang_thai'] ?? '') !== 'hoat_dong') {
    http_response_code(403);
    exit('Không thể xác định tài khoản khách hàng. Vui lòng đăng nhập lại.');
}

// Lưu thông tin lấy từ cơ sở dữ liệu, không nhận họ tên/email/SĐT do trình duyệt gửi lên.
if ($dbReady) {
    $conn->query("CREATE TABLE IF NOT EXISTS lien_he_khach_hang (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ho_ten VARCHAR(120) NOT NULL,
        email VARCHAR(190) NOT NULL,
        so_dien_thoai VARCHAR(25) DEFAULT NULL,
        chu_de VARCHAR(180) NOT NULL,
        noi_dung TEXT NOT NULL,
        trang_thai VARCHAR(30) NOT NULL DEFAULT 'moi',
        ngay_tao DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_lienhe_email (email),
        INDEX idx_lienhe_trangthai (trang_thai)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

$contactSuccess = '';
$contactError = '';
$old = ['chu_de'=>'', 'noi_dung'=>''];

if (!$dbReady) {
    $contactError = 'Chưa thể kết nối cơ sở dữ liệu. Vui lòng thử lại sau.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $dbReady) {
    $old['chu_de'] = isset($_POST['chu_de']) && is_string($_POST['chu_de']) ? trim($_POST['chu_de']) : '';
    $old['noi_dung'] = isset($_POST['noi_dung']) && is_string($_POST['noi_dung']) ? trim($_POST['noi_dung']) : '';
    $token = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';

    if (!hash_equals($_SESSION['csrf_contact'], $token)) {
        $contactError = 'Phiên gửi biểu mẫu đã hết hạn. Vui lòng tải lại trang.';
    } elseif ($old['chu_de'] === '' || $old['noi_dung'] === '') {
        $contactError = 'Vui lòng chọn chủ đề và nhập nội dung liên hệ.';
    } elseif (strlen($old['noi_dung']) > 10000) {
        $contactError = 'Nội dung liên hệ quá dài. Vui lòng rút gọn.';
    } else {
        $st = $conn->prepare("INSERT INTO lien_he_khach_hang (ho_ten,email,so_dien_thoai,chu_de,noi_dung) VALUES (?,?,?,?,?)");
        if ($st) {
            $phone = $customer['so_dien_thoai'] ?? '';
            $st->bind_param('sssss', $customer['ho_ten'], $customer['email'], $phone, $old['chu_de'], $old['noi_dung']);
            if ($st->execute()) {
                $contactSuccess = 'LUMI BEAUTY đã nhận được lời nhắn của bạn. Cảm ơn bạn đã liên hệ!';
                $old = ['chu_de'=>'', 'noi_dung'=>''];
                $_SESSION['csrf_contact'] = bin2hex(random_bytes(32));
            } else {
                $contactError = 'Chưa thể gửi liên hệ lúc này. Vui lòng thử lại sau.';
            }
            $st->close();
        } else {
            $contactError = 'Không thể chuẩn bị biểu mẫu liên hệ. Vui lòng kiểm tra cơ sở dữ liệu.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Liên hệ | LUMI BEAUTY</title>
<link rel="stylesheet" href="../assets/css/header.css?v=20261207-reference-menu">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root{--wine:#84234f;--pink:#b73575;--pale:#fff2f8;--line:#f0d9e5;--ink:#44313b}
*{box-sizing:border-box} body{margin:0;color:var(--ink);font-family:Arial,sans-serif;background:radial-gradient(circle at 8% 15%,#ffe0ee 0,transparent 25%),radial-gradient(circle at 95% 35%,#f2e2fa 0,transparent 23%),#fff9fc;background-attachment:fixed}
.contact-wrap{max-width:1160px;margin:42px auto 70px;padding:0 18px}.eyebrow{display:inline-flex;gap:8px;align-items:center;border:1px solid #edc5d8;border-radius:30px;background:#fff;padding:8px 15px;color:var(--wine);font-size:12px;font-weight:800;letter-spacing:1.5px}.hero-title{font:700 clamp(32px,5vw,48px)/1.15 Georgia,serif;color:var(--wine);margin:16px 0 10px}.hero-copy{color:#806b77;max-width:650px;line-height:1.8}.contact-grid{display:grid;grid-template-columns:.85fr 1.4fr;gap:24px;margin-top:30px}.contact-card,.form-card{background:rgba(255,255,255,.95);border:1px solid var(--line);border-radius:23px;padding:28px;box-shadow:0 15px 38px rgba(132,35,79,.08);position:relative;overflow:hidden}.contact-card:before,.form-card:before{content:"";position:absolute;left:25px;right:25px;top:0;height:3px;border-radius:0 0 8px 8px;background:linear-gradient(90deg,#f6c7dc,#b73575,#e9b8d0)}.card-title{font:700 25px Georgia,serif;color:var(--wine);margin:8px 0 20px}.info-item{display:flex;gap:14px;padding:15px 0;border-bottom:1px solid #f5e8ee}.info-item:last-child{border:0}.info-icon{width:43px;height:43px;flex:0 0 43px;display:grid;place-items:center;border-radius:14px;background:var(--pale);color:var(--pink);font-size:19px}.info-item strong{display:block;margin:1px 0 5px;color:#573246}.info-item span,.info-item a{color:#887580;text-decoration:none;overflow-wrap:anywhere}.info-item a:hover{color:var(--pink)}.form-label{font-weight:700;color:#654052}.form-control,.form-select{border:1px solid #ead3df;border-radius:12px;padding:12px 14px}.form-control:focus,.form-select:focus{border-color:#d77da5;box-shadow:0 0 0 .22rem rgba(183,53,117,.12)}.btn-lumi{border:0;border-radius:13px;padding:13px 22px;color:#fff;font-weight:700;background:linear-gradient(110deg,#84234f,#bd397a);box-shadow:0 8px 20px #b7357530;transition:.2s}.btn-lumi:hover{color:#fff;transform:translateY(-2px);box-shadow:0 12px 24px #b7357545}.note{background:#fff5fa;border:1px dashed #e5b6cc;border-radius:14px;padding:14px;color:#79586a;font-size:13px;line-height:1.7}.spark{color:#d58aae}.alert{border-radius:13px}.contact-bottom{text-align:center;margin-top:26px;color:#8d7782;font-size:13px}
@media(max-width:800px){.contact-grid{grid-template-columns:1fr}.contact-wrap{margin-top:25px}.contact-card,.form-card{padding:22px}}
</style>
</head>
<body>
<?php include __DIR__ . '/../includes/header.php'; ?>
<main class="contact-wrap">
    <div class="eyebrow"><i class="bi bi-stars"></i> LUMI BEAUTY · WE ARE HERE FOR YOU</div>
    <h1 class="hero-title">Kết nối cùng LUMI BEAUTY <span class="spark">✦</span></h1>
    <p class="hero-copy">Bạn cần tư vấn về sản phẩm, đơn hàng hay chính sách mua sắm? Thông tin tài khoản của bạn đã được điền sẵn. Bạn chỉ cần chọn chủ đề và nhập nội dung cần hỗ trợ.</p>

    <div class="contact-grid">
        <section class="contact-card">
            <h2 class="card-title"><i class="bi bi-chat-heart me-2"></i>Thông tin liên hệ</h2>
            <div class="info-item"><div class="info-icon"><i class="bi bi-envelope-heart"></i></div><div><strong>Email hỗ trợ</strong><span>Vui lòng gửi yêu cầu qua biểu mẫu liên hệ.</span></div></div>
            <div class="info-item"><div class="info-icon"><i class="bi bi-telephone-heart"></i></div><div><strong>Điện thoại</strong><span>Để lại số điện thoại trong biểu mẫu, chúng tôi sẽ liên hệ lại.</span></div></div>
            <div class="info-item"><div class="info-icon"><i class="bi bi-clock-heart"></i></div><div><strong>Thời gian hỗ trợ</strong><span>Yêu cầu được ghi nhận để nhân viên xử lý trong giờ làm việc.</span></div></div>
            <div class="info-item"><div class="info-icon"><i class="bi bi-geo-alt-heart"></i></div><div><strong>LUMI BEAUTY</strong><span>Không gian mua sắm và chăm sóc sắc đẹp trực tuyến.</span></div></div>
            <div class="note mt-4"><i class="bi bi-shield-check me-1"></i> Thông tin bạn gửi được sử dụng để tiếp nhận và phản hồi yêu cầu liên hệ.</div>
        </section>

        <section class="form-card">
            <h2 class="card-title"><i class="bi bi-pencil-square me-2"></i>Gửi lời nhắn cho chúng tôi</h2>
            <?php if ($contactSuccess !== ''): ?><div class="alert alert-success"><i class="bi bi-check-circle-fill me-2"></i><?= contactE($contactSuccess) ?></div><?php endif; ?>
            <?php if ($contactError !== ''): ?><div class="alert alert-danger"><i class="bi bi-exclamation-circle-fill me-2"></i><?= contactE($contactError) ?></div><?php endif; ?>
            <form method="post" action="" novalidate>
                <input type="hidden" name="csrf_token" value="<?= contactE($_SESSION['csrf_contact']) ?>">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Họ và tên</label><input class="form-control bg-light" value="<?= contactE($customer['ho_ten']) ?>" readonly><div class="form-text">Tự động lấy từ tài khoản của bạn.</div></div>
                    <div class="col-md-6"><label class="form-label">Email</label><input class="form-control bg-light" value="<?= contactE($customer['email']) ?>" readonly><div class="form-text">Tự động lấy từ tài khoản của bạn.</div></div>
                    <div class="col-md-6"><label class="form-label">Số điện thoại</label><input class="form-control bg-light" value="<?= contactE($customer['so_dien_thoai'] ?: 'Chưa cập nhật số điện thoại') ?>" readonly><div class="form-text">Có thể cập nhật trong trang Tài khoản cá nhân.</div></div>
                    <div class="col-md-6"><label class="form-label" for="chu_de">Chủ đề <span class="text-danger">*</span></label><select class="form-select" id="chu_de" name="chu_de" required><option value="">Chọn chủ đề cần hỗ trợ</option><?php foreach (['Tư vấn sản phẩm','Kiểm tra đơn hàng','Đổi trả và bảo hành','Thanh toán và voucher','Góp ý dịch vụ','Khác'] as $topic): ?><option value="<?= contactE($topic) ?>" <?= $old['chu_de']===$topic?'selected':'' ?>><?= contactE($topic) ?></option><?php endforeach; ?></select></div>
                    <div class="col-12"><label class="form-label" for="noi_dung">Nội dung liên hệ <span class="text-danger">*</span></label><textarea class="form-control" id="noi_dung" name="noi_dung" rows="6" maxlength="10000" placeholder="Hãy mô tả điều bạn cần LUMI BEAUTY hỗ trợ..." required><?= contactE($old['noi_dung']) ?></textarea><div class="form-text">Vui lòng không gửi mật khẩu hoặc thông tin thanh toán nhạy cảm.</div></div>
                    <div class="col-12 d-flex flex-wrap align-items-center gap-3"><button type="submit" class="btn btn-lumi"><i class="bi bi-send-heart me-2"></i>Gửi liên hệ</button><span class="small text-muted">Các mục có dấu * là bắt buộc.</span></div>
                </div>
            </form>
        </section>
    </div>
    <div class="contact-bottom">Cảm ơn bạn đã lựa chọn LUMI BEAUTY <span class="spark">✦</span></div>
</main>
</body>
</html>
