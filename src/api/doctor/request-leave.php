<?php
// request-leave.php
require_once '../../config/cors.php';
require_once '../../config/db.php';
require_once '../../config/session.php';
require_once '../../includes/notification-events.php';
require_once '../../includes/schedule-management.php';

require_role('bacsi');

$input = json_decode(file_get_contents('php://input'), true);

if (!isset($input['ngayNghi']) || !isset($input['lyDo'])) {
    echo json_encode(['success' => false, 'message' => 'Thiếu thông tin'], JSON_UNESCAPED_UNICODE);
    exit;
}

$stmt = $conn->prepare("SELECT maBacSi FROM bacsi WHERE nguoiDungId = ?");
$stmt->bind_param("i", $_SESSION['id']);
$stmt->execute();
$maBacSi = $stmt->get_result()->fetch_assoc()['maBacSi'] ?? null;
$stmt->close();

if (!$maBacSi) {
    echo json_encode(['success' => false, 'message' => 'Không tìm thấy bác sĩ'], JSON_UNESCAPED_UNICODE);
    exit;
}

$ngayNghi = trim((string)$input['ngayNghi']);
$maCa = isset($input['maCa']) && $input['maCa'] !== '' && $input['maCa'] !== null ? (int)$input['maCa'] : null;
$lyDo = trim((string)$input['lyDo']);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngayNghi)) {
    echo json_encode(['success' => false, 'message' => 'Ngày nghỉ không hợp lệ'], JSON_UNESCAPED_UNICODE);
    exit;
}

$tomorrow = date('Y-m-d', strtotime('+1 day'));
if ($ngayNghi < $tomorrow) {
    echo json_encode(['success' => false, 'message' => 'Chỉ được xin nghỉ từ ngày mai trở đi'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($lyDo === '') {
    echo json_encode(['success' => false, 'message' => 'Vui lòng nhập lý do xin nghỉ'], JSON_UNESCAPED_UNICODE);
    exit;
}

$transactionStarted = false;

try {
    ensureScheduleManagementSchema($conn);
    $conn->begin_transaction();
    $transactionStarted = true;

    $targetShifts = $maCa !== null ? [$maCa] : [1, 2];
    $isSunday = isScheduleSunday($ngayNghi);

    $pendingRequests = [];
    $directShifts = [];
    $firstInsertedLeaveId = null;

    foreach ($targetShifts as $shiftId) {
        // Count active appointments in this shift
        $countStmt = $conn->prepare(
            "SELECT COUNT(*) AS cnt
             FROM lichkham
             WHERE maBacSi = ?
               AND ngayKham = ?
               AND maCa = ?
               AND trangThai IN ('Chờ', 'Đã đặt')"
        );
        $countStmt->bind_param('ssi', $maBacSi, $ngayNghi, $shiftId);
        $countStmt->execute();
        $bookedCount = (int)($countStmt->get_result()->fetch_assoc()['cnt'] ?? 0);
        $countStmt->close();

        if ($bookedCount > 0) {
            // Check if a pending approval request already exists
            $dupStmt = $conn->prepare(
                "SELECT id FROM yeu_cau_huy_ca
                 WHERE maBacSi = ? AND ngayHuy = ? AND maCa = ? AND trangThai = 'Chờ duyệt'
                 LIMIT 1"
            );
            $dupStmt->bind_param('ssi', $maBacSi, $ngayNghi, $shiftId);
            $dupStmt->execute();
            $existing = $dupStmt->get_result()->fetch_assoc();
            $dupStmt->close();

            if (!$existing) {
                $reqStmt = $conn->prepare(
                    "INSERT INTO yeu_cau_huy_ca
                        (maBacSi, ngayHuy, maCa, lyDo, soLichAnhHuong, nguonYeuCau, trangThai)
                     VALUES (?, ?, ?, ?, ?, 'nghi_dot_xuat', 'Chờ duyệt')"
                );
                $reqStmt->bind_param('ssisi', $maBacSi, $ngayNghi, $shiftId, $lyDo, $bookedCount);
                if (!$reqStmt->execute()) {
                    throw new Exception('Không thể gửi yêu cầu duyệt hủy ca: ' . $reqStmt->error);
                }
                $requestId = (int)$conn->insert_id;
                $reqStmt->close();

                notifyAdminShiftCancelRequested($conn, $requestId, $maBacSi, $ngayNghi, $shiftId, $bookedCount, $lyDo);
                $pendingRequests[] = ['id' => $requestId, 'maCa' => $shiftId, 'bookedCount' => $bookedCount];
            } else {
                $pendingRequests[] = ['id' => (int)$existing['id'], 'maCa' => $shiftId, 'bookedCount' => $bookedCount, 'alreadyPending' => true];
            }
            continue;
        }

        // No booked appointments -> apply leave immediately
        if ($isSunday) {
            $delSun = $conn->prepare(
                "DELETE FROM lich_lam_viec_chunhat WHERE maBacSi = ? AND ngayLam = ? AND maCa = ?"
            );
            $delSun->bind_param('ssi', $maBacSi, $ngayNghi, $shiftId);
            $delSun->execute();
            $delSun->close();
        } else {
            $existsLeave = $conn->prepare(
                "SELECT maNghi FROM ngaynghi WHERE maBacSi = ? AND ngayNghi = ? AND maCa = ? LIMIT 1"
            );
            $existsLeave->bind_param('ssi', $maBacSi, $ngayNghi, $shiftId);
            $existsLeave->execute();
            $leaveRow = $existsLeave->get_result()->fetch_assoc();
            $existsLeave->close();

            if (!$leaveRow) {
                $insLeave = $conn->prepare(
                    "INSERT INTO ngaynghi (maBacSi, ngayNghi, maCa, lyDo, loaiNghi)
                     VALUES (?, ?, ?, ?, 'nghi_dot_xuat')"
                );
                $insLeave->bind_param('ssis', $maBacSi, $ngayNghi, $shiftId, $lyDo);
                if (!$insLeave->execute()) {
                    throw new Exception('Không thể tạo đơn nghỉ phép: ' . $insLeave->error);
                }
                if ($firstInsertedLeaveId === null) {
                    $firstInsertedLeaveId = (int)$conn->insert_id;
                }
                $insLeave->close();
            }
        }
        $directShifts[] = $shiftId;
    }

    if (!empty($directShifts)) {
        $notifyShift = count($directShifts) >= 2 ? null : $directShifts[0];
        notifyAdminDoctorEmergencyLeave($conn, $maBacSi, $ngayNghi, $notifyShift, $lyDo, $firstInsertedLeaveId);
    }

    $conn->commit();
    $transactionStarted = false;

    $messages = [];
    if (!empty($directShifts)) {
        $messages[] = 'Đã ghi nhận nghỉ phép cho ' . count($directShifts) . ' ca trống.';
    }
    if (!empty($pendingRequests)) {
        $messages[] = 'Đã gửi ' . count($pendingRequests) . ' yêu cầu hủy ca (đang có bệnh nhân đặt) tới quản trị viên để duyệt.';
    }

    echo json_encode([
        'success' => true,
        'message' => implode(' ', $messages),
        'pendingApproval' => !empty($pendingRequests),
        'pendingRequests' => $pendingRequests,
        'directShifts' => $directShifts,
        'affectedAppointments' => 0
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    if ($transactionStarted) {
        $conn->rollback();
    }
    echo json_encode(['success' => false, 'message' => 'Lỗi: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE);
}

$conn->close();
?>
