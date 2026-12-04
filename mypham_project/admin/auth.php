<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../includes/db.php';

/* KIỂM TRA SESSION */
if (!isset($_SESSION['nguoi_dung_id'])) {
    header("Location: login.php");
    exit;
}

/* KIỂM TRA TÀI KHOẢN TRONG DATABASE */
$user_id = (int) $_SESSION['nguoi_dung_id'];

$stmt = $conn->prepare("
    SELECT id, ho_ten, email, vai_tro, trang_thai
    FROM nguoi_dung
    WHERE id = ?
    LIMIT 1
");

if (!$stmt) {
    die("Lỗi truy vấn database.");
}

$stmt->bind_param("i", $user_id);
$stmt->execute();

$result = $stmt->get_result();
$user = $result->fetch_assoc();

$stmt->close();

/* TÀI KHOẢN KHÔNG TỒN TẠI HOẶC BỊ KHÓA */
if (!$user || $user['trang_thai'] !== 'hoat_dong') {

    session_unset();
    session_destroy();

    header("Location: login.php");
    exit;
}

/* CẬP NHẬT SESSION */
$_SESSION['ho_ten'] = $user['ho_ten'];
$_SESSION['email'] = $user['email'];
$_SESSION['vai_tro'] = $user['vai_tro'];

/* CHỈ TÀI KHOẢN NỘI BỘ */
if (!in_array(
    $user['vai_tro'],
    ['nhan_vien', 'quan_ly', 'quan_tri'],
    true
)) {
    http_response_code(403);
    exit("Không được phép truy cập khu vực quản trị.");
}

/* HÀM KIỂM TRA QUYỀN */
if (!function_exists('require_roles')) {

    function require_roles(array $roles) {

        $role = $_SESSION['vai_tro'] ?? '';

        if (!in_array($role, $roles, true)) {

            http_response_code(403);

            exit("
                <h2>403 - Không có quyền truy cập</h2>
                <p>Tài khoản của bạn không được phép sử dụng chức năng này.</p>
                <a href='dashboard.php'>Quay về Dashboard</a>
            ");
        }
    }
}

/* TÊN VAI TRÒ */
if (!function_exists('role_name')) {

    function role_name($role) {

        switch ($role) {

            case 'nhan_vien':
                return 'Nhân viên';

            case 'quan_ly':
                return 'Quản lý';

            case 'quan_tri':
                return 'Quản trị viên';

            default:
                return 'Không xác định';
        }
    }
}