<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
require_once __DIR__ . '/../includes/db.php';

function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['gio_hang']) || !is_array($_SESSION['gio_hang'])) {
    $_SESSION['gio_hang'] = [];
}
if (empty($_SESSION['csrf_cart'])) {
    $_SESSION['csrf_cart'] = bin2hex(random_bytes(32));
}

$tu_khoa = trim($_GET['q'] ?? '');
$danh_muc_id = max(0, (int)($_GET['danh_muc'] ?? 0));
$danh_muc_con_id = max(0, (int)($_GET['danh_muc_con'] ?? 0));
$sap_xep = $_GET['sap_xep'] ?? 'moi_nhat';
$gia_tu = isset($_GET['gia_tu']) && $_GET['gia_tu'] !== '' ? max(0, (float)$_GET['gia_tu']) : null;
$gia_den = isset($_GET['gia_den']) && $_GET['gia_den'] !== '' ? max(0, (float)$_GET['gia_den']) : null;
$loai_da = trim($_GET['loai_da'] ?? '');
$cong_dung = trim($_GET['cong_dung'] ?? '');
$thanh_phan = trim($_GET['thanh_phan'] ?? '');

$so_sp_gio = 0;
foreach ($_SESSION['gio_hang'] as $sl) {
    $so_sp_gio += max(0, (int)$sl);
}

/* Năm danh mục cha được hiển thị theo đúng thứ tự quy định của LUMI BEAUTY. */
$danh_muc_list = [];
$sql_dm = "SELECT id, ten_danh_muc
           FROM danh_muc
           WHERE trang_thai = 'hoat_dong'
             AND (danh_muc_cha_id IS NULL OR danh_muc_cha_id = 0)
             AND LOWER(TRIM(ten_danh_muc)) IN (
                 'skin care', 'makeup', 'chăm sóc cơ thể & tóc',
                 'nước hoa & hương thơm', 'dụng cụ & phụ kiện'
             )
           ORDER BY CASE LOWER(TRIM(ten_danh_muc))
             WHEN 'skin care' THEN 1
             WHEN 'makeup' THEN 2
             WHEN 'chăm sóc cơ thể & tóc' THEN 3
             WHEN 'nước hoa & hương thơm' THEN 4
             WHEN 'dụng cụ & phụ kiện' THEN 5
             ELSE 6 END";
$result_dm = $conn->query($sql_dm);
if ($result_dm) {
    while ($row = $result_dm->fetch_assoc()) {
        $row['id'] = (int)$row['id'];
        $danh_muc_list[] = $row;
    }
}

$parent_ids = array_column($danh_muc_list, 'id');
if ($danh_muc_id > 0 && !in_array($danh_muc_id, $parent_ids, true)) {
    $danh_muc_id = 0;
}

/*
 * Hỗ trợ cả hai kiểu đường dẫn từ menu:
 * products.php?danh_muc=10&danh_muc_con=ID
 * hoặc products.php?danh_muc_con=ID
 * Nếu chỉ có ID danh mục con, tự tìm danh mục cha để giữ đúng ngữ cảnh.
 */
if ($danh_muc_con_id > 0 && $danh_muc_id === 0) {
    $stmt_parent = $conn->prepare(
        "SELECT danh_muc_cha_id FROM danh_muc
         WHERE id = ? AND trang_thai = 'hoat_dong' LIMIT 1"
    );
    if ($stmt_parent) {
        $stmt_parent->bind_param('i', $danh_muc_con_id);
        $stmt_parent->execute();
        $parent_row = $stmt_parent->get_result()->fetch_assoc();
        $stmt_parent->close();
        $candidate_parent_id = (int)($parent_row['danh_muc_cha_id'] ?? 0);
        if ($candidate_parent_id > 0 && in_array($candidate_parent_id, $parent_ids, true)) {
            $danh_muc_id = $candidate_parent_id;
        }
    }
}

/* Lấy danh mục con của năm danh mục cha; thứ tự con được sắp theo menu LUMI. */
$danh_muc_con_by_parent = [];
$sql_children = "SELECT con.id, con.ten_danh_muc, con.danh_muc_cha_id
                 FROM danh_muc con
                 INNER JOIN danh_muc cha ON cha.id = con.danh_muc_cha_id
                 WHERE con.trang_thai = 'hoat_dong'
                   AND cha.trang_thai = 'hoat_dong'
                   AND LOWER(TRIM(cha.ten_danh_muc)) IN (
                     'skin care', 'makeup', 'chăm sóc cơ thể & tóc',
                     'nước hoa & hương thơm', 'dụng cụ & phụ kiện'
                   )
                   AND NOT (LOWER(TRIM(cha.ten_danh_muc)) = 'skin care'
                            AND LOWER(TRIM(con.ten_danh_muc)) = 'tẩy trang')
                 ORDER BY CASE LOWER(TRIM(cha.ten_danh_muc))
                   WHEN 'skin care' THEN 1 WHEN 'makeup' THEN 2
                   WHEN 'chăm sóc cơ thể & tóc' THEN 3
                   WHEN 'nước hoa & hương thơm' THEN 4
                   WHEN 'dụng cụ & phụ kiện' THEN 5 ELSE 6 END,
                 CASE
                   WHEN LOWER(TRIM(cha.ten_danh_muc)) = 'skin care' THEN
                     FIELD(LOWER(TRIM(con.ten_danh_muc)),'sữa rửa mặt','toner','serum','kem dưỡng ẩm','kem chống nắng','mặt nạ')
                   WHEN LOWER(TRIM(cha.ten_danh_muc)) = 'makeup' THEN
                     FIELD(LOWER(TRIM(con.ten_danh_muc)),'kem nền','phấn phủ','son môi','má hồng','kẻ mắt','mascara','bảng màu mắt')
                   WHEN LOWER(TRIM(cha.ten_danh_muc)) = 'chăm sóc cơ thể & tóc' THEN
                     FIELD(LOWER(TRIM(con.ten_danh_muc)),'sữa tắm','tẩy tế bào chết body','dưỡng thể','dầu gội','dầu xả','tinh dầu dưỡng tóc')
                   WHEN LOWER(TRIM(cha.ten_danh_muc)) = 'nước hoa & hương thơm' THEN
                     FIELD(LOWER(TRIM(con.ten_danh_muc)),'nước hoa chiết','nước hoa fullsize','body mist','nến thơm')
                   WHEN LOWER(TRIM(cha.ten_danh_muc)) = 'dụng cụ & phụ kiện' THEN
                     FIELD(LOWER(TRIM(con.ten_danh_muc)),'cọ trang điểm','bông mút','kẹp bấm mi','máy rửa mặt','bông tẩy trang','hộp/set quà tặng làm đẹp')
                   ELSE 99 END,
                 con.ten_danh_muc";
