<?php
require_once '../../config/cors.php';
require_once '../../config/db.php';
require_once '../../config/session.php';
require_once '../../includes/api-helper.php';

api_require_method('POST');
require_role('quantri');

$input = api_json_input(true);

const STAFF_UPDATE_ROLE_TYPE_MAP = [
    'tiep_nhan' => 'tiepnhan',
    'dieu_duong' => 'dieuduong',
    'ktv_xet_nghiem' => 'xetnghiem',
    'ktv_cdha' => 'cdha',
    'ktv_noi_soi' => 'noisoi',
    'duoc_si' => 'duocsi',
    'thu_ngan' => 'thungan',
    'nhanvien_tong_hop_demo' => 'tonghop_demo',
];

function derive_updated_staff_type(array $roleCodes): ?string
{
    foreach ($roleCodes as $code) {
        if ($code !== 'nhanvien_tong_hop_demo' && isset(STAFF_UPDATE_ROLE_TYPE_MAP[$code])) {
            return STAFF_UPDATE_ROLE_TYPE_MAP[$code];
        }
    }
    if (in_array('nhanvien_tong_hop_demo', $roleCodes, true)) {
        return STAFF_UPDATE_ROLE_TYPE_MAP['nhanvien_tong_hop_demo'];
    }
    return null;
}

$maNhanVien = trim((string)($input['maNhanVien'] ?? ''));
$tenNhanVien = trim((string)($input['tenNhanVien'] ?? ''));
$soDienThoai = trim((string)($input['soDienThoai'] ?? ''));
$email = trim((string)($input['email'] ?? ''));
$tenDangNhap = trim((string)($input['tenDangNhap'] ?? ''));
$matKhau = (string)($input['matKhau'] ?? '');
$gioiTinhRaw = trim((string)($input['gioiTinh'] ?? ''));
$ngayVaoLamRaw = trim((string)($input['ngayVaoLam'] ?? ''));
$avatar = trim((string)($input['avatar'] ?? ''));
$loaiNhanVienInput = trim((string)($input['loaiNhanVien'] ?? ''));
$roleCodesRaw = $input['roleCodes'] ?? [];

if ($maNhanVien === '' || $tenNhanVien === '' || $soDienThoai === '' || $email === '' || $tenDangNhap === '') {
    api_error('Vui lòng điền đầy đủ thông tin bắt buộc!', 400);
}

$nameLen = mb_strlen($tenNhanVien, 'UTF-8');
if ($nameLen < 2 || $nameLen > 100) {
    api_error('Họ tên nhân viên phải từ 2 đến 100 ký tự!', 422);
}

if (!preg_match('/^[0-9]{10,11}$/', $soDienThoai)) {
    api_error('Số điện thoại phải gồm 10 hoặc 11 chữ số!', 422);
}

if (mb_strlen($email, 'UTF-8') > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    api_error('Email không hợp lệ!', 422);
}

$usernameLen = strlen($tenDangNhap);
if ($usernameLen < 3 || $usernameLen > 50 || !preg_match('/^[a-zA-Z0-9._-]+$/', $tenDangNhap)) {
    api_error('Tên đăng nhập dài 3–50 ký tự và chỉ gồm chữ cái, số, dấu chấm, gạch dưới hoặc gạch ngang!', 422);
}

if ($matKhau !== '' && strlen($matKhau) < 6) {
    api_error('Mật khẩu mới phải có ít nhất 6 ký tự!', 422);
}

$gioiTinh = null;
if ($gioiTinhRaw !== '') {
    if (!in_array($gioiTinhRaw, ['nam', 'nu'], true)) {
        api_error('Giới tính không hợp lệ!', 422);
    }
    $gioiTinh = $gioiTinhRaw;
}

$ngayVaoLam = null;
if ($ngayVaoLamRaw !== '') {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ngayVaoLamRaw)) {
        api_error('Ngày vào làm phải có định dạng YYYY-MM-DD!', 422);
    }
    $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $ngayVaoLamRaw, $tz);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $ngayVaoLamRaw) {
        api_error('Ngày vào làm không hợp lệ!', 422);
    }
    $ngayVaoLam = $ngayVaoLamRaw;
}

