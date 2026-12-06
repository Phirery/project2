<?php
require_once '../../config/cors.php';
require_once '../../config/db.php';
require_once '../../config/session.php';
require_once '../../includes/api-helper.php';

api_require_method('GET');
require_role('quantri');

try {
    // 1. Danh mục nhóm quyền và các quyền chi tiết đang hoạt động
    $roleCatalog = [];
    $roleIndexByCode = [];

    $roleSql = "
        SELECT maNhomQuyen, tenNhomQuyen, moTa, isDemo
        FROM nhanvien_nhom_quyen
        WHERE isActive = 1
        ORDER BY isDemo ASC, tenNhomQuyen ASC
    ";
    $roleRes = $conn->query($roleSql);
    while ($row = $roleRes->fetch_assoc()) {
        $code = (string)$row['maNhomQuyen'];
        $entry = [
            'maNhomQuyen' => $code,
            'tenNhomQuyen' => (string)$row['tenNhomQuyen'],
            'moTa' => (string)($row['moTa'] ?? ''),
            'isDemo' => (int)($row['isDemo'] ?? 0) === 1,
            'permissions' => [],
        ];
        $roleIndexByCode[$code] = count($roleCatalog);
        $roleCatalog[] = $entry;
    }

    $rolePermSql = "
        SELECT ct.maNhomQuyen, q.maQuyen, q.tenQuyen, q.nhomChucNang
        FROM nhanvien_nhom_quyen_chitiet ct
        JOIN nhanvien_quyen q ON ct.maQuyen = q.maQuyen
        WHERE q.isActive = 1
        ORDER BY q.maQuyen ASC
    ";
    $rolePermRes = $conn->query($rolePermSql);
    while ($row = $rolePermRes->fetch_assoc()) {
        $code = (string)$row['maNhomQuyen'];
        if (!isset($roleIndexByCode[$code])) {
            continue;
        }
        $idx = $roleIndexByCode[$code];
        $roleCatalog[$idx]['permissions'][] = [
            'maQuyen' => (string)$row['maQuyen'],
            'tenQuyen' => (string)$row['tenQuyen'],
            'nhomChucNang' => (string)$row['nhomChucNang'],
        ];
    }

    // 2. Danh sách nhân viên đang hoạt động (chưa xóa mềm)
    $staffSql = "
        SELECT
            nv.maNhanVien,
            nv.nguoiDungId,
            nv.tenNhanVien,
            nv.loaiNhanVien,
            nv.gioiTinh,
            nv.ngayVaoLam,
            nd.tenDangNhap,
            nd.soDienThoai,
            nd.email,
            nd.avatar,
            nd.trangThai
        FROM nhanvien nv
        JOIN nguoidung nd ON nv.nguoiDungId = nd.id
        WHERE nd.vaiTro = 'nhanvien'
          AND nd.isDeleted = 0
        ORDER BY nv.tenNhanVien ASC, nv.maNhanVien ASC
    ";
    $staffRes = $conn->query($staffSql);
    $staffRows = $staffRes->fetch_all(MYSQLI_ASSOC);

    // 3. Nhóm quyền được gán theo từng nhân viên
    $assignSql = "
        SELECT g.maNhanVien, nq.maNhomQuyen, nq.tenNhomQuyen, nq.moTa, nq.isDemo
        FROM nhanvien_gan_nhom_quyen g
        JOIN nhanvien_nhom_quyen nq ON g.maNhomQuyen = nq.maNhomQuyen
        WHERE g.isActive = 1
          AND nq.isActive = 1
        ORDER BY nq.isDemo ASC, nq.tenNhomQuyen ASC
    ";
    $assignRes = $conn->query($assignSql);
    $rolesByStaff = [];
    while ($row = $assignRes->fetch_assoc()) {
        $maNV = (string)$row['maNhanVien'];
        if (!isset($rolesByStaff[$maNV])) {
            $rolesByStaff[$maNV] = [];
        }
        $rolesByStaff[$maNV][] = [
            'maNhomQuyen' => (string)$row['maNhomQuyen'],
            'tenNhomQuyen' => (string)$row['tenNhomQuyen'],
            'isDemo' => (int)($row['isDemo'] ?? 0) === 1,
        ];
    }

    $stats = [
        'total' => 0,
        'active' => 0,
        'locked' => 0,
        'unassigned' => 0,
    ];

    $staffList = [];
    foreach ($staffRows as $row) {
        $maNV = (string)$row['maNhanVien'];
        $assignedRoles = $rolesByStaff[$maNV] ?? [];
        $roleCodes = array_values(array_map(static fn(array $r): string => $r['maNhomQuyen'], $assignedRoles));

        $permMap = [];
        foreach ($roleCodes as $roleCode) {
            if (!isset($roleIndexByCode[$roleCode])) {
                continue;
            }
            $catalogRole = $roleCatalog[$roleIndexByCode[$roleCode]];
            foreach ($catalogRole['permissions'] as $perm) {
                $permCode = $perm['maQuyen'];
                if (!isset($permMap[$permCode])) {
                    $permMap[$permCode] = [
                        'maQuyen' => $perm['maQuyen'],
                        'tenQuyen' => $perm['tenQuyen'],
                    ];
                }
            }
        }

        $trangThai = (string)($row['trangThai'] ?? 'Hoạt Động');
        $stats['total']++;
        if ($trangThai === 'Khóa') {
            $stats['locked']++;
        } else {
            $stats['active']++;
        }
        if (empty($assignedRoles)) {
            $stats['unassigned']++;
        }

        $staffList[] = [
            'nguoiDungId' => (int)$row['nguoiDungId'],
            'maNhanVien' => $maNV,
            'tenNhanVien' => (string)($row['tenNhanVien'] ?? ''),
            'loaiNhanVien' => $row['loaiNhanVien'] !== null ? (string)$row['loaiNhanVien'] : null,
            'gioiTinh' => $row['gioiTinh'] !== null ? (string)$row['gioiTinh'] : null,
            'ngayVaoLam' => $row['ngayVaoLam'] !== null ? (string)$row['ngayVaoLam'] : null,
            'tenDangNhap' => (string)$row['tenDangNhap'],
            'soDienThoai' => (string)($row['soDienThoai'] ?? ''),
            'email' => (string)($row['email'] ?? ''),
            'avatar' => $row['avatar'] !== null ? (string)$row['avatar'] : null,
            'trangThai' => $trangThai,
            'roles' => $assignedRoles,
            'roleCodes' => $roleCodes,
            'permissions' => array_values($permMap),
        ];
    }

    api_success($staffList, '', 200, [
        'total' => count($staffList),
        'stats' => $stats,
        'roles' => $roleCatalog,
    ]);
} catch (Throwable $e) {
    api_server_error($e, 'Không thể tải danh sách nhân viên.');
}
