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
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    ensureScheduleManagementSchema($conn);

    $doctorStmt = $conn->prepare("
        SELECT COUNT(*) AS count
        FROM bacsi bs
        JOIN nguoidung nd ON bs.nguoiDungId = nd.id
        WHERE bs.maBacSi = ?
          AND nd.isDeleted = 0
    ");
    $doctorStmt->bind_param("s", $maBacSi);
    $doctorStmt->execute();
    $doctorExists = (int)($doctorStmt->get_result()->fetch_assoc()['count'] ?? 0) > 0;
    $doctorStmt->close();

    if (!$doctorExists) {
        echo json_encode([
            'success' => false,
            'message' => 'Bác sĩ không tồn tại hoặc đã ngừng hoạt động'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $timezone = new DateTimeZone('Asia/Ho_Chi_Minh');
    $today = new DateTime('now', $timezone);
    $today->setTime(0, 0, 0);

    $maxDate = (clone $today)->modify('+14 days');

    $checkDate = new DateTime($ngayKham, $timezone);
    $checkDate->setTime(0, 0, 0);

    if ($checkDate < $today || $checkDate > $maxDate) {
        echo json_encode([
            'success' => false,
            'message' => 'Chỉ có thể xem lịch trong vòng 14 ngày tới'
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $shiftAvailMap = [];
    foreach ([1, 2] as $shiftId) {
        $shiftAvailMap[$shiftId] = getDoctorShiftAvailability($conn, $maBacSi, $ngayKham, $shiftId);
    }

    $scheduleSlots = getScheduleSlotsForDate($conn, $ngayKham);

    $schedule = [
        'caSang' => [],
        'caChieu' => []
    ];

    foreach ($scheduleSlots as $row) {
        $maCa = (int)$row['maCa'];
        $isBooked = findDoctorOverlap(
            $conn,
            $maBacSi,
            $ngayKham,
            $row['gioBatDau'],
            $row['gioKetThuc']
        ) !== null;
        $shiftAvail = $shiftAvailMap[$maCa] ?? getDoctorShiftAvailability($conn, $maBacSi, $ngayKham, $maCa);
        $isDoctorOff = !$shiftAvail['working'];

        $status = 'available';
        $reason = null;

        if ($isDoctorOff) {
            $status = 'unavailable';
            $reason = $shiftAvail['reason'] ?? 'Bác sĩ không có lịch khám';
        } elseif ($isBooked) {
            $status = 'unavailable';
            $reason = 'Đã có người đặt';
        }

        $slot = [
            'maSuat' => (int)$row['maSuat'],
            'gioBatDau' => substr($row['gioBatDau'], 0, 5),
            'gioKetThuc' => substr($row['gioKetThuc'], 0, 5),
            'status' => $status,
            'reason' => $reason
        ];

        if ($maCa === 1) {
            $schedule['caSang'][] = $slot;
        } else {
            $schedule['caChieu'][] = $slot;
        }
    }

    echo json_encode([
        'success' => true,
        'data' => $schedule
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Lỗi: ' . $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}

$conn->close();
?>
