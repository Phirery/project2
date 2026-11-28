<?php
/**
 * Static API index generator for Eden Health (src/api/**\/*.php).
 *
 * Usage:
 *   php tools/gen-api-index.php          # Print generated Markdown to stdout
 *   php tools/gen-api-index.php --write  # Update <!-- API-INDEX:START/END --> block in API.md
 */

declare(strict_types=1);

$rootDir = dirname(__DIR__);
$apiDir = $rootDir . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR . 'api';
$apiDocPath = $rootDir . DIRECTORY_SEPARATOR . 'API.md';

if (!is_dir($apiDir)) {
    fwrite(STDERR, "API directory not found: {$apiDir}\n");
    exit(1);
}

const KNOWN_TABLES = [
    'bacsi', 'benhnhan', 'calamviec', 'chi_dinh_can_lam_sang', 'chi_dinh_chi_tiet',
    'chitietdonthuoc', 'chuyenkhoa', 'dichvu_can_lam_sang', 'doimatkhau', 'donthuoc',
    'goikham', 'hangdoi_dichvu', 'hangdoikham', 'hoadon', 'hoadon_chitiet',
    'hosobenhan', 'ket_qua_can_lam_sang', 'ket_qua_lich_su', 'khoa', 'lichkham',
    'lienhe', 'mail_notification_log', 'medicine_stock_log', 'ngaynghi', 'nguoidung',
    'nhanvien', 'nhanvien_gan_nhom_quyen', 'nhanvien_nhom_quyen',
    'nhanvien_nhom_quyen_chitiet', 'nhanvien_quyen', 'phieu_phat_thuoc',
    'phieu_phat_thuoc_chitiet', 'quantrivien', 'sang_loc_dieu_duong', 'suatkham',
    'thongbaoadmin', 'thongbaobenhnhan', 'thongbaolichkham', 'thuoc',
];

const GROUP_ORDER = ['auth', 'patient', 'doctor', 'staff', 'admin', 'user', 'payment'];

const GROUP_TITLES = [
    'auth' => 'Auth (`api/auth/`)',
    'patient' => 'Patient (`api/patient/`)',
    'doctor' => 'Doctor (`api/doctor/`)',
    'staff' => 'Staff & Clinical Operations (`api/staff/`)',
    'admin' => 'Admin (`api/admin/`)',
    'user' => 'User Profile & Account (`api/user/`)',
    'payment' => 'Payment Gateway (`api/payment/`)',
];

