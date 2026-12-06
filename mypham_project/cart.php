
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

    if (
    !isset($_POST['csrf_token']) ||
    !is_string($_POST['csrf_token']) ||
    !hash_equals($_SESSION['csrf_cart'], $_POST['csrf_token'])
) {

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


:root {
    --lumi-pink: #b64b78;
    --lumi-wine: #792b4c;
    --lumi-light: #fff0f5;
    --lumi-cream: #fffafd;
    --lumi-border: #f1dce5;
    --lumi-text: #40313a;
    --lumi-muted: #93828b;
}

* {
    box-sizing: border-box;
}

body {
    background:
        radial-gradient(circle at 10% 5%, #ffeaf2, transparent 30%),
        linear-gradient(135deg, #fffafd, #fff5f8);
    font-family: "Segoe UI", Arial, sans-serif;
    color: var(--lumi-text);
}

/* HEADER */
.header {
    background: rgba(255,255,255,.94);
    padding: 19px 0;
    border-bottom: 1px solid var(--lumi-border);
    box-shadow: 0 4px 20px rgba(121,43,76,.045);
}

.logo {
    color: var(--lumi-wine);
    font-family: Georgia, serif;
    font-size: 29px;
    font-weight: bold;
    letter-spacing: 2px;
    text-decoration: none;
}

.header .btn {
    border-radius: 25px;
    padding: 8px 17px;
    font-weight: 600;
}

/* TIÊU ĐỀ GIỎ HÀNG */
main.container {
    max-width: 1250px;
    padding-top: 48px !important;
    padding-bottom: 55px !important;
}

main h2 {
    color: var(--lumi-wine) !important;
    font-family: Georgia, serif;
    font-size: 35px;
    font-weight: 700;
    letter-spacing: .3px;
}

main > p {
    color: var(--lumi-muted);
    font-size: 15px;
    margin-bottom: 30px !important;
}

/* THẺ SẢN PHẨM */
.cart-card {
    background: rgba(255,255,255,.96);
    border: 1px solid var(--lumi-border);
    border-radius: 20px;
    padding: 23px;
    margin-bottom: 19px;
    box-shadow: 0 7px 24px rgba(121,43,76,.045);
    transition: transform .25s, box-shadow .25s;
}

.cart-card:hover {
    transform: translateY(-3px);
    box-shadow: 0 13px 30px rgba(121,43,76,.09);
}

/* ẢNH SẢN PHẨM */
.cart-img {
    width: 112px;
    height: 112px;
    object-fit: cover;
    background: var(--lumi-light);
    border: 1px solid #f8e5ed;
    border-radius: 16px;
    display: block;
}

/* TÊN VÀ GIÁ */
.cart-card h6 {
    color: var(--lumi-wine) !important;
    font-size: 17px;
    font-weight: 700;
    margin-bottom: 10px;
}

.cart-card p {
    font-size: 14px;
    color: #66545e;
}

.cart-card .text-muted {
    color: var(--lumi-muted) !important;
}

/* Ô SỐ LƯỢNG */
.cart-card input[type="number"] {
    border: 1px solid var(--lumi-border);
    border-radius: 11px;
    padding: 11px 12px;
    font-weight: 600;
    color: var(--lumi-wine);
    background: #fffafd;
    min-height: 45px;
}

.cart-card input[type="number"]:focus {
    border-color: var(--lumi-pink);
    box-shadow: 0 0 0 4px rgba(182,75,120,.12);
    outline: none;
}

/* THÀNH TIỀN */
.cart-card strong {
    color: var(--lumi-wine);
    font-size: 16px;
}

/* NÚT LUMI */
.btn-lumi {
    background: linear-gradient(135deg, #c65d89, #873052);
    color: white;
    border: none;
    border-radius: 12px;
    padding: 11px 20px;
    font-weight: 700;
    transition: .2s;
}

.btn-lumi:hover {
    background: linear-gradient(135deg, #a83d6b, #722b49);
    color: white;
    transform: translateY(-2px);
}

.btn-outline-lumi {
    color: var(--lumi-wine);
    border: 1px solid #c77a99;
    border-radius: 11px;
    padding: 10px 18px;
    font-weight: 600;
    background: white;
}

.btn-outline-lumi:hover {
    background: var(--lumi-wine);
    color: white;
    border-color: var(--lumi-wine);
}

/* NÚT XÓA */
.btn-outline-danger {
    border-radius: 11px;
    padding: 9px 15px;
    font-weight: 600;
}

/* TỔNG TIỀN */
.cart-card .total {
    color: var(--lumi-wine);
    font-family: Georgia, serif;
    font-size: 29px;
    font-weight: bold;
    margin-bottom: 8px;
}

.cart-card .btn-lg {
    padding: 13px 27px;
    font-size: 16px;
}

/* KHU VỰC GIỎ TRỐNG */
.empty-box {
    background: rgba(255,255,255,.95);
    border: 1px solid var(--lumi-border);
    border-radius: 23px;
    padding: 65px 20px;
    text-align: center;
    box-shadow: 0 10px 30px rgba(121,43,76,.05);
}

.empty-box h4 {
    color: var(--lumi-wine) !important;
    font-family: Georgia, serif;
    font-weight: bold;
}

/* THÔNG BÁO */
.alert {
    border-radius: 13px;
    border: none;
    padding: 14px 18px;
}

/* FOOTER */
footer {
    background: linear-gradient(120deg, #873052, #b64b78);
    color: white;
    padding: 32px 20px;
    margin-top: 45px;
    text-align: center;
}

footer h5 {
    font-family: Georgia, serif;
    font-size: 23px;
    font-weight: bold;
    letter-spacing: 2px;
}

/* MOBILE */
@media (max-width: 767px) {
    main.container {
        padding-top: 30px !important;
    }

    main h2 {
        font-size: 28px;
    }

    .cart-card {
        padding: 15px;
        border-radius: 16px;
    }

    .cart-img {
        width: 90px;
        height: 90px;
    }

    .cart-card .total {
        font-size: 24px;
    }

    .cart-card .text-md-end {
        text-align: left !important;
        margin-top: 15px;
    }

    .cart-card .btn-lg {
        width: 100%;
    }

    .logo {
        font-size: 24px;
    }
}

</style>

</head>

<body>

<!-- HEADER -->
<?php include __DIR__ . '/includes/header.php'; ?>
<!-- MAIN -->
<main class="container py-5">

<div class="mb-4">
    <span class="text-uppercase small fw-bold"
          style="color:#b64b78;letter-spacing:3px">
        LUMI BEAUTY COLLECTION
    </span>

    <h2 class="mb-2 mt-2">
        Giỏ hàng của bạn
    </h2>

    <p class="text-muted mb-0">
        Những lựa chọn làm đẹp đang chờ bạn.
    </p>
</div>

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

<a href="san_pham.php"
   class="btn btn-lumi mt-2">
Mua sắm ngay
</a>

</div>

<?php else: ?>

<form method="POST" action="cart.php" id="cartUpdateForm">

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
       class="form-control quantity-input"
       min="1"
       max="<?= (int)$sp['so_luong'] ?>"
       value="<?= (int)$sp['so_luong_gio'] ?>"
       data-price="<?= (float)$sp['gia'] ?>">

</div>

<div class="col-6 col-md-2">

<strong
    class="line-total"
    data-price="<?= (float)$sp['gia'] ?>"
>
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

<a href="san_pham.php"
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
    <span id="totalItems"><?= (int)$so_sp_gio ?></span>
</strong>

</div>

<div class="col-md-6 text-md-end">

<div class="total">
    Tổng tiền:
    <span id="grandTotal">
        <?= number_format($tong_tien,0,',','.') ?> đ
    </span>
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
<script>

document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('cartUpdateForm');

    if (!form) return;

    const inputs = form.querySelectorAll('.quantity-input');
    const grandTotal = document.getElementById('grandTotal');
    const totalItems = document.getElementById('totalItems');

    // Định dạng tiền Việt Nam
    function formatMoney(number) {
        return new Intl.NumberFormat('vi-VN').format(number) + ' đ';
    }

    // Tính lại thành tiền và tổng tiền
    function calculateCart() {

        let total = 0;
        let count = 0;

        inputs.forEach(function (input) {

            const price = Number(input.dataset.price) || 0;
            const quantity = Math.max(0, Number(input.value) || 0);

            const lineTotal = price * quantity;

            const card = input.closest('.cart-card');
            const lineElement = card.querySelector('.line-total');

            if (lineElement) {
                lineElement.textContent = formatMoney(lineTotal);
            }

            total += lineTotal;
            count += quantity;
        });

        if (grandTotal) {
            grandTotal.textContent = formatMoney(total);
        }

        if (totalItems) {
            totalItems.textContent = count;
        }
    }

    // Thay đổi số lượng thì tính tiền ngay
    inputs.forEach(function (input) {

        input.addEventListener('input', function () {
            calculateCart();
        });

        // Khi nhập xong và rời khỏi ô số lượng
        input.addEventListener('change', function () {

            let quantity = Number(input.value);
            const max = Number(input.max);

            if (!Number.isFinite(quantity) || quantity < 1) {
                quantity = 1;
            }

            if (max > 0 && quantity > max) {
                quantity = max;
            }

            input.value = quantity;

            calculateCart();

            // Tự động gửi số lượng mới lên PHP để lưu
            form.requestSubmit();
        });

    });

});

</script>
</body>
</html>
