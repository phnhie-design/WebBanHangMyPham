
<?php
require_once __DIR__ . '/auth.php';
require_roles(['nhan_vien', 'quan_ly', 'quan_tri']);
require_permission('inventory', 'view');

require_once __DIR__ . '/../includes/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$loi = '';
$thong_bao = '';

/* =========================
   XỬ LÝ ĐIỀU CHỈNH KHO
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (
        $csrfToken === '' ||
        !isset($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $loi = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';

    } else {

        $action = isset($_POST['action']) && is_string($_POST['action'])
            ? $_POST['action']
            : '';

        if ($action === 'create_slip') {
            require_permission('inventory', 'edit');

            $loai = $_POST['loai_phieu'] ?? '';
            $id = filter_var($_POST['san_pham_id'] ?? null, FILTER_VALIDATE_INT);
            $so_luong = filter_var($_POST['so_luong'] ?? null, FILTER_VALIDATE_INT);
            $ghi_chu_phieu = trim((string)($_POST['ghi_chu'] ?? ''));

            if (!in_array($loai, ['nhap', 'xuat'], true) || $id === false || $id <= 0 || $so_luong === false || $so_luong <= 0) {
                $loi = 'Thông tin phiếu nhập/xuất không hợp lệ.';
            } elseif ($ghi_chu_phieu === '' || mb_strlen($ghi_chu_phieu, 'UTF-8') > 500) {
                $loi = 'Vui lòng nhập lý do nhập/xuất kho, tối đa 500 ký tự.';
            } else {
                $da_bat_dau_giao_dich = false;
                try {
                    $conn->begin_transaction();
                    $da_bat_dau_giao_dich = true;

                    $stmt = $conn->prepare("SELECT id, ten_san_pham, gia, so_luong FROM san_pham WHERE id = ? FOR UPDATE");
                    $stmt->bind_param('i', $id);
                    $stmt->execute();
                    $product = $stmt->get_result()->fetch_assoc();
                    $stmt->close();
                    if (!$product) throw new Exception('Không tìm thấy sản phẩm.');

                    $so_luong_cu = (int)$product['so_luong'];
                    if ($loai === 'xuat' && $so_luong > $so_luong_cu) {
                        throw new Exception('Số lượng xuất vượt quá tồn kho hiện tại (' . $so_luong_cu . ').');
                    }
                    $so_luong_moi = $loai === 'nhap' ? $so_luong_cu + $so_luong : $so_luong_cu - $so_luong;
                    if ($so_luong_moi < 0) throw new Exception('Tồn kho không hợp lệ.');

                    $nguoi_thuc_hien_id = (int)($_SESSION['nguoi_dung_id'] ?? 0);
                    if ($nguoi_thuc_hien_id <= 0) throw new Exception('Không xác định được tài khoản thực hiện.');
                    $ma_phieu = ($loai === 'nhap' ? 'PN' : 'PX') . date('YmdHis') . strtoupper(bin2hex(random_bytes(2)));

                    $stmt = $conn->prepare("INSERT INTO phieu_kho (ma_phieu, loai_phieu, ghi_chu, nguoi_thuc_hien_id) VALUES (?, ?, ?, ?)");
                    $stmt->bind_param('sssi', $ma_phieu, $loai, $ghi_chu_phieu, $nguoi_thuc_hien_id);
                    $stmt->execute();
                    $phieu_id = (int)$conn->insert_id;
                    $stmt->close();

                    $ten = $product['ten_san_pham'];
                    $gia = (float)$product['gia'];
                    $stmt = $conn->prepare("INSERT INTO chi_tiet_phieu_kho (phieu_kho_id, san_pham_id, ten_san_pham, so_luong, so_luong_cu, so_luong_moi, don_gia) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param('iisiiid', $phieu_id, $id, $ten, $so_luong, $so_luong_cu, $so_luong_moi, $gia);
                    $stmt->execute();
                    $stmt->close();

                    $stmt = $conn->prepare("UPDATE san_pham SET so_luong = ? WHERE id = ?");
                    $stmt->bind_param('ii', $so_luong_moi, $id);
                    $stmt->execute();
                    $stmt->close();

                    $ghi_chu_ls = ($loai === 'nhap' ? 'Phiếu nhập ' : 'Phiếu xuất ') . $ma_phieu . ' - ' . $ghi_chu_phieu;
                    $stmt = $conn->prepare("INSERT INTO lich_su_kho (san_pham_id, ten_san_pham, so_luong_cu, so_luong_moi, chenh_lech, ghi_chu, nguoi_thuc_hien_id) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    $chenh_lech = $so_luong_moi - $so_luong_cu;
                    $stmt->bind_param('isiiisi', $id, $ten, $so_luong_cu, $so_luong_moi, $chenh_lech, $ghi_chu_ls, $nguoi_thuc_hien_id);
                    $stmt->execute();
                    $stmt->close();

                    $conn->commit();
                    $da_bat_dau_giao_dich = false;
                    header('Location: inventory.php?msg=slip_created&code=' . urlencode($ma_phieu));
                    exit;
                } catch (Throwable $ex) {
                    if ($da_bat_dau_giao_dich) $conn->rollback();
                    $loi = 'Không thể tạo phiếu kho: ' . $ex->getMessage();
                }
            }

        } elseif ($action === 'adjust_stock') {

            require_permission('inventory', 'edit');

            $id = isset($_POST['id']) && is_scalar($_POST['id'])
                ? filter_var($_POST['id'], FILTER_VALIDATE_INT)
                : false;

            $so_luong_moi = isset($_POST['so_luong_moi'])
                && is_scalar($_POST['so_luong_moi'])
                ? filter_var($_POST['so_luong_moi'], FILTER_VALIDATE_INT)
                : false;

            if (
                $id === false || $id <= 0 ||
                $so_luong_moi === false || $so_luong_moi < 0
            ) {
                $loi = 'Thông tin điều chỉnh kho không hợp lệ.';

            } else {

                $da_bat_dau_giao_dich = false;

                try {
                    // Bắt đầu giao dịch
                    $conn->begin_transaction();
                    $da_bat_dau_giao_dich = true;

                    // Khóa sản phẩm để tránh cập nhật đồng thời
                    $stmt = $conn->prepare(
                        "SELECT id, ten_san_pham, so_luong
                         FROM san_pham
                         WHERE id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param("i", $id);
                    $stmt->execute();

                    $product = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (!$product) {
                        throw new Exception('Không tìm thấy sản phẩm.');
                    }

                    // Kiểm tra ghi chú
$ghi_chu = isset($_POST['ghi_chu']) && is_string($_POST['ghi_chu'])
    ? trim($_POST['ghi_chu'])
    : '';

if ($ghi_chu === '' || mb_strlen($ghi_chu, 'UTF-8') > 500) {
    throw new Exception('Vui lòng nhập lý do điều chỉnh, tối đa 500 ký tự.');
}

// Lấy số lượng cũ
$so_luong_cu = (int)$product['so_luong'];

// Tính chênh lệch
$chenh_lech = $so_luong_moi - $so_luong_cu;

// Cập nhật tồn kho
$stmt = $conn->prepare(
    "UPDATE san_pham
     SET so_luong = ?
     WHERE id = ?"
);

$stmt->bind_param("ii", $so_luong_moi, $id);
$stmt->execute();
$stmt->close();

// Lấy người thực hiện
$nguoi_thuc_hien_id = isset($_SESSION['nguoi_dung_id'])
    ? (int)$_SESSION['nguoi_dung_id']
    : null;

// Lưu lịch sử
$ten_san_pham = $product['ten_san_pham'];

$stmt = $conn->prepare(
    "INSERT INTO lich_su_kho (
        san_pham_id,
        ten_san_pham,
        so_luong_cu,
        so_luong_moi,
        chenh_lech,
        ghi_chu,
        nguoi_thuc_hien_id
    ) VALUES (?, ?, ?, ?, ?, ?, ?)"
);

$stmt->bind_param(
    "isiiisi",
    $id,
    $ten_san_pham,
    $so_luong_cu,
    $so_luong_moi,
    $chenh_lech,
    $ghi_chu,
    $nguoi_thuc_hien_id
);

$stmt->execute();
$stmt->close();

// Hoàn tất cả hai thao tác
$conn->commit();
$da_bat_dau_giao_dich = false;

header("Location: inventory.php?msg=updated");
exit;

                } catch (Throwable $ex) {

                    if ($da_bat_dau_giao_dich) {
                        $conn->rollback();
                    }

                    $loi = 'Không thể điều chỉnh tồn kho: ' . $ex->getMessage();
                }
            }
        }
    }
}

/* =========================
   THÔNG BÁO
========================= */
if (isset($_GET['msg']) && $_GET['msg'] === 'updated') {
    $thong_bao = 'Cập nhật tồn kho thành công.';
} elseif (isset($_GET['msg']) && $_GET['msg'] === 'slip_created') {
    $thong_bao = 'Tạo phiếu nhập/xuất kho thành công. Mã phiếu: ' . h($_GET['code'] ?? '');
}

