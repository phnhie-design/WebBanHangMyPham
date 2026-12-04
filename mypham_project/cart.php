
<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/includes/db.php';

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

if (!isset($_SESSION['gio_hang'])) {
    $_SESSION['gio_hang'] = [];
}

if (!isset($_SESSION['csrf_cart'])) {
    $_SESSION['csrf_cart'] = bin2hex(random_bytes(32));
}

$thong_bao = $_SESSION['cart_flash'] ?? '';
unset($_SESSION['cart_flash']);

$loi = '';

function redirect_cart() {
    header("Location: cart.php");
    exit;
}

// ============================================
// 1. XỬ LÝ THÊM SẢN PHẨM
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf_token']) ||
        !hash_equals($_SESSION['csrf_cart'], $_POST['csrf_token'])) {

        $loi = "Yêu cầu không hợp lệ. Vui lòng thử lại.";

    } else {

        $action = $_POST['action'] ?? '';

        // --------------------------------------
        // THÊM VÀO GIỎ
        // --------------------------------------
        
// --------------------------------------
// MUA NGAY - CHUYEN THANG DEN THANH TOAN
// --------------------------------------
if ($action === 'buy_now') {

    $san_pham_id = (int)($_POST['san_pham_id'] ?? 0);
    $so_luong = (int)($_POST['so_luong'] ?? 1);

    if ($san_pham_id <= 0 || $so_luong <= 0) {
        $_SESSION['cart_flash'] = "Thông tin sản phẩm không hợp lệ.";
        redirect_cart();
    }

    $stmt = $conn->prepare("
        SELECT id, ten_san_pham, so_luong, trang_thai
        FROM san_pham
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->bind_param("i", $san_pham_id);
    $stmt->execute();

    $sp = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$sp || $sp['trang_thai'] !== 'dang_ban') {
        $_SESSION['cart_flash'] = "Sản phẩm không tồn tại hoặc đã ngừng bán.";
        redirect_cart();
    }

    if ((int)$sp['so_luong'] < $so_luong) {
        $_SESSION['cart_flash'] = "Sản phẩm không đủ số lượng trong kho.";
        redirect_cart();
    }

    // Mua ngay chi mua san pham vua chon
    $_SESSION['gio_hang'] = [
        $san_pham_id => $so_luong
    ];

    // Chuyen thang den trang thanh toan
    header("Location: checkout.php");
    exit;
}

// --------------------------------------
// THÊM VÀO GIỎ HÀNG
// --------------------------------------
if ($action === 'add') {

    $san_pham_id = (int)($_POST['san_pham_id'] ?? 0);
    $so_luong = (int)($_POST['so_luong'] ?? 1);

    if ($san_pham_id <= 0 || $so_luong <= 0) {
        $_SESSION['cart_flash'] = "Thông tin sản phẩm không hợp lệ.";
        redirect_cart();
    }

    $stmt = $conn->prepare("
        SELECT id, ten_san_pham, so_luong, trang_thai
        FROM san_pham
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->bind_param("i", $san_pham_id);
    $stmt->execute();

    $sp = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$sp || $sp['trang_thai'] !== 'dang_ban') {
        $_SESSION['cart_flash'] = "Sản phẩm không tồn tại hoặc đã ngừng bán.";
        redirect_cart();
    }

    if ((int)$sp['so_luong'] <= 0) {
        $_SESSION['cart_flash'] = "Sản phẩm đã hết hàng.";
        redirect_cart();
    }

    $so_luong_hien_tai =
        (int)($_SESSION['gio_hang'][$san_pham_id] ?? 0);

    $so_luong_moi = $so_luong_hien_tai + $so_luong;

    if ($so_luong_moi > (int)$sp['so_luong']) {
        $_SESSION['cart_flash'] =
            "Số lượng vượt quá tồn kho. Hiện còn " .
            $sp['so_luong'] . " sản phẩm.";

        redirect_cart();
    }

    $_SESSION['gio_hang'][$san_pham_id] = $so_luong_moi;

    $_SESSION['cart_flash'] =
        "Đã thêm " . $sp['ten_san_pham'] . " vào giỏ hàng.";

    redirect_cart();
}


            $san_pham_id = (int)($_POST['san_pham_id'] ?? 0);
            $so_luong = (int)($_POST['so_luong'] ?? 1);

            if ($san_pham_id <= 0 || $so_luong <= 0) {

                $_SESSION['cart_flash'] = "Thông tin sản phẩm không hợp lệ.";
                redirect_cart();

            }

            $stmt = $conn->prepare(
                "SELECT id, ten_san_pham, so_luong, trang_thai
                 FROM san_pham
                 WHERE id = ?
                 LIMIT 1"
            );

            $stmt->bind_param("i", $san_pham_id);
            $stmt->execute();

            $result = $stmt->get_result();
            $sp = $result->fetch_assoc();

            $stmt->close();

            if (!$sp || $sp['trang_thai'] !== 'dang_ban') {

                $_SESSION['cart_flash'] = "Sản phẩm không tồn tại hoặc đã ngừng bán.";
                redirect_cart();

            }

            if ((int)$sp['so_luong'] <= 0) {

                $_SESSION['cart_flash'] = "Sản phẩm đã hết hàng.";
                redirect_cart();

            }

            $so_luong_hien_tai = (int)($_SESSION['gio_hang'][$san_pham_id] ?? 0);
            $so_luong_moi = $so_luong_hien_tai + $so_luong;

            if ($so_luong_moi > (int)$sp['so_luong']) {

                $_SESSION['cart_flash'] =
                    "Số lượng vượt quá tồn kho. Hiện còn ".$sp['so_luong']." sản phẩm.";

                redirect_cart();

            }

            $_SESSION['gio_hang'][$san_pham_id] = $so_luong_moi;

            $_SESSION['cart_flash'] =
                "Đã thêm ".$sp['ten_san_pham']." vào giỏ hàng.";

            redirect_cart();
        }

        // --------------------------------------
        // CẬP NHẬT GIỎ
        // --------------------------------------
        if ($action === 'update') {

            $quantities = $_POST['quantities'] ?? [];

            foreach ($quantities as $id => $qty) {

                $id = (int)$id;
                $qty = (int)$qty;

                if ($id <= 0) {
                    continue;
                }

                if ($qty <= 0) {
                    unset($_SESSION['gio_hang'][$id]);
                    continue;
                }

                $stmt = $conn->prepare(
                    "SELECT so_luong, trang_thai
                     FROM san_pham
                     WHERE id = ?
                     LIMIT 1"
                );

                $stmt->bind_param("i", $id);
                $stmt->execute();

                $result = $stmt->get_result();
                $sp = $result->fetch_assoc();

                $stmt->close();

                if (!$sp || $sp['trang_thai'] !== 'dang_ban') {
                    unset($_SESSION['gio_hang'][$id]);
                    continue;
                }

                $ton_kho = (int)$sp['so_luong'];

                if ($ton_kho <= 0) {
                    unset($_SESSION['gio_hang'][$id]);
                    continue;
                }

                $_SESSION['gio_hang'][$id] = min($qty, $ton_kho);
            }

            $_SESSION['cart_flash'] = "Giỏ hàng đã được cập nhật.";
            redirect_cart();
        }

        // --------------------------------------
        // XÓA SẢN PHẨM
        // --------------------------------------
        if ($action === 'remove') {

            $id = (int)($_POST['san_pham_id'] ?? 0);

            if ($id > 0 && isset($_SESSION['gio_hang'][$id])) {

                unset($_SESSION['gio_hang'][$id]);

                $_SESSION['cart_flash'] =
                    "Đã xóa sản phẩm khỏi giỏ hàng.";
            }

            redirect_cart();
        }

        // --------------------------------------
        // XÓA TOÀN BỘ GIỎ
        // --------------------------------------
        if ($action === 'clear') {

            $_SESSION['gio_hang'] = [];

            $_SESSION['cart_flash'] =
                "Đã xóa toàn bộ giỏ hàng.";

            redirect_cart();
        }
    }


