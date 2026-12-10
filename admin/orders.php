
<?php
require_once __DIR__ . '/auth.php';

// Chỉ tài khoản có quyền xem đơn hàng mới được truy cập trang này.
require_permission('orders', 'view');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['csrf_admin_orders'])) {
    $_SESSION['csrf_admin_orders'] = bin2hex(random_bytes(32));
}


// Bảo đảm các cột theo dõi thanh toán tồn tại trước khi sử dụng.
$paymentColumns = [
    'payment_status' => "ALTER TABLE don_hang ADD COLUMN payment_status VARCHAR(30) NOT NULL DEFAULT 'cho_thanh_toan'",
    'payment_confirmed_at' => "ALTER TABLE don_hang ADD COLUMN payment_confirmed_at DATETIME NULL DEFAULT NULL"
];
foreach ($paymentColumns as $columnName => $alterSql) {
    $columnCheck = $conn->query("SHOW COLUMNS FROM don_hang LIKE '" . $conn->real_escape_string($columnName) . "'");
    if ($columnCheck && $columnCheck->num_rows === 0) {
        if (!$conn->query($alterSql)) {
            throw new RuntimeException('Không thể khởi tạo cấu trúc thanh toán: ' . $conn->error);
        }
    }
}

$thong_bao = '';
$loai_thong_bao = 'success';

$trang_thai_hop_le = [
    'cho_xac_nhan',
    'da_xac_nhan',
    'dang_giao',
    'hoan_thanh',
    'da_huy'
];

$ten_trang_thai = [
    'cho_xac_nhan' => 'Chờ xác nhận',
    'da_xac_nhan' => 'Đã xác nhận',
    'dang_giao' => 'Đang giao',
    'hoan_thanh' => 'Hoàn thành',
    'da_huy' => 'Đã hủy'
];


