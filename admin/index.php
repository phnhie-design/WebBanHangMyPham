<?php
require_once __DIR__ . '/auth.php';
require_permission('dashboard', 'view');
require_once __DIR__ . '/../includes/db.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function admin_index_e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function admin_index_money($value) {
    return number_format((float)$value, 0, ',', '.') . ' đ';
}
function admin_index_scalar(mysqli $conn, string $sql): int {
    $result = $conn->query($sql);
    if (!$result) return 0;
    $row = $result->fetch_row();
    return (int)($row[0] ?? 0);
}
function admin_index_amount(mysqli $conn, string $sql): float {
    $result = $conn->query($sql);
    if (!$result) return 0;
    $row = $result->fetch_row();
    return (float)($row[0] ?? 0);
}

// Thong ke tong quan - dung dung ten cot trong database web_mypham.
$totalProducts = admin_index_scalar($conn, "SELECT COUNT(*) FROM san_pham");
$totalCustomers = admin_index_scalar($conn, "SELECT COUNT(*) FROM nguoi_dung WHERE vai_tro='khach_hang'");
$totalOrders = admin_index_scalar($conn, "SELECT COUNT(*) FROM don_hang");
$pendingOrders = admin_index_scalar($conn, "SELECT COUNT(*) FROM don_hang WHERE trang_thai='cho_xac_nhan'");
$lowStock = admin_index_scalar($conn, "SELECT COUNT(*) FROM san_pham WHERE COALESCE(so_luong,0) <= 5");
$revenue = admin_index_amount($conn, "SELECT COALESCE(SUM(tong_tien),0) FROM don_hang WHERE trang_thai NOT IN ('da_huy','huy','đã hủy')");

// Don hang gan day
$recentOrders = [];
$sqlRecent = "SELECT dh.id, dh.ho_ten_nguoi_nhan, dh.tong_tien, dh.trang_thai, dh.ngay_dat,
                     nd.ho_ten AS ten_tai_khoan
              FROM don_hang dh
              LEFT JOIN nguoi_dung nd ON nd.id = dh.nguoi_dung_id
              ORDER BY dh.ngay_dat DESC, dh.id DESC
              LIMIT 8";
$resultRecent = $conn->query($sqlRecent);
if ($resultRecent) {
    while ($row = $resultRecent->fetch_assoc()) $recentOrders[] = $row;
}

