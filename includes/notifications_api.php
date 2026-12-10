<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
header('Content-Type: application/json; charset=utf-8');

function notificationJson(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$userId = (int)($_SESSION['nguoi_dung_id'] ?? 0);
if ($userId <= 0) notificationJson(['success' => false, 'message' => 'Chưa đăng nhập.'], 401);

require_once dirname(__DIR__) . '/db.php';
if (!isset($conn) || !($conn instanceof mysqli)) notificationJson(['success' => false, 'message' => 'Không kết nối được cơ sở dữ liệu.'], 500);

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
if ($action === 'read') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') notificationJson(['success' => false, 'message' => 'Phương thức không hợp lệ.'], 405);
    $csrf = (string)($_POST['csrf'] ?? '');
    $sessionCsrf = (string)($_SESSION['csrf_thong_bao'] ?? '');
    if ($sessionCsrf === '' || !hash_equals($sessionCsrf, $csrf)) notificationJson(['success' => false, 'message' => 'Phiên làm việc không hợp lệ.'], 403);
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) notificationJson(['success' => false, 'message' => 'Mã thông báo không hợp lệ.'], 400);
    $stmt = $conn->prepare('UPDATE thong_bao SET da_doc = 1 WHERE id = ? AND nguoi_dung_id = ?');
    if (!$stmt) notificationJson(['success' => false, 'message' => 'Không thể cập nhật thông báo.'], 500);
    $stmt->bind_param('ii', $id, $userId);
    $ok = $stmt->execute();
    $stmt->close();
    notificationJson(['success' => (bool)$ok]);
}

if ($action !== 'list') notificationJson(['success' => false, 'message' => 'Thao tác không hợp lệ.'], 400);

$stmt = $conn->prepare('SELECT COUNT(*) AS tong FROM thong_bao WHERE nguoi_dung_id = ? AND da_doc = 0');
if (!$stmt) notificationJson(['success' => false, 'message' => 'Không thể đọc thông báo.'], 500);
$stmt->bind_param('i', $userId);
$stmt->execute();
$countRow = $stmt->get_result()->fetch_assoc();
$stmt->close();

$stmt = $conn->prepare('SELECT id, tieu_de, noi_dung, loai, lien_ket, da_doc, ngay_tao FROM thong_bao WHERE nguoi_dung_id = ? ORDER BY ngay_tao DESC, id DESC LIMIT 10');
if (!$stmt) notificationJson(['success' => false, 'message' => 'Không thể đọc danh sách thông báo.'], 500);
$stmt->bind_param('i', $userId);
$stmt->execute();
$result = $stmt->get_result();
$items = [];
while ($row = $result->fetch_assoc()) $items[] = $row;
$stmt->close();
notificationJson(['success' => true, 'unread' => (int)($countRow['tong'] ?? 0), 'items' => $items]);
