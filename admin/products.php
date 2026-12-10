<?php
require_once __DIR__ . '/auth.php';

require_roles(['nhan_vien', 'quan_ly', 'quan_tri']);
require_permission('products', 'view');

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$loi = '';
$thong_bao = '';
$tu_khoa = trim($_GET['q'] ?? '');
$san_pham_sua = null;

// Danh sách loại da dùng thống nhất ở Admin và trang sản phẩm.
$loai_da_options = [
    'Da dầu',
    'Da dầu mụn',
    'Da khô',
    'Da hỗn hợp',
    'Da hỗn hợp thiên dầu',
    'Da hỗn hợp thiên khô',
    'Da thường',
    'Da nhạy cảm',
    'Mọi loại da'
];

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/* =====================================
   XỬ LÝ POST
===================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], (string)$_POST['csrf_token'])
    ) {
        http_response_code(400);
        die('Yêu cầu không hợp lệ.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'trang_thai') {
        require_permission('products', 'edit');
    } elseif ($action === 'luu_san_pham') {
        $post_id = (int)($_POST['id'] ?? 0);
        require_permission('products', $post_id > 0 ? 'edit' : 'create');
    } else {
        http_response_code(400);
        die('Thao tác không hợp lệ.');
    }

    /* ẨN / HIỆN SẢN PHẨM */
    if ($action === 'trang_thai') {

        $id = (int)($_POST['id'] ?? 0);
        $trang_thai = $_POST['trang_thai'] ?? '';

        if ($id <= 0 || !in_array($trang_thai, ['dang_ban', 'an'], true)) {
            $loi = 'Thông tin thao tác không hợp lệ.';
        } else {

            $stmt = $conn->prepare(
                "UPDATE san_pham SET trang_thai = ? WHERE id = ?"
            );

            if ($stmt) {
                $stmt->bind_param('si', $trang_thai, $id);

                if ($stmt->execute()) {
                    $stmt->close();
                    header('Location: products.php');
                    exit;
                } else {
                    $loi = 'Không thể cập nhật trạng thái sản phẩm.';
                    $stmt->close();
                }
            } else {
                $loi = 'Không thể chuẩn bị truy vấn.';
            }
        }
    }

    /* THÊM / CẬP NHẬT SẢN PHẨM */
    if ($action === 'luu_san_pham') {

        $id = (int)($_POST['id'] ?? 0);
        $ten_san_pham = trim($_POST['ten_san_pham'] ?? '');
        $danh_muc_id = (int)($_POST['danh_muc_id'] ?? 0);
        $gia = trim($_POST['gia'] ?? '');
        $so_luong = trim($_POST['so_luong'] ?? '');
        $mo_ta = trim($_POST['mo_ta'] ?? '');
        $hinh_anh = trim($_POST['hinh_anh'] ?? '');
        $trang_thai = $_POST['trang_thai'] ?? 'dang_ban';

        $loai_da_post = $_POST['loai_da'] ?? [];
        if (!is_array($loai_da_post)) {
            $loai_da_post = [];
        }
        $loai_da_chon = [];
        foreach ($loai_da_post as $loai) {
            $loai = trim((string)$loai);
            if (in_array($loai, $loai_da_options, true) && !in_array($loai, $loai_da_chon, true)) {
                $loai_da_chon[] = $loai;
            }
        }
        // "Mọi loại da" là lựa chọn bao quát, không cần ghép cùng lựa chọn khác.
        if (in_array('Mọi loại da', $loai_da_chon, true)) {
            $loai_da_chon = ['Mọi loại da'];
        }
        $loai_da = implode(', ', $loai_da_chon);

        if ($ten_san_pham === '') {
            $loi = 'Vui lòng nhập tên sản phẩm.';
        } elseif ($danh_muc_id <= 0) {
            $loi = 'Vui lòng chọn danh mục.';
        } elseif (!is_numeric($gia) || (float)$gia < 0) {
            $loi = 'Giá sản phẩm không hợp lệ.';
        } elseif (
            filter_var($so_luong, FILTER_VALIDATE_INT) === false
            || (int)$so_luong < 0
        ) {
            $loi = 'Số lượng phải là số nguyên không âm.';
        } elseif (!in_array($trang_thai, ['dang_ban', 'an'], true)) {
            $loi = 'Trạng thái sản phẩm không hợp lệ.';
        } else {

            $stmt_check = $conn->prepare(
                "SELECT id FROM danh_muc WHERE id = ? LIMIT 1"
            );

            if (!$stmt_check) {
                $loi = 'Không thể kiểm tra danh mục.';
            } else {

                $stmt_check->bind_param('i', $danh_muc_id);
                $stmt_check->execute();
                $category_exists = $stmt_check->get_result()->num_rows > 0;
                $stmt_check->close();

                if (!$category_exists) {
                    $loi = 'Danh mục không tồn tại.';
                } else {

                    if ($id > 0) {

                        $stmt = $conn->prepare(
                            "UPDATE san_pham
 SET ten_san_pham = ?,
     danh_muc_id = ?,
     gia = ?,
     mo_ta = ?,
     hinh_anh = ?,
     trang_thai = ?,
     loai_da = ?
 WHERE id = ?"
                        );

                        if ($stmt) {
                            $gia_value = (float)$gia;

                            $stmt->bind_param(
                                'sidssssi',
                                $ten_san_pham,
                                $danh_muc_id,
                                $gia_value,
                                $mo_ta,
                                $hinh_anh,
                                $trang_thai,
                                $loai_da,
                                $id
                            );

                            if ($stmt->execute()) {
                                $stmt->close();
                                header('Location: products.php');
                                exit;
                            } else {
                                $loi = 'Không thể cập nhật sản phẩm.';
                                $stmt->close();
                            }
                        } else {
                            $loi = 'Không thể chuẩn bị truy vấn cập nhật.';
                        }

                    } else {

                        $stmt = $conn->prepare(
                            "INSERT INTO san_pham
                            (
                                ten_san_pham,
                                danh_muc_id,
                                gia,
                                so_luong,
                                mo_ta,
                                hinh_anh,
                                trang_thai,
                                loai_da,
                                ngay_tao
                            )
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())"
                        );

                        if ($stmt) {
                            $gia_value = (float)$gia;
                            $so_luong_value = (int)$so_luong;

                            $stmt->bind_param(
                                'sidissss',
                                $ten_san_pham,
                                $danh_muc_id,
                                $gia_value,
                                $so_luong_value,
                                $mo_ta,
                                $hinh_anh,
                                $trang_thai,
                                $loai_da
                            );

                            if ($stmt->execute()) {
                                $stmt->close();
                                header('Location: products.php');
                                exit;
                            } else {
                                $loi = 'Không thể thêm sản phẩm.';
                                $stmt->close();
                            }
                        } else {
                            $loi = 'Không thể chuẩn bị truy vấn thêm.';
                        }
                    }
                }
            }
        }
    }
}

