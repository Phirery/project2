@echo off
title Fix XAMPP MySQL (Safe Recovery)
echo ==============================================================
echo  XAMPP MySQL Safe Recovery Tool
echo  Backup -> Recovery Dump -> Clean Rebuild -> Restore -> Verify
echo ==============================================================
echo.
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0fix-xampp-mysql.ps1"
echo.
if errorlevel 1 (
    echo [ERROR] Qua trinh sua loi bi dung. Thu muc data goc da duoc bao toan.
) else (
    echo [DONE] Thanh cong! Ban co the mo XAMPP Control Panel va bam Start MySQL.
)
pause