// XÁC NHẬN ĐÃ NHẬN TIỀN CHUYỂN KHOẢN (kiểm tra giao dịch thực tế trên tài khoản ngân hàng trước).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'confirm_payment') {
    require_permission('orders', 'update_status');
    $idThanhToan = (int)($_POST['don_hang_id'] ?? 0);
    $tokenThanhToan = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    try {
        if ($idThanhToan <= 0 || $tokenThanhToan === '' || !hash_equals($_SESSION['csrf_admin_orders'], $tokenThanhToan)) {
            throw new Exception('Yêu cầu xác nhận thanh toán không hợp lệ.');
        }
        $conn->begin_transaction();
        $stmt = $conn->prepare("SELECT id, nguoi_dung_id, phuong_thuc_thanh_toan, payment_status, trang_thai FROM don_hang WHERE id = ? FOR UPDATE");
        $stmt->bind_param('i', $idThanhToan);
        $stmt->execute();
        $donThanhToan = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if (!$donThanhToan) throw new Exception('Không tìm thấy đơn hàng.');
        if ($donThanhToan['phuong_thuc_thanh_toan'] !== 'Chuyển khoản ngân hàng') throw new Exception('Đơn hàng này không sử dụng chuyển khoản ngân hàng.');
        if ($donThanhToan['trang_thai'] === 'da_huy') throw new Exception('Đơn hàng đã hủy, không thể xác nhận thanh toán.');
        if (($donThanhToan['payment_status'] ?? 'cho_thanh_toan') !== 'da_thanh_toan') {
            $stmt = $conn->prepare("UPDATE don_hang SET payment_status = 'da_thanh_toan', payment_confirmed_at = NOW() WHERE id = ?");
            $stmt->bind_param('i', $idThanhToan);
            $stmt->execute();
            $stmt->close();
            $uid = (int)$donThanhToan['nguoi_dung_id'];
            $title = 'Thanh toán thành công';
            $body = 'LUMI BEAUTY đã xác nhận nhận được tiền chuyển khoản cho đơn hàng #' . $idThanhToan . '. Cảm ơn bạn đã mua sắm!';
            $link = 'my_orders.php';
            $stmt = $conn->prepare("INSERT INTO thong_bao (nguoi_dung_id, tieu_de, noi_dung, loai, lien_ket) VALUES (?, ?, ?, 'thanh_toan', ?)");
            $stmt->bind_param('isss', $uid, $title, $body, $link);
            $stmt->execute();
            $stmt->close();
        }
        $conn->commit();
        $thong_bao = 'Đã xác nhận đã nhận tiền cho đơn #' . $idThanhToan . ' và gửi thông báo cho khách hàng.';
        $loai_thong_bao = 'success';
    } catch (Throwable $ex) {
        try { $conn->rollback(); } catch (Throwable $ignored) {}
        $thong_bao = $ex->getMessage();
        $loai_thong_bao = 'danger';
    }

} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = isset($_POST['don_hang_id']) && is_scalar($_POST['don_hang_id'])
        ? (int)$_POST['don_hang_id']
        : 0;

    $trang_thai_moi = isset($_POST['trang_thai']) && is_string($_POST['trang_thai'])
        ? $_POST['trang_thai']
        : '';

    $csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (
        $csrfToken === '' ||
        !isset($_SESSION['csrf_admin_orders']) ||
        !hash_equals($_SESSION['csrf_admin_orders'], $csrfToken)
    ) {
        $thong_bao = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
        $loai_thong_bao = 'danger';

    } elseif (
        $id <= 0 ||
        !in_array($trang_thai_moi, $trang_thai_hop_le, true)
    ) {
        $thong_bao = 'Thông tin cập nhật không hợp lệ.';
        $loai_thong_bao = 'danger';

    } else {

        // Nhân viên được cập nhật tiến độ nhưng không được hủy đơn.
        // Quản lý và quản trị viên có thêm quyền hủy đơn.
        if ($trang_thai_moi === 'da_huy') {
            require_permission('orders', 'cancel');
        } else {
            require_permission('orders', 'update_status');
        }

        $da_bat_dau_giao_dich = false;

        try {
            $conn->begin_transaction();
            $da_bat_dau_giao_dich = true;

            // 1. Khóa đơn hàng để tránh hai nhân viên xử lý cùng lúc
            $stmt = $conn->prepare(
                "SELECT id, trang_thai, kho_da_xu_ly
                 FROM don_hang
                 WHERE id = ?
                 FOR UPDATE"
            );

            $stmt->bind_param("i", $id);
            $stmt->execute();

            $dh = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$dh) {
                throw new Exception('Không tìm thấy đơn hàng.');
            }

            $trang_thai_cu = $dh['trang_thai'];
            $kho_da_xu_ly = (int)$dh['kho_da_xu_ly'];

            // Đơn chuyển khoản phải được xác nhận đã nhận tiền trước khi xử lý đơn/trừ kho.
            $stmt = $conn->prepare("SELECT phuong_thuc_thanh_toan, payment_status FROM don_hang WHERE id = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $thanhToan = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if ($trang_thai_moi !== 'da_huy' && ($thanhToan['phuong_thuc_thanh_toan'] ?? '') === 'Chuyển khoản ngân hàng' && ($thanhToan['payment_status'] ?? 'cho_thanh_toan') !== 'da_thanh_toan') {
                throw new Exception('Đơn chuyển khoản chưa được xác nhận đã nhận tiền. Vui lòng xác nhận thanh toán trước.');
            }
            if ($trang_thai_moi === 'da_huy' && ($thanhToan['phuong_thuc_thanh_toan'] ?? '') === 'Chuyển khoản ngân hàng' && ($thanhToan['payment_status'] ?? 'cho_thanh_toan') === 'da_thanh_toan') {
                throw new Exception('Đơn hàng đã thanh toán. Cần xử lý hoàn tiền riêng trước khi hủy đơn.');
            }

            // 2. Không cho phép cập nhật đơn đã kết thúc
            if (
                $trang_thai_cu === 'hoan_thanh' ||
                $trang_thai_cu === 'da_huy'
            ) {
                throw new Exception(
                    'Đơn hàng đã kết thúc, không thể cập nhật.'
                );
            }

            // 3. Kiểm tra luồng chuyển trạng thái
            $luong_hop_le = [
                'cho_xac_nhan' => [
                    'da_xac_nhan',
                    'da_huy'
                ],
                'da_xac_nhan' => [
                    'dang_giao',
                    'da_huy'
                ],
                'dang_giao' => [
                    'hoan_thanh'
                ]
            ];

            if (
                !in_array(
                    $trang_thai_moi,
                    $luong_hop_le[$trang_thai_cu] ?? [],
                    true
                )
            ) {
                throw new Exception(
                    'Không thể chuyển từ trạng thái hiện tại sang trạng thái đã chọn.'
                );
            }

            // 4. Khi xác nhận đơn: kiểm tra và trừ kho
            if (
                $trang_thai_moi === 'da_xac_nhan' &&
                $kho_da_xu_ly === 0
            ) {

                $stmt = $conn->prepare(
                    "SELECT san_pham_id, so_luong
                     FROM chi_tiet_don_hang
                     WHERE don_hang_id = ?
                     FOR UPDATE"
                );

                $stmt->bind_param("i", $id);
                $stmt->execute();

                $chi_tiet = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                $stmt->close();

                if (empty($chi_tiet)) {
                    throw new Exception(
                        'Đơn hàng không có sản phẩm để xử lý.'
                    );
                }

                foreach ($chi_tiet as $ct) {

                    $san_pham_id = (int)$ct['san_pham_id'];
                    $so_luong = (int)$ct['so_luong'];

                    if ($san_pham_id <= 0 || $so_luong <= 0) {
                        throw new Exception(
                            'Chi tiết sản phẩm trong đơn hàng không hợp lệ.'
                        );
                    }

                    // Khóa sản phẩm và kiểm tra tồn kho
                    $stmt = $conn->prepare(
                        "SELECT so_luong
                         FROM san_pham
                         WHERE id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param("i", $san_pham_id);
                    $stmt->execute();

                    $san_pham = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (!$san_pham) {
                        throw new Exception(
                            'Không tìm thấy sản phẩm có mã #' . $san_pham_id
                        );
                    }

                    if ((int)$san_pham['so_luong'] < $so_luong) {
                        throw new Exception(
                            'Sản phẩm #' . $san_pham_id .
                            ' không đủ số lượng trong kho.'
                        );
                    }

                    // Trừ kho, đồng thời kiểm tra điều kiện tồn kho
                    $stmt = $conn->prepare(
                        "UPDATE san_pham
                         SET so_luong = so_luong - ?
                         WHERE id = ?
                         AND so_luong >= ?"
                    );

                    $stmt->bind_param(
                        "iii",
                        $so_luong,
                        $san_pham_id,
                        $so_luong
                    );

                    $stmt->execute();

                    if ($stmt->affected_rows !== 1) {
                        $stmt->close();

                        throw new Exception(
                            'Không thể cập nhật tồn kho sản phẩm #' .
                            $san_pham_id
                        );
                    }

                    $stmt->close();
                }

                // Đánh dấu kho đã được xử lý
                $kho_da_xu_ly = 1;
            }

            // 5. Khi hủy đơn: hoàn kho nếu trước đó đã trừ kho
            if ($trang_thai_moi === 'da_huy') {

                if ($kho_da_xu_ly === 1) {

                    $stmt = $conn->prepare(
                        "SELECT san_pham_id, so_luong
                         FROM chi_tiet_don_hang
                         WHERE don_hang_id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param("i", $id);
                    $stmt->execute();

                    $chi_tiet = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
                    $stmt->close();

                    foreach ($chi_tiet as $ct) {

                        $san_pham_id = (int)$ct['san_pham_id'];
                        $so_luong = (int)$ct['so_luong'];

                        if ($san_pham_id <= 0 || $so_luong <= 0) {
                            throw new Exception(
                                'Chi tiết sản phẩm không hợp lệ khi hoàn kho.'
                            );
                        }

                        $stmt = $conn->prepare(
                            "UPDATE san_pham
                             SET so_luong = so_luong + ?
                             WHERE id = ?"
                        );

                        $stmt->bind_param(
                            "ii",
                            $so_luong,
                            $san_pham_id
                        );

                        $stmt->execute();

                        if ($stmt->affected_rows !== 1) {
                            $stmt->close();

                            throw new Exception(
                                'Không thể hoàn kho sản phẩm #' .
                                $san_pham_id
                            );
                        }

                        $stmt->close();
                    }
                }

                // Đánh dấu kho không còn được giữ cho đơn này
                $kho_da_xu_ly = 0;
            }

            // 6. Cập nhật trạng thái và tình trạng xử lý kho
            $stmt = $conn->prepare(
                "UPDATE don_hang
                 SET trang_thai = ?,
                     kho_da_xu_ly = ?,
                     ngay_nhan_hang = CASE WHEN ? = 'hoan_thanh' THEN COALESCE(ngay_nhan_hang, NOW()) ELSE ngay_nhan_hang END
                 WHERE id = ?"
            );

            $stmt->bind_param(
                "sisi",
                $trang_thai_moi,
                $kho_da_xu_ly,
                $trang_thai_moi,
                $id
            );

            $stmt->execute();
            $stmt->close();

            // 7. Hoàn tất toàn bộ giao dịch
            $conn->commit();
            $da_bat_dau_giao_dich = false;

            $thong_bao = 'Cập nhật đơn hàng và tồn kho thành công.';
            $loai_thong_bao = 'success';

        } catch (Throwable $ex) {

            if ($da_bat_dau_giao_dich) {
                $conn->rollback();
            }

            $thong_bao = $ex->getMessage();
            $loai_thong_bao = 'danger';
        }
    }
}

