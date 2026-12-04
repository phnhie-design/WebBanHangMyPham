
<?php
require_once __DIR__ . '/auth.php';
require_roles(['nhan_vien', 'quan_ly', 'quan_tri']);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// Tạo CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$thong_bao = '';
$loi = '';

/* =========================================
   1. XỬ LÝ KHÓA / MỞ KHÓA TÀI KHOẢN
========================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['cap_nhat_trang_thai'])) {

    $csrf = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $csrf)) {
        $loi = 'Yêu cầu không hợp lệ. Vui lòng tải lại trang.';
    } else {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $trang_thai_moi = $_POST['trang_thai_moi'] ?? '';

        if (!$id || !in_array($trang_thai_moi, ['hoat_dong', 'khoa'], true)) {
            $loi = 'Thông tin cập nhật không hợp lệ.';
        } else {
            $stmt = $conn->prepare("
                UPDATE nguoi_dung
                SET trang_thai = ?
                WHERE id = ?
                AND vai_tro = 'khach_hang'
            ");

            if ($stmt) {
                $stmt->bind_param("si", $trang_thai_moi, $id);

                if ($stmt->execute()) {
                    if ($stmt->affected_rows >= 0) {
                        $thong_bao = $trang_thai_moi === 'hoat_dong'
                            ? 'Đã mở khóa tài khoản khách hàng.'
                            : 'Đã khóa tài khoản khách hàng.';
                    }
                } else {
                    $loi = 'Không thể cập nhật trạng thái tài khoản.';
                }

                $stmt->close();
            } else {
                $loi = 'Không thể chuẩn bị câu lệnh cập nhật.';
            }
        }
    }
}

/* =========================================
   2. TÌM KIẾM KHÁCH HÀNG
========================================= */

$tu_khoa = trim($_GET['keyword'] ?? '');

$sql = "
    SELECT
        id,
        ho_ten,
        email,
        so_dien_thoai,
        trang_thai,
        ngay_tao
    FROM nguoi_dung
    WHERE vai_tro = 'khach_hang'
";

