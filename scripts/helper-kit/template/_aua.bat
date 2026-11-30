@echo off
rem Shared by all buttons in this folder: runs one action on the server.
rem Called as: _aua.bat <action> "<what is happening>"
setlocal
chcp 65001 >nul
set "DIR=%~dp0"
set "KEY=%DIR%schluessel"

rem Windows' ssh refuses a key file that other users could read
icacls "%KEY%" /inheritance:r /grant:r "%USERNAME%:R" >nul 2>&1

rem Remember the server's fingerprint, so ssh knows it talks to the right server
if not exist "%USERPROFILE%\.ssh" mkdir "%USERPROFILE%\.ssh"
findstr /l /x /g:"%DIR%server-fingerabdruck" "%USERPROFILE%\.ssh\known_hosts" >nul 2>&1 || type "%DIR%server-fingerabdruck" >> "%USERPROFILE%\.ssh\known_hosts"

echo.
echo   %~2
echo   Bitte warten, das kann bis zu einer Minute dauern ...
echo.
ssh -i "%KEY%" -o IdentitiesOnly=yes -o BatchMode=yes -o StrictHostKeyChecking=yes -p __PORT__ __USER__@__HOST__ %1
if errorlevel 1 (
  echo.
  echo   Etwas hat nicht geklappt. Bitte ein Foto von diesem Fenster an __CONTACT__ schicken.
)
echo.
echo   Zum Schliessen eine beliebige Taste druecken.
pause >nul
