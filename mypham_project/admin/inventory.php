
<?php
require_once __DIR__ . '/auth.php';
require_roles(['nhan_vien', 'quan_ly', 'quan_tri']);

require_once __DIR__ . '/../includes/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$loi = '';
$thong_bao = '';

/* =========================
   XỬ LÝ ĐIỀU CHỈNH KHO
========================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $csrfToken = isset($_POST['csrf_token']) && is_string($_POST['csrf_token'])
        ? $_POST['csrf_token']
        : '';

    if (
        $csrfToken === '' ||
        !isset($_SESSION['csrf_token']) ||
        !is_string($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $loi = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';

    } else {

        $action = isset($_POST['action']) && is_string($_POST['action'])
            ? $_POST['action']
            : '';

        if ($action === 'adjust_stock') {

            $id = isset($_POST['id']) && is_scalar($_POST['id'])
                ? filter_var($_POST['id'], FILTER_VALIDATE_INT)
                : false;

            $so_luong_moi = isset($_POST['so_luong_moi'])
                && is_scalar($_POST['so_luong_moi'])
                ? filter_var($_POST['so_luong_moi'], FILTER_VALIDATE_INT)
                : false;

            if (
                $id === false || $id <= 0 ||
                $so_luong_moi === false || $so_luong_moi < 0
            ) {
                $loi = 'Thông tin điều chỉnh kho không hợp lệ.';

            } else {

                $da_bat_dau_giao_dich = false;

                try {
                    // Bắt đầu giao dịch
                    $conn->begin_transaction();
                    $da_bat_dau_giao_dich = true;

                    // Khóa sản phẩm để tránh cập nhật đồng thời
                    $stmt = $conn->prepare(
                        "SELECT id, ten_san_pham, so_luong
                         FROM san_pham
                         WHERE id = ?
                         FOR UPDATE"
                    );

                    $stmt->bind_param("i", $id);
                    $stmt->execute();

                    $product = $stmt->get_result()->fetch_assoc();
                    $stmt->close();

                    if (!$product) {
                        throw new Exception('Không tìm thấy sản phẩm.');
                    }

                    // Lấy tồn kho cũ từ sản phẩm đã khóa
$so_luong_cu = (int)$product['so_luong'];

// Tính chênh lệch tăng hoặc giảm
$chenh_lech = $so_luong_moi - $so_luong_cu;

// Cập nhật tồn kho
$stmt = $conn->prepare(
    "UPDATE san_pham
     SET so_luong = ?
     WHERE id = ?"
);

$stmt->bind_param(
    "ii",
    $so_luong_moi,
    $id
);

$stmt->execute();
$stmt->close();

// Kiểm tra ghi chú
$ghi_chu = isset($_POST['ghi_chu']) && is_string($_POST['ghi_chu'])
    ? trim($_POST['ghi_chu'])
    : '';

if ($ghi_chu === '' || mb_strlen($ghi_chu, 'UTF-8') > 500) {
    throw new Exception('Vui lòng nhập lý do điều chỉnh, tối đa 500 ký tự.');
}

// Lấy số lượng cũ
$so_luong_cu = (int)$product['so_luong'];

// Tính chênh lệch
$chenh_lech = $so_luong_moi - $so_luong_cu;

// Cập nhật tồn kho
$stmt = $conn->prepare(
    "UPDATE san_pham
     SET so_luong = ?
     WHERE id = ?"
);

$stmt->bind_param("ii", $so_luong_moi, $id);
$stmt->execute();
$stmt->close();

// Lấy người thực hiện
$nguoi_thuc_hien_id = isset($_SESSION['nguoi_dung_id'])
    ? (int)$_SESSION['nguoi_dung_id']
    : null;

// Lưu lịch sử
$ten_san_pham = $product['ten_san_pham'];

$stmt = $conn->prepare(
    "INSERT INTO lich_su_kho (
        san_pham_id,
        ten_san_pham,
        so_luong_cu,
        so_luong_moi,
        chenh_lech,
        ghi_chu,
        nguoi_thuc_hien_id
    ) VALUES (?, ?, ?, ?, ?, ?, ?)"
);

$stmt->bind_param(
    "isiiisi",
    $id,
    $ten_san_pham,
    $so_luong_cu,
    $so_luong_moi,
    $chenh_lech,
    $ghi_chu,
    $nguoi_thuc_hien_id
);

$stmt->execute();
$stmt->close();

// Hoàn tất cả hai thao tác
$conn->commit();
$da_bat_dau_giao_dich = false;

header("Location: inventory.php?msg=updated");
exit;

                } catch (Throwable $ex) {

                    if ($da_bat_dau_giao_dich) {
                        $conn->rollback();
                    }

                    $loi = 'Không thể điều chỉnh tồn kho: ' . $ex->getMessage();
                }
            }
        }
    }
}

/* =========================
   THÔNG BÁO
========================= */
if (isset($_GET['msg']) && $_GET['msg'] === 'updated') {
    $thong_bao = 'Cập nhật tồn kho thành công.';
}

