<?php
require_once '../../config/cors.php';
require_once '../../config/db.php';
require_once '../../config/session.php';
require_once '../../includes/api-helper.php';
require_once '../../includes/mail-events.php';
require_once '../../includes/notification-events.php';
require_once '../../includes/schedule-management.php';

api_require_method('POST');
require_role('quantri');

$input = api_json_input();
$requestId = (int)($input['requestId'] ?? $input['id'] ?? 0);
$action = strtolower(trim((string)($input['action'] ?? '')));
$adminNote = trim((string)($input['adminNote'] ?? $input['ghiChuAdmin'] ?? ''));

if ($requestId <= 0 || !in_array($action, ['approve', 'reject'], true)) {
    api_error('Thiếu mã yêu cầu hoặc hành động không hợp lệ (approve/reject)', 422);
}

$transactionStarted = false;

try {
    ensureScheduleManagementSchema($conn);
    $conn->begin_transaction();
    $transactionStarted = true;

    $stmt = $conn->prepare(
        "SELECT id, maBacSi, ngayHuy, maCa, lyDo, trangThai
         FROM yeu_cau_huy_ca
         WHERE id = ?
         LIMIT 1
         FOR UPDATE"
    );
    if (!$stmt) {
        throw new RuntimeException('Không thể truy vấn yêu cầu hủy ca');
    }
    $stmt->bind_param('i', $requestId);
    $stmt->execute();
    $req = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$req) {
        $conn->rollback();
        api_error('Không tìm thấy yêu cầu hủy ca', 404);
    }

    if ($req['trangThai'] !== 'Chờ duyệt') {
        $conn->rollback();
        api_error('Yêu cầu này đã được xử lý trước đó (' . $req['trangThai'] . ')', 409);
    }

    $maBacSi = (string)$req['maBacSi'];
    $ngayHuy = (string)$req['ngayHuy'];
    $maCa = (int)$req['maCa'];
    $reason = (string)$req['lyDo'];
    $adminUserId = (int)$_SESSION['id'];
    $decision = $action === 'approve' ? 'Đã duyệt' : 'Từ chối';
    $cancelledAppointmentIds = [];

    if ($action === 'approve') {
        // 1. Mark shift OFF
        if (isScheduleSunday($ngayHuy)) {
            $delSun = $conn->prepare(
                "DELETE FROM lich_lam_viec_chunhat WHERE maBacSi = ? AND ngayLam = ? AND maCa = ?"
            );
            $delSun->bind_param('ssi', $maBacSi, $ngayHuy, $maCa);
            $delSun->execute();
            $delSun->close();
        } else {
            $dupLeave = $conn->prepare(
                "SELECT maNghi FROM ngaynghi WHERE maBacSi = ? AND ngayNghi = ? AND maCa = ? LIMIT 1"
            );
            $dupLeave->bind_param('ssi', $maBacSi, $ngayHuy, $maCa);
            $dupLeave->execute();
            $hasLeave = $dupLeave->get_result()->num_rows > 0;
            $dupLeave->close();

            if (!$hasLeave) {
                $insLeave = $conn->prepare(
                    "INSERT INTO ngaynghi (maBacSi, ngayNghi, maCa, lyDo, loaiNghi)
                     VALUES (?, ?, ?, ?, 'nghi_dot_xuat')"
                );
                $insLeave->bind_param('ssis', $maBacSi, $ngayHuy, $maCa, $reason);
                if (!$insLeave->execute()) {
                    throw new RuntimeException('Không thể ghi nhận ca nghỉ: ' . $insLeave->error);
                }
                $insLeave->close();
            }
        }

        // 2. Lock and cancel all active appointments in that shift
        $apptStmt = $conn->prepare(
            "SELECT maLichKham
             FROM lichkham
             WHERE maBacSi = ?
               AND ngayKham = ?
               AND maCa = ?
               AND trangThai IN ('Chờ', 'Đã đặt')
             FOR UPDATE"
        );
        $apptStmt->bind_param('ssi', $maBacSi, $ngayHuy, $maCa);
        $apptStmt->execute();
        $apptRes = $apptStmt->get_result();
        $activeIds = [];
        while ($row = $apptRes->fetch_assoc()) {
            $activeIds[] = (int)$row['maLichKham'];
        }
        $apptStmt->close();

        $cancelReason = 'Bác sĩ hủy ca (đã được quản trị duyệt): ' . $reason;
        if (!empty($activeIds)) {
            $updAppt = $conn->prepare(
                "UPDATE lichkham
                 SET trangThai = 'Hủy',
                     nguoiHuy = 'bacsi',
                     ghiChu = CONCAT(COALESCE(ghiChu, ''), '\n[Lý do hủy]: ', ?)
                 WHERE maLichKham = ?
                   AND trangThai IN ('Chờ', 'Đã đặt')"
            );
            foreach ($activeIds as $maLichKham) {
                $updAppt->bind_param('si', $cancelReason, $maLichKham);
                if (!$updAppt->execute()) {
                    throw new RuntimeException('Không thể hủy lịch hẹn #' . $maLichKham);
                }
                if ($updAppt->affected_rows > 0) {
                    $cancelledAppointmentIds[] = $maLichKham;
                    notifyAppointmentCancelled($conn, $maLichKham, 'bacsi', $cancelReason);
                }
            }
            $updAppt->close();
        }
    }

    // 3. Update request status & sync admin notification + notify doctor
    $updReq = $conn->prepare(
        "UPDATE yeu_cau_huy_ca
         SET trangThai = ?,
             nguoiDuyet = ?,
             thoiGianDuyet = NOW(),
             ghiChuAdmin = ?,
             soLichAnhHuong = CASE WHEN ? = 'Đã duyệt' THEN ? ELSE soLichAnhHuong END
         WHERE id = ?"
    );
    $cancelledCount = count($cancelledAppointmentIds);
    $updReq->bind_param('sissii', $decision, $adminUserId, $adminNote, $decision, $cancelledCount, $requestId);
    if (!$updReq->execute()) {
        throw new RuntimeException('Không thể cập nhật trạng thái yêu cầu');
    }
    $updReq->close();

    syncAdminShiftCancelStatus($conn, $requestId, $decision);
    notifyDoctorShiftCancelReviewed($conn, $maBacSi, $ngayHuy, $maCa, $decision, $adminNote, $cancelledCount);

    $conn->commit();
    $transactionStarted = false;

    // 4. Send cancellation emails outside transaction
    $mailSummary = ['attempted' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0];
    if ($action === 'approve' && !empty($cancelledAppointmentIds)) {
        $cancelReason = 'Bác sĩ hủy ca (đã được quản trị duyệt): ' . $reason;
        foreach ($cancelledAppointmentIds as $maLichKham) {
            try {
                $mailSummary['attempted']++;
                $mailResult = sendAppointmentCancelledEmails($conn, $maLichKham, 'bacsi', $cancelReason);
                $patientMail = $mailResult['results']['patient'] ?? null;
                if ($patientMail && !empty($patientMail['success'])) {
                    $mailSummary['sent']++;
                } elseif ($patientMail && (($patientMail['reason'] ?? '') === 'send_failed')) {
                    $mailSummary['failed']++;
                } else {
                    $mailSummary['skipped']++;
                }
            } catch (Throwable $mailError) {
                $mailSummary['failed']++;
                error_log('Review shift cancel mail error: ' . $mailError->getMessage());
            }
        }
    }

    $msg = $action === 'approve'
        ? "Đã duyệt hủy ca và hủy {$cancelledCount} lịch hẹn bị ảnh hưởng."
        : 'Đã từ chối yêu cầu hủy ca. Ca làm việc của bác sĩ vẫn giữ nguyên.';

    api_success([
        'requestId' => $requestId,
        'trangThai' => $decision,
        'cancelledAppointments' => $cancelledCount,
        'mailSummary' => $mailSummary
    ], $msg);
} catch (Throwable $e) {
    if ($transactionStarted) {
        $conn->rollback();
    }
    api_error('Lỗi xử lý yêu cầu hủy ca: ' . $e->getMessage(), 500);
}

$conn->close();