// ============================================
// 2. LẤY SẢN PHẨM TRONG GIỎ
// ============================================
$gio_hang = $_SESSION['gio_hang'];
$san_pham_list = [];
$tong_tien = 0;

if (!empty($gio_hang)) {

    $ids = array_map('intval', array_keys($gio_hang));
    $ids = array_filter($ids, function($id) {
        return $id > 0;
    });

    if (!empty($ids)) {

        $id_string = implode(',', $ids);

        $sql = "
            SELECT id, ten_san_pham, gia,
                   so_luong, hinh_anh, trang_thai
            FROM san_pham
            WHERE id IN ($id_string)
        ";

        $result = $conn->query($sql);

        if ($result) {

            while ($sp = $result->fetch_assoc()) {

                $id = (int)$sp['id'];
                $so_luong_gio = (int)($gio_hang[$id] ?? 0);
                $ton_kho = (int)$sp['so_luong'];

                // Nếu sản phẩm đã ngừng bán hoặc hết hàng
                if ($sp['trang_thai'] !== 'dang_ban'
                    || $ton_kho <= 0) {

                    unset($_SESSION['gio_hang'][$id]);
                    continue;
                }

                // Giới hạn số lượng theo tồn kho
                if ($so_luong_gio > $ton_kho) {
                    $so_luong_gio = $ton_kho;
                    $_SESSION['gio_hang'][$id] = $ton_kho;
                }

                $sp['so_luong_gio'] = $so_luong_gio;
                $sp['thanh_tien'] =
                    (float)$sp['gia'] * $so_luong_gio;

                $tong_tien += $sp['thanh_tien'];

                $san_pham_list[] = $sp;
            }
        }
    }
}

