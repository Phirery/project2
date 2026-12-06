<?php
require_once '../../config/cors.php';
require_once '../../config/db.php';
require_once '../../config/session.php';
require_once '../../includes/api-helper.php';

api_require_method('POST');
require_role('quantri');

$input = api_json_input(true);

$maNhanVien = trim((string)($input['maNhanVien'] ?? ''));
$deleteReason = trim((string)($input['deleteReason'] ?? ($input['lyDo'] ?? '')));
if ($deleteReason === '') {
    $deleteReason = 'Soft delete by admin';
} elseif (mb_strlen($deleteReason, 'UTF-8') > 255) {
    $deleteReason = mb_substr($deleteReason, 0, 255, 'UTF-8');
}

if ($maNhanVien === '') {
    api_error('Mã nhân viên là bắt buộc!', 400);
}

$deletedBy = (int)$_SESSION['id'];

try {
    $conn->begin_transaction();

    $stmt = $conn->prepare("
        SELECT nv.nguoiDungId, nd.vaiTro, nd.isDeleted
        FROM nhanvien nv
        JOIN nguoidung nd ON nv.nguoiDungId = nd.id
        WHERE nv.maNhanVien = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmt->bind_param('s', $maNhanVien);
    $stmt->execute();
    $staff = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$staff) {
        $conn->rollback();
        api_error('Không tìm thấy nhân viên!', 404);
    }

    if ((int)($staff['isDeleted'] ?? 0) === 1) {
        $conn->rollback();
        api_error('Tài khoản nhân viên đã được xóa trước đó!', 409);
    }

    if ((string)$staff['vaiTro'] !== 'nhanvien') {
        $conn->rollback();
        api_error('Tài khoản liên kết không phải nhân viên!', 400);
    }

    $nguoiDungId = (int)$staff['nguoiDungId'];
    $suffix = strtolower(bin2hex(random_bytes(3)));
    $anonUsername = substr("deleted_u{$nguoiDungId}_{$suffix}", 0, 50);
    $anonEmail = substr("deleted_u{$nguoiDungId}_{$suffix}@deleted.local", 0, 100);
    $anonPhone = substr("DEL{$nguoiDungId}{$suffix}", 0, 16);
    $newPasswordHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
    $anonStaffName = "Nhân viên đã xóa #{$maNhanVien}";

    $stmtUser = $conn->prepare("
        UPDATE nguoidung
        SET tenDangNhap = ?,
            soDienThoai = ?,
            email = ?,
            matKhau = ?,
            trangThai = 'Khóa',
            isDeleted = 1,
            deletedAt = NOW(),
            deletedBy = ?,
            deleteReason = ?,
            ngayCapNhatTaiKhoan = NOW()
        WHERE id = ? AND isDeleted = 0
        LIMIT 1
    ");
    $stmtUser->bind_param(
        'ssssisi',
        $anonUsername,
        $anonPhone,
        $anonEmail,
        $newPasswordHash,
        $deletedBy,
        $deleteReason,
        $nguoiDungId
    );
    $stmtUser->execute();
    if ($stmtUser->affected_rows <= 0) {
        $stmtUser->close();
        $conn->rollback();
        api_error('Không thể cập nhật trạng thái xóa tài khoản nhân viên!', 409);
    }
    $stmtUser->close();

    $stmtStaff = $conn->prepare("
        UPDATE nhanvien
        SET tenNhanVien = ?
        WHERE maNhanVien = ?
        LIMIT 1
    ");
    $stmtStaff->bind_param('ss', $anonStaffName, $maNhanVien);
    $stmtStaff->execute();
    $stmtStaff->close();

    $stmtRevoke = $conn->prepare("
        UPDATE nhanvien_gan_nhom_quyen
        SET isActive = 0, assignedBy = ?
        WHERE maNhanVien = ?
    ");
    $stmtRevoke->bind_param('is', $deletedBy, $maNhanVien);
    $stmtRevoke->execute();
    $stmtRevoke->close();

    $conn->commit();

    api_success([
        'maNhanVien' => $maNhanVien,
    ], 'Đã xóa nhân viên thành công!');
} catch (Throwable $e) {
    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }
    api_server_error($e, 'Không thể xóa nhân viên.');
}