/* LẤY DANH MỤC */
$categories = $conn->query(
    "SELECT id, ten_danh_muc
     FROM danh_muc
     WHERE trang_thai = 'hoat_dong'
     ORDER BY ten_danh_muc ASC"
);

/* LẤY SẢN PHẨM ĐỂ SỬA */
if (isset($_GET['edit'])) {

    require_permission('products', 'edit');
    $id_edit = (int)$_GET['edit'];

    if ($id_edit > 0) {

        $stmt_edit = $conn->prepare(
            "SELECT *
             FROM san_pham
             WHERE id = ?
             LIMIT 1"
        );

        if ($stmt_edit) {
            $stmt_edit->bind_param('i', $id_edit);
            $stmt_edit->execute();

            $san_pham_sua = $stmt_edit
                ->get_result()
                ->fetch_assoc();

            $stmt_edit->close();
        }
    }
}

/* TÌM KIẾM / DANH SÁCH SẢN PHẨM */
if ($tu_khoa !== '') {

    $keyword = '%' . $tu_khoa . '%';

    $stmt = $conn->prepare(
        "SELECT sp.*, dm.ten_danh_muc
         FROM san_pham sp
         LEFT JOIN danh_muc dm
            ON sp.danh_muc_id = dm.id
         WHERE sp.ten_san_pham LIKE ?
         ORDER BY sp.id DESC"
    );

    if ($stmt) {
        $stmt->bind_param('s', $keyword);
        $stmt->execute();
        $result = $stmt->get_result();
    } else {
        $result = false;
        $loi = 'Không thể thực hiện tìm kiếm sản phẩm.';
    }

} else {

    $result = $conn->query(
        "SELECT sp.*, dm.ten_danh_muc
         FROM san_pham sp
         LEFT JOIN danh_muc dm
            ON sp.danh_muc_id = dm.id
         ORDER BY sp.id DESC"
    );
}
?><!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>Quản lý sản phẩm - LUMI BEAUTY</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