$result_children = $conn->query($sql_children);
if ($result_children) {
    while ($row = $result_children->fetch_assoc()) {
        $pid = (int)$row['danh_muc_cha_id'];
        $row['id'] = (int)$row['id'];
        $danh_muc_con_by_parent[$pid][] = $row;
    }
}

$danh_muc_con_list = $danh_muc_id > 0 ? ($danh_muc_con_by_parent[$danh_muc_id] ?? []) : [];

$child_ids = array_column($danh_muc_con_list, 'id');
if ($danh_muc_con_id > 0 && !in_array($danh_muc_con_id, $child_ids, true)) {
    $danh_muc_con_id = 0;
}

/* Tên danh mục đang chọn để hiển thị trong khung bộ lọc. */
$ten_danh_muc_dang_loc = '';
if ($danh_muc_con_id > 0) {
    foreach ($danh_muc_con_list as $dm_con_dang_chon) {
        if ((int)$dm_con_dang_chon['id'] === $danh_muc_con_id) {
            $ten_danh_muc_dang_loc = $dm_con_dang_chon['ten_danh_muc'];
            break;
        }
    }
} elseif ($danh_muc_id > 0) {
    foreach ($danh_muc_list as $dm_cha_dang_chon) {
        if ((int)$dm_cha_dang_chon['id'] === $danh_muc_id) {
            $ten_danh_muc_dang_loc = $dm_cha_dang_chon['ten_danh_muc'];
            break;
        }
    }
}

/* Danh sách loại da lấy từ dữ liệu hiện có nếu cột loai_da đã được bổ sung. */
$has_loai_da = false;
$check_col = $conn->query("SHOW COLUMNS FROM san_pham LIKE 'loai_da'");
if ($check_col && $check_col->num_rows > 0) {
    $has_loai_da = true;
}
$loai_da_options = [
    'Da dầu' => 'Da dầu',
    'Da dầu mụn' => 'Da dầu mụn',
    'Da khô' => 'Da khô',
    'Da hỗn hợp' => 'Da hỗn hợp',
    'Da hỗn hợp thiên dầu' => 'Da hỗn hợp thiên dầu',
    'Da hỗn hợp thiên khô' => 'Da hỗn hợp thiên khô',
    'Da thường' => 'Da thường',
    'Da nhạy cảm' => 'Da nhạy cảm',
    'Mọi loại da' => 'Mọi loại da'
];
/*
 * Theo database web_mypham.sql:
 * san_pham.trang_thai dùng giá trị 'dang_ban',
 * không phải 'hoat_dong'.
 */
$sql = "SELECT sp.id, sp.ten_san_pham, sp.danh_muc_id, sp.gia,
               sp.gia_goc, sp.gia_khuyen_mai,
               sp.so_luong, sp.mo_ta, sp.hinh_anh, sp.thuong_hieu,
               sp.dung_tich, sp.thanh_phan, sp.cong_dung,
               dm.ten_danh_muc
        FROM san_pham sp
        LEFT JOIN danh_muc dm ON dm.id = sp.danh_muc_id
        WHERE sp.trang_thai = 'dang_ban'
          AND sp.so_luong > 0";

$params = [];
$types = '';

/*
 * Lọc đúng danh mục được chọn trên menu bên trái:
 * - Chọn danh mục con: chỉ lấy sản phẩm có danh_muc_id đúng bằng ID danh mục con.
 * - Chọn danh mục cha: lấy sản phẩm gắn trực tiếp với cha hoặc thuộc các danh mục con của cha.
 * - Không chọn danh mục: hiển thị toàn bộ sản phẩm.
 */
if ($danh_muc_con_id > 0) {
    $sql .= " AND sp.danh_muc_id = ?";
    $params[] = $danh_muc_con_id;
    $types .= 'i';
} elseif ($danh_muc_id > 0) {
    $sql .= " AND (
        sp.danh_muc_id = ?
        OR sp.danh_muc_id IN (
            SELECT con.id
            FROM danh_muc con
            WHERE con.danh_muc_cha_id = ?
              AND con.trang_thai = 'hoat_dong'
        )
    )";
    $params[] = $danh_muc_id;
    $params[] = $danh_muc_id;
    $types .= 'ii';
}

if ($gia_tu !== null) {
    $sql .= " AND COALESCE(NULLIF(sp.gia_khuyen_mai, 0), sp.gia) >= ?";
    $params[] = $gia_tu;
    $types .= 'd';
}
if ($gia_den !== null) {
    $sql .= " AND COALESCE(NULLIF(sp.gia_khuyen_mai, 0), sp.gia) <= ?";
    $params[] = $gia_den;
    $types .= 'd';
}
if ($loai_da !== '' && $has_loai_da && array_key_exists($loai_da, $loai_da_options)) {
    if ($loai_da === 'Mọi loại da') {
        // Chỉ lấy sản phẩm được khai báo dùng được cho mọi loại da.
        $sql .= " AND LOWER(COALESCE(sp.loai_da, '')) LIKE ?";
        $params[] = '%mọi loại da%';
    } else {
        // Hỗ trợ dữ liệu ghi nhiều loại da, ví dụ: "Da dầu, Da hỗn hợp".
        $sql .= " AND LOWER(COALESCE(sp.loai_da, '')) LIKE ?";
        $params[] = '%' . mb_strtolower($loai_da, 'UTF-8') . '%';
    }
    $types .= 's';
}
if ($cong_dung !== '') {
    $sql .= " AND COALESCE(sp.cong_dung,'') LIKE ?";
    $params[] = '%' . $cong_dung . '%';
    $types .= 's';
}

switch ($sap_xep) {
    case 'gia_tang':
        $sql .= " ORDER BY COALESCE(NULLIF(sp.gia_khuyen_mai, 0), sp.gia) ASC, sp.id DESC";
        break;
    case 'gia_giam':
        $sql .= " ORDER BY COALESCE(NULLIF(sp.gia_khuyen_mai, 0), sp.gia) DESC, sp.id DESC";
        break;
    case 'ten_az':
        $sql .= " ORDER BY sp.ten_san_pham ASC";
        break;
    default:
        $sql .= " ORDER BY sp.id DESC";
        $sap_xep = 'moi_nhat';
        break;
}

