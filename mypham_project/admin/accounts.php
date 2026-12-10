
<?php
require_once __DIR__ . '/auth.php';
require_roles(['quan_tri']);
require_permission('accounts', 'view');

require_once __DIR__ . '/../includes/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_id = (int)($_SESSION['nguoi_dung_id'] ?? 0);

// =============================
// CSRF
// =============================
if (empty($_SESSION['csrf_accounts'])) {
    $_SESSION['csrf_accounts'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_accounts'];

function esc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect_accounts() {
    header("Location: accounts.php");
    exit;
}

// =============================
// XỬ LÝ POST
// =============================
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf']) || !is_string($_POST['csrf']) ||
        !hash_equals($csrf, $_POST['csrf'])) {

        $error = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } else {

        $action = $_POST['action'] ?? '';

        // Kiểm tra quyền ở phía máy chủ cho từng thao tác POST.
        if ($action === 'add') {
            require_permission('accounts', 'create');
        } elseif ($action === 'edit' || $action === 'toggle') {
            require_permission('accounts', 'edit');
        } else {
            http_response_code(400);
            exit('Thao tác không hợp lệ.');
        }

        // =============================
        // THÊM TÀI KHOẢN
        // =============================
        if ($action === 'add') {

            $ho_ten = trim($_POST['ho_ten'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $so_dien_thoai = trim($_POST['so_dien_thoai'] ?? '');
            $mat_khau = $_POST['mat_khau'] ?? '';
            $vai_tro = $_POST['vai_tro'] ?? '';
            $trang_thai = $_POST['trang_thai'] ?? 'hoat_dong';

            $roles = ['nhan_vien', 'quan_ly'];
            $statuses = ['hoat_dong', 'khoa'];

            if ($ho_ten === '' || $email === '' ||
                $mat_khau === '') {

                $error = 'Vui lòng nhập đầy đủ thông tin bắt buộc.';
            }
            elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Email không hợp lệ.';
            }
            elseif (strlen($mat_khau) < 6) {
                $error = 'Mật khẩu phải có ít nhất 6 ký tự.';
            }
            elseif (!in_array($vai_tro, $roles, true)) {
                $error = 'Vai trò không hợp lệ.';
            }
            elseif (!in_array($trang_thai, $statuses, true)) {
                $error = 'Trạng thái không hợp lệ.';
            }
            else {

                // Kiểm tra email đã tồn tại
                $stmt = $conn->prepare("
                    SELECT id
                    FROM nguoi_dung
                    WHERE email = ?
                    LIMIT 1
                ");

                $stmt->bind_param("s", $email);
                $stmt->execute();
                $exists = $stmt->get_result()->num_rows > 0;
                $stmt->close();

                if ($exists) {
                    $error = 'Email này đã tồn tại.';
                } else {

                    $password_hash = password_hash(
                        $mat_khau,
                        PASSWORD_DEFAULT
                    );

                    $stmt = $conn->prepare("
                        INSERT INTO nguoi_dung
                        (
                            ho_ten,
                            email,
                            mat_khau,
                            so_dien_thoai,
                            vai_tro,
                            trang_thai
                        )
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    $stmt->bind_param(
                        "ssssss",
                        $ho_ten,
                        $email,
                        $password_hash,
                        $so_dien_thoai,
                        $vai_tro,
                        $trang_thai
                    );

                    if ($stmt->execute()) {
                        $stmt->close();
                        redirect_accounts();
                    } else {
                        $error = 'Không thể thêm tài khoản.';
                        $stmt->close();
                    }
                }
            }
        }

        // =============================
        // SỬA TÀI KHOẢN
        // =============================
        elseif ($action === 'edit') {

            $id = (int)($_POST['id'] ?? 0);
            $ho_ten = trim((string)($_POST['ho_ten'] ?? ''));
            $email = trim((string)($_POST['email'] ?? ''));
            $so_dien_thoai = trim((string)($_POST['so_dien_thoai'] ?? ''));
            $vai_tro = (string)($_POST['vai_tro'] ?? '');
            $trang_thai = (string)($_POST['trang_thai'] ?? '');
            $mat_khau = (string)($_POST['mat_khau'] ?? '');

            $roles = ['nhan_vien', 'quan_ly'];
            $statuses = ['hoat_dong', 'khoa'];

            if ($id <= 0 || $ho_ten === '' || $email === '') {
                $error = 'Thông tin tài khoản không hợp lệ.';
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Email không hợp lệ.';
            } elseif (!in_array($vai_tro, $roles, true) ||
                      !in_array($trang_thai, $statuses, true)) {
                $error = 'Vai trò hoặc trạng thái không hợp lệ.';
            } elseif ($mat_khau !== '' && strlen($mat_khau) < 6) {
                $error = 'Mật khẩu mới phải có ít nhất 6 ký tự.';
            } else {

                // Không cho sửa tài khoản quản trị viên cố định.
                $stmt_check = $conn->prepare("
                    SELECT id, vai_tro
                    FROM nguoi_dung
                    WHERE id = ?
                    LIMIT 1
                ");
                $stmt_check->bind_param("i", $id);
                $stmt_check->execute();
                $target_account = $stmt_check->get_result()->fetch_assoc();
                $stmt_check->close();

                if (!$target_account) {
                    $error = 'Không tìm thấy tài khoản.';
                } elseif ($target_account['vai_tro'] === 'quan_tri') {
                    $error = 'Không được chỉnh sửa tài khoản Quản trị viên cố định.';
                } else {

                    // Kiểm tra email có thuộc tài khoản khác hay không.
                    $stmt_check = $conn->prepare("
                        SELECT id
                        FROM nguoi_dung
                        WHERE email = ? AND id <> ?
                        LIMIT 1
                    ");
                    $stmt_check->bind_param("si", $email, $id);
                    $stmt_check->execute();
                    $email_exists = $stmt_check->get_result()->num_rows > 0;
                    $stmt_check->close();

                    if ($email_exists) {
                        $error = 'Email đã được sử dụng bởi tài khoản khác.';
                    } else {
                        if ($mat_khau !== '') {
                            $password_hash = password_hash($mat_khau, PASSWORD_DEFAULT);
                            $stmt = $conn->prepare("
                                UPDATE nguoi_dung
                                SET ho_ten = ?, email = ?, so_dien_thoai = ?,
                                    vai_tro = ?, trang_thai = ?, mat_khau = ?
                                WHERE id = ? AND vai_tro <> 'quan_tri'
                            ");
                            $stmt->bind_param("ssssssi", $ho_ten, $email,
                                $so_dien_thoai, $vai_tro, $trang_thai,
                                $password_hash, $id);
                        } else {
                            $stmt = $conn->prepare("
                                UPDATE nguoi_dung
                                SET ho_ten = ?, email = ?, so_dien_thoai = ?,
                                    vai_tro = ?, trang_thai = ?
                                WHERE id = ? AND vai_tro <> 'quan_tri'
                            ");
                            $stmt->bind_param("sssssi", $ho_ten, $email,
                                $so_dien_thoai, $vai_tro, $trang_thai, $id);
                        }

                        if ($stmt->execute() && $stmt->affected_rows >= 0) {
                            $stmt->close();
                            redirect_accounts();
                        } else {
                            $error = 'Không thể cập nhật tài khoản.';
                            $stmt->close();
                        }
                    }
                }
            }
        }

        // =============================
        // KHÓA / MỞ KHÓA
        // =============================
        elseif ($action === 'toggle') {

            $id = (int)($_POST['id'] ?? 0);

            if ($id <= 0 || $id === $current_id) {
                $error = 'Không thể khóa tài khoản đang đăng nhập.';
            } else {

                $stmt = $conn->prepare("
                    SELECT id, trang_thai
                    FROM nguoi_dung
                    WHERE id = ?
                      AND vai_tro IN ('nhan_vien','quan_ly')
                    LIMIT 1
                ");

                $stmt->bind_param("i", $id);
                $stmt->execute();
                $account = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$account) {
                    $error = 'Không tìm thấy tài khoản.';
                } else {

                    $new_status = (
                        $account['trang_thai'] === 'hoat_dong'
                    ) ? 'khoa' : 'hoat_dong';

                    $stmt = $conn->prepare("
                        UPDATE nguoi_dung
                        SET trang_thai = ?
                        WHERE id = ?
                    ");

                    $stmt->bind_param(
                        "si",
                        $new_status,
                        $id
                    );

                    if ($stmt->execute()) {
                        $stmt->close();
                        redirect_accounts();
                    } else {
                        $error = 'Không thể thay đổi trạng thái.';
                        $stmt->close();
                    }
                }
            }
        }
    }
}

// =============================
// TÌM KIẾM
// =============================

$keyword = isset($_GET['keyword']) && is_string($_GET['keyword'])
    ? trim($_GET['keyword'])
    : '';

$sql = "
    SELECT
        id,
        ho_ten,
        email,
        so_dien_thoai,
        vai_tro,
        trang_thai
    FROM nguoi_dung
    WHERE vai_tro IN ('nhan_vien','quan_ly','quan_tri')
";

if ($keyword !== '') {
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

if ($keyword !== '') {
    $search = '%' . $keyword . '%';

    $stmt->bind_param(
        "sss",
        $search,
        $search,
        $search
    );
}

$stmt->execute();
$accounts = $stmt->get_result();

// =============================
// THỐNG KÊ
// =============================

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM nguoi_dung
    WHERE vai_tro IN ('nhan_vien','quan_ly','quan_tri')
");

$total_accounts = (int)$result->fetch_assoc()['total'];

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM nguoi_dung
    WHERE vai_tro IN ('nhan_vien','quan_ly','quan_tri')
      AND trang_thai = 'hoat_dong'
");

$active_accounts = (int)$result->fetch_assoc()['total'];

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM nguoi_dung
    WHERE vai_tro IN ('nhan_vien','quan_ly','quan_tri')
      AND trang_thai = 'khoa'
");

$locked_accounts = (int)$result->fetch_assoc()['total'];

function role_text($role) {
    switch ($role) {
        case 'nhan_vien':
            return 'Nhân viên';
        case 'quan_ly':
            return 'Quản lý';
        case 'quan_tri':
            return 'Quản trị viên';
        default:
            return $role;
    }
}

function role_class($role) {
    switch ($role) {
        case 'nhan_vien':
            return 'bg-info text-dark';
        case 'quan_ly':
            return 'bg-warning text-dark';
        case 'quan_tri':
            return 'bg-danger';
        default:
            return 'bg-secondary';
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Quản lý tài khoản - LUMI BEAUTY</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">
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
    </style>

</head>

<body>

<div class="admin-shell">

        <!-- SIDEBAR THEO GIAO DIỆN DASHBOARD -->
        <aside class="sidebar" id="adminSidebar">
            <div class="brand"><div class="brand-name">LUMI BEAUTY</div><span class="brand-sub">ADMINISTRATION</span></div>
            <?php if (has_permission('reports', 'view') || has_permission('orders', 'view')): ?>
            <div class="nav-caption">Tổng quan</div>
            <a class="side-link" href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i>Dashboard</a>
            <?php endif; ?>
            <div class="nav-caption mt-3">Quản lý hệ thống</div>
            <?php if (has_permission('accounts', 'view')): ?>
            <a class="side-link active" href="accounts.php"><i class="bi bi-person-gear"></i>Quản lý nhân sự</a>
            <?php endif; ?>
            <?php if (has_permission('customers', 'view')): ?>
            <a class="side-link" href="customers.php"><i class="bi bi-people"></i>Quản lý khách hàng</a>
            <?php endif; ?>
            <?php if (has_permission('products', 'view')): ?>
            <a class="side-link" href="products.php"><i class="bi bi-bag-heart"></i>Quản lý sản phẩm</a>
            <?php endif; ?>
            <?php if (has_permission('categories', 'view')): ?>
            <a class="side-link" href="categories.php"><i class="bi bi-tags"></i>Quản lý danh mục</a>
            <?php endif; ?>
            <?php if (has_permission('orders', 'view')): ?>
            <a class="side-link" href="orders.php"><i class="bi bi-receipt"></i>Quản lý đơn hàng</a>
            <?php endif; ?>
            <?php if (has_permission('inventory', 'view')): ?>
            <a class="side-link" href="inventory.php"><i class="bi bi-box-seam"></i>Quản lý kho hàng</a>
            <?php endif; ?>
            <?php if (has_permission('promotions', 'view')): ?>
            <a class="side-link" href="promotions.php"><i class="bi bi-ticket-perforated"></i>Quản lý khuyến mãi</a>
            <?php endif; ?>
            <?php if (has_permission('reports', 'view')): ?>
            <a class="side-link" href="reports.php"><i class="bi bi-bar-chart-line"></i>Báo cáo thống kê</a>
            <?php endif; ?>
            <div class="side-bottom">
                <a class="side-link" href="../index.php" target="_blank"><i class="bi bi-globe2"></i>Xem website</a>
                <a class="side-link" href="logout.php"><i class="bi bi-box-arrow-right"></i>Đăng xuất</a>
            </div>
        </aside>
        <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

        <!-- CONTENT -->
        <main class="main-area">
            <header class="topbar">
                <div class="d-flex align-items-start gap-3">
                    <button class="mobile-menu" id="menuToggle" aria-label="Mở menu"><i class="bi bi-list fs-5"></i></button>
                    <div><div class="eyebrow">Lumi Beauty · Admin panel</div><h1 class="page-title">Quản lý tài khoản</h1><p class="page-subtitle">Quản lý nhân sự, vai trò và trạng thái tài khoản nội bộ</p></div>
                </div>
                <div class="date-chip"><i class="bi bi-calendar3 me-2"></i><?= esc(date('d/m/Y')) ?></div>
            </header>

            <!-- THÔNG BÁO -->
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger">
                    <?= esc($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="alert alert-success">
                    <?= esc($success) ?>
                </div>
            <?php endif; ?>

            <!-- THỐNG KÊ -->
            <div class="row g-3 mb-4">

                <div class="col-md-4">
                    <div class="card stat-card p-3">
                        <h6>Tổng tài khoản nhân sự</h6>
                        <h3><?= number_format($total_accounts) ?></h3>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card stat-card p-3">
                        <h6>Đang hoạt động</h6>
                        <h3><?= number_format($active_accounts) ?></h3>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card stat-card p-3">
                        <h6>Đã khóa</h6>
                        <h3><?= number_format($locked_accounts) ?></h3>
                    </div>
                </div>

            </div>

            <!-- TÌM KIẾM + THÊM -->
            <div class="table-card mb-4">

                <div class="row g-3 align-items-center">

                    <div class="col-md-8">

                        <form method="GET" class="d-flex gap-2">

                            <input type="text"
                                   name="keyword"
                                   class="form-control"
                                   placeholder="Tên, email, số điện thoại..."
                                   value="<?= esc($keyword) ?>">

                            <button class="btn btn-pink">
                                Tìm kiếm
                            </button>

                            <a href="accounts.php"
                               class="btn btn-outline-secondary">
                                Xóa lọc
                            </a>

                        </form>

                    </div>

                    <div class="col-md-4 text-md-end">

                        <?php if (has_permission('accounts', 'create')): ?>
                        <button class="btn btn-pink"
                                data-bs-toggle="modal"
                                data-bs-target="#addModal">
                            + Thêm tài khoản
                        </button>
                        <?php endif; ?>

                    </div>

                </div>

            </div>

            <!-- DANH SÁCH -->
            <div class="table-card">

                <h5 class="mb-3">
                    Danh sách tài khoản
                </h5>

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead class="table-light">
                            <tr>
                                <th>ID</th>
                                <th>Họ tên</th>
                                <th>Email</th>
                                <th>Số điện thoại</th>
                                <th>Vai trò</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if ($accounts->num_rows > 0): ?>

                            <?php while ($account = $accounts->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <?= (int)$account['id'] ?>
                                    </td>

                                    <td>
                                        <?= esc($account['ho_ten']) ?>
                                    </td>

                                    <td>
                                        <?= esc($account['email']) ?>
                                    </td>

                                    <td>
                                        <?= esc($account['so_dien_thoai']) ?>
                                    </td>

                                    <td>
                                        <span class="badge <?= role_class($account['vai_tro']) ?>">
                                            <?= esc(role_text($account['vai_tro'])) ?>
                                        </span>
                                    </td>

                                    <td>

                                        <?php if ($account['trang_thai'] === 'hoat_dong'): ?>

                                            <span class="badge bg-success">
                                                Hoạt động
                                            </span>

                                        <?php else: ?>

                                            <span class="badge bg-danger">
                                                Đã khóa
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <?php if ($account['vai_tro'] !== 'quan_tri' && has_permission('accounts', 'edit')): ?>

                                            <button
                                                class="btn btn-sm btn-warning mb-1"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editModal"
                                                data-id="<?= (int)$account['id'] ?>"
                                                data-name="<?= esc($account['ho_ten']) ?>"
                                                data-email="<?= esc($account['email']) ?>"
                                                data-phone="<?= esc($account['so_dien_thoai']) ?>"
                                                data-role="<?= esc($account['vai_tro']) ?>"
                                                data-status="<?= esc($account['trang_thai']) ?>"
                                            >
                                                Sửa
                                            </button>

                                            <?php if ((int)$account['id'] !== $current_id): ?>
                                                <form method="POST" class="d-inline"
                                                      onsubmit="return confirm('Bạn có chắc muốn thay đổi trạng thái tài khoản này?')">
                                                    <input type="hidden" name="csrf" value="<?= esc($csrf) ?>">
                                                    <input type="hidden" name="action" value="toggle">
                                                    <input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
                                                    <button class="btn btn-sm <?= $account['trang_thai'] === 'hoat_dong' ? 'btn-danger' : 'btn-success' ?>">
                                                        <?= $account['trang_thai'] === 'hoat_dong' ? 'Khóa' : 'Mở khóa' ?>
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Tài khoản của bạn</span>
                                            <?php endif; ?>

                                        <?php else: ?>
                                            <span class="badge bg-danger">QTV cố định</span>
                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="text-center">
                                    Không tìm thấy tài khoản.
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>

        </main>
</div>

<?php if (has_permission('accounts', 'create')): ?>
<!-- =============================
     MODAL THÊM TÀI KHOẢN
============================= -->

<div class="modal fade" id="addModal" tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">
                    <h5 class="modal-title">
                        Thêm tài khoản
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf"
                           value="<?= esc($csrf) ?>">

                    <input type="hidden"
                           name="action"
                           value="add">

                    <div class="mb-3">
                        <label class="form-label">
                            Họ tên *
                        </label>

                        <input type="text"
                               name="ho_ten"
                               class="form-control"
                               required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Email *
                        </label>

                        <input type="email"
                               name="email"
                               class="form-control"
                               required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Số điện thoại
                        </label>

                        <input type="text"
                               name="so_dien_thoai"
                               class="form-control">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Mật khẩu *
                        </label>

                        <input type="password"
                               name="mat_khau"
                               class="form-control"
                               minlength="6"
                               required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Vai trò *
                        </label>

                        <select name="vai_tro"
                                class="form-select"
                                required>

                            <option value="nhan_vien">
                                Nhân viên
                            </option>

                            <option value="quan_ly">
                                Quản lý
                            </option>


                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Trạng thái
                        </label>

                        <select name="trang_thai"
                                class="form-select">

                            <option value="hoat_dong">
                                Hoạt động
                            </option>

                            <option value="khoa">
                                Khóa
                            </option>

                        </select>
                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal">
                        Đóng
                    </button>

                    <button type="submit"
                            class="btn btn-pink">
                        Thêm tài khoản
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<?php endif; ?>

<?php if (has_permission('accounts', 'edit')): ?>
<!-- =============================
     MODAL SỬA TÀI KHOẢN
============================= -->

<div class="modal fade" id="editModal" tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Cập nhật tài khoản
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf"
                           value="<?= esc($csrf) ?>">

                    <input type="hidden"
                           name="action"
                           value="edit">

                    <input type="hidden"
                           name="id"
                           id="edit_id">

                    <div class="mb-3">

                        <label class="form-label">
                            Họ tên *
                        </label>

                        <input type="text"
                               name="ho_ten"
                               id="edit_name"
                               class="form-control"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Email *
                        </label>

                        <input type="email"
                               name="email"
                               id="edit_email"
                               class="form-control"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Số điện thoại
                        </label>

                        <input type="text"
                               name="so_dien_thoai"
                               id="edit_phone"
                               class="form-control">

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Vai trò
                        </label>

                        <select name="vai_tro"
                                id="edit_role"
                                class="form-select">

                            <option value="nhan_vien">
                                Nhân viên
                            </option>

                            <option value="quan_ly">
                                Quản lý
                            </option>

                        </select>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Trạng thái
                        </label>

                        <select name="trang_thai"
                                id="edit_status"
                                class="form-select">

                            <option value="hoat_dong">
                                Hoạt động
                            </option>

                            <option value="khoa">
                                Khóa
                            </option>

                        </select>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Mật khẩu mới
                        </label>

                        <input type="password"
                               name="mat_khau"
                               class="form-control"
                               minlength="6">

                        <small class="text-muted">
                            Để trống nếu không muốn đổi mật khẩu.
                        </small>

                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal">
                        Đóng
                    </button>

                    <button type="submit"
                            class="btn btn-pink">
                        Lưu thay đổi
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

const editModal = document.getElementById('editModal');

editModal.addEventListener('show.bs.modal', function(event) {

    const button = event.relatedTarget;

    document.getElementById('edit_id').value =
        button.getAttribute('data-id');

    document.getElementById('edit_name').value =
        button.getAttribute('data-name');

    document.getElementById('edit_email').value =
        button.getAttribute('data-email');

    document.getElementById('edit_phone').value =
        button.getAttribute('data-phone');

    document.getElementById('edit_role').value =
        button.getAttribute('data-role');

    document.getElementById('edit_status').value =
        button.getAttribute('data-status');

});

</script>
<script>
const menuToggle = document.getElementById('menuToggle');
const adminSidebar = document.getElementById('adminSidebar');
const sidebarBackdrop = document.getElementById('sidebarBackdrop');
if (menuToggle && adminSidebar && sidebarBackdrop) {
    menuToggle.addEventListener('click', () => {
        adminSidebar.classList.toggle('show');
        sidebarBackdrop.classList.toggle('show');
    });
    sidebarBackdrop.addEventListener('click', () => {
        adminSidebar.classList.remove('show');
        sidebarBackdrop.classList.remove('show');
    });
}
</script>

</body>
</html>
