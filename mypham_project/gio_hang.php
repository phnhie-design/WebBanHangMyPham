
<?php
session_start();
require_once __DIR__ . '/includes/db.php';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function formatPrice($price) {
    return number_format((float)$price, 0, ',', '.') . 'đ';
}

if (!isset($_SESSION['gio_hang']) || !is_array($_SESSION['gio_hang'])) {
    $_SESSION['gio_hang'] = [];
}

$thongBao = '';
$loaiThongBao = '';

// Tạo mã bảo vệ form
if (empty($_SESSION['csrf_gio_hang'])) {
    $_SESSION['csrf_gio_hang'] = bin2hex(random_bytes(32));
}

// Xử lý cập nhật hoặc xóa sản phẩm
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_gio_hang'], $csrf)) {
        $thongBao = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
        $loaiThongBao = 'error';
    } else {
        $action = $_POST['action'] ?? '';
        $productId = filter_input(INPUT_POST, 'san_pham_id', FILTER_VALIDATE_INT);

        if ($action === 'xoa' && $productId) {
            unset($_SESSION['gio_hang'][$productId]);

            $thongBao = 'Đã xóa sản phẩm khỏi giỏ hàng.';
            $loaiThongBao = 'success';

        } elseif ($action === 'cap_nhat' && $productId) {
            $quantity = filter_input(INPUT_POST, 'so_luong', FILTER_VALIDATE_INT);

            if (!$quantity || $quantity < 1) {
                $thongBao = 'Số lượng không hợp lệ.';
                $loaiThongBao = 'error';
            } else {
                $stmt = $conn->prepare(
                    "SELECT so_luong, trang_thai
                     FROM san_pham
                     WHERE id = ?
                     LIMIT 1"
                );
                $stmt->bind_param("i", $productId);
                $stmt->execute();
                $productCheck = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (
                    !$productCheck ||
                    $productCheck['trang_thai'] !== 'dang_ban'
                ) {
                    unset($_SESSION['gio_hang'][$productId]);
                    $thongBao = 'Sản phẩm không còn kinh doanh và đã được xóa khỏi giỏ.';
                    $loaiThongBao = 'error';

                } elseif ($quantity > (int)$productCheck['so_luong']) {
                    $thongBao = 'Số lượng vượt quá hàng tồn kho. Hiện chỉ còn '
                        . (int)$productCheck['so_luong'] . ' sản phẩm.';
                    $loaiThongBao = 'error';

                } else {
                    $_SESSION['gio_hang'][$productId] = $quantity;
                    $thongBao = 'Đã cập nhật số lượng sản phẩm.';
                    $loaiThongBao = 'success';
                }
            }
        }
    }
}

// Lấy thông tin sản phẩm trong giỏ
$cartItems = [];
$totalAmount = 0;
$totalQuantity = 0;

foreach ($_SESSION['gio_hang'] as $id => $quantity) {
    $id = (int)$id;
    $quantity = (int)$quantity;

    if ($id <= 0 || $quantity <= 0) {
        unset($_SESSION['gio_hang'][$id]);
        continue;
    }

    $stmt = $conn->prepare(
        "SELECT id, ten_san_pham, gia, so_luong,
                hinh_anh, trang_thai
         FROM san_pham
         WHERE id = ?
         LIMIT 1"
    );

    $stmt->bind_param("i", $id);
    $stmt->execute();
    $product = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$product || $product['trang_thai'] !== 'dang_ban') {
        unset($_SESSION['gio_hang'][$id]);
        continue;
    }

    // Không để số lượng giỏ vượt quá tồn kho
    if ($quantity > (int)$product['so_luong']) {
        $quantity = (int)$product['so_luong'];

        if ($quantity > 0) {
            $_SESSION['gio_hang'][$id] = $quantity;
        } else {
            unset($_SESSION['gio_hang'][$id]);
            continue;
        }
    }

    $product['so_luong_chon'] = $quantity;
    $product['thanh_tien'] = (float)$product['gia'] * $quantity;

    $cartItems[] = $product;
    $totalAmount += $product['thanh_tien'];
    $totalQuantity += $quantity;
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Giỏ hàng | LUMI BEAUTY</title>

    <link rel="stylesheet" href="assets/css/san_pham.css">
    <link rel="stylesheet" href="assets/css/gio_hang.css">
</head>
<body>

<?php include __DIR__ . '/includes/header.php'; ?>

