
<?php
require_once __DIR__ . '/auth.php';
require_roles(['quan_ly', 'quan_tri']);
require_permission('categories', 'view');

require_once __DIR__ . '/../includes/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =============================
// CSRF TOKEN
// =============================
if (empty($_SESSION['csrf_categories'])) {
    $_SESSION['csrf_categories'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_categories'];

function cat_escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// =============================
// XỬ LÝ POST
// =============================
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf']) ||
        !is_string($_POST['csrf']) ||
        !hash_equals($csrf, $_POST['csrf'])
    ) {
        $error = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } else {

        $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';

        if ($action === 'add') {
            require_permission('categories', 'create');
        } elseif ($action === 'edit' || $action === 'toggle') {
            require_permission('categories', 'edit');
        } else {
            http_response_code(400);
            die('Thao tác không hợp lệ.');
        }

        // =============================
        // THÊM DANH MỤC
        // =============================
        if ($action === 'add') {

            $ten_danh_muc = isset($_POST['ten_danh_muc']) && is_string($_POST['ten_danh_muc']) ? trim($_POST['ten_danh_muc']) : '';
            $mo_ta = isset($_POST['mo_ta']) && is_string($_POST['mo_ta']) ? trim($_POST['mo_ta']) : '';
            $trang_thai = isset($_POST['trang_thai']) && is_string($_POST['trang_thai']) ? $_POST['trang_thai'] : 'hoat_dong';

            if ($ten_danh_muc === '') {
                $error = 'Tên danh mục không được để trống.';
            } elseif (!in_array($trang_thai, ['hoat_dong', 'an'], true)) {
                $error = 'Trạng thái không hợp lệ.';
            } else {

                // Kiểm tra tên danh mục trùng
                $stmt = $conn->prepare("
                    SELECT id
                    FROM danh_muc
                    WHERE ten_danh_muc = ?
                    LIMIT 1
                ");

                $stmt->bind_param("s", $ten_danh_muc);
                $stmt->execute();

                $exists = $stmt->get_result()->num_rows > 0;
                $stmt->close();

                if ($exists) {
                    $error = 'Tên danh mục đã tồn tại.';
                } else {

                    $stmt = $conn->prepare("
                        INSERT INTO danh_muc
                        (
                            ten_danh_muc,
                            mo_ta,
                            trang_thai
                        )
                        VALUES (?, ?, ?)
                    ");

                    $stmt->bind_param(
                        "sss",
                        $ten_danh_muc,
                        $mo_ta,
                        $trang_thai
                    );

                    if ($stmt->execute()) {
                        $stmt->close();

                        header("Location: categories.php");
                        exit;
                    } else {
                        $error = 'Không thể thêm danh mục.';
                        $stmt->close();
                    }
                }
            }
        }

        // =============================
        // SỬA DANH MỤC
        // =============================
        elseif ($action === 'edit') {

            $id = (int)($_POST['id'] ?? 0);
            $ten_danh_muc = isset($_POST['ten_danh_muc']) && is_string($_POST['ten_danh_muc']) ? trim($_POST['ten_danh_muc']) : '';
            $mo_ta = isset($_POST['mo_ta']) && is_string($_POST['mo_ta']) ? trim($_POST['mo_ta']) : '';
            $trang_thai = isset($_POST['trang_thai']) && is_string($_POST['trang_thai']) ? $_POST['trang_thai'] : '';

            if ($id <= 0 || $ten_danh_muc === '') {
                $error = 'Thông tin danh mục không hợp lệ.';
            } elseif (!in_array($trang_thai, ['hoat_dong', 'an'], true)) {
                $error = 'Trạng thái không hợp lệ.';
            } else {

                // Kiểm tra trùng tên
                $stmt = $conn->prepare("
                    SELECT id
                    FROM danh_muc
                    WHERE ten_danh_muc = ?
                      AND id <> ?
                    LIMIT 1
                ");

                $stmt->bind_param(
                    "si",
                    $ten_danh_muc,
                    $id
                );

                $stmt->execute();

                $exists = $stmt->get_result()->num_rows > 0;
                $stmt->close();

                if ($exists) {
                    $error = 'Tên danh mục đã được sử dụng.';
                } else {

                    $stmt = $conn->prepare("
                        UPDATE danh_muc
                        SET ten_danh_muc = ?,
                            mo_ta = ?,
                            trang_thai = ?
                        WHERE id = ?
                    ");

                    $stmt->bind_param(
                        "sssi",
                        $ten_danh_muc,
                        $mo_ta,
                        $trang_thai,
                        $id
                    );

                    if ($stmt->execute()) {
                        $stmt->close();

                        header("Location: categories.php");
                        exit;
                    } else {
                        $error = 'Không thể cập nhật danh mục.';
                        $stmt->close();
                    }
                }
            }
        }

        // =============================
        // ẨN / HIỆN DANH MỤC
        // =============================
        elseif ($action === 'toggle') {

            $id = (int)($_POST['id'] ?? 0);

            if ($id <= 0) {
                $error = 'ID danh mục không hợp lệ.';
            } else {

                $stmt = $conn->prepare("
                    SELECT id, trang_thai
                    FROM danh_muc
                    WHERE id = ?
                    LIMIT 1
                ");

                $stmt->bind_param("i", $id);
                $stmt->execute();

                $category = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$category) {
                    $error = 'Không tìm thấy danh mục.';
                } else {

                    $new_status = (
                        $category['trang_thai'] === 'hoat_dong'
                    ) ? 'an' : 'hoat_dong';

                    $stmt = $conn->prepare("
                        UPDATE danh_muc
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

                        header("Location: categories.php");
                        exit;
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
// TÌM KIẾM DANH MỤC
// =============================
$keyword = isset($_GET['keyword']) && is_string($_GET['keyword']) ? trim($_GET['keyword']) : '';

$sql = "
    SELECT
        id,
        ten_danh_muc,
        mo_ta,
        trang_thai
    FROM danh_muc
";

if ($keyword !== '') {
    $sql .= " WHERE ten_danh_muc LIKE ? ";
}

$sql .= " ORDER BY id DESC ";

$stmt = $conn->prepare($sql);

if ($keyword !== '') {
    $search = '%' . $keyword . '%';
    $stmt->bind_param("s", $search);
}

$stmt->execute();
$categories = $stmt->get_result();

// =============================
// THỐNG KÊ
// =============================
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM danh_muc
");

$total_categories = (int)$result->fetch_assoc()['total'];

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM danh_muc
    WHERE trang_thai = 'hoat_dong'
");

$active_categories = (int)$result->fetch_assoc()['total'];

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM danh_muc
    WHERE trang_thai = 'an'
");

$hidden_categories = (int)$result->fetch_assoc()['total'];

?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Quản lý danh mục - LUMI BEAUTY</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
:root{
 --lumi:#8e244d;--lumi-dark:#70203f;--lumi-mid:#b83b68;
 --lumi-soft:#f8e8ef;--page:#fff7fa;--ink:#33252c;
 --muted:#887982;--line:#f0e3e9;--shadow:0 8px 26px rgba(112,32,63,.07)
}
*{box-sizing:border-box}
body{margin:0;background:var(--page);font-family:Arial,sans-serif;color:var(--ink);font-size:14px}
.admin-shell{min-height:100vh}
.sidebar{
 width:283px;position:fixed;inset:0 auto 0 0;
 background:linear-gradient(180deg,#792141 0%,#651a38 100%);
 padding:30px 17px 22px;color:#fff;z-index:1000;overflow-y:auto;
 box-shadow:5px 0 22px rgba(71,15,37,.10)
}
.brand{padding:8px 10px 27px;text-align:center;border-bottom:1px solid rgba(255,255,255,.16);margin-bottom:22px}
.brand-name{font-family:Georgia,serif;font-size:29px;line-height:1.48;font-weight:700;letter-spacing:2px;max-width:180px;margin:0 auto}
.brand-sub{display:block;font-size:11px;letter-spacing:3px;color:#f0cbd9;margin-top:7px;font-weight:700}
.nav-caption{font-size:11px;text-transform:uppercase;letter-spacing:1.8px;color:#e7b9ca;padding:10px 14px 9px;font-weight:700}
.side-link{display:flex;align-items:center;gap:13px;padding:13px 14px;border-radius:11px;color:#f9edf2;text-decoration:none;font-size:14px;margin:4px 0;transition:.2s;min-height:48px}
.side-link i{font-size:19px;width:21px;text-align:center}
.side-link:hover,.side-link.active{background:rgba(255,255,255,.16);color:#fff}
.side-link.active{box-shadow:inset 3px 0 #f2c5d6}
.side-bottom{border-top:1px solid rgba(255,255,255,.16);margin-top:22px;padding-top:15px}
.main-area{margin-left:283px;min-height:100vh;padding:35px 56px 48px}
.topbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:32px}
.eyebrow{font-size:11px;color:var(--lumi-mid);font-weight:700;letter-spacing:2px;text-transform:uppercase}
.page-title{font-family:Georgia,serif;font-size:36px;line-height:1.2;color:var(--lumi-dark);font-weight:700;margin:7px 0 6px}
.page-subtitle{font-size:14px;color:var(--muted);margin:0}
.date-chip{display:inline-flex;align-items:center;background:#fff;border:1px solid var(--line);border-radius:30px;padding:12px 16px;color:#766671;font-size:12px;white-space:nowrap;box-shadow:0 4px 14px rgba(112,32,63,.04)}
.section-label{font-size:14px;font-weight:700;color:var(--lumi-dark);margin:0}
.section-hint{font-size:11px;color:var(--muted);margin-top:4px}
.stat-card,.panel,.table-card{background:#fff;border:1px solid rgba(240,227,233,.8);border-radius:18px;box-shadow:var(--shadow)}
.stat-card{padding:23px;height:100%;position:relative;overflow:hidden;min-height:180px}
.stat-top{display:flex;justify-content:space-between;align-items:center;margin-bottom:15px}
.stat-icon{width:48px;height:48px;border-radius:15px;display:grid;place-items:center;background:var(--lumi-soft);color:var(--lumi);font-size:20px}
.stat-label{font-size:13px;color:var(--muted);font-weight:600}
.stat-card h6{font-size:13px;color:var(--muted);font-weight:600;margin-bottom:16px}
.stat-value,.stat-card h3{font-size:31px;line-height:1.2;font-weight:700;color:var(--lumi-dark);margin:0 0 8px}
.stat-note{font-size:12px;color:#9a8a92}
.stat-card:after{content:"";position:absolute;width:90px;height:90px;border-radius:50%;background:rgba(184,59,104,.045);right:-28px;bottom:-35px}
.table-card{padding:24px;margin-bottom:20px}
.table-card h5{font-size:16px;font-weight:700;color:var(--lumi-dark)}
.table{font-size:13px;margin-bottom:0}
.table thead th{background:#fbf0f4;color:#7a2949;border:0;font-size:12px;font-weight:700;padding:15px;white-space:nowrap}
.table tbody td{padding:16px 15px;border-color:#f4eaf0;color:#55464d;vertical-align:middle}
.table tbody tr:last-child td{border-bottom:0}
.table-hover tbody tr:hover{background:#fff9fb}
.form-control,.form-select{border:1px solid #ead8e1;border-radius:9px;font-size:14px;padding:11px 13px;color:var(--ink)}
.form-control:focus,.form-select:focus{border-color:#c77a98;box-shadow:0 0 0 .2rem rgba(142,36,77,.10)}
.btn{border-radius:9px;font-size:13px;font-weight:700;padding:10px 14px}
.btn-pink{background:var(--lumi);color:#fff;border:1px solid var(--lumi)}
.btn-pink:hover{background:var(--lumi-mid);border-color:var(--lumi-mid);color:#fff}
.btn-warning{background:#fff1d8;border-color:#f5dfb5;color:#936516}
.btn-danger{background:#fdebed;border-color:#f8d4d9;color:#bd3546}
.btn-success{background:#e8f6ee;border-color:#ccebd8;color:#25834f}
.btn-outline-secondary{border-color:#e5d7de;color:#776a72}
.badge{font-size:11px;padding:7px 10px;border-radius:30px}
.modal-content{border:0;border-radius:16px;box-shadow:0 18px 50px rgba(71,15,37,.18);overflow:hidden}
.modal-header{background:#fbf0f4;border-bottom:1px solid var(--line);padding:18px 22px}
.modal-title{font-family:Georgia,serif;color:var(--lumi-dark);font-weight:700;font-size:20px}
.modal-body{padding:22px}
.modal-footer{border-top:1px solid var(--line);padding:15px 22px}
.form-label{font-size:13px;font-weight:700;color:#6e4355}
.alert{border-radius:12px;font-size:13px}
.mobile-menu{display:none;border:1px solid var(--line);background:#fff;color:var(--lumi);border-radius:10px;padding:8px 11px}
.sidebar-backdrop{display:none}
@media(max-width:1100px){.main-area{padding-left:32px;padding-right:32px}}
@media(max-width:991.98px){
 .sidebar{transform:translateX(-100%);transition:transform .25s}
 .sidebar.show{transform:translateX(0)}
 .main-area{margin-left:0;padding:24px}
 .mobile-menu{display:inline-flex}
 .sidebar-backdrop.show{display:block;position:fixed;inset:0;background:rgba(35,15,25,.38);z-index:999}
}
@media(max-width:575.98px){
 .main-area{padding:18px 14px 28px}
 .topbar{align-items:flex-start}
 .page-title{font-size:27px}
 .date-chip{display:none}
 .stat-card{padding:17px;min-height:145px}
 .stat-value,.stat-card h3{font-size:25px}
 .table-card{padding:15px}
 .table-card .row form{flex-wrap:wrap}
 .table-card .row form .form-control{min-width:150px}
}
    </style>

</head>

<body>

<div class="admin-shell">
    <aside class="sidebar" id="adminSidebar">
        <div class="brand"><div class="brand-name">LUMI<br>BEAUTY</div><span class="brand-sub">ADMINISTRATION</span></div>
        <div class="nav-caption">Tổng quan</div>
        <a class="side-link" href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i>Dashboard</a>
        <div class="nav-caption mt-3">Quản lý hệ thống</div>
        <?php if (has_permission('accounts', 'view')): ?>
            <a class="side-link" href="accounts.php"><i class="bi bi-person-gear"></i>Quản lý nhân sự</a>
        <?php endif; ?>
        <?php if (has_permission('customers', 'view')): ?>
            <a class="side-link" href="customers.php"><i class="bi bi-people"></i>Quản lý khách hàng</a>
        <?php endif; ?>
        <?php if (has_permission('products', 'view')): ?>
            <a class="side-link" href="products.php"><i class="bi bi-bag-heart"></i>Quản lý sản phẩm</a>
        <?php endif; ?>
        <a class="side-link active" href="categories.php"><i class="bi bi-tags"></i>Quản lý danh mục</a>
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
        <?php if (has_permission('accounts', 'view')): ?>
            <a class="side-link" href="accounts.php"><i class="bi bi-person-lock"></i>Quản lý tài khoản</a>
        <?php endif; ?>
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
                <div>
                    <div class="eyebrow">Lumi Beauty · Admin panel</div>
                    <h1 class="page-title">Quản lý danh mục</h1>
                    <p class="page-subtitle">Quản lý danh mục và trạng thái hiển thị sản phẩm</p>
                </div>
            </div>
            <div class="date-chip"><i class="bi bi-calendar3 me-2"></i><?= date('d/m/Y') ?></div>
        </header>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= cat_escape($error) ?></div>
        <?php endif; ?>

        <div class="row g-3 mb-4">
            <div class="col-md-4"><div class="card stat-card p-3"><h6>Tổng danh mục</h6><h3><?= number_format($total_categories) ?></h3></div></div>
            <div class="col-md-4"><div class="card stat-card p-3"><h6>Đang hoạt động</h6><h3><?= number_format($active_categories) ?></h3></div></div>
            <div class="col-md-4"><div class="card stat-card p-3"><h6>Đang ẩn</h6><h3><?= number_format($hidden_categories) ?></h3></div></div>
        </div>

        <div class="table-card mb-4">
            <div class="row g-3 align-items-center">
                <div class="col-md-8">
                    <form method="GET" class="d-flex gap-2">
                        <input type="text" name="keyword" class="form-control" placeholder="Nhập tên danh mục..." value="<?= cat_escape($keyword) ?>">
                        <button class="btn btn-pink"><i class="bi bi-search me-1"></i>Tìm kiếm</button>
                        <a href="categories.php" class="btn btn-outline-secondary">Làm mới</a>
                    </form>
                </div>
                <?php if (has_permission('categories', 'create')): ?>
                <div class="col-md-4 text-md-end">
                    <button class="btn btn-pink" data-bs-toggle="modal" data-bs-target="#addModal"><i class="bi bi-plus-lg me-1"></i>Thêm danh mục</button>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="table-card">
            <h5 class="mb-3">Danh sách danh mục</h5>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr><th>ID</th><th>Tên danh mục</th><th>Mô tả</th><th>Trạng thái</th><th>Thao tác</th></tr></thead>
                    <tbody>
                    <?php if ($categories->num_rows > 0): ?>
                        <?php while ($category = $categories->fetch_assoc()): ?>
                            <tr>
                                <td><?= (int)$category['id'] ?></td>
                                <td class="fw-semibold"><?= cat_escape($category['ten_danh_muc']) ?></td>
                                <td><?= cat_escape($category['mo_ta']) ?></td>
                                <td>
                                    <?php if ($category['trang_thai'] === 'hoat_dong'): ?>
                                        <span class="badge bg-success">Hoạt động</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Đang ẩn</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if (has_permission('categories', 'edit')): ?>
                                        <button class="btn btn-sm btn-warning mb-1" data-bs-toggle="modal" data-bs-target="#editModal"
                                            data-id="<?= (int)$category['id'] ?>"
                                            data-name="<?= cat_escape($category['ten_danh_muc']) ?>"
                                            data-description="<?= cat_escape($category['mo_ta']) ?>"
                                            data-status="<?= cat_escape($category['trang_thai']) ?>">
                                            <i class="bi bi-pencil-square me-1"></i>Sửa
                                        </button>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Bạn có chắc muốn thay đổi trạng thái danh mục này?')">
                                            <input type="hidden" name="csrf" value="<?= cat_escape($csrf) ?>">
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="id" value="<?= (int)$category['id'] ?>">
                                            <button class="btn btn-sm <?= $category['trang_thai'] === 'hoat_dong' ? 'btn-danger' : 'btn-success' ?>">
                                                <i class="bi <?= $category['trang_thai'] === 'hoat_dong' ? 'bi-eye-slash' : 'bi-eye' ?> me-1"></i><?= $category['trang_thai'] === 'hoat_dong' ? 'Ẩn' : 'Hiện' ?>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted small">Chỉ xem</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted">Không tìm thấy danh mục.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</div>

<?php if (has_permission('categories', 'create')): ?>
<!-- MODAL THÊM -->
<div class="modal fade"
     id="addModal"
     tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Thêm danh mục
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf"
                           value="<?= cat_escape($csrf) ?>">

                    <input type="hidden"
                           name="action"
                           value="add">

                    <div class="mb-3">

                        <label class="form-label">
                            Tên danh mục *
                        </label>

                        <input type="text"
                               name="ten_danh_muc"
                               class="form-control"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Mô tả
                        </label>

                        <textarea name="mo_ta"
                                  class="form-control"
                                  rows="4"></textarea>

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

                            <option value="an">
                                Ẩn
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

                        Thêm danh mục

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>
<?php endif; ?>

<?php if (has_permission('categories', 'edit')): ?>
<!-- MODAL SỬA -->
<div class="modal fade"
     id="editModal"
     tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Cập nhật danh mục
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf"
                           value="<?= cat_escape($csrf) ?>">

                    <input type="hidden"
                           name="action"
                           value="edit">

                    <input type="hidden"
                           name="id"
                           id="edit_id">

                    <div class="mb-3">

                        <label class="form-label">
                            Tên danh mục *
                        </label>

                        <input type="text"
                               name="ten_danh_muc"
                               id="edit_name"
                               class="form-control"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Mô tả
                        </label>

                        <textarea name="mo_ta"
                                  id="edit_description"
                                  class="form-control"
                                  rows="4"></textarea>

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

                            <option value="an">
                                Ẩn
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

    document.getElementById('edit_description').value =
        button.getAttribute('data-description');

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
