<?php

/**
 * Centralized in-app notification helpers replacing legacy database triggers:
 * - after_doimatkhau_insert / after_doimatkhau_update
 * - after_lichkham_insert / after_lichkham_update
 * - after_ngaynghi_insert / after_ngaynghi_delete
 *
 * All functions are safe to call inside or outside an active DB transaction.
 */

if (!function_exists('notifFormatDateVN')) {
    function notifFormatDateVN(?string $date): string
    {
        if (!$date || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return '(chưa có ngày)';
        }
        $ts = strtotime($date);
        return $ts ? date('d/m/Y', $ts) : $date;
    }
}

if (!function_exists('notifGetShiftName')) {
    function notifGetShiftName(mysqli $conn, ?int $maCa): string
    {
        if ($maCa === null || $maCa <= 0) {
            return 'Cả ngày';
        }
        $stmt = $conn->prepare("SELECT tenCa FROM calamviec WHERE maCa = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param('i', $maCa);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            if (!empty($row['tenCa'])) {
                return (string)$row['tenCa'];
            }
        }
        return $maCa === 1 ? 'Ca sáng' : ($maCa === 2 ? 'Ca chiều' : 'Ca #' . $maCa);
    }
}

if (!function_exists('notifGetDoctorInfo')) {
    function notifGetDoctorInfo(mysqli $conn, string $maBacSi): array
    {
        $stmt = $conn->prepare("SELECT tenBacSi, nguoiDungId FROM bacsi WHERE maBacSi = ? LIMIT 1");
        if (!$stmt) {
            return ['tenBacSi' => $maBacSi, 'nguoiDungId' => 0];
        }
        $stmt->bind_param('s', $maBacSi);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return [
            'tenBacSi' => (string)($row['tenBacSi'] ?? $maBacSi),
            'nguoiDungId' => (int)($row['nguoiDungId'] ?? 0)
        ];
    }
}

if (!function_exists('notifyAdminPasswordResetRequested')) {
    function notifyAdminPasswordResetRequested(mysqli $conn, int $requestId, int $userId): void
    {
        $stmt = $conn->prepare("SELECT tenDangNhap, soDienThoai, vaiTro FROM nguoidung WHERE id = ? LIMIT 1");
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            return;
        }

        $userName = (string)($user['tenDangNhap'] ?? '');
        $userPhone = (string)($user['soDienThoai'] ?? '');
        $userRole = (string)($user['vaiTro'] ?? '');
        $content = "Người dùng {$userName} ({$userRole}) yêu cầu cấp lại mật khẩu";

        $insert = $conn->prepare(
            "INSERT INTO thongbaoadmin
                (maYeuCau, nguoiDungId, soDienThoai, loai, tieuDe, noiDung, thoiGian, daXem, trangThai)
             VALUES (?, ?, ?, 'Cấp lại mật khẩu', 'Yêu cầu cấp lại mật khẩu', ?, NOW(), 0, 'Chờ')"
        );
        if (!$insert) {
            return;
        }
        $insert->bind_param('iiss', $requestId, $userId, $userPhone, $content);
        $insert->execute();
        $insert->close();
    }
}

