
<?php
require_once __DIR__ . '/auth.php';
require_roles(['quan_ly', 'quan_tri']);

require_once __DIR__ . '/../includes/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// =============================
// CSRF TOKEN
// =============================
if (empty($_SESSION['csrf_categories'])) {
    $_SESSION['csrf_categories'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_categories'];

function cat_escape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// =============================
// XỬ LÝ POST
// =============================
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_POST['csrf']) ||
        !hash_equals($csrf, $_POST['csrf'])
    ) {
        $error = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } else {

        $action = $_POST['action'] ?? '';

        // =============================
        // THÊM DANH MỤC
        // =============================
        if ($action === 'add') {

            $ten_danh_muc = trim($_POST['ten_danh_muc'] ?? '');
            $mo_ta = trim($_POST['mo_ta'] ?? '');
            $trang_thai = $_POST['trang_thai'] ?? 'hoat_dong';

            if ($ten_danh_muc === '') {
                $error = 'Tên danh mục không được để trống.';
            } elseif (!in_array($trang_thai, ['hoat_dong', 'an'], true)) {
                $error = 'Trạng thái không hợp lệ.';
            } else {

                // Kiểm tra tên danh mục trùng
                $stmt = $conn->prepare("
                    SELECT id
                    FROM danh_muc
                    WHERE ten_danh_muc = ?
                    LIMIT 1
                ");

                $stmt->bind_param("s", $ten_danh_muc);
                $stmt->execute();

                $exists = $stmt->get_result()->num_rows > 0;
                $stmt->close();

                if ($exists) {
                    $error = 'Tên danh mục đã tồn tại.';
                } else {

                    $stmt = $conn->prepare("
                        INSERT INTO danh_muc
                        (
                            ten_danh_muc,
                            mo_ta,
                            trang_thai
                        )
                        VALUES (?, ?, ?)
                    ");

                    $stmt->bind_param(
                        "sss",
                        $ten_danh_muc,
                        $mo_ta,
                        $trang_thai
                    );

                    if ($stmt->execute()) {
                        $stmt->close();

                        header("Location: categories.php");
                        exit;
                    } else {
                        $error = 'Không thể thêm danh mục.';
                        $stmt->close();
                    }
                }
            }
        }

        // =============================
        // SỬA DANH MỤC
        // =============================
        elseif ($action === 'edit') {

            $id = (int)($_POST['id'] ?? 0);
            $ten_danh_muc = trim($_POST['ten_danh_muc'] ?? '');
            $mo_ta = trim($_POST['mo_ta'] ?? '');
            $trang_thai = $_POST['trang_thai'] ?? '';

            if ($id <= 0 || $ten_danh_muc === '') {
                $error = 'Thông tin danh mục không hợp lệ.';
            } elseif (!in_array($trang_thai, ['hoat_dong', 'an'], true)) {
                $error = 'Trạng thái không hợp lệ.';
            } else {

                // Kiểm tra trùng tên
                $stmt = $conn->prepare("
                    SELECT id
                    FROM danh_muc
                    WHERE ten_danh_muc = ?
                      AND id <> ?
                    LIMIT 1
                ");

                $stmt->bind_param(
                    "si",
                    $ten_danh_muc,
                    $id
                );

                $stmt->execute();

                $exists = $stmt->get_result()->num_rows > 0;
                $stmt->close();

                if ($exists) {
                    $error = 'Tên danh mục đã được sử dụng.';
                } else {

                    $stmt = $conn->prepare("
                        UPDATE danh_muc
                        SET ten_danh_muc = ?,
                            mo_ta = ?,
                            trang_thai = ?
                        WHERE id = ?
                    ");

                    $stmt->bind_param(
                        "sssi",
                        $ten_danh_muc,
                        $mo_ta,
                        $trang_thai,
                        $id
                    );

                    if ($stmt->execute()) {
                        $stmt->close();

                        header("Location: categories.php");
                        exit;
                    } else {
                        $error = 'Không thể cập nhật danh mục.';
                        $stmt->close();
                    }
                }
            }
        }

        // =============================
        // ẨN / HIỆN DANH MỤC
        // =============================
        elseif ($action === 'toggle') {

            $id = (int)($_POST['id'] ?? 0);

            if ($id <= 0) {
                $error = 'ID danh mục không hợp lệ.';
            } else {

                $stmt = $conn->prepare("
                    SELECT id, trang_thai
                    FROM danh_muc
                    WHERE id = ?
                    LIMIT 1
                ");

                $stmt->bind_param("i", $id);
                $stmt->execute();

                $category = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$category) {
                    $error = 'Không tìm thấy danh mục.';
                } else {

                    $new_status = (
                        $category['trang_thai'] === 'hoat_dong'
                    ) ? 'an' : 'hoat_dong';

                    $stmt = $conn->prepare("
                        UPDATE danh_muc
                        SET trang_thai = ?
                        WHERE id = ?
                    ");

                    $stmt->bind_param(
                        "si",
                        $new_status,
                        $id
                    );

                    if ($stmt->execute()) {
                        $stmt->close();

                        header("Location: categories.php");
                        exit;
                    } else {
                        $error = 'Không thể thay đổi trạng thái.';
                        $stmt->close();
                    }
                }
            }
        }
    }
}

// =============================
// TÌM KIẾM DANH MỤC
// =============================
$keyword = trim($_GET['keyword'] ?? '');

$sql = "
    SELECT
        id,
        ten_danh_muc,
        mo_ta,
        trang_thai
    FROM danh_muc
";

if ($keyword !== '') {
    $sql .= " WHERE ten_danh_muc LIKE ? ";
}

$sql .= " ORDER BY id DESC ";

$stmt = $conn->prepare($sql);

if ($keyword !== '') {
    $search = '%' . $keyword . '%';
    $stmt->bind_param("s", $search);
}

$stmt->execute();
$categories = $stmt->get_result();

// =============================
// THỐNG KÊ
// =============================
$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM danh_muc
");

$total_categories = (int)$result->fetch_assoc()['total'];

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM danh_muc
    WHERE trang_thai = 'hoat_dong'
");

$active_categories = (int)$result->fetch_assoc()['total'];

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM danh_muc
    WHERE trang_thai = 'an'
");

$hidden_categories = (int)$result->fetch_assoc()['total'];

?>

<!DOCTYPE html>
<html lang="vi">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Quản lý danh mục - LUMI BEAUTY</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <style>

        body {
            background: #fff5f8;
            font-family: Arial, sans-serif;
        }

        .sidebar {
            min-height: 100vh;
            background: #8e244d;
            color: white;
        }

        .sidebar h4 {
            text-align: center;
            padding: 20px 10px;
            font-weight: bold;
        }

        .sidebar a {
            display: block;
            padding: 12px 20px;
            color: white;
            text-decoration: none;
        }

        .sidebar a:hover,
        .sidebar a.active {
            background: #b83b68;
        }

        .main-content {
            padding: 25px;
        }

        .page-title {
            color: #8e244d;
            font-weight: bold;
        }

        .stat-card {
            background: white;
            border: none;
            border-radius: 15px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
            height: 100%;
        }

        .stat-card h3 {
            color: #8e244d;
            font-weight: bold;
        }

        .table-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
        }

        .btn-pink {
            background: #8e244d;
            color: white;
            border: none;
        }

        .btn-pink:hover {
            background: #b83b68;
            color: white;
        }

        @media(max-width: 768px) {
            .sidebar {
                min-height: auto;
            }
        }

    </style>

</head>

<body>

<div class="container-fluid">

    <div class="row">

        <!-- SIDEBAR -->
        <div class="col-md-2 sidebar p-0">

            <h4>LUMI BEAUTY</h4>

            <a href="dashboard.php">Dashboard</a>

            <a href="customers.php">Quản lý khách hàng</a>

            <a href="products.php">Quản lý sản phẩm</a>

            <a href="orders.php">Quản lý đơn hàng</a>

            <a href="inventory.php">Quản lý kho</a>

            <a href="categories.php" class="active">
                Quản lý danh mục
            </a>

            <a href="promotions.php">Quản lý khuyến mãi</a>

            <a href="reports.php">Báo cáo thống kê</a>

            <?php if (isset($_SESSION['vai_tro']) &&
                      $_SESSION['vai_tro'] === 'quan_tri'): ?>

                <a href="accounts.php">Quản lý tài khoản</a>

            <?php endif; ?>

            <a href="logout.php">Đăng xuất</a>

        </div>

        <!-- MAIN CONTENT -->
        <div class="col-md-10 main-content">

            <h2 class="page-title mb-4">
                Quản lý danh mục sản phẩm
            </h2>

            <?php if ($error !== ''): ?>

                <div class="alert alert-danger">
                    <?= cat_escape($error) ?>
                </div>

            <?php endif; ?>

            <!-- THỐNG KÊ -->
            <div class="row g-3 mb-4">

                <div class="col-md-4">

                    <div class="card stat-card p-3">

                        <h6>Tổng danh mục</h6>

                        <h3>
                            <?= number_format($total_categories) ?>
                        </h3>

                    </div>

                </div>

                <div class="col-md-4">

                    <div class="card stat-card p-3">

                        <h6>Đang hoạt động</h6>

                        <h3>
                            <?= number_format($active_categories) ?>
                        </h3>

                    </div>

                </div>

                <div class="col-md-4">

                    <div class="card stat-card p-3">

                        <h6>Đang ẩn</h6>

                        <h3>
                            <?= number_format($hidden_categories) ?>
                        </h3>

                    </div>

                </div>

            </div>

            <!-- TÌM KIẾM -->
            <div class="table-card mb-4">

                <div class="row g-3 align-items-center">

                    <div class="col-md-8">

                        <form method="GET"
                              class="d-flex gap-2">

                            <input type="text"
                                   name="keyword"
                                   class="form-control"
                                   placeholder="Nhập tên danh mục..."
                                   value="<?= cat_escape($keyword) ?>">

                            <button class="btn btn-pink">
                                Tìm kiếm
                            </button>

                            <a href="categories.php"
                               class="btn btn-outline-secondary">
                                Làm mới
                            </a>

                        </form>

                    </div>

                    <div class="col-md-4 text-md-end">

                        <button class="btn btn-pink"
                                data-bs-toggle="modal"
                                data-bs-target="#addModal">

                            + Thêm danh mục

                        </button>

                    </div>

                </div>

            </div>

            <!-- DANH SÁCH -->
            <div class="table-card">

                <h5 class="mb-3">
                    Danh sách danh mục
                </h5>

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>ID</th>

                                <th>Tên danh mục</th>

                                <th>Mô tả</th>

                                <th>Trạng thái</th>

                                <th>Thao tác</th>

                            </tr>

                        </thead>

                        <tbody>

                        <?php if ($categories->num_rows > 0): ?>

                            <?php while ($category = $categories->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <?= (int)$category['id'] ?>
                                    </td>

                                    <td>
                                        <?= cat_escape($category['ten_danh_muc']) ?>
                                    </td>

                                    <td>
                                        <?= cat_escape($category['mo_ta']) ?>
                                    </td>

                                    <td>

                                        <?php if ($category['trang_thai'] === 'hoat_dong'): ?>

                                            <span class="badge bg-success">
                                                Hoạt động
                                            </span>

                                        <?php else: ?>

                                            <span class="badge bg-secondary">
                                                Đang ẩn
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <button
                                            class="btn btn-sm btn-warning mb-1"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editModal"
                                            data-id="<?= (int)$category['id'] ?>"
                                            data-name="<?= cat_escape($category['ten_danh_muc']) ?>"
                                            data-description="<?= cat_escape($category['mo_ta']) ?>"
                                            data-status="<?= cat_escape($category['trang_thai']) ?>"
                                        >

                                            Sửa

                                        </button>

                                        <form method="POST"
                                              class="d-inline"
                                              onsubmit="return confirm('Bạn có chắc muốn thay đổi trạng thái danh mục này?')">

                                            <input type="hidden"
                                                   name="csrf"
                                                   value="<?= cat_escape($csrf) ?>">

                                            <input type="hidden"
                                                   name="action"
                                                   value="toggle">

                                            <input type="hidden"
                                                   name="id"
                                                   value="<?= (int)$category['id'] ?>">

                                            <button class="btn btn-sm <?= $category['trang_thai'] === 'hoat_dong' ? 'btn-danger' : 'btn-success' ?>">

                                                <?= $category['trang_thai'] === 'hoat_dong' ? 'Ẩn' : 'Hiện' ?>

                                            </button>

                                        </form>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>

                                <td colspan="5"
                                    class="text-center">

                                    Không tìm thấy danh mục.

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

<!-- MODAL THÊM -->
<div class="modal fade"
     id="addModal"
     tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Thêm danh mục
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf"
                           value="<?= cat_escape($csrf) ?>">

                    <input type="hidden"
                           name="action"
                           value="add">

                    <div class="mb-3">

                        <label class="form-label">
                            Tên danh mục *
                        </label>

                        <input type="text"
                               name="ten_danh_muc"
                               class="form-control"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Mô tả
                        </label>

                        <textarea name="mo_ta"
                                  class="form-control"
                                  rows="4"></textarea>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Trạng thái
                        </label>

                        <select name="trang_thai"
                                class="form-select">

                            <option value="hoat_dong">
                                Hoạt động
                            </option>

                            <option value="an">
                                Ẩn
                            </option>

                        </select>

                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal">

                        Đóng

                    </button>

                    <button type="submit"
                            class="btn btn-pink">

                        Thêm danh mục

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<!-- MODAL SỬA -->
<div class="modal fade"
     id="editModal"
     tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Cập nhật danh mục
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal">
                    </button>

                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf"
                           value="<?= cat_escape($csrf) ?>">

                    <input type="hidden"
                           name="action"
                           value="edit">

                    <input type="hidden"
                           name="id"
                           id="edit_id">

                    <div class="mb-3">

                        <label class="form-label">
                            Tên danh mục *
                        </label>

                        <input type="text"
                               name="ten_danh_muc"
                               id="edit_name"
                               class="form-control"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Mô tả
                        </label>

                        <textarea name="mo_ta"
                                  id="edit_description"
                                  class="form-control"
                                  rows="4"></textarea>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Trạng thái
                        </label>

                        <select name="trang_thai"
                                id="edit_status"
                                class="form-select">

                            <option value="hoat_dong">
                                Hoạt động
                            </option>

                            <option value="an">
                                Ẩn
                            </option>

                        </select>

                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal">

                        Đóng

                    </button>

                    <button type="submit"
                            class="btn btn-pink">

                        Lưu thay đổi

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

const editModal = document.getElementById('editModal');

editModal.addEventListener('show.bs.modal', function(event) {

    const button = event.relatedTarget;

    document.getElementById('edit_id').value =
        button.getAttribute('data-id');

    document.getElementById('edit_name').value =
        button.getAttribute('data-name');

    document.getElementById('edit_description').value =
        button.getAttribute('data-description');

    document.getElementById('edit_status').value =
        button.getAttribute('data-status');

});

</script>

</body>
</html>