/* =========================
   TÌM KIẾM VÀ LỌC
========================= */
$keyword = isset($_GET['keyword']) && is_string($_GET['keyword'])
    ? trim($_GET['keyword'])
    : '';

$filter = isset($_GET['filter']) && is_string($_GET['filter'])
    ? $_GET['filter']
    : '';

$sql = "SELECT * FROM san_pham WHERE 1=1";

$params = [];
$types = '';

if ($keyword !== '') {

    $sql .= " AND ten_san_pham LIKE ?";

    $search = '%' . $keyword . '%';

    $params[] = $search;
    $types .= 's';
}

if ($filter === 'low') {
    $sql .= " AND so_luong > 0 AND so_luong <= 10";
}

if ($filter === 'out') {
    $sql .= " AND so_luong = 0";
}

$sql .= " ORDER BY so_luong ASC, id DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$products = [];

while ($row = $result->fetch_assoc()) {
    $products[] = $row;
}

/* =========================
   THỐNG KÊ KHO
========================= */
$stats_result = $conn->query(
    "SELECT
        COUNT(*) AS tong_san_pham,
        COALESCE(SUM(so_luong), 0) AS tong_ton_kho,
        SUM(CASE WHEN so_luong = 0 THEN 1 ELSE 0 END) AS het_hang,
        SUM(CASE WHEN so_luong > 0 AND so_luong <= 10 THEN 1 ELSE 0 END) AS ton_thap
     FROM san_pham"
);

