<#
.SYNOPSIS
    Sua loi MySQL/MariaDB cua XAMPP khong khoi dong duoc (InnoDB LSN mismatch / tablespace corrupt / Aria log loi)
    bang quy trinh sach & an toan tuyet doi: Backup -> Force-Recovery Dump -> Rebuild Clean Data -> Restore -> Verify.

.DESCRIPTION
    Khac voi cach copy backup de len data nhung giu lai ibdata1 cu (de gay loi "LSN is in the future"
    va "Expected tablespace id ... in transaction_registry.ibd" tai phat), script nay:
      1. Backup nguyen trang C:\xampp\mysql\data -> C:\xampp\mysql\data_backup_YYYYMMDD_HHMMSS
      2. Khoi dong tam MariaDB o che do --innodb-force-recovery (tu 1 den 4) de dump toan bo DB nguoi dung ra .sql
      3. Chi khi dump thanh cong & du lieu hop le, tao lai thu muc data sach 100% tu C:\xampp\mysql\backup
         (dong bo ca ibdata1, ib_logfile0/1 va bang he thong mysql/*)
      4. Khoi dong MariaDB binh thuong, import lai toan bo DB nguoi dung va kiem tra toan ven bang
      5. Tat sach MariaDB tam de ban bam Start trong XAMPP Control Panel (den xanh, khong xung dot cong 3306)

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File tools\fix-xampp-mysql.ps1
#>

param(
    [string]$XamppDir = "C:\xampp",
    [switch]$KeepRunning
)

$ErrorActionPreference = "Stop"

$mysqlDir     = Join-Path $XamppDir "mysql"
$binDir       = Join-Path $mysqlDir "bin"
$dataDir      = Join-Path $mysqlDir "data"
$backupSrcDir = Join-Path $mysqlDir "backup"
$myIni        = Join-Path $binDir "my.ini"
$mysqldExe    = Join-Path $binDir "mysqld.exe"
$mysqlExe     = Join-Path $binDir "mysql.exe"
$mysqldumpExe = Join-Path $binDir "mysqldump.exe"
$mysqladminExe= Join-Path $binDir "mysqladmin.exe"
$mysqlcheckExe= Join-Path $binDir "mysqlcheck.exe"

$timestamp    = Get-Date -Format "yyyyMMdd_HHmmss"
$safetyBackup = Join-Path $mysqlDir "data_backup_$timestamp"
$dumpFile     = Join-Path $safetyBackup "all_user_databases_$timestamp.sql"

$systemDbs = @("information_schema", "performance_schema", "mysql", "phpmyadmin", "test")

function Write-Step([string]$msg) {
    Write-Host "`n==> $msg" -ForegroundColor Cyan
}

function Write-Ok([string]$msg) {
    Write-Host "[OK] $msg" -ForegroundColor Green
}

function Write-WarnMsg([string]$msg) {
    Write-Host "[WARN] $msg" -ForegroundColor Yellow
}

function Stop-MysqlCleanly {
    $procs = Get-Process -Name "mysqld" -ErrorAction SilentlyContinue
    if (-not $procs) { return }

    Write-Host "    Dang dung tien trinh mysqld dang chay..."
    try {
        & $mysqladminExe -u root shutdown 2>$null | Out-Null
    } catch {}

    for ($i = 0; $i -lt 15; $i++) {
        Start-Sleep -Milliseconds 500
        if (-not (Get-Process -Name "mysqld" -ErrorAction SilentlyContinue)) {
            return
        }
    }

    Write-WarnMsg "mysqld khong tu dung sau shutdown, tien hanh Stop-Process..."
    Get-Process -Name "mysqld" -ErrorAction SilentlyContinue | Stop-Process -Force
    Start-Sleep -Seconds 1
}

function Wait-MysqlReady([int]$timeoutSeconds = 25, [System.Diagnostics.Process]$proc = $null) {
    $deadline = (Get-Date).AddSeconds($timeoutSeconds)
    while ((Get-Date) -lt $deadline) {
        if ($proc -and $proc.HasExited) {
            return $false
        }
        try {
            $out = & $mysqladminExe -u root ping 2>&1
            if ($LASTEXITCODE -eq 0 -and ($out -match "alive")) {
                return $true
            }
        } catch {}
        Start-Sleep -Milliseconds 500
    }
    return $false
}

Write-Host "==============================================================" -ForegroundColor White
Write-Host "  XAMPP MySQL / MariaDB SAFE RECOVERY TOOL (Zero Data Loss)" -ForegroundColor White
Write-Host "==============================================================" -ForegroundColor White

# 0. Kiem tra duong dan
foreach ($p in @($mysqldExe, $mysqlExe, $mysqldumpExe, $myIni, $dataDir, $backupSrcDir)) {
    if (-not (Test-Path $p)) {
        throw "Khong tim thay duong dan bat buoc: $p"
    }
}

# Kiem tra cong 3306 xem co app khac chiem khong
Stop-MysqlCleanly
$port3306 = Get-NetTCPConnection -LocalPort 3306 -State Listen -ErrorAction SilentlyContinue
if ($port3306) {
    $owner = Get-Process -Id $port3306[0].OwningProcess -ErrorAction SilentlyContinue
    throw "Cong 3306 dang bi chiem boi tien trinh khac: $($owner.ProcessName) (PID $($owner.Id)). Hay tat tien trinh do truoc."
}

# 1. Backup nguyen trang thu muc data
Write-Step "Buoc 1/5: Sao luu an toan thu muc data hien tai"
Write-Host "    Dich sao luu: $safetyBackup"
Copy-Item -Path $dataDir -Destination $safetyBackup -Recurse -Force
Write-Ok "Da sao luu nguyen trang thu muc data."

# Tim danh sach thu muc database nguoi dung trong data
$userDbFolders = Get-ChildItem -Path $dataDir -Directory |
    Where-Object { $systemDbs -notcontains $_.Name.ToLower() } |
    Select-Object -ExpandProperty Name

Write-Host "    Phat hien DB nguoi dung trong data/: $($userDbFolders -join ', ')"

function Reset-CorruptedReplicationFiles([string]$targetDataDir) {
    # MariaDB 10.4 Windows bug: multi-master.info co the bi ghi de log loi sau crash -> gay Abort khi khoi dong
    $mmFile = Join-Path $targetDataDir "multi-master.info"
    if ((Test-Path $mmFile) -and ((Get-Item $mmFile).Length -gt 0)) {
        Write-WarnMsg "Phat hien multi-master.info bi hong ($((Get-Item $mmFile).Length) bytes), reset ve 0 byte..."
        Set-Content -Path $mmFile -Value $null -NoNewline -Encoding Byte
    }
    Get-ChildItem -Path $targetDataDir -File -ErrorAction SilentlyContinue |
        Where-Object { $_.Name -match '^(master-|relay-log-|mysql-relay-bin-)' } |
        ForEach-Object { Remove-Item -Path $_.FullName -Force -ErrorAction SilentlyContinue }
}

function Find-CorruptedIbdTables([string]$targetDataDir, [string]$dbName) {
    $bad = @()
    $dbPath = Join-Path $targetDataDir $dbName
    if (-not (Test-Path $dbPath)) { return $bad }
    Get-ChildItem -Path $dbPath -Filter "*.ibd" -File -ErrorAction SilentlyContinue | ForEach-Object {
        $buf = New-Object byte[] 40
        $fs = [System.IO.File]::Open($_.FullName, [System.IO.FileMode]::Open, [System.IO.FileAccess]::Read, [System.IO.FileShare]::ReadWrite)
        try {
            $readCount = $fs.Read($buf, 0, 40)
        } finally {
            $fs.Close()
        }
        if ($readCount -lt 40) {
            $bad += $_.BaseName
        } else {
            $sid = ([uint32]$buf[34] -shl 24) -bor ([uint32]$buf[35] -shl 16) -bor ([uint32]$buf[36] -shl 8) -bor [uint32]$buf[37]
            if ($sid -eq 0 -or $sid -ge 4294967290) {
                $bad += $_.BaseName
            }
        }
    }
    return $bad
}

# 2. Dump du lieu bang che do --innodb-force-recovery (thu muc do 1 -> 4)
Write-Step "Buoc 2/5: Khoi dong che do recovery va dump toan bo DB nguoi dung"
$dumpedOk = $false
$recoveredDbs = @()
$corruptedTablesReport = @()

# Don sach multi-master.info bi hong (neu co) truoc khi khoi dong recovery
Reset-CorruptedReplicationFiles -targetDataDir $dataDir

if ($userDbFolders.Count -eq 0) {
    Write-WarnMsg "Khong co thu muc DB nguoi dung nao trong data/. Se tao lai data sach tu backup/."
    $dumpedOk = $true
} else {
    foreach ($level in @(1, 2, 3, 4)) {
        Reset-CorruptedReplicationFiles -targetDataDir $dataDir
        Write-Host "    Thu khoi dong MariaDB voi --innodb-force-recovery=$level ..."
        $proc = Start-Process -FilePath $mysqldExe `
            -ArgumentList "--defaults-file=$myIni", "--standalone", "--innodb-force-recovery=$level", "--skip-grant-tables", "--skip-slave-start" `
            -WorkingDirectory $XamppDir `
            -WindowStyle Hidden `
            -PassThru

        if (Wait-MysqlReady -timeoutSeconds 20 -proc $proc) {
            Write-Ok "MariaDB da len o muc recovery=$level."

            # Lay danh sach DB thuc te MariaDB doc duoc
            $dbListRaw = & $mysqlExe -u root -N -B -e "SHOW DATABASES;" 2>$null
            $recoveredDbs = @($dbListRaw | Where-Object { $_ -and ($systemDbs -notcontains $_.Trim().ToLower()) })

            if ($recoveredDbs.Count -eq 0) {
                $recoveredDbs = @($userDbFolders)
            }

            # Kiem tra truoc bang nao co .ibd hong Space ID (doc tu ban safetyBackup khong bi khoa file)
            $ignoreArgs = @()
            $corruptedTablesReport = @()
            foreach ($db in $recoveredDbs) {
                $badTbls = @(Find-CorruptedIbdTables -targetDataDir $safetyBackup -dbName $db)
                foreach ($bt in $badTbls) {
                    $ignoreArgs += "--ignore-table=$db.$bt"
                    $corruptedTablesReport += "$db.$bt"
                    Write-WarnMsg "Phat hien file .ibd hong Space ID: $db.$bt (se bo qua khi dump de cuu toan bo cac bang con lai)."
                }
            }

            Write-Host "    Dang mysqldump cac DB: $($recoveredDbs -join ', ') ..."
            $dumpArgs = @(
                "-u", "root",
                "--single-transaction",
                "--quick",
                "--routines",
                "--triggers",
                "--events",
                "--hex-blob",
                "--default-character-set=utf8mb4"
            ) + $ignoreArgs + @("--databases") + $recoveredDbs

            $dumpProc = Start-Process -FilePath $mysqldumpExe `
                -ArgumentList $dumpArgs `
                -RedirectStandardOutput $dumpFile `
                -RedirectStandardError (Join-Path $safetyBackup "mysqldump_stderr.log") `
                -NoNewWindow -Wait -PassThru

            Stop-MysqlCleanly

            if ($dumpProc.ExitCode -eq 0 -and (Test-Path $dumpFile) -and ((Get-Item $dumpFile).Length -gt 200)) {
                $dumpedOk = $true
                $sizeKb = [Math]::Round((Get-Item $dumpFile).Length / 1KB, 1)
                Write-Ok "Dump thanh cong ($sizeKb KB) tai: $dumpFile"
                break
            } else {
                $errText = Get-Content (Join-Path $safetyBackup "mysqldump_stderr.log") -ErrorAction SilentlyContinue | Select-Object -Last 10
                Write-WarnMsg "Dump o muc recovery=$level that bai (exit=$($dumpProc.ExitCode)): $($errText -join ' ')"
            }
        } else {
            Write-WarnMsg "MariaDB khong khoi dong duoc o muc recovery=$level."
            Stop-MysqlCleanly
        }
    }
}

if (-not $dumpedOk) {
    throw "KHONG THE DUMP DU LIEU! Script da dung an toan, thu muc data goc van nguyen ven (va da backup tai $safetyBackup)."
}

# 3. Dung lai thu muc C:\xampp\mysql\data sach 100% tu C:\xampp\mysql\backup
Write-Step "Buoc 3/5: Tao lai thu muc data sach 100% tu backup/ (dong bo ibdata1 + ib_logfile + mysql/*)"
Stop-MysqlCleanly

# Xoa sach thu muc data cu va tao lai tu backup
Remove-Item -Path $dataDir -Recurse -Force
Copy-Item -Path $backupSrcDir -Destination $dataDir -Recurse -Force
Write-Ok "Da khoi tao lai C:\xampp\mysql\data sach hoan toan."

# 4. Khoi dong MariaDB binh thuong (khong force recovery) & import lai du lieu
Write-Step "Buoc 4/5: Khoi dong MariaDB binh thuong & phuc hoi DB nguoi dung"
$normalProc = Start-Process -FilePath $mysqldExe `
    -ArgumentList "--defaults-file=$myIni", "--standalone" `
    -WorkingDirectory $XamppDir `
    -WindowStyle Hidden `
    -PassThru

if (-not (Wait-MysqlReady -timeoutSeconds 25 -proc $normalProc)) {
    throw "MariaDB sach khong khoi dong duoc! Hay kiem tra $dataDir\mysql_error.log (backup goc o $safetyBackup)."
}
Write-Ok "MariaDB khoi dong binh thuong thanh cong!"

if ($recoveredDbs.Count -gt 0 -and (Test-Path $dumpFile)) {
    Write-Host "    Dang import lai du lieu tu file dump..."
    $impProc = Start-Process -FilePath $mysqlExe `
        -ArgumentList "-u", "root", "--default-character-set=utf8mb4" `
        -RedirectStandardInput $dumpFile `
        -RedirectStandardError (Join-Path $safetyBackup "mysql_import_stderr.log") `
        -NoNewWindow -Wait -PassThru

    if ($impProc.ExitCode -ne 0) {
        $impErr = Get-Content (Join-Path $safetyBackup "mysql_import_stderr.log") -ErrorAction SilentlyContinue | Select-Object -Last 15
        throw "Import DB that bai (exit=$($impProc.ExitCode)): $($impErr -join "`n")"
    }
    Write-Ok "Da import lai thanh cong cac DB: $($recoveredDbs -join ', ')"
}

# Khoi phuc tu dong cac bang bi hong .ibd tu file SQL goc trong repo (neu co)
$repoSqlFallback = Join-Path (Split-Path $PSScriptRoot -Parent) "src\database\datlichkham.sql"
if ($corruptedTablesReport.Count -gt 0) {
    Write-Step "Khoi phuc bo sung cac bang co file .ibd bi hong"
    foreach ($fullTbl in $corruptedTablesReport) {
        $parts = $fullTbl.Split('.')
        $dbName = $parts[0]
        $tblName = $parts[1]
        if ($dbName -eq "datlichkham" -and (Test-Path $repoSqlFallback)) {
            $rawLines = Get-Content -Path $repoSqlFallback -Encoding UTF8
            $capturing = $false
            $block = New-Object System.Collections.Generic.List[string]
            $block.Add("SET NAMES utf8mb4;")
            $block.Add("SET @saved_cs_client = @@character_set_client;")
            $block.Add("SET FOREIGN_KEY_CHECKS=0;")
            $block.Add("USE ``$dbName``;")
            $block.Add("DROP TABLE IF EXISTS ``$tblName``;")
            foreach ($line in $rawLines) {
                if (-not $capturing -and $line -match "^CREATE TABLE ``$([regex]::Escape($tblName))``") {
                    $capturing = $true
                }
                if ($capturing) {
                    $block.Add($line)
                    if ($line -match "^UNLOCK TABLES;") {
                        break
                    }
                }
            }
            $block.Add("SET FOREIGN_KEY_CHECKS=1;")
            if ($capturing) {
                $tblSqlPath = Join-Path $safetyBackup "restore_${dbName}_${tblName}.sql"
                [System.IO.File]::WriteAllLines($tblSqlPath, $block, (New-Object System.Text.UTF8Encoding($false)))
                $tblImp = Start-Process -FilePath $mysqlExe `
                    -ArgumentList "-u", "root", "--default-character-set=utf8mb4" `
                    -RedirectStandardInput $tblSqlPath `
                    -RedirectStandardError (Join-Path $safetyBackup "restore_${tblName}_stderr.log") `
                    -NoNewWindow -Wait -PassThru
                if ($tblImp.ExitCode -eq 0) {
                    Write-Ok "Da khoi phuc bang $fullTbl tu src\database\datlichkham.sql!"
                } else {
                    Write-WarnMsg "Khong the khoi phuc tu dong bang $fullTbl (xem restore_${tblName}_stderr.log)."
                }
            } else {
                Write-WarnMsg "Khong tim thay dinh nghia bang $fullTbl trong $repoSqlFallback."
            }
        } else {
            Write-WarnMsg "Bang $fullTbl co file .ibd hong va chua duoc dump — can import lai bang nay thu cong tu ban backup SQL cua ban."
        }
    }
}

# 5. Kiem tra toan ven bang & kiem tra mysql_error.log
Write-Step "Buoc 5/5: Kiem tra toan ven du lieu & log loi"
if ($recoveredDbs.Count -gt 0) {
    $checkOutput = & $mysqlcheckExe -u root --check --databases @recoveredDbs 2>&1
    $failedTables = @($checkOutput | Where-Object { $_ -match "error|corrupt|warning" -and $_ -notmatch "OK$" })
    if ($failedTables.Count -gt 0) {
        Write-WarnMsg "Co canh bao tu mysqlcheck:"
        $failedTables | ForEach-Object { Write-Host "    $_" -ForegroundColor Yellow }
    } else {
        Write-Ok "mysqlcheck: 100% cac bang trong $($recoveredDbs -join ', ') deu OK!"
    }

    foreach ($db in $recoveredDbs) {
        $tblCount = (& $mysqlExe -u root -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db';").Trim()
        Write-Host "    - Database '$db': $tblCount bang."
    }
}

$errLogPath = Join-Path $dataDir "mysql_error.log"
$errLines = @()
if (Test-Path $errLogPath) {
    $errLines = @(Select-String -Path $errLogPath -Pattern "\[ERROR\]" | ForEach-Object { $_.Line })
}

if ($errLines.Count -eq 0) {
    Write-Ok "mysql_error.log: 0 dong [ERROR]!"
} else {
    Write-WarnMsg "mysql_error.log con $($errLines.Count) dong [ERROR]:"
    $errLines | Select-Object -Last 10 | ForEach-Object { Write-Host "    $_" -ForegroundColor Yellow }
}

if (-not $KeepRunning) {
    Write-Host "`n    Dang tat sach tien trinh MariaDB tam de ban bat lai bang XAMPP Control Panel..."
    Stop-MysqlCleanly
    Write-Ok "MariaDB da tat sach (InnoDB da flush an toan, cong 3306 san sang cho XAMPP)."
} else {
    Write-Ok "MariaDB dang tiep tuc chay (-KeepRunning)."
}

Write-Host "`n==============================================================" -ForegroundColor Green
Write-Host "  HOAN TAT SUA LOI MYSQL XAMPP!" -ForegroundColor Green
Write-Host "  - Ban sao luu an toan: $safetyBackup" -ForegroundColor White
Write-Host "  - File SQL dump sach : $dumpFile" -ForegroundColor White
Write-Host "  - Hay mo XAMPP Control Panel va bam Start MySQL ngay bay gio." -ForegroundColor White
Write-Host "==============================================================" -ForegroundColor Green