if (!function_exists('syncAdminPasswordResetStatus')) {
    function syncAdminPasswordResetStatus(mysqli $conn, int $requestId, string $newStatus, ?string $processedAt = null): void
    {
        if ($processedAt !== null && $processedAt !== '') {
            $stmt = $conn->prepare(
                "UPDATE thongbaoadmin
                 SET trangThai = ?, thoiGianXuLy = ?
                 WHERE maYeuCau = ?"
            );
            if ($stmt) {
                $stmt->bind_param('ssi', $newStatus, $processedAt, $requestId);
                $stmt->execute();
                $stmt->close();
            }
            return;
        }

        $stmt = $conn->prepare(
            "UPDATE thongbaoadmin
             SET trangThai = ?, thoiGianXuLy = NOW()
             WHERE maYeuCau = ?"
        );
        if ($stmt) {
            $stmt->bind_param('si', $newStatus, $requestId);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('notifyDoctorNewAppointment')) {
    function notifyDoctorNewAppointment(mysqli $conn, int $maLichKham): void
    {
        $stmt = $conn->prepare(
            "SELECT
                lk.maLichKham,
                lk.maBacSi,
                lk.ngayKham,
                lk.ghiChu,
                bn.tenBenhNhan,
                ca.tenCa
             FROM lichkham lk
             LEFT JOIN benhnhan bn ON lk.maBenhNhan = bn.maBenhNhan
             LEFT JOIN calamviec ca ON lk.maCa = ca.maCa
             WHERE lk.maLichKham = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('i', $maLichKham);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row || empty($row['maBacSi'])) {
            return;
        }

        // Deduplicate: do not insert duplicate 'Đặt lịch' for the same appointment
        $dup = $conn->prepare(
            "SELECT 1 FROM thongbaolichkham WHERE maLichKham = ? AND loai = 'Đặt lịch' LIMIT 1"
        );
        if ($dup) {
            $dup->bind_param('i', $maLichKham);
            $dup->execute();
            $exists = $dup->get_result()->num_rows > 0;
            $dup->close();
            if ($exists) {
                return;
            }
        }

        $patientName = (string)($row['tenBenhNhan'] ?? 'Bệnh nhân');
        $appointmentDate = notifFormatDateVN($row['ngayKham'] ?? null);
        $shiftName = (string)($row['tenCa'] ?? 'Ca khám');
        $note = trim((string)($row['ghiChu'] ?? ''));
        $noteText = $note !== '' ? '. Ghi chú: ' . $note : '';

        $content = "Bệnh nhân {$patientName} đã đặt lịch khám vào ngày {$appointmentDate} - {$shiftName}{$noteText}";
        $maBacSi = (string)$row['maBacSi'];

        $insert = $conn->prepare(
            "INSERT INTO thongbaolichkham (maBacSi, maLichKham, loai, tieuDe, noiDung, thoiGian, daXem)
             VALUES (?, ?, 'Đặt lịch', 'Lịch khám mới', ?, NOW(), 0)"
        );
        if ($insert) {
            $insert->bind_param('sis', $maBacSi, $maLichKham, $content);
            $insert->execute();
            $insert->close();
        }
    }
}

if (!function_exists('notifyAppointmentCancelled')) {
    function notifyAppointmentCancelled(mysqli $conn, int $maLichKham, string $actor, string $reason = ''): void
    {
        $stmt = $conn->prepare(
            "SELECT
                lk.maLichKham,
                lk.maBenhNhan,
                lk.maBacSi,
                lk.ngayKham,
                lk.ghiChu,
                bn.tenBenhNhan,
                ca.tenCa
             FROM lichkham lk
             LEFT JOIN benhnhan bn ON lk.maBenhNhan = bn.maBenhNhan
             LEFT JOIN calamviec ca ON lk.maCa = ca.maCa
             WHERE lk.maLichKham = ?
             LIMIT 1"
        );
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('i', $maLichKham);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return;
        }

        $cleanReason = trim($reason);
        if ($cleanReason === '' && !empty($row['ghiChu']) && strpos((string)$row['ghiChu'], '[Lý do hủy]:') !== false) {
            $parts = explode('[Lý do hủy]:', (string)$row['ghiChu']);
            $cleanReason = trim((string)end($parts));
        }
        if ($cleanReason === '') {
            $cleanReason = 'Không có lý do cụ thể';
        }

        $appointmentDate = notifFormatDateVN($row['ngayKham'] ?? null);
        $shiftName = (string)($row['tenCa'] ?? 'Ca khám');
        $patientName = (string)($row['tenBenhNhan'] ?? 'Bệnh nhân');
        $cancelActor = strtolower(trim($actor));

        if ($cancelActor === 'benhnhan') {
            $maBacSi = (string)($row['maBacSi'] ?? '');
            if ($maBacSi === '') {
                return;
            }
            $dup = $conn->prepare(
                "SELECT 1 FROM thongbaolichkham WHERE maLichKham = ? AND loai = 'Hủy lịch' LIMIT 1"
            );
            if ($dup) {
                $dup->bind_param('i', $maLichKham);
                $dup->execute();
                $exists = $dup->get_result()->num_rows > 0;
                $dup->close();
                if ($exists) {
                    return;
                }
            }
            $content = "Bệnh nhân {$patientName} đã hủy lịch khám ngày {$appointmentDate} - {$shiftName}. Lý do: {$cleanReason}";
            $insert = $conn->prepare(
                "INSERT INTO thongbaolichkham (maBacSi, maLichKham, loai, tieuDe, noiDung, thoiGian, daXem)
                 VALUES (?, ?, 'Hủy lịch', 'Lịch khám đã hủy', ?, NOW(), 0)"
            );
            if ($insert) {
                $insert->bind_param('sis', $maBacSi, $maLichKham, $content);
                $insert->execute();
                $insert->close();
            }
            return;
        }

        if (in_array($cancelActor, ['bacsi', 'quantri', 'hethong'], true)) {
            $maBenhNhan = (string)($row['maBenhNhan'] ?? '');
            if ($maBenhNhan === '') {
                return;
            }
            $sourceMap = [
                'bacsi' => 'Bác sĩ',
                'quantri' => 'Quản trị viên',
                'hethong' => 'Hệ thống'
            ];
            $cancelSource = $sourceMap[$cancelActor] ?? 'Bệnh viện';
            $content = "Lịch khám ngày {$appointmentDate} ({$shiftName}) đã bị hủy bởi {$cancelSource}. Lý do: {$cleanReason}. Vui lòng đặt lịch mới.";

            $insert = $conn->prepare(
                "INSERT INTO thongbaobenhnhan (maBenhNhan, loai, tieuDe, noiDung, thoiGian, daXem)
                 VALUES (?, 'Lịch khám', 'Lịch khám bị hủy', ?, NOW(), 0)"
            );
            if ($insert) {
                $insert->bind_param('ss', $maBenhNhan, $content);
                $insert->execute();
                $insert->close();
            }
        }
    }
}

if (!function_exists('notifyAdminDoctorScheduleUpdated')) {
    function notifyAdminDoctorScheduleUpdated(
        mysqli $conn,
        string $maBacSi,
        string $monthLabel,
        int $workingCells,
        int $offCells,
        int $sundayWorkingCells = 0,
        int $pendingCancelRequests = 0
    ): void {
        $doc = notifGetDoctorInfo($conn, $maBacSi);
        if ($doc['nguoiDungId'] <= 0) {
            return;
        }

        $summaryParts = [
            "{$workingCells} ca làm",
            "{$offCells} ca nghỉ"
        ];
        if ($sundayWorkingCells > 0) {
            $summaryParts[] = "{$sundayWorkingCells} ca Chủ nhật";
        }
        $extra = $pendingCancelRequests > 0
            ? " Có {$pendingCancelRequests} ca đã có bệnh nhân đặt đang chờ quản trị duyệt hủy."
            : '';

        $title = "Cập nhật lịch làm việc tháng {$monthLabel}";
        $content = "Bác sĩ {$doc['tenBacSi']} đã cập nhật lịch tháng {$monthLabel} (" . implode(', ', $summaryParts) . ").{$extra}";

        $insert = $conn->prepare(
            "INSERT INTO thongbaoadmin
                (nguoiDungId, loai, tieuDe, noiDung, thoiGian, daXem, trangThai)
             VALUES (?, 'Cập nhật lịch', ?, ?, NOW(), 0, 'Đã xử lý')"
        );
        if ($insert) {
            $insert->bind_param('iss', $doc['nguoiDungId'], $title, $content);
            $insert->execute();
            $insert->close();
        }
    }
}

if (!function_exists('notifyAdminDoctorEmergencyLeave')) {
    function notifyAdminDoctorEmergencyLeave(
        mysqli $conn,
        string $maBacSi,
        string $ngayNghi,
        ?int $maCa,
        string $reason,
        ?int $maNghi = null
    ): void {
        $doc = notifGetDoctorInfo($conn, $maBacSi);
        if ($doc['nguoiDungId'] <= 0) {
            return;
        }

        $dateVN = notifFormatDateVN($ngayNghi);
        $shiftLabel = notifGetShiftName($conn, $maCa);
        $cleanReason = trim($reason) !== '' ? trim($reason) : 'Không có lý do cụ thể';
        $content = "Bác sĩ {$doc['tenBacSi']} đăng ký nghỉ ngày {$dateVN} - {$shiftLabel}. Lý do: {$cleanReason}";

        $insert = $conn->prepare(
            "INSERT INTO thongbaoadmin
                (maNghi, nguoiDungId, loai, tieuDe, noiDung, thoiGian, daXem, trangThai, ngayLienQuan)
             VALUES (?, ?, 'Nghỉ phép', 'Thông báo nghỉ phép đột xuất', ?, NOW(), 0, 'Đã xử lý', ?)"
        );
        if ($insert) {
            $insert->bind_param('iiss', $maNghi, $doc['nguoiDungId'], $content, $ngayNghi);
            $insert->execute();
            $insert->close();
        }
    }
}

if (!function_exists('notifyAdminShiftCancelRequested')) {
    function notifyAdminShiftCancelRequested(
        mysqli $conn,
        int $requestId,
        string $maBacSi,
        string $ngayHuy,
        int $maCa,
        int $affectedCount,
        string $reason
    ): void {
        $doc = notifGetDoctorInfo($conn, $maBacSi);
        if ($doc['nguoiDungId'] <= 0) {
            return;
        }

        $dateVN = notifFormatDateVN($ngayHuy);
        $shiftLabel = notifGetShiftName($conn, $maCa);
        $cleanReason = trim($reason) !== '' ? trim($reason) : 'Không có lý do cụ thể';
        $title = "Yêu cầu duyệt hủy ca ({$dateVN} - {$shiftLabel})";
        $content = "Bác sĩ {$doc['tenBacSi']} đề nghị hủy {$shiftLabel} ngày {$dateVN} (ảnh hưởng {$affectedCount} lịch hẹn). Lý do: {$cleanReason}";

        $insert = $conn->prepare(
            "INSERT INTO thongbaoadmin
                (maYeuCauHuyCa, nguoiDungId, loai, tieuDe, noiDung, thoiGian, daXem, trangThai, ngayLienQuan)
             VALUES (?, ?, 'Duyệt hủy ca', ?, ?, NOW(), 0, 'Chờ', ?)"
        );
        if ($insert) {
            $insert->bind_param('iisss', $requestId, $doc['nguoiDungId'], $title, $content, $ngayHuy);
            $insert->execute();
            $insert->close();
        }
    }
}

if (!function_exists('syncAdminShiftCancelStatus')) {
    function syncAdminShiftCancelStatus(mysqli $conn, int $requestId, string $decision): void
    {
        $adminStatus = $decision === 'Đã duyệt' ? 'Đã xử lý' : 'Từ chối';
        $stmt = $conn->prepare(
            "UPDATE thongbaoadmin
             SET trangThai = ?, thoiGianXuLy = NOW(), daXem = 1
             WHERE maYeuCauHuyCa = ?"
        );
        if ($stmt) {
            $stmt->bind_param('si', $adminStatus, $requestId);
            $stmt->execute();
            $stmt->close();
        }
    }
}

if (!function_exists('notifyDoctorShiftCancelReviewed')) {
    function notifyDoctorShiftCancelReviewed(
        mysqli $conn,
        string $maBacSi,
        string $ngayHuy,
        int $maCa,
        string $decision,
        ?string $adminNote = null,
        int $cancelledAppointments = 0
    ): void {
        $dateVN = notifFormatDateVN($ngayHuy);
        $shiftLabel = notifGetShiftName($conn, $maCa);
        $noteText = trim((string)$adminNote) !== '' ? ' Ghi chú quản trị: ' . trim((string)$adminNote) : '';

        if ($decision === 'Đã duyệt') {
            $title = "Đã duyệt hủy {$shiftLabel} ngày {$dateVN}";
            $content = "Quản trị viên đã duyệt yêu cầu hủy {$shiftLabel} ngày {$dateVN}. Đã hủy {$cancelledAppointments} lịch hẹn bị ảnh hưởng và thông báo bệnh nhân.{$noteText}";
        } else {
            $title = "Từ chối hủy {$shiftLabel} ngày {$dateVN}";
            $content = "Quản trị viên không duyệt yêu cầu hủy {$shiftLabel} ngày {$dateVN}. Ca làm việc vẫn giữ nguyên hiệu lực.{$noteText}";
        }

        $insert = $conn->prepare(
            "INSERT INTO thongbaolichkham (maBacSi, maLichKham, loai, tieuDe, noiDung, thoiGian, daXem)
             VALUES (?, NULL, 'Hệ thống', ?, ?, NOW(), 0)"
        );
        if ($insert) {
            $insert->bind_param('sss', $maBacSi, $title, $content);
            $insert->execute();
            $insert->close();
        }
    }
}
