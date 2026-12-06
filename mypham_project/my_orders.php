
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/includes/db.php';

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}

// ========================================
// 1. KIỂM TRA ĐĂNG NHẬP
// ========================================

if (!isset($_SESSION['nguoi_dung_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = (int)$_SESSION['nguoi_dung_id'];

// Tạo CSRF token
if (empty($_SESSION['csrf_orders'])) {
    $_SESSION['csrf_orders'] = bin2hex(random_bytes(32));
}

$thong_bao = '';
$loai_thong_bao = 'success';

// ========================================
// 2. XỬ LÝ HỦY ĐƠN HÀNG
// ========================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf_token']) ||
        !hash_equals(
            $_SESSION['csrf_orders'],
            $_POST['csrf_token']
        )
    ) {
        $thong_bao = 'Phiên làm việc không hợp lệ. Vui lòng thử lại.';
        $loai_thong_bao = 'danger';

    } else {

        $don_hang_id = (int)($_POST['don_hang_id'] ?? 0);

        if ($don_hang_id <= 0) {

            $thong_bao = 'Mã đơn hàng không hợp lệ.';
            $loai_thong_bao = 'danger';

        } else {

            try {

                $conn->begin_transaction();

                // Khóa đơn hàng để tránh xử lý đồng thời
                $stmt = $conn->prepare(
                    "SELECT id, trang_thai, kho_da_xu_ly
                     FROM don_hang
                     WHERE id = ?
                     AND nguoi_dung_id = ?
                     FOR UPDATE"
                );

                $stmt->bind_param(
                    "ii",
                    $don_hang_id,
                    $user_id
                );

                $stmt->execute();

                $don_hang = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$don_hang) {
                    throw new Exception('Không tìm thấy đơn hàng.');
                }

                // Chỉ cho phép hủy đơn đang chờ xác nhận
                if ($don_hang['trang_thai'] !== 'cho_xac_nhan') {
                    throw new Exception(
                        'Chỉ có thể hủy đơn hàng đang chờ xác nhận.'
                    );
                }

                // ========================================
                // HOÀN LẠI SỐ LƯỢNG SẢN PHẨM TRONG KHO
                // ========================================

                if ((int)$don_hang['kho_da_xu_ly'] === 1) {

                    $stmt = $conn->prepare(
                        "SELECT san_pham_id, so_luong
                         FROM chi_tiet_don_hang
                         WHERE don_hang_id = ?"
                    );

                    $stmt->bind_param("i", $don_hang_id);
                    $stmt->execute();

                    $chi_tiet = $stmt->get_result()->fetch_all(
                        MYSQLI_ASSOC
                    );

                    $stmt->close();

                    foreach ($chi_tiet as $ct) {

                        $san_pham_id = (int)$ct['san_pham_id'];
                        $so_luong = (int)$ct['so_luong'];

                        if ($san_pham_id <= 0 || $so_luong <= 0) {
                            throw new Exception(
                                'Thông tin sản phẩm trong đơn hàng không hợp lệ.'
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
                                'Không thể hoàn lại số lượng sản phẩm trong kho.'
                            );
                        }

                        $stmt->close();
                    }
                }

                // ========================================
                // CẬP NHẬT TRẠNG THÁI ĐƠN HÀNG
                // ========================================

                $stmt = $conn->prepare(
                    "UPDATE don_hang
                     SET trang_thai = 'da_huy',
                         kho_da_xu_ly = 0
                     WHERE id = ?
                     AND nguoi_dung_id = ?
                     AND trang_thai = 'cho_xac_nhan'"
                );

                $stmt->bind_param(
                    "ii",
                    $don_hang_id,
                    $user_id
                );

                $stmt->execute();

                if ($stmt->affected_rows !== 1) {
                    $stmt->close();

                    throw new Exception(
                        'Không thể cập nhật trạng thái đơn hàng.'
                    );
                }

                $stmt->close();

                // Hoàn tất giao dịch
                $conn->commit();

                $thong_bao = 'Hủy đơn hàng thành công. Số lượng sản phẩm đã được hoàn lại kho.';
                $loai_thong_bao = 'success';

            } catch (Throwable $ex) {

                $conn->rollback();

                $thong_bao = $ex->getMessage();
                $loai_thong_bao = 'danger';
            }
        }
    }
}