$stats = $stats_result
    ? $stats_result->fetch_assoc()
    : [
        'tong_san_pham' => 0,
        'tong_ton_kho' => 0,
        'het_hang' => 0,
        'ton_thap' => 0
    ];

$vai_tro = $_SESSION['vai_tro'] ?? '';

?>

<!DOCTYPE html>
<html lang="vi">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Quản lý kho hàng | LUMI BEAUTY</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet">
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

/* Inventory page components */
.stat-card { position:relative; min-height:150px; padding:22px 24px; overflow:hidden; }
.stat-card h6 { color:var(--muted); font-size:13px; font-weight:600; margin-bottom:15px; }
.stat-card h3 { color:var(--wine); font-family:Georgia,'Times New Roman',serif; font-size:30px; font-weight:700; margin:0; }
.stat-card::after { content:""; position:absolute; right:-18px; bottom:-34px; width:100px; height:100px; border-radius:50%; background:var(--rose-pale); opacity:.55; }
.inventory-card { padding:25px; margin-bottom:22px; }
.inventory-toolbar { display:flex; align-items:center; justify-content:space-between; gap:14px; flex-wrap:wrap; margin-bottom:16px; }
.badge-stock { display:inline-flex; align-items:center; padding:7px 12px; border-radius:20px; font-size:11px; font-weight:700; white-space:nowrap; }
.stock-normal { background:#eaf7ef; color:#27834c; }
.stock-low { background:#fff4df; color:#9a6a12; }
.stock-out { background:#f9e8ec; color:#a83252; }
.btn-adjust-stock { border:1px solid #ead7df; background:#fff; color:var(--wine); border-radius:8px; padding:7px 12px; font-size:12px; font-weight:600; }
.btn-adjust-stock:hover { background:var(--rose-pale); color:var(--wine); }
.modal-content { border:0; border-radius:18px; overflow:hidden; box-shadow:0 18px 55px rgba(50,20,35,.18); }
.modal-header { padding:20px 24px; border-bottom:1px solid var(--line); background:#fffafd; }
.modal-title { color:var(--wine); font-family:Georgia,'Times New Roman',serif; font-weight:700; }
.modal-body { padding:24px; }
.modal-footer { padding:16px 24px; border-top:1px solid var(--line); }
.alert-info { border:1px solid #eadde3; background:#fff7fa; color:#745a66; border-radius:10px; }

</style>

</head>

<body>

<div class="container-fluid">
<div class="row">

<!-- SIDEBAR THEO GIAO DIỆN MẪU LUMI BEAUTY -->
<aside class="sidebar">
    <div class="sidebar-brand">
        <div class="brand-name">LUMI<br>BEAUTY</div>
        <div class="brand-sub">ADMINISTRATION</div>
    </div>
    <div class="sidebar-section">TỔNG QUAN</div>
    <?php if (has_permission('reports', 'view') || has_permission('orders', 'view')): ?>
    <a href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>
    <?php endif; ?>
    <div class="sidebar-section">QUẢN LÝ HỆ THỐNG</div>
    <?php if (has_permission('accounts', 'view')): ?><a href="staff.php"><i class="bi bi-person-gear"></i><span>Quản lý nhân sự</span></a><?php endif; ?>
    <?php if (has_permission('customers', 'view')): ?><a href="customers.php"><i class="bi bi-people"></i><span>Quản lý khách hàng</span></a><?php endif; ?>
    <?php if (has_permission('products', 'view')): ?><a href="products.php"><i class="bi bi-bag-heart"></i><span>Quản lý sản phẩm</span></a><?php endif; ?>
    <?php if (has_permission('categories', 'view')): ?><a href="categories.php"><i class="bi bi-tags"></i><span>Quản lý danh mục</span></a><?php endif; ?>
    <?php if (has_permission('orders', 'view')): ?><a href="orders.php"><i class="bi bi-receipt"></i><span>Quản lý đơn hàng</span></a><?php endif; ?>
    <?php if (has_permission('inventory', 'view')): ?><a href="inventory.php" class="active"><i class="bi bi-box-seam"></i><span>Quản lý kho hàng</span></a><?php endif; ?>
    <?php if (has_permission('promotions', 'view')): ?><a href="promotions.php"><i class="bi bi-ticket-perforated"></i><span>Quản lý khuyến mãi</span></a><?php endif; ?>
    <?php if (has_permission('reports', 'view')): ?><a href="reports.php"><i class="bi bi-bar-chart-line"></i><span>Báo cáo thống kê</span></a><?php endif; ?>
    <?php if (has_permission('accounts', 'view')): ?><a href="accounts.php"><i class="bi bi-person-vcard"></i><span>Quản lý tài khoản</span></a><?php endif; ?>
    <a href="logout.php"><i class="bi bi-box-arrow-right"></i><span>Đăng xuất</span></a>
</aside>

<!-- MAIN -->
<main class="main-content">
<div class="page-top">
    <div>
        <div class="page-eyebrow">LUMI BEAUTY · ADMIN PANEL</div>
        <h1 class="page-title">Quản lý kho hàng</h1>
        <p class="page-desc">Theo dõi số lượng tồn kho, tình trạng sản phẩm và lịch sử điều chỉnh của LUMI BEAUTY</p>
    </div>
    <div class="date-chip"><i class="bi bi-calendar3 me-2"></i><?= date('d/m/Y') ?></div>
</div>

<?php if ($thong_bao !== ''): ?>
    <div class="alert alert-success">
        <?= h($thong_bao) ?>
    </div>
<?php endif; ?>

<?php if ($loi !== ''): ?>
    <div class="alert alert-danger">
        <?= h($loi) ?>
    </div>
<?php endif; ?>

<!-- THỐNG KÊ -->
<div class="row g-3 mb-4">

    <div class="col-md-3">
        <div class="stat-card">
            <h6>Tổng sản phẩm</h6>
            <h3><?= (int)$stats['tong_san_pham'] ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="stat-card">
            <h6>Tổng tồn kho</h6>
            <h3><?= (int)$stats['tong_ton_kho'] ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="stat-card">
            <h6>Sản phẩm tồn thấp</h6>
            <h3><?= (int)$stats['ton_thap'] ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="stat-card">
            <h6>Sản phẩm hết hàng</h6>
            <h3><?= (int)$stats['het_hang'] ?></h3>
        </div>
    </div>

</div>

<!-- DANH SÁCH -->
<section class="table-card inventory-card">

    <div class="inventory-toolbar">
        <div><h2 class="section-title">Danh sách tồn kho</h2><div class="section-subtitle">Theo dõi số lượng và tình trạng từng sản phẩm</div></div>
        <a href="inventory_slips.php" class="btn btn-lightline"><i class="bi bi-receipt-cutoff me-2"></i>Quản lý phiếu nhập / xuất</a>
    </div>

    <!-- TÌM KIẾM -->
    <form method="GET"
          class="row g-2 mb-3">

        <div class="col-md-5">

            <input type="text"
                   name="keyword"
                   class="form-control"
                   placeholder="Tìm tên sản phẩm..."
                   value="<?= h($keyword) ?>">

        </div>

        <div class="col-md-4">

            <select name="filter"
                    class="form-select">

                <option value="">-- Tất cả sản phẩm --</option>

                <option value="low"
                    <?= $filter === 'low' ? 'selected' : '' ?>>
                    Tồn kho thấp
                </option>

                <option value="out"
                    <?= $filter === 'out' ? 'selected' : '' ?>>
                    Hết hàng
                </option>

            </select>

        </div>

        <div class="col-md-3">

            <button type="submit"
                    class="btn btn-pink w-100">
                <i class="bi bi-search me-2"></i>Tìm kiếm
            </button>

        </div>

    </form>

    <!-- TABLE -->
    <div class="table-responsive">

        <table class="table table-hover align-middle">

            <thead>

            <tr>
                <th>ID</th>
                <th>Sản phẩm</th>
                <th>Giá</th>
                <th>Tồn kho</th>
                <th>Trạng thái kho</th>
                <th>Thao tác kho</th>
            </tr>

            </thead>

            <tbody>

            <?php if (count($products) > 0): ?>

                <?php foreach ($products as $product): ?>

                    <?php
                    $stock = (int)$product['so_luong'];

                    if ($stock === 0) {
                        $stock_class = 'stock-out';
                        $stock_text = 'Hết hàng';
                    } elseif ($stock <= 10) {
                        $stock_class = 'stock-low';
                        $stock_text = 'Tồn thấp';
                    } else {
                        $stock_class = 'stock-normal';
                        $stock_text = 'Ổn định';
                    }
                    ?>

                    <tr>

                        <td>
                            <?= (int)$product['id'] ?>
                        </td>

                        <td>
                            <strong>
                                <?= h($product['ten_san_pham']) ?>
                            </strong>
                        </td>

                        <td>
                            <?= number_format(
                                (float)$product['gia'],
                                0,
                                ',',
                                '.'
                            ) ?> VNĐ
                        </td>

                        <td>

                            <strong>
                                <?= $stock ?>
                            </strong>

                        </td>

                        <td>

                            <span class="badge-stock <?= h($stock_class) ?>">

                                <?= h($stock_text) ?>

                            </span>

                        </td>

                        <td>

                            <?php if (has_permission('inventory', 'edit')): ?>
                                <div class="d-flex flex-wrap gap-1">
                                    <button type="button" class="btn btn-adjust-stock btn-slip" data-type="nhap" data-id="<?= (int)$product['id'] ?>" data-name="<?= h($product['ten_san_pham']) ?>" data-stock="<?= $stock ?>"><i class="bi bi-box-arrow-in-down me-1"></i>Nhập</button>
                                    <button type="button" class="btn btn-adjust-stock btn-slip" data-type="xuat" data-id="<?= (int)$product['id'] ?>" data-name="<?= h($product['ten_san_pham']) ?>" data-stock="<?= $stock ?>"><i class="bi bi-box-arrow-up me-1"></i>Xuất</button>
                                    <button type="button" class="btn btn-adjust-stock" data-id="<?= (int)$product['id'] ?>" data-name="<?= h($product['ten_san_pham']) ?>" data-stock="<?= $stock ?>"><i class="bi bi-sliders me-1"></i>Kiểm kê</button>
                                </div>
                            <?php else: ?><span class="text-muted small">Chỉ xem</span><?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="6"
                        class="text-center">
                        Không tìm thấy sản phẩm.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>
</main>
</div>
</div>

<?php if (has_permission('inventory', 'edit')): ?>
<!-- MODAL LẬP PHIẾU NHẬP / XUẤT -->
<div class="modal fade" id="slipModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header"><h5 class="modal-title" id="slipModalTitle">Lập phiếu kho</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <form method="POST">
        <div class="modal-body">
          <input type="hidden" name="csrf_token" value="<?= h($_SESSION['csrf_token']) ?>">
          <input type="hidden" name="action" value="create_slip">
          <input type="hidden" name="loai_phieu" id="slip_type">
          <input type="hidden" name="san_pham_id" id="slip_product_id">
          <div class="mb-3"><label class="form-label">Sản phẩm</label><input id="slip_product_name" class="form-control" readonly></div>
          <div class="mb-3"><label class="form-label">Tồn kho hiện tại</label><input id="slip_current_stock" class="form-control" readonly></div>
          <div class="mb-3"><label class="form-label">Số lượng <span class="text-danger">*</span></label><input type="number" name="so_luong" id="slip_quantity" class="form-control" min="1" required></div>
          <div class="mb-3"><label class="form-label">Lý do / ghi chú <span class="text-danger">*</span></label><textarea name="ghi_chu" class="form-control" rows="3" maxlength="500" required placeholder="Ví dụ: Nhập hàng từ nhà cung cấp, xuất hàng hư hỏng..."></textarea></div>
          <div class="alert alert-info mb-0"><small>Hệ thống tự tạo mã phiếu, lưu người lập, thời gian và số lượng tồn trước/sau khi giao dịch.</small></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Hủy</button><button type="submit" class="btn btn-pink" id="slipSubmit">Tạo phiếu</button></div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<?php if (has_permission('inventory', 'edit')): ?>
<!-- MODAL ĐIỀU CHỈNH -->
<div class="modal fade"
     id="stockModal"
     tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <div class="modal-header">

                <h5 class="modal-title">
                    Điều chỉnh tồn kho
                </h5>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                </button>

            </div>

            <form method="POST">

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= h($_SESSION['csrf_token']) ?>">

                    <input type="hidden"
                           name="action"
                           value="adjust_stock">

                    <input type="hidden"
                           name="id"
                           id="stock_product_id">

                    <div class="mb-3">

                        <label class="form-label">
                            Sản phẩm
                        </label>

                        <input type="text"
                               id="stock_product_name"
                               class="form-control"
                               readonly>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Số lượng hiện tại
                        </label>

                        <input type="number"
                               id="stock_current"
                               class="form-control"
                               readonly>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Số lượng tồn kho mới
                        </label>

                        <input type="number"
                               name="so_luong_moi"
                               id="stock_new"
                               class="form-control"
                               min="0"
                               required>

                    </div>

                    <div class="mb-3">
    <label class="form-label">
        Lý do điều chỉnh kho
    </label>

    <textarea
        name="ghi_chu"
        class="form-control"
        rows="3"
        maxlength="500"
        required
        placeholder="Ví dụ: Kiểm kê kho, hàng hư hỏng, nhập bổ sung..."
    ></textarea>
</div>

<div class="alert alert-info">
    <small>
        Nhập số lượng tồn kho thực tế sau khi kiểm kê.
        Đây là số lượng mới, không phải số lượng nhập thêm.
        Vui lòng ghi rõ lý do điều chỉnh.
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
                        Lưu điều chỉnh
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.querySelectorAll('.btn-adjust-stock').forEach(function(button) {

    button.addEventListener('click', function() {

        const id = this.dataset.id;
        const name = this.dataset.name;
        const stock = this.dataset.stock;

        document.getElementById('stock_product_id').value = id;
        document.getElementById('stock_product_name').value = name;
        document.getElementById('stock_current').value = stock;
        document.getElementById('stock_new').value = stock;

        const modalElement = document.getElementById('stockModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalElement);

        modal.show();
    });

});

document.querySelectorAll('.btn-slip').forEach(function(button) {
    button.addEventListener('click', function() {
        const type = this.dataset.type;
        document.getElementById('slip_type').value = type;
        document.getElementById('slip_product_id').value = this.dataset.id;
        document.getElementById('slip_product_name').value = this.dataset.name;
        document.getElementById('slip_current_stock').value = this.dataset.stock;
        document.getElementById('slip_quantity').value = 1;
        document.getElementById('slip_quantity').max = type === 'xuat' ? this.dataset.stock : '';
        document.getElementById('slipModalTitle').textContent = type === 'nhap' ? 'Lập phiếu nhập kho' : 'Lập phiếu xuất kho';
        document.getElementById('slipSubmit').textContent = type === 'nhap' ? 'Xác nhận nhập kho' : 'Xác nhận xuất kho';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('slipModal')).show();
    });
});
</script>

</body>
</html>