<style>
:root {
    --wine: #76203f;
    --wine-dark: #641a35;
    --wine-light: #963657;
    --rose: #b84b70;
    --pink: #b84b70;
    --rose-pale: #f8eaf0;
    --page: #fff7fa;
    --line: #eee3e8;
    --muted: #8b8588;
}
* { box-sizing: border-box; }
body {
    margin: 0;
    background: var(--page);
    color: #342b30;
    font-family: Arial, sans-serif;
}
.container-fluid { padding: 0; }
.container-fluid > .row { display: block; margin: 0; }
.sidebar {
    position: fixed;
    inset: 0 auto 0 0;
    z-index: 100;
    width: 283px;
    height: 100vh;
    min-height: 100vh;
    overflow-y: auto;
    padding: 0 16px 24px !important;
    background: linear-gradient(180deg, #76203f 0%, #681b38 100%);
    color: #fff;
    scrollbar-width: thin;
    scrollbar-color: rgba(255,255,255,.45) transparent;
}
.sidebar-brand {
    padding: 36px 10px 28px;
    margin-bottom: 20px;
    text-align: center;
    border-bottom: 1px solid rgba(255,255,255,.16);
}
.sidebar-brand .brand-name {
    color: #fff;
    font-family: Georgia, 'Times New Roman', serif;
    font-size: 30px;
    line-height: 1.42;
    font-weight: 700;
    letter-spacing: 2px;
}
.sidebar-brand .brand-sub {
    margin-top: 7px;
    color: rgba(255,255,255,.72);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 3px;
}
.sidebar-section {
    padding: 14px 14px 10px;
    color: rgba(255,255,255,.65);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 1.5px;
    text-transform: uppercase;
}
.sidebar a {
    display: flex;
    align-items: center;
    gap: 14px;
    min-height: 55px;
    margin: 3px 0;
    padding: 13px 15px;
    border-radius: 11px;
    color: rgba(255,255,255,.94);
    text-decoration: none;
    font-size: 14px;
    transition: background .18s ease, transform .18s ease;
}
.sidebar a i { width: 22px; font-size: 18px; text-align: center; }
.sidebar a:hover { background: rgba(255,255,255,.11); color: #fff; }
.sidebar a.active {
    background: rgba(255,255,255,.17);
    box-shadow: inset 3px 0 0 #f4c8d7;
    color: #fff;
}
.main-content {
    width: calc(100% - 283px);
    min-height: 100vh;
    margin-left: 283px;
    padding: 34px 40px 50px;
}
.page-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 20px;
    margin-bottom: 32px;
}
.page-eyebrow {
    margin-bottom: 7px;
    color: var(--rose);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 2.2px;
    text-transform: uppercase;
}
.page-title {
    margin: 0;
    color: var(--wine);
    font-family: Georgia, 'Times New Roman', serif;
    font-size: 36px;
    line-height: 1.2;
    font-weight: 700;
}
.page-desc { margin: 7px 0 0; color: var(--muted); font-size: 14px; }
.date-chip {
    flex: 0 0 auto;
    padding: 11px 16px;
    border: 1px solid var(--line);
    border-radius: 30px;
    background: #fff;
    color: #777076;
    font-size: 13px;
    box-shadow: 0 3px 12px rgba(70,25,43,.04);
}
.soft-card, .table-card, .stat-card {
    border: 1px solid rgba(238,227,232,.75);
    border-radius: 18px;
    background: #fff;
    box-shadow: 0 8px 24px rgba(85,32,53,.045);
}
.soft-card { padding: 25px; margin-bottom: 22px; }
.table-card { padding: 25px; }
.section-title {
    margin: 0 0 5px;
    color: var(--wine);
    font-size: 17px;
    font-weight: 700;
}
.section-subtitle, .helper { color: var(--muted); font-size: 13px; }
.form-top { display:flex; justify-content:space-between; align-items:flex-start; gap:16px; margin-bottom:18px; }
.form-label { margin-bottom: 8px; color: #3d3439; font-size: 14px; font-weight: 700; }
.form-control, .form-select {
    min-height: 45px;
    border: 1px solid #e6dfe3;
    border-radius: 9px;
    color: #3b3338;
    box-shadow: none !important;
    font-size: 14px;
}
.form-control:focus, .form-select:focus {
    border-color: #c77a96;
    box-shadow: 0 0 0 3px rgba(184,75,112,.10) !important;
}
textarea.form-control { min-height: 100px; }
.input-group-text { border-color: #e6dfe3 !important; border-radius: 0 9px 9px 0; }
.btn-lumi, .btn-pink {
    min-height: 42px;
    padding: 9px 17px;
    border: 0;
    border-radius: 9px;
    background: var(--wine);
    color: #fff;
    font-size: 14px;
    font-weight: 600;
}
.btn-lumi:hover, .btn-pink:hover { background: var(--wine-light); color: #fff; }
.btn-lightline {
    min-height: 40px;
    padding: 8px 14px;
    border: 1px solid #e8dce2;
    border-radius: 9px;
    background: #fff;
    color: #6e5962;
    font-size: 13px;
}
.btn-lightline:hover { background: var(--rose-pale); color: var(--wine); }
.table-wrap { width:100%; overflow-x:auto; }
.table { margin: 12px 0 0; font-size: 13px; }
.table thead th {
    padding: 14px 13px;
    border: 0;
    background: #f9edf2;
    color: var(--wine);
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
}
.table tbody td { padding: 15px 13px; border-color: #f0e9ed; vertical-align: middle; }
.table tbody tr:hover { background: #fffafd; }
.product-img { width: 48px; height: 48px; border-radius: 10px; object-fit: cover; background: #f8edf1; }
.product-id { color: var(--wine); font-weight: 700; }
.product-name { color: #3c3036; font-weight: 700; }
.status-pill { display:inline-flex; align-items:center; gap:6px; padding:6px 10px; border-radius:20px; font-size:11px; font-weight:700; white-space:nowrap; }
.status-on { background:#eaf7ef; color:#27834c; }
.status-off { background:#f5edf0; color:#8a6876; }
.action-btn {
    display:inline-flex; align-items:center; justify-content:center;
    width:34px; height:34px; border:1px solid #eee2e8; border-radius:9px;
    background:#fff; color:var(--wine); text-decoration:none;
}
.action-btn:hover { background:var(--rose-pale); color:var(--wine); }
@media (max-width: 900px) {
    .sidebar { position:relative; width:100%; height:auto; min-height:0; }
    .sidebar-brand { padding:20px 10px; }
    .main-content { width:100%; margin-left:0; padding:24px 18px; }
    .page-title { font-size:29px; }
}
@media (max-width: 575px) {
    .page-top { align-items:flex-start; flex-direction:column; }
    .soft-card { padding:18px; }
}
</style>
</head><body>

<div class="container-fluid">
    <div class="row">
        <!-- SIDEBAR THEO GIAO DIỆN MẪU LUMI BEAUTY -->
        <aside class="sidebar">
            <div class="sidebar-brand">
                <div class="brand-name">LUMI<br>BEAUTY</div>
                <div class="brand-sub">ADMINISTRATION</div>
            </div>

            <div class="sidebar-section">TỔNG QUAN</div>
            <a href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>

            <div class="sidebar-section">QUẢN LÝ HỆ THỐNG</div>
            <?php if (has_permission('accounts', 'view')): ?>
                <a href="staff.php"><i class="bi bi-person-gear"></i><span>Quản lý nhân sự</span></a>
            <?php endif; ?>
            <?php if (has_permission('customers', 'view')): ?>
                <a href="customers.php"><i class="bi bi-people"></i><span>Quản lý khách hàng</span></a>
            <?php endif; ?>
            <a href="products.php" class="active"><i class="bi bi-bag-heart"></i><span>Quản lý sản phẩm</span></a>
            <?php if (has_permission('categories', 'view')): ?>
                <a href="categories.php"><i class="bi bi-tags"></i><span>Quản lý danh mục</span></a>
            <?php endif; ?>
            <?php if (has_permission('orders', 'view')): ?>
                <a href="orders.php"><i class="bi bi-receipt"></i><span>Quản lý đơn hàng</span></a>
            <?php endif; ?>
            <?php if (has_permission('inventory', 'view')): ?>
                <a href="inventory.php"><i class="bi bi-box-seam"></i><span>Quản lý kho hàng</span></a>
            <?php endif; ?>
            <?php if (has_permission('promotions', 'view')): ?>
                <a href="promotions.php"><i class="bi bi-ticket-perforated"></i><span>Quản lý khuyến mãi</span></a>
            <?php endif; ?>
            <?php if (has_permission('reports', 'view')): ?>
                <a href="reports.php"><i class="bi bi-bar-chart-line"></i><span>Báo cáo thống kê</span></a>
            <?php endif; ?>
            <?php if (has_permission('accounts', 'view')): ?>
                <a href="accounts.php"><i class="bi bi-person-vcard"></i><span>Quản lý tài khoản</span></a>
            <?php endif; ?>
            <a href="logout.php"><i class="bi bi-box-arrow-right"></i><span>Đăng xuất</span></a>
        </aside>

        <!-- CONTENT -->
        <main class="main-content">
    <div class="content">

        <div class="page-top">
            <div>
                <div class="page-eyebrow">LUMI BEAUTY · ADMIN PANEL</div>
                <h1 class="page-title">Quản lý sản phẩm</h1>
                <p class="page-desc">Theo dõi thông tin, giá bán, tồn kho và trạng thái hiển thị sản phẩm của LUMI BEAUTY</p>
            </div>
            <div class="date-chip"><i class="bi bi-calendar3 me-2"></i><?= date('d/m/Y') ?></div>
        </div>

        <!-- THÔNG BÁO LỖI -->
        <?php if ($loi !== ''): ?>

            <div class="alert alert-danger mb-3">
                <i class="bi bi-exclamation-circle me-2"></i>
                <?= h($loi) ?>
            </div>

        <?php endif; ?>

        <!-- FORM THÊM / SỬA: chỉ người có quyền mới được thao tác -->
        <?php if (has_permission('products', 'create') || has_permission('products', 'edit')): ?>
        <section class="soft-card" id="product-form">

            <div class="form-top">

                <div>
                    <h2 class="section-title">
                        <i class="bi bi-<?= $san_pham_sua ? 'pencil-square' : 'plus-circle' ?> me-2"
                           style="color:var(--pink)"></i>

                        <?= $san_pham_sua
                            ? 'Cập nhật sản phẩm'
                            : 'Thêm sản phẩm mới' ?>
                    </h2>

                    <div class="section-subtitle">
                        Điền đầy đủ thông tin bên dưới để lưu sản phẩm vào hệ thống
                    </div>
                </div>

                <?php if ($san_pham_sua): ?>

                    <a href="products.php" class="btn btn-lightline btn-sm">
                        <i class="bi bi-x-lg me-1"></i>
                        Thoát chỉnh sửa
                    </a>

                <?php endif; ?>

            </div>

            <form method="POST">

                <input type="hidden"
                       name="csrf_token"
                       value="<?= h($_SESSION['csrf_token']) ?>">

                <input type="hidden"
                       name="action"
                       value="luu_san_pham">

                <input type="hidden"
                       name="id"
                       value="<?= (int)($san_pham_sua['id'] ?? 0) ?>">

                <div class="row g-3">

                    <div class="col-lg-6">

                        <label class="form-label">
                            Tên sản phẩm <span class="text-danger">*</span>
                        </label>

                        <input type="text"
                               name="ten_san_pham"
                               class="form-control"
                               placeholder="Nhập tên sản phẩm"
                               required
                               value="<?= h($san_pham_sua['ten_san_pham'] ?? '') ?>">

                    </div>

                    <div class="col-lg-6">

                        <label class="form-label">
                            Danh mục <span class="text-danger">*</span>
                        </label>

                        <select name="danh_muc_id"
                                class="form-select"
                                required>

                            <option value="">
                                -- Chọn danh mục --
                            </option>

                            <?php if ($categories): while ($dm = $categories->fetch_assoc()): ?>

                                <option value="<?= (int)$dm['id'] ?>"
                                    <?= (
                                        isset($san_pham_sua['danh_muc_id'])
                                        && $san_pham_sua['danh_muc_id'] == $dm['id']
                                    ) ? 'selected' : '' ?>>

                                    <?= h($dm['ten_danh_muc']) ?>

                                </option>

                            <?php endwhile; endif; ?>

                            <?php if ($categories) { $categories->data_seek(0); } ?>

                        </select>

                    </div>

                    <div class="col-12">
                        <label class="form-label">
                            Loại da phù hợp
                        </label>
                        <div class="border rounded-3 p-3" style="border-color:#eadde3 !important;background:#fffafd">
                            <div class="row g-2">
                                <?php
                                    $loai_da_hien_tai = [];
                                    if (!empty($san_pham_sua['loai_da'])) {
                                        $loai_da_hien_tai = array_map('trim', explode(',', $san_pham_sua['loai_da']));
                                    }
                                ?>
                                <?php foreach ($loai_da_options as $index => $loai): ?>
                                    <div class="col-sm-6 col-lg-4">
                                        <label class="d-flex align-items-center gap-2 p-2 rounded-2 h-100"
                                               style="background:#fff;border:1px solid #f0e4e9;cursor:pointer">
                                            <input class="form-check-input mt-0 loai-da-checkbox"
                                                   type="checkbox"
                                                   name="loai_da[]"
                                                   value="<?= h($loai) ?>"
                                                   <?= in_array($loai, $loai_da_hien_tai, true) ? 'checked' : '' ?>>
                                            <span class="small"><?= h($loai) ?></span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="helper mt-2">
                                Có thể chọn nhiều loại da. Chọn “Mọi loại da” nếu sản phẩm phù hợp với tất cả.
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">

                        <label class="form-label">
                            Giá sản phẩm (VNĐ) <span class="text-danger">*</span>
                        </label>

                        <div class="input-group">

                            <input type="number"
                                   name="gia"
                                   class="form-control"
                                   min="0"
                                   step="0.01"
                                   required
                                   placeholder="Ví dụ: 250000"
                                   value="<?= h($san_pham_sua['gia'] ?? '') ?>">

                            <span class="input-group-text bg-white"
                                  style="border-color:var(--line);font-size:12px">
                                VNĐ
                            </span>

                        </div>

                    </div>

                    <div class="col-md-6">

                        <label class="form-label">
                            Số lượng tồn kho <span class="text-danger">*</span>
                        </label>

                        <input type="number"
                               name="so_luong"
                               class="form-control"
                               min="0"
                               step="1"
                               required
                               placeholder="Nhập số lượng"
                               <?= $san_pham_sua ? 'readonly' : '' ?>
                               value="<?= h($san_pham_sua['so_luong'] ?? '0') ?>">

                    </div>

                    <div class="col-12">

                        <label class="form-label">
                            Đường dẫn hình ảnh
                        </label>

                        <input type="text"
                               name="hinh_anh"
                               class="form-control"
                               placeholder="Ví dụ: assets/images/kem-duong.jpg"
                               value="<?= h($san_pham_sua['hinh_anh'] ?? '') ?>">

                        <div class="helper">
                            Có thể nhập đường dẫn ảnh trong dự án hoặc URL hình ảnh.
                        </div>

                    </div>

                    <div class="col-12">

                        <label class="form-label">
                            Mô tả sản phẩm
                        </label>

                        <textarea name="mo_ta"
                                  class="form-control"
                                  rows="3"
                                  placeholder="Mô tả thành phần, công dụng hoặc thông tin sản phẩm..."><?= h($san_pham_sua['mo_ta'] ?? '') ?></textarea>

                    </div>

                    <div class="col-md-5">

                        <label class="form-label">
                            Trạng thái hiển thị
                        </label>

                        <select name="trang_thai" class="form-select">
    <option value="dang_ban"
        <?= (($san_pham_sua['trang_thai'] ?? 'dang_ban') === 'dang_ban')
            ? 'selected' : '' ?>>
        Đang kinh doanh
    </option>

    <option value="an"
        <?= (($san_pham_sua['trang_thai'] ?? '') === 'an')
            ? 'selected' : '' ?>>
        Đang ẩn
    </option>
</select>

                    </div>

                </div>

                <div class="d-flex flex-wrap gap-2 mt-4">

                    <button type="submit" class="btn btn-lumi">
                        <i class="bi bi-check2-circle me-2"></i>

                        <?= $san_pham_sua
                            ? 'Lưu thay đổi'
                            : 'Thêm sản phẩm' ?>
                    </button>

                    <?php if ($san_pham_sua): ?>

                        <a href="products.php" class="btn btn-lightline px-3">
                            Hủy
                        </a>

                    <?php endif; ?>

                </div>

            </form>

        </section>
        <?php endif; ?>

        <!-- DANH SÁCH SẢN PHẨM -->
        <section class="soft-card">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">

                <div>
                    <h2 class="section-title">
                        Danh sách sản phẩm
                    </h2>

                    <div class="section-subtitle">
                        Tra cứu và quản lý các sản phẩm đang có trong cửa hàng
                    </div>
                </div>

                <!-- TÌM KIẾM -->
                <form method="GET"
                      class="search-box w-100"
                      style="max-width:420px">

                    <div class="input-group">

                        <input type="text"
                               name="q"
                               class="form-control"
                               placeholder="Tìm theo tên sản phẩm..."
                               value="<?= h($tu_khoa) ?>">

                        <button class="btn btn-lumi" type="submit">
                            <i class="bi bi-search me-1"></i>
                            Tìm kiếm
                        </button>

                        <?php if ($tu_khoa !== ''): ?>

                            <a href="products.php"
                               class="btn btn-lightline d-flex align-items-center">
                                Xóa
                            </a>

                        <?php endif; ?>

                    </div>

                </form>

            </div>

            <!-- BẢNG SẢN PHẨM -->
            <div class="table-wrap">

                <table class="table align-middle">

                    <thead>
                        <tr>
                            <th>Mã</th>
                            <th>Hình ảnh</th>
                            <th>Tên sản phẩm</th>
                            <th>Danh mục</th>
                            <th>Loại da</th>
                            <th>Giá bán</th>
                            <th>Tồn kho</th>
                            <th>Trạng thái</th>
                            <th class="text-end">Thao tác</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($result && $result->num_rows > 0): ?>

                        <?php while ($row = $result->fetch_assoc()): ?>

                            <tr>

                                <td>
                                    <span class="product-id">
                                        #<?= (int)$row['id'] ?>
                                    </span>
                                </td>

                                <td>

                                    <?php if (!empty($row['hinh_anh'])): ?>

                                        <img src="<?= h($row['hinh_anh']) ?>"
                                             class="product-img"
                                             alt="<?= h($row['ten_san_pham']) ?>">

                                    <?php else: ?>

                                        <div class="product-img d-grid place-items-center text-muted"
                                             style="display:grid;place-items:center">
                                            <i class="bi bi-image"></i>
                                        </div>

                                    <?php endif; ?>

                                </td>

                                <td>
                                    <div class="product-name">
                                        <?= h($row['ten_san_pham']) ?>
                                    </div>
                                </td>

                                <td>
                                    <?= h($row['ten_danh_muc'] ?? 'Không có danh mục') ?>
                                </td>

                                <td style="min-width:150px;max-width:230px">
                                    <?php if (!empty($row['loai_da'])): ?>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php foreach (array_map('trim', explode(',', $row['loai_da'])) as $loai): ?>
                                                <span class="badge rounded-pill"
                                                      style="background:#f8eaf0;color:#76203f;font-weight:600">
                                                    <?= h($loai) ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted small">Chưa thiết lập</span>
                                    <?php endif; ?>
                                </td>

                                <td class="fw-bold">
                                    <?= number_format((float)$row['gia'], 0, ',', '.') ?> ₫
                                </td>

                                <td>
                                    <?= (int)$row['so_luong'] ?>
                                </td>

                                <td>

                                    <?php if ($row['trang_thai'] === 'dang_ban'): ?>

                                        <span class="status-pill status-on">
                                            <i class="bi bi-check-circle-fill"></i>
                                            Đang hiển thị
                                        </span>

                                    <?php else: ?>

                                        <span class="status-pill status-off">
                                            <i class="bi bi-eye-slash-fill"></i>
                                            Đang ẩn
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div class="d-flex justify-content-end gap-2">

                                        <?php if (has_permission('products', 'edit')): ?>
                                        <!-- SỬA -->
                                        <a href="products.php?edit=<?= (int)$row['id'] ?>"
                                           class="action-btn"
                                           title="Sửa sản phẩm">

                                            <i class="bi bi-pencil-square"></i>

                                        </a>

                                        <!-- ẨN / HIỆN -->
                                        <form method="POST" class="m-0">

                                            <input type="hidden"
                                                   name="csrf_token"
                                                   value="<?= h($_SESSION['csrf_token']) ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="trang_thai">

                                            <input type="hidden"
                                                   name="id"
                                                   value="<?= (int)$row['id'] ?>">

                                            <?php if ($row['trang_thai'] === 'dang_ban'): ?>

                                                <input type="hidden"
                                                       name="trang_thai"
                                                       value="an">

                                                <button type="submit"
                                                        class="action-btn"
                                                        title="Ẩn sản phẩm"
                                                        onclick="return confirm('Bạn muốn ẩn sản phẩm này?')">

                                                    <i class="bi bi-eye-slash"></i>

                                                </button>

                                            <?php else: ?>

                                                <input type="hidden"
                                                       name="trang_thai"
                                                       value="dang_ban">

                                                <button type="submit"
                                                        class="action-btn"
                                                        title="Hiện sản phẩm"
                                                        onclick="return confirm('Bạn muốn hiển thị sản phẩm này?')">

                                                    <i class="bi bi-eye"></i>

                                                </button>

                                            <?php endif; ?>

                                        </form>
                                        <?php else: ?>
                                            <span class="small text-muted">Chỉ xem</span>
                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="9">

                                <div class="empty-state">
                                    <i class="bi bi-search"></i>

                                    <strong>Không tìm thấy sản phẩm</strong>

                                    <div class="small mt-1">
                                        Thử thay đổi từ khóa tìm kiếm hoặc thêm sản phẩm mới.
                                    </div>
                                </div>

                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <div class="text-center small" style="color:#aa9aa2">
            © <?= date('Y') ?> LUMI BEAUTY · Hệ thống quản trị
        </div>

    </div>

        </main>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.querySelectorAll('.loai-da-checkbox').forEach(function (checkbox) {
    checkbox.addEventListener('change', function () {
        const allSkin = Array.from(document.querySelectorAll('.loai-da-checkbox'))
            .find(item => item.value === 'Mọi loại da');
        const others = Array.from(document.querySelectorAll('.loai-da-checkbox'))
            .filter(item => item.value !== 'Mọi loại da');

        if (this.value === 'Mọi loại da' && this.checked) {
            others.forEach(item => item.checked = false);
        } else if (this.value !== 'Mọi loại da' && this.checked && allSkin) {
            allSkin.checked = false;
        }
    });
});
</script>

</body>
</html>