<?php
header('Content-Type: text/html; charset=UTF-8');
error_reporting(0);

$baseDir = __DIR__ . DIRECTORY_SEPARATOR . 'BasesDeDatos';

function listDirectories(string $baseDir): array {
    if (!is_dir($baseDir)) {
        return [];
    }

    $items = scandir($baseDir);
    $dirs = [];

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $fullPath = $baseDir . DIRECTORY_SEPARATOR . $item;
        if (is_dir($fullPath)) {
            $dirs[] = $item;
        }
    }

    sort($dirs);
    return $dirs;
}

function listTxtTables(string $folderPath): array {
    if (!is_dir($folderPath)) {
        return [];
    }

    $items = scandir($folderPath);
    $files = [];

    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }

        $fullPath = $folderPath . DIRECTORY_SEPARATOR . $item;
        if (is_file($fullPath) && strtolower(pathinfo($item, PATHINFO_EXTENSION)) === 'txt') {
            $files[] = $item;
        }
    }

    sort($files);
    return $files;
}

function splitPipeLine(string $line): array {
    $parts = explode('|', $line);
    $clean = [];

    foreach ($parts as $part) {
        $clean[] = trim($part);
    }

    return $clean;
}

function parseTxtTable(string $filePath): array {
    if (!file_exists($filePath)) {
        throw new Exception("No se encontró el archivo de tabla.");
    }

    $lines = file($filePath, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        throw new Exception("No se pudo leer el archivo.");
    }

    $tableName = '';
    $columns = [];
    $rows = [];

    $mode = '';
    $expectColumnsLine = false;

    foreach ($lines as $rawLine) {
        $line = trim($rawLine);

        if ($line === '') {
            continue;
        }

        if (stripos($line, 'TABLA:') === 0) {
            $tableName = trim(substr($line, strlen('TABLA:')));
            continue;
        }

        if (strcasecmp($line, 'COLUMNAS:') === 0) {
            $mode = 'columns';
            $expectColumnsLine = true;
            continue;
        }

        if (strcasecmp($line, 'FILAS:') === 0) {
            $mode = 'rows';
            continue;
        }

        if ($mode === 'columns' && $expectColumnsLine) {
            $columns = splitPipeLine($line);
            $expectColumnsLine = false;
            continue;
        }

        if ($mode === 'rows') {
            $values = splitPipeLine($line);

            if (count($values) !== count($columns)) {
                throw new Exception("Una fila no coincide con la cantidad de columnas en la tabla '{$tableName}'.");
            }

            $assoc = [];
            for ($i = 0; $i < count($columns); $i++) {
                $assoc[$columns[$i]] = $values[$i];
            }

            $rows[] = $assoc;
        }
    }

    if ($tableName === '') {
        throw new Exception("El archivo no contiene la línea TABLA: correctamente.");
    }

    if (empty($columns)) {
        throw new Exception("El archivo no contiene columnas válidas.");
    }

    return [
        'tableName' => $tableName,
        'columns' => $columns,
        'rows' => $rows,
    ];
}

function normalizeSql(string $sql): string {
    return trim(preg_replace('/\s+/', ' ', $sql));
}

function removeQuotes(string $value): string {
    $value = trim($value);

    if (
        (strlen($value) >= 2 && $value[0] === "'" && substr($value, -1) === "'") ||
        (strlen($value) >= 2 && $value[0] === '"' && substr($value, -1) === '"')
    ) {
        return substr($value, 1, -1);
    }

    return $value;
}

function filterRowsByWhere(array $rows, ?string $whereClause): array {
    if ($whereClause === null || trim($whereClause) === '') {
        return $rows;
    }

    if (!preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)\s*=\s*(.+)$/i', trim($whereClause), $matches)) {
        throw new Exception("La cláusula WHERE solo soporta el formato: columna = valor");
    }

    $whereColumn = trim($matches[1]);
    $whereValue = removeQuotes(trim($matches[2]));

    $filtered = [];

    foreach ($rows as $row) {
        if (!array_key_exists($whereColumn, $row)) {
            throw new Exception("La columna '{$whereColumn}' no existe para la cláusula WHERE.");
        }

        if ((string)$row[$whereColumn] === (string)$whereValue) {
            $filtered[] = $row;
        }
    }

    return $filtered;
}

