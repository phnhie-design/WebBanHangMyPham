
<?php
require_once __DIR__ . '/auth.php';

require_permission('promotions', 'view');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['csrf_promotions'])) {
    $_SESSION['csrf_promotions'] = bin2hex(random_bytes(32));
}

$thong_bao = '';
$loai_thong_bao = 'success';

$loai_giam_hop_le = ['phan_tram', 'tien_mat'];

$id_sua = (int)($_GET['edit'] ?? 0);
if ($id_sua > 0) {
    require_permission('promotions', 'edit');
}
$khuyen_mai_sua = null;

// Lấy dữ liệu khuyến mãi cần sửa
if ($id_sua > 0) {
    $stmt = $conn->prepare(
        "SELECT * FROM khuyen_mai WHERE id = ?"
    );

    $stmt->bind_param("i", $id_sua);
    $stmt->execute();

    $khuyen_mai_sua = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$khuyen_mai_sua) {
        $id_sua = 0;
    }
}

// XỬ LÝ THÊM / SỬA / NGỪNG KHUYẾN MÃI
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !is_string($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_promotions'],
            $_POST['csrf_token']
        )
    ) {
        $thong_bao = 'Phiên làm việc không hợp lệ.';
        $loai_thong_bao = 'danger';

    } else {

        $hanh_dong = isset($_POST['hanh_dong']) && is_string($_POST['hanh_dong']) ? $_POST['hanh_dong'] : '';

        try {
            if ($hanh_dong === 'them') {
                require_permission('promotions', 'create');
            } elseif ($hanh_dong === 'sua') {
                require_permission('promotions', 'edit');
            } elseif ($hanh_dong === 'ngung') {
                require_permission('promotions', 'delete');
            } else {
                throw new Exception('Thao tác không hợp lệ.');
            }

            // NGỪNG HOẠT ĐỘNG
            if ($hanh_dong === 'ngung') {

                $id = (int)($_POST['id'] ?? 0);

                if ($id <= 0) {
                    throw new Exception('Mã khuyến mãi không hợp lệ.');
                }

                $stmt = $conn->prepare(
                    "UPDATE khuyen_mai
                     SET trang_thai = 'ngung_hoat_dong'
                     WHERE id = ?"
                );

                $stmt->bind_param("i", $id);
                $stmt->execute();

                if ($stmt->affected_rows >= 0) {
                    $thong_bao = 'Đã ngừng chương trình khuyến mãi.';
                }

                $stmt->close();

            // THÊM HOẶC CẬP NHẬT
            } elseif (
                $hanh_dong === 'them' ||
                $hanh_dong === 'sua'
            ) {

                $id = (int)($_POST['id'] ?? 0);

                $ten = isset($_POST['ten_khuyen_mai']) && is_string($_POST['ten_khuyen_mai']) ? trim($_POST['ten_khuyen_mai']) : '';
                $ma = isset($_POST['ma_khuyen_mai']) && is_string($_POST['ma_khuyen_mai']) ? strtoupper(trim($_POST['ma_khuyen_mai'])) : '';
                $mo_ta = isset($_POST['mo_ta']) && is_string($_POST['mo_ta']) ? trim($_POST['mo_ta']) : '';

                $loai = isset($_POST['loai_giam']) && is_string($_POST['loai_giam']) ? $_POST['loai_giam'] : '';

                $gia_tri = (float)($_POST['gia_tri'] ?? 0);
                $don_toi_thieu = (float)($_POST['don_hang_toi_thieu'] ?? 0);
                $giam_toi_da_input = (float)($_POST['giam_toi_da'] ?? 0);
                $giam_toi_da = $giam_toi_da_input > 0 ? $giam_toi_da_input : null;
                $so_luong_ma = max(0, (int)($_POST['so_luong_ma'] ?? 0));
                $moi_khach_mot_lan = isset($_POST['moi_khach_mot_lan']) ? 1 : 0;

                $ngay_bat_dau = isset($_POST['ngay_bat_dau']) && is_string($_POST['ngay_bat_dau']) ? $_POST['ngay_bat_dau'] : '';
                $ngay_ket_thuc = isset($_POST['ngay_ket_thuc']) && is_string($_POST['ngay_ket_thuc']) ? $_POST['ngay_ket_thuc'] : '';

                $trang_thai = isset($_POST['trang_thai']) && is_string($_POST['trang_thai']) ? $_POST['trang_thai'] : 'hoat_dong';

                if ($ten === '') {
                    throw new Exception('Vui lòng nhập tên khuyến mãi.');
                }

                if (
                    mb_strlen($ten) > 150 ||
                    mb_strlen($ma) > 50
                ) {
                    throw new Exception('Tên hoặc mã khuyến mãi quá dài.');
                }

                if (
                    $ma !== '' &&
                    !preg_match('/^[A-Z0-9_-]+$/', $ma)
                ) {
                    throw new Exception(
                        'Mã khuyến mãi chỉ được chứa chữ, số, dấu gạch ngang và gạch dưới.'
                    );
                }

                if (!in_array($loai, $loai_giam_hop_le, true)) {
                    throw new Exception('Loại giảm giá không hợp lệ.');
                }

                if ($gia_tri <= 0 || $don_toi_thieu < 0 || $giam_toi_da_input < 0 || $so_luong_ma < 0) {
                    throw new Exception('Giá trị giảm, giảm tối đa, số lượng mã hoặc đơn tối thiểu không hợp lệ.');
                }

                if ($loai === 'phan_tram' && $gia_tri > 100) {
                    throw new Exception('Giảm theo phần trăm không được vượt quá 100%.');
                }

                if (
                    !in_array(
                        $trang_thai,
                        ['hoat_dong', 'ngung_hoat_dong'],
                        true
                    )
                ) {
                    throw new Exception('Trạng thái không hợp lệ.');
                }

                if ($ngay_bat_dau === '' || $ngay_ket_thuc === '') {
                    throw new Exception('Vui lòng chọn thời gian khuyến mãi.');
                }

                $bat_dau = strtotime($ngay_bat_dau);
                $ket_thuc = strtotime($ngay_ket_thuc);

                if (!$bat_dau || !$ket_thuc || $ket_thuc <= $bat_dau) {
                    throw new Exception('Ngày kết thúc phải sau ngày bắt đầu.');
                }

                $ngay_bat_dau_sql = date('Y-m-d H:i:s', $bat_dau);
                $ngay_ket_thuc_sql = date('Y-m-d H:i:s', $ket_thuc);

                // Kiểm tra mã khuyến mãi trùng
                if ($ma !== '') {

                    if ($hanh_dong === 'sua') {

                        $stmt = $conn->prepare(
                            "SELECT id
                             FROM khuyen_mai
                             WHERE ma_khuyen_mai = ?
                             AND id <> ?
                             LIMIT 1"
                        );

                        $stmt->bind_param("si", $ma, $id);

                    } else {

                        $stmt = $conn->prepare(
                            "SELECT id
                             FROM khuyen_mai
                             WHERE ma_khuyen_mai = ?
                             LIMIT 1"
                        );

                        $stmt->bind_param("s", $ma);
                    }

                    $stmt->execute();
                    $trung_ma = $stmt->get_result()->num_rows > 0;
                    $stmt->close();

                    if ($trung_ma) {
                        throw new Exception('Mã khuyến mãi đã tồn tại.');
                    }
                }

                // CẬP NHẬT
                if ($hanh_dong === 'sua') {

                    if ($id <= 0) {
                        throw new Exception('ID khuyến mãi không hợp lệ.');
                    }

                    $stmt = $conn->prepare(
                        "UPDATE khuyen_mai SET
                            ten_khuyen_mai = ?,
                            ma_khuyen_mai = NULLIF(?, ''),
                            mo_ta = NULLIF(?, ''),
                            loai_giam = ?,
                            gia_tri = ?,
                            don_hang_toi_thieu = ?,
                            giam_toi_da = ?,
                            so_luong_ma = ?,
                            moi_khach_mot_lan = ?,
                            ngay_bat_dau = ?,
                            ngay_ket_thuc = ?,
                            trang_thai = ?
                         WHERE id = ?"
                    );

                    $stmt->bind_param(
                        "ssssdddiisssi",
                        $ten,
                        $ma,
                        $mo_ta,
                        $loai,
                        $gia_tri,
                        $don_toi_thieu,
                        $giam_toi_da,
                        $so_luong_ma,
                        $moi_khach_mot_lan,
                        $ngay_bat_dau_sql,
                        $ngay_ket_thuc_sql,
                        $trang_thai,
                        $id
                    );

                    $stmt->execute();
                    $stmt->close();

                    $thong_bao = 'Cập nhật khuyến mãi thành công.';

                // THÊM MỚI
                } else {

                    $stmt = $conn->prepare(
                        "INSERT INTO khuyen_mai (
                            ten_khuyen_mai,
                            ma_khuyen_mai,
                            mo_ta,
                            loai_giam,
                            gia_tri,
                            don_hang_toi_thieu,
                            giam_toi_da,
                            so_luong_ma,
                            moi_khach_mot_lan,
                            ngay_bat_dau,
                            ngay_ket_thuc,
                            trang_thai
                        )
                        VALUES (
                            ?, NULLIF(?, ''), NULLIF(?, ''),
                            ?, ?, ?, ?, ?, ?, ?, ?, ?
                        )"
                    );

                    $stmt->bind_param(
                        "ssssdddiisss",
                        $ten,
                        $ma,
                        $mo_ta,
                        $loai,
                        $gia_tri,
                        $don_toi_thieu,
                        $giam_toi_da,
                        $so_luong_ma,
                        $moi_khach_mot_lan,
                        $ngay_bat_dau_sql,
                        $ngay_ket_thuc_sql,
                        $trang_thai
                    );

                    $stmt->execute();
                    $stmt->close();

                    $thong_bao = 'Thêm khuyến mãi thành công.';
                }

                $id_sua = 0;
                $khuyen_mai_sua = null;

            } else {
                throw new Exception('Thao tác không hợp lệ.');
            }

        } catch (Throwable $ex) {

            $thong_bao = $ex->getMessage();
            $loai_thong_bao = 'danger';
        }
    }
}