// ========================================
// 3. LỌC TRẠNG THÁI ĐƠN HÀNG
// ========================================

$trang_thai_loc = $_GET['trang_thai'] ?? '';

$cac_trang_thai = [
    'cho_xac_nhan',
    'da_xac_nhan',
    'dang_giao',
    'hoan_thanh',
    'da_huy'
];

if (!in_array($trang_thai_loc, $cac_trang_thai, true)) {
    $trang_thai_loc = '';
}

// ========================================
// 4. LẤY DANH SÁCH ĐƠN HÀNG
// ========================================

if ($trang_thai_loc !== '') {

    $stmt = $conn->prepare(
        "SELECT *
         FROM don_hang
         WHERE nguoi_dung_id = ?
         AND trang_thai = ?
         ORDER BY ngay_dat DESC"
    );

    $stmt->bind_param(
        "is",
        $user_id,
        $trang_thai_loc
    );

} else {

    $stmt = $conn->prepare(
        "SELECT *
         FROM don_hang
         WHERE nguoi_dung_id = ?
         ORDER BY ngay_dat DESC"
    );

    $stmt->bind_param("i", $user_id);
}

$stmt->execute();

$don_hangs = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// ========================================
// 5. LẤY CHI TIẾT SẢN PHẨM TỪNG ĐƠN HÀNG
// ========================================

$chi_tiet_don_hang = [];

// Tự nhận diện tên cột ảnh trong bảng san_pham để tương thích CSDL hiện tại.
$cot_anh_san_pham = null;
$cac_ten_cot_anh = [
    'hinh_anh', 'anh_san_pham', 'hinh_anh_chinh', 'duong_dan_anh',
    'image', 'image_url', 'thumbnail', 'anh'
];
try {
    $result_cot = $conn->query("SHOW COLUMNS FROM san_pham");
    if ($result_cot) {
        $ten_cot_hien_co = [];
        while ($row_cot = $result_cot->fetch_assoc()) {
            $ten_cot_hien_co[] = $row_cot['Field'];
        }
        foreach ($cac_ten_cot_anh as $ten_cot) {
            if (in_array($ten_cot, $ten_cot_hien_co, true)) {
                $cot_anh_san_pham = $ten_cot;
                break;
            }
        }
    }
} catch (Throwable $e) {
    // Nếu không đọc được cấu trúc bảng, trang vẫn hiển thị tên và thông tin sản phẩm.
}

$sql_chi_tiet = "SELECT ct.don_hang_id, ct.san_pham_id, ct.ten_san_pham,
                        ct.gia, ct.so_luong, ct.thanh_tien";
if ($cot_anh_san_pham !== null) {
    // Tên cột được chọn từ danh sách cho phép ở trên.
    $sql_chi_tiet .= ", sp.`" . $cot_anh_san_pham . "` AS hinh_anh_san_pham";
} else {
    $sql_chi_tiet .= ", NULL AS hinh_anh_san_pham";
}
$sql_chi_tiet .= " FROM chi_tiet_don_hang ct
                   LEFT JOIN san_pham sp ON sp.id = ct.san_pham_id
                   WHERE ct.don_hang_id = ?
                   ORDER BY ct.id ASC";
$stmt = $conn->prepare($sql_chi_tiet);