if ($tu_khoa !== '') {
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

if ($tu_khoa !== '') {
    $tim_kiem = '%' . $tu_khoa . '%';
    $stmt->bind_param(
        "sss",
        $tim_kiem,
        $tim_kiem,
        $tim_kiem
    );
}

$stmt->execute();
$khach_hang = $stmt->get_result();

/* =========================================
   3. THỐNG KÊ KHÁCH HÀNG
========================================= */

$tong_khach_hang = 0;
$dang_hoat_dong = 0;
$bi_khoa = 0;

$result = $conn->query("
    SELECT
        COUNT(*) AS tong,
        SUM(trang_thai = 'hoat_dong') AS hoat_dong,
        SUM(trang_thai = 'khoa') AS bi_khoa
    FROM nguoi_dung
    WHERE vai_tro = 'khach_hang'
");

if ($result) {
    $row = $result->fetch_assoc();

    $tong_khach_hang = (int)$row['tong'];
    $dang_hoat_dong = (int)$row['hoat_dong'];
    $bi_khoa = (int)$row['bi_khoa'];
}

/* =========================================
   4. GỌI GIAO DIỆN QUẢN TRỊ
========================================= */

require_once __DIR__ . '/includes/admin_layout.php';

lb_admin_header('Quản lý khách hàng', 'customers');
?>

<!-- TIÊU ĐỀ -->
<div class="lb-heading">
    <div>
        <h1>Quản lý khách hàng</h1>
        <p>
            Theo dõi thông tin và trạng thái
            tài khoản khách hàng của LUMI BEAUTY.
        </p>
    </div>
</div>

<!-- THÔNG BÁO -->
<?php if ($thong_bao !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show">
        <i class="bi bi-check-circle me-2"></i>
        <?= h($thong_bao) ?>
        <button type="button" class="btn-close"
                data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<?php if ($loi !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show">
        <i class="bi bi-exclamation-circle me-2"></i>
        <?= h($loi) ?>
        <button type="button" class="btn-close"
                data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- =====================================
     5. THẺ THỐNG KÊ
===================================== -->

<div class="row g-3 mb-4">

    <div class="col-12 col-md-4">
        <div class="lb-card lb-stat">
            <div class="lb-stat-icon">
                <i class="bi bi-people"></i>
            </div>

            <div class="lb-stat-label">
                Tổng khách hàng
            </div>

            <div class="lb-stat-value">
                <?= number_format($tong_khach_hang) ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="lb-card lb-stat">
            <div class="lb-stat-icon">
                <i class="bi bi-person-check"></i>
            </div>

            <div class="lb-stat-label">
                Đang hoạt động
            </div>

            <div class="lb-stat-value text-success">
                <?= number_format($dang_hoat_dong) ?>
            </div>
        </div>
    </div>

    <div class="col-12 col-md-4">
        <div class="lb-card lb-stat">
            <div class="lb-stat-icon">
                <i class="bi bi-person-lock"></i>
            </div>

            <div class="lb-stat-label">
                Tài khoản bị khóa
            </div>

            <div class="lb-stat-value text-danger">
                <?= number_format($bi_khoa) ?>
            </div>
        </div>
    </div>

</div>

<!-- =====================================
     6. TÌM KIẾM KHÁCH HÀNG
===================================== -->

<div class="lb-card p-3 p-md-4 mb-4">

    <form method="GET" action="customers.php">

        <div class="row g-2">

            <div class="col-12 col-md-9">
                <div class="input-group">
                    <span class="input-group-text bg-white">
                        <i class="bi bi-search"></i>
                    </span>

                    <input
                        type="text"
                        name="keyword"
                        class="form-control"
                        placeholder="Tìm theo tên, email hoặc số điện thoại..."
                        value="<?= h($tu_khoa) ?>"
                    >
                </div>
            </div>

            <div class="col-12 col-md-3 d-grid">
                <button type="submit" class="btn lb-btn-primary">
                    <i class="bi bi-search me-1"></i>
                    Tìm kiếm
                </button>
            </div>

        </div>

    </form>

</div>

<!-- =====================================
     7. DANH SÁCH KHÁCH HÀNG
===================================== -->

<div class="lb-card p-3 p-md-4">

    <div class="d-flex justify-content-between
                align-items-center flex-wrap gap-2 mb-3">

        <div>
            <h2 class="lb-section-title">
                Danh sách khách hàng
            </h2>

            <div class="lb-section-sub">
                Thông tin các tài khoản khách hàng trong hệ thống
            </div>
        </div>

        <span class="lb-badge lb-badge-success">
            <?= $khach_hang->num_rows ?> kết quả
        </span>

    </div>

    <div class="lb-table-wrap">

        <table class="table lb-table align-middle">

            <thead>
                <tr>
                    <th>Mã KH</th>
                    <th>Họ và tên</th>
                    <th>Email</th>
                    <th>Số điện thoại</th>
                    <th>Ngày đăng ký</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                </tr>
            </thead>

            <tbody>

            <?php if ($khach_hang->num_rows > 0): ?>

                <?php while ($row = $khach_hang->fetch_assoc()): ?>

                    <tr>

                        <td class="fw-bold">
                            #<?= (int)$row['id'] ?>
                        </td>

                        <td class="fw-semibold">
                            <?= h($row['ho_ten']) ?>
                        </td>

                        <td>
                            <?= h($row['email']) ?>
                        </td>

                        <td>
                            <?= h($row['so_dien_thoai']) ?>
                        </td>

                        <td>
                            <?= $row['ngay_tao']
                                ? h(date('d/m/Y', strtotime($row['ngay_tao'])))
                                : '—' ?>
                        </td>

                        <td>

                            <?php if ($row['trang_thai'] === 'hoat_dong'): ?>

                                <span class="lb-badge lb-badge-success">
                                    Đang hoạt động
                                </span>

                            <?php elseif ($row['trang_thai'] === 'khoa'): ?>

                                <span class="lb-badge lb-badge-danger">
                                    Đã khóa
                                </span>

                            <?php else: ?>

                                <span class="lb-badge">
                                    <?= h($row['trang_thai']) ?>
                                </span>

                            <?php endif; ?>

                        </td>

                        <td>

                            <?php if ($row['trang_thai'] === 'hoat_dong'): ?>

                                <form method="POST"
                                      action="customers.php<?= $tu_khoa !== '' ? '?keyword=' . urlencode($tu_khoa) : '' ?>"
                                      onsubmit="return confirm('Bạn có chắc chắn muốn khóa tài khoản này?');">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= h($_SESSION['csrf_token']) ?>">

                                    <input type="hidden"
                                           name="id"
                                           value="<?= (int)$row['id'] ?>">

                                    <input type="hidden"
                                           name="trang_thai_moi"
                                           value="khoa">

                                    <button type="submit"
                                            name="cap_nhat_trang_thai"
                                            class="btn btn-sm btn-outline-danger">

                                        <i class="bi bi-lock"></i>
                                        Khóa

                                    </button>

                                </form>

                            <?php elseif ($row['trang_thai'] === 'khoa'): ?>

                                <form method="POST"
                                      action="customers.php<?= $tu_khoa !== '' ? '?keyword=' . urlencode($tu_khoa) : '' ?>"
                                      onsubmit="return confirm('Bạn có chắc chắn muốn mở khóa tài khoản này?');">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= h($_SESSION['csrf_token']) ?>">

                                    <input type="hidden"
                                           name="id"
                                           value="<?= (int)$row['id'] ?>">

                                    <input type="hidden"
                                           name="trang_thai_moi"
                                           value="hoat_dong">

                                    <button type="submit"
                                            name="cap_nhat_trang_thai"
                                            class="btn btn-sm btn-outline-success">

                                        <i class="bi bi-unlock"></i>
                                        Mở khóa

                                    </button>

                                </form>

                            <?php else: ?>

                                <span class="text-muted small">
                                    Không thể thao tác
                                </span>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endwhile; ?>

            <?php else: ?>

                <tr>
                    <td colspan="7" class="lb-empty">
                        <i class="bi bi-inbox fs-3 d-block mb-2"></i>

                        Không tìm thấy khách hàng phù hợp.
                    </td>
                </tr>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</div>

<?php
$stmt->close();
lb_admin_footer();
?>
