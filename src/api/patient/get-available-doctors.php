<?php
require_once '../../config/cors.php';
require_once '../../config/db.php';
require_once '../../includes/schedule-management.php';

$maChuyenKhoa = $_GET['maChuyenKhoa'] ?? '';
$ngayKham = $_GET['ngayKham'] ?? '';

if (empty($maChuyenKhoa) || empty($ngayKham)) {
    echo json_encode([
        'success' => false,
        'message' => 'Thiếu thông tin'
    ]);
    exit;
}

try {
    ensureScheduleManagementSchema($conn);
    $shifts = getShiftRows($conn);
    $shiftIds = array_map(static fn(array $s): int => (int)$s['maCa'], $shifts);

    $stmt = $conn->prepare("
        SELECT 
            bs.maBacSi, 
            bs.tenBacSi, 
            ck.tenChuyenKhoa
        FROM bacsi bs
        JOIN nguoidung nd ON bs.nguoiDungId = nd.id
        JOIN chuyenkhoa ck ON bs.maChuyenKhoa = ck.maChuyenKhoa
        WHERE bs.maChuyenKhoa = ?
          AND nd.isDeleted = 0
        ORDER BY bs.tenBacSi
    ");
    $stmt->bind_param("s", $maChuyenKhoa);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $doctors = [];
    while ($row = $result->fetch_assoc()) {
        $isAvailable = false;
        foreach ($shiftIds as $shiftId) {
            $avail = getDoctorShiftAvailability($conn, (string)$row['maBacSi'], $ngayKham, $shiftId);
            if ($avail['working']) {
                $isAvailable = true;
                break;
            }
        }

        $doctors[] = [
            'maBacSi' => $row['maBacSi'],
            'tenBacSi' => $row['tenBacSi'],
            'tenChuyenKhoa' => $row['tenChuyenKhoa'],
            'available' => $isAvailable
        ];
    }
    
    echo json_encode([
        'success' => true,
        'data' => $doctors
    ], JSON_UNESCAPED_UNICODE);
    
    $stmt->close();
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Lỗi: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}

$conn->close();
?>