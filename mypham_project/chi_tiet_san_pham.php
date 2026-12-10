
<?php
session_start();
require_once __DIR__ . '/includes/db.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    http_response_code(404);
    exit('Sản phẩm không hợp lệ.');
}

// Tạo CSRF token dùng chung với cart.php
if (empty($_SESSION['csrf_cart'])) {
    $_SESSION['csrf_cart'] = bin2hex(random_bytes(32));
}

// Lấy thông tin sản phẩm
$stmt = $conn->prepare(
    "SELECT sp.*, dm.ten_danh_muc
     FROM san_pham sp
     LEFT JOIN danh_muc dm ON sp.danh_muc_id = dm.id
     WHERE sp.id = ? AND sp.trang_thai = 'dang_ban'
     LIMIT 1"
);

if (!$stmt) {
    http_response_code(500);
    exit('Không thể truy vấn thông tin sản phẩm.');
}

$stmt->bind_param("i", $id);
$stmt->execute();

$result = $stmt->get_result();
$product = $result->fetch_assoc();

$stmt->close();

if (!$product) {
    http_response_code(404);
    exit('Không tìm thấy sản phẩm hoặc sản phẩm đã ngừng kinh doanh.');
}

// Xử lý hình ảnh
$imageName = basename($product['hinh_anh'] ?? '');
$imagePath = 'assets/images/' . $imageName;

// Hàm định dạng dữ liệu
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function priceFormat($price) {
    return number_format((float)$price, 0, ',', '.') . 'đ';
}

$soLuongTon = (int)$product['so_luong'];
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title><?php echo e($product['ten_san_pham']); ?> | LUMI BEAUTY</title>

    <link rel="stylesheet" href="assets/css/san_pham.css">
    <link rel="stylesheet" href="assets/css/chi_tiet_san_pham.css">
</head>

<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<main class="detail-container">

    <!-- Đường dẫn điều hướng -->
    <div class="detail-breadcrumb">
        <a href="index.php">Trang chủ</a>
        <span>/</span>
        <a href="san_pham.php">Sản phẩm</a>
        <span>/</span>
        <strong><?php echo e($product['ten_san_pham']); ?></strong>
    </div>

    <section class="detail-card">

        <!-- Hình ảnh sản phẩm -->
        <div class="detail-image">

            <?php if ($imageName !== ''): ?>

                <img
                    src="<?php echo e($imagePath); ?>"
                    alt="<?php echo e($product['ten_san_pham']); ?>"
                    onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                >

                <div class="detail-no-image" style="display:none;">
                    Chưa có hình ảnh sản phẩm
                </div>

            <?php else: ?>

                <div class="detail-no-image">
                    Chưa có hình ảnh sản phẩm
                </div>

            <?php endif; ?>

        </div>

        <!-- Thông tin sản phẩm -->
        <div class="detail-information">

            <p class="detail-category">
                <?php echo e($product['ten_danh_muc'] ?? 'Chưa phân loại'); ?>
            </p>

            <h1>
                <?php echo e($product['ten_san_pham']); ?>
            </h1>

            <?php if (!empty($product['ma_san_pham'])): ?>
                <p class="detail-code">
                    Mã sản phẩm:
                    <?php echo e($product['ma_san_pham']); ?>
                </p>
            <?php endif; ?>

            <!-- Giá sản phẩm -->
            <div class="detail-price">
                <?php echo priceFormat($product['gia']); ?>
            </div>

            <!-- Tình trạng kho -->
            <div class="detail-stock">

                <?php if ($soLuongTon > 0): ?>

                    <span class="in-stock">
                        Còn hàng
                    </span>

                <?php else: ?>

                    <span class="out-stock">
                        Tạm hết hàng
                    </span>

                <?php endif; ?>

            </div>

            <!-- Mô tả -->
            <?php if (!empty($product['mo_ta'])): ?>

                <div class="detail-description">
                    <h3>Mô tả sản phẩm</h3>

                    <p>
                        <?php echo nl2br(e($product['mo_ta'])); ?>
                    </p>
                </div>

            <?php endif; ?>

            <!-- Thuộc tính sản phẩm -->
            <div class="detail-properties">

                <?php if (!empty($product['thuong_hieu'])): ?>
                    <p>
                        <strong>Thương hiệu:</strong>
                        <?php echo e($product['thuong_hieu']); ?>
                    </p>
                <?php endif; ?>

                <?php if (!empty($product['dung_tich'])): ?>
                    <p>
                        <strong>Dung tích:</strong>
                        <?php echo e($product['dung_tich']); ?>
                    </p>
                <?php endif; ?>

                <?php if (!empty($product['xuat_xu'])): ?>
                    <p>
                        <strong>Xuất xứ:</strong>
                        <?php echo e($product['xuat_xu']); ?>
                    </p>
                <?php endif; ?>

            </div>

            <!-- Thành phần -->
            <?php if (!empty($product['thanh_phan'])): ?>

                <div class="detail-extra">
                    <h3>Thành phần</h3>

                    <p>
                        <?php echo nl2br(e($product['thanh_phan'])); ?>
                    </p>
                </div>

            <?php endif; ?>

            <!-- Công dụng -->
            <?php if (!empty($product['cong_dung'])): ?>

                <div class="detail-extra">
                    <h3>Công dụng</h3>

                    <p>
                        <?php echo nl2br(e($product['cong_dung'])); ?>
                    </p>
                </div>

            <?php endif; ?>

            <!-- Hướng dẫn sử dụng -->
            <?php if (!empty($product['huong_dan_su_dung'])): ?>

                <div class="detail-extra">
                    <h3>Hướng dẫn sử dụng</h3>

                    <p>
                        <?php echo nl2br(e($product['huong_dan_su_dung'])); ?>
                    </p>
                </div>

            <?php endif; ?>

            
<!-- FORM MUA HÀNG -->
<form
    method="POST"
    action="cart.php"
    class="detail-cart-form"
>

    <input
        type="hidden"
        name="csrf_token"
        value="<?php echo e($_SESSION['csrf_cart']); ?>"
    >

    <input
        type="hidden"
        name="san_pham_id"
        value="<?php echo (int)$product['id']; ?>"
    >

    <div class="detail-quantity">
        <label for="so_luong">Số lượng:</label>

        <input
            type="number"
            name="so_luong"
            id="so_luong"
            min="1"
            max="<?php echo $soLuongTon; ?>"
            value="1"
            required
            <?php echo $soLuongTon <= 0 ? 'disabled' : ''; ?>
        >
    </div>

    
<div class="detail-action-buttons">

    <button
        type="submit"
        name="action"
        value="add"
        class="detail-add-cart"
        <?php echo $soLuongTon <= 0 ? 'disabled' : ''; ?>
    >
        Thêm vào giỏ hàng
    </button>

    <button
        type="submit"
        name="action"
        value="buy_now"
        class="detail-buy-now"
        <?php echo $soLuongTon <= 0 ? 'disabled' : ''; ?>
    >
        Mua ngay
    </button>

</div>


</form>


            <!-- Quay lại danh sách sản phẩm -->
            <a href="san_pham.php" class="back-products">
                ← Tiếp tục xem sản phẩm
            </a>

        </div>

    </section>

</main>

</body>
</html>