$stmt = $conn->prepare($sql);
if (!$stmt) {
    die('Không thể tải danh sách sản phẩm. Vui lòng kiểm tra cấu hình cơ sở dữ liệu.');
}
if ($params) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result_sp = $stmt->get_result();
$san_pham_list = [];
while ($row = $result_sp->fetch_assoc()) {
    $san_pham_list[] = $row;
}
$stmt->close();


$tong_san_pham = count($san_pham_list);

/*
 * Gom sản phẩm theo danh mục con khi khách chọn danh mục cha.
 * Khi chọn danh mục con cụ thể thì vẫn hiển thị dạng lưới thông thường.
 */
$san_pham_theo_danh_muc = [];

if ($danh_muc_id > 0 && $danh_muc_con_id === 0) {
    foreach ($san_pham_list as $sp) {
        $key = (int)$sp['danh_muc_id'];

        if (!isset($san_pham_theo_danh_muc[$key])) {
            $san_pham_theo_danh_muc[$key] = [
                'ten_danh_muc' => $sp['ten_danh_muc'] ?: 'Sản phẩm khác',
                'san_pham' => []
            ];
        }

        $san_pham_theo_danh_muc[$key]['san_pham'][] = $sp;
    }
}

$baseImages = '../assets/images/';


/* Chuẩn hóa tên ảnh: chỉ cho phép đường dẫn tương đối trong thư mục ảnh */
function productImage(string $filename, string $base): string {
    $filename = trim($filename);
    if ($filename === '') {
        return $base . 'no-image.png';
    }
    if (preg_match('~^(https?:)?//~i', $filename)) {
        return $filename;
    }
    return $base . ltrim(str_replace('\\', '/', $filename), '/');
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sản phẩm | LUMI BEAUTY</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
:root{
    --lumi:#8e244d;--lumi-dark:#70203f;--lumi-mid:#b83b68;
    --lumi-soft:#f8e8ef;--page:#fff7fa;--ink:#33252c;
    --muted:#887982;--line:#f0e3e9;--white:#fff;
}
*{box-sizing:border-box}
body{margin:0;background:var(--page);font-family:Arial,sans-serif;color:var(--ink)}
.site-header{background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:20}
.header-inner{min-height:82px;display:flex;align-items:center;justify-content:space-between;gap:20px}
.brand{font-family:Georgia,serif;color:var(--lumi-dark);font-size:27px;font-weight:bold;letter-spacing:2px;text-decoration:none;line-height:1}
.brand small{display:block;font:700 9px Arial,sans-serif;letter-spacing:3px;text-align:center;color:var(--muted);margin-top:6px}
.nav-actions{display:flex;align-items:center;gap:9px;flex-wrap:wrap}
.nav-btn{border:1px solid var(--line);border-radius:999px;padding:9px 15px;text-decoration:none;color:var(--lumi-dark);font-size:13px;background:#fff}
.nav-btn:hover,.nav-btn.active{background:var(--lumi);border-color:var(--lumi);color:#fff}
.hero{padding:38px 0 25px;background:linear-gradient(115deg,#fff1f6,#fff9fb 60%,#f8e8ef)}
.eyebrow{font-size:11px;letter-spacing:2.2px;text-transform:uppercase;color:var(--lumi-mid);font-weight:700}
.hero h1{font-family:Georgia,serif;color:var(--lumi-dark);font-size:clamp(30px,4vw,43px);font-weight:bold;margin:9px 0}
.hero p{color:var(--muted);margin:0;max-width:620px}
.hero-note{display:inline-flex;align-items:center;gap:8px;margin-top:18px;color:var(--lumi-dark);font-size:13px;background:#fff;padding:9px 14px;border-radius:999px;border:1px solid var(--line)}
.section-title{font-family:Georgia,serif;color:var(--lumi-dark);font-size:25px;font-weight:bold}
.filter-panel{background:#fff;border:1px solid var(--line);border-radius:18px;padding:20px;box-shadow:0 8px 24px rgba(112,32,63,.04)}
.form-label{font-size:12px;color:var(--muted);font-weight:700}
.form-control,.form-select{min-height:44px;border-color:var(--line);border-radius:10px;font-size:14px}
.form-control:focus,.form-select:focus{border-color:#c87997;box-shadow:0 0 0 .2rem rgba(142,36,77,.1)}
.btn-lumi{background:var(--lumi);border:1px solid var(--lumi);color:#fff;border-radius:10px;font-weight:700;padding:10px 16px}
.btn-lumi:hover{background:var(--lumi-dark);border-color:var(--lumi-dark);color:#fff}
.btn-outline-lumi{border:1px solid var(--lumi);color:var(--lumi);border-radius:10px;font-weight:700;padding:9px 14px}
.btn-outline-lumi:hover{background:var(--lumi);color:#fff}
.result-line{color:var(--muted);font-size:13px}
.product-card{height:100%;background:#fff;border:1px solid var(--line);border-radius:17px;overflow:hidden;transition:transform .2s,box-shadow .2s;display:flex;flex-direction:column}
.product-card:hover{transform:translateY(-5px);box-shadow:0 13px 28px rgba(112,32,63,.11)}
.product-image-wrap{position:relative;background:#fff1f6;overflow:hidden}
.product-img{display:block;width:100%;height:245px;object-fit:cover;transition:transform .35s}
.product-card:hover .product-img{transform:scale(1.035)}
.image-placeholder{height:245px;display:flex;align-items:center;justify-content:center;flex-direction:column;color:#b58a9b;gap:8px}
.stock-tag{position:absolute;left:12px;top:12px;background:rgba(255,255,255,.94);color:var(--lumi-dark);font-size:10px;font-weight:700;padding:6px 9px;border-radius:999px}
.product-body{padding:15px;display:flex;flex-direction:column;flex:1}
.category{font-size:10px;text-transform:uppercase;letter-spacing:1px;color:var(--lumi-mid);font-weight:700;margin-bottom:7px}
.product-name{font-size:15px;line-height:1.4;font-weight:700;color:var(--ink);min-height:42px;margin:0}
.product-meta{font-size:11px;color:var(--muted);margin-top:7px;min-height:16px}
.product-description{font-size:12px;line-height:1.5;color:#786a71;margin:9px 0 0;min-height:36px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.category-child-list{display:flex;flex-wrap:nowrap;gap:12px;overflow-x:auto;padding:3px 2px 12px;scrollbar-width:thin;scrollbar-color:#c98ba4 #f8e8ef}
.category-child{flex:0 0 calc(20% - 10px);min-width:150px;min-height:48px;display:inline-flex;align-items:center;justify-content:center;padding:10px 14px;border:1px solid var(--line);border-radius:999px;background:#fff;color:var(--lumi-dark);font-size:12px;font-weight:700;text-decoration:none;text-align:center;white-space:nowrap;transition:.2s}
.category-child:hover,.category-child.active{background:var(--lumi);border-color:var(--lumi);color:#fff;box-shadow:0 5px 14px rgba(142,36,77,.14)}
.subcategory-panel{background:#fff;border:1px solid var(--line);border-radius:16px;padding:17px 18px;margin-top:14px;box-shadow:0 7px 20px rgba(112,32,63,.04)}
.subcategory-title{font-size:13px;font-weight:700;color:var(--lumi-dark);margin:0 0 11px}
.subcategory-list{display:flex;flex-wrap:wrap;gap:9px}
.subcategory-link{display:inline-flex;align-items:center;gap:7px;padding:8px 13px;border:1px solid var(--line);border-radius:999px;background:#fff;color:var(--lumi-dark);font-size:12px;font-weight:600;text-decoration:none;transition:.2s}
.subcategory-link:hover,.subcategory-link.active{background:var(--lumi-soft);border-color:#d9a2b7;color:var(--lumi)}

.catalog-layout{display:grid;grid-template-columns:280px minmax(0,1fr);gap:26px;align-items:start}
.catalog-sidebar{position:sticky;top:100px;min-width:0}
.sidebar-box{background:#fff;border:1px solid var(--line);border-radius:18px;padding:18px;margin-bottom:16px;box-shadow:0 8px 24px rgba(112,32,63,.04)}
.sidebar-heading{font-family:Georgia,serif;color:var(--lumi-dark);font-size:19px;font-weight:700;margin:0 0 14px}
.sidebar-category-list{display:flex;flex-direction:column;gap:7px}
.sidebar-category{display:flex;align-items:center;gap:9px;padding:10px 11px;border-radius:10px;text-decoration:none;color:var(--lumi-dark);font-size:13px;font-weight:700;border:1px solid transparent}
.sidebar-category:hover,.sidebar-category.active{background:var(--lumi-soft);border-color:#edcfdb;color:var(--lumi)}
.sidebar-subcategories{margin:2px 0 7px 15px;padding-left:12px;border-left:2px solid #f0dce5;display:flex;flex-direction:column;gap:4px}
.sidebar-subcategory{padding:7px 9px;border-radius:8px;text-decoration:none;color:var(--muted);font-size:12px}
.sidebar-subcategory:hover,.sidebar-subcategory.active{background:#fff3f7;color:var(--lumi);font-weight:700}
.sidebar-form .form-label{margin-bottom:6px}.sidebar-form .form-control,.sidebar-form .form-select{min-height:41px}
.catalog-content{min-width:0}.catalog-heading{display:flex;justify-content:space-between;align-items:end;gap:12px;margin-bottom:18px}

.catalog-products{
    display:grid;
    grid-template-columns:repeat(3,minmax(0,1fr));
    gap:18px;
}

.product-category-section{
    margin-bottom:38px;
}

.product-category-heading{
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:12px;
    margin-bottom:17px;
    padding-bottom:12px;
    border-bottom:2px solid #f0dce5;
}

.product-category-heading h2{
    font-family:Georgia,serif;
    font-size:22px;
    font-weight:700;
    color:var(--lumi-dark);
    margin:0;
}

.product-category-heading span{
    color:var(--muted);
    font-size:12px;
    white-space:nowrap;
}

.product-category-empty{
    background:#fff;
    border:1px dashed #dfbdcb;
    border-radius:12px;
    padding:20px;
    color:var(--muted);
    text-align:center;
}

.catalog-products .product-item{min-width:0}
@media(max-width:991px){.catalog-layout{grid-template-columns:240px minmax(0,1fr);gap:16px}.catalog-products{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:767px){.catalog-layout{grid-template-columns:1fr}.catalog-sidebar{position:static}.catalog-products{grid-template-columns:repeat(2,minmax(0,1fr));gap:11px}.catalog-heading{align-items:flex-start;flex-direction:column}}

@media(max-width:767px){.category-child{flex-basis:42%;min-width:140px}}
.product-topline{display:flex;align-items:center;justify-content:space-between;gap:8px}
.product-stock-dot{width:7px;height:7px;display:inline-block;border-radius:50%;background:#32966b;margin-right:5px}
.price{font-size:19px;font-weight:800;color:var(--lumi);margin-top:12px}
.price-box{display:flex;align-items:baseline;flex-wrap:wrap;gap:7px 10px;margin-top:12px}
.price-current{font-size:19px;font-weight:800;color:var(--lumi);letter-spacing:-.35px}
.price-original{font-size:12px;color:#9a8b92;text-decoration:line-through}
.discount-label{display:inline-flex;align-items:center;border-radius:999px;background:#fff0f4;color:#b42355;border:1px solid #f3cbd9;padding:3px 7px;font-size:10px;font-weight:800}
.price-note{font-size:10px;color:#887982;margin-top:3px}

.stock{font-size:11px;color:var(--muted);margin:5px 0 13px}
.card-actions{margin-top:auto;display:grid;gap:8px}
.card-actions .btn{font-size:12px}
.empty-state{background:#fff;border:1px dashed #dfbdcb;border-radius:18px;padding:55px 20px;text-align:center}
.empty-icon{width:66px;height:66px;border-radius:50%;background:var(--lumi-soft);color:var(--lumi);display:grid;place-items:center;font-size:27px;margin:0 auto 16px}
.site-footer{background:var(--lumi-dark);color:#fff;margin-top:65px;padding:34px 0 22px}
.footer-brand{font-family:Georgia,serif;font-size:25px;letter-spacing:2px}
.footer-muted{color:#f0dce4;font-size:13px}
.footer-bottom{border-top:1px solid rgba(255,255,255,.18);margin-top:24px;padding-top:16px;color:#e8cbd7;font-size:11px}
@media(max-width:575px){
 .header-inner{padding:14px 0;align-items:flex-start;flex-direction:column}
 .nav-actions{width:100%;gap:6px}.nav-btn{padding:8px 11px;font-size:12px}
 .product-img,.image-placeholder{height:175px}
 .product-body{padding:11px}.product-name{font-size:13px;min-height:38px}
 .price{font-size:16px}.card-actions .btn{padding:8px 5px;font-size:11px}
}

/* ===== LUMI BEAUTY - PRODUCT PAGE PREMIUM FINISH ===== */
body{font-family:"Segoe UI",Arial,sans-serif;background:linear-gradient(180deg,#fff9fb 0%,#fff 48%,#fff8fb 100%)}
.site-header{box-shadow:0 5px 22px rgba(112,32,63,.045);backdrop-filter:blur(12px)}
.brand{font-size:29px;letter-spacing:2.6px}
.hero{position:relative;isolation:isolate;overflow:hidden;padding:54px 0 43px;background:radial-gradient(circle at 88% 18%,rgba(221,164,187,.25),transparent 24%),linear-gradient(115deg,#fff0f5 0%,#fffafd 54%,#f8e6ee 100%)}
.hero:after{content:"✦";position:absolute;z-index:-1;right:9%;top:8px;font-size:112px;line-height:1;color:rgba(142,36,77,.09);text-shadow:35px 48px 0 rgba(142,36,77,.045)}
.hero h1{letter-spacing:-.7px}
.hero-note{box-shadow:0 7px 20px rgba(112,32,63,.06)}
.catalog-layout{gap:24px}
.sidebar-box,.filter-panel{box-shadow:0 10px 30px rgba(112,32,63,.055);border-color:#f1e2e9}
.sidebar-heading{display:flex;align-items:center;font-size:20px}
.sidebar-category{transition:background .2s,border-color .2s,transform .2s}
.sidebar-category:hover{transform:translateX(2px)}
.catalog-heading{padding:4px 0 15px;border-bottom:1px solid #f0e3e9}
.section-title{letter-spacing:-.35px}
.catalog-products{gap:20px}
.product-card{border-color:#f0e2e9;box-shadow:0 4px 16px rgba(112,32,63,.035)}
.product-image-wrap{background:linear-gradient(145deg,#fff5f8,#fbedf2)}
.product-img{height:250px;object-fit:contain;padding:12px;mix-blend-mode:multiply}
.image-placeholder{height:250px}
.product-card:hover{border-color:#e4bfd0;box-shadow:0 15px 34px rgba(112,32,63,.12)}
.product-name{letter-spacing:-.15px}
.price{letter-spacing:-.35px}
.card-actions .btn{min-height:39px;transition:transform .18s,box-shadow .18s}
.card-actions .btn:hover{transform:translateY(-1px);box-shadow:0 6px 15px rgba(112,32,63,.12)}
.btn-lumi{background:linear-gradient(135deg,#a3335e,#7c2145);border:0;box-shadow:0 5px 13px rgba(142,36,77,.13)}
.btn-lumi:hover{background:linear-gradient(135deg,#86254c,#651b39)}
.btn-outline-lumi{background:#fff}
.empty-state{box-shadow:0 10px 28px rgba(112,32,63,.045)}
.site-footer{background:linear-gradient(120deg,#64203c,#84284d 58%,#6e2042)}
@media(min-width:1200px){.catalog-products{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:991px){.product-img,.image-placeholder{height:220px}}
@media(max-width:575px){.hero{padding:38px 0 30px}.hero:after{right:4%;font-size:75px}.product-img,.image-placeholder{height:170px;padding:8px}.catalog-products{gap:12px}.product-description{font-size:11px}}


.sidebar-category-toggle{width:100%;text-align:left;cursor:pointer;background:transparent;font-family:inherit}
.sidebar-category-toggle span{flex:1}
.sidebar-category-toggle small{margin-left:auto;background:#f8f1f4;color:var(--muted);border-radius:20px;padding:3px 8px;font-size:10px}
.sidebar-category-toggle .category-chevron{transition:transform .2s}
.sidebar-category-toggle[aria-expanded="true"] .category-chevron{transform:rotate(90deg)}
.sidebar-subcategories[hidden]{display:none!important}
.sidebar-subcategories:not([hidden]){display:flex}
.sidebar-category-list{gap:8px}
.sidebar-form{max-height:none}
.sidebar-form .form-label{display:block;margin-bottom:7px}
.sidebar-form small{font-size:10px;line-height:1.4;display:block;margin-top:5px}

/* Accordion danh mục: bảo đảm danh mục con mở/đóng đúng trạng thái */
.sidebar-subcategories[hidden] {
    display: none !important;
}
.sidebar-subcategories:not([hidden]) {
    display: flex;
    flex-direction: column;
}
.sidebar-category-toggle {
    width: 100%;
    text-align: left;
    cursor: pointer;
}
.sidebar-category-toggle .category-chevron {
    transition: transform .2s ease;
}
.sidebar-category-toggle[aria-expanded="true"] .category-chevron {
    transform: rotate(90deg);
}

.lumi-filter-category-context {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 6px;
    margin: 0 0 14px;
    padding: 10px 12px;
    border: 1px solid #efd5e0;
    border-radius: 12px;
    background: #fff6fa;
    color: #7d294b;
    font-size: 13px;
}
.lumi-filter-category-context i {
    color: #a3335e;
}
.lumi-filter-category-context strong {
    font-weight: 700;
}
</style>
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a href="../index.php" class="brand">LUMI BEAUTY<small>YOUR BEAUTY DESTINATION</small></a>
        <nav class="nav-actions" aria-label="Điều hướng chính">
            <a href="../index.php" class="nav-btn"><i class="bi bi-house-door me-1"></i>Trang chủ</a>
            <a href="products.php" class="nav-btn active"><i class="bi bi-grid me-1"></i>Sản phẩm</a>
            <a href="../cart.php" class="nav-btn"><i class="bi bi-bag me-1"></i>Giỏ hàng (<?= (int)$so_sp_gio ?>)</a>
            <?php if (isset($_SESSION['nguoi_dung_id'])): ?>
                <a href="../profile.php" class="nav-btn"><i class="bi bi-person me-1"></i>Tài khoản</a>
                <a href="../my_orders.php" class="nav-btn"><i class="bi bi-receipt me-1"></i>Đơn hàng</a>
            <?php else: ?>
                <a href="../login.php" class="nav-btn">Đăng nhập</a>
            <?php endif; ?>
        </nav>
    </div>
</header>

<section class="hero">
    <div class="container">
        <div class="eyebrow">LUMI BEAUTY · BEAUTY COLLECTION</div>
        <h1>Khám phá sản phẩm</h1>
        <p>Lựa chọn những sản phẩm làm đẹp phù hợp với nhu cầu chăm sóc và phong cách của bạn.</p>
        <div class="hero-note"><i class="bi bi-stars"></i> Chăm sóc sắc đẹp · Tỏa sáng mỗi ngày</div>
    </div>
</section>

<main class="container py-4 py-lg-5">
    <div class="catalog-layout">
        <aside class="catalog-sidebar" aria-label="Bộ lọc sản phẩm">
            <section class="sidebar-box">
                <h2 class="sidebar-heading"><i class="bi bi-grid me-2"></i>Danh mục</h2>
                <nav class="sidebar-category-list">
                    <a class="sidebar-category <?= $danh_muc_id === 0 ? 'active' : '' ?>" href="products.php">
                        <i class="bi bi-grid-1x2"></i><span>Tất cả sản phẩm</span>
                    </a>
                    <?php foreach ($danh_muc_list as $dm_cha): ?>
                        <?php
                            $parentId = (int)$dm_cha['id'];
                            $children = $danh_muc_con_by_parent[$parentId] ?? [];
                            $isOpen = ($danh_muc_id === $parentId);
                        ?>
                        <?php if ($children): ?>
                            <button type="button" class="sidebar-category sidebar-category-toggle <?= $isOpen ? 'active' : '' ?>"
                                    aria-expanded="<?= $isOpen ? 'true' : 'false' ?>"
                                    aria-controls="cat-panel-<?= $parentId ?>">
                                <i class="bi bi-chevron-right category-chevron"></i>
                                <span><?= e($dm_cha['ten_danh_muc']) ?></span>
                                <small><?= count($children) ?></small>
                            </button>
                            <div class="sidebar-subcategories" id="cat-panel-<?= $parentId ?>" <?= $isOpen ? '' : 'hidden' ?>>
                                <?php foreach ($children as $dm_con): ?>
                                    <a class="sidebar-subcategory <?= ($isOpen && $danh_muc_con_id === (int)$dm_con['id']) ? 'active' : '' ?>"
                                       href="products.php?danh_muc=<?= $parentId ?>&danh_muc_con=<?= (int)$dm_con['id'] ?>">
                                        <?= e($dm_con['ten_danh_muc']) ?>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <a class="sidebar-category <?= $isOpen ? 'active' : '' ?>" href="products.php?danh_muc=<?= $parentId ?>">
                                <i class="bi bi-chevron-right"></i><span><?= e($dm_cha['ten_danh_muc']) ?></span>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            </section>

            <section class="sidebar-box sidebar-form">
                <h2 class="sidebar-heading"><i class="bi bi-funnel me-2"></i>Lọc sản phẩm</h2>
                <?php if ($ten_danh_muc_dang_loc !== ''): ?>
                    <div class="lumi-filter-category-context">
                        <i class="bi bi-check-circle-fill"></i>
                        <span>Đang lọc sản phẩm trong:</span>
                        <strong><?= e($ten_danh_muc_dang_loc) ?></strong>
                    </div>
                <?php else: ?>
                    <div class="lumi-filter-category-context">
                        <i class="bi bi-grid"></i>
                        <span>Đang xem tất cả danh mục</span>
                    </div>
                <?php endif; ?>

                <form method="GET" action="products.php" class="d-grid gap-3">
                    <!-- Giữ danh mục cha/con đã chọn ở menu bên trên. Mọi điều kiện giá, loại da, công dụng sẽ lọc tiếp trong danh mục này. -->
                    <input type="hidden" name="danh_muc" value="<?= (int)$danh_muc_id ?>">
                    <input type="hidden" name="danh_muc_con" value="<?= (int)$danh_muc_con_id ?>">

                    <div>
                        <label class="form-label" for="gia_tu">Khoảng giá bán (đ)</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <input id="gia_tu" type="number" min="0" name="gia_tu" class="form-control"
                                       placeholder="Giá từ" value="<?= $gia_tu !== null ? e($gia_tu) : '' ?>">
                            </div>
                            <div class="col-6">
                                <input id="gia_den" type="number" min="0" name="gia_den" class="form-control"
                                       placeholder="Giá đến" value="<?= $gia_den !== null ? e($gia_den) : '' ?>">
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="form-label" for="loai_da">Loại da phù hợp</label>
                        <select id="loai_da" name="loai_da" class="form-select" <?= $has_loai_da ? '' : 'disabled' ?>>
                            <option value="">Chọn loại da phù hợp</option>
                            <?php foreach ($loai_da_options as $gia_tri_loai_da => $ten_loai_da): ?>
                                <option value="<?= e($gia_tri_loai_da) ?>" <?= $loai_da === $gia_tri_loai_da ? 'selected' : '' ?>>
                                    <?= e($ten_loai_da) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$has_loai_da): ?>
                            <small class="text-secondary">Chọn loại da để chỉ xem sản phẩm có thông tin phù hợp. Admin cần khai báo loại da cho từng sản phẩm.</small>
                        <?php endif; ?>
                    </div>

                    <div>
                        <label class="form-label" for="cong_dung">Công dụng</label>
                        <input id="cong_dung" type="search" name="cong_dung" class="form-control"
                               placeholder="Ví dụ: dưỡng ẩm, làm sạch..." value="<?= e($cong_dung) ?>">
                    </div>

                    <button type="submit" class="btn btn-lumi">
                        <i class="bi bi-funnel me-1"></i>Áp dụng bộ lọc
                    </button>
                    <a href="products.php?danh_muc=<?= (int)$danh_muc_id ?>&danh_muc_con=<?= (int)$danh_muc_con_id ?>"
                       class="btn btn-outline-lumi">Xóa bộ lọc</a>
                </form>
            </section>
        </aside>

        <section class="catalog-content" id="danh-sach-san-pham">
            <div class="catalog-heading">
                <div>
                    <div class="eyebrow">BỘ SƯU TẬP LUMI</div>
                    <h1 class="section-title mb-0"><?= $danh_muc_con_id > 0 && $ten_danh_muc_dang_loc !== '' ? 'Sản phẩm: ' . e($ten_danh_muc_dang_loc) : ($danh_muc_id > 0 ? 'Sản phẩm theo danh mục' : 'Tất cả sản phẩm') ?></h1>
                </div>
                <div class="result-line">Tìm thấy <strong><?= $tong_san_pham ?></strong> sản phẩm</div>
            </div>
    
<?php if (!$san_pham_list): ?>

    <div class="empty-state">
        <div class="empty-icon">
            <i class="bi bi-bag-x"></i>
        </div>

        <h3 class="section-title" style="font-size:22px">
            Chưa tìm thấy sản phẩm
        </h3>

        <p class="text-secondary mb-3">
            Bạn thử thay đổi điều kiện lọc hoặc chọn danh mục khác nhé.
        </p>

        <a href="products.php" class="btn btn-lumi">
            Xem tất cả sản phẩm
        </a>
    </div>

<?php elseif ($danh_muc_id > 0 && $danh_muc_con_id === 0): ?>

    <?php foreach ($san_pham_theo_danh_muc as $nhom): ?>

        <section class="product-category-section">

            <div class="product-category-heading">
                <h2>
                    <i class="bi bi-stars me-2"></i>
                    <?= e($nhom['ten_danh_muc']) ?>
                </h2>

                <span>
                    <?= count($nhom['san_pham']) ?> sản phẩm
                </span>
            </div>

            <div class="catalog-products">

                <?php foreach ($nhom['san_pham'] as $sp): ?>

                    <?php
                        $img = trim((string)($sp['hinh_anh'] ?? ''));
                        $imagePath = productImage($img, $baseImages);
                        $detailUrl = 'product-detail.php?id=' . (int)$sp['id'];
                    ?>

                    <div class="product-item">
                        <article class="product-card">

                            <div class="product-image-wrap">

                                <span class="stock-tag">
                                    <i class="bi bi-check-circle me-1"></i>
                                    Còn hàng
                                </span>

                                <?php if ($img !== ''): ?>

                                    <img
                                        src="<?= e($imagePath) ?>"
                                        class="product-img"
                                        alt="<?= e($sp['ten_san_pham']) ?>"
                                        loading="lazy"
                                        onerror="this.onerror=null;this.style.display='none';this.nextElementSibling.style.display='flex';"
                                    >

                                    <div class="image-placeholder" style="display:none">
                                        <i class="bi bi-image fs-2"></i>
                                        <span>Chưa có hình ảnh</span>
                                    </div>

                                <?php else: ?>

                                    <div class="image-placeholder">
                                        <i class="bi bi-image fs-2"></i>
                                        <span>Chưa có hình ảnh</span>
                                    </div>

                                <?php endif; ?>

                            </div>

                            <div class="product-body">

                                <div class="product-topline">
                                    <div class="category mb-0">
                                        <?= e($sp['ten_danh_muc'] ?: 'Sản phẩm làm đẹp') ?>
                                    </div>

                                    <span class="text-success" style="font-size:10px;font-weight:700">
                                        <i class="bi bi-check-circle-fill me-1"></i>
                                        Sẵn hàng
                                    </span>
                                </div>

                                <h3 class="product-name">
                                    <?= e($sp['ten_san_pham']) ?>
                                </h3>

                                <div class="product-meta">
                                    <?php if (!empty($sp['thuong_hieu'])): ?>
                                        <?= e($sp['thuong_hieu']) ?>
                                    <?php endif; ?>

                                    <?php if (!empty($sp['dung_tich'])): ?>
                                        <?= !empty($sp['thuong_hieu']) ? ' · ' : '' ?>
                                        <?= e($sp['dung_tich']) ?>
                                    <?php endif; ?>
                                </div>

                                <p class="product-description">
                                    <?= e(
                                        trim(strip_tags((string)($sp['mo_ta'] ?? ''))) !== ''
                                        ? trim(strip_tags((string)$sp['mo_ta']))
                                        : 'Sản phẩm chăm sóc sắc đẹp được lựa chọn tại LUMI BEAUTY.'
                                    ) ?>
                                </p>

                                <?php
                                    $giaHienTai = (float)($sp['gia'] ?? 0);
                                    $giaGoc = (float)($sp['gia_goc'] ?? 0);
                                    $giaKhuyenMai = (float)($sp['gia_khuyen_mai'] ?? 0);
                                    $coKhuyenMai = $giaKhuyenMai > 0 && $giaGoc > 0 && $giaKhuyenMai < $giaGoc;
                                    $giaBan = $coKhuyenMai ? $giaKhuyenMai : $giaHienTai;
                                    $phanTramGiam = $coKhuyenMai ? (int)round((($giaGoc - $giaKhuyenMai) / $giaGoc) * 100) : 0;
                                ?>
                                <div class="price-box">
                                    <span class="price-current"><?= number_format($giaBan, 0, ',', '.') ?> đ</span>
                                    <?php if ($coKhuyenMai): ?>
                                        <span class="price-original"><?= number_format($giaGoc, 0, ',', '.') ?> đ</span>
                                        <span class="discount-label">-<?= $phanTramGiam ?>%</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($coKhuyenMai): ?>
                                    <div class="price-note">Giá ưu đãi đang áp dụng</div>
                                <?php endif; ?>

                                <div class="stock">
                                    Còn <?= (int)$sp['so_luong'] ?> sản phẩm
                                </div>

                                <div class="card-actions">

                                    <a href="<?= e($detailUrl) ?>" class="btn btn-outline-lumi w-100">
                                        Xem chi tiết
                                    </a>

                                    <form action="../cart.php" method="POST">

                                        <input
                                            type="hidden"
                                            name="csrf_token"
                                            value="<?= e($_SESSION['csrf_cart']) ?>"
                                        >

                                        <input type="hidden" name="action" value="add">

                                        <input
                                            type="hidden"
                                            name="san_pham_id"
                                            value="<?= (int)$sp['id'] ?>"
                                        >

                                        <input type="hidden" name="so_luong" value="1">

                                        <button type="submit" class="btn btn-lumi w-100">
                                            <i class="bi bi-bag-plus me-1"></i>
                                            Thêm vào giỏ
                                        </button>

                                    </form>

                                </div>

                            </div>
                        </article>
                    </div>

                <?php endforeach; ?>

            </div>
        </section>

    <?php endforeach; ?>

<?php else: ?>

    <div class="catalog-products">

        <?php foreach ($san_pham_list as $sp): ?>

            <?php
                $img = trim((string)($sp['hinh_anh'] ?? ''));
                $imagePath = productImage($img, $baseImages);
                $detailUrl = 'product-detail.php?id=' . (int)$sp['id'];
            ?>

            <div class="product-item">
                <article class="product-card">

                    <div class="product-image-wrap">

                        <span class="stock-tag">
                            <i class="bi bi-check-circle me-1"></i>
                            Còn hàng
                        </span>

                        <?php if ($img !== ''): ?>

                            <img
                                src="<?= e($imagePath) ?>"
                                class="product-img"
                                alt="<?= e($sp['ten_san_pham']) ?>"
                                loading="lazy"
                                onerror="this.onerror=null;this.style.display='none';this.nextElementSibling.style.display='flex';"
                            >

                            <div class="image-placeholder" style="display:none">
                                <i class="bi bi-image fs-2"></i>
                                <span>Chưa có hình ảnh</span>
                            </div>

                        <?php else: ?>

                            <div class="image-placeholder">
                                <i class="bi bi-image fs-2"></i>
                                <span>Chưa có hình ảnh</span>
                            </div>

                        <?php endif; ?>

                    </div>

                    <div class="product-body">

                        <div class="product-topline">
                            <div class="category mb-0">
                                <?= e($sp['ten_danh_muc'] ?: 'Sản phẩm làm đẹp') ?>
                            </div>

                            <span class="text-success" style="font-size:10px;font-weight:700">
                                <i class="bi bi-check-circle-fill me-1"></i>
                                Sẵn hàng
                            </span>
                        </div>

                        <h3 class="product-name">
                            <?= e($sp['ten_san_pham']) ?>
                        </h3>

                        <div class="product-meta">
                            <?php if (!empty($sp['thuong_hieu'])): ?>
                                <?= e($sp['thuong_hieu']) ?>
                            <?php endif; ?>

                            <?php if (!empty($sp['dung_tich'])): ?>
                                <?= !empty($sp['thuong_hieu']) ? ' · ' : '' ?>
                                <?= e($sp['dung_tich']) ?>
                            <?php endif; ?>
                        </div>

                        <p class="product-description">
                            <?= e(
                                trim(strip_tags((string)($sp['mo_ta'] ?? ''))) !== ''
                                ? trim(strip_tags((string)$sp['mo_ta']))
                                : 'Sản phẩm chăm sóc sắc đẹp được lựa chọn tại LUMI BEAUTY.'
                            ) ?>
                        </p>

                        <?php
                                    $giaHienTai = (float)($sp['gia'] ?? 0);
                                    $giaGoc = (float)($sp['gia_goc'] ?? 0);
                                    $giaKhuyenMai = (float)($sp['gia_khuyen_mai'] ?? 0);
                                    $coKhuyenMai = $giaKhuyenMai > 0 && $giaGoc > 0 && $giaKhuyenMai < $giaGoc;
                                    $giaBan = $coKhuyenMai ? $giaKhuyenMai : $giaHienTai;
                                    $phanTramGiam = $coKhuyenMai ? (int)round((($giaGoc - $giaKhuyenMai) / $giaGoc) * 100) : 0;
                                ?>
                                <div class="price-box">
                                    <span class="price-current"><?= number_format($giaBan, 0, ',', '.') ?> đ</span>
                                    <?php if ($coKhuyenMai): ?>
                                        <span class="price-original"><?= number_format($giaGoc, 0, ',', '.') ?> đ</span>
                                        <span class="discount-label">-<?= $phanTramGiam ?>%</span>
                                    <?php endif; ?>
                                </div>
                                <?php if ($coKhuyenMai): ?>
                                    <div class="price-note">Giá ưu đãi đang áp dụng</div>
                                <?php endif; ?>

                        <div class="stock">
                            Còn <?= (int)$sp['so_luong'] ?> sản phẩm
                        </div>

                        <div class="card-actions">

                            <a href="<?= e($detailUrl) ?>" class="btn btn-outline-lumi w-100">
                                Xem chi tiết
                            </a>

                            <form action="../cart.php" method="POST">

                                <input
                                    type="hidden"
                                    name="csrf_token"
                                    value="<?= e($_SESSION['csrf_cart']) ?>"
                                >

                                <input type="hidden" name="action" value="add">

                                <input
                                    type="hidden"
                                    name="san_pham_id"
                                    value="<?= (int)$sp['id'] ?>"
                                >

                                <input type="hidden" name="so_luong" value="1">

                                <button type="submit" class="btn btn-lumi w-100">
                                    <i class="bi bi-bag-plus me-1"></i>
                                    Thêm vào giỏ
                                </button>

                            </form>

                        </div>

                    </div>
                </article>
            </div>

        <?php endforeach; ?>

    </div>

<?php endif; ?>


        </section>
    </div>
</main>

<footer class="site-footer">
    <div class="container">
        <div class="row gy-3 align-items-start">
            <div class="col-md-5">
                <div class="footer-brand">LUMI BEAUTY</div>
                <p class="footer-muted mt-2 mb-0">YOUR BEAUTY DESTINATION</p>
                <p class="footer-muted mt-2 mb-0">Chăm sóc sắc đẹp - Tỏa sáng mỗi ngày.</p>
            </div>
            <div class="col-md-4">
                <h6 class="fw-bold">Hỗ trợ khách hàng</h6>
                <div class="footer-muted">Tư vấn sản phẩm · Hướng dẫn mua hàng · Theo dõi đơn hàng</div>
            </div>
            <div class="col-md-3">
                <h6 class="fw-bold">Kết nối với LUMI</h6>
                <div class="footer-muted"><i class="bi bi-heart me-1"></i> Cảm ơn bạn đã lựa chọn LUMI BEAUTY</div>
            </div>
        </div>
        <div class="footer-bottom text-center">© <?= date('Y') ?> LUMI BEAUTY. All rights reserved.</div>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<script>
document.addEventListener('DOMContentLoaded', function () {
    const parentSelect = document.getElementById('loc_danh_muc');
    const childSelect = document.getElementById('loc_danh_muc_con');
    if (!parentSelect || !childSelect) return;

    function updateChildOptions(resetInvalid) {
        const parentId = parentSelect.value;
        Array.from(childSelect.options).forEach(function (option) {
            if (!option.value || !option.dataset.parent) return;
            const show = parentId === '0' || option.dataset.parent === parentId;
            option.hidden = !show;
            option.disabled = !show;
            if (!show && option.selected && resetInvalid) {
                childSelect.value = '0';
            }
        });
    }
    parentSelect.addEventListener('change', function () {
        childSelect.value = '0';
        updateChildOptions(true);
    });
    updateChildOptions(false);
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.sidebar-category-toggle').forEach(function (toggle) {
        toggle.addEventListener('click', function () {
            const panelId = toggle.getAttribute('aria-controls');
            const panel = panelId ? document.getElementById(panelId) : null;
            if (!panel) return;

            const willOpen = toggle.getAttribute('aria-expanded') !== 'true';

            // Chỉ mở một danh mục cha tại một thời điểm.
            document.querySelectorAll('.sidebar-category-toggle').forEach(function (other) {
                const otherId = other.getAttribute('aria-controls');
                const otherPanel = otherId ? document.getElementById(otherId) : null;
                other.setAttribute('aria-expanded', 'false');
                other.classList.remove('active');
                if (otherPanel) otherPanel.hidden = true;
            });

            if (willOpen) {
                toggle.setAttribute('aria-expanded', 'true');
                toggle.classList.add('active');
                panel.hidden = false;
            }
        });
    });
});
</script>
</body>
</html>