// TÌM KIẾM VÀ LỌC ĐƠN HÀNG
$tu_khoa = isset($_GET['tu_khoa']) && is_string($_GET['tu_khoa'])
    ? trim($_GET['tu_khoa'])
    : '';

$loc_trang_thai = isset($_GET['trang_thai']) && is_string($_GET['trang_thai'])
    ? $_GET['trang_thai']
    : '';

$sql = "SELECT *
        FROM don_hang
        WHERE 1=1";

$params = [];
$types = '';

if ($tu_khoa !== '' && ctype_digit($tu_khoa)) {
    $sql .= " AND id = ?";
    $params[] = (int)$tu_khoa;
    $types .= 'i';
}

if (
    in_array($loc_trang_thai, $trang_thai_hop_le, true)
) {
    $sql .= " AND trang_thai = ?";
    $params[] = $loc_trang_thai;
    $types .= 's';
}

$sql .= " ORDER BY ngay_dat DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();

$don_hangs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Quản lý đơn hàng - LUMI BEAUTY</title>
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

/* BỔ SUNG RIÊNG CHO TRANG ĐƠN HÀNG */
.filter-card { padding: 22px 24px; margin-bottom: 22px; }
.table-card { padding: 24px; }
.order-id { color: var(--wine); font-weight: 700; white-space: nowrap; }
.order-status { display:inline-flex; align-items:center; padding:7px 11px; border-radius:20px; font-size:11px; font-weight:700; white-space:nowrap; }
.status-pending { background:#fff4df; color:#9a6814; }
.status-confirmed { background:#eaf1ff; color:#4267a8; }
.status-shipping { background:#f0eaff; color:#7651a8; }
.status-complete { background:#e8f6ed; color:#27834c; }
.status-cancelled { background:#f8e9ed; color:#a13d58; }
.address-cell { min-width:190px; max-width:280px; white-space:normal; line-height:1.5; }
.update-form { min-width:135px; }
.update-form .form-select { min-height:37px; font-size:12px; }
.update-form .btn { width:100%; margin-top:7px; }
.empty-state { padding:38px 15px !important; color:var(--muted); text-align:center; }
</style>
</head>
<body>
<div class="container-fluid">
 <div class="row">
  <aside class="sidebar">
   <div class="sidebar-brand"><div class="brand-name">LUMI<br>BEAUTY</div><div class="brand-sub">ADMINISTRATION</div></div>
   <div class="sidebar-section">TỔNG QUAN</div>
   <a href="dashboard.php"><i class="bi bi-grid-1x2-fill"></i><span>Dashboard</span></a>
   <div class="sidebar-section">QUẢN LÝ HỆ THỐNG</div>
   <?php if (has_permission('accounts', 'view')): ?>
   <a href="staff.php"><i class="bi bi-person-gear"></i><span>Quản lý nhân sự</span></a>
   <?php endif; ?>
   <?php if (has_permission('customers', 'view')): ?>
   <a href="customers.php"><i class="bi bi-people"></i><span>Quản lý khách hàng</span></a>
   <?php endif; ?>
   <?php if (has_permission('products', 'view')): ?>
   <a href="products.php"><i class="bi bi-bag-heart"></i><span>Quản lý sản phẩm</span></a>
   <?php endif; ?>
   <?php if (has_permission('categories', 'view')): ?>
   <a href="categories.php"><i class="bi bi-tags"></i><span>Quản lý danh mục</span></a>
   <?php endif; ?>
   <a href="orders.php" class="active"><i class="bi bi-receipt"></i><span>Quản lý đơn hàng</span></a>
   <a href="returns.php"><i class="bi bi-arrow-repeat"></i><span>Quản lý đổi trả</span></a>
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
  <main class="main-content">
   <div class="page-top">
    <div><div class="page-eyebrow">LUMI BEAUTY · ADMIN PANEL</div><h1 class="page-title">Quản lý đơn hàng</h1><p class="page-desc">Theo dõi, tìm kiếm và cập nhật trạng thái đơn hàng của LUMI BEAUTY</p></div>
    <div class="date-chip"><i class="bi bi-calendar3 me-2"></i><?= date('d/m/Y') ?></div>
   </div>
   <?php if ($thong_bao !== ''): ?>
    <div class="alert alert-<?= e($loai_thong_bao) ?> mb-4"><i class="bi bi-<?= $loai_thong_bao === 'success' ? 'check-circle' : 'exclamation-circle' ?> me-2"></i><?= e($thong_bao) ?></div>
   <?php endif; ?>
   <section class="soft-card filter-card">
    <div class="section-title mb-3"><i class="bi bi-funnel me-2" style="color:var(--pink)"></i>Tìm kiếm và lọc đơn hàng</div>
    <form method="GET" class="row g-3 align-items-end">
     <div class="col-lg-5"><label class="form-label" for="tu_khoa">Mã đơn hàng</label><input id="tu_khoa" type="text" name="tu_khoa" class="form-control" placeholder="Nhập mã đơn hàng..." value="<?= e($tu_khoa) ?>"></div>
     <div class="col-lg-4"><label class="form-label" for="trang_thai">Trạng thái đơn hàng</label><select id="trang_thai" name="trang_thai" class="form-select"><option value="">Tất cả trạng thái</option><?php foreach ($ten_trang_thai as $key => $value): ?><option value="<?= e($key) ?>" <?= $loc_trang_thai === $key ? 'selected' : '' ?>><?= e($value) ?></option><?php endforeach; ?></select></div>
     <div class="col-lg-3 d-flex gap-2"><button type="submit" class="btn btn-lumi flex-grow-1"><i class="bi bi-search me-2"></i>Tìm kiếm</button><a href="orders.php" class="btn btn-lightline"><i class="bi bi-arrow-counterclockwise"></i></a></div>
    </form>
   </section>
   <section class="table-card">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2"><div><h2 class="section-title">Danh sách đơn hàng</h2><div class="section-subtitle">Thông tin đơn hàng và trạng thái xử lý trong hệ thống</div></div><span class="date-chip"><i class="bi bi-receipt me-2"></i><?= count($don_hangs) ?> đơn hàng</span></div>
    <div class="table-wrap"><table class="table align-middle">
     <thead><tr><th>Mã đơn</th><th>Người nhận</th><th>Số điện thoại</th><th>Địa chỉ</th><th>Tổng tiền</th><th>Thanh toán</th><th>Ngày đặt</th><th>Trạng thái</th><th>Cập nhật</th></tr></thead>
     <tbody>
      <?php if (empty($don_hangs)): ?><tr><td colspan="9" class="empty-state"><i class="bi bi-inbox fs-3 d-block mb-2"></i>Không có đơn hàng phù hợp.</td></tr>
      <?php else: foreach ($don_hangs as $dh): ?>
       <tr>
        <td class="order-id">#<?= (int)$dh['id'] ?></td>
        <td class="fw-semibold"><?= e($dh['ho_ten_nguoi_nhan']) ?></td>
        <td class="text-nowrap"><?= e($dh['so_dien_thoai']) ?></td>
        <td class="address-cell"><?= e($dh['dia_chi']) ?></td>
        <td class="text-nowrap fw-semibold"><?= number_format((float)$dh['tong_tien'], 0, ',', '.') ?> đ</td>
        <td class="small">
         <?php if (($dh['phuong_thuc_thanh_toan'] ?? '') === 'Chuyển khoản ngân hàng'): ?>
          <?php if (($dh['payment_status'] ?? 'cho_thanh_toan') === 'da_thanh_toan'): ?>
           <span class="badge text-bg-success">Đã nhận tiền</span>
          <?php else: ?>
           <span class="badge text-bg-warning">Chờ xác nhận tiền</span>
          <?php endif; ?>
         <?php else: ?><span class="badge text-bg-light">COD · Thu khi nhận</span><?php endif; ?>
        </td>
        <td class="text-nowrap"><?= e($dh['ngay_dat']) ?></td>
        <td><span class="order-status <?= match($dh['trang_thai']) { 'cho_xac_nhan'=>'status-pending', 'da_xac_nhan'=>'status-confirmed', 'dang_giao'=>'status-shipping', 'hoan_thanh'=>'status-complete', 'da_huy'=>'status-cancelled', default=>'status-pending' } ?>"><?= e($ten_trang_thai[$dh['trang_thai']] ?? $dh['trang_thai']) ?></span></td>
        <td>
         <?php if (($dh['phuong_thuc_thanh_toan'] ?? '') === 'Chuyển khoản ngân hàng' && ($dh['payment_status'] ?? 'cho_thanh_toan') !== 'da_thanh_toan' && $dh['trang_thai'] !== 'da_huy' && has_permission('orders', 'update_status')): ?>
          <form method="POST" class="update-form mb-2" onsubmit="return confirm('Chỉ xác nhận sau khi đã kiểm tra tiền thực nhận trong tài khoản ngân hàng. Bạn đã kiểm tra chưa?')">
           <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin_orders']) ?>">
           <input type="hidden" name="don_hang_id" value="<?= (int)$dh['id'] ?>">
           <input type="hidden" name="action" value="confirm_payment">
           <button type="submit" class="btn btn-success btn-sm w-100"><i class="bi bi-bank me-1"></i>Xác nhận đã nhận tiền</button>
          </form>
         <?php endif; ?>
         <?php if (has_permission('orders', 'update_status') && in_array($dh['trang_thai'], ['cho_xac_nhan', 'da_xac_nhan', 'dang_giao'], true)): ?>
          <form method="POST" class="update-form">
           <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_admin_orders']) ?>">
           <input type="hidden" name="don_hang_id" value="<?= (int)$dh['id'] ?>">
           <select name="trang_thai" class="form-select form-select-sm" required>
            <?php
             $lua_chon = [
                 'cho_xac_nhan' => ['da_xac_nhan', 'da_huy'],
                 'da_xac_nhan' => ['dang_giao', 'da_huy'],
                 'dang_giao' => ['hoan_thanh']
             ];
             foreach ($lua_chon[$dh['trang_thai']] ?? [] as $key):
                 if ($key === 'da_huy' && !has_permission('orders', 'cancel')) {
                     continue;
                 }
            ?>
             <option value="<?= e($key) ?>"><?= e($ten_trang_thai[$key]) ?></option>
            <?php endforeach; ?>
           </select>
           <button type="submit" class="btn btn-lumi btn-sm"><i class="bi bi-check2 me-1"></i>Cập nhật</button>
          </form>
         <?php elseif (!has_permission('orders', 'update_status')): ?>
          <span class="text-muted small"><i class="bi bi-eye me-1"></i>Chỉ xem</span>
         <?php else: ?>
          <span class="text-muted small"><i class="bi bi-lock me-1"></i>Đã kết thúc</span>
         <?php endif; ?>
        </td>
       </tr>
      <?php endforeach; endif; ?>
     </tbody>
    </table></div>
   </section>
  </main>
 </div>
</div>
</body>
</html>
