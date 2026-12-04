
<?php
session_start();
require_once __DIR__ . '/includes/db.php';

// Lấy điều kiện tìm kiếm
$keyword = trim($_GET['keyword'] ?? '');
$danh_muc_id = (int)($_GET['danh_muc'] ?? 0);
$thuong_hieu = trim($_GET['thuong_hieu'] ?? '');
$gia_tu = $_GET['gia_tu'] ?? '';
$gia_den = $_GET['gia_den'] ?? '';
$sort = $_GET['sort'] ?? 'moi_nhat';

// Xây dựng điều kiện SQL
$where = " WHERE sp.trang_thai = 'dang_ban' ";

if ($keyword !== '') {
    $kw = $conn->real_escape_string($keyword);
    $where .= " AND (sp.ten_san_pham LIKE '%$kw%'
                OR sp.thuong_hieu LIKE '%$kw%'
                OR sp.ma_san_pham LIKE '%$kw%') ";
}

if ($danh_muc_id > 0) {
    $where .= " AND sp.danh_muc_id = $danh_muc_id ";
}

if ($thuong_hieu !== '') {
    $brand = $conn->real_escape_string($thuong_hieu);
    $where .= " AND sp.thuong_hieu = '$brand' ";
}

if ($gia_tu !== '' && is_numeric($gia_tu)) {
    $where .= " AND sp.gia >= " . (float)$gia_tu;
}

if ($gia_den !== '' && is_numeric($gia_den)) {
    $where .= " AND sp.gia <= " . (float)$gia_den;
}

// Chỉ cho phép các kiểu sắp xếp hợp lệ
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
        $orderBy = "sp.ngay_tao DESC";
        break;
}

// Phân trang
$perPage = 12;
$page = max(1, (int)($_GET['page'] ?? 1));

// Đếm tổng sản phẩm
$countSql = "SELECT COUNT(*) AS total
             FROM san_pham sp
             $where";
$countResult = $conn->query($countSql);
$totalProducts = (int)$countResult->fetch_assoc()['total'];

