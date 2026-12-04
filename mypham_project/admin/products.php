<?php
require_once __DIR__ . '/auth.php';

require_roles(['nhan_vien', 'quan_ly', 'quan_tri']);

function h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$loi = '';
$thong_bao = '';
$tu_khoa = trim($_GET['q'] ?? '');
$san_pham_sua = null;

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

    /* ẨN / HIỆN SẢN PHẨM */
    if ($action === 'trang_thai') {

        $id = (int)($_POST['id'] ?? 0);
        $trang_thai = $_POST['trang_thai'] ?? '';

        if ($id <= 0 || !in_array($trang_thai, ['hoat_dong', 'an'], true)) {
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
        $trang_thai = $_POST['trang_thai'] ?? 'hoat_dong';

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
        } elseif (!in_array($trang_thai, ['hoat_dong', 'an'], true)) {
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
                                 so_luong = ?,
                                 mo_ta = ?,
                                 hinh_anh = ?,
                                 trang_thai = ?
                             WHERE id = ?"
                        );

                        if ($stmt) {
                            $gia_value = (float)$gia;
                            $so_luong_value = (int)$so_luong;

                            $stmt->bind_param(
                                'sidisssi',
                                $ten_san_pham,
                                $danh_muc_id,
                                $gia_value,
                                $so_luong_value,
                                $mo_ta,
                                $hinh_anh,
                                $trang_thai,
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
                                ngay_tao
                            )
                            VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
                        );

                        if ($stmt) {
                            $gia_value = (float)$gia;
                            $so_luong_value = (int)$so_luong;

                            $stmt->bind_param(
                                'sidisss',
                                $ten_san_pham,
                                $danh_muc_id,
                                $gia_value,
                                $so_luong_value,
                                $mo_ta,
                                $hinh_anh,
                                $trang_thai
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

<title>Quản lý sản phẩm | LUMI BEAUTY</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

<style>
:root{
 --wine:#762b4a;
 --wine2:#913c60;
 --pink:#c87598;
 --pale:#fff5f8;
 --ink:#352832;
 --muted:#8b7b84;
 --line:#f0e4e9;
 --white:#fff;
 --shadow:0 12px 34px rgba(91,43,65,.07);
}

*{
 box-sizing:border-box;
}

body{
 margin:0;
 background:#fbf7f9;
 color:var(--ink);
 font-family:Inter,"Segoe UI",Arial,sans-serif;
}

.admin-shell{
 min-height:100vh;
 display:flex;
}

.sidebar{
 width:258px;
 flex:0 0 258px;
 background:linear-gradient(180deg,#68233f,#843452 65%,#71304b);
 color:#fff;
 padding:27px 17px;
 display:flex;
 flex-direction:column;
}

.brand{
 display:flex;
 align-items:center;
 gap:12px;
 padding:0 10px 27px;
 border-bottom:1px solid rgba(255,255,255,.15);
 margin-bottom:23px;
}

.brand-icon{
 width:43px;
 height:43px;
 border:1px solid rgba(255,255,255,.55);
 border-radius:14px;
 display:grid;
 place-items:center;
 font-size:21px;
 background:rgba(255,255,255,.1);
}

.brand-name{
 font-weight:800;
 letter-spacing:2.5px;
 font-size:16px;
}

.brand-sub{
 font-size:9px;
 letter-spacing:1.8px;
 opacity:.7;
 margin-top:3px;
}

.nav-caption{
 font-size:10px;
 letter-spacing:1.7px;
 text-transform:uppercase;
 color:rgba(255,255,255,.55);
 padding:0 12px;
 margin:0 0 10px;
}

.side-link{
 display:flex;
 align-items:center;
 gap:12px;
 color:rgba(255,255,255,.84);
 text-decoration:none;
 padding:11px 13px;
 border-radius:11px;
 margin:3px 0;
 font-size:13px;
 transition:.2s;
}

.side-link i{
 font-size:17px;
 width:20px;
 text-align:center;
}

.side-link:hover,
.side-link.active{
 background:rgba(255,255,255,.15);
 color:#fff;
}

.side-link.active{
 box-shadow:inset 3px 0 #f0b5cc;
}

.sidebar-bottom{
 margin-top:auto;
 padding-top:20px;
 border-top:1px solid rgba(255,255,255,.15);
}

.main-area{
 min-width:0;
 flex:1;
}

.topbar{
 height:76px;
 background:#fff;
 border-bottom:1px solid var(--line);
 display:flex;
 align-items:center;
 justify-content:space-between;
 padding:0 34px;
 position:sticky;
 top:0;
 z-index:10;
}

.topbar-label{
 font-size:12px;
 color:var(--muted);
}

.admin-user{
 display:flex;
 align-items:center;
 gap:11px;
}

.avatar{
 width:38px;
 height:38px;
 border-radius:13px;
 background:#f8e5ed;
 color:var(--wine);
 display:grid;
 place-items:center;
 font-weight:800;
}

.user-name{
 font-size:12px;
 font-weight:700;
}

.user-role{
 font-size:10px;
 color:var(--muted);
 margin-top:2px;
}

.content{
 padding:30px 34px 45px;
 max-width:1600px;
 margin:auto;
}

.page-heading{
 display:flex;
 justify-content:space-between;
 align-items:flex-start;
 gap:16px;
 margin-bottom:25px;
}

.eyebrow{
 font-size:10px;
 letter-spacing:1.8px;
 text-transform:uppercase;
 color:var(--pink);
 font-weight:800;
}

.page-title{
 font-family:Georgia,serif;
 font-size:32px;
 font-weight:500;
 margin:5px 0 6px;
}

.page-desc{
 color:var(--muted);
 font-size:13px;
 margin:0;
}

.soft-card{
 background:#fff;
 border:1px solid var(--line);
 border-radius:18px;
 box-shadow:var(--shadow);
 padding:23px;
 margin-bottom:22px;
}

.section-title{
 font-size:15px;
 font-weight:750;
 margin:0;
 color:var(--ink);
}

.section-subtitle{
 font-size:11px;
 color:var(--muted);
 margin-top:5px;
}

.form-label{
 font-size:12px;
 font-weight:700;
 color:#5c4852;
 margin-bottom:7px;
}

.form-control,
.form-select{
 border:1px solid #eadde3;
 border-radius:10px;
 min-height:43px;
 font-size:13px;
 color:var(--ink);
}

.form-control:focus,
.form-select:focus{
 border-color:#c87598;
 box-shadow:0 0 0 3px rgba(200,117,152,.12);
}

textarea.form-control{
 min-height:95px;
}

.btn-lumi{
 background:linear-gradient(110deg,#c87598,#984364);
 border:0;
 color:#fff;
 border-radius:10px;
 padding:10px 17px;
 font-size:12px;
 font-weight:700;
}

.btn-lumi:hover{
 background:linear-gradient(110deg,#b96689,#7b2e4e);
 color:#fff;
}

.btn-outline-lumi{
 border:1px solid #d9a2b8;
 color:var(--wine);
 border-radius:10px;
 font-size:12px;
 font-weight:650;
}

.btn-outline-lumi:hover{
 background:var(--pale);
 color:var(--wine);
 border-color:var(--pink);
}

.btn-lightline{
 border:1px solid var(--line);
 background:#fff;
 color:#76636d;
 border-radius:10px;
 font-size:12px;
}

.input-group .form-control{
 border-radius:10px 0 0 10px;
}

.input-group .btn{
 border-radius:0 10px 10px 0;
}

.table-wrap{
 overflow-x:auto;
}

.table{
 margin:0;
 white-space:nowrap;
}

.table thead th{
 background:#fff7fa;
 color:#806674;
 font-size:10px;
 text-transform:uppercase;
 letter-spacing:.7px;
 font-weight:800;
 padding:14px 12px;
 border-bottom:1px solid var(--line);
}

.table tbody td{
 padding:13px 12px;
 border-color:#f4edf0;
 font-size:12px;
 vertical-align:middle;
}

.table tbody tr:hover{
 background:#fffafd;
}

.product-img{
 width:54px;
 height:54px;
 object-fit:cover;
 border-radius:12px;
 border:1px solid var(--line);
 background:#fff7fa;
}

.product-name{
 font-weight:700;
 color:#44313b;
 max-width:250px;
 white-space:normal;
}

.product-id{
 color:#a18d97;
 font-size:11px;
}

.status-pill{
 display:inline-flex;
 align-items:center;
 gap:6px;
 padding:6px 10px;
 border-radius:30px;
 font-size:10px;
 font-weight:750;
}

.status-on{
 background:#eaf7f0;
 color:#278354;
}

.status-off{
 background:#f1edf0;
 color:#82737c;
}

.action-btn{
 width:32px;
 height:32px;
 border:1px solid var(--line);
 border-radius:9px;
 background:#fff;
 color:#795367;
 display:inline-grid;
 place-items:center;
 text-decoration:none;
}

.action-btn:hover{
 background:var(--pale);
 color:var(--wine);
}

.alert{
 border:0;
 border-radius:12px;
 font-size:13px;
}

.helper{
 font-size:10px;
 color:#9a8992;
 margin-top:6px;
}

.form-top{
 display:flex;
 justify-content:space-between;
 align-items:flex-start;
 gap:12px;
 margin-bottom:20px;
}

.search-box{
 max-width:490px;
}

.empty-state{
 padding:42px 15px;
 text-align:center;
 color:var(--muted);
}

.empty-state i{
 font-size:30px;
 color:#d7a5b9;
 display:block;
 margin-bottom:10px;
}

@media(max-width:900px){
 .sidebar{
  width:220px;
  flex-basis:220px;
 }

 .content{
  padding:24px 20px;
 }

 .topbar{
  padding:0 20px;
 }
}

@media(max-width:700px){
 .admin-shell{
  display:block;
 }

 .sidebar{
  width:100%;
  min-height:0;
  padding:14px;
 }

 .brand{
  padding:0 5px 13px;
  margin-bottom:12px;
 }

 .sidebar nav{
  display:flex;
  overflow:auto;
  gap:5px;
 }

 .nav-caption{
  display:none;
 }

 .side-link{
  white-space:nowrap;
  margin:0;
  padding:9px 11px;
 }

 .sidebar-bottom{
  display:flex;
  margin-top:8px;
  padding-top:8px;
 }

 .topbar{
  height:64px;
  padding:0 16px;
 }

 .content{
  padding:20px 14px;
 }

 .page-heading{
  display:block;
 }

 .page-title{
  font-size:27px;
 }

 .soft-card{
  padding:17px;
 }

 .user-name{
  max-width:120px;
  overflow:hidden;
  text-overflow:ellipsis;
  white-space:nowrap;
 }
}
</style>
</head><body>

<div class="admin-shell">

<!-- SIDEBAR -->
<aside class="sidebar">

    <div class="brand">
        <div class="brand-icon">
            <i class="bi bi-flower1"></i>
        </div>

        <div>
            <div class="brand-name">LUMI BEAUTY</div>
            <div class="brand-sub">ADMINISTRATION</div>
        </div>
    </div>

    <div class="nav-caption">Tổng quan</div>

    <nav>
        <a class="side-link" href="dashboard.php">
            <i class="bi bi-grid-1x2"></i>Dashboard
        </a>

        <?php if (($_SESSION['vai_tro'] ?? '') === 'quan_tri'): ?>
            <a class="side-link" href="accounts.php">
                <i class="bi bi-people"></i>Quản lý nhân sự
            </a>
        <?php endif; ?>

        <a class="side-link" href="customers.php">
            <i class="bi bi-person-lines-fill"></i>Khách hàng
        </a>

        <a class="side-link active" href="products.php">
            <i class="bi bi-bag-heart"></i>Sản phẩm
        </a>

        <?php if (in_array($_SESSION['vai_tro'] ?? '', ['quan_ly','quan_tri'], true)): ?>
            <a class="side-link" href="categories.php">
                <i class="bi bi-tags"></i>Danh mục
            </a>
        <?php endif; ?>

        <a class="side-link" href="orders.php">
            <i class="bi bi-receipt"></i>Đơn hàng
        </a>

        <a class="side-link" href="inventory.php">
            <i class="bi bi-box-seam"></i>Kho hàng
        </a>

        <?php if (in_array($_SESSION['vai_tro'] ?? '', ['quan_ly','quan_tri'], true)): ?>
            <a class="side-link" href="promotions.php">
                <i class="bi bi-ticket-perforated"></i>Khuyến mãi
            </a>

            <a class="side-link" href="reports.php">
                <i class="bi bi-bar-chart-line"></i>Báo cáo thống kê
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-bottom">
        <a class="side-link" href="../index.php" target="_blank">
            <i class="bi bi-globe"></i>Xem website
        </a>

        <a class="side-link" href="logout.php">
            <i class="bi bi-box-arrow-left"></i>Đăng xuất
        </a>
    </div>

</aside>

<!-- NỘI DUNG CHÍNH -->
<main class="main-area">

    <!-- HEADER -->
    <header class="topbar">

        <div>
            <div class="fw-bold" style="font-size:13px">
                Khu vực quản trị
            </div>

            <div class="topbar-label">
                LUMI BEAUTY / Sản phẩm
            </div>
        </div>

        <div class="admin-user">

            <div class="avatar">
                <i class="bi bi-person-fill"></i>
            </div>

            <div>
                <div class="user-name">
                    <?= h($_SESSION['ho_ten'] ?? 'Quản trị viên') ?>
                </div>

                <div class="user-role">
                    <?= h(role_name($_SESSION['vai_tro'] ?? '')) ?>
                </div>
            </div>

        </div>

    </header>

    <div class="content">

        <!-- TIÊU ĐỀ -->
        <div class="page-heading">

            <div>
                <div class="eyebrow">Product management</div>

                <h1 class="page-title">
                    Quản lý sản phẩm
                </h1>

                <p class="page-desc">
                    Quản lý thông tin, giá bán, tồn kho và trạng thái hiển thị của sản phẩm.
                </p>
            </div>

            <a href="#product-form" class="btn btn-lumi">
                <i class="bi bi-plus-lg me-2"></i>
                Thêm sản phẩm
            </a>

        </div>

        <!-- THÔNG BÁO LỖI -->
        <?php if ($loi !== ''): ?>

            <div class="alert alert-danger mb-3">
                <i class="bi bi-exclamation-circle me-2"></i>
                <?= h($loi) ?>
            </div>

        <?php endif; ?>

        <!-- FORM THÊM / SỬA -->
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

                            <option value="hoat_dong"
                                <?= (
                                    ($san_pham_sua['trang_thai'] ?? 'hoat_dong')
                                    === 'hoat_dong'
                                ) ? 'selected' : '' ?>>

                                Đang hiển thị

                            </option>

                            <option value="an"
                                <?= (
                                    ($san_pham_sua['trang_thai'] ?? '')
                                    === 'an'
                                ) ? 'selected' : '' ?>>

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

                                <td class="fw-bold">
                                    <?= number_format((float)$row['gia'], 0, ',', '.') ?> ₫
                                </td>

                                <td>
                                    <?= (int)$row['so_luong'] ?>
                                </td>

                                <td>

                                    <?php if ($row['trang_thai'] === 'hoat_dong'): ?>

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

                                            <?php if ($row['trang_thai'] === 'hoat_dong'): ?>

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
                                                       value="hoat_dong">

                                                <button type="submit"
                                                        class="action-btn"
                                                        title="Hiện sản phẩm"
                                                        onclick="return confirm('Bạn muốn hiển thị sản phẩm này?')">

                                                    <i class="bi bi-eye"></i>

                                                </button>

                                            <?php endif; ?>

                                        </form>

                                    </div>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8">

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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>