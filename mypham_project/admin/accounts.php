
<?php
require_once __DIR__ . '/auth.php';
require_roles(['quan_tri']);

require_once __DIR__ . '/../includes/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_id = (int)($_SESSION['nguoi_dung_id'] ?? 0);

// =============================
// CSRF
// =============================
if (empty($_SESSION['csrf_accounts'])) {
    $_SESSION['csrf_accounts'] = bin2hex(random_bytes(32));
}

$csrf = $_SESSION['csrf_accounts'];

function esc($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirect_accounts() {
    header("Location: accounts.php");
    exit;
}

// =============================
// XỬ LÝ POST
// =============================
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['csrf']) ||
        !hash_equals($csrf, $_POST['csrf'])) {

        $error = 'Phiên làm việc không hợp lệ. Vui lòng tải lại trang.';
    } else {

        $action = $_POST['action'] ?? '';

        // =============================
        // THÊM TÀI KHOẢN
        // =============================
        if ($action === 'add') {

            $ho_ten = trim($_POST['ho_ten'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $so_dien_thoai = trim($_POST['so_dien_thoai'] ?? '');
            $mat_khau = $_POST['mat_khau'] ?? '';
            $vai_tro = $_POST['vai_tro'] ?? '';
            $trang_thai = $_POST['trang_thai'] ?? 'hoat_dong';

            $roles = ['nhan_vien', 'quan_ly', 'quan_tri'];
            $statuses = ['hoat_dong', 'khoa'];

            if ($ho_ten === '' || $email === '' ||
                $mat_khau === '') {

                $error = 'Vui lòng nhập đầy đủ thông tin bắt buộc.';
            }
            elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Email không hợp lệ.';
            }
            elseif (strlen($mat_khau) < 6) {
                $error = 'Mật khẩu phải có ít nhất 6 ký tự.';
            }
            elseif (!in_array($vai_tro, $roles, true)) {
                $error = 'Vai trò không hợp lệ.';
            }
            elseif (!in_array($trang_thai, $statuses, true)) {
                $error = 'Trạng thái không hợp lệ.';
            }
            else {

                // Kiểm tra email đã tồn tại
                $stmt = $conn->prepare("
                    SELECT id
                    FROM nguoi_dung
                    WHERE email = ?
                    LIMIT 1
                ");

                $stmt->bind_param("s", $email);
                $stmt->execute();
                $exists = $stmt->get_result()->num_rows > 0;
                $stmt->close();

                if ($exists) {
                    $error = 'Email này đã tồn tại.';
                } else {

                    $password_hash = password_hash(
                        $mat_khau,
                        PASSWORD_DEFAULT
                    );

                    $stmt = $conn->prepare("
                        INSERT INTO nguoi_dung
                        (
                            ho_ten,
                            email,
                            mat_khau,
                            so_dien_thoai,
                            vai_tro,
                            trang_thai
                        )
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    $stmt->bind_param(
                        "ssssss",
                        $ho_ten,
                        $email,
                        $password_hash,
                        $so_dien_thoai,
                        $vai_tro,
                        $trang_thai
                    );

                    if ($stmt->execute()) {
                        $stmt->close();
                        redirect_accounts();
                    } else {
                        $error = 'Không thể thêm tài khoản.';
                        $stmt->close();
                    }
                }
            }
        }

        // =============================
        // SỬA TÀI KHOẢN
        // =============================
        elseif ($action === 'edit') {

            $id = (int)($_POST['id'] ?? 0);
            $ho_ten = trim($_POST['ho_ten'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $so_dien_thoai = trim($_POST['so_dien_thoai'] ?? '');
            $vai_tro = $_POST['vai_tro'] ?? '';
            $trang_thai = $_POST['trang_thai'] ?? '';
            $mat_khau = $_POST['mat_khau'] ?? '';

            $roles = ['nhan_vien', 'quan_ly', 'quan_tri'];
            $statuses = ['hoat_dong', 'khoa'];

            if ($id <= 0 || $ho_ten === '' || $email === '') {
                $error = 'Thông tin tài khoản không hợp lệ.';
            }
            elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = 'Email không hợp lệ.';
            }
            elseif (!in_array($vai_tro, $roles, true) ||
                    !in_array($trang_thai, $statuses, true)) {
                $error = 'Vai trò hoặc trạng thái không hợp lệ.';
            }
            elseif ($id === $current_id &&
                    ($vai_tro !== 'quan_tri' ||
                     $trang_thai !== 'hoat_dong')) {

                $error = 'Không được thay đổi vai trò hoặc khóa tài khoản đang đăng nhập.';
            }
            elseif ($mat_khau !== '' && strlen($mat_khau) < 6) {
                $error = 'Mật khẩu mới phải có ít nhất 6 ký tự.';
            }
            else {

                // Kiểm tra email trùng với tài khoản khác
                $stmt = $conn->prepare("
                    SELECT id
                    FROM nguoi_dung
                    WHERE email = ?
                      AND id <> ?
                    LIMIT 1
                ");

                $stmt->bind_param("si", $email, $id);
                $stmt->execute();

                $exists = $stmt->get_result()->num_rows > 0;
                $stmt->close();

                if ($exists) {
                    $error = 'Email đã được sử dụng bởi tài khoản khác.';
                } else {

                    if ($mat_khau !== '') {

                        $password_hash = password_hash(
                            $mat_khau,
                            PASSWORD_DEFAULT
                        );

                        $stmt = $conn->prepare("
                            UPDATE nguoi_dung
                            SET ho_ten = ?,
                                email = ?,
                                so_dien_thoai = ?,
                                vai_tro = ?,
                                trang_thai = ?,
                                mat_khau = ?
                            WHERE id = ?
                        ");

                        $stmt->bind_param(
                            "ssssssi",
                            $ho_ten,
                            $email,
                            $so_dien_thoai,
                            $vai_tro,
                            $trang_thai,
                            $password_hash,
                            $id
                        );

                    } else {

                        $stmt = $conn->prepare("
                            UPDATE nguoi_dung
                            SET ho_ten = ?,
                                email = ?,
                                so_dien_thoai = ?,
                                vai_tro = ?,
                                trang_thai = ?
                            WHERE id = ?
                        ");

                        $stmt->bind_param(
                            "sssssi",
                            $ho_ten,
                            $email,
                            $so_dien_thoai,
                            $vai_tro,
                            $trang_thai,
                            $id
                        );
                    }

                    if ($stmt->execute()) {
                        $stmt->close();
                        redirect_accounts();
                    } else {
                        $error = 'Không thể cập nhật tài khoản.';
                        $stmt->close();
                    }
                }
            }
        }

        // =============================
        // KHÓA / MỞ KHÓA
        // =============================
        elseif ($action === 'toggle') {

            $id = (int)($_POST['id'] ?? 0);

            if ($id <= 0 || $id === $current_id) {
                $error = 'Không thể khóa tài khoản đang đăng nhập.';
            } else {

                $stmt = $conn->prepare("
                    SELECT id, trang_thai
                    FROM nguoi_dung
                    WHERE id = ?
                      AND vai_tro IN ('nhan_vien','quan_ly','quan_tri')
                    LIMIT 1
                ");

                $stmt->bind_param("i", $id);
                $stmt->execute();
                $account = $stmt->get_result()->fetch_assoc();
                $stmt->close();

                if (!$account) {
                    $error = 'Không tìm thấy tài khoản.';
                } else {

                    $new_status = (
                        $account['trang_thai'] === 'hoat_dong'
                    ) ? 'khoa' : 'hoat_dong';

                    $stmt = $conn->prepare("
                        UPDATE nguoi_dung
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
                        redirect_accounts();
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
// TÌM KIẾM
// =============================

$keyword = trim($_GET['keyword'] ?? '');

$sql = "
    SELECT
        id,
        ho_ten,
        email,
        so_dien_thoai,
        vai_tro,
        trang_thai
    FROM nguoi_dung
    WHERE vai_tro IN ('nhan_vien','quan_ly','quan_tri')
";

if ($keyword !== '') {
    $sql .= "
        AND (
            ho_ten LIKE ?
            OR email LIKE ?
            OR so_dien_thoai LIKE ?
        )
    ";
}

$sql .= " ORDER BY id DESC";

$stmt = $conn->prepare($sql);

if ($keyword !== '') {
    $search = '%' . $keyword . '%';

    $stmt->bind_param(
        "sss",
        $search,
        $search,
        $search
    );
}

$stmt->execute();
$accounts = $stmt->get_result();

// =============================
// THỐNG KÊ
// =============================

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM nguoi_dung
    WHERE vai_tro IN ('nhan_vien','quan_ly','quan_tri')
");

$total_accounts = (int)$result->fetch_assoc()['total'];

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM nguoi_dung
    WHERE vai_tro IN ('nhan_vien','quan_ly','quan_tri')
      AND trang_thai = 'hoat_dong'
");

$active_accounts = (int)$result->fetch_assoc()['total'];

$result = $conn->query("
    SELECT COUNT(*) AS total
    FROM nguoi_dung
    WHERE vai_tro IN ('nhan_vien','quan_ly','quan_tri')
      AND trang_thai = 'khoa'
");

$locked_accounts = (int)$result->fetch_assoc()['total'];

function role_text($role) {
    switch ($role) {
        case 'nhan_vien':
            return 'Nhân viên';
        case 'quan_ly':
            return 'Quản lý';
        case 'quan_tri':
            return 'Quản trị viên';
        default:
            return $role;
    }
}

function role_class($role) {
    switch ($role) {
        case 'nhan_vien':
            return 'bg-info text-dark';
        case 'quan_ly':
            return 'bg-warning text-dark';
        case 'quan_tri':
            return 'bg-danger';
        default:
            return 'bg-secondary';
    }
}
?>

<!DOCTYPE html>
<html lang="vi">
<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Quản lý tài khoản - LUMI BEAUTY</title>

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

        .stat-card,
        .table-card {
            border: none;
            border-radius: 15px;
            background: white;
            box-shadow: 0 3px 12px rgba(0,0,0,0.06);
        }

        .stat-card h3 {
            color: #8e244d;
            font-weight: bold;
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

        .table-card {
            padding: 20px;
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
            <a href="categories.php">Quản lý danh mục</a>
            <a href="promotions.php">Quản lý khuyến mãi</a>
            <a href="reports.php">Báo cáo thống kê</a>
            <a href="accounts.php" class="active">Quản lý tài khoản</a>
            <a href="logout.php">Đăng xuất</a>

        </div>

        <!-- CONTENT -->
        <div class="col-md-10 main-content">

            <h2 class="page-title mb-4">
                Quản lý tài khoản
            </h2>

            <!-- THÔNG BÁO -->
            <?php if ($error !== ''): ?>
                <div class="alert alert-danger">
                    <?= esc($error) ?>
                </div>
            <?php endif; ?>

            <?php if ($success !== ''): ?>
                <div class="alert alert-success">
                    <?= esc($success) ?>
                </div>
            <?php endif; ?>

            <!-- THỐNG KÊ -->
            <div class="row g-3 mb-4">

                <div class="col-md-4">
                    <div class="card stat-card p-3">
                        <h6>Tổng tài khoản nhân sự</h6>
                        <h3><?= number_format($total_accounts) ?></h3>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card stat-card p-3">
                        <h6>Đang hoạt động</h6>
                        <h3><?= number_format($active_accounts) ?></h3>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card stat-card p-3">
                        <h6>Đã khóa</h6>
                        <h3><?= number_format($locked_accounts) ?></h3>
                    </div>
                </div>

            </div>

            <!-- TÌM KIẾM + THÊM -->
            <div class="table-card mb-4">

                <div class="row g-3 align-items-center">

                    <div class="col-md-8">

                        <form method="GET" class="d-flex gap-2">

                            <input type="text"
                                   name="keyword"
                                   class="form-control"
                                   placeholder="Tên, email, số điện thoại..."
                                   value="<?= esc($keyword) ?>">

                            <button class="btn btn-pink">
                                Tìm kiếm
                            </button>

                            <a href="accounts.php"
                               class="btn btn-outline-secondary">
                                Xóa lọc
                            </a>

                        </form>

                    </div>

                    <div class="col-md-4 text-md-end">

                        <button class="btn btn-pink"
                                data-bs-toggle="modal"
                                data-bs-target="#addModal">
                            + Thêm tài khoản
                        </button>

                    </div>

                </div>

            </div>

            <!-- DANH SÁCH -->
            <div class="table-card">

                <h5 class="mb-3">
                    Danh sách tài khoản
                </h5>

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead class="table-light">
                            <tr>
                                <th>ID</th>
                                <th>Họ tên</th>
                                <th>Email</th>
                                <th>Số điện thoại</th>
                                <th>Vai trò</th>
                                <th>Trạng thái</th>
                                <th>Thao tác</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if ($accounts->num_rows > 0): ?>

                            <?php while ($account = $accounts->fetch_assoc()): ?>

                                <tr>

                                    <td>
                                        <?= (int)$account['id'] ?>
                                    </td>

                                    <td>
                                        <?= esc($account['ho_ten']) ?>
                                    </td>

                                    <td>
                                        <?= esc($account['email']) ?>
                                    </td>

                                    <td>
                                        <?= esc($account['so_dien_thoai']) ?>
                                    </td>

                                    <td>
                                        <span class="badge <?= role_class($account['vai_tro']) ?>">
                                            <?= esc(role_text($account['vai_tro'])) ?>
                                        </span>
                                    </td>

                                    <td>

                                        <?php if ($account['trang_thai'] === 'hoat_dong'): ?>

                                            <span class="badge bg-success">
                                                Hoạt động
                                            </span>

                                        <?php else: ?>

                                            <span class="badge bg-danger">
                                                Đã khóa
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                    <td>

                                        <button
                                            class="btn btn-sm btn-warning mb-1"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editModal"
                                            data-id="<?= (int)$account['id'] ?>"
                                            data-name="<?= esc($account['ho_ten']) ?>"
                                            data-email="<?= esc($account['email']) ?>"
                                            data-phone="<?= esc($account['so_dien_thoai']) ?>"
                                            data-role="<?= esc($account['vai_tro']) ?>"
                                            data-status="<?= esc($account['trang_thai']) ?>"
                                        >
                                            Sửa
                                        </button>

                                        <?php if ((int)$account['id'] !== $current_id): ?>

                                            <form method="POST"
                                                  class="d-inline"
                                                  onsubmit="return confirm('Bạn có chắc muốn thay đổi trạng thái tài khoản này?')">

                                                <input type="hidden"
                                                       name="csrf"
                                                       value="<?= esc($csrf) ?>">

                                                <input type="hidden"
                                                       name="action"
                                                       value="toggle">

                                                <input type="hidden"
                                                       name="id"
                                                       value="<?= (int)$account['id'] ?>">

                                                <button class="btn btn-sm <?= $account['trang_thai'] === 'hoat_dong' ? 'btn-danger' : 'btn-success' ?>">
                                                    <?= $account['trang_thai'] === 'hoat_dong' ? 'Khóa' : 'Mở khóa' ?>
                                                </button>

                                            </form>

                                        <?php else: ?>

                                            <span class="badge bg-secondary">
                                                Tài khoản của bạn
                                            </span>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endwhile; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7" class="text-center">
                                    Không tìm thấy tài khoản.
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

<!-- =============================
     MODAL THÊM TÀI KHOẢN
============================= -->

<div class="modal fade" id="addModal" tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">
                    <h5 class="modal-title">
                        Thêm tài khoản
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"></button>
                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf"
                           value="<?= esc($csrf) ?>">

                    <input type="hidden"
                           name="action"
                           value="add">

                    <div class="mb-3">
                        <label class="form-label">
                            Họ tên *
                        </label>

                        <input type="text"
                               name="ho_ten"
                               class="form-control"
                               required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Email *
                        </label>

                        <input type="email"
                               name="email"
                               class="form-control"
                               required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Số điện thoại
                        </label>

                        <input type="text"
                               name="so_dien_thoai"
                               class="form-control">
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Mật khẩu *
                        </label>

                        <input type="password"
                               name="mat_khau"
                               class="form-control"
                               minlength="6"
                               required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">
                            Vai trò *
                        </label>

                        <select name="vai_tro"
                                class="form-select"
                                required>

                            <option value="nhan_vien">
                                Nhân viên
                            </option>

                            <option value="quan_ly">
                                Quản lý
                            </option>

                            <option value="quan_tri">
                                Quản trị viên
                            </option>

                        </select>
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

                            <option value="khoa">
                                Khóa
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
                        Thêm tài khoản
                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<!-- =============================
     MODAL SỬA TÀI KHOẢN
============================= -->

<div class="modal fade" id="editModal" tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        Cập nhật tài khoản
                    </h5>

                    <button type="button"
                            class="btn-close"
                            data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="csrf"
                           value="<?= esc($csrf) ?>">

                    <input type="hidden"
                           name="action"
                           value="edit">

                    <input type="hidden"
                           name="id"
                           id="edit_id">

                    <div class="mb-3">

                        <label class="form-label">
                            Họ tên *
                        </label>

                        <input type="text"
                               name="ho_ten"
                               id="edit_name"
                               class="form-control"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Email *
                        </label>

                        <input type="email"
                               name="email"
                               id="edit_email"
                               class="form-control"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Số điện thoại
                        </label>

                        <input type="text"
                               name="so_dien_thoai"
                               id="edit_phone"
                               class="form-control">

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Vai trò
                        </label>

                        <select name="vai_tro"
                                id="edit_role"
                                class="form-select">

                            <option value="nhan_vien">
                                Nhân viên
                            </option>

                            <option value="quan_ly">
                                Quản lý
                            </option>

                            <option value="quan_tri">
                                Quản trị viên
                            </option>

                        </select>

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

                            <option value="khoa">
                                Khóa
                            </option>

                        </select>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Mật khẩu mới
                        </label>

                        <input type="password"
                               name="mat_khau"
                               class="form-control"
                               minlength="6">

                        <small class="text-muted">
                            Để trống nếu không muốn đổi mật khẩu.
                        </small>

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

    document.getElementById('edit_email').value =
        button.getAttribute('data-email');

    document.getElementById('edit_phone').value =
        button.getAttribute('data-phone');

    document.getElementById('edit_role').value =
        button.getAttribute('data-role');

    document.getElementById('edit_status').value =
        button.getAttribute('data-status');

});

</script>

</body>
</html>