/* =========================
   TÌM KIẾM VÀ LỌC
========================= */
$keyword = isset($_GET['keyword']) && is_string($_GET['keyword'])
    ? trim($_GET['keyword'])
    : '';

$filter = isset($_GET['filter']) && is_string($_GET['filter'])
    ? $_GET['filter']
    : '';

$sql = "SELECT * FROM san_pham WHERE 1=1";

$params = [];
$types = '';

if ($keyword !== '') {

    $sql .= " AND ten_san_pham LIKE ?";

    $search = '%' . $keyword . '%';

    $params[] = $search;
    $types .= 's';
}

if ($filter === 'low') {
    $sql .= " AND so_luong > 0 AND so_luong <= 10";
}

if ($filter === 'out') {
    $sql .= " AND so_luong = 0";
}

$sql .= " ORDER BY so_luong ASC, id DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

$products = [];

while ($row = $result->fetch_assoc()) {
    $products[] = $row;
}

/* =========================
   THỐNG KÊ KHO
========================= */
$stats_result = $conn->query(
    "SELECT
        COUNT(*) AS tong_san_pham,
        COALESCE(SUM(so_luong), 0) AS tong_ton_kho,
        SUM(CASE WHEN so_luong = 0 THEN 1 ELSE 0 END) AS het_hang,
        SUM(CASE WHEN so_luong > 0 AND so_luong <= 10 THEN 1 ELSE 0 END) AS ton_thap
     FROM san_pham"
);

$stats = $stats_result
    ? $stats_result->fetch_assoc()
    : [
        'tong_san_pham' => 0,
        'tong_ton_kho' => 0,
        'het_hang' => 0,
        'ton_thap' => 0
    ];

$vai_tro = $_SESSION['vai_tro'] ?? '';

?>

<!DOCTYPE html>
<html lang="vi">

<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Quản lý kho hàng | LUMI BEAUTY</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
      rel="stylesheet">

<style>

body {
    background: #fff5f7;
    font-family: Arial, sans-serif;
}

.sidebar {
    min-height: 100vh;
    background: #8b1e3f;
    color: white;
    padding: 20px 15px;
}

.sidebar h4 {
    text-align: center;
    font-weight: bold;
    margin-bottom: 30px;
}

.sidebar a {
    display: block;
    color: white;
    text-decoration: none;
    padding: 12px;
    border-radius: 8px;
    margin-bottom: 8px;
}

.sidebar a:hover,
.sidebar a.active {
    background: #b83b60;
}

.main-content {
    padding: 30px;
}

.card {
    border: none;
    border-radius: 15px;
    box-shadow: 0 3px 12px rgba(0,0,0,0.06);
}

.stat-card {
    padding: 20px;
}

.stat-card h6 {
    color: #777;
}

.stat-card h3 {
    color: #8b1e3f;
    font-weight: bold;
}

.btn-pink {
    background: #8b1e3f;
    color: white;
}

.btn-pink:hover {
    background: #6e1531;
    color: white;
}

.table th {
    background: #f8e1e8;
    white-space: nowrap;
}

.table td {
    vertical-align: middle;
}

.form-control,
.form-select {
    border-radius: 8px;
}

.badge-stock {
    padding: 6px 10px;
    border-radius: 20px;
}