// San pham can chu y
$lowStockProducts = [];
$resultLow = $conn->query("SELECT id, ma_san_pham, ten_san_pham, so_luong
                           FROM san_pham
                           WHERE COALESCE(so_luong,0) <= 5
                           ORDER BY so_luong ASC, ten_san_pham ASC
                           LIMIT 6");
if ($resultLow) {
    while ($row = $resultLow->fetch_assoc()) $lowStockProducts[] = $row;
}

$statusLabels = [
    'cho_xac_nhan' => 'Chờ xác nhận',
    'da_xac_nhan' => 'Đã xác nhận',
    'dang_xu_ly' => 'Đang xử lý',
    'dang_giao' => 'Đang giao',
    'da_giao' => 'Đã giao',
    'hoan_thanh' => 'Hoàn thành',
    'da_huy' => 'Đã hủy',
    'huy' => 'Đã hủy'
];
function admin_index_status_class($status) {
    $map = [
        'cho_xac_nhan'=>'warning', 'da_xac_nhan'=>'info', 'dang_xu_ly'=>'primary',
        'dang_giao'=>'primary', 'da_giao'=>'success', 'hoan_thanh'=>'success',
        'da_huy'=>'danger', 'huy'=>'danger'
    ];
    return $map[$status] ?? 'secondary';
}

$adminName = $_SESSION['ho_ten'] ?? 'Quản trị viên';
$role = $_SESSION['vai_tro'] ?? '';
$roleNames = ['nhan_vien'=>'Nhân viên', 'quan_ly'=>'Quản lý', 'quan_tri'=>'Quản trị viên'];
$roleName = $roleNames[$role] ?? 'Tài khoản';
?>
<!doctype html>
<html lang="vi">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Tổng quan quản trị | LUMI BEAUTY</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root{--pink:#b85d82;--pink-dark:#713e55;--pink-soft:#f8eaf0;--ink:#392b33;--muted:#887982}
*{box-sizing:border-box}body{margin:0;background:#fbf7f9;color:var(--ink);font-family:Arial,sans-serif}
.admin-layout{display:flex;min-height:100vh}.sidebar{width:250px;flex-shrink:0;background:#38232e;color:#fff;padding:24px 16px}
.brand{font-size:22px;font-weight:800;letter-spacing:2px;padding:8px 12px 28px}.side-link{display:flex;align-items:center;gap:11px;color:#f6eaf0;text-decoration:none;padding:11px 13px;border-radius:10px;margin:4px 0}
.side-link:hover,.side-link.active{background:#704357;color:#fff}.side-link i{font-size:18px;width:22px;text-align:center}
.main{flex:1;min-width:0}.topbar{background:#fff;border-bottom:1px solid #f0e5ea;padding:16px 28px;display:flex;justify-content:space-between;align-items:center;gap:12px}
.content{padding:28px;max-width:1600px;margin:auto}.page-title{font-weight:800;margin:0}.muted{color:var(--muted)}
.stat-card,.panel{background:#fff;border:1px solid #f0e5ea;border-radius:16px;padding:20px;box-shadow:0 6px 22px rgba(87,48,66,.05);height:100%}
.stat-top{display:flex;align-items:center;justify-content:space-between;color:var(--muted);font-size:14px}.stat-icon{width:44px;height:44px;border-radius:13px;background:var(--pink-soft);color:var(--pink);display:grid;place-items:center;font-size:20px}
.stat-value{font-size:28px;font-weight:800;margin-top:13px}.stat-note{font-size:12px;color:var(--muted);margin-top:3px}
.panel-title{font-weight:750;margin:0 0 16px}.table thead th{background:#fbf1f5;color:#654555;white-space:nowrap;border-bottom:0}.table td{vertical-align:middle}
.btn-pink{background:var(--pink);color:white;border:0;border-radius:10px}.btn-pink:hover{background:#9e496d;color:white}
@media(max-width:800px){.sidebar{width:68px;padding:18px 8px}.brand{font-size:0;padding:8px}.brand:after{content:"LB";font-size:18px}.side-link{justify-content:center;font-size:0}.side-link i{font-size:18px}.content{padding:16px}.topbar{padding:14px 16px}}
@media print{.sidebar,.topbar,.no-print{display:none!important}.content{padding:0}}
</style>
</head>
<body>
<div class="admin-layout">
<aside class="sidebar">
 <div class="brand">LUMI BEAUTY</div>
 <a class="side-link active" href="index.php"><i class="bi bi-grid"></i><span>Tổng quan</span></a>
 <a class="side-link" href="customers.php"><i class="bi bi-people"></i><span>Khách hàng</span></a>
 <a class="side-link" href="products.php"><i class="bi bi-box-seam"></i><span>Sản phẩm</span></a>
 <a class="side-link" href="categories.php"><i class="bi bi-tags"></i><span>Danh mục</span></a>
 <a class="side-link" href="orders.php"><i class="bi bi-receipt"></i><span>Đơn hàng</span></a>
 <a class="side-link" href="inventory.php"><i class="bi bi-archive"></i><span>Quản lý kho</span></a>
 <a class="side-link" href="inventory_slips.php"><i class="bi bi-journal-text"></i><span>Phiếu nhập xuất</span></a>
 <a class="side-link" href="promotions.php"><i class="bi bi-ticket-perforated"></i><span>Khuyến mãi</span></a>
 <a class="side-link" href="accounts.php"><i class="bi bi-person-gear"></i><span>Tài khoản</span></a>
 <a class="side-link" href="reports.php"><i class="bi bi-bar-chart"></i><span>Báo cáo</span></a>
 <a class="side-link" href="logout.php"><i class="bi bi-box-arrow-right"></i><span>Đăng xuất</span></a>
</aside>
<main class="main">
 <header class="topbar"><strong>Trang tổng quan</strong><div><strong><?=admin_index_e($adminName)?></strong> <span class="muted">(<?=admin_index_e($roleName)?>)</span></div></header>
 <div class="content">
  <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
   <div><h2 class="page-title">Xin chào, <?=admin_index_e($adminName)?>!</h2><div class="muted mt-1">Đây là tình hình hoạt động hiện tại của LUMI BEAUTY.</div></div>
   <div class="no-print"><a href="orders.php" class="btn btn-pink px-3"><i class="bi bi-receipt me-1"></i> Quản lý đơn hàng</a></div>
  </div>

  <div class="row g-3 mb-4">
   <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-top"><span>Tổng sản phẩm</span><span class="stat-icon"><i class="bi bi-box-seam"></i></span></div><div class="stat-value"><?=number_format($totalProducts)?></div><div class="stat-note">Sản phẩm trong hệ thống</div></div></div>
   <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-top"><span>Khách hàng</span><span class="stat-icon"><i class="bi bi-people"></i></span></div><div class="stat-value"><?=number_format($totalCustomers)?></div><div class="stat-note">Tài khoản khách hàng</div></div></div>
   <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-top"><span>Tổng đơn hàng</span><span class="stat-icon"><i class="bi bi-receipt"></i></span></div><div class="stat-value"><?=number_format($totalOrders)?></div><div class="stat-note"><?=$pendingOrders?> đơn đang chờ xác nhận</div></div></div>
   <div class="col-12 col-sm-6 col-xl-3"><div class="stat-card"><div class="stat-top"><span>Doanh thu đơn không hủy</span><span class="stat-icon"><i class="bi bi-cash-coin"></i></span></div><div class="stat-value" style="font-size:23px"><?=admin_index_money($revenue)?></div><div class="stat-note">Tổng tong_tien, loại trừ đơn đã hủy</div></div></div>
  </div>

  <div class="row g-3">
   <div class="col-xl-8"><section class="panel">
    <div class="d-flex justify-content-between align-items-center mb-3"><h5 class="panel-title mb-0">Đơn hàng gần đây</h5><a href="orders.php" class="small text-decoration-none" style="color:var(--pink)">Xem tất cả <i class="bi bi-arrow-right"></i></a></div>
    <div class="table-responsive"><table class="table table-hover align-middle mb-0">
     <thead><tr><th>Mã đơn</th><th>Người nhận</th><th>Ngày đặt</th><th>Tổng tiền</th><th>Trạng thái</th></tr></thead><tbody>
     <?php if(!$recentOrders): ?><tr><td colspan="5" class="text-center muted py-4">Chưa có đơn hàng.</td></tr><?php endif; ?>
     <?php foreach($recentOrders as $order): $st=(string)$order['trang_thai']; ?>
      <tr><td class="fw-bold">#<?=str_pad((string)$order['id'],5,'0',STR_PAD_LEFT)?></td><td><?=admin_index_e($order['ho_ten_nguoi_nhan'] ?: $order['ten_tai_khoan'])?></td><td><?= $order['ngay_dat'] ? date('d/m/Y H:i',strtotime($order['ngay_dat'])) : '—' ?></td><td class="fw-semibold"><?=admin_index_money($order['tong_tien'])?></td><td><span class="badge text-bg-<?=admin_index_status_class($st)?>"><?=admin_index_e($statusLabels[$st] ?? $st)?></span></td></tr>
     <?php endforeach; ?>
     </tbody></table></div>
   </section></div>
   <div class="col-xl-4"><section class="panel">
    <div class="d-flex justify-content-between align-items-center mb-3"><h5 class="panel-title mb-0">Cảnh báo tồn kho</h5><a href="inventory.php" class="small text-decoration-none" style="color:var(--pink)">Mở kho</a></div>
    <div class="d-flex align-items-center justify-content-between p-3 rounded-3 mb-3" style="background:#fff5e9"><div><div class="muted small">Sản phẩm tồn từ 0 đến 5</div><div class="fs-3 fw-bold text-warning"><?=$lowStock?></div></div><i class="bi bi-exclamation-triangle fs-2 text-warning"></i></div>
    <?php if(!$lowStockProducts): ?><div class="muted text-center py-3">Không có sản phẩm sắp hết hàng.</div><?php else: ?>
     <?php foreach($lowStockProducts as $p): ?><div class="d-flex justify-content-between gap-2 py-2 border-bottom"><div class="text-truncate"><div class="fw-semibold text-truncate"><?=admin_index_e($p['ten_san_pham'])?></div><small class="muted"><?=admin_index_e($p['ma_san_pham'] ?: ('SP'.$p['id']))?></small></div><span class="badge <?=$p['so_luong']<=0?'text-bg-danger':'text-bg-warning'?> align-self-center"><?=number_format((int)$p['so_luong'])?> còn</span></div><?php endforeach; ?>
    <?php endif; ?>
   </section></div>
  </div>
 </div>
</main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
