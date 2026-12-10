<?php
require_once __DIR__ . '/auth.php';
require_roles(['nhan_vien', 'quan_ly', 'quan_tri']);
require_permission('inventory', 'view');
require_once __DIR__ . '/../includes/db.php';
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
$sql = "SELECT p.id, p.ma_phieu, p.loai_phieu, p.ghi_chu, p.ngay_tao,
               nd.ho_ten,
               COUNT(ct.id) AS so_dong,
               COALESCE(SUM(ct.so_luong),0) AS tong_so_luong
        FROM phieu_kho p
        LEFT JOIN nguoi_dung nd ON nd.id = p.nguoi_thuc_hien_id
        LEFT JOIN chi_tiet_phieu_kho ct ON ct.phieu_kho_id = p.id
        GROUP BY p.id, p.ma_phieu, p.loai_phieu, p.ghi_chu, p.ngay_tao, nd.ho_ten
        ORDER BY p.id DESC";
$result = $conn->query($sql);
?>
<!DOCTYPE html><html lang="vi"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Phiếu nhập xuất kho | LUMI BEAUTY</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>body{background:#fff7fa;font-family:Arial,sans-serif;color:#342b30}.wrap{max-width:1250px;margin:40px auto;padding:0 18px}.panel{background:#fff;border:1px solid #eee3e8;border-radius:18px;padding:26px;box-shadow:0 8px 24px #551f350b}.title{font-family:Georgia,serif;color:#76203f;font-weight:bold}.table thead th{background:#f9edf2;color:#76203f;border:0;font-size:12px;white-space:nowrap}.table td{padding:14px;vertical-align:middle}.pill{padding:6px 11px;border-radius:20px;font-size:12px;font-weight:bold}.in{background:#eaf7ef;color:#27834c}.out{background:#f9e8ec;color:#a83252}.btn-lumi{background:#76203f;color:white;border:0}.btn-lumi:hover{background:#963657;color:white}</style></head><body><main class="wrap"><div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4"><div><div class="text-uppercase small fw-bold" style="color:#b84b70;letter-spacing:2px">LUMI BEAUTY · QUẢN LÝ KHO</div><h1 class="title">Phiếu nhập / xuất kho</h1><p class="text-muted mb-0">Danh sách chứng từ giao dịch kho đã lập</p></div><a href="inventory.php" class="btn btn-lumi"><i class="bi bi-arrow-left me-2"></i>Quay lại kho hàng</a></div><section class="panel"><div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th>Mã phiếu</th><th>Loại phiếu</th><th>Ngày lập</th><th>Người lập</th><th>Số dòng SP</th><th>Tổng SL</th><th>Ghi chú</th><th></th></tr></thead><tbody><?php if($result && $result->num_rows): while($p=$result->fetch_assoc()): ?><tr><td class="fw-bold" style="color:#76203f"><?=h($p['ma_phieu'])?></td><td><span class="pill <?=$p['loai_phieu']==='nhap'?'in':'out'?>"><?=$p['loai_phieu']==='nhap'?'PHIẾU NHẬP':'PHIẾU XUẤT'?></span></td><td><?=h(date('d/m/Y H:i',strtotime($p['ngay_tao'])))?></td><td><?=h($p['ho_ten'] ?: 'Không xác định')?></td><td><?= (int)$p['so_dong'] ?></td><td><?= (int)$p['tong_so_luong'] ?></td><td><?=h($p['ghi_chu'])?></td><td><a class="btn btn-sm btn-outline-secondary" href="inventory_slip_detail.php?id=<?=(int)$p['id']?>"><i class="bi bi-eye me-1"></i>Xem phiếu</a></td></tr><?php endwhile; else: ?><tr><td colspan="8" class="text-center text-muted py-5">Chưa có phiếu nhập hoặc xuất kho nào.</td></tr><?php endif; ?></tbody></table></div></section></main></body></html>