.stock-normal {
    background: #d4edda;
    color: #155724;
}

.stock-low {
    background: #fff3cd;
    color: #856404;
}

.stock-out {
    background: #f8d7da;
    color: #721c24;
}

@media(max-width:768px) {
    .sidebar {
        min-height: auto;
    }

    .main-content {
        padding: 15px;
    }
}

</style>

</head>

<body>

<div class="container-fluid">
<div class="row">

<!-- SIDEBAR -->
<div class="col-md-3 col-lg-2 sidebar">

    <h4>LUMI BEAUTY</h4>

    <a href="dashboard.php">Dashboard</a>
    <a href="customers.php">Quản lý khách hàng</a>
    <a href="products.php">Quản lý sản phẩm</a>

    <?php if (in_array($vai_tro, ['quan_ly', 'quan_tri'])): ?>
        <a href="categories.php">Quản lý danh mục</a>
    <?php endif; ?>

    <a href="orders.php">Quản lý đơn hàng</a>
    <a href="inventory.php" class="active">Quản lý kho hàng</a>

    <?php if (in_array($vai_tro, ['quan_ly', 'quan_tri'])): ?>
        <a href="promotions.php">Quản lý khuyến mãi</a>
        <a href="reports.php">Báo cáo thống kê</a>
    <?php endif; ?>

    <?php if ($vai_tro === 'quan_tri'): ?>
        <a href="accounts.php">Quản lý tài khoản</a>
    <?php endif; ?>

    <hr>

    <a href="logout.php">Đăng xuất</a>

</div>

<!-- MAIN -->
<div class="col-md-9 col-lg-10 main-content">

<h2 class="mb-4">Quản lý kho hàng</h2>

<?php if ($thong_bao !== ''): ?>
    <div class="alert alert-success">
        <?= h($thong_bao) ?>
    </div>
<?php endif; ?>

<?php if ($loi !== ''): ?>
    <div class="alert alert-danger">
        <?= h($loi) ?>
    </div>
<?php endif; ?>

<!-- THỐNG KÊ -->
<div class="row g-3 mb-4">

    <div class="col-md-3">
        <div class="card stat-card">
            <h6>Tổng sản phẩm</h6>
            <h3><?= (int)$stats['tong_san_pham'] ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card stat-card">
            <h6>Tổng tồn kho</h6>
            <h3><?= (int)$stats['tong_ton_kho'] ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card stat-card">
            <h6>Sản phẩm tồn thấp</h6>
            <h3><?= (int)$stats['ton_thap'] ?></h3>
        </div>
    </div>

    <div class="col-md-3">
        <div class="card stat-card">
            <h6>Sản phẩm hết hàng</h6>
            <h3><?= (int)$stats['het_hang'] ?></h3>
        </div>
    </div>

</div>