$so_sp_gio = array_sum($_SESSION['gio_hang']);
?>

<!DOCTYPE html>
<html lang="vi">

<head>

<meta charset="UTF-8">

<meta name="viewport"
      content="width=device-width, initial-scale=1">

<title>Giỏ hàng - LUMI BEAUTY</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet">

<style>

body {
    background:#fff8fb;
    font-family:Arial,sans-serif;
    color:#333;
}

.header {
    background:white;
    padding:20px 0;
    border-bottom:1px solid #f1dce5;
}

.logo {
    color:#a83263;
    font-size:27px;
    font-weight:bold;
    text-decoration:none;
}

.cart-card {
    background:white;
    border:1px solid #f1dce5;
    border-radius:15px;
    padding:20px;
    margin-bottom:20px;
}

.cart-img {
    width:100px;
    height:100px;
    object-fit:cover;
    background:#fff0f6;
    border-radius:10px;
}

.btn-lumi {
    background:#a83263;
    color:white;
    border:none;
}

.btn-lumi:hover {
    background:#85254c;
    color:white;
}

.btn-outline-lumi {
    color:#a83263;
    border:1px solid #a83263;
}

.btn-outline-lumi:hover {
    background:#a83263;
    color:white;
}

.total {
    color:#a83263;
    font-size:24px;
    font-weight:bold;
}

.empty-box {
    background:white;
    border:1px solid #f1dce5;
    border-radius:15px;
    padding:50px 20px;
    text-align:center;
}

footer {
    background:#a83263;
    color:white;
    padding:25px;
    margin-top:50px;
    text-align:center;
}

</style>

</head>

<body>

<!-- HEADER -->
<header class="header">

<div class="container">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

<a href="index.php" class="logo">
LUMI BEAUTY
</a>

<div class="d-flex gap-2 flex-wrap">

<a href="index.php"
   class="btn btn-outline-lumi btn-sm">
Trang chủ
</a>

<a href="pages/products.php"
   class="btn btn-outline-lumi btn-sm">
Mua sắm
</a>

<?php if (isset($_SESSION['nguoi_dung_id'])): ?>

<a href="my_orders.php"
   class="btn btn-outline-lumi btn-sm">
Đơn hàng
</a>

<a href="profile.php"
   class="btn btn-outline-lumi btn-sm">
Tài khoản
</a>

<?php else: ?>

<a href="login.php"
   class="btn btn-outline-lumi btn-sm">
Đăng nhập
</a>

<?php endif; ?>

</div>

</div>

</div>

</header>

<!-- MAIN -->
<main class="container py-5">

<h2 class="mb-2" style="color:#a83263;font-weight:bold">
Giỏ hàng của bạn
</h2>

<p class="text-muted mb-4">
Kiểm tra sản phẩm và số lượng trước khi đặt hàng.
</p>

<?php if ($thong_bao !== ''): ?>

<div class="alert alert-success">
<?= e($thong_bao) ?>
</div>

<?php endif; ?>

<?php if ($loi !== ''): ?>

<div class="alert alert-danger">
<?= e($loi) ?>
</div>

<?php endif; ?>

<!-- GIỎ TRỐNG -->
<?php if (empty($san_pham_list)): ?>

<div class="empty-box">

<h4 class="text-secondary">
Giỏ hàng của bạn đang trống
</h4>

<p class="text-muted mt-3">
Hãy chọn những sản phẩm yêu thích tại LUMI BEAUTY.
</p>