function executeMiniSql(string $sql, array $tableData): array {
    $sql = normalizeSql($sql);

    if ($sql === '') {
        return [
            'query' => '',
            'columns' => $tableData['columns'],
            'rows' => $tableData['rows'],
            'message' => "Mostrando todos los registros de la tabla '{$tableData['tableName']}'.",
        ];
    }

    if (!preg_match('/^select\s+(.+?)\s+from\s+([a-zA-Z_][a-zA-Z0-9_]*)(?:\s+where\s+(.+?))?\s*;?$/i', $sql, $matches)) {
        throw new Exception("Consulta no soportada. Usa SELECT ... FROM ... [WHERE columna = valor].");
    }

    $fieldsPart = trim($matches[1]);
    $tableName = trim($matches[2]);
    $whereClause = isset($matches[3]) ? trim($matches[3]) : null;

    if (strcasecmp($tableName, $tableData['tableName']) !== 0) {
        throw new Exception("La consulta hace referencia a la tabla '{$tableName}', pero el archivo seleccionado corresponde a '{$tableData['tableName']}'.");
    }

    $filteredRows = filterRowsByWhere($tableData['rows'], $whereClause);

    if (preg_match('/^conteo\s*\(\s*\*\s*\)$/i', $fieldsPart)) {
        return [
            'query' => $sql,
            'columns' => ['conteo'],
            'rows' => [
                ['conteo' => (string)count($filteredRows)]
            ],
            'message' => "Consulta conteo(*) ejecutada correctamente.",
        ];
    }

    $selectedColumns = [];

    if ($fieldsPart === '*') {
        $selectedColumns = $tableData['columns'];
    } else {
        $parts = explode(',', $fieldsPart);
        foreach ($parts as $part) {
            $column = trim($part);

            if (!in_array($column, $tableData['columns'], true)) {
                throw new Exception("La columna '{$column}' no existe en la tabla '{$tableData['tableName']}'.");
            }

            $selectedColumns[] = $column;
        }
    }

    $resultRows = [];

    foreach ($filteredRows as $row) {
        $filteredRow = [];
        foreach ($selectedColumns as $column) {
            $filteredRow[$column] = $row[$column];
        }
        $resultRows[] = $filteredRow;
    }

    return [
        'query' => $sql,
        'columns' => $selectedColumns,
        'rows' => $resultRows,
        'message' => "Consulta SELECT ejecutada correctamente.",
    ];
}

$folders = listDirectories($baseDir);

$selectedFolder = $_POST['folder'] ?? ($folders[0] ?? '');
$selectedFolderPath = $selectedFolder !== '' ? $baseDir . DIRECTORY_SEPARATOR . $selectedFolder : '';
$tables = $selectedFolderPath !== '' ? listTxtTables($selectedFolderPath) : [];

$selectedTable = $_POST['table'] ?? ($tables[0] ?? '');
$query = $_POST['query'] ?? '';

$tableData = null;
$queryResult = null;
$uiMessage = '';
$uiError = '';