const DESCRIPTION_OVERRIDES = [
    'admin/appointments.php' => 'Appointments management (list/filter)',
    'admin/thuoc.php' => 'Medicine catalog CRUD (legacy)',
    'admin/statistics.php' => 'System statistics summary',
    'admin/statistics-dashboard.php' => 'Admin dashboard overview metrics',
    'admin/statistics-data.php' => 'Chart datasets for admin analytics',
    'admin/operational-report.php' => 'Daily operational, CLS, pharmacy & stock report',
    'admin/export-operational-csv.php' => 'Export operational report to CSV',
    'admin/export-csv.php' => 'Export statistics/data to CSV',
    'admin/export-excel.php' => 'Export statistics/data to Excel',
    'admin/export-pdf.php' => 'Export statistics/data to PDF',
    'admin/toggle-lock-account.php' => 'Lock or unlock user account',
    'admin/toggle-package.php' => 'Enable or disable examination package',
    'admin/update-slot-preset.php' => 'Update doctor slot duration preset',
    'admin/process-contact.php' => 'Mark contact inquiry as processed',
    'admin/process-password-reset.php' => 'Approve or reject password reset request',
    'admin/send-custom-notification.php' => 'Broadcast custom notification (web & email)',
    'auth/get-current-user.php' => 'Get current authenticated user & profile',
    'auth/request-register-otp.php' => 'Send 6-digit registration OTP email',
    'doctor/cancel-order.php' => 'Cancel paraclinical order detail with reason',
    'doctor/create-order.php' => 'Create paraclinical (CLS) orders for record',
    'doctor/update-order.php' => 'Update paraclinical order before execution',
    'doctor/review-paraclinical-result.php' => 'Approve or request redo for CLS result',
    'doctor/update-record.php' => 'Save draft or complete medical record (idempotent)',
    'doctor/update-queue-status.php' => 'Advance doctor consultation queue status',
    'patient/ai-suggest-specialty.php' => 'AI symptom triage & specialty suggestion (AnythingLLM)',
    'patient/check-auth.php' => 'Check patient session authentication status',
    'patient/create-appointment-vnpay.php' => 'Create held appointment & VNPAY payment URL',
    'patient/reschedule-appointment.php' => 'Reschedule appointment (max 1 time, >= cutoff hours)',
    'payment/vnpay-ipn.php' => 'VNPAY server-to-server IPN webhook',
    'payment/vnpay-return.php' => 'VNPAY browser return redirect handler',
    'staff/check-in.php' => 'Check in booked appointment into doctor queue',
    'staff/save-nursing-screening.php' => 'Save nurse vitals/screening & transfer to doctor',
    'staff/save-paraclinical-result.php' => 'Save draft or submit CLS result for doctor review',
    'staff/update-paraclinical-queue-status.php' => 'Update CLS service queue status',
    'staff/dispense-prescription.php' => 'Dispense prescription & atomically deduct stock',
    'staff/cancel-dispensing.php' => 'Cancel pending prescription dispensing',
    'staff/pay-invoice.php' => 'Collect consolidated payment (cash or VNPAY)',
    'staff/get-my-permissions.php' => 'Get current staff RBAC roles, permissions & modules',
];

function detectMethod(string $code, string $relPath): string
{
    if (preg_match('~api_require_method\s*\(\s*\[([^\]]+)\]~', $code, $m)) {
        preg_match_all('~[\'"]([A-Za-z]+)[\'"]~', $m[1], $mm);
        if (!empty($mm[1])) {
            return implode('/', array_unique(array_map('strtoupper', $mm[1])));
        }
    }
    if (preg_match('~api_require_method\s*\(\s*[\'"]([A-Za-z]+)[\'"]~', $code, $m)) {
        return strtoupper($m[1]);
    }

    $methods = [];
    if (preg_match_all('~REQUEST_METHOD[\'"]\s*\]\s*(?:===|==)\s*[\'"]([A-Z]+)[\'"]~', $code, $m)) {
        $methods = array_merge($methods, $m[1]);
    }
    if (preg_match('~REQUEST_METHOD[\'"]\s*\]\s*(?:!==|!=)\s*[\'"]([A-Z]+)[\'"]~', $code, $m)) {
        $methods[] = $m[1];
    }
    $methods = array_values(array_unique($methods));
    if (!empty($methods)) {
        return implode('/', $methods);
    }

    if (strpos($relPath, 'payment/') === 0) {
        return 'GET/POST';
    }

    $hasBody = (strpos($code, 'php://input') !== false) || (strpos($code, '$_POST') !== false) || (strpos($code, '$_FILES') !== false);
    $hasGet = strpos($code, '$_GET') !== false;

    if ($hasBody && $hasGet) {
        return 'GET/POST';
    }
    if ($hasBody) {
        return 'POST';
    }
    return 'GET';
}