<a href="pages/products.php"
   class="btn btn-lumi mt-2">
Mua sắm ngay
</a>

</div>

<?php else: ?>

<form method="POST" action="cart.php">

<input type="hidden" name="csrf_token"
       value="<?= e($_SESSION['csrf_cart']) ?>">

<input type="hidden" name="action" value="update">

<!-- SẢN PHẨM -->
<?php foreach ($san_pham_list as $sp): ?>

<div class="cart-card">

<div class="row align-items-center g-3">

<div class="col-4 col-md-2">

<?php if (!empty($sp['hinh_anh'])): ?>

<img src="assets/images/<?= e($sp['hinh_anh']) ?>"
     class="cart-img"
     alt="<?= e($sp['ten_san_pham']) ?>"
     onerror="this.onerror=null;this.src='assets/images/no-image.png';">

<?php else: ?>

<div class="cart-img d-flex align-items-center justify-content-center text-muted">
Không có ảnh
</div>

<?php endif; ?>

</div>

<div class="col-8 col-md-4">

<h6 class="fw-bold" style="color:#a83263">
<?= e($sp['ten_san_pham']) ?>
</h6>

<p class="mb-1">
Giá:
<?= number_format((float)$sp['gia'],0,',','.') ?> đ
</p>

<p class="text-muted small mb-0">
Kho: <?= (int)$sp['so_luong'] ?>
</p>

</div>

<div class="col-6 col-md-2">

<label class="form-label small">
Số lượng
</label>

<input type="number"
       name="quantities[<?= (int)$sp['id'] ?>]"
       class="form-control"
       min="1"
       max="<?= (int)$sp['so_luong'] ?>"
       value="<?= (int)$sp['so_luong_gio'] ?>">

</div>

<div class="col-6 col-md-2">

<strong>
<?= number_format((float)$sp['thanh_tien'],0,',','.') ?> đ
</strong>

</div>

<div class="col-12 col-md-2">

<button type="submit"
        form="remove_<?= (int)$sp['id'] ?>"
        class="btn btn-outline-danger btn-sm w-100">
Xóa
</button>

</div>

</div>

</div>

<?php endforeach; ?>

<!-- CẬP NHẬT -->
<div class="d-flex justify-content-between flex-wrap gap-2 mb-4">

<button type="submit"
        class="btn btn-outline-lumi">
Cập nhật giỏ hàng
</button>

<a href="pages/products.php"
   class="btn btn-outline-lumi">
Tiếp tục mua sắm
</a>

</div>

</form>

<!-- FORM XÓA RIÊNG -->
<?php foreach ($san_pham_list as $sp): ?>

<form method="POST"
      action="cart.php"
      id="remove_<?= (int)$sp['id'] ?>"
      class="d-none">

<input type="hidden"
       name="csrf_token"
       value="<?= e($_SESSION['csrf_cart']) ?>">

<input type="hidden"
       name="action"
       value="remove">

<input type="hidden"
       name="san_pham_id"
       value="<?= (int)$sp['id'] ?>">

</form>

<?php endforeach; ?>

<!-- TỔNG TIỀN -->
<div class="cart-card">

<div class="row align-items-center">

<div class="col-md-6">

<strong>
Tổng sản phẩm:
<?= (int)$so_sp_gio ?>
</strong>

</div>

<div class="col-md-6 text-md-end">

<div class="total">
Tổng tiền:
<?= number_format($tong_tien,0,',','.') ?> đ
</div>

<p class="text-muted small">
Tổng tiền tạm tính, chưa bao gồm các khoản phí nếu có.
</p>

<a href="checkout.php"
   class="btn btn-lumi btn-lg">
Tiến hành đặt hàng
</a>

</div>

</div>

</div>

<!-- XÓA TOÀN BỘ -->
<form method="POST"
      action="cart.php"
      onsubmit="return confirm('Bạn có chắc muốn xóa toàn bộ giỏ hàng?');">

<input type="hidden"
       name="csrf_token"
       value="<?= e($_SESSION['csrf_cart']) ?>">

<input type="hidden"
       name="action"
       value="clear">

<button type="submit"
        class="btn btn-outline-danger">
Xóa toàn bộ giỏ hàng
</button>

</form>

<?php endif; ?>

</main>

<footer>

<h5>LUMI BEAUTY</h5>

<p class="mb-0">
Chăm sóc sắc đẹp - Tỏa sáng mỗi ngày
</p>

</footer>

</body>
</html>
