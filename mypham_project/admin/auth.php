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

/* CẬP NHẬT SESSION THEO DATABASE */
$_SESSION['nguoi_dung_id'] = (int) $user['id'];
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

/*
|--------------------------------------------------------------------------
| MA TRẬN PHÂN QUYỀN
|--------------------------------------------------------------------------
| Quy ước:
| - view          : xem dữ liệu
| - create        : thêm mới
| - edit          : chỉnh sửa
| - delete        : xóa
| - update_status : cập nhật trạng thái đơn hàng
| - cancel        : hủy đơn hàng
|
| Quản trị viên được toàn quyền.
| Các quyền cụ thể của nhân viên và quản lý được khai báo bên dưới.
*/

if (!function_exists('role_permissions')) {

    function role_permissions(): array {

        return [

            'nhan_vien' => [

                // Nhân viên chỉ được tra cứu, không chỉnh sửa sản phẩm.
                'products' => [
                    'view'
                ],

                // Chỉ được xem thông tin khách hàng.
                'customers' => [
                    'view'
                ],

                // Được xem đơn và cập nhật trạng thái theo quy trình.
                // Không được hủy đơn.
                'orders' => [
                    'view',
                    'update_status'
                ],

                // Chỉ được xem số lượng tồn kho.
                'inventory' => [
                    'view'
                ],

                // Có thể xem thông tin khuyến mãi để tư vấn khách.
                'promotions' => [
                    'view'
                ],

                // Nhân viên không được xem báo cáo quản trị.
                'reports' => [],

                // Không được quản lý danh mục.
                'categories' => [],

                // Không được quản lý tài khoản nhân sự.
                'accounts' => [],

                // Không được thay đổi cấu hình hệ thống.
                'settings' => []
            ],

            'quan_ly' => [

                'products' => [
                    'view',
                    'create',
                    'edit',
                    'delete'
                ],

                'customers' => [
                    'view',
                    'create',
                    'edit'
                ],

                'orders' => [
                    'view',
                    'update_status',
                    'cancel'
                ],

                'inventory' => [
                    'view',
                    'create',
                    'edit'
                ],

                'promotions' => [
                    'view',
                    'create',
                    'edit',
                    'delete'
                ],

                'reports' => [
                    'view'
                ],

                'categories' => [
                    'view',
                    'create',
                    'edit',
                    'delete'
                ],

                // Quản lý không được quản trị tài khoản QTV.
                'accounts' => [],

                'settings' => []
            ],

            'quan_tri' => [
                '*' => ['*']
            ]
        ];
    }
}

/* HÀM KIỂM TRA QUYỀN THEO CHỨC NĂNG VÀ HÀNH ĐỘNG */
if (!function_exists('has_permission')) {

    function has_permission(string $module, string $action = 'view'): bool {

        $role = $_SESSION['vai_tro'] ?? '';

        if ($role === 'quan_tri') {
            return true;
        }

        $permissions = role_permissions();

        if (!isset($permissions[$role][$module])) {
            return false;
        }

        return in_array(
            $action,
            $permissions[$role][$module],
            true
        );
    }
}

/* HÀM BẮT BUỘC CÓ QUYỀN, DÙNG Ở ĐẦU TỪNG TRANG */
if (!function_exists('require_permission')) {

    function require_permission(
        string $module,
        string $action = 'view'
    ): void {

        if (!has_permission($module, $action)) {

            http_response_code(403);

            exit("
                <!DOCTYPE html>
                <html lang='vi'>
                <head>
                    <meta charset='UTF-8'>
                    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
                    <title>403 - Không có quyền truy cập</title>
                </head>
                <body>
                    <h2>403 - Không có quyền truy cập</h2>
                    <p>Tài khoản của bạn không được phép thực hiện thao tác này.</p>
                    <a href='dashboard.php'>Quay về Dashboard</a>
                </body>
                </html>
            ");
        }
    }
}

/* HÀM KIỂM TRA QUYỀN THEO VAI TRÒ - GIỮ TƯƠNG THÍCH CODE CŨ */
if (!function_exists('require_roles')) {

    function require_roles(array $roles): void {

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

    function role_name($role): string {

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
