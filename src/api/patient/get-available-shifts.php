<?php
require_once '../../config/cors.php';
require_once '../../config/db.php';
require_once '../../includes/schedule-management.php';


$maBacSi = $_GET['maBacSi'] ?? '';
$ngayKham = $_GET['ngayKham'] ?? '';

if (empty($maBacSi) || empty($ngayKham)) {
    echo json_encode([
        'success' => false,
        'message' => 'Thiếu thông tin'
    ]);
    exit;
}

try {
    ensureScheduleManagementSchema($conn);
    $shiftRows = getShiftRows($conn);
    
    $shifts = [];
    foreach ($shiftRows as $row) {
        $maCa = (int)$row['maCa'];
        $avail = getDoctorShiftAvailability($conn, $maBacSi, $ngayKham, $maCa);
        $shifts[] = [
            'maCa' => $maCa,
            'tenCa' => $row['tenCa'],
            'gioBatDau' => $row['gioBatDau'],
            'gioKetThuc' => $row['gioKetThuc'],
            'available' => $avail['working'],
            'reason' => $avail['reason']
        ];
    }
    
    echo json_encode([
        'success' => true,
        'data' => $shifts
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Lỗi: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}

$conn->close();
?>