
<?php
session_start();

if (!isset($_SESSION['csrf_cart'])) {
    $_SESSION['csrf_cart'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/includes/db.php';

$conn->set_charset('utf8mb4');

// Hàm xử lý dữ liệu đầu vào
function getQueryValue($key, $default = '') {
    if (!isset($_GET[$key]) || !is_scalar($_GET[$key])) {
        return $default;
    }

    return trim((string)$_GET[$key]);
}

// Hàm bảo vệ dữ liệu hiển thị
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Hàm định dạng giá
function formatPrice($price) {
    return number_format((float)$price, 0, ',', '.') . 'đ';
}

// Lấy điều kiện tìm kiếm
$keyword = getQueryValue('keyword');
$danh_muc_id = max(0, (int)getQueryValue('danh_muc', 0));
$thuong_hieu = getQueryValue('thuong_hieu');
$gia_tu = getQueryValue('gia_tu');
$gia_den = getQueryValue('gia_den');
$sort = getQueryValue('sort', 'moi_nhat');

// Kiểm tra giá nhập vào
$giaTuHopLe = $gia_tu !== '' && is_numeric($gia_tu) && (float)$gia_tu >= 0;
$giaDenHopLe = $gia_den !== '' && is_numeric($gia_den) && (float)$gia_den >= 0;

$thongBaoLoc = '';

if ($gia_tu !== '' && !$giaTuHopLe) {
    $thongBaoLoc = 'Giá bắt đầu không hợp lệ.';
    $gia_tu = '';
}

if ($gia_den !== '' && !$giaDenHopLe) {
    $thongBaoLoc = 'Giá kết thúc không hợp lệ.';
    $gia_den = '';
}

if ($giaTuHopLe && $giaDenHopLe && (float)$gia_tu > (float)$gia_den) {
    $thongBaoLoc = 'Giá từ không được lớn hơn giá đến.';
    $gia_tu = '';
    $gia_den = '';
}

// Xây dựng điều kiện SQL
$where = " WHERE sp.trang_thai = 'dang_ban' ";

// Tìm kiếm theo tên, thương hiệu, mã sản phẩm
if ($keyword !== '') {
    $kw = $conn->real_escape_string($keyword);

    $where .= " AND (
        sp.ten_san_pham LIKE '%$kw%'
        OR sp.thuong_hieu LIKE '%$kw%'
        OR sp.ma_san_pham LIKE '%$kw%'
    ) ";
}

// Lọc danh mục
if ($danh_muc_id > 0) {
    $where .= " AND sp.danh_muc_id = $danh_muc_id ";
}

// Lọc thương hiệu
if ($thuong_hieu !== '') {
    $brand = $conn->real_escape_string($thuong_hieu);
    $where .= " AND sp.thuong_hieu = '$brand' ";
}

// Lọc giá từ
if ($gia_tu !== '') {
    $where .= " AND sp.gia >= " . (float)$gia_tu;
}

// Lọc giá đến
if ($gia_den !== '') {
    $where .= " AND sp.gia <= " . (float)$gia_den;
}

// Kiểm tra kiểu sắp xếp
$orderBy = "sp.ngay_tao DESC";

switch ($sort) {
    case 'gia_tang':
        $orderBy = "sp.gia ASC";
        break;

    case 'gia_giam':
        $orderBy = "sp.gia DESC";
        break;

    case 'ten_az':
        $orderBy = "sp.ten_san_pham ASC";
        break;

    case 'ten_za':
        $orderBy = "sp.ten_san_pham DESC";
        break;

    case 'moi_nhat':
    default:
        $sort = 'moi_nhat';
        $orderBy = "sp.ngay_tao DESC";
        break;
}

// Phân trang
$perPage = 12;
$page = max(1, (int)getQueryValue('page', 1));

// Đếm tổng sản phẩm
$countSql = "
    SELECT COUNT(*) AS total
    FROM san_pham sp
    $where
";

$countResult = $conn->query($countSql);

if (!$countResult) {
    die('Lỗi đếm sản phẩm: ' . e($conn->error));
}

$totalProducts = (int)$countResult->fetch_assoc()['total'];

$totalPages = max(1, (int)ceil($totalProducts / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Lấy danh sách sản phẩm
$sql = "
    SELECT sp.*, dm.ten_danh_muc
    FROM san_pham sp
    LEFT JOIN danh_muc dm ON sp.danh_muc_id = dm.id
    $where
    ORDER BY $orderBy
    LIMIT $perPage OFFSET $offset
";

$result = $conn->query($sql);

if (!$result) {
    die('Lỗi truy vấn sản phẩm: ' . e($conn->error));
}

// Lấy danh mục đang hoạt động
$categories = $conn->query("
    SELECT id, ten_danh_muc
    FROM danh_muc
    WHERE trang_thai = 'hoat_dong'
    ORDER BY ten_danh_muc ASC
");

// Lấy danh sách thương hiệu
$brands = $conn->query("
    SELECT DISTINCT thuong_hieu
    FROM san_pham
    WHERE trang_thai = 'dang_ban'
      AND thuong_hieu IS NOT NULL
      AND thuong_hieu <> ''
    ORDER BY thuong_hieu ASC
");

// Tạo đường dẫn phân trang và giữ bộ lọc
function pageUrl($pageNumber) {
    $params = $_GET;
    $params['page'] = $pageNumber;

    return 'san_pham.php?' . http_build_query($params);
}
?>

<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Sản phẩm | LUMI BEAUTY</title>

    <link rel="stylesheet" href="assets/css/san_pham.css">
</head>

<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<main class="products-page">

    <!-- BANNER -->
    <section class="products-banner">
        <div>
            <p class="banner-subtitle">LUMI BEAUTY</p>
            <h1>Khám phá sản phẩm làm đẹp</h1>
            <p>Chăm sóc vẻ đẹp của bạn mỗi ngày</p>
        </div>
    </section>

    <div class="products-container">

        <!-- ĐƯỜNG DẪN -->
        <div class="breadcrumb">
            <a href="index.php">Trang chủ</a>
            <span>/</span>
            <strong>Sản phẩm</strong>
        </div>

        <!-- TIÊU ĐỀ -->
        <div class="products-heading">
            <div>
                <h2>TẤT CẢ SẢN PHẨM</h2>

                <p>
                    Tìm thấy
                    <strong><?php echo $totalProducts; ?></strong>
                    sản phẩm
                </p>
            </div>
        </div>

        <!-- THÔNG BÁO LỌC -->
        <?php if ($thongBaoLoc !== ''): ?>
            <p class="filter-message">
                <?php echo e($thongBaoLoc); ?>
            </p>
        <?php endif; ?>

        <!-- FORM TÌM KIẾM VÀ LỌC -->
        <form method="GET" action="san_pham.php" class="filter-form">

            <div class="filter-field search-field">
                <label for="keyword">Tìm kiếm sản phẩm</label>

                <input
                    type="text"
                    id="keyword"
                    name="keyword"
                    placeholder="Nhập tên sản phẩm..."
                    value="<?php echo e($keyword); ?>"
                >
            </div>

            <div class="filter-field">
                <label for="danh_muc">Danh mục</label>

                <select name="danh_muc" id="danh_muc">
                    <option value="0">Tất cả danh mục</option>

                    <?php if ($categories): ?>
                        <?php while ($cat = $categories->fetch_assoc()): ?>

                            <option
                                value="<?php echo (int)$cat['id']; ?>"
                                <?php echo $danh_muc_id === (int)$cat['id'] ? 'selected' : ''; ?>
                            >
                                <?php echo e($cat['ten_danh_muc']); ?>
                            </option>

                        <?php endwhile; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="filter-field">
                <label for="thuong_hieu">Thương hiệu</label>

                <select name="thuong_hieu" id="thuong_hieu">
                    <option value="">Tất cả thương hiệu</option>

                    <?php if ($brands): ?>
                        <?php while ($brand = $brands->fetch_assoc()): ?>

                            <option
                                value="<?php echo e($brand['thuong_hieu']); ?>"
                                <?php echo $thuong_hieu === $brand['thuong_hieu'] ? 'selected' : ''; ?>
                            >
                                <?php echo e($brand['thuong_hieu']); ?>
                            </option>

                        <?php endwhile; ?>
                    <?php endif; ?>
                </select>
            </div>

            <div class="filter-field">
                <label for="gia_tu">Giá từ (VNĐ)</label>

                <input
                    type="number"
                    id="gia_tu"
                    name="gia_tu"
                    min="0"
                    placeholder="Từ giá"
                    value="<?php echo e($gia_tu); ?>"
                >
            </div>

            <div class="filter-field">
                <label for="gia_den">Đến giá (VNĐ)</label>

                <input
                    type="number"
                    id="gia_den"
                    name="gia_den"
                    min="0"
                    placeholder="Đến giá"
                    value="<?php echo e($gia_den); ?>"
                >
            </div>

            <div class="filter-field">
                <label for="sort">Sắp xếp</label>

                <select name="sort" id="sort">
                    <option value="moi_nhat"
                        <?php echo $sort === 'moi_nhat' ? 'selected' : ''; ?>>
                        Mới nhất
                    </option>

                    <option value="gia_tang"
                        <?php echo $sort === 'gia_tang' ? 'selected' : ''; ?>>
                        Giá tăng dần
                    </option>

                    <option value="gia_giam"
                        <?php echo $sort === 'gia_giam' ? 'selected' : ''; ?>>
                        Giá giảm dần
                    </option>

                    <option value="ten_az"
                        <?php echo $sort === 'ten_az' ? 'selected' : ''; ?>>
                        Tên A - Z
                    </option>

                    <option value="ten_za"
                        <?php echo $sort === 'ten_za' ? 'selected' : ''; ?>>
                        Tên Z - A
                    </option>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn-filter">
                    Áp dụng bộ lọc
                </button>

                <a href="san_pham.php" class="btn-reset">
                    Xóa bộ lọc
                </a>
            </div>

        </form>

        <!-- DANH SÁCH SẢN PHẨM -->
        <div class="product-grid">

            <?php if ($result->num_rows > 0): ?>

                <?php while ($product = $result->fetch_assoc()): ?>

                    <?php
                    $imageName = basename($product['hinh_anh'] ?? '');
                    $imagePath = 'assets/images/' . $imageName;
                    ?>

                    <article class="product-card">

                        <!-- HÌNH ẢNH -->
                        <a
                            class="product-image"
                            href="chi_tiet_san_pham.php?id=<?php echo (int)$product['id']; ?>"
                        >

                            <?php if ($imageName !== ''): ?>

                                <img
                                    src="<?php echo e($imagePath); ?>"
                                    alt="<?php echo e($product['ten_san_pham']); ?>"
                                    onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                >

                                <div class="no-image" style="display:none;">
                                    Chưa có hình ảnh
                                </div>

                            <?php else: ?>

                                <div class="no-image">
                                    Chưa có hình ảnh
                                </div>

                            <?php endif; ?>

                        </a>

                        <!-- THÔNG TIN -->
                        <div class="product-info">

                            <p class="product-category">
                                <?php echo e($product['ten_danh_muc'] ?? 'Chưa phân loại'); ?>
                            </p>

                            <h3>
                                <a href="chi_tiet_san_pham.php?id=<?php echo (int)$product['id']; ?>">
                                    <?php echo e($product['ten_san_pham']); ?>
                                </a>
                            </h3>

                            <p class="product-brand">
                                <?php echo e($product['thuong_hieu'] ?? ''); ?>
                            </p>

                            <div class="product-price">
                                <?php echo formatPrice($product['gia']); ?>
                            </div>

                            <p class="product-stock">
                                <?php if ((int)$product['so_luong'] > 0): ?>
                                    Còn hàng
                                <?php else: ?>
                                    Tạm hết hàng
                                <?php endif; ?>
                            </p>

                            <a
                                class="btn-detail"
                                href="chi_tiet_san_pham.php?id=<?php echo (int)$product['id']; ?>"
                            >
                                Xem chi tiết
                            </a>

<div class="product-actions">

    <!-- THÊM VÀO GIỎ HÀNG -->
    <form method="POST" action="cart.php">
        <input type="hidden" name="csrf_token"
               value="<?= e($_SESSION['csrf_cart']) ?>">

        <input type="hidden" name="action" value="add">

        <input type="hidden" name="san_pham_id"
               value="<?= (int)$product['id'] ?>">

        <input type="hidden" name="so_luong" value="1">

        <button type="submit"
                class="btn-add-cart"
                <?= (int)$product['so_luong'] <= 0 ? 'disabled' : '' ?>>
            Thêm giỏ
        </button>
    </form>

    <!-- MUA NGAY -->
    <form method="POST" action="cart.php">
        <input type="hidden" name="csrf_token"
               value="<?= e($_SESSION['csrf_cart']) ?>">

        <input type="hidden" name="action" value="buy_now">

        <input type="hidden" name="san_pham_id"
               value="<?= (int)$product['id'] ?>">

        <input type="hidden" name="so_luong" value="1">

        <button type="submit"
                class="btn-buy-now"
                <?= (int)$product['so_luong'] <= 0 ? 'disabled' : '' ?>>
            Mua ngay
        </button>
    </form>

</div>

                        </div>

                    </article>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="empty-products">
                    <h3>Không tìm thấy sản phẩm</h3>

                    <p>
                        Hãy thử thay đổi từ khóa hoặc điều kiện lọc.
                    </p>

                    <a href="san_pham.php" class="btn-filter">
                        Xem tất cả sản phẩm
                    </a>
                </div>

            <?php endif; ?>

        </div>

        <!-- PHÂN TRANG -->
        <?php if ($totalPages > 1): ?>

            <nav class="pagination" aria-label="Phân trang">

                <?php if ($page > 1): ?>
                    <a href="<?php echo e(pageUrl($page - 1)); ?>">
                        ‹
                    </a>
                <?php endif; ?>

                <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                    <a
                        href="<?php echo e(pageUrl($i)); ?>"
                        class="<?php echo $i === $page ? 'active' : ''; ?>"
                        <?php echo $i === $page ? 'aria-current="page"' : ''; ?>
                    >
                        <?php echo $i; ?>
                    </a>

                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?php echo e(pageUrl($page + 1)); ?>">
                        ›
                    </a>
                <?php endif; ?>

            </nav>

        <?php endif; ?>

    </div>

</main>

</body>
</html>
