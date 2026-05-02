@echo off
setlocal

cd /d "%~dp0"

echo ==========================================
echo   LIMPIANDO ARCHIVOS GENERADOS ANTERIORES
echo ==========================================

if exist "src\Lexer.java" del /q "src\Lexer.java"
if exist "src\parser.java" del /q "src\parser.java"
if exist "src\sym.java" del /q "src\sym.java"
del /q "src\*.class" 2>nul

echo.
echo ==========================================
echo   GENERANDO ANALIZADOR LEXICO CON JFLEX
echo ==========================================
java -jar "tools\jflex-full-1.9.1.jar" -d "src" "src\lexer.flex"
if errorlevel 1 goto error

echo.
echo ==========================================
echo   GENERANDO ANALIZADOR SINTACTICO CON CUP
echo ==========================================
java -jar "tools\java-cup-11b.jar" -destdir "src" -parser parser -symbols sym "src\parser.cup"
if errorlevel 1 goto error

echo.
echo ==========================================
echo   COMPILANDO ARCHIVOS JAVA
echo ==========================================
javac -cp "src;tools\java-cup-11b.jar" src\*.java
if errorlevel 1 goto error

echo.
echo ==========================================
echo   PROYECTO GENERADO Y COMPILADO CON EXITO
echo ==========================================
pause
exit /b 0

:error
echo.
echo ==========================================
echo   OCURRIO UN ERROR EN LA CONSTRUCCION
echo ==========================================
pause
exit /b 1