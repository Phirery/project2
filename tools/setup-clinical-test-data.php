<?php
/**
 * Clinical Workflow Test Data Setup & Reset Tool (Tasks 1–10)
 *
 * CLI-only helper to prepare clean, repeatable test fixtures in local XAMPP MySQL (`datlichkham`)
 * for end-to-end manual testing of commits eb22e9b..26d8baf.
 *
 * Usage:
 *   C:\xampp\php\php.exe tools/setup-clinical-test-data.php
 *   C:\xampp\php\php.exe tools/setup-clinical-test-data.php --date=2026-12-01
 *   C:\xampp\php\php.exe tools/setup-clinical-test-data.php --clean
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only.\n");
}

$_SERVER['HTTP_HOST'] = 'localhost';
require_once __DIR__ . '/../src/config/db-config.php';

if (APP_ENV !== 'local') {
    fwrite(STDERR, "ERROR: This script only runs in local environment (APP_ENV=local).\n");
    exit(1);
}

date_default_timezone_set('Asia/Ho_Chi_Minh');

$cleanOnly = false;
$targetDate = date('Y-m-d');

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--clean' || $arg === '--clean-only') {
        $cleanOnly = true;
    } elseif (strpos($arg, '--date=') === 0) {
        $d = substr($arg, 7);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
            fwrite(STDERR, "ERROR: Invalid --date format. Expected YYYY-MM-DD.\n");
            exit(1);
        }
        $targetDate = $d;
    }
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    $conn->set_charset('utf8mb4');
} catch (Throwable $e) {
    fwrite(STDERR, "ERROR: Could not connect to local MySQL ({$e->getMessage()}).\n");
    fwrite(STDERR, "Hint: Make sure MySQL is started in XAMPP Control Panel.\n");
    exit(1);
}

const TEST_TAG = '[TEST_T1_T10]';
const TEST_MED_NAME = '[TEST] Thuoc Ton Thap 100mg';

function checkEnvironmentReadiness(mysqli $conn): array
{
    $requiredTables = [
        'dichvu_can_lam_sang',
        'nhanvien_nhom_quyen',
        'nhanvien_quyen',
        'nhanvien_nhom_quyen_chitiet',
        'nhanvien_gan_nhom_quyen',
        'sang_loc_dieu_duong',
        'chi_dinh_can_lam_sang',
        'chi_dinh_chi_tiet',
        'hangdoi_dichvu',
        'ket_qua_can_lam_sang',
        'ket_qua_lich_su',
        'phieu_phat_thuoc',
        'phieu_phat_thuoc_chitiet',
        'medicine_stock_log',
        'hoadon_chitiet',
    ];

    $missing = [];
    foreach ($requiredTables as $t) {
        $res = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($t) . "'");
        if ($res->num_rows === 0) {
            $missing[] = $t;
        }
    }

    if (!empty($missing)) {
        return ['ok' => false, 'missingTables' => $missing];
    }

    $clsCount = (int)$conn->query("SELECT COUNT(*) c FROM dichvu_can_lam_sang")->fetch_assoc()['c'];
    $clsActive = (int)$conn->query("SELECT COUNT(*) c FROM dichvu_can_lam_sang WHERE isActive = 1")->fetch_assoc()['c'];
    $rbacGroups = (int)$conn->query("SELECT COUNT(*) c FROM nhanvien_nhom_quyen WHERE isActive = 1")->fetch_assoc()['c'];
    $rbacPerms = (int)$conn->query("SELECT COUNT(*) c FROM nhanvien_quyen WHERE isActive = 1")->fetch_assoc()['c'];
    $staffAssigned = (int)$conn->query("SELECT COUNT(*) c FROM nhanvien_gan_nhom_quyen WHERE isActive = 1")->fetch_assoc()['c'];

    return [
        'ok' => true,
        'clsCount' => $clsCount,
        'clsActive' => $clsActive,
        'rbacGroups' => $rbacGroups,
        'rbacPerms' => $rbacPerms,
        'staffAssigned' => $staffAssigned,
    ];
}

function cleanTestFixtures(mysqli $conn): array
{
    $conn->begin_transaction();
    try {
        $like = TEST_TAG . '%';
        $st = $conn->prepare("SELECT maLichKham FROM lichkham WHERE ghiChu LIKE ?");
        $st->bind_param('s', $like);
        $st->execute();
        $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
        $st->close();

        $lkIds = array_map(static fn($r) => (int)$r['maLichKham'], $rows);
        $deletedCounts = [
            'lichkham' => count($lkIds),
            'hosobenhan' => 0,
            'hoadon' => 0,
            'donthuoc' => 0,
            'thuoc' => 0,
        ];

        if (!empty($lkIds)) {
            $in = implode(',', $lkIds);

            // Collect hosobenhan IDs
            $hsRes = $conn->query("SELECT maHoSo FROM hosobenhan WHERE maLichKham IN ($in)");
            $hsIds = array_map(static fn($r) => $r['maHoSo'], $hsRes->fetch_all(MYSQLI_ASSOC));
            $deletedCounts['hosobenhan'] = count($hsIds);

            // 1. Billing items & invoices
            $conn->query("DELETE FROM hoadon_chitiet WHERE maLichKham IN ($in)");
            $conn->query("DELETE FROM hoadon WHERE maLichKham IN ($in)");
            $deletedCounts['hoadon'] = $conn->affected_rows;

            // 2. Pharmacy dispensing & prescriptions
            $dtRes = $conn->query("SELECT maDonThuoc FROM donthuoc WHERE maLichKham IN ($in)");
            $dtIds = array_map(static fn($r) => (int)$r['maDonThuoc'], $dtRes->fetch_all(MYSQLI_ASSOC));
            $deletedCounts['donthuoc'] = count($dtIds);

            if (!empty($dtIds)) {
                $dtIn = implode(',', $dtIds);
                $pptRes = $conn->query("SELECT maPhieuPhat FROM phieu_phat_thuoc WHERE maDonThuoc IN ($dtIn)");
                $pptIds = array_map(static fn($r) => (int)$r['maPhieuPhat'], $pptRes->fetch_all(MYSQLI_ASSOC));
                if (!empty($pptIds)) {
                    $pptIn = implode(',', $pptIds);
                    $conn->query("DELETE FROM phieu_phat_thuoc_chitiet WHERE maPhieuPhat IN ($pptIn)");
                    $conn->query("DELETE FROM phieu_phat_thuoc WHERE maPhieuPhat IN ($pptIn)");
                }
                $conn->query("DELETE FROM chitietdonthuoc WHERE maDonThuoc IN ($dtIn)");
                $conn->query("DELETE FROM donthuoc WHERE maDonThuoc IN ($dtIn)");
            }

            // 3. Paraclinical orders, queues, results, history
            if (!empty($hsIds)) {
                $hsIn = implode(',', array_map(static fn($id) => "'" . $conn->real_escape_string($id) . "'", $hsIds));
                $cdctRes = $conn->query("SELECT maChiTietChiDinh FROM chi_dinh_chi_tiet WHERE maHoSo IN ($hsIn)");
                $cdctIds = array_map(static fn($r) => (int)$r['maChiTietChiDinh'], $cdctRes->fetch_all(MYSQLI_ASSOC));
                if (!empty($cdctIds)) {
                    $cdctIn = implode(',', $cdctIds);
                    $kqRes = $conn->query("SELECT maKetQua FROM ket_qua_can_lam_sang WHERE maChiTietChiDinh IN ($cdctIn)");
                    $kqIds = array_map(static fn($r) => (int)$r['maKetQua'], $kqRes->fetch_all(MYSQLI_ASSOC));
                    if (!empty($kqIds)) {
                        $kqIn = implode(',', $kqIds);
                        $conn->query("DELETE FROM ket_qua_lich_su WHERE maKetQua IN ($kqIn)");
                        $conn->query("DELETE FROM ket_qua_can_lam_sang WHERE maKetQua IN ($kqIn)");
                    }
                    $conn->query("DELETE FROM hangdoi_dichvu WHERE maChiTietChiDinh IN ($cdctIn)");
                    $conn->query("DELETE FROM chi_dinh_chi_tiet WHERE maChiTietChiDinh IN ($cdctIn)");
                }
                $conn->query("DELETE FROM chi_dinh_can_lam_sang WHERE maHoSo IN ($hsIn)");

                // Clean medicine_stock_log linked to these records
                $conn->query("DELETE FROM medicine_stock_log WHERE maHoSo IN ($hsIn)");

                // Delete hosobenhan
                $conn->query("DELETE FROM hosobenhan WHERE maHoSo IN ($hsIn)");
            }

            // 4. Nursing screening & consultation queue
            $conn->query("DELETE FROM sang_loc_dieu_duong WHERE maLichKham IN ($in)");
            $conn->query("DELETE FROM hangdoikham WHERE maLichKham IN ($in)");

            // 5. Notifications linked to these appointments
            $conn->query("DELETE FROM thongbaolichkham WHERE maLichKham IN ($in)");

            // 6. Appointments
            $conn->query("DELETE FROM lichkham WHERE maLichKham IN ($in)");
        }

        // Remove low-stock test medicine (and any stock logs for it)
        $medStmt = $conn->prepare("SELECT maThuoc FROM thuoc WHERE tenThuoc = ?");
        $medName = TEST_MED_NAME;
        $medStmt->bind_param('s', $medName);
        $medStmt->execute();
        $medRows = $medStmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $medStmt->close();

        foreach ($medRows as $mr) {
            $mid = (int)$mr['maThuoc'];
            $conn->query("DELETE FROM medicine_stock_log WHERE maThuoc = $mid");
            $conn->query("DELETE FROM thuoc WHERE maThuoc = $mid");
            $deletedCounts['thuoc']++;
        }

        $conn->commit();
        return $deletedCounts;
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function seedTestFixtures(mysqli $conn, string $targetDate): array
{
    $conn->begin_transaction();
    try {
        // Resolve active slots for Ca 1 (morning) and Ca 2 (afternoon)
        $slotMorning = $conn->query("SELECT maSuat, maCa FROM suatkham WHERE isActive = 1 AND maCa = 1 ORDER BY maSuat ASC LIMIT 2")->fetch_all(MYSQLI_ASSOC);
        $slotAfternoon = $conn->query("SELECT maSuat, maCa FROM suatkham WHERE isActive = 1 AND maCa = 2 ORDER BY maSuat ASC LIMIT 1")->fetch_all(MYSQLI_ASSOC);

        if (count($slotMorning) < 2 || count($slotAfternoon) < 1) {
            throw new RuntimeException('Not enough active suatkham slots in DB.');
        }

        // Clear any doctor leave on targetDate for bs1 / BS20251121022 so slots are open
        $delLeave = $conn->prepare("DELETE FROM ngaynghi WHERE ngayNghi = ? AND maBacSi IN ('bs1', 'BS20251121022')");
        $delLeave->bind_param('s', $targetDate);
        $delLeave->execute();
        $delLeave->close();

        // Insert 3 test appointments
        $insLk = $conn->prepare("
            INSERT INTO lichkham (maBacSi, maBenhNhan, ngayKham, maCa, maSuat, maGoi, trangThai, ghiChu, nguon)
            VALUES (?, ?, ?, ?, ?, ?, 'Đã đặt', ?, ?)
        ");

        // Ca 1: Full E2E from Check-in (NOT checked in yet)
        $bs1 = 'bs1';
        $bn1 = 'bn1';
        $ca1 = (int)$slotMorning[0]['maCa'];
        $suat1 = (int)$slotMorning[0]['maSuat'];
        $goi1 = 1;
        $note1 = TEST_TAG . ' Ca 1: Full E2E tu Check-in -> Dieu duong -> Bac si -> CLS -> Duoc -> Thu ngan -> Benh nhan';
        $nguon1 = 'online';
        $insLk->bind_param('sssiiiss', $bs1, $bn1, $targetDate, $ca1, $suat1, $goi1, $note1, $nguon1);
        $insLk->execute();
        $lk1 = (int)$conn->insert_id;

        // Ca 2: Pre-checked-in for Nurse Screening / Edge Cases (Cancel CLS, Redo CLS, Partial Dispense, Cancel Rx)
        $bn2 = 'BN2026030400000061';
        $ca2 = (int)$slotMorning[1]['maCa'];
        $suat2 = (int)$slotMorning[1]['maSuat'];
        $goi2 = 2;
        $note2 = TEST_TAG . ' Ca 2: Da check-in san cho test Dieu duong, Huy/Lam lai CLS, Phat thuoc 1 phan & Huy don';
        $nguon2 = 'truc_tiep';
        $insLk->bind_param('sssiiiss', $bs1, $bn2, $targetDate, $ca2, $suat2, $goi2, $note2, $nguon2);
        $insLk->execute();
        $lk2 = (int)$conn->insert_id;

        // Ca 3: Second Doctor (BS20251121022) for Cross-Doctor 403 testing
        $bs2 = 'BS20251121022';
        $ca3 = (int)$slotAfternoon[0]['maCa'];
        $suat3 = (int)$slotAfternoon[0]['maSuat'];
        $goi3 = 1;
        $note3 = TEST_TAG . ' Ca 3: Lich kham Bac si thu 2 (BS20251121022) de test phan quyen cheo 403';
        $nguon3 = 'truc_tiep';
        $insLk->bind_param('sssiiiss', $bs2, $bn1, $targetDate, $ca3, $suat3, $goi3, $note3, $nguon3);
        $insLk->execute();
        $lk3 = (int)$conn->insert_id;
        $insLk->close();

        // Pre-check-in Ca 2 and Ca 3 into hangdoikham
        $nextStt = static function (mysqli $conn, string $maBacSi, string $date): int {
            $st = $conn->prepare("SELECT COALESCE(MAX(soThuTu), 0) + 1 AS nextStt FROM hangdoikham WHERE maBacSi = ? AND ngay = ?");
            $st->bind_param('ss', $maBacSi, $date);
            $st->execute();
            $val = (int)$st->get_result()->fetch_assoc()['nextStt'];
            $st->close();
            return $val;
        };

        $insHd = $conn->prepare("
            INSERT INTO hangdoikham (maLichKham, maBacSi, ngay, soThuTu, thoiGianCheckIn, trangThai, nguon, maNhanVienCheckIn, ghiChu)
            VALUES (?, ?, ?, ?, NOW(), 'Đang chờ', 'truc_tiep', 'NV2026001', ?)
        ");

        $stt2 = $nextStt($conn, $bs1, $targetDate);
        $hdNote2 = TEST_TAG . ' Pre-checked-in Ca 2';
        $insHd->bind_param('issis', $lk2, $bs1, $targetDate, $stt2, $hdNote2);
        $insHd->execute();
        $hd2 = (int)$conn->insert_id;

        $stt3 = $nextStt($conn, $bs2, $targetDate);
        $hdNote3 = TEST_TAG . ' Pre-checked-in Ca 3';
        $insHd->bind_param('issis', $lk3, $bs2, $targetDate, $stt3, $hdNote3);
        $insHd->execute();
        $hd3 = (int)$conn->insert_id;
        $insHd->close();

        // Create dedicated low-stock test medicine (soLuongTon=5 <= nguongCanhBao=10)
        $expDate = date('Y-m-d', strtotime('+180 days'));
        $insMed = $conn->prepare("
            INSERT INTO thuoc (tenThuoc, donViTinh, soLuongTon, giaTien, cachDungMacDinh, loaiThuoc, nhaSanXuat, hanSuDung, nguongCanhBao)
            VALUES (?, 'Viên', 5, 10000.00, 'Uống 1 viên/lần, ngày 2 lần sau ăn (Thuốc mẫu test tồn thấp)', 'Thuốc Test', 'Eden Health Lab', ?, 10)
        ");
        $medName = TEST_MED_NAME;
        $insMed->bind_param('ss', $medName, $expDate);
        $insMed->execute();
        $medId = (int)$conn->insert_id;
        $insMed->close();

        $conn->commit();

        return [
            'date' => $targetDate,
            'ca1' => ['maLichKham' => $lk1, 'patient' => 'bn1 (Nguyễn Văn Anh)', 'doctor' => 'bs1 (Trần Văn Bảo)', 'status' => 'Đã đặt (chưa check-in)'],
            'ca2' => ['maLichKham' => $lk2, 'maHangDoi' => $hd2, 'patient' => 'BN2026030400000061 (Nguyễn Đạt)', 'doctor' => 'bs1 (Trần Văn Bảo)', 'status' => 'Đã check-in (STT ' . $stt2 . ')'],
            'ca3' => ['maLichKham' => $lk3, 'maHangDoi' => $hd3, 'patient' => 'bn1 (Nguyễn Văn Anh)', 'doctor' => 'BS20251121022 (Nguyễn Hoàng Anh)', 'status' => 'Đã check-in (STT ' . $stt3 . ')'],
            'lowStockMed' => ['maThuoc' => $medId, 'tenThuoc' => TEST_MED_NAME, 'soLuongTon' => 5, 'nguongCanhBao' => 10, 'giaTien' => 10000],
        ];
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

echo "==============================================================\n";
echo " EDEN HEALTH — CLINICAL WORKFLOW TEST SETUP (TASKS 1 - 10)\n";
echo "==============================================================\n";

$readiness = checkEnvironmentReadiness($conn);
if (!$readiness['ok']) {
    fwrite(STDERR, "ERROR: Missing tables: " . implode(', ', $readiness['missingTables']) . "\n");
    fwrite(STDERR, "Please run migrations 001..005 in src/database/migrations/ first.\n");
    exit(1);
}

echo sprintf(
    "[OK] Schema & Seeds verified: CLS services=%d (active=%d), RBAC groups=%d, perms=%d, staff assignments=%d\n",
    $readiness['clsCount'],
    $readiness['clsActive'],
    $readiness['rbacGroups'],
    $readiness['rbacPerms'],
    $readiness['staffAssigned']
);

$cleaned = cleanTestFixtures($conn);
echo sprintf(
    "[OK] Cleaned old %s fixtures: lichkham=%d, hosobenhan=%d, donthuoc=%d, hoadon=%d, test_med=%d\n",
    TEST_TAG,
    $cleaned['lichkham'],
    $cleaned['hosobenhan'],
    $cleaned['donthuoc'],
    $cleaned['hoadon'],
    $cleaned['thuoc']
);

if ($cleanOnly) {
    echo "[DONE] Clean-only mode completed.\n";
    exit(0);
}

$seeded = seedTestFixtures($conn, $targetDate);
echo "\n[OK] Seeded fresh test fixtures for date: {$seeded['date']}\n";
echo "--------------------------------------------------------------\n";
echo " 1) Ca #1 (Full E2E):      maLichKham = {$seeded['ca1']['maLichKham']} | {$seeded['ca1']['patient']} -> {$seeded['ca1']['doctor']} | {$seeded['ca1']['status']}\n";
echo " 2) Ca #2 (Edge cases):    maLichKham = {$seeded['ca2']['maLichKham']} (maHangDoi={$seeded['ca2']['maHangDoi']}) | {$seeded['ca2']['patient']} -> {$seeded['ca2']['doctor']} | {$seeded['ca2']['status']}\n";
echo " 3) Ca #3 (Cross-doctor):  maLichKham = {$seeded['ca3']['maLichKham']} (maHangDoi={$seeded['ca3']['maHangDoi']}) | {$seeded['ca3']['patient']} -> {$seeded['ca3']['doctor']} | {$seeded['ca3']['status']}\n";
echo " 4) Thuoc ton kho thap:    maThuoc = {$seeded['lowStockMed']['maThuoc']} | {$seeded['lowStockMed']['tenThuoc']} | ton={$seeded['lowStockMed']['soLuongTon']} / nguong={$seeded['lowStockMed']['nguongCanhBao']} | gia=10,000 VND\n";
echo "--------------------------------------------------------------\n";
echo " Ready to open: http://localhost/DO_AN/src/login.html\n";
echo " Checklist doc: tasks/test-todo-tasks-1-10.md\n";
echo "==============================================================\n";