function detectAuth(string $code, string $relPath): string
{
    if (strpos($relPath, 'payment/') === 0) {
        return 'VNPAY HMAC';
    }

    $roles = [];
    if (preg_match_all('~require_role\s*\(\s*([^)]+)\)~', $code, $m)) {
        foreach ($m[1] as $arg) {
            if (preg_match_all('~[\'"]([a-zA-Z0-9_]+)[\'"]~', $arg, $rm)) {
                $roles = array_merge($roles, $rm[1]);
            }
        }
    }
    $roles = array_values(array_unique($roles));

    $perms = [];
    if (preg_match_all('~require_(?:staff_)?permission\s*\(\s*([^;)]+)\)~', $code, $m)) {
        foreach ($m[1] as $arg) {
            if (preg_match_all('~[\'"]([a-zA-Z0-9_.*-]+)[\'"]~', $arg, $pm)) {
                $perms = array_merge($perms, $pm[1]);
            }
        }
    }
    $perms = array_values(array_unique($perms));

    if (!empty($perms)) {
        $label = implode(', ', array_slice($perms, 0, 2));
        if (count($perms) > 2) {
            $label .= ' +' . (count($perms) - 2);
        }
        return 'perm: `' . $label . '`';
    }

    if (!empty($roles)) {
        return 'role: `' . implode('`, `', $roles) . '`';
    }

    if (strpos($relPath, 'auth/login.php') === 0 || strpos($relPath, 'auth/logout.php') === 0) {
        return 'Public';
    }

    if (strpos($code, '$_SESSION[\'id\']') !== false && !preg_match('~\$_SESSION\s*\[\s*[\'"]id[\'"]\s*\]\s*=[^=]~', $code)) {
        return 'Session';
    }

    return 'Public';
}

function detectParams(string $code): string
{
    $params = [];

    $patterns = [
        '~\$(?:_GET|_POST|_FILES|_REQUEST)\s*\[\s*[\'"]([a-zA-Z0-9_]+)[\'"]\s*\]~',
    ];
    if (strpos($code, 'php://input') !== false || strpos($code, 'api_json_input') !== false) {
        $patterns[] = '~\$(?:input|data|body|payload)\s*\[\s*[\'"]([a-zA-Z0-9_]+)[\'"]\s*\]~';
    }

    foreach ($patterns as $pat) {
        if (preg_match_all($pat, $code, $m)) {
            foreach ($m[1] as $k) {
                if (!in_array($k, $params, true)) {
                    $params[] = $k;
                }
            }
        }
    }

    if (preg_match_all('~api_validate_required\s*\(\s*\$[a-zA-Z0-9_]+\s*,\s*\[([^\]]+)\]~', $code, $m)) {
        foreach ($m[1] as $arrBody) {
            if (preg_match_all('~[\'"]([a-zA-Z0-9_]+)[\'"]\s*(?:=>|,|\])~', $arrBody, $km)) {
                foreach ($km[1] as $k) {
                    if (!in_array($k, $params, true)) {
                        $params[] = $k;
                    }
                }
            }
        }
    }

    if (empty($params)) {
        return '—';
    }

    $shown = array_slice($params, 0, 5);
    $formatted = array_map(static fn(string $p): string => '`' . $p . '`', $shown);
    $extra = count($params) - count($shown);
    return implode(', ', $formatted) . ($extra > 0 ? " (+{$extra})" : '');
}

function detectTables(string $code): string
{
    $knownMap = array_flip(KNOWN_TABLES);
    $found = [];

    if (preg_match_all('~\b(?:FROM|JOIN|INTO|UPDATE)\s+`?([a-zA-Z_][a-zA-Z0-9_]*)`?~i', $code, $m)) {
        foreach ($m[1] as $tbl) {
            $lower = strtolower($tbl);
            if (isset($knownMap[$lower]) && !in_array($lower, $found, true)) {
                $found[] = $lower;
            }
        }
    }

    if (empty($found)) {
        return '—';
    }

    $shown = array_slice($found, 0, 4);
    $formatted = array_map(static fn(string $t): string => '`' . $t . '`', $shown);
    $extra = count($found) - count($shown);
    return implode(', ', $formatted) . ($extra > 0 ? " (+{$extra})" : '');
}

