<?php
require_once '../../config/cors.php';
require_once '../../config/db.php';
require_once '../../config/session.php';
require_once '../../includes/api-helper.php';
require_once '../../includes/schedule-management.php';

api_require_method('GET');
require_role('quantri');

try {
    ensureScheduleManagementSchema($conn);

    $trangThai = trim((string)($_GET['trangThai'] ?? ''));
    $maBacSi = trim((string)($_GET['maBacSi'] ?? ''));
    $month = trim((string)($_GET['month'] ?? ''));

    $where = ['1=1'];
    $types = '';
    $params = [];

    if ($trangThai !== '' && in_array($trangThai, ['Chờ duyệt', 'Đã duyệt', 'Từ chối'], true)) {
        $where[] = 'y.trangThai = ?';
        $types .= 's';
        $params[] = $trangThai;
    }

    if ($maBacSi !== '') {
        $where[] = 'y.maBacSi = ?';
        $types .= 's';
        $params[] = $maBacSi;
    }

    if ($month !== '' && preg_match('/^\d{4}-\d{2}$/', $month)) {
        $bounds = getScheduleMonthBounds($month . '-01');
        $where[] = 'y.ngayHuy BETWEEN ? AND ?';
        $types .= 'ss';
        $params[] = $bounds['startDate'];
        $params[] = $bounds['endDate'];
    }

    $sql = "SELECT
                y.id,
                y.maBacSi,
                y.ngayHuy,
                y.maCa,
                y.lyDo,
                y.soLichAnhHuong,
                y.nguonYeuCau,
                y.trangThai,
                y.nguoiDuyet,
                y.thoiGianDuyet,
                y.ghiChuAdmin,
                y.createdAt,
                bs.tenBacSi,
                ck.tenChuyenKhoa,
                k.tenKhoa,
                ca.tenCa,
                TIME_FORMAT(ca.gioBatDau, '%H:%i') AS gioBatDau,
                TIME_FORMAT(ca.gioKetThuc, '%H:%i') AS gioKetThuc,
                nd.tenDangNhap AS tenNguoiDuyet,
                (
                    SELECT COUNT(*)
                    FROM lichkham lk
                    WHERE lk.maBacSi = y.maBacSi
                      AND lk.ngayKham = y.ngayHuy
                      AND lk.maCa = y.maCa
                      AND lk.trangThai IN ('Chờ', 'Đã đặt')
                ) AS currentBookedCount
            FROM yeu_cau_huy_ca y
            JOIN bacsi bs ON y.maBacSi = bs.maBacSi
            LEFT JOIN chuyenkhoa ck ON bs.maChuyenKhoa = ck.maChuyenKhoa
            LEFT JOIN khoa k ON ck.maKhoa = k.maKhoa
            LEFT JOIN calamviec ca ON y.maCa = ca.maCa
            LEFT JOIN nguoidung nd ON y.nguoiDuyet = nd.id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY FIELD(y.trangThai, 'Chờ duyệt', 'Đã duyệt', 'Từ chối'), y.ngayHuy ASC, y.createdAt DESC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        api_error('Không thể chuẩn bị truy vấn yêu cầu hủy ca', 500);
    }

    if ($types !== '') {
        $bindArgs = [$types];
        foreach ($params as $i => &$p) {
            $bindArgs[] = &$p;
        }
        call_user_func_array([$stmt, 'bind_param'], $bindArgs);
    }

    $stmt->execute();
    $res = $stmt->get_result();

    $requests = [];
    $counts = ['pending' => 0, 'approved' => 0, 'rejected' => 0, 'total' => 0];
    while ($row = $res->fetch_assoc()) {
        $counts['total']++;
        if ($row['trangThai'] === 'Chờ duyệt') {
            $counts['pending']++;
        } elseif ($row['trangThai'] === 'Đã duyệt') {
            $counts['approved']++;
        } elseif ($row['trangThai'] === 'Từ chối') {
            $counts['rejected']++;
        }

        $requests[] = [
            'id' => (int)$row['id'],
            'maBacSi' => $row['maBacSi'],
            'tenBacSi' => $row['tenBacSi'],
            'tenChuyenKhoa' => $row['tenChuyenKhoa'],
            'tenKhoa' => $row['tenKhoa'],
            'ngayHuy' => $row['ngayHuy'],
            'maCa' => (int)$row['maCa'],
            'tenCa' => $row['tenCa'],
            'gioBatDau' => $row['gioBatDau'],
            'gioKetThuc' => $row['gioKetThuc'],
            'lyDo' => $row['lyDo'],
            'soLichAnhHuong' => (int)$row['soLichAnhHuong'],
            'currentBookedCount' => (int)$row['currentBookedCount'],
            'nguonYeuCau' => $row['nguonYeuCau'],
            'trangThai' => $row['trangThai'],
            'tenNguoiDuyet' => $row['tenNguoiDuyet'],
            'thoiGianDuyet' => $row['thoiGianDuyet'],
            'ghiChuAdmin' => $row['ghiChuAdmin'],
            'createdAt' => $row['createdAt']
        ];
    }
    $stmt->close();

    api_success([
        'requests' => $requests,
        'counts' => $counts
    ]);
} catch (Throwable $e) {
    api_error('Lỗi khi tải danh sách yêu cầu hủy ca: ' . $e->getMessage(), 500);
}

$conn->close();
