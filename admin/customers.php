<?php
require_once __DIR__ . '/auth.php';
require_roles(['nhan_vien', 'quan_ly', 'quan_tri']);
require_permission('customers', 'view');
require_once __DIR__ . '/../includes/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Tạo CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$thong_bao = '';
$loi = '';

// Bổ sung trường phản hồi cho bảng liên hệ hiện có (không làm mất dữ liệu cũ).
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

$contactColumns = [];
$contactColumnResult = $conn->query("SHOW COLUMNS FROM lien_he_khach_hang");
if ($contactColumnResult) {
    while ($column = $contactColumnResult->fetch_assoc()) {
        $contactColumns[] = $column['Field'];
    }
}
if (!in_array('phan_hoi', $contactColumns, true)) {
    $conn->query("ALTER TABLE lien_he_khach_hang ADD COLUMN phan_hoi TEXT NULL");
}
if (!in_array('ngay_phan_hoi', $contactColumns, true)) {
    $conn->query("ALTER TABLE lien_he_khach_hang ADD COLUMN ngay_phan_hoi DATETIME NULL");
}

// Xử lý phản hồi yêu cầu liên hệ ngay trong trang Quản lý khách hàng.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cap_nhat_lien_he'])) {
    $role = $_SESSION['vai_tro'] ?? '';
    if (!in_array($role, ['nhan_vien', 'quan_ly', 'quan_tri'], true)) {
        $loi = 'Bạn không có quyền xử lý yêu cầu liên hệ.';
    } else {
        $csrf = $_POST['csrf_token'] ?? '';
        $contactId = filter_input(INPUT_POST, 'contact_id', FILTER_VALIDATE_INT);
        $contactStatus = $_POST['contact_status'] ?? '';
        $contactReply = trim((string)($_POST['phan_hoi'] ?? ''));

        if (!is_string($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
            $loi = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
        } elseif (!$contactId || !in_array($contactStatus, ['moi', 'dang_xu_ly', 'cho_phan_hoi', 'da_xu_ly', 'da_dong'], true)) {
            $loi = 'Thông tin xử lý liên hệ không hợp lệ.';
        } elseif (strlen($contactReply) > 10000) {
            $loi = 'Nội dung phản hồi không được vượt quá 10.000 ký tự.';
        } else {
            $contactStmt = $conn->prepare("UPDATE lien_he_khach_hang SET trang_thai = ?, phan_hoi = ?, ngay_phan_hoi = CASE WHEN ? <> '' THEN NOW() ELSE ngay_phan_hoi END WHERE id = ?");
            if ($contactStmt) {
                $contactStmt->bind_param('sssi', $contactStatus, $contactReply, $contactReply, $contactId);
                if ($contactStmt->execute() && $contactStmt->affected_rows >= 0) {
                    $thong_bao = 'Đã cập nhật yêu cầu liên hệ #' . $contactId . '.';
                } else {
                    $loi = 'Không thể cập nhật yêu cầu liên hệ.';
                }
                $contactStmt->close();
            } else {
                $loi = 'Không thể chuẩn bị thao tác xử lý liên hệ.';
            }
        }
    }
}

/* =========================================
   1. XỬ LÝ KHÓA / MỞ KHÓA TÀI KHOẢN
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['cap_nhat_trang_thai'])) {

    // Nhân viên chỉ được xem; quản lý và quản trị viên mới được khóa/mở khóa.
    require_permission('customers', 'edit');

    $csrf = $_POST['csrf_token'] ?? '';

    if (!is_string($csrf) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
        $loi = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } else {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $trang_thai_moi = $_POST['trang_thai_moi'] ?? '';

        if (!$id || !in_array($trang_thai_moi, ['hoat_dong', 'khoa'], true)) {
            $loi = 'Thông tin cập nhật không hợp lệ.';
        } else {
            $stmt = $conn->prepare("
                UPDATE nguoi_dung
                SET trang_thai = ?
                WHERE id = ?
                AND vai_tro = 'khach_hang'
            ");

            if ($stmt) {
                $stmt->bind_param("si", $trang_thai_moi, $id);

                if ($stmt->execute()) {
                    if ($stmt->affected_rows >= 0) {
                        $thong_bao = $trang_thai_moi === 'hoat_dong'
                            ? 'Đã mở khóa tài khoản khách hàng.'
                            : 'Đã khóa tài khoản khách hàng.';
                    }
                } else {
                    $loi = 'Không thể cập nhật trạng thái tài khoản.';
                }

                $stmt->close();
            } else {
                $loi = 'Không thể chuẩn bị câu lệnh cập nhật.';
            }
        }
    }
}

/* =========================================
   2. TÌM KIẾM KHÁCH HÀNG
========================================= */

