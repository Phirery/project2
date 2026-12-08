<?php
// request-password-reset.php
require_once '../../config/cors.php';
require_once '../../config/db.php';
require_once '../../config/session.php';
require_once '../../includes/notification-events.php';

$nguoiDungId = $_SESSION['id'];
$vaiTro = $_SESSION['vaiTro'];

if ($vaiTro === 'quantri') {
    echo json_encode(['success' => false, 'message' => 'Quản trị viên không cần yêu cầu reset mật khẩu']);
    exit;
}

try {
    // Kiểm tra xem có yêu cầu đang chờ không
    $checkStmt = $conn->prepare("
        SELECT id FROM doimatkhau 
        WHERE nguoiDungId = ? AND trangThai = 'Chờ'
    ");
    $checkStmt->bind_param("i", $nguoiDungId);
    $checkStmt->execute();
    if ($checkStmt->get_result()->num_rows > 0) {
        throw new Exception('Bạn đã có yêu cầu đang chờ xử lý!');
    }
    $checkStmt->close();
    
    // Tạo yêu cầu mới và gửi thông báo cho Admin (thay thế trigger after_doimatkhau_insert)
    $stmt = $conn->prepare("
        INSERT INTO doimatkhau (nguoiDungId) VALUES (?)
    ");
    $stmt->bind_param("i", $nguoiDungId);
    
    if ($stmt->execute()) {
        $requestId = (int)$conn->insert_id;
        $stmt->close();
        notifyAdminPasswordResetRequested($conn, $requestId, (int)$nguoiDungId);
        echo json_encode(['success' => true, 'message' => 'Yêu cầu đã được gửi!']);
    } else {
        $stmt->close();
        throw new Exception('Lỗi khi gửi yêu cầu');
    }
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
$conn->close();
?>