$totalPages = max(1, (int)ceil($totalProducts / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

// Lấy sản phẩm và tên danh mục
$sql = "SELECT sp.*, dm.ten_danh_muc
        FROM san_pham sp
        LEFT JOIN danh_muc dm ON sp.danh_muc_id = dm.id
        $where
        ORDER BY $orderBy
        LIMIT $perPage OFFSET $offset";

$result = $conn->query($sql);

if (!$result) {
    die("Lỗi truy vấn sản phẩm: " . $conn->error);
}

// Danh mục đang hoạt động
$categories = $conn->query(
    "SELECT id, ten_danh_muc
     FROM danh_muc
     WHERE trang_thai = 'hoat_dong'
     ORDER BY ten_danh_muc ASC"
);

// Danh sách thương hiệu
$brands = $conn->query(
    "SELECT DISTINCT thuong_hieu
     FROM san_pham
     WHERE trang_thai = 'dang_ban'
       AND thuong_hieu IS NOT NULL
       AND thuong_hieu <> ''
     ORDER BY thuong_hieu ASC"
);

// Giữ các bộ lọc khi chuyển trang
function pageUrl($pageNumber) {
    $params = $_GET;
    $params['page'] = $pageNumber;
    return 'san_pham.php?' . http_build_query($params);
}

function formatPrice($price) {
    return number_format((float)$price, 0, ',', '.') . 'đ';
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
    <section class="products-banner">
        <div>
            <p class="banner-subtitle">LUMI BEAUTY</p>
            <h1>Khám phá sản phẩm làm đẹp</h1>
            <p>Chăm sóc vẻ đẹp của bạn mỗi ngày</p>
        </div>
    </section>

    <div class="products-container">

        <div class="breadcrumb">
            <a href="index.php">Trang chủ</a>
            <span>/</span>
            <strong>Sản phẩm</strong>
        </div>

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

        <form method="GET" action="san_pham.php" class="filter-form">

            <div class="filter-field search-field">
                <label for="keyword">Tìm kiếm sản phẩm</label>
                <input
                    type="text"
                    id="keyword"
                    name="keyword"
                    placeholder="Nhập tên sản phẩm..."
                    value="<?php echo htmlspecialchars($keyword); ?>"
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
                                <?php echo htmlspecialchars($cat['ten_danh_muc']); ?>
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
                                value="<?php echo htmlspecialchars($brand['thuong_hieu']); ?>"
                                <?php echo $thuong_hieu === $brand['thuong_hieu'] ? 'selected' : ''; ?>
                            >
                                <?php echo htmlspecialchars($brand['thuong_hieu']); ?>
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
                    value="<?php echo htmlspecialchars($gia_tu); ?>"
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
                    value="<?php echo htmlspecialchars($gia_den); ?>"
                >
            </div>

            <div class="filter-field">
                <label for="sort">Sắp xếp</label>
                <select name="sort" id="sort">
                    <option value="moi_nhat" <?php echo $sort === 'moi_nhat' ? 'selected' : ''; ?>>Mới nhất</option>
                    <option value="gia_tang" <?php echo $sort === 'gia_tang' ? 'selected' : ''; ?>>Giá tăng dần</option>
                    <option value="gia_giam" <?php echo $sort === 'gia_giam' ? 'selected' : ''; ?>>Giá giảm dần</option>
                    <option value="ten_az" <?php echo $sort === 'ten_az' ? 'selected' : ''; ?>>Tên A - Z</option>
                    <option value="ten_za" <?php echo $sort === 'ten_za' ? 'selected' : ''; ?>>Tên Z - A</option>
                </select>
            </div>

            <div class="filter-actions">
                <button type="submit" class="btn-filter">Áp dụng bộ lọc</button>
                <a href="san_pham.php" class="btn-reset">Xóa bộ lọc</a>
            </div>
        </form>

        <div class="product-grid">

            <?php if ($result->num_rows > 0): ?>

                <?php while ($product = $result->fetch_assoc()): ?>

                    <?php
                    $imageName = basename($product['hinh_anh'] ?? '');
                    $imagePath = 'assets/images/' . $imageName;
                    ?>

                    <article class="product-card">

                        <a
                            class="product-image"
                            href="chi_tiet_san_pham.php?id=<?php echo (int)$product['id']; ?>"
                        >
                            <?php if ($imageName !== ''): ?>
                                <img
                                    src="<?php echo htmlspecialchars($imagePath); ?>"
                                    alt="<?php echo htmlspecialchars($product['ten_san_pham']); ?>"
                                    onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                >
                                <div class="no-image" style="display:none;">
                                    Chưa có hình ảnh
                                </div>
                            <?php else: ?>
                                <div class="no-image">Chưa có hình ảnh</div>
                            <?php endif; ?>
                        </a>

                        <div class="product-info">
                            <p class="product-category">
                                <?php echo htmlspecialchars($product['ten_danh_muc'] ?? 'Chưa phân loại'); ?>
                            </p>

                            <h3>
                                <a href="chi_tiet_san_pham.php?id=<?php echo (int)$product['id']; ?>">
                                    <?php echo htmlspecialchars($product['ten_san_pham']); ?>
                                </a>
                            </h3>

                            <p class="product-brand">
                                <?php echo htmlspecialchars($product['thuong_hieu'] ?? ''); ?>
                            </p>

                            <div class="product-price">
                                <?php echo formatPrice($product['gia']); ?>
                            </div>

                            <p class="product-stock">
                                <?php
                                echo (int)$product['so_luong'] > 0
                                    ? 'Còn hàng'
                                    : 'Tạm hết hàng';
                                ?>
                            </p>

                            <a
                                class="btn-detail"
                                href="chi_tiet_san_pham.php?id=<?php echo (int)$product['id']; ?>"
                            >
                                Xem chi tiết
                            </a>
                        </div>

                    </article>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="empty-products">
                    <h3>Không tìm thấy sản phẩm</h3>
                    <p>Hãy thử thay đổi từ khóa hoặc điều kiện lọc.</p>
                    <a href="san_pham.php" class="btn-filter">Xem tất cả sản phẩm</a>
                </div>

            <?php endif; ?>

        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Phân trang">
                <?php if ($page > 1): ?>
                    <a href="<?php echo htmlspecialchars(pageUrl($page - 1)); ?>">‹</a>
                <?php endif; ?>

                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <a
                        href="<?php echo htmlspecialchars(pageUrl($i)); ?>"
                        class="<?php echo $i === $page ? 'active' : ''; ?>"
                    >
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?php echo htmlspecialchars(pageUrl($page + 1)); ?>">›</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>

    </div>
</main>

</body>
</html>