<!-- DANH SÁCH -->
<div class="card p-4">

    <h5 class="mb-3">Danh sách tồn kho</h5>

    <!-- TÌM KIẾM -->
    <form method="GET"
          class="row g-2 mb-3">

        <div class="col-md-5">

            <input type="text"
                   name="keyword"
                   class="form-control"
                   placeholder="Tìm tên sản phẩm..."
                   value="<?= h($keyword) ?>">

        </div>

        <div class="col-md-4">

            <select name="filter"
                    class="form-select">

                <option value="">-- Tất cả sản phẩm --</option>

                <option value="low"
                    <?= $filter === 'low' ? 'selected' : '' ?>>
                    Tồn kho thấp
                </option>

                <option value="out"
                    <?= $filter === 'out' ? 'selected' : '' ?>>
                    Hết hàng
                </option>

            </select>

        </div>

        <div class="col-md-3">

            <button type="submit"
                    class="btn btn-pink w-100">
                Tìm kiếm
            </button>

        </div>

    </form>

    <!-- TABLE -->
    <div class="table-responsive">

        <table class="table table-bordered table-hover">

            <thead>

            <tr>
                <th>ID</th>
                <th>Sản phẩm</th>
                <th>Giá</th>
                <th>Tồn kho</th>
                <th>Trạng thái kho</th>
                <th>Điều chỉnh</th>
            </tr>

            </thead>

            <tbody>

            <?php if (count($products) > 0): ?>

                <?php foreach ($products as $product): ?>

                    <?php
                    $stock = (int)$product['so_luong'];

                    if ($stock === 0) {
                        $stock_class = 'stock-out';
                        $stock_text = 'Hết hàng';
                    } elseif ($stock <= 10) {
                        $stock_class = 'stock-low';
                        $stock_text = 'Tồn thấp';
                    } else {
                        $stock_class = 'stock-normal';
                        $stock_text = 'Ổn định';
                    }
                    ?>

                    <tr>

                        <td>
                            <?= (int)$product['id'] ?>
                        </td>

                        <td>
                            <strong>
                                <?= h($product['ten_san_pham']) ?>
                            </strong>
                        </td>

                        <td>
                            <?= number_format(
                                (float)$product['gia'],
                                0,
                                ',',
                                '.'
                            ) ?> VNĐ
                        </td>

                        <td>

                            <strong>
                                <?= $stock ?>
                            </strong>

                        </td>

                        <td>

                            <span class="badge-stock <?= h($stock_class) ?>">

                                <?= h($stock_text) ?>

                            </span>

                        </td>

                        <td>

                            <button
    type="button"
    class="btn btn-warning btn-sm btn-adjust-stock"
    data-id="<?= (int)$product['id'] ?>"
    data-name="<?= h($product['ten_san_pham']) ?>"
    data-stock="<?= $stock ?>"
>
    Điều chỉnh
</button>

                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php else: ?>

                <tr>
                    <td colspan="6"
                        class="text-center">
                        Không tìm thấy sản phẩm.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

</div>
</div>
</div>

<!-- MODAL ĐIỀU CHỈNH -->
<div class="modal fade"
     id="stockModal"
     tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <div class="modal-header">

                <h5 class="modal-title">
                    Điều chỉnh tồn kho
                </h5>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal">
                </button>

            </div>

            <form method="POST">

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf_token"
                           value="<?= h($_SESSION['csrf_token']) ?>">

                    <input type="hidden"
                           name="action"
                           value="adjust_stock">

                    <input type="hidden"
                           name="id"
                           id="stock_product_id">

                    <div class="mb-3">

                        <label class="form-label">
                            Sản phẩm
                        </label>

                        <input type="text"
                               id="stock_product_name"
                               class="form-control"
                               readonly>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Số lượng hiện tại
                        </label>

                        <input type="number"
                               id="stock_current"
                               class="form-control"
                               readonly>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Số lượng tồn kho mới
                        </label>

                        <input type="number"
                               name="so_luong_moi"
                               id="stock_new"
                               class="form-control"
                               min="0"
                               required>

                    </div>

                    <div class="mb-3">
    <label class="form-label">
        Lý do điều chỉnh kho
    </label>

    <textarea
        name="ghi_chu"
        class="form-control"
        rows="3"
        maxlength="500"
        required
        placeholder="Ví dụ: Kiểm kê kho, hàng hư hỏng, nhập bổ sung..."
    ></textarea>
</div>

<div class="alert alert-info">
    <small>
        Nhập số lượng tồn kho thực tế sau khi kiểm kê.
        Đây là số lượng mới, không phải số lượng nhập thêm.
        Vui lòng ghi rõ lý do điều chỉnh.
    </small>
</div>/

                </div>

                <div class="modal-footer">

                    <button type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal">
                        Đóng
                    </button>

                    <button type="submit"
                            class="btn btn-pink">
                        Lưu điều chỉnh
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.querySelectorAll('.btn-adjust-stock').forEach(function(button) {

    button.addEventListener('click', function() {

        const id = this.dataset.id;
        const name = this.dataset.name;
        const stock = this.dataset.stock;

        document.getElementById('stock_product_id').value = id;
        document.getElementById('stock_product_name').value = name;
        document.getElementById('stock_current').value = stock;
        document.getElementById('stock_new').value = stock;

        const modalElement = document.getElementById('stockModal');
        const modal = bootstrap.Modal.getOrCreateInstance(modalElement);

        modal.show();
    });

});
</script>

</body>
</html>
