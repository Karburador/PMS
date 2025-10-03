@echo off
REM PMS(lease) - User Creation Batch File
REM Creates admin or regular users from command line

echo ========================================
echo    PMS(lease) User Creation Tool
echo ========================================
echo.

REM Check if PHP is available
php --version >nul 2>&1
if %errorlevel% neq 0 (
    echo ERROR: PHP is not installed or not in PATH
    echo Please install PHP or add it to your system PATH
    pause
    exit /b 1
)

REM Check if we're in the right directory
if not exist "config\config.php" (
    echo ERROR: config\config.php not found
    echo Please run this script from the PMS root directory
    pause
    exit /b 1
)

echo PHP found. Starting user creation...
echo.

:MENU
echo Select user type:
echo 1. Create Admin User
echo 2. Create Staff User  
echo 3. Create Tenant User
echo 4. Exit
echo.
set /p choice="Enter your choice (1-4): "

if "%choice%"=="1" goto CREATE_ADMIN
if "%choice%"=="2" goto CREATE_STAFF
if "%choice%"=="3" goto CREATE_TENANT
if "%choice%"=="4" goto EXIT
echo Invalid choice. Please try again.
echo.
goto MENU

:CREATE_ADMIN
echo.
echo ========================================
echo        Creating Admin User
echo ========================================
echo.
set /p admin_name="Enter admin name: "
set /p admin_email="Enter admin email: "
set /p admin_phone="Enter admin phone (optional): "
set /p admin_password="Enter admin password: "

echo Creating admin user...
php -f create_user_cli.php admin "%admin_name%" "%admin_email%" "%admin_phone%" "%admin_password%"
echo.
goto MENU

:CREATE_STAFF
echo.
echo ========================================
echo        Creating Staff User
echo ========================================
echo.
set /p staff_name="Enter staff name: "
set /p staff_email="Enter staff email: "
set /p staff_phone="Enter staff phone (optional): "
set /p staff_password="Enter staff password: "

echo Creating staff user...
php -f create_user_cli.php staff "%staff_name%" "%staff_email%" "%staff_phone%" "%staff_password%"
echo.
goto MENU

:CREATE_TENANT
echo.
echo ========================================
echo        Creating Tenant User
echo ========================================
echo.
set /p tenant_name="Enter tenant name: "
set /p tenant_email="Enter tenant email: "
set /p tenant_phone="Enter tenant phone (optional): "
set /p tenant_password="Enter tenant password: "

echo Creating tenant user...
php -f create_user_cli.php tenant "%tenant_name%" "%tenant_email%" "%tenant_phone%" "%tenant_password%"
echo.
goto MENU

:EXIT
echo.
echo Thank you for using PMS(lease) User Creation Tool!
pause
exit /b 0
