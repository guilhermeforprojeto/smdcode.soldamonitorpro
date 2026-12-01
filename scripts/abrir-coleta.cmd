@echo off
setlocal
cd /d "%~dp0.."

if exist "%ProgramFiles%\Git\mingw64\bin\pdftotext.exe" set "PATH=%ProgramFiles%\Git\mingw64\bin;%PATH%"
where pdftotext.exe >nul 2>&1
if errorlevel 1 (
    echo Leitor de PDF xpdf ^(pdftotext.exe^) nao encontrado.
    pause
    exit /b 1
)

node scripts\coleta-painel.mjs --abrir
if errorlevel 1 pause