if ($avatar !== '') {
    if (mb_strlen($avatar, 'UTF-8') > 255 || !filter_var($avatar, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $avatar)) {
        api_error('Đường dẫn avatar không hợp lệ!', 422);
    }
}

if (!is_array($roleCodesRaw)) {
    api_error('Danh sách nhóm quyền không hợp lệ!', 422);
}

$roleCodes = [];
foreach ($roleCodesRaw as $item) {
    $code = trim((string)$item);
    if ($code !== '' && !in_array($code, $roleCodes, true)) {
        $roleCodes[] = $code;
    }
}
if (empty($roleCodes)) {
    api_error('Vui lòng chọn ít nhất một nhóm quyền công tác cho nhân viên!', 422);
}

if ($loaiNhanVienInput !== '' && mb_strlen($loaiNhanVienInput, 'UTF-8') > 50) {
    api_error('Loại nhân viên không được vượt quá 50 ký tự!', 422);
}

try {
    // Kiểm tra nhóm quyền hợp lệ và đang hoạt động
    $placeholders = implode(',', array_fill(0, count($roleCodes), '?'));
    $types = str_repeat('s', count($roleCodes));
    $stmtRoleCheck = $conn->prepare("
        SELECT maNhomQuyen
        FROM nhanvien_nhom_quyen
        WHERE isActive = 1
          AND maNhomQuyen IN ($placeholders)
    ");
    $stmtRoleCheck->bind_param($types, ...$roleCodes);
    $stmtRoleCheck->execute();
    $validRoleRows = $stmtRoleCheck->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmtRoleCheck->close();

    if (count($validRoleRows) !== count($roleCodes)) {
        api_error('Tồn tại nhóm quyền không hợp lệ hoặc đã ngừng hoạt động!', 422);
    }

    $loaiNhanVien = $loaiNhanVienInput !== '' ? $loaiNhanVienInput : derive_updated_staff_type($roleCodes);
    $assignedBy = (int)$_SESSION['id'];

    $conn->begin_transaction();

    $stmtTarget = $conn->prepare("
        SELECT nv.nguoiDungId, nd.vaiTro, nd.isDeleted
        FROM nhanvien nv
        JOIN nguoidung nd ON nv.nguoiDungId = nd.id
        WHERE nv.maNhanVien = ?
        LIMIT 1
        FOR UPDATE
    ");
    $stmtTarget->bind_param('s', $maNhanVien);
    $stmtTarget->execute();
    $target = $stmtTarget->get_result()->fetch_assoc();
    $stmtTarget->close();

    if (!$target || (int)($target['isDeleted'] ?? 0) === 1 || (string)$target['vaiTro'] !== 'nhanvien') {
        $conn->rollback();
        api_error('Không tìm thấy nhân viên!', 404);
    }

    $nguoiDungId = (int)$target['nguoiDungId'];

    // Kiểm tra trùng thông tin tài khoản khác
    $stmtDup = $conn->prepare("SELECT COUNT(*) AS cnt FROM nguoidung WHERE tenDangNhap = ? AND id != ?");
    $stmtDup->bind_param('si', $tenDangNhap, $nguoiDungId);
    $stmtDup->execute();
    $dupUsername = (int)($stmtDup->get_result()->fetch_assoc()['cnt'] ?? 0) > 0;
    $stmtDup->close();
    if ($dupUsername) {
        $conn->rollback();
        api_error('Tên đăng nhập đã tồn tại!', 409);
    }

    $stmtDup = $conn->prepare("SELECT COUNT(*) AS cnt FROM nguoidung WHERE soDienThoai = ? AND id != ?");
    $stmtDup->bind_param('si', $soDienThoai, $nguoiDungId);
    $stmtDup->execute();
    $dupPhone = (int)($stmtDup->get_result()->fetch_assoc()['cnt'] ?? 0) > 0;
    $stmtDup->close();
    if ($dupPhone) {
        $conn->rollback();
        api_error('Số điện thoại đã tồn tại!', 409);
    }

    $stmtDup = $conn->prepare("SELECT COUNT(*) AS cnt FROM nguoidung WHERE email = ? AND id != ?");
    $stmtDup->bind_param('si', $email, $nguoiDungId);
    $stmtDup->execute();
    $dupEmail = (int)($stmtDup->get_result()->fetch_assoc()['cnt'] ?? 0) > 0;
    $stmtDup->close();
    if ($dupEmail) {
        $conn->rollback();
        api_error('Email đã tồn tại!', 409);
    }

    $setParts = [
        'tenDangNhap = ?',
        'soDienThoai = ?',
        'email = ?',
        'ngayCapNhatTaiKhoan = NOW()',
    ];
    $bindTypes = 'sss';
    $bindParams = [$tenDangNhap, $soDienThoai, $email];

    if ($matKhau !== '') {
        $hashedPassword = password_hash($matKhau, PASSWORD_DEFAULT);
        $setParts[] = 'matKhau = ?';
        $setParts[] = 'ngayCapNhatMatKhau = NOW()';
        $bindTypes .= 's';
        $bindParams[] = $hashedPassword;
    }

    if ($avatar !== '') {
        $setParts[] = 'avatar = ?';
        $bindTypes .= 's';
        $bindParams[] = $avatar;
    }

    $bindTypes .= 'i';
    $bindParams[] = $nguoiDungId;

    $updateUserSql = 'UPDATE nguoidung SET ' . implode(', ', $setParts) . ' WHERE id = ?';
    $stmtUpdateUser = $conn->prepare($updateUserSql);
    $stmtUpdateUser->bind_param($bindTypes, ...$bindParams);
    $stmtUpdateUser->execute();
    $stmtUpdateUser->close();

    $stmtUpdateStaff = $conn->prepare("
        UPDATE nhanvien
        SET tenNhanVien = ?, loaiNhanVien = ?, gioiTinh = ?, ngayVaoLam = ?
        WHERE maNhanVien = ?
    ");
    $stmtUpdateStaff->bind_param('sssss', $tenNhanVien, $loaiNhanVien, $gioiTinh, $ngayVaoLam, $maNhanVien);
    $stmtUpdateStaff->execute();
    $stmtUpdateStaff->close();

    // Đồng bộ nhóm quyền được gán
    $stmtDeactivate = $conn->prepare("
        UPDATE nhanvien_gan_nhom_quyen
        SET isActive = 0, assignedBy = ?
        WHERE maNhanVien = ?
    ");
    $stmtDeactivate->bind_param('is', $assignedBy, $maNhanVien);
    $stmtDeactivate->execute();
    $stmtDeactivate->close();

    $stmtUpsertRole = $conn->prepare("
        INSERT INTO nhanvien_gan_nhom_quyen (maNhanVien, maNhomQuyen, isActive, assignedBy)
        VALUES (?, ?, 1, ?)
        ON DUPLICATE KEY UPDATE
            isActive = 1,
            assignedBy = VALUES(assignedBy),
            updatedAt = NOW()
    ");
    foreach ($roleCodes as $roleCode) {
        $stmtUpsertRole->bind_param('ssi', $maNhanVien, $roleCode, $assignedBy);
        $stmtUpsertRole->execute();
    }
    $stmtUpsertRole->close();

    $conn->commit();

    api_success([
        'maNhanVien' => $maNhanVien,
    ], 'Cập nhật thông tin nhân viên thành công!');
} catch (mysqli_sql_exception $e) {
    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }
    if ((int)$e->getCode() === 1062) {
        $msg = $e->getMessage();
        if (stripos($msg, 'tenDangNhap') !== false) {
            api_error('Tên đăng nhập đã tồn tại!', 409);
        }
        if (stripos($msg, 'soDienThoai') !== false) {
            api_error('Số điện thoại đã tồn tại!', 409);
        }
        if (stripos($msg, 'email') !== false) {
            api_error('Email đã tồn tại!', 409);
        }
        api_error('Thông tin tài khoản đã tồn tại trong hệ thống!', 409);
    }
    api_server_error($e, 'Không thể cập nhật thông tin nhân viên.');
} catch (Throwable $e) {
    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }
    api_server_error($e, 'Không thể cập nhật thông tin nhân viên.');
}