function deriveDescription(string $relPath): string
{
    if (isset(DESCRIPTION_OVERRIDES[$relPath])) {
        return DESCRIPTION_OVERRIDES[$relPath];
    }

    $base = basename($relPath, '.php');
    $words = preg_split('/[-_]+/', $base) ?: [$base];
    $text = ucfirst(implode(' ', $words));

    $replacements = [
        'Api ' => 'API ',
        'Csv' => 'CSV',
        'Pdf' => 'PDF',
        'Otp' => 'OTP',
        'Vnpay' => 'VNPAY',
        'Cls' => 'CLS',
        'Paraclinical' => 'paraclinical (CLS)',
        'Id' => 'ID',
    ];
    foreach ($replacements as $from => $to) {
        $text = preg_replace('/\b' . preg_quote(trim($from), '/') . '\b/', trim($to), $text);
    }

    return $text;
}

$grouped = [];
foreach (GROUP_ORDER as $g) {
    $grouped[$g] = [];
}

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($apiDir, FilesystemIterator::SKIP_DOTS));
foreach ($iterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
        continue;
    }
    $fullPath = $file->getPathname();
    $relPath = str_replace('\\', '/', substr($fullPath, strlen($apiDir) + 1));
    $parts = explode('/', $relPath);
    $group = $parts[0] ?? 'other';
    if (!isset($grouped[$group])) {
        $grouped[$group] = [];
    }

    $code = file_get_contents($fullPath);
    if ($code === false) {
        $code = '';
    }

    $grouped[$group][$relPath] = [
        'endpoint' => $relPath,
        'method' => detectMethod($code, $relPath),
        'auth' => detectAuth($code, $relPath),
        'params' => detectParams($code),
        'tables' => detectTables($code),
        'description' => deriveDescription($relPath),
    ];
}

$lines = [];
$totalCount = 0;
foreach ($grouped as $group => $items) {
    if (empty($items)) {
        continue;
    }
    ksort($items, SORT_STRING);
    $count = count($items);
    $totalCount += $count;
    $title = GROUP_TITLES[$group] ?? ucfirst($group);
    $lines[] = "### {$title} ({$count})";
    $lines[] = '';
    $lines[] = '| Endpoint | Method | Auth / Role | Params | Tables | Description |';
    $lines[] = '|---|---|---|---|---|---|';
    foreach ($items as $row) {
        $lines[] = sprintf(
            '| `%s` | `%s` | %s | %s | %s | %s |',
            $row['endpoint'],
            $row['method'],
            $row['auth'],
            $row['params'],
            $row['tables'],
            $row['description']
        );
    }
    $lines[] = '';
}

$generated = "_Total endpoints indexed: **{$totalCount}**._\n\n" . implode("\n", $lines);
$generated = rtrim($generated) . "\n";

$writeMode = in_array('--write', $argv, true);
if (!$writeMode) {
    echo $generated;
    exit(0);
}

if (!is_file($apiDocPath)) {
    fwrite(STDERR, "API.md not found at {$apiDocPath}\n");
    exit(1);
}

$doc = file_get_contents($apiDocPath);
if ($doc === false) {
    fwrite(STDERR, "Failed to read {$apiDocPath}\n");
    exit(1);
}

$startMarker = '<!-- API-INDEX:START -->';
$endMarker = '<!-- API-INDEX:END -->';
$startPos = strpos($doc, $startMarker);
$endPos = strpos($doc, $endMarker);

if ($startPos === false || $endPos === false || $endPos <= $startPos) {
    fwrite(STDERR, "Markers {$startMarker} / {$endMarker} not found in API.md\n");
    exit(1);
}

$before = substr($doc, 0, $startPos + strlen($startMarker));
$after = substr($doc, $endPos);
$updated = $before . "\n\n" . $generated . "\n" . $after;

if (file_put_contents($apiDocPath, $updated) === false) {
    fwrite(STDERR, "Failed to write {$apiDocPath}\n");
    exit(1);
}

echo "Updated API.md with {$totalCount} endpoints.\n";