$tu_khoa = trim($_GET['keyword'] ?? '');

$sql = "
    SELECT
        id,
        ho_ten,
        email,
        so_dien_thoai,
        trang_thai,
        ngay_tao
    FROM nguoi_dung
    WHERE vai_tro = 'khach_hang'
";

if ($tu_khoa !== '') {
    $sql .= "
        AND (
            ho_ten LIKE ?
            OR email LIKE ?
            OR so_dien_thoai LIKE ?
        )
    ";
}

$sql .= " ORDER BY id DESC";

$stmt = $conn->prepare($sql);

if ($tu_khoa !== '') {
    $tim_kiem = '%' . $tu_khoa . '%';
    $stmt->bind_param(
        "sss",
        $tim_kiem,
        $tim_kiem,
        $tim_kiem
    );
}

$stmt->execute();
$khach_hang = $stmt->get_result();

/* =========================================
   3. THỐNG KÊ KHÁCH HÀNG
========================================= */

$tong_khach_hang = 0;
$dang_hoat_dong = 0;
$bi_khoa = 0;

$result = $conn->query("
    SELECT
        COUNT(*) AS tong,
        SUM(trang_thai = 'hoat_dong') AS hoat_dong,
        SUM(trang_thai = 'khoa') AS bi_khoa
    FROM nguoi_dung
    WHERE vai_tro = 'khach_hang'
");

if ($result) {
    $row = $result->fetch_assoc();

    $tong_khach_hang = (int)$row['tong'];
    $dang_hoat_dong = (int)$row['hoat_dong'];
    $bi_khoa = (int)$row['bi_khoa'];
}

$contactRequests = $conn->query("SELECT id, ho_ten, email, so_dien_thoai, chu_de, noi_dung, trang_thai, phan_hoi, ngay_tao, ngay_phan_hoi FROM lien_he_khach_hang ORDER BY FIELD(trang_thai, 'moi', 'dang_xu_ly', 'cho_phan_hoi', 'da_xu_ly', 'da_dong'), ngay_tao DESC LIMIT 100");
$contactTotal = 0;
$contactNew = 0;
$contactPending = 0;
$contactDone = 0;
$contactStats = $conn->query("SELECT COUNT(*) AS tong, SUM(trang_thai = 'moi') AS moi, SUM(trang_thai IN ('dang_xu_ly','cho_phan_hoi')) AS dang_xu_ly, SUM(trang_thai IN ('da_xu_ly','da_dong')) AS da_xu_ly FROM lien_he_khach_hang");
if ($contactStats && ($contactStatRow = $contactStats->fetch_assoc())) {
    $contactTotal = (int)$contactStatRow['tong'];
    $contactNew = (int)$contactStatRow['moi'];
    $contactPending = (int)$contactStatRow['dang_xu_ly'];
    $contactDone = (int)$contactStatRow['da_xu_ly'];
}

?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Quản lý khách hàng - LUMI BEAUTY</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root{--lumi:#8e244d;--lumi-dark:#70203f;--lumi-mid:#b83b68;--lumi-soft:#f8e8ef;--page:#fff7fa;--ink:#33252c;--muted:#887982;--line:#f0e3e9;--shadow:0 8px 26px rgba(112,32,63,.07)}
*{box-sizing:border-box}body{margin:0;background:var(--page);font-family:Arial,sans-serif;color:var(--ink);font-size:14px}
.admin-shell{min-height:100vh}.sidebar{width:258px;position:fixed;inset:0 auto 0 0;background:linear-gradient(180deg,#792141 0%,#651a38 100%);padding:25px 17px;color:#fff;z-index:1000;overflow-y:auto;box-shadow:5px 0 22px rgba(71,15,37,.10)}
.brand{padding:5px 10px 25px;text-align:center;border-bottom:1px solid rgba(255,255,255,.16);margin-bottom:22px}.brand-name{font-family:Georgia,serif;font-size:25px;font-weight:700;letter-spacing:2px}.brand-sub{display:block;font-size:10px;letter-spacing:3px;color:#f0cbd9;margin-top:5px}
.nav-caption{font-size:10px;text-transform:uppercase;letter-spacing:1.8px;color:#e7b9ca;padding:10px 12px 8px;font-weight:700}.side-link{display:flex;align-items:center;gap:12px;padding:11px 13px;border-radius:10px;color:#f9edf2;text-decoration:none;font-size:13px;margin:4px 0;transition:.2s}.side-link i{font-size:17px;width:20px;text-align:center}.side-link:hover,.side-link.active{background:rgba(255,255,255,.16);color:#fff}.side-link.active{box-shadow:inset 3px 0 #f2c5d6}.side-bottom{border-top:1px solid rgba(255,255,255,.16);margin-top:22px;padding-top:15px}
.main-area{margin-left:258px;min-height:100vh;padding:30px 34px 40px}.topbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:28px}.eyebrow{font-size:11px;color:var(--lumi-mid);font-weight:700;letter-spacing:2px;text-transform:uppercase}.page-title{font-family:Georgia,serif;font-size:30px;color:var(--lumi-dark);font-weight:700;margin:5px 0 4px}.page-subtitle{font-size:13px;color:var(--muted);margin:0}
.section-label{font-size:14px;font-weight:700;color:var(--lumi-dark);margin:0}.section-hint{font-size:11px;color:var(--muted);margin-top:4px}.stat-card,.panel,.table-card{background:#fff;border:1px solid rgba(240,227,233,.8);border-radius:16px;box-shadow:var(--shadow)}.stat-card{padding:20px;height:100%;position:relative;overflow:hidden}.stat-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:15px}.stat-icon{width:42px;height:42px;border-radius:13px;display:grid;place-items:center;background:var(--lumi-soft);color:var(--lumi);font-size:19px}.stat-label{font-size:12px;color:var(--muted);font-weight:600}.stat-card h6{font-size:12px;color:var(--muted);font-weight:600;margin-bottom:12px}.stat-value,.stat-card h3{font-size:27px;line-height:1.2;font-weight:700;color:var(--lumi-dark);margin:0 0 7px}.stat-note{font-size:11px;color:#9a8a92}.stat-card:after{content:"";position:absolute;width:90px;height:90px;border-radius:50%;background:rgba(184,59,104,.045);right:-28px;bottom:-35px}
.table-card{padding:21px;margin-bottom:18px}.table-card h5{font-size:14px;font-weight:700;color:var(--lumi-dark)}.table{font-size:12px;margin-bottom:0}.table thead th{background:#fbf0f4;color:#7a2949;border:0;font-size:11px;font-weight:700;padding:12px;white-space:nowrap}.table tbody td{padding:12px;border-color:#f4eaf0;color:#55464d;vertical-align:middle}.table tbody tr:last-child td{border-bottom:0}.table-hover tbody tr:hover{background:#fff9fb}
.form-control,.form-select{border:1px solid #ead8e1;border-radius:9px;font-size:13px;padding:10px 12px;color:var(--ink)}.form-control:focus,.form-select:focus{border-color:#c77a98;box-shadow:0 0 0 .2rem rgba(142,36,77,.10)}.btn{border-radius:9px;font-size:12px;font-weight:700;padding:9px 13px}.btn-pink{background:var(--lumi);color:#fff;border:1px solid var(--lumi)}.btn-pink:hover{background:var(--lumi-mid);border-color:var(--lumi-mid);color:#fff}.btn-warning{background:#fff1d8;border-color:#f5dfb5;color:#936516}.btn-danger{background:#fdebed;border-color:#f8d4d9;color:#bd3546}.btn-success{background:#e8f6ee;border-color:#ccebd8;color:#25834f}.btn-outline-secondary{border-color:#e5d7de;color:#776a72}.badge{font-size:10px;padding:6px 9px;border-radius:30px}
.modal-content{border:0;border-radius:16px;box-shadow:0 18px 50px rgba(71,15,37,.18);overflow:hidden}.modal-header{background:#fbf0f4;border-bottom:1px solid var(--line);padding:18px 22px}.modal-title{font-family:Georgia,serif;color:var(--lumi-dark);font-weight:700;font-size:19px}.modal-body{padding:22px}.modal-footer{border-top:1px solid var(--line);padding:15px 22px}.form-label{font-size:12px;font-weight:700;color:#6e4355}.alert{border-radius:12px;font-size:13px}
.mobile-menu{display:none;border:1px solid var(--line);background:#fff;color:var(--lumi);border-radius:10px;padding:8px 11px}.sidebar-backdrop{display:none}
@media(max-width:991.98px){.sidebar{transform:translateX(-100%);transition:transform .25s}.sidebar.show{transform:translateX(0)}.main-area{margin-left:0;padding:24px}.mobile-menu{display:inline-flex}.sidebar-backdrop.show{display:block;position:fixed;inset:0;background:rgba(35,15,25,.38);z-index:999}}
@media(max-width:575.98px){.main-area{padding:18px 14px 28px}.topbar{align-items:flex-start}.page-title{font-size:25px}.stat-card{padding:16px}.stat-value,.stat-card h3{font-size:23px}.table-card{padding:15px}.table-card .row form{flex-wrap:wrap}.table-card .row form .form-control{min-width:150px}}
    
.date-chip{display:inline-flex;align-items:center;white-space:nowrap;background:#fff;border:1px solid var(--line);border-radius:30px;padding:9px 13px;color:#6f5963;font-size:12px;box-shadow:0 3px 12px rgba(112,32,63,.04)}
.search-card{background:#fff;border:1px solid rgba(240,227,233,.8);border-radius:16px;box-shadow:var(--shadow);padding:20px;margin-bottom:18px}
.empty-state{text-align:center;color:var(--muted);padding:35px 15px!important}
</style>
</head>
<body>
<div class="admin-shell">
<aside class="sidebar" id="adminSidebar">
  <div class="brand"><div class="brand-name">LUMI BEAUTY</div><span class="brand-sub">ADMINISTRATION</span></div>
  <div class="nav-caption">Tổng quan</div>
  <a class="side-link" href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i>Dashboard</a>
  <div class="nav-caption mt-3">Quản lý hệ thống</div>
  <?php if (has_permission("accounts", "view")): ?><a class="side-link" href="accounts.php"><i class="bi bi-person-gear"></i>Quản lý nhân sự</a><?php endif; ?>
  <a class="side-link active" href="customers.php"><i class="bi bi-people"></i>Quản lý khách hàng</a>
  <a class="side-link" href="products.php"><i class="bi bi-bag-heart"></i>Quản lý sản phẩm</a>
  <?php if (has_permission("categories", "view")): ?><a class="side-link" href="categories.php"><i class="bi bi-tags"></i>Quản lý danh mục</a><?php endif; ?>
  <a class="side-link" href="orders.php"><i class="bi bi-receipt"></i>Quản lý đơn hàng</a>
  <a class="side-link" href="inventory.php"><i class="bi bi-box-seam"></i>Quản lý kho hàng</a>
  <?php if (has_permission("promotions", "view")): ?><a class="side-link" href="promotions.php"><i class="bi bi-ticket-perforated"></i>Quản lý khuyến mãi</a><?php endif; ?>
  <?php if (has_permission("reports", "view")): ?><a class="side-link" href="reports.php"><i class="bi bi-bar-chart-line"></i>Báo cáo thống kê</a><?php endif; ?>
  <div class="side-bottom">
    <a class="side-link" href="../index.php" target="_blank"><i class="bi bi-globe2"></i>Xem website</a>
    <a class="side-link" href="logout.php"><i class="bi bi-box-arrow-right"></i>Đăng xuất</a>
  </div>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<main class="main-area">
<header class="topbar">
  <div class="d-flex align-items-start gap-3">
    <button class="mobile-menu" id="menuToggle" aria-label="Mở menu"><i class="bi bi-list fs-5"></i></button>
    <div><div class="eyebrow">Lumi Beauty · Admin panel</div><h1 class="page-title">Quản lý khách hàng</h1><p class="page-subtitle">Theo dõi thông tin và trạng thái tài khoản khách hàng của LUMI BEAUTY</p></div>
  </div>
  <div class="date-chip"><i class="bi bi-calendar3 me-2"></i><?= h(date('d/m/Y')) ?></div>
</header>

<?php if ($thong_bao !== ''): ?>
<div class="alert alert-success alert-dismissible fade show" role="alert"><i class="bi bi-check-circle me-2"></i><?= h($thong_bao) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button></div>
<?php endif; ?>
<?php if ($loi !== ''): ?>
<div class="alert alert-danger alert-dismissible fade show" role="alert"><i class="bi bi-exclamation-circle me-2"></i><?= h($loi) ?><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Đóng"></button></div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-12 col-md-4"><div class="stat-card"><div class="stat-top"><div class="stat-label">Tổng khách hàng</div><div class="stat-icon"><i class="bi bi-people"></i></div></div><div class="stat-value"><?= number_format($tong_khach_hang) ?></div><div class="stat-note">Tổng tài khoản khách hàng</div></div></div>
  <div class="col-12 col-md-4"><div class="stat-card"><div class="stat-top"><div class="stat-label">Đang hoạt động</div><div class="stat-icon"><i class="bi bi-person-check"></i></div></div><div class="stat-value"><?= number_format($dang_hoat_dong) ?></div><div class="stat-note">Tài khoản đang sử dụng</div></div></div>
  <div class="col-12 col-md-4"><div class="stat-card"><div class="stat-top"><div class="stat-label">Tài khoản bị khóa</div><div class="stat-icon"><i class="bi bi-person-lock"></i></div></div><div class="stat-value"><?= number_format($bi_khoa) ?></div><div class="stat-note">Tài khoản đã bị khóa</div></div></div>
</div>

<div class="search-card">
  <form method="GET" action="customers.php" class="row g-2 align-items-center">
    <div class="col-12 col-md-9"><div class="input-group"><span class="input-group-text bg-white"><i class="bi bi-search"></i></span><input type="text" name="keyword" class="form-control" placeholder="Tìm theo tên, email hoặc số điện thoại..." value="<?= h($tu_khoa) ?>"></div></div>
    <div class="col-12 col-md-3 d-grid"><button type="submit" class="btn btn-pink"><i class="bi bi-search me-1"></i>Tìm kiếm</button></div>
  </form>
</div>

<div class="table-card">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div><h5 class="mb-1">Danh sách khách hàng</h5><div class="section-hint">Thông tin các tài khoản khách hàng trong hệ thống</div></div>
    <span class="badge text-bg-success"><?= (int)$khach_hang->num_rows ?> kết quả</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead><tr><th>Mã KH</th><th>Họ và tên</th><th>Email</th><th>Số điện thoại</th><th>Ngày đăng ký</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
      <tbody>
      <?php if ($khach_hang->num_rows > 0): ?>
        <?php while ($row = $khach_hang->fetch_assoc()): ?>
        <tr>
          <td class="fw-bold">#<?= (int)$row['id'] ?></td>
          <td class="fw-semibold"><?= h($row['ho_ten']) ?></td>
          <td><?= h($row['email']) ?></td>
          <td><?= h($row['so_dien_thoai']) ?></td>
          <td><?= !empty($row['ngay_tao']) ? h(date('d/m/Y', strtotime($row['ngay_tao']))) : '—' ?></td>
          <td>
            <?php if (has_permission('customers', 'edit')): ?>
            <?php if ($row['trang_thai'] === 'hoat_dong'): ?><span class="badge text-bg-success">Đang hoạt động</span>
            <?php elseif ($row['trang_thai'] === 'khoa'): ?><span class="badge text-bg-danger">Đã khóa</span>
            <?php else: ?><span class="badge text-bg-secondary"><?= h($row['trang_thai']) ?></span><?php endif; ?>
          </td>
          <td>
            <?php if ($row['trang_thai'] === 'hoat_dong'): ?>
              <form method="POST" action="customers.php<?= $tu_khoa !== '' ? '?keyword=' . urlencode($tu_khoa) : '' ?>" onsubmit="return confirm('Bạn có chắc chắn muốn khóa tài khoản này?');">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="trang_thai_moi" value="khoa">
                <button type="submit" name="cap_nhat_trang_thai" class="btn btn-sm btn-danger"><i class="bi bi-lock me-1"></i>Khóa</button>
              </form>
            <?php elseif ($row['trang_thai'] === 'khoa'): ?>
              <form method="POST" action="customers.php<?= $tu_khoa !== '' ? '?keyword=' . urlencode($tu_khoa) : '' ?>" onsubmit="return confirm('Bạn có chắc chắn muốn mở khóa tài khoản này?');">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><input type="hidden" name="trang_thai_moi" value="hoat_dong">
                <button type="submit" name="cap_nhat_trang_thai" class="btn btn-sm btn-success"><i class="bi bi-unlock me-1"></i>Mở khóa</button>
              </form>
            <?php else: ?><span class="text-muted small">Không thể thao tác</span><?php endif; ?>
            <?php else: ?><span class="text-muted small">Chỉ xem</span><?php endif; ?>
          </td>
        </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr><td colspan="7" class="empty-state"><i class="bi bi-inbox fs-3 d-block mb-2"></i>Không tìm thấy khách hàng phù hợp.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- QUẢN LÝ YÊU CẦU LIÊN HỆ: tích hợp trực tiếp trong trang khách hàng -->
<div class="table-card mt-4" id="quan-ly-lien-he">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <div>
      <h5 class="mb-1"><i class="bi bi-chat-dots me-2"></i>Yêu cầu liên hệ của khách hàng</h5>
      <div class="section-hint">Tiếp nhận, phản hồi và theo dõi các lời nhắn gửi từ trang Liên hệ.</div>
    </div>
    <span class="badge text-bg-warning"><?= number_format($contactNew) ?> yêu cầu mới</span>
  </div>
  <div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="p-3 rounded-3" style="background:#fff6fa"><div class="small text-muted">Tổng yêu cầu</div><div class="fs-4 fw-bold" style="color:var(--lumi-dark)"><?= number_format($contactTotal) ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="p-3 rounded-3" style="background:#fff8e9"><div class="small text-muted">Mới</div><div class="fs-4 fw-bold text-warning"><?= number_format($contactNew) ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="p-3 rounded-3" style="background:#eef6ff"><div class="small text-muted">Đang xử lý / chờ phản hồi</div><div class="fs-4 fw-bold text-primary"><?= number_format($contactPending) ?></div></div></div>
    <div class="col-6 col-lg-3"><div class="p-3 rounded-3" style="background:#effaf3"><div class="small text-muted">Đã hoàn tất / đóng</div><div class="fs-4 fw-bold text-success"><?= number_format($contactDone) ?></div></div></div>
  </div>
  <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead><tr><th>Mã</th><th>Khách hàng</th><th>Chủ đề & nội dung</th><th>Ngày gửi</th><th>Trạng thái</th><th style="min-width:290px">Phản hồi / cập nhật</th></tr></thead>
      <tbody>
      <?php if ($contactRequests && $contactRequests->num_rows > 0): ?>
        <?php while ($contact = $contactRequests->fetch_assoc()): ?>
          <tr>
            <td class="fw-bold">#<?= (int)$contact['id'] ?></td>
            <td>
              <div class="fw-semibold"><?= h($contact['ho_ten']) ?></div>
              <div class="small text-muted"><?= h($contact['email']) ?></div>
              <div class="small text-muted"><?= h($contact['so_dien_thoai'] ?: 'Không cung cấp SĐT') ?></div>
            </td>
            <td style="min-width:230px">
              <div class="fw-semibold mb-1"><?= h($contact['chu_de']) ?></div>
              <details>
                <summary class="text-primary" style="cursor:pointer">Xem nội dung khách gửi</summary>
                <div class="p-2 mt-2 rounded-2" style="background:#fff7fa;white-space:pre-wrap"><?= h($contact['noi_dung']) ?></div>
              </details>
              <?php if (!empty($contact['phan_hoi'])): ?>
                <div class="small mt-2"><strong>Phản hồi đã lưu:</strong><br><?= nl2br(h($contact['phan_hoi'])) ?></div>
              <?php endif; ?>
            </td>
            <td class="text-nowrap"><?= !empty($contact['ngay_tao']) ? h(date('d/m/Y H:i', strtotime($contact['ngay_tao']))) : '—' ?></td>
            <td>
              <?php
                $contactBadge = 'secondary';
                if ($contact['trang_thai'] === 'moi') $contactBadge = 'warning';
                elseif ($contact['trang_thai'] === 'dang_xu_ly' || $contact['trang_thai'] === 'cho_phan_hoi') $contactBadge = 'info';
                elseif ($contact['trang_thai'] === 'da_xu_ly' || $contact['trang_thai'] === 'da_dong') $contactBadge = 'success';
              ?>
              <span class="badge text-bg-<?= $contactBadge ?>"><?= h($contact['trang_thai']) ?></span>
            </td>
            <td>
              <form method="POST" action="customers.php#quan-ly-lien-he">
                <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
                <input type="hidden" name="contact_id" value="<?= (int)$contact['id'] ?>">
                <textarea class="form-control mb-2" name="phan_hoi" rows="2" maxlength="10000" placeholder="Nhập nội dung phản hồi..."><?= h($contact['phan_hoi'] ?? '') ?></textarea>
                <select class="form-select mb-2" name="contact_status" aria-label="Trạng thái liên hệ">
                  <?php foreach (['moi'=>'Mới','dang_xu_ly'=>'Đang xử lý','cho_phan_hoi'=>'Chờ phản hồi','da_xu_ly'=>'Đã xử lý','da_dong'=>'Đã đóng'] as $statusValue=>$statusLabel): ?>
                    <option value="<?= h($statusValue) ?>" <?= $contact['trang_thai']===$statusValue?'selected':'' ?>><?= h($statusLabel) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" name="cap_nhat_lien_he" class="btn btn-pink btn-sm"><i class="bi bi-save me-1"></i>Lưu xử lý</button>
                <?php if (!empty($contact['ngay_phan_hoi'])): ?><span class="small text-muted ms-1">Cập nhật <?= h(date('d/m/Y H:i', strtotime($contact['ngay_phan_hoi']))) ?></span><?php endif; ?>
              </form>
            </td>
          </tr>
        <?php endwhile; ?>
      <?php else: ?>
        <tr><td colspan="6" class="empty-state"><i class="bi bi-chat-square-heart fs-3 d-block mb-2"></i>Chưa có yêu cầu liên hệ nào.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
</main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const menuToggle = document.getElementById('menuToggle');
const adminSidebar = document.getElementById('adminSidebar');
const sidebarBackdrop = document.getElementById('sidebarBackdrop');
if (menuToggle && adminSidebar && sidebarBackdrop) {
  menuToggle.addEventListener('click', () => { adminSidebar.classList.toggle('show'); sidebarBackdrop.classList.toggle('show'); });
  sidebarBackdrop.addEventListener('click', () => { adminSidebar.classList.remove('show'); sidebarBackdrop.classList.remove('show'); });
}
</script>
</body>
</html>