// Lấy lại dữ liệu sau khi thêm hoặc sửa
if ($id_sua > 0 && !$khuyen_mai_sua) {

    $stmt = $conn->prepare(
        "SELECT * FROM khuyen_mai WHERE id = ?"
    );

    $stmt->bind_param("i", $id_sua);
    $stmt->execute();

    $khuyen_mai_sua = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

// Lấy danh sách khuyến mãi
$stmt = $conn->prepare(
    "SELECT *
     FROM khuyen_mai
     ORDER BY ngay_tao DESC"
);

$stmt->execute();

$danh_sach = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

function dinhDangNgay($value) {
    return date('Y-m-d\TH:i', strtotime($value));
}


$total_promotions = count($danh_sach);
$active_promotions = 0;
$stopped_promotions = 0;
foreach ($danh_sach as $item_promotion) {
    if (($item_promotion['trang_thai'] ?? '') === 'hoat_dong') {
        $active_promotions++;
    } else {
        $stopped_promotions++;
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Quản lý khuyến mãi - LUMI BEAUTY</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
:root{--lumi:#8e244d;--lumi-dark:#70203f;--lumi-mid:#b83b68;--lumi-soft:#f8e8ef;--page:#fff7fa;--ink:#33252c;--muted:#887982;--line:#f0e3e9;--shadow:0 8px 26px rgba(112,32,63,.07)}
*{box-sizing:border-box}body{margin:0;background:var(--page);font-family:Arial,sans-serif;color:var(--ink);font-size:14px}
.admin-shell{min-height:100vh}.sidebar{width:258px;position:fixed;inset:0 auto 0 0;background:linear-gradient(180deg,#792141 0%,#651a38 100%);padding:25px 17px;color:#fff;z-index:1000;overflow-y:auto;box-shadow:5px 0 22px rgba(71,15,37,.10)}
.brand{padding:5px 10px 25px;text-align:center;border-bottom:1px solid rgba(255,255,255,.16);margin-bottom:22px}.brand-name{font-family:Georgia,serif;font-size:25px;font-weight:700;letter-spacing:2px}.brand-sub{display:block;font-size:10px;letter-spacing:3px;color:#f0cbd9;margin-top:5px}
.nav-caption{font-size:10px;text-transform:uppercase;letter-spacing:1.8px;color:#e7b9ca;padding:10px 12px 8px;font-weight:700}.side-link{display:flex;align-items:center;gap:12px;padding:11px 13px;border-radius:10px;color:#f9edf2;text-decoration:none;font-size:13px;margin:4px 0;transition:.2s}.side-link i{font-size:17px;width:20px;text-align:center}.side-link:hover,.side-link.active{background:rgba(255,255,255,.16);color:#fff}.side-link.active{box-shadow:inset 3px 0 #f2c5d6}.side-bottom{border-top:1px solid rgba(255,255,255,.16);margin-top:22px;padding-top:15px}
.main-area{margin-left:258px;min-height:100vh;padding:30px 34px 40px}.topbar{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:28px}.eyebrow{font-size:11px;color:var(--lumi-mid);font-weight:700;letter-spacing:2px;text-transform:uppercase}.page-title{font-family:Georgia,serif;font-size:30px;color:var(--lumi-dark);font-weight:700;margin:5px 0 4px}.page-subtitle{font-size:13px;color:var(--muted);margin:0}.date-chip{white-space:nowrap;color:#57434c;font-size:13px}
.stat-card,.panel,.table-card{background:#fff;border:1px solid rgba(240,227,233,.8);border-radius:16px;box-shadow:var(--shadow)}.stat-card{padding:20px;height:100%;position:relative;overflow:hidden}.stat-card h6{font-size:12px;color:var(--muted);font-weight:600;margin-bottom:12px}.stat-value{font-size:27px;line-height:1.2;font-weight:700;color:var(--lumi-dark);margin:0}.stat-card:after{content:"";position:absolute;width:90px;height:90px;border-radius:50%;background:rgba(184,59,104,.045);right:-28px;bottom:-35px}
.panel,.table-card{padding:22px;margin-bottom:20px}.section-title{font-size:14px;font-weight:700;color:var(--lumi-dark);margin:0 0 18px}.section-subtitle{font-size:11px;color:var(--muted);margin:-10px 0 18px}
.table{font-size:12px;margin-bottom:0}.table thead th{background:#fbf0f4;color:#7a2949;border:0;font-size:11px;font-weight:700;padding:13px 12px;white-space:nowrap}.table tbody td{padding:13px 12px;border-color:#f4eaf0;color:#55464d;vertical-align:middle}.table tbody tr:last-child td{border-bottom:0}.table-hover tbody tr:hover{background:#fff9fb}
.form-control,.form-select{border:1px solid #ead8e1;border-radius:9px;font-size:13px;padding:10px 12px;color:var(--ink);min-height:40px}.form-control:focus,.form-select:focus{border-color:#c77a98;box-shadow:0 0 0 .2rem rgba(142,36,77,.10)}.form-label{font-size:12px;font-weight:700;color:#6e4355;margin-bottom:7px}
.btn{border-radius:9px;font-size:12px;font-weight:700;padding:9px 13px}.btn-pink{background:var(--lumi);color:#fff;border:1px solid var(--lumi)}.btn-pink:hover{background:var(--lumi-mid);border-color:var(--lumi-mid);color:#fff}.btn-warning{background:#fff1d8;border-color:#f5dfb5;color:#936516}.btn-warning:hover{background:#f8e4bd;color:#80570f}.btn-danger{background:#fdebed;border-color:#f8d4d9;color:#bd3546}.btn-outline-secondary{border-color:#e5d7de;color:#776a72}.badge{font-size:10px;padding:6px 9px;border-radius:30px}.badge-active{background:#e6f5ec;color:#267a4c}.badge-stopped{background:#f0edf0;color:#756a71}.alert{border-radius:12px;font-size:13px}
.mobile-menu{display:none;border:1px solid var(--line);background:#fff;color:var(--lumi);border-radius:10px;padding:8px 11px}.sidebar-backdrop{display:none}
@media(max-width:991.98px){.sidebar{transform:translateX(-100%);transition:transform .25s}.sidebar.show{transform:translateX(0)}.main-area{margin-left:0;padding:24px}.mobile-menu{display:inline-flex}.sidebar-backdrop.show{display:block;position:fixed;inset:0;background:rgba(35,15,25,.38);z-index:999}}
@media(max-width:575.98px){.main-area{padding:18px 14px 28px}.topbar{align-items:flex-start}.page-title{font-size:25px}.stat-card{padding:16px}.stat-value{font-size:23px}.panel,.table-card{padding:16px}.date-chip{display:none}.form-actions .btn{width:100%}}
    </style>
</head>
<body>
<div class="admin-shell">
    <aside class="sidebar" id="adminSidebar">
        <div class="brand"><div class="brand-name">LUMI BEAUTY</div><span class="brand-sub">ADMINISTRATION</span></div>
        <div class="nav-caption">Tổng quan</div>
        <?php if (has_permission('reports', 'view') || has_permission('orders', 'view')): ?>
            <a class="side-link" href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i>Dashboard</a>
        <?php endif; ?>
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
            <a class="side-link active" href="promotions.php"><i class="bi bi-ticket-perforated"></i>Quản lý khuyến mãi</a>
        <?php endif; ?>
        <?php if (has_permission('reports', 'view')): ?>
            <a class="side-link" href="reports.php"><i class="bi bi-bar-chart-line"></i>Báo cáo thống kê</a>
        <?php endif; ?>
        <?php if (isset($_SESSION['vai_tro']) && $_SESSION['vai_tro'] === 'quan_tri'): ?>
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
                    <h1 class="page-title">Quản lý khuyến mãi</h1>
                    <p class="page-subtitle">Quản lý chương trình ưu đãi, mã giảm giá và thời gian áp dụng</p>
                </div>
            </div>
            <div class="date-chip"><i class="bi bi-calendar3 me-2"></i><?= date('d/m/Y') ?></div>
        </header>

        <?php if ($thong_bao !== ''): ?>
            <div class="alert alert-<?= e($loai_thong_bao) ?>"><?= e($thong_bao) ?></div>
        <?php endif; ?>

        <div class="row g-3 mb-4">
            <div class="col-md-4"><div class="stat-card"><h6>Tổng chương trình</h6><p class="stat-value"><?= number_format($total_promotions) ?></p></div></div>
            <div class="col-md-4"><div class="stat-card"><h6>Đang hoạt động</h6><p class="stat-value"><?= number_format($active_promotions) ?></p></div></div>
            <div class="col-md-4"><div class="stat-card"><h6>Ngừng hoạt động</h6><p class="stat-value"><?= number_format($stopped_promotions) ?></p></div></div>
        </div>

        <?php if (has_permission('promotions', 'create') || has_permission('promotions', 'edit')): ?>
        <section class="panel">
            <h2 class="section-title"><?= $khuyen_mai_sua ? 'Cập nhật khuyến mãi' : 'Thêm chương trình khuyến mãi' ?></h2>
            <p class="section-subtitle">Điền thông tin chương trình và thiết lập thời gian áp dụng</p>
            <form method="POST">
                <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_promotions']) ?>">
                <input type="hidden" name="hanh_dong" value="<?= $khuyen_mai_sua ? 'sua' : 'them' ?>">
                <input type="hidden" name="id" value="<?= (int)($khuyen_mai_sua['id'] ?? 0) ?>">

                <div class="row g-3">
                    <div class="col-lg-6">
                        <label class="form-label">Tên chương trình khuyến mãi</label>
                        <input type="text" name="ten_khuyen_mai" class="form-control" maxlength="150" required value="<?= e($khuyen_mai_sua['ten_khuyen_mai'] ?? '') ?>" placeholder="Ví dụ: Ưu đãi mùa hè">
                    </div>
                    <div class="col-lg-6">
                        <label class="form-label">Mã khuyến mãi</label>
                        <input type="text" name="ma_khuyen_mai" class="form-control text-uppercase" maxlength="50" placeholder="Ví dụ: LUMI20" value="<?= e($khuyen_mai_sua['ma_khuyen_mai'] ?? '') ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label">Mô tả chương trình</label>
                        <textarea name="mo_ta" class="form-control" rows="2" placeholder="Nhập nội dung mô tả ưu đãi..."><?= e($khuyen_mai_sua['mo_ta'] ?? '') ?></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Loại giảm giá</label>
                        <select name="loai_giam" class="form-select" required>
                            <option value="phan_tram" <?= ($khuyen_mai_sua['loai_giam'] ?? 'phan_tram') === 'phan_tram' ? 'selected' : '' ?>>Giảm theo phần trăm</option>
                            <option value="tien_mat" <?= ($khuyen_mai_sua['loai_giam'] ?? '') === 'tien_mat' ? 'selected' : '' ?>>Giảm số tiền cố định</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Giá trị giảm</label>
                        <input type="number" name="gia_tri" class="form-control" min="0.01" step="0.01" required value="<?= e($khuyen_mai_sua['gia_tri'] ?? '') ?>" placeholder="Nhập giá trị giảm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Đơn hàng tối thiểu (VNĐ)</label>
                        <input type="number" name="don_hang_toi_thieu" class="form-control" min="0" step="1000" required value="<?= e($khuyen_mai_sua['don_hang_toi_thieu'] ?? '0') ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Giảm tối đa (VNĐ)</label>
                        <input type="number" name="giam_toi_da" class="form-control" min="0" step="1000" value="<?= e($khuyen_mai_sua['giam_toi_da'] ?? '0') ?>" placeholder="0 = không giới hạn">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Tổng số lượt sử dụng</label>
                        <input type="number" name="so_luong_ma" class="form-control" min="0" step="1" value="<?= e($khuyen_mai_sua['so_luong_ma'] ?? '0') ?>" placeholder="0 = không giới hạn">
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="moi_khach_mot_lan" id="moi_khach_mot_lan" value="1" <?= !isset($khuyen_mai_sua['moi_khach_mot_lan']) || (int)$khuyen_mai_sua['moi_khach_mot_lan'] === 1 ? 'checked' : '' ?>>
                            <label class="form-check-label" for="moi_khach_mot_lan">Mỗi khách chỉ được dùng một lần</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Ngày bắt đầu</label>
                        <input type="datetime-local" name="ngay_bat_dau" class="form-control" required value="<?= $khuyen_mai_sua ? e(dinhDangNgay($khuyen_mai_sua['ngay_bat_dau'])) : '' ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Ngày kết thúc</label>
                        <input type="datetime-local" name="ngay_ket_thuc" class="form-control" required value="<?= $khuyen_mai_sua ? e(dinhDangNgay($khuyen_mai_sua['ngay_ket_thuc'])) : '' ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Trạng thái</label>
                        <select name="trang_thai" class="form-select">
                            <option value="hoat_dong" <?= ($khuyen_mai_sua['trang_thai'] ?? 'hoat_dong') === 'hoat_dong' ? 'selected' : '' ?>>Hoạt động</option>
                            <option value="ngung_hoat_dong" <?= ($khuyen_mai_sua['trang_thai'] ?? '') === 'ngung_hoat_dong' ? 'selected' : '' ?>>Ngừng hoạt động</option>
                        </select>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2 mt-4 form-actions">
                    <button type="submit" class="btn btn-pink"><i class="bi bi-check2-circle me-1"></i><?= $khuyen_mai_sua ? 'Lưu thay đổi' : 'Thêm khuyến mãi' ?></button>
                    <?php if ($khuyen_mai_sua): ?>
                        <a href="promotions.php" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1"></i>Hủy sửa</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>
        <?php endif; ?>

        <section class="table-card">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <h2 class="section-title mb-1">Danh sách chương trình khuyến mãi</h2>
                </div>
                <span class="badge badge-active"><?= number_format($total_promotions) ?> chương trình</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle">
                    <thead><tr>
                        <th>ID</th><th>Tên khuyến mãi</th><th>Mã giảm giá</th><th>Loại giảm</th><th>Giá trị</th>
                        <th>Đơn tối thiểu</th><th>Ngày bắt đầu</th><th>Ngày kết thúc</th><th>Trạng thái</th><th>Thao tác</th>
                    </tr></thead>
                    <tbody>
                    <?php if (empty($danh_sach)): ?>
                        <tr><td colspan="10" class="text-center py-4 text-muted">Chưa có chương trình khuyến mãi.</td></tr>
                    <?php else: ?>
                        <?php foreach ($danh_sach as $km): ?>
                            <tr>
                                <td><?= (int)$km['id'] ?></td>
                                <td class="fw-semibold"><?= e($km['ten_khuyen_mai']) ?></td>
                                <td>
                                    <?php if (!empty($km['ma_khuyen_mai'])): ?>
                                        <span class="badge bg-light text-dark border"><?= e($km['ma_khuyen_mai']) ?></span>
                                    <?php else: ?><span class="text-muted">Không có mã</span><?php endif; ?>
                                </td>
                                <td><?= $km['loai_giam'] === 'phan_tram' ? 'Phần trăm' : 'Tiền cố định' ?></td>
                                <td class="fw-semibold text-nowrap"><?= number_format((float)$km['gia_tri'], 0, ',', '.') ?> <?= $km['loai_giam'] === 'phan_tram' ? '%' : 'đ' ?></td>
                                <td class="text-nowrap"><?= number_format((float)$km['don_hang_toi_thieu'], 0, ',', '.') ?> đ</td>
                                <td class="text-nowrap"><?= e($km['ngay_bat_dau']) ?></td>
                                <td class="text-nowrap"><?= e($km['ngay_ket_thuc']) ?></td>
                                <td>
                                    <?php if ($km['trang_thai'] === 'hoat_dong'): ?>
                                        <span class="badge badge-active">Hoạt động</span>
                                    <?php else: ?>
                                        <span class="badge badge-stopped">Ngừng hoạt động</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-nowrap">
                                    <?php if (has_permission('promotions', 'edit')): ?>
                                        <a href="promotions.php?edit=<?= (int)$km['id'] ?>" class="btn btn-warning btn-sm mb-1"><i class="bi bi-pencil-square me-1"></i>Sửa</a>
                                    <?php endif; ?>
                                    <?php if (has_permission('promotions', 'delete') && $km['trang_thai'] === 'hoat_dong'): ?>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Bạn có chắc muốn ngừng chương trình này?')">
                                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_promotions']) ?>">
                                            <input type="hidden" name="hanh_dong" value="ngung">
                                            <input type="hidden" name="id" value="<?= (int)$km['id'] ?>">
                                            <button type="submit" class="btn btn-danger btn-sm mb-1"><i class="bi bi-pause-circle me-1"></i>Ngừng</button>
                                        </form>
                                    <?php endif; ?>
                                    <?php if (!has_permission('promotions', 'edit') && !has_permission('promotions', 'delete')): ?>
                                        <span class="text-muted">Chỉ xem</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function(){
    const sidebar=document.getElementById('adminSidebar');
    const backdrop=document.getElementById('sidebarBackdrop');
    const toggle=document.getElementById('menuToggle');
    if(toggle&&sidebar&&backdrop){
        toggle.addEventListener('click',()=>{sidebar.classList.toggle('show');backdrop.classList.toggle('show');});
        backdrop.addEventListener('click',()=>{sidebar.classList.remove('show');backdrop.classList.remove('show');});
    }
})();
</script>
</body>
</html>