<main class="cart-container">

    <div class="cart-breadcrumb">
        <a href="index.php">Trang chủ</a>
        <span>/</span>
        <strong>Giỏ hàng</strong>
    </div>

    <h1>GIỎ HÀNG CỦA BẠN</h1>
    <p class="cart-subtitle">
        Kiểm tra sản phẩm trước khi tiếp tục mua sắm
    </p>

    <?php if ($thongBao !== ''): ?>
        <div class="cart-alert <?php echo e($loaiThongBao); ?>">
            <?php echo e($thongBao); ?>
        </div>
    <?php endif; ?>

    <?php if (count($cartItems) > 0): ?>

        <div class="cart-layout">

            <section class="cart-products">

                <div class="cart-table-heading">
                    <span>Sản phẩm</span>
                    <span>Đơn giá</span>
                    <span>Số lượng</span>
                    <span>Thành tiền</span>
                </div>

                <?php foreach ($cartItems as $item): ?>

                    <?php
                    $imageName = basename($item['hinh_anh'] ?? '');
                    $imagePath = 'assets/images/' . $imageName;
                    ?>

                    <article class="cart-item">

                        <div class="cart-product-info">
                            <a href="chi_tiet_san_pham.php?id=<?php echo (int)$item['id']; ?>"
                               class="cart-product-image">

                                <?php if ($imageName !== ''): ?>
                                    <img
                                        src="<?php echo e($imagePath); ?>"
                                        alt="<?php echo e($item['ten_san_pham']); ?>"
                                        onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                    >
                                    <span class="cart-no-image" style="display:none;">
                                        Chưa có ảnh
                                    </span>
                                <?php else: ?>
                                    <span class="cart-no-image">Chưa có ảnh</span>
                                <?php endif; ?>

                            </a>

                            <div>
                                <h3>
                                    <a href="chi_tiet_san_pham.php?id=<?php echo (int)$item['id']; ?>">
                                        <?php echo e($item['ten_san_pham']); ?>
                                    </a>
                                </h3>

                                <p>
                                    Còn <?php echo (int)$item['so_luong']; ?> sản phẩm
                                    trong kho
                                </p>

                                <form method="POST" class="remove-form">
                                    <input type="hidden" name="csrf_token"
                                           value="<?php echo e($_SESSION['csrf_gio_hang']); ?>">
                                    <input type="hidden" name="san_pham_id"
                                           value="<?php echo (int)$item['id']; ?>">
                                    <input type="hidden" name="action" value="xoa">

                                    <button type="submit" class="remove-button">
                                        Xóa
                                    </button>
                                </form>
                            </div>
                        </div>

                        <div class="cart-unit-price">
                            <?php echo formatPrice($item['gia']); ?>
                        </div>

                        <div class="cart-quantity">
                            <form method="POST" class="quantity-form">
                                <input type="hidden" name="csrf_token"
                                       value="<?php echo e($_SESSION['csrf_gio_hang']); ?>">
                                <input type="hidden" name="san_pham_id"
                                       value="<?php echo (int)$item['id']; ?>">
                                <input type="hidden" name="action" value="cap_nhat">

                                <input
                                    type="number"
                                    name="so_luong"
                                    value="<?php echo (int)$item['so_luong_chon']; ?>"
                                    min="1"
                                    max="<?php echo (int)$item['so_luong']; ?>"
                                    aria-label="Số lượng sản phẩm"
                                    required
                                >

                                <button type="submit">Cập nhật</button>
                            </form>
                        </div>

                        <div class="cart-line-total">
                            <?php echo formatPrice($item['thanh_tien']); ?>
                        </div>

                    </article>

                <?php endforeach; ?>

                <a href="san_pham.php" class="continue-shopping">
                    ← Tiếp tục mua sắm
                </a>

            </section>

            <aside class="cart-summary">
                <h2>TỔNG ĐƠN HÀNG</h2>

                <div class="summary-row">
                    <span>Số lượng sản phẩm</span>
                    <strong><?php echo $totalQuantity; ?></strong>
                </div>

                <div class="summary-row">
                    <span>Tạm tính</span>
                    <strong><?php echo formatPrice($totalAmount); ?></strong>
                </div>

                <div class="summary-row summary-total">
                    <span>Tổng cộng</span>
                    <strong><?php echo formatPrice($totalAmount); ?></strong>
                </div>

                <p class="summary-note">
                    Phí vận chuyển và khuyến mãi sẽ được tính ở bước thanh toán.
                </p>

                <a href="checkout.php" class="checkout-button">
                    Tiến hành thanh toán
                </a>

                <a href="san_pham.php" class="summary-back">
                    Tiếp tục mua sắm
                </a>
            </aside>

        </div>

    <?php else: ?>

        <section class="empty-cart">
            <div class="empty-cart-icon">♡</div>
            <h2>Giỏ hàng của bạn đang trống</h2>
            <p>Hãy khám phá các sản phẩm làm đẹp của LUMI BEAUTY nhé!</p>

            <a href="san_pham.php" class="checkout-button">
                Khám phá sản phẩm
            </a>
        </section>

    <?php endif; ?>

</main>

</body>
</html>
