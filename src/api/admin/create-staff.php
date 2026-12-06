<?php
require_once '../../config/cors.php';
require_once '../../config/db.php';
require_once '../../config/session.php';
require_once '../../includes/api-helper.php';

api_require_method('POST');
require_role('quantri');

$input = api_json_input(true);

const STAFF_ROLE_TYPE_MAP = [
    'tiep_nhan' => 'tiepnhan',
    'dieu_duong' => 'dieuduong',
    'ktv_xet_nghiem' => 'xetnghiem',
    'ktv_cdha' => 'cdha',
    'ktv_noi_soi' => 'noisoi',
    'duoc_si' => 'duocsi',
    'thu_ngan' => 'thungan',
    'nhanvien_tong_hop_demo' => 'tonghop_demo',
];

function derive_staff_type(array $roleCodes): ?string
{
    foreach ($roleCodes as $code) {
        if ($code !== 'nhanvien_tong_hop_demo' && isset(STAFF_ROLE_TYPE_MAP[$code])) {
            return STAFF_ROLE_TYPE_MAP[$code];
        }
    }
    if (in_array('nhanvien_tong_hop_demo', $roleCodes, true)) {
        return STAFF_ROLE_TYPE_MAP['nhanvien_tong_hop_demo'];
    }
    return null;
}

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

if ($tenNhanVien === '' || $soDienThoai === '' || $email === '' || $tenDangNhap === '' || $matKhau === '') {
    api_error('Vui lòng điền đầy đủ họ tên, số điện thoại, email, tên đăng nhập và mật khẩu!', 400);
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

if (strlen($matKhau) < 6) {
    api_error('Mật khẩu phải có ít nhất 6 ký tự!', 422);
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
    // Kiểm tra các nhóm quyền có tồn tại và đang hoạt động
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

    $validRoleCodes = array_map(static fn(array $r): string => (string)$r['maNhomQuyen'], $validRoleRows);
    if (count($validRoleCodes) !== count($roleCodes)) {
        api_error('Tồn tại nhóm quyền không hợp lệ hoặc đã ngừng hoạt động!', 422);
    }

    // Kiểm tra trùng tên đăng nhập, số điện thoại, email
    $stmtCheck = $conn->prepare("SELECT COUNT(*) AS cnt FROM nguoidung WHERE tenDangNhap = ?");
    $stmtCheck->bind_param('s', $tenDangNhap);
    $stmtCheck->execute();
    $usernameExists = (int)($stmtCheck->get_result()->fetch_assoc()['cnt'] ?? 0) > 0;
    $stmtCheck->close();
    if ($usernameExists) {
        api_error('Tên đăng nhập đã tồn tại!', 409);
    }

    $stmtCheck = $conn->prepare("SELECT COUNT(*) AS cnt FROM nguoidung WHERE soDienThoai = ?");
    $stmtCheck->bind_param('s', $soDienThoai);
    $stmtCheck->execute();
    $phoneExists = (int)($stmtCheck->get_result()->fetch_assoc()['cnt'] ?? 0) > 0;
    $stmtCheck->close();
    if ($phoneExists) {
        api_error('Số điện thoại đã tồn tại!', 409);
    }

    $stmtCheck = $conn->prepare("SELECT COUNT(*) AS cnt FROM nguoidung WHERE email = ?");
    $stmtCheck->bind_param('s', $email);
    $stmtCheck->execute();
    $emailExists = (int)($stmtCheck->get_result()->fetch_assoc()['cnt'] ?? 0) > 0;
    $stmtCheck->close();
    if ($emailExists) {
        api_error('Email đã tồn tại!', 409);
    }

    $loaiNhanVien = $loaiNhanVienInput !== '' ? $loaiNhanVienInput : derive_staff_type($roleCodes);
    $hashedPassword = password_hash($matKhau, PASSWORD_DEFAULT);
    $assignedBy = (int)$_SESSION['id'];

    $conn->begin_transaction();

    if ($avatar !== '') {
        $stmtUser = $conn->prepare("
            INSERT INTO nguoidung (tenDangNhap, matKhau, soDienThoai, email, vaiTro, avatar)
            VALUES (?, ?, ?, ?, 'nhanvien', ?)
        ");
        $stmtUser->bind_param('sssss', $tenDangNhap, $hashedPassword, $soDienThoai, $email, $avatar);
    } else {
        $stmtUser = $conn->prepare("
            INSERT INTO nguoidung (tenDangNhap, matKhau, soDienThoai, email, vaiTro)
            VALUES (?, ?, ?, ?, 'nhanvien')
        ");
        $stmtUser->bind_param('ssss', $tenDangNhap, $hashedPassword, $soDienThoai, $email);
    }
    $stmtUser->execute();
    $nguoiDungId = (int)$conn->insert_id;
    $stmtUser->close();

    // Sinh mã nhân viên duy nhất (tối đa 20 ký tự)
    $maNhanVien = null;
    $stmtDupCode = $conn->prepare("SELECT 1 FROM nhanvien WHERE maNhanVien = ? LIMIT 1");
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $candidate = 'NV' . date('YmdHi') . sprintf('%03d', random_int(0, 999));
        $stmtDupCode->bind_param('s', $candidate);
        $stmtDupCode->execute();
        $exists = $stmtDupCode->get_result()->num_rows > 0;
        if (!$exists) {
            $maNhanVien = $candidate;
            break;
        }
    }
    $stmtDupCode->close();

    if ($maNhanVien === null) {
        throw new RuntimeException('Không thể khởi tạo mã nhân viên duy nhất.');
    }

    $stmtStaff = $conn->prepare("
        INSERT INTO nhanvien (nguoiDungId, maNhanVien, tenNhanVien, loaiNhanVien, gioiTinh, ngayVaoLam)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmtStaff->bind_param('isssss', $nguoiDungId, $maNhanVien, $tenNhanVien, $loaiNhanVien, $gioiTinh, $ngayVaoLam);
    $stmtStaff->execute();
    $stmtStaff->close();

    $stmtAssign = $conn->prepare("
        INSERT INTO nhanvien_gan_nhom_quyen (maNhanVien, maNhomQuyen, isActive, assignedBy)
        VALUES (?, ?, 1, ?)
    ");
    foreach ($roleCodes as $roleCode) {
        $stmtAssign->bind_param('ssi', $maNhanVien, $roleCode, $assignedBy);
        $stmtAssign->execute();
    }
    $stmtAssign->close();

    $conn->commit();

    api_success([
        'maNhanVien' => $maNhanVien,
        'nguoiDungId' => $nguoiDungId,
    ], 'Thêm nhân viên thành công!', 201);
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
    api_server_error($e, 'Không thể tạo nhân viên.');
} catch (Throwable $e) {
    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
    }
    api_server_error($e, 'Không thể tạo nhân viên.');
}
