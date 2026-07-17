@echo off
setlocal enabledelayedexpansion

set "ROOT=%~dp0"
set "OUT=%ROOT%out"
set "START=%TIME%"

echo ========================================
echo  Sigma Tax Pro - Static Export Builder
echo  Windows Deployment Script
echo ========================================
echo.

:: ── 1. Clean previous build ──
echo [1/4] Cleaning previous build...
if exist "%OUT%" (
  rmdir /s /q "%OUT%"
  echo  Removed out\ directory
) else (
  echo  No previous build found
)
echo.

:: ── 2. Install dependencies (if needed) ──
echo [2/4] Checking dependencies...
if not exist "%ROOT%node_modules" (
  echo  Running npm install...
  cd /d "%ROOT%"
  call npm install
  if errorlevel 1 (
    echo [ERROR] npm install failed
    exit /b 1
  )
) else (
  echo  Dependencies up to date
)
echo.

:: ── 3. Production build ──
echo [3/4] Running production build...
cd /d "%ROOT%"
call npm run build
if errorlevel 1 (
  echo [ERROR] Build failed
  exit /b 1
)
echo.

:: ── 4. Verify build output ──
echo [4/4] Verifying build output...

:: Count HTML files
set "HTML_COUNT=0"
for /r "%OUT%" %%f in (*.html) do set /a HTML_COUNT+=1

:: Check essential files
set "ESSENTIAL_OK=1"
if not exist "%OUT%\index.html" echo  [MISSING] index.html & set ESSENTIAL_OK=0
if not exist "%OUT%\robots.txt" echo  [MISSING] robots.txt & set ESSENTIAL_OK=0
if not exist "%OUT%\.htaccess" echo  [MISSING] .htaccess & set ESSENTIAL_OK=0
if not exist "%OUT%\sitemap.xml" echo  [MISSING] sitemap.xml & set ESSENTIAL_OK=0
if not exist "%OUT%\404\index.html" echo  [MISSING] 404/index.html & set ESSENTIAL_OK=0
if not exist "%OUT%\_next" echo  [MISSING] _next/ directory & set ESSENTIAL_OK=0

:: Calculate total file count
set "TOTAL_FILES=0"
for /r "%OUT%" %%f in (*) do set /a TOTAL_FILES+=1

:: Calculate size (MB)
set "SIZE_KB=0"
for /f "tokens=3" %%a in ('dir /s /a-d "%OUT%" 2^>nul ^| findstr /b " " ^| findstr /c:"File(s)"') do set "SIZE_KB=%%a"

echo.
echo ========================================
echo  Build Complete
echo ========================================
echo  HTML pages:   !HTML_COUNT!
echo  Total files:  !TOTAL_FILES!
echo  Build size:   !SIZE_KB!
echo  Start:        !START!
echo  End:          !TIME!
echo ========================================

if !ESSENTIAL_OK! equ 0 (
  echo [WARNING] Essential files missing - review warnings above
  exit /b 1
) else (
  echo [OK] All essential files present
)

endlocal