if ($selectedFolder !== '' && $selectedTable !== '') {
    try {
        $tablePath = $selectedFolderPath . DIRECTORY_SEPARATOR . $selectedTable;
        $tableData = parseTxtTable($tablePath);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $queryResult = executeMiniSql($query, $tableData);
            $uiMessage = $queryResult['message'];
        }
    } catch (Exception $ex) {
        $uiError = $ex->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Mini SQL TXT de Axel</title>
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
    font-size: 40px;
    margin: 16px 0 8px;
    color: #D4AF37;
    font-weight: 800;
}
.subtitle {
    text-align: center;
    color: #94a3b8;
    margin-bottom: 18px;
}
.container {
    display: flex;
    gap: 20px;
    padding: 20px;
    min-height: calc(100vh - 100px);
}
.left {
    width: 38%;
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
.card {
    background: rgba(15, 23, 42, 0.68);
    backdrop-filter: blur(14px);
    -webkit-backdrop-filter: blur(14px);
    border-radius: 20px;
    padding: 20px;
    border: 1px solid rgba(255,255,255,0.08);
    box-shadow: 0 18px 40px rgba(0,0,0,0.25);
}
.section-title {
    font-size: 16px;
    color: #e2e8f0;
    font-weight: 700;
    margin: 0 0 12px;
}
label {
    display: block;
    margin-bottom: 8px;
    color: #cbd5e1;
    font-size: 14px;
}
select, textarea {
    width: 100%;
    padding: 12px;
    border-radius: 12px;
    border: 1px solid rgba(255,255,255,0.08);
    background: #020617;
    color: #E2E8F0;
    outline: none;
    margin-bottom: 14px;
}
textarea {
    min-height: 150px;
    resize: vertical;
    font-family: Consolas, monospace;
}
.btn {
    border: none;
    padding: 12px 16px;
    border-radius: 10px;
    cursor: pointer;
    font-weight: 700;
    color: white;
    background: linear-gradient(135deg, #2563eb, #1d4ed8);
}
.btn:hover {
    transform: translateY(-1px);
}
.msg-ok {
    background: rgba(34, 197, 94, 0.10);
    color: #86efac;
    border: 1px solid rgba(34, 197, 94, 0.20);
    padding: 14px;
    border-radius: 12px;
    margin-bottom: 12px;
}
.msg-error {
    background: rgba(239, 68, 68, 0.10);
    color: #fca5a5;
    border: 1px solid rgba(239, 68, 68, 0.20);
    padding: 14px;
    border-radius: 12px;
    margin-bottom: 12px;
}
.meta-box {
    background: #020617;
    border: 1px solid rgba(255,255,255,0.06);
    border-radius: 14px;
    padding: 16px;
    line-height: 1.7;
}
.table-wrap {
    overflow-x: auto;
    border-radius: 14px;
    border: 1px solid rgba(255,255,255,0.06);
}
table {
    width: 100%;
    border-collapse: collapse;
    background: rgba(2,6,23,0.85);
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
.query-box {
    background: #020617;
    border: 1px solid rgba(255,255,255,0.06);
    border-radius: 14px;
    padding: 14px;
    font-family: Consolas, monospace;
    white-space: pre-wrap;
    color: #cbd5e1;
}
.note {
    color: #94a3b8;
    font-size: 13px;
    margin-top: 8px;
}
@media (max-width: 1000px) {
    .container {
        flex-direction: column;
    }
    .left {
        width: 100%;
    }
}
</style>
</head>
<body>

<h1>Mini SQL TXT de Axel</h1>
<div class="subtitle">Consulta tablas .txt sin tocar el compilador principal</div>

<div class="container">
    <div class="left">
        <div class="card">
            <h3 class="section-title">Selector de base y tabla</h3>

            <form method="POST">
                <label for="folder">Carpeta / Base de datos</label>
                <select name="folder" id="folder" onchange="this.form.submit()">
                    <?php foreach ($folders as $folder): ?>
                        <option value="<?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>" <?= $folder === $selectedFolder ? 'selected' : '' ?>>
                            <?= htmlspecialchars($folder, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="table">Tabla TXT</label>
                <select name="table" id="table">
                    <?php foreach ($tables as $table): ?>
                        <option value="<?= htmlspecialchars($table, ENT_QUOTES, 'UTF-8') ?>" <?= $table === $selectedTable ? 'selected' : '' ?>>
                            <?= htmlspecialchars($table, ENT_QUOTES, 'UTF-8') ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <label for="query">Consulta Mini SQL</label>
                <textarea name="query" id="query" placeholder="Ejemplo:
select * from estudiantes;
select nombre, edad from estudiantes;
select conteo(*) from estudiantes;
select * from estudiantes where edad = 20;"><?= htmlspecialchars($query, ENT_QUOTES, 'UTF-8') ?></textarea>

                <button class="btn" type="submit">Ejecutar consulta</button>

                <div class="note">
                    Consultas soportadas: SELECT *, SELECT columnas, SELECT conteo(*), y WHERE con igualdad.
                </div>
            </form>
        </div>

        <div class="card">
            <h3 class="section-title">Información de la tabla</h3>

            <?php if ($tableData): ?>
                <div class="meta-box">
                    <strong>Tabla:</strong> <?= htmlspecialchars($tableData['tableName'], ENT_QUOTES, 'UTF-8') ?><br>
                    <strong>Columnas:</strong> <?= count($tableData['columns']) ?><br>
                    <strong>Filas:</strong> <?= count($tableData['rows']) ?><br>
                    <strong>Archivo:</strong> <?= htmlspecialchars($selectedTable, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php else: ?>
                <div class="meta-box">Selecciona una tabla para ver su información.</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="right">
        <div class="card">
            <h3 class="section-title">Resultado</h3>

            <?php if ($uiError !== ''): ?>
                <div class="msg-error"><?= htmlspecialchars($uiError, ENT_QUOTES, 'UTF-8') ?></div>
            <?php elseif ($uiMessage !== ''): ?>
                <div class="msg-ok"><?= htmlspecialchars($uiMessage, ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <?php if ($queryResult && !empty($queryResult['query'])): ?>
                <div class="query-box"><?= htmlspecialchars($queryResult['query'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>

            <?php
                $displayColumns = [];
                $displayRows = [];

                if ($queryResult) {
                    $displayColumns = $queryResult['columns'];
                    $displayRows = $queryResult['rows'];
                } elseif ($tableData) {
                    $displayColumns = $tableData['columns'];
                    $displayRows = $tableData['rows'];
                }
            ?>

            <?php if (!empty($displayColumns)): ?>
                <div class="table-wrap" style="margin-top: 14px;">
                    <table>
                        <thead>
                            <tr>
                                <?php foreach ($displayColumns as $column): ?>
                                    <th><?= htmlspecialchars($column, ENT_QUOTES, 'UTF-8') ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($displayRows)): ?>
                                <?php foreach ($displayRows as $row): ?>
                                    <tr>
                                        <?php foreach ($displayColumns as $column): ?>
                                            <td><?= htmlspecialchars((string)($row[$column] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="<?= count($displayColumns) ?>" class="empty-state">No hay filas para mostrar.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="meta-box">No hay datos para mostrar todavía.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

</body>
</html>