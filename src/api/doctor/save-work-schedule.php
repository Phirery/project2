<?php
require_once '../../config/cors.php';
require_once '../../config/db.php';
require_once '../../config/session.php';
require_once '../../includes/notification-events.php';
require_once '../../includes/schedule-management.php';

require_role('bacsi');

function normalizeScheduleReferenceInput(string $value): ?string
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }

    if (preg_match('/^\d{4}-\d{2}$/', $value)) {
        return $value . '-01';
    }

    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return $value;
    }

    throw new InvalidArgumentException('Định dạng tháng không hợp lệ');
}

function getDoctorCodeForSession(mysqli $conn, int $userId): ?string
{
    $stmt = $conn->prepare("SELECT maBacSi FROM bacsi WHERE nguoiDungId = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param('i', $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row['maBacSi'] ?? null;
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    echo json_encode(['success' => false, 'message' => 'Dữ liệu không hợp lệ'], JSON_UNESCAPED_UNICODE);
    exit;
}

$referenceInput = (string)($input['month'] ?? $input['thang'] ?? $input['referenceDate'] ?? '');
$selectedCells = $input['selectedCells'] ?? $input['cells'] ?? [];
$reason = trim((string)($input['reason'] ?? $input['lyDo'] ?? ''));

$transactionStarted = false;

try {
    ensureScheduleManagementSchema($conn);

    $maBacSi = getDoctorCodeForSession($conn, (int)$_SESSION['id']);
    if (!$maBacSi) {
        throw new RuntimeException('Không tìm thấy bác sĩ');
    }

    $referenceDate = normalizeScheduleReferenceInput($referenceInput);
    if (!is_array($selectedCells)) {
        throw new InvalidArgumentException('Danh sách lịch không hợp lệ');
    }

    $plan = buildDoctorMonthlyScheduleUpdate($conn, $maBacSi, $referenceDate, $selectedCells, $reason);

    $conn->begin_transaction();
    $transactionStarted = true;

    $deletedRows = 0;
    $insertedRows = 0;
    $sundayAdded = 0;
    $sundayRemoved = 0;
    $createdCancelRequests = [];
    $existingPendingRequests = 0;

    // 1. Normalize any legacy all-day (maCa IS NULL) leave rows for future dates in this month
    //    into explicit per-shift rows only if needed, then delete NULL rows for editable dates.
    $editableStart = $plan['today'];
    $allShiftIds = array_map(static fn(array $s): int => (int)$s['maCa'], $plan['shifts']);
    foreach ($plan['leaveRowsByDate'] as $date => $dayState) {
        if ($date <= $editableStart || empty($dayState['allDay'])) {
            continue;
        }
        $delNull = $conn->prepare(
            "DELETE FROM ngaynghi WHERE maBacSi = ? AND ngayNghi = ? AND maCa IS NULL"
        );
        if ($delNull) {
            $delNull->bind_param('ss', $maBacSi, $date);
            $delNull->execute();
            $deletedRows += (int)$delNull->affected_rows;
            $delNull->close();
        }
        foreach ($allShiftIds as $shiftId) {
            $key = $date . '|' . $shiftId;
            if (!isset($plan['weekdayOffToDelete'][$key]) && !isset($dayState['shiftMap'][$shiftId])) {
                $plan['weekdayOffToInsert'][$key] = ['date' => $date, 'maCa' => $shiftId];
            }
        }
    }

    // 2. Apply direct weekday off deletions (doctor re-enabled shift)
    if (!empty($plan['weekdayOffToDelete'])) {
        $deleteLeaveStmt = $conn->prepare(
            "DELETE FROM ngaynghi WHERE maBacSi = ? AND ngayNghi = ? AND maCa = ?"
        );
        if (!$deleteLeaveStmt) {
            throw new RuntimeException('Không thể chuẩn bị cập nhật lịch tháng');
        }
        foreach ($plan['weekdayOffToDelete'] as $cell) {
            $cellDate = (string)$cell['date'];
            $cellShiftId = (int)$cell['maCa'];
            $deleteLeaveStmt->bind_param('ssi', $maBacSi, $cellDate, $cellShiftId);
            if (!$deleteLeaveStmt->execute()) {
                throw new RuntimeException('Không thể cập nhật lịch tháng: ' . $deleteLeaveStmt->error);
            }
            $deletedRows += (int)$deleteLeaveStmt->affected_rows;
        }
        $deleteLeaveStmt->close();
    }

    // 3. Apply direct weekday off insertions (empty shifts with 0 booked appointments)
    if (!empty($plan['weekdayOffToInsert'])) {
        $insertLeaveStmt = $conn->prepare(
            "INSERT INTO ngaynghi (maBacSi, ngayNghi, maCa, lyDo, loaiNghi)
             VALUES (?, ?, ?, ?, 'lich_thang')"
        );
        if (!$insertLeaveStmt) {
            throw new RuntimeException('Không thể chuẩn bị lưu lịch tháng');
        }
        foreach ($plan['weekdayOffToInsert'] as $cell) {
            $cellDate = (string)$cell['date'];
            $cellShiftId = (int)$cell['maCa'];
            $cellReason = $reason !== '' ? $reason : 'Bác sĩ xếp lại lịch làm việc';
            $insertLeaveStmt->bind_param('ssis', $maBacSi, $cellDate, $cellShiftId, $cellReason);
            if (!$insertLeaveStmt->execute()) {
                throw new RuntimeException('Không thể lưu lịch tháng: ' . $insertLeaveStmt->error);
            }
            $insertedRows++;
        }
        $insertLeaveStmt->close();
    }

    // 4. Apply Sunday opt-in insertions
    if (!empty($plan['sundayToInsert'])) {
        $insertSunStmt = $conn->prepare(
            "INSERT IGNORE INTO lich_lam_viec_chunhat (maBacSi, ngayLam, maCa, ghiChu)
             VALUES (?, ?, ?, ?)"
        );
        if (!$insertSunStmt) {
            throw new RuntimeException('Không thể chuẩn bị đăng ký lịch Chủ nhật');
        }
        foreach ($plan['sundayToInsert'] as $cell) {
            $cellDate = (string)$cell['date'];
            $cellShiftId = (int)$cell['maCa'];
            $note = $reason !== '' ? $reason : 'Bác sĩ đăng ký làm Chủ nhật';
            $insertSunStmt->bind_param('ssis', $maBacSi, $cellDate, $cellShiftId, $note);
            if (!$insertSunStmt->execute()) {
                throw new RuntimeException('Không thể lưu lịch Chủ nhật: ' . $insertSunStmt->error);
            }
            $sundayAdded += (int)$insertSunStmt->affected_rows;
        }
        $insertSunStmt->close();
    }

    // 5. Apply direct Sunday opt-in deletions (empty shifts with 0 booked appointments)
    if (!empty($plan['sundayToDelete'])) {
        $deleteSunStmt = $conn->prepare(
            "DELETE FROM lich_lam_viec_chunhat WHERE maBacSi = ? AND ngayLam = ? AND maCa = ?"
        );
        if (!$deleteSunStmt) {
            throw new RuntimeException('Không thể chuẩn bị cập nhật lịch Chủ nhật');
        }
        foreach ($plan['sundayToDelete'] as $cell) {
            $cellDate = (string)$cell['date'];
            $cellShiftId = (int)$cell['maCa'];
            $deleteSunStmt->bind_param('ssi', $maBacSi, $cellDate, $cellShiftId);
            if (!$deleteSunStmt->execute()) {
                throw new RuntimeException('Không thể xóa lịch Chủ nhật: ' . $deleteSunStmt->error);
            }
            $sundayRemoved += (int)$deleteSunStmt->affected_rows;
        }
        $deleteSunStmt->close();
    }

    // 6. Create admin approval requests for any cancelled shifts that ALREADY have booked appointments
    if (!empty($plan['shiftsRequiringApproval'])) {
        $insertReqStmt = $conn->prepare(
            "INSERT INTO yeu_cau_huy_ca
                (maBacSi, ngayHuy, maCa, lyDo, soLichAnhHuong, nguonYeuCau, trangThai)
             VALUES (?, ?, ?, ?, ?, 'lich_thang', 'Chờ duyệt')"
        );
        if (!$insertReqStmt) {
            throw new RuntimeException('Không thể chuẩn bị yêu cầu duyệt hủy ca');
        }
        foreach ($plan['shiftsRequiringApproval'] as $item) {
            if (!empty($item['alreadyPending'])) {
                $existingPendingRequests++;
                continue;
            }
            $reqDate = (string)$item['date'];
            $reqShiftId = (int)$item['maCa'];
            $reqBookedCount = (int)$item['bookedCount'];
            $reqReason = $plan['cancelReason'];

            $insertReqStmt->bind_param('ssisi', $maBacSi, $reqDate, $reqShiftId, $reqReason, $reqBookedCount);
            if (!$insertReqStmt->execute()) {
                throw new RuntimeException('Không thể gửi yêu cầu duyệt hủy ca: ' . $insertReqStmt->error);
            }
            $requestId = (int)$conn->insert_id;

            notifyAdminShiftCancelRequested(
                $conn,
                $requestId,
                $maBacSi,
                $reqDate,
                $reqShiftId,
                $reqBookedCount,
                $reqReason
            );

            $createdCancelRequests[] = [
                'id' => $requestId,
                'date' => $reqDate,
                'maCa' => $reqShiftId,
                'bookedCount' => $reqBookedCount
            ];
        }
        $insertReqStmt->close();
    }

    // 7. Send at most ONE consolidated admin summary notification if direct schedule changes occurred
    $directChangesCount = $deletedRows + $insertedRows + $sundayAdded + $sundayRemoved;
    $freshSchedule = buildDoctorMonthlySchedule($conn, $maBacSi, $referenceDate);

    if ($directChangesCount > 0) {
        $monthParts = explode('-', $freshSchedule['month']);
        $monthLabel = count($monthParts) === 2 ? ($monthParts[1] . '/' . $monthParts[0]) : $freshSchedule['month'];
        notifyAdminDoctorScheduleUpdated(
            $conn,
            $maBacSi,
            $monthLabel,
            (int)$freshSchedule['summary']['workingCells'],
            (int)$freshSchedule['summary']['offCells'],
            (int)$freshSchedule['summary']['sundayWorkingCells'],
            count($createdCancelRequests)
        );
    }

    $conn->commit();
    $transactionStarted = false;

    $messageParts = [];
    if ($directChangesCount > 0) {
        $messageParts[] = 'Đã cập nhật lịch làm việc thành công!';
    }
    if (!empty($createdCancelRequests)) {
        $messageParts[] = 'Đã gửi ' . count($createdCancelRequests) . ' yêu cầu hủy ca (đang có bệnh nhân đặt) tới quản trị viên để duyệt.';
    }
    if ($existingPendingRequests > 0) {
        $messageParts[] = "Có {$existingPendingRequests} ca đã gửi yêu cầu hủy trước đó và đang chờ quản trị viên duyệt.";
    }
    if (empty($messageParts)) {
        $messageParts[] = 'Không có thay đổi mới nào trong các ngày có thể chỉnh sửa.';
    }

    echo json_encode([
        'success' => true,
        'message' => implode(' ', $messageParts),
        'data' => [
            'schedule' => $freshSchedule,
            'directChangesCount' => $directChangesCount,
            'deletedRows' => $deletedRows,
            'insertedRows' => $insertedRows,
            'sundayAdded' => $sundayAdded,
            'sundayRemoved' => $sundayRemoved,
            'pendingCancelRequests' => $createdCancelRequests,
            'existingPendingRequests' => $existingPendingRequests,
            'affectedAppointments' => 0
        ]
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    if ($transactionStarted) {
        $conn->rollback();
    }

    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ], JSON_UNESCAPED_UNICODE);
}

$conn->close();
?>
