<?php
header('Content-Type: text/html; charset=UTF-8');
error_reporting(0);

$expresion = $_POST['expresion'] ?? '';
$analysis = null;
$rawOutput = '';
$systemError = '';

$baseDataDir = __DIR__ . DIRECTORY_SEPARATOR . 'BasesDeDatos';
$dbFolders = [];

if (is_dir($baseDataDir)) {
    foreach (scandir($baseDataDir) as $item) {
        if ($item === '.' || $item === '..') continue;
        if (is_dir($baseDataDir . DIRECTORY_SEPARATOR . $item)) {
            $dbFolders[] = $item;
        }
    }
    sort($dbFolders);
}

$selectedDb = $_POST['selected_db'] ?? ($dbFolders[0] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'ejecutar') {
    if (trim($expresion) !== '') {
        $projectRoot = __DIR__;
        $tempFile = $projectRoot . DIRECTORY_SEPARATOR . 'temp_input.sql';

        file_put_contents($tempFile, $expresion);

        $projectRootWin = str_replace('/', '\\', $projectRoot);
        $tempFileWin = str_replace('/', '\\', $tempFile);
        $dbArg = str_replace('"', '\"', $selectedDb);

        $cmd = 'cmd /c "cd /d "' . $projectRootWin . '" && java -cp "src;tools\java-cup-11b.jar" Main --file "' . $tempFileWin . '" --json --db "' . $dbArg . '" 2>&1"';
        $rawOutput = shell_exec($cmd);

        if (file_exists($tempFile)) {
            unlink($tempFile);
        }

        $analysis = json_decode(trim($rawOutput), true, 512, JSON_INVALID_UTF8_SUBSTITUTE);

        if (!is_array($analysis) && function_exists('mb_convert_encoding')) {
            $rawOutputUtf8 = mb_convert_encoding($rawOutput, 'UTF-8', 'UTF-8, Windows-1252, ISO-8859-1, CP850');
            $analysis = json_decode(trim($rawOutputUtf8), true, 512, JSON_INVALID_UTF8_SUBSTITUTE);

            if (is_array($analysis)) {
                $rawOutput = $rawOutputUtf8;
            }
        }

        if (!is_array($analysis)) {
            $systemError = "No se pudo interpretar la salida del analizador. Verifica que ya ejecutaste build.bat y que Java este en el PATH.";
        }
    } else {
        $systemError = "Debes escribir o cargar contenido SQL antes de ejecutar.";
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Analizador SQL de Axel</title>
<style>
* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: 'Segoe UI', sans-serif;
    background: radial-gradient(circle at top, #0B0F19, #020617 65%);
    color: #E2E8F0;
}

h1 {
    text-align: center;
    font-size: 42px;
    margin: 16px 0 8px;
    color: #D4AF37;
    font-weight: 800;
    letter-spacing: 0.5px;
}

.subtitle {
    text-align: center;
    color: #94a3b8;
    margin-bottom: 18px;
    font-size: 15px;
}

.container {
    display: flex;
    gap: 20px;
    padding: 20px;
    min-height: calc(100vh - 110px);
}

.card {
    background: rgba(15, 23, 42, 0.68);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border-radius: 20px;
    padding: 20px;
    border: 1px solid rgba(255,255,255,0.08);
    box-shadow: 0 18px 40px rgba(0,0,0,0.25);
}

.left {
    width: 42%;
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.right {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 18px;
}

.section-title {
    font-size: 16px;
    color: #e2e8f0;
    font-weight: 700;
    margin: 0 0 10px;
}

.selector-box {
    margin-bottom: 10px;
}

select {
    width: 100%;
    padding: 12px;
    border-radius: 12px;
    border: 1px solid rgba(255,255,255,0.08);
    background: #020617;
    color: #E2E8F0;
    outline: none;
    margin-bottom: 14px;
}

.editor-wrap {
    background: #020617;
    border-radius: 14px;
    border: 1px solid rgba(255,255,255,0.06);
    overflow: hidden;
}

.editor-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 14px;
    background: rgba(255,255,255,0.03);
    border-bottom: 1px solid rgba(255,255,255,0.05);
    font-size: 13px;
    color: #94a3b8;
}

.file-name {
    color: #38bdf8;
    font-size: 12px;
}

textarea {
    width: 100%;
    min-height: 320px;
    resize: vertical;
    padding: 16px;
    background: transparent;
    color: #22c55e;
    border: none;
    outline: none;
    font-size: 15px;
    font-family: Consolas, monospace;
    line-height: 1.5;
}

.actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    margin-top: 14px;
}

.btn {
    border: none;
    padding: 12px 16px;
    border-radius: 10px;
    cursor: pointer;
    font-weight: 700;
    transition: 0.2s ease;
    color: white;
}

.btn:hover {
    transform: translateY(-1px);
}

.btn-primary {
    background: linear-gradient(135deg, #2563eb, #1d4ed8);
}

.btn-secondary {
    background: linear-gradient(135deg, #0f766e, #0d9488);
}

.btn-warning {
    background: linear-gradient(135deg, #b45309, #d97706);
}

.result-box {
    background: #020617;
    padding: 18px;
    border-radius: 14px;
    border: 1px solid rgba(255,255,255,0.06);
    min-height: 130px;
    font-family: Consolas, monospace;
}

.ok-text {
    color: #22c55e;
    font-weight: bold;
}

.error-text {
    color: #ef4444;
    font-weight: bold;
}

.warning-text {
    color: #f59e0b;
    font-weight: bold;
}

.search-bar {
    display: flex;
    gap: 10px;
    margin-bottom: 12px;
}

.search-bar input {
    flex: 1;
    padding: 10px 12px;
    border-radius: 8px;
    border: none;
    outline: none;
    background: #e2e8f0;
    color: #0f172a;
}

.search-bar button {
    background: #16a34a;
    border: none;
    color: white;
    border-radius: 8px;
    padding: 10px 14px;
    cursor: pointer;
    font-weight: 700;
}

.table-wrap {
    overflow-x: auto;
}

table {
    width: 100%;
    border-collapse: collapse;
    background: rgba(2,6,23,0.85);
    border-radius: 14px;
    overflow: hidden;
}

th {
    background: #020617;
    color: #94a3b8;
    padding: 12px;
    text-align: left;
    font-size: 13px;
}

td {
    padding: 12px;
    border-bottom: 1px solid rgba(255,255,255,0.06);
    font-size: 14px;
    color: #e2e8f0;
}

tr:hover {
    background: rgba(255,255,255,0.04);
}

.empty-state {
    color: #94a3b8;
    text-align: center;
    padding: 30px 10px;
}

.raw-output {
    background: #111827;
    color: #e5e7eb;
    border-radius: 12px;
    padding: 14px;
    white-space: pre-wrap;
    font-family: Consolas, monospace;
    font-size: 13px;
    border: 1px solid rgba(255,255,255,0.06);
}

.note {
    margin-top: 10px;
    color: #94a3b8;
    font-size: 12px;
}

/* FASE 3 */
.execution-card {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

.phase-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    margin-bottom: 14px;
}

.phase-badge {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    border-radius: 999px;
    font-size: 13px;
    font-weight: 800;
    letter-spacing: 0.3px;
}

.phase-badge-success {
    background: rgba(34, 197, 94, 0.16);
    color: #86efac;
    border: 1px solid rgba(34, 197, 94, 0.25);
}

.phase-badge-error {
    background: rgba(239, 68, 68, 0.16);
    color: #fca5a5;
    border: 1px solid rgba(239, 68, 68, 0.25);
}

.phase-title {
    font-size: 18px;
    font-weight: 800;
    color: #e2e8f0;
}

.phase-subtitle {
    color: #94a3b8;
    font-size: 13px;
    margin-top: 4px;
}

.execution-panel {
    background: linear-gradient(180deg, rgba(2,6,23,0.92), rgba(2,6,23,0.82));
    border: 1px solid rgba(255,255,255,0.06);
    border-radius: 16px;
    padding: 18px;
}

.execution-highlight {
    margin-top: 14px;
    padding: 14px 16px;
    border-radius: 12px;
    font-weight: 700;
    border: 1px solid rgba(255,255,255,0.06);
}

.execution-highlight.success {
    background: rgba(34, 197, 94, 0.10);
    color: #86efac;
}

.execution-highlight.error {
    background: rgba(239, 68, 68, 0.10);
    color: #fca5a5;
}

.execution-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(120px, 1fr));
    gap: 12px;
    margin-top: 14px;
}

.execution-stat {
    background: rgba(255,255,255,0.03);
    border: 1px solid rgba(255,255,255,0.05);
    border-radius: 14px;
    padding: 14px;
}

.execution-stat-label {
    color: #94a3b8;
    font-size: 12px;
    margin-bottom: 6px;
}

.execution-stat-value {
    color: #e2e8f0;
    font-size: 18px;
    font-weight: 800;
}

.execution-muted {
    color: #94a3b8;
}

.query-box {
    margin-top: 16px;
}

.query-label {
    color: #94a3b8;
    font-size: 12px;
    margin-bottom: 8px;
    text-transform: uppercase;
    letter-spacing: 0.4px;
}

.query-preview {
    margin-top: 12px;
    padding: 12px;
    border-radius: 10px;
    background: rgba(255,255,255,0.03);
    color: #cbd5e1;
    font-family: Consolas, monospace;
    white-space: pre-wrap;
    word-break: break-word;
    border: 1px solid rgba(255,255,255,0.05);
}

.result-table-wrap {
    margin-top: 16px;
    border-radius: 14px;
    overflow-x: auto;
    border: 1px solid rgba(255,255,255,0.06);
}

.result-table {
    width: 100%;
    border-collapse: collapse;
    background: rgba(2,6,23,0.85);
}

.result-table th {
    background: #020617;
    color: #94a3b8;
    padding: 12px;
    text-align: left;
    font-size: 13px;
}

.result-table td {
    padding: 12px;
    border-bottom: 1px solid rgba(255,255,255,0.06);
    font-size: 14px;
    color: #e2e8f0;
}

.result-table tr:hover {
    background: rgba(255,255,255,0.04);
}

.debug-box {
    margin-top: 12px;
    padding: 12px;
    border-radius: 10px;
    background: rgba(245, 158, 11, 0.08);
    color: #fcd34d;
    font-size: 13px;
    border: 1px solid rgba(245, 158, 11, 0.15);
}

@media (max-width: 1100px) {
    .container {
        flex-direction: column;
    }

    .left {
        width: 100%;
    }
}

@media (max-width: 900px) {
    .execution-grid {
        grid-template-columns: 1fr 1fr;
    }
}
</style>
</head>
<body>

<h1>Analizador SQL de Axel</h1>
<div class="subtitle">Fases 1, 2 y 3 integradas • JFlex + CUP + Java + PHP</div>

<div class="container">
    <div class="left">
        <div class="card">
            <h3 class="section-title">Editor de entrada SQL</h3>

            <form method="POST" id="mainForm">
                <div class="selector-box">
                    <label for="selected_db" class="section-title" style="font-size:14px; margin-bottom:8px; display:block;">
                        Carpeta / Base de datos TXT
                    </label>
                    <select name="selected_db" id="selected_db" onchange="updateActiveDbLabel()">
                        <?php foreach ($dbFolders as $folder): ?>
                            <option value="<?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>" <?= $folder === $selectedDb ? 'selected' : '' ?>>
                                <?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="editor-wrap">
                    <div class="editor-top">
                        <span>📄 Entrada del archivo / editor manual</span>
                        <span class="file-name" id="fileName">Ningun archivo cargado</span>
                    </div>

                    <textarea
                        name="expresion"
                        id="sqlInput"
                        placeholder="Escribe o carga aqui tus sentencias SQL..."
                    ><?= htmlspecialchars($expresion, ENT_QUOTES, 'UTF-8') ?></textarea>
                </div>

                <div class="actions">
                    <button class="btn btn-primary" type="submit" name="accion" value="ejecutar">Ejecutar</button>
                    <button class="btn btn-secondary" type="button" id="btnLoadFile">Cargar archivo</button>
                    <button class="btn btn-warning" type="button" id="btnClear">Limpiar entrada</button>
                    <input type="file" id="fileInput" accept=".sql,.txt" hidden>
                </div>

                <div class="note">
                    Puedes pegar varias sentencias SQL en un mismo archivo. El sistema validara las sentencias y luego intentara ejecutar sobre la carpeta de tablas TXT seleccionada.
                </div>
            </form>
        </div>

        <div class="card">
            <h3 class="section-title">Resultado general</h3>
            <div class="result-box">
                <?php if ($systemError): ?>
                    <div class="error-text"><?= htmlspecialchars($systemError, ENT_QUOTES, 'UTF-8') ?></div>
                <?php elseif (is_array($analysis)): ?>
                    <?php if (!empty($analysis['success'])): ?>
                        <div class="ok-text">✓ Analisis completado sin errores.</div><br>
                    <?php else: ?>
                        <div class="warning-text">⚠ Analisis completado con observaciones.</div><br>
                    <?php endif; ?>

                    <?= htmlspecialchars($analysis['summary'] ?? 'Sin resumen disponible.', ENT_QUOTES, 'UTF-8') ?>
                <?php else: ?>
                    Esperando ejecucion...
                <?php endif; ?>
            </div>

            <?php if ($systemError && $rawOutput): ?>
                <div style="margin-top:14px;">
                    <div class="section-title">Salida cruda del sistema</div>
                    <div class="raw-output"><?= htmlspecialchars($rawOutput, ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="right">
        <?php
            $execution = is_array($analysis) ? ($analysis['execution'] ?? null) : null;
            $selectResult = is_array($execution) ? ($execution['selectResult'] ?? null) : null;
            $executionEnabled = is_array($execution) && !empty($execution['enabled']);
            $executionSuccess = $executionEnabled && !empty($execution['success']);
            $rowCount = is_array($selectResult) ? (int)($selectResult['rowCount'] ?? 0) : 0;
            $columnCount = is_array($selectResult) && !empty($selectResult['columns']) ? count($selectResult['columns']) : 0;
            $displayDb = $execution['databaseName'] ?? $selectedDb;
            $actionLabel = $execution['action'] ?? '';
            $tableNameLabel = $execution['tableName'] ?? '';
            $affectedRows = (int)($execution['affectedRows'] ?? 0);
        ?>

        <div class="card execution-card">
            <div class="phase-header">
                <div>
                    <div class="phase-title">Fase 3 • Motor TXT SQL</div>
                    <div class="phase-subtitle">
                        Ejecucion visual de sentencias SQL sobre archivos TXT.<br>
                        <span style="color:#cbd5e1;">Base activa: <strong id="activeDbLabel"><?= htmlspecialchars($displayDb ?: 'Sin carpeta seleccionada', ENT_QUOTES, 'UTF-8') ?></strong></span>
                    </div>
                </div>

                <?php if ($executionEnabled && $executionSuccess): ?>
                    <div class="phase-badge phase-badge-success">✓ Motor activo</div>
                <?php elseif ($executionEnabled): ?>
                    <div class="phase-badge phase-badge-error">✗ Con observaciones</div>
                <?php else: ?>
                    <div class="phase-badge phase-badge-error">Pendiente de ejecucion</div>
                <?php endif; ?>
            </div>

            <div class="execution-panel">
                <?php if ($executionEnabled): ?>
                    <div class="execution-highlight <?= $executionSuccess ? 'success' : 'error' ?>">
                        <?= htmlspecialchars($execution['message'] ?? 'Sin mensaje disponible.', ENT_QUOTES, 'UTF-8') ?>
                    </div>

                    <div class="execution-grid">
                        <div class="execution-stat">
                            <div class="execution-stat-label">Estado</div>
                            <div class="execution-stat-value"><?= $executionSuccess ? 'Correcto' : 'Con error' ?></div>
                        </div>

                        <div class="execution-stat">
                            <div class="execution-stat-label">Accion</div>
                            <div class="execution-stat-value"><?= htmlspecialchars($actionLabel ?: '-', ENT_QUOTES, 'UTF-8') ?></div>
                        </div>

                        <div class="execution-stat">
                            <div class="execution-stat-label">Tabla</div>
                            <div class="execution-stat-value"><?= htmlspecialchars($tableNameLabel ?: '-', ENT_QUOTES, 'UTF-8') ?></div>
                        </div>

                        <div class="execution-stat">
                            <div class="execution-stat-label">Filas afectadas</div>
                            <div class="execution-stat-value"><?= $affectedRows ?></div>
                        </div>
                    </div>

                    <?php if (!empty($execution['executedQuery'])): ?>
                        <div class="query-box">
                            <div class="query-label">Sentencia ejecutada</div>
                            <div class="query-preview"><?= htmlspecialchars($execution['executedQuery'], ENT_QUOTES, 'UTF-8') ?></div>
                        </div>
                    <?php endif; ?>

                    <?php if (is_array($selectResult) && !empty($selectResult['columns'])): ?>
                        <div class="result-table-wrap">
                            <table class="result-table">
                                <thead>
                                    <tr>
                                        <?php foreach (($selectResult['columns'] ?? []) as $column): ?>
                                            <th><?= htmlspecialchars($column, ENT_QUOTES, 'UTF-8') ?></th>
                                        <?php endforeach; ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($selectResult['rows'])): ?>
                                        <?php foreach ($selectResult['rows'] as $row): ?>
                                            <tr>
                                                <?php foreach ($row as $cell): ?>
                                                    <td><?= htmlspecialchars((string)$cell, ENT_QUOTES, 'UTF-8') ?></td>
                                                <?php endforeach; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="<?= $columnCount ?: 1 ?>" class="empty-state">
                                                La consulta no devolvio filas.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
            
                    <?php endif; ?>
                <?php else: ?>
                    <div class="execution-highlight error">
                        Aqui aparecera la evidencia funcional del motor TXT cuando la sentencia no tenga errores lexicos ni sintacticos.
                    </div>

                    <?php if (is_array($analysis) && !isset($analysis['execution'])): ?>
                        <div class="debug-box">
                            No se recibio la seccion <strong>execution</strong> desde Java. El siguiente paso es conectar <strong>Main.java</strong> con el motor TXT usando la carpeta seleccionada.
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <h3 class="section-title">Errores lexicos / sintacticos</h3>

            <div class="search-bar">
                <input type="text" id="searchInput" placeholder="Buscar en la tabla...">
                <button type="button" onclick="window.location.reload()">Recargar</button>
            </div>

            <div class="table-wrap">
                <table id="errorTable">
                    <thead>
                        <tr>
                            <th>No.</th>
                            <th>Sentencia</th>
                            <th>Tipo</th>
                            <th>Linea</th>
                            <th>Columna</th>
                            <th>Lexema</th>
                            <th>Mensaje</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (is_array($analysis) && !empty($analysis['errors'])): ?>
                            <?php foreach ($analysis['errors'] as $i => $error): ?>
                                <tr>
                                    <td><?= $i + 1 ?></td>
                                    <td><?= (int)($error['statement'] ?? 0) ?></td>
                                    <td><?= htmlspecialchars($error['type'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= (int)($error['line'] ?? 0) ?></td>
                                    <td><?= (int)($error['column'] ?? 0) ?></td>
                                    <td><?= htmlspecialchars($error['lexeme'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                    <td><?= htmlspecialchars($error['message'] ?? '', ENT_QUOTES, 'UTF-8') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="empty-state">No hay errores para mostrar todavia.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
const fileInput = document.getElementById('fileInput');
const btnLoadFile = document.getElementById('btnLoadFile');
const btnClear = document.getElementById('btnClear');
const sqlInput = document.getElementById('sqlInput');
const fileName = document.getElementById('fileName');
const searchInput = document.getElementById('searchInput');

function updateActiveDbLabel() {
    const select = document.getElementById('selected_db');
    const label = document.getElementById('activeDbLabel');

    if (select && label) {
        label.textContent = select.value || 'Sin carpeta seleccionada';
    }
}

btnLoadFile.addEventListener('click', () => {
    fileInput.click();
});

fileInput.addEventListener('change', (event) => {
    const file = event.target.files[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = function(e) {
        sqlInput.value = e.target.result;
        fileName.textContent = file.name;
    };
    reader.readAsText(file, 'UTF-8');
});

btnClear.addEventListener('click', () => {
    sqlInput.value = '';
    fileInput.value = '';
    fileName.textContent = 'Ningun archivo cargado';
    window.location.href = window.location.pathname;
});

searchInput.addEventListener('keyup', function() {
    const filter = this.value.toLowerCase();
    const rows = document.querySelectorAll('#errorTable tbody tr');

    rows.forEach(row => {
        const text = row.innerText.toLowerCase();
        row.style.display = text.includes(filter) ? '' : 'none';
    });
});
</script>

</body>
</html>