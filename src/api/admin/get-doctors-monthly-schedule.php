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

    $monthInput = trim((string)($_GET['month'] ?? date('Y-m')));
    if (preg_match('/^\d{4}-\d{2}$/', $monthInput)) {
        $referenceDate = $monthInput . '-01';
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $monthInput)) {
        $referenceDate = $monthInput;
    } else {
        api_error('Định dạng tháng không hợp lệ (YYYY-MM)', 422);
    }

    $bounds = getScheduleMonthBounds($referenceDate);
    $maKhoa = trim((string)($_GET['maKhoa'] ?? ''));
    $maChuyenKhoa = trim((string)($_GET['maChuyenKhoa'] ?? ''));
    $search = trim((string)($_GET['search'] ?? ''));

    $where = ['nd.isDeleted = 0'];
    $types = '';
    $params = [];

    if ($maKhoa !== '') {
        $where[] = 'ck.maKhoa = ?';
        $types .= 's';
        $params[] = $maKhoa;
    }
    if ($maChuyenKhoa !== '') {
        $where[] = 'bs.maChuyenKhoa = ?';
        $types .= 's';
        $params[] = $maChuyenKhoa;
    }
    if ($search !== '') {
        $where[] = '(bs.tenBacSi LIKE ? OR bs.maBacSi LIKE ?)';
        $like = '%' . $search . '%';
        $types .= 'ss';
        $params[] = $like;
        $params[] = $like;
    }

    $sql = "SELECT bs.maBacSi, bs.tenBacSi, bs.maChuyenKhoa, ck.tenChuyenKhoa, k.maKhoa, k.tenKhoa
            FROM bacsi bs
            JOIN nguoidung nd ON bs.nguoiDungId = nd.id
            LEFT JOIN chuyenkhoa ck ON bs.maChuyenKhoa = ck.maChuyenKhoa
            LEFT JOIN khoa k ON ck.maKhoa = k.maKhoa
            WHERE " . implode(' AND ', $where) . "
            ORDER BY k.tenKhoa ASC, ck.tenChuyenKhoa ASC, bs.tenBacSi ASC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        api_error('Không thể chuẩn bị truy vấn lịch bác sĩ', 500);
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

    $doctors = [];
    while ($row = $res->fetch_assoc()) {
        $schedule = buildDoctorMonthlySchedule($conn, (string)$row['maBacSi'], $bounds['startDate']);
        $doctors[] = [
            'maBacSi' => $row['maBacSi'],
            'tenBacSi' => $row['tenBacSi'],
            'maChuyenKhoa' => $row['maChuyenKhoa'],
            'tenChuyenKhoa' => $row['tenChuyenKhoa'],
            'maKhoa' => $row['maKhoa'],
            'tenKhoa' => $row['tenKhoa'],
            'summary' => $schedule['summary']
        ];
    }
    $stmt->close();

    api_success([
        'month' => $bounds['month'],
        'startDate' => $bounds['startDate'],
        'endDate' => $bounds['endDate'],
        'doctors' => $doctors
    ]);
} catch (Throwable $e) {
    api_error('Lỗi khi tải tổng hợp lịch bác sĩ: ' . $e->getMessage(), 500);
}

$conn->close();