foreach ($don_hangs as $dh) {

    $id_dh = (int)$dh['id'];

    $stmt->bind_param("i", $id_dh);
    $stmt->execute();

    $chi_tiet_don_hang[$id_dh] =
        $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

$stmt->close();

// ========================================
// 6. HÀM HIỂN THỊ TRẠNG THÁI
// ========================================

function tenTrangThai($status) {

    $map = [
        'cho_xac_nhan' => 'Chờ xác nhận',
        'da_xac_nhan' => 'Đã xác nhận',
        'dang_giao' => 'Đang giao hàng',
        'hoan_thanh' => 'Hoàn thành',
        'da_huy' => 'Đã hủy'
    ];

    return $map[$status] ?? $status;
}

function mauTrangThai($status) {

    $map = [
        'cho_xac_nhan' => 'warning',
        'da_xac_nhan' => 'info',
        'dang_giao' => 'primary',
        'hoan_thanh' => 'success',
        'da_huy' => 'danger'
    ];

    return $map[$status] ?? 'secondary';
}

?>
<?php
// Đếm số đơn theo trạng thái để hiển thị trên các tab
$dem_trang_thai = array_fill_keys(array_merge(['tat_ca'], $cac_trang_thai), 0);
$stmt = $conn->prepare(
    "SELECT trang_thai, COUNT(*) AS so_luong
     FROM don_hang
     WHERE nguoi_dung_id = ?
     GROUP BY trang_thai"
);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$ket_qua_dem = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

foreach ($ket_qua_dem as $dong_dem) {
    if (isset($dem_trang_thai[$dong_dem['trang_thai']])) {
        $dem_trang_thai[$dong_dem['trang_thai']] = (int)$dong_dem['so_luong'];
    }
}
$dem_trang_thai['tat_ca'] = array_sum(array_intersect_key(
    $dem_trang_thai,
    array_flip($cac_trang_thai)
));

function ngayGioDonHang($value) {
    if (!$value) return '';
    $timestamp = strtotime($value);
    return $timestamp ? date('d/m/Y H:i', $timestamp) : (string)$value;
}

function buocTienTrinh($status) {
    $steps = [
        'cho_xac_nhan' => 1,
        'da_xac_nhan' => 2,
        'dang_giao' => 3,
        'hoan_thanh' => 4
    ];
    return $steps[$status] ?? 0;
}

function duongDanAnhSanPham($value) {
    $value = trim((string)$value);
    if ($value === '') return '';
    // Giữ nguyên URL đầy đủ; đường dẫn tương đối sẽ được trình duyệt phân giải từ website.
    if (preg_match('~^(https?://|data:image/)~i', $value)) return $value;
    return ltrim($value, '/');
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Đơn hàng của tôi - LUMI BEAUTY</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --lumi: #8e244d;
            --lumi-dark: #70203f;
            --lumi-mid: #b83b68;
            --lumi-soft: #f8e8ef;
            --page: #fff7fa;
            --ink: #33252c;
            --muted: #887982;
            --line: #f0e3e9;
            --shadow: 0 8px 26px rgba(92,35,58,.07);
        }
        * { box-sizing: border-box; }
        body { margin:0; background:var(--page); color:var(--ink); font:14px Arial,Helvetica,sans-serif; }
        .topbar { background:#fff; border-bottom:1px solid var(--line); }
        .topbar-inner { max-width:1180px; margin:auto; padding:17px 22px; display:flex; align-items:center; justify-content:space-between; gap:16px; }
        .brand { color:var(--lumi-dark); font:700 25px Georgia,serif; letter-spacing:1.2px; line-height:1; text-decoration:none; }
        .brand small { display:block; margin-top:5px; color:var(--muted); font:700 9px Arial,sans-serif; letter-spacing:2.2px; }
        .back-link { color:var(--lumi); text-decoration:none; font-weight:700; }
        .page-wrap { max-width:1180px; margin:30px auto 60px; padding:0 22px; }
        .page-heading { margin-bottom:22px; }
        .eyebrow { color:var(--lumi-mid); font-size:11px; font-weight:800; letter-spacing:2px; text-transform:uppercase; margin-bottom:8px; }
        h1 { color:var(--lumi-dark); font:700 32px Georgia,serif; margin:0; }
        .subtitle { color:var(--muted); margin:8px 0 0; }
        .order-shell { background:#fff; border:1px solid var(--line); border-radius:17px; box-shadow:var(--shadow); overflow:hidden; }
        .tabs-wrap { display:flex; overflow-x:auto; border-bottom:1px solid var(--line); scrollbar-width:thin; }
        .order-tab { flex:1 0 auto; min-width:125px; text-align:center; padding:17px 12px 14px; color:#69545e; text-decoration:none; font-weight:700; border-bottom:3px solid transparent; white-space:nowrap; }
        .order-tab:hover { color:var(--lumi); background:#fffafd; }
        .order-tab.active { color:var(--lumi); border-bottom-color:var(--lumi); }
        .tab-count { display:inline-flex; min-width:20px; height:20px; align-items:center; justify-content:center; margin-left:4px; padding:0 5px; border-radius:20px; background:#f5edf1; color:var(--muted); font-size:11px; }
        .order-tab.active .tab-count { background:var(--lumi-soft); color:var(--lumi); }
        .order-list { padding:18px; }
        .order-card { border:1px solid var(--line); border-radius:13px; margin-bottom:16px; overflow:hidden; background:#fff; }
        .order-card:last-child { margin-bottom:0; }
        .seller-row { display:flex; justify-content:space-between; align-items:center; gap:12px; padding:14px 17px; background:#fff; border-bottom:1px solid #f5edf1; }
        .seller-name { color:var(--lumi-dark); font-weight:800; }
        .status-text { color:var(--lumi); font-weight:700; font-size:13px; }
        .order-meta { color:var(--muted); font-size:12px; margin-top:4px; }
        .product-area { padding:16px 17px 8px; }
        .product-line { display:flex; align-items:center; justify-content:space-between; gap:15px; padding:10px 0 14px; border-bottom:1px solid #f7eff2; }
        .product-main { display:flex; align-items:center; gap:13px; min-width:0; }
        .product-thumb { width:82px; height:82px; flex:0 0 82px; border:1px solid var(--line); border-radius:10px; background:#fff8fb; object-fit:cover; }
        .product-thumb-placeholder { width:82px; height:82px; flex:0 0 82px; display:flex; align-items:center; justify-content:center; border:1px solid var(--line); border-radius:10px; background:#fff8fb; color:#c18a9f; font-size:27px; }
        .product-info { min-width:0; }
        .product-name { font-weight:700; color:var(--ink); }
        .product-sub { color:var(--muted); font-size:12px; margin-top:6px; }
        .product-price { font-weight:700; white-space:nowrap; }
        .order-bottom { display:flex; align-items:center; justify-content:space-between; gap:15px; flex-wrap:wrap; padding:14px 17px; background:#fffafd; border-top:1px solid #f5edf1; }
        .total-label { color:var(--muted); font-size:12px; }
        .total-price { color:var(--lumi); font-size:20px; font-weight:800; }
        .btn-lumi { background:var(--lumi); border:1px solid var(--lumi); color:#fff; border-radius:8px; font-weight:700; padding:9px 15px; }
        .btn-lumi:hover { background:var(--lumi-dark); border-color:var(--lumi-dark); color:#fff; }
        .btn-outline-lumi { color:var(--lumi); border:1px solid #d9a9bb; background:#fff; border-radius:8px; font-weight:700; padding:9px 15px; }
        .btn-outline-lumi:hover { color:#fff; background:var(--lumi); border-color:var(--lumi); }
        .details-panel { border-top:1px solid var(--line); padding:18px; background:#fff; }
        .details-panel h6 { color:var(--lumi-dark); font-weight:800; margin-bottom:12px; }
        .info-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:12px 24px; }
        .info-item { color:var(--muted); font-size:12px; }
        .info-item strong { display:block; color:var(--ink); font-size:13px; margin-top:4px; font-weight:600; }
        .timeline { display:flex; gap:0; margin:18px 0 22px; }
        .timeline-step { flex:1; position:relative; text-align:center; padding:0 5px; color:#b6a8ae; font-size:11px; }
        .timeline-step:not(:last-child):after { content:""; position:absolute; top:12px; left:58%; width:84%; height:2px; background:#eadde3; }
        .timeline-step.done:not(:last-child):after { background:#c87997; }
        .step-dot { position:relative; z-index:1; display:flex; width:25px; height:25px; align-items:center; justify-content:center; border-radius:50%; margin:0 auto 8px; background:#f1eaed; color:#9d8b93; }
        .timeline-step.done { color:var(--lumi); font-weight:700; }
        .timeline-step.done .step-dot { background:var(--lumi); color:#fff; }
        .cancel-note { color:#b02a37; font-size:12px; margin-top:12px; }
        .empty-state { text-align:center; padding:55px 20px; color:var(--muted); }
        .empty-icon { width:65px; height:65px; display:flex; align-items:center; justify-content:center; border-radius:50%; background:var(--lumi-soft); color:var(--lumi); font-size:27px; margin:0 auto 15px; }
        .alert { border-radius:10px; }
        .mock-map-wrap { margin:16px 0 22px; padding:16px; border:1px solid var(--line); border-radius:14px; background:#fffafd; }
        .mock-map-head { display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:10px; }
        .mock-map-title { color:var(--lumi-dark); font-weight:800; }
        .mock-map-note { color:var(--muted); font-size:11px; }
        .mock-map { position:relative; height:205px; overflow:hidden; border:1px solid #eadde3; border-radius:12px; background-color:#f8f3f5; background-image:linear-gradient(30deg,transparent 48%,rgba(255,255,255,.9) 49%,rgba(255,255,255,.9) 52%,transparent 53%),linear-gradient(120deg,transparent 47%,rgba(255,255,255,.8) 48%,rgba(255,255,255,.8) 51%,transparent 52%); background-size:110px 90px,130px 105px; }
        .mock-map:before,.mock-map:after { content:""; position:absolute; height:13px; width:130%; left:-10%; background:#fff; border:1px solid #eee5e9; transform:rotate(-13deg); top:48%; }
        .mock-map:after { transform:rotate(22deg); top:20%; left:-15%; width:120%; height:9px; }
        .mock-route { position:absolute; z-index:1; left:8%; right:8%; top:53%; height:4px; border-radius:5px; background:repeating-linear-gradient(90deg,#d7a1b5 0 12px,transparent 12px 18px); transform:rotate(-8deg); }
        .mock-stop { position:absolute; z-index:2; top:calc(53% - 13px); width:26px; height:26px; border:3px solid #fff; border-radius:50%; background:#c9b9c1; box-shadow:0 1px 6px rgba(60,30,42,.18); transform:translateX(-50%); display:flex; align-items:center; justify-content:center; color:#fff; font-size:11px; }
        .mock-stop.visited { background:var(--lumi); }
        .mock-stop-label { position:absolute; z-index:3; top:calc(53% + 19px); transform:translateX(-50%); width:100px; text-align:center; color:#705b64; font-size:10px; font-weight:700; line-height:1.25; }
        .mock-vehicle { position:absolute; z-index:4; top:calc(53% - 30px); left:var(--vehicle-position); transform:translateX(-50%); width:38px; height:38px; display:flex; align-items:center; justify-content:center; border:2px solid #fff; border-radius:50%; color:#fff; background:var(--lumi); box-shadow:0 3px 10px rgba(112,32,63,.25); font-size:18px; }
        .mock-map-caption { display:flex; align-items:flex-start; gap:9px; margin-top:12px; color:#6f5a63; font-size:12px; }
        .mock-map-caption i { color:var(--lumi); font-size:16px; }
        @media(max-width:650px) {
            .topbar-inner { padding:14px 16px; }
            .page-wrap { margin-top:22px; padding:0 12px; }
            h1 { font-size:27px; }
            .order-list { padding:10px; }
            .seller-row,.product-area,.order-bottom { padding-left:12px; padding-right:12px; }
            .info-grid { grid-template-columns:1fr; }
            .timeline-step { font-size:9px; }
            .mock-map { height:180px; }
            .mock-stop-label { width:76px; font-size:9px; }
            .timeline-step:not(:last-child):after { left:60%; width:80%; }
            .order-tab { min-width:112px; padding:14px 9px 12px; font-size:12px; }
            .product-thumb,.product-thumb-placeholder { width:66px; height:66px; flex-basis:66px; }
            .product-line { gap:8px; }
            .product-price { font-size:12px; }
        }
    </style>
</head>
<body>
<header class="topbar">
    <div class="topbar-inner">
        <a class="brand" href="index.php">LUMI BEAUTY<small>YOUR BEAUTY DESTINATION</small></a>
        <a href="index.php" class="back-link"><i class="bi bi-arrow-left me-1"></i> Tiếp tục mua sắm</a>
    </div>
</header>

<main class="page-wrap">
    <div class="page-heading">
        <div class="eyebrow">LUMI BEAUTY · TÀI KHOẢN CỦA BẠN</div>
        <h1>Đơn hàng của tôi</h1>
        <p class="subtitle">Theo dõi hành trình đơn hàng và cập nhật tình trạng giao hàng của bạn.</p>
    </div>

    <?php if ($thong_bao !== ''): ?>
        <div class="alert alert-<?= e($loai_thong_bao) ?> mb-3"><?= e($thong_bao) ?></div>
    <?php endif; ?>

    <section class="order-shell">
        <nav class="tabs-wrap" aria-label="Lọc trạng thái đơn hàng">
            <?php
            $tabs = [
                '' => 'Tất cả',
                'cho_xac_nhan' => 'Chờ xác nhận',
                'da_xac_nhan' => 'Đã xác nhận',
                'dang_giao' => 'Đang giao',
                'hoan_thanh' => 'Đã hoàn thành',
                'da_huy' => 'Đã hủy'
            ];
            foreach ($tabs as $value => $label):
                $count = $value === '' ? $dem_trang_thai['tat_ca'] : ($dem_trang_thai[$value] ?? 0);
                $active = $trang_thai_loc === $value;
            ?>
                <a class="order-tab <?= $active ? 'active' : '' ?>"
                   href="my_orders.php<?= $value !== '' ? '?trang_thai=' . urlencode($value) : '' ?>">
                    <?= e($label) ?><span class="tab-count"><?= (int)$count ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="order-list">
        <?php if (empty($don_hangs)): ?>
            <div class="empty-state">
                <div class="empty-icon"><i class="bi bi-bag"></i></div>
                <h5 class="fw-bold" style="color:var(--lumi-dark)">Chưa có đơn hàng</h5>
                <p class="mb-3">Hiện chưa có đơn hàng nào trong danh mục này.</p>
                <a href="index.php" class="btn btn-lumi">Khám phá sản phẩm</a>
            </div>
        <?php else: ?>
            <?php foreach ($don_hangs as $dh):
                $id_dh = (int)$dh['id'];
                $chi_tiet = $chi_tiet_don_hang[$id_dh] ?? [];
                $tong_tien = (float)$dh['tong_tien'];
                $tien_giam = (float)($dh['tien_giam'] ?? 0);
                $tong_tien_ban_dau = $tong_tien + $tien_giam;
                $ma_khuyen_mai = $dh['ma_khuyen_mai_ap_dung'] ?? '';
                $status = $dh['trang_thai'];
                $currentStep = buocTienTrinh($status);
                // Vị trí xe chỉ là mô phỏng theo trạng thái đơn, không phải GPS thực tế.
                $vi_tri_xe = [
                    'cho_xac_nhan' => '8%',
                    'da_xac_nhan' => '35%',
                    'dang_giao' => '68%',
                    'hoan_thanh' => '92%'
                ][$status] ?? '8%';
                $mo_ta_hanh_trinh = [
                    'cho_xac_nhan' => 'Đơn hàng đang chờ LUMI BEAUTY xác nhận. Nhân viên giao hàng chưa tiếp nhận.',
                    'da_xac_nhan' => 'Đơn hàng đã được xác nhận và đang chuẩn bị tại kho LUMI BEAUTY.',
                    'dang_giao' => 'Đơn hàng đang trên đường đến địa chỉ nhận hàng của bạn.',
                    'hoan_thanh' => 'Đơn hàng đã đến địa chỉ nhận và được giao thành công.'
                ][$status] ?? 'Hành trình đơn hàng chưa được cập nhật.';
            ?>
                <article class="order-card">
                    <div class="seller-row">
                        <div>
                            <div class="seller-name"><i class="bi bi-shop me-2"></i>LUMI BEAUTY</div>
                            <div class="order-meta">Mã đơn #<?= $id_dh ?> · <?= e(ngayGioDonHang($dh['ngay_dat'])) ?></div>
                        </div>
                        <div class="status-text">
                            <?php if ($status === 'da_huy'): ?>
                                <i class="bi bi-x-circle me-1"></i>
                            <?php elseif ($status === 'hoan_thanh'): ?>
                                <i class="bi bi-check-circle me-1"></i>
                            <?php else: ?>
                                <i class="bi bi-truck me-1"></i>
                            <?php endif; ?>
                            <?= e(tenTrangThai($status)) ?>
                        </div>
                    </div>

                    <div class="product-area">
                        <?php if (!empty($chi_tiet)): ?>
                            <?php foreach ($chi_tiet as $ct): ?>
                                <div class="product-line">
                                    <div class="product-main">
                                        <?php $anh_san_pham = duongDanAnhSanPham($ct['hinh_anh_san_pham'] ?? ''); ?>
                                        <?php if ($anh_san_pham !== ''): ?>
                                            <img class="product-thumb" src="<?= e($anh_san_pham) ?>"
                                                 alt="<?= e($ct['ten_san_pham']) ?>" loading="lazy"
                                                 onerror="this.style.display='none';this.nextElementSibling.style.display='flex';">
                                            <div class="product-thumb-placeholder" style="display:none"><i class="bi bi-image"></i></div>
                                        <?php else: ?>
                                            <div class="product-thumb-placeholder"><i class="bi bi-image"></i></div>
                                        <?php endif; ?>
                                        <div class="product-info">
                                            <div class="product-name"><?= e($ct['ten_san_pham']) ?></div>
                                            <div class="product-sub">
                                                <?= number_format((float)$ct['gia'], 0, ',', '.') ?> đ
                                                <span class="mx-1">×</span><?= (int)$ct['so_luong'] ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="product-price"><?= number_format((float)$ct['thanh_tien'], 0, ',', '.') ?> đ</div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="text-muted py-2">Không có thông tin sản phẩm.</div>
                        <?php endif; ?>
                    </div>

                    <div class="order-bottom">
                        <div>
                            <div class="total-label">Tổng thanh toán</div>
                            <div class="total-price"><?= number_format($tong_tien, 0, ',', '.') ?> đ</div>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <button class="btn btn-outline-lumi" type="button"
                                    data-bs-toggle="collapse" data-bs-target="#detail-<?= $id_dh ?>"
                                    aria-expanded="false" aria-controls="detail-<?= $id_dh ?>">
                                <i class="bi bi-receipt me-1"></i> Xem chi tiết
                            </button>
                            <?php if ($status === 'cho_xac_nhan'): ?>
                                <form method="POST" class="d-inline"
                                      onsubmit="return confirm('Bạn có chắc chắn muốn hủy đơn hàng #<?= $id_dh ?> không?');">
                                    <input type="hidden" name="csrf_token" value="<?= e($_SESSION['csrf_orders']) ?>">
                                    <input type="hidden" name="don_hang_id" value="<?= $id_dh ?>">
                                    <button type="submit" class="btn btn-outline-danger">
                                        <i class="bi bi-x-circle me-1"></i> Hủy đơn
                                    </button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="collapse" id="detail-<?= $id_dh ?>">
                        <div class="details-panel">
                            <h6><i class="bi bi-truck me-2"></i>Hành trình đơn hàng</h6>
                            <?php if ($status === 'da_huy'): ?>
                                <div class="alert alert-danger mb-3"><i class="bi bi-info-circle me-2"></i>Đơn hàng đã bị hủy.</div>
                            <?php else: ?>
                                <div class="timeline">
                                    <?php
                                    $steps = [
                                        1 => ['Đặt hàng', 'bi-bag-check'],
                                        2 => ['Đã xác nhận', 'bi-clipboard-check'],
                                        3 => ['Đang giao', 'bi-truck'],
                                        4 => ['Hoàn thành', 'bi-house-check']
                                    ];
                                    foreach ($steps as $stepNo => $step):
                                    ?>
                                        <div class="timeline-step <?= $currentStep >= $stepNo ? 'done' : '' ?>">
                                            <div class="step-dot"><i class="bi <?= e($step[1]) ?>"></i></div>
                                            <?= e($step[0]) ?>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <div class="mock-map-wrap">
                                    <div class="mock-map-head">
                                        <div class="mock-map-title"><i class="bi bi-map me-2"></i>Bản đồ hành trình giao hàng</div>
                                        <span class="badge rounded-pill text-bg-light" style="color:var(--lumi)!important">MÔ PHỎNG</span>
                                    </div>
                                    <div class="mock-map" style="--vehicle-position:<?= e($vi_tri_xe) ?>">
                                        <div class="mock-route"></div>
                                        <div class="mock-stop visited" style="left:8%"><i class="bi bi-shop"></i></div>
                                        <div class="mock-stop-label" style="left:8%">Kho LUMI</div>
                                        <div class="mock-stop <?= $currentStep >= 2 ? 'visited' : '' ?>" style="left:35%"><i class="bi bi-box-seam"></i></div>
                                        <div class="mock-stop-label" style="left:35%">Đã chuẩn bị</div>
                                        <div class="mock-stop <?= $currentStep >= 3 ? 'visited' : '' ?>" style="left:68%"><i class="bi bi-truck"></i></div>
                                        <div class="mock-stop-label" style="left:68%">Đang vận chuyển</div>
                                        <div class="mock-stop <?= $currentStep >= 4 ? 'visited' : '' ?>" style="left:92%"><i class="bi bi-house-check"></i></div>
                                        <div class="mock-stop-label" style="left:92%">Điểm nhận</div>
                                        <div class="mock-vehicle" title="Vị trí mô phỏng"><i class="bi bi-truck"></i></div>
                                    </div>
                                    <div class="mock-map-caption"><i class="bi bi-info-circle-fill"></i><span><?= e($mo_ta_hanh_trinh) ?> Đây là sơ đồ minh họa, vị trí xe thay đổi theo trạng thái đơn hàng, không phải vị trí GPS hoặc tuyến đường thực tế.</span></div>
                                </div>
                            <?php endif; ?>

                            <h6 class="mt-3"><i class="bi bi-geo-alt me-2"></i>Thông tin nhận hàng</h6>
                            <div class="info-grid mb-4">
                                <div class="info-item">Người nhận<strong><?= e($dh['ho_ten_nguoi_nhan']) ?></strong></div>
                                <div class="info-item">Số điện thoại<strong><?= e($dh['so_dien_thoai']) ?></strong></div>
                                <div class="info-item">Địa chỉ giao hàng<strong><?= e($dh['dia_chi']) ?></strong></div>
                                <div class="info-item">Phương thức thanh toán<strong><?= ($dh['phuong_thuc_thanh_toan'] ?? '') === 'cod' ? 'Thanh toán khi nhận hàng (COD)' : 'Chuyển khoản ngân hàng' ?></strong></div>
                            </div>

                            <h6><i class="bi bi-wallet2 me-2"></i>Chi tiết thanh toán</h6>
                            <div class="d-flex justify-content-between mb-2"><span class="text-muted">Tổng tiền sản phẩm</span><span><?= number_format($tong_tien_ban_dau, 0, ',', '.') ?> đ</span></div>
                            <div class="d-flex justify-content-between mb-2"><span class="text-muted">Mã khuyến mãi</span><span><?= $ma_khuyen_mai !== '' ? e($ma_khuyen_mai) : 'Không sử dụng' ?></span></div>
                            <div class="d-flex justify-content-between mb-2"><span class="text-muted">Tiền giảm giá</span><span class="text-success">-<?= number_format($tien_giam, 0, ',', '.') ?> đ</span></div>
                            <div class="d-flex justify-content-between border-top pt-3 mt-3 fw-bold"><span>Khách cần thanh toán</span><span style="color:var(--lumi)"><?= number_format($tong_tien, 0, ',', '.') ?> đ</span></div>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
        </div>
    </section>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
