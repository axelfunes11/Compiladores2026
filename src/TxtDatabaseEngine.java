import java.io.IOException;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.Paths;
import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

public class TxtDatabaseEngine {

    private final Path baseDirectory;

    public TxtDatabaseEngine(String basePath) {
        this.baseDirectory = Paths.get(basePath);
    }

    public ExecutionResult execute(String input) throws Exception {
        ExecutionResult result = new ExecutionResult();
        result.enabled = true;
        result.success = true;
        result.databaseName = baseDirectory.getFileName() == null
                ? baseDirectory.toString()
                : baseDirectory.getFileName().toString();

        if (!Files.exists(baseDirectory)) {
            throw new Exception("La carpeta/base de datos TXT no existe: " + baseDirectory);
        }

        List<String> statements = splitStatements(input);
        if (statements.isEmpty()) {
            result.success = false;
            result.message = "No se encontraron sentencias para ejecutar.";
            return result;
        }

        int executed = 0;

        for (String raw : statements) {
            String statement = raw.trim();
            if (statement.isEmpty()) {
                continue;
            }

            String lower = statement.toLowerCase();

            if (lower.startsWith("create table")) {
                executeCreateTable(statement, result);
                executed++;
            } else if (lower.startsWith("insert into")) {
                executeInsert(statement, result);
                executed++;
            } else if (lower.startsWith("select")) {
                executeSelect(statement, result);
                executed++;
            } else if (lower.startsWith("update")) {
                executeUpdate(statement, result);
                executed++;
            } else {
                throw new Exception("Sentencia no soportada por el motor TXT: " + statement);
            }
        }

        if (result.message == null || result.message.trim().isEmpty()) {
            result.message = "Se ejecutaron " + executed + " sentencia(s) correctamente sobre archivos TXT.";
        }

        return result;
    }

    private void executeCreateTable(String statement, ExecutionResult result) throws Exception {
        Pattern pattern = Pattern.compile(
                "(?is)^create\\s+table\\s+([a-zA-Z_][a-zA-Z0-9_]*)\\s*\\((.*)\\)\\s*;?$"
        );

        Matcher matcher = pattern.matcher(statement.trim());
        if (!matcher.matches()) {
            throw new Exception("No se pudo interpretar CREATE TABLE.");
        }

        String tableName = matcher.group(1).trim();
        String columnsBlock = matcher.group(2).trim();

        Path tablePath = getTablePath(tableName);
        if (Files.exists(tablePath)) {
            throw new Exception("La tabla '" + tableName + "' ya existe en la carpeta TXT seleccionada.");
        }

        List<String> definitions = splitByCommaRespectingParentheses(columnsBlock);
        List<String> columns = new ArrayList<>();

        for (String def : definitions) {
            String clean = def.trim();
            if (clean.isEmpty()) continue;

            String[] parts = clean.split("\\s+");
            if (parts.length < 2) {
                throw new Exception("Definicion de columna invalida en CREATE TABLE: " + clean);
            }

            columns.add(parts[0].trim());
        }

        if (columns.isEmpty()) {
            throw new Exception("No se encontraron columnas validas en CREATE TABLE.");
        }

        Files.createDirectories(baseDirectory);

        StringBuilder sb = new StringBuilder();
        sb.append("TABLA: ").append(tableName).append("\n");
        sb.append("COLUMNAS:\n");
        sb.append(String.join(" | ", columns)).append("\n\n");
        sb.append("FILAS:\n");

        Files.writeString(tablePath, sb.toString(), StandardCharsets.UTF_8);

        result.success = true;
        result.action = "CREATE_TABLE";
        result.tableName = tableName;
        result.executedQuery = statement;
        result.affectedRows = 0;
        result.selectResult = null;
        result.message = "Tabla '" + tableName + "' creada correctamente en archivos TXT.";
    }

    private void executeInsert(String statement, ExecutionResult result) throws Exception {
        Pattern pattern = Pattern.compile(
                "(?is)^insert\\s+into\\s+([a-zA-Z_][a-zA-Z0-9_]*)\\s*\\((.*?)\\)\\s*values\\s*\\((.*?)\\)\\s*;?$"
        );

        Matcher matcher = pattern.matcher(statement.trim());
        if (!matcher.matches()) {
            throw new Exception("No se pudo interpretar INSERT INTO ... VALUES.");
        }

        String tableName = matcher.group(1).trim();
        String columnsBlock = matcher.group(2).trim();
        String valuesBlock = matcher.group(3).trim();

        TxtTableData table = loadTable(tableName);

        List<String> insertColumns = splitByCommaRespectingParentheses(columnsBlock);
        List<String> insertValues = splitValuesRespectingQuotes(valuesBlock);

        if (insertColumns.size() != insertValues.size()) {
            throw new Exception("La cantidad de columnas no coincide con la cantidad de valores en INSERT.");
        }

        LinkedHashMap<String, String> newRow = new LinkedHashMap<>();
        for (String tableColumn : table.columns) {
            newRow.put(tableColumn, "");
        }

        for (int i = 0; i < insertColumns.size(); i++) {
            String column = insertColumns.get(i).trim();
            String value = normalizeValue(insertValues.get(i));

            if (!table.columns.contains(column)) {
                throw new Exception("La columna '" + column + "' no existe en la tabla '" + tableName + "'.");
            }

            newRow.put(column, value);
        }

        table.rows.add(newRow);
        saveTable(table);

        result.success = true;
        result.action = "INSERT";
        result.tableName = tableName;
        result.executedQuery = statement;
        result.affectedRows = 1;
        result.selectResult = null;
        result.message = "Se inserto 1 registro en la tabla '" + tableName + "'.";
    }

    private void executeSelect(String statement, ExecutionResult result) throws Exception {
        Pattern pattern = Pattern.compile(
                "(?is)^select\\s+(.+?)\\s+from\\s+([a-zA-Z_][a-zA-Z0-9_]*)(?:\\s+where\\s+(.+?))?\\s*;?$"
        );

        Matcher matcher = pattern.matcher(statement.trim());
        if (!matcher.matches()) {
            throw new Exception("No se pudo interpretar SELECT.");
        }

        String fieldsPart = matcher.group(1).trim();
        String tableName = matcher.group(2).trim();
        String wherePart = matcher.group(3) != null ? matcher.group(3).trim() : null;

        TxtTableData table = loadTable(tableName);
        List<LinkedHashMap<String, String>> filteredRows = applyWhere(table, wherePart);

        SelectResult selectResult = new SelectResult();
        selectResult.query = statement;

        if (fieldsPart.matches("(?i)^conteo\\s*\\(\\s*\\*\\s*\\)$")) {
            selectResult.columns.add("conteo");

            List<String> row = new ArrayList<>();
            row.add(String.valueOf(filteredRows.size()));
            selectResult.rows.add(row);

            result.success = true;
            result.action = "SELECT";
            result.tableName = tableName;
            result.executedQuery = statement;
            result.affectedRows = filteredRows.size();
            result.selectResult = selectResult;
            result.message = "Consulta conteo(*) ejecutada correctamente.";
            return;
        }

        List<String> selectedColumns = new ArrayList<>();

        if (fieldsPart.equals("*")) {
            selectedColumns.addAll(table.columns);
        } else {
            List<String> parts = splitByCommaRespectingParentheses(fieldsPart);
            for (String part : parts) {
                String col = part.trim();
                if (!table.columns.contains(col)) {
                    throw new Exception("La columna '" + col + "' no existe en la tabla '" + tableName + "'.");
                }
                selectedColumns.add(col);
            }
        }

        selectResult.columns.addAll(selectedColumns);

        for (LinkedHashMap<String, String> sourceRow : filteredRows) {
            List<String> newRow = new ArrayList<>();
            for (String column : selectedColumns) {
                newRow.add(sourceRow.getOrDefault(column, ""));
            }
            selectResult.rows.add(newRow);
        }

        result.success = true;
        result.action = "SELECT";
        result.tableName = tableName;
        result.executedQuery = statement;
        result.affectedRows = filteredRows.size();
        result.selectResult = selectResult;
        result.message = "Consulta SELECT ejecutada correctamente.";
    }

    private void executeUpdate(String statement, ExecutionResult result) throws Exception {
        Pattern pattern = Pattern.compile(
                "(?is)^update\\s+([a-zA-Z_][a-zA-Z0-9_]*)\\s+set\\s+([a-zA-Z_][a-zA-Z0-9_]*)\\s*=\\s*(.+?)(?:\\s+where\\s+(.+?))?\\s*;?$"
        );

        Matcher matcher = pattern.matcher(statement.trim());
        if (!matcher.matches()) {
            throw new Exception("No se pudo interpretar UPDATE.");
        }

        String tableName = matcher.group(1).trim();
        String setColumn = matcher.group(2).trim();
        String setValue = normalizeValue(matcher.group(3).trim());
        String wherePart = matcher.group(4) != null ? matcher.group(4).trim() : null;

        TxtTableData table = loadTable(tableName);

        if (!table.columns.contains(setColumn)) {
            throw new Exception("La columna '" + setColumn + "' no existe en la tabla '" + tableName + "'.");
        }

        List<LinkedHashMap<String, String>> targetRows = applyWhere(table, wherePart);
        int updated = 0;

        for (LinkedHashMap<String, String> row : table.rows) {
            if (targetRows.contains(row)) {
                row.put(setColumn, setValue);
                updated++;
            }
        }

        saveTable(table);

        result.success = true;
        result.action = "UPDATE";
        result.tableName = tableName;
        result.executedQuery = statement;
        result.affectedRows = updated;
        result.selectResult = null;
        result.message = "Se actualizaron " + updated + " registro(s) en la tabla '" + tableName + "'.";
    }

    private List<LinkedHashMap<String, String>> applyWhere(TxtTableData table, String wherePart) throws Exception {
        if (wherePart == null || wherePart.trim().isEmpty()) {
            return new ArrayList<>(table.rows);
        }

        Pattern wherePattern = Pattern.compile(
                "(?is)^([a-zA-Z_][a-zA-Z0-9_]*)\\s*=\\s*(.+)$"
        );

        Matcher matcher = wherePattern.matcher(wherePart.trim());
        if (!matcher.matches()) {
            throw new Exception("La clausula WHERE solo soporta el formato: columna = valor");
        }

        String whereColumn = matcher.group(1).trim();
        String whereValue = normalizeValue(matcher.group(2).trim());

        if (!table.columns.contains(whereColumn)) {
            throw new Exception("La columna '" + whereColumn + "' no existe en la clausula WHERE.");
        }

        List<LinkedHashMap<String, String>> filtered = new ArrayList<>();
        for (LinkedHashMap<String, String> row : table.rows) {
            String currentValue = row.getOrDefault(whereColumn, "");
            if (currentValue.equals(whereValue)) {
                filtered.add(row);
            }
        }

        return filtered;
    }

    private TxtTableData loadTable(String tableName) throws Exception {
        Path tablePath = getTablePath(tableName);

        if (!Files.exists(tablePath)) {
            throw new Exception("La tabla TXT '" + tableName + "' no existe en la carpeta seleccionada.");
        }

        List<String> lines;
        try {
            lines = Files.readAllLines(tablePath, StandardCharsets.UTF_8);
        } catch (IOException ex) {
            throw new Exception("No se pudo leer la tabla TXT '" + tableName + "'.");
        }

        String detectedTableName = "";
        List<String> columns = new ArrayList<>();
        List<LinkedHashMap<String, String>> rows = new ArrayList<>();

        boolean inRows = false;

        for (String rawLine : lines) {
            String line = rawLine.trim();

            if (line.isEmpty()) {
                continue;
            }

            if (line.startsWith("TABLA:")) {
                detectedTableName = line.substring("TABLA:".length()).trim();
                continue;
            }

            if (line.equalsIgnoreCase("COLUMNAS:")) {
                inRows = false;
                continue;
            }

            if (line.equalsIgnoreCase("FILAS:")) {
                inRows = true;
                continue;
            }

            if (columns.isEmpty()) {
                columns.addAll(splitPipeLine(line));
                continue;
            }

            if (inRows) {
                List<String> values = splitPipeLine(line);

                if (values.size() != columns.size()) {
                    throw new Exception("Una fila no coincide con la cantidad de columnas en la tabla '" + tableName + "'.");
                }

                LinkedHashMap<String, String> row = new LinkedHashMap<>();
                for (int i = 0; i < columns.size(); i++) {
                    row.put(columns.get(i), values.get(i));
                }
                rows.add(row);
            }
        }

        if (detectedTableName.isEmpty()) {
            detectedTableName = tableName;
        }

        TxtTableData table = new TxtTableData();
        table.tableName = detectedTableName;
        table.columns = columns;
        table.rows = rows;
        return table;
    }

    private void saveTable(TxtTableData table) throws Exception {
        Files.createDirectories(baseDirectory);

        StringBuilder sb = new StringBuilder();
        sb.append("TABLA: ").append(table.tableName).append("\n");
        sb.append("COLUMNAS:\n");
        sb.append(String.join(" | ", table.columns)).append("\n\n");
        sb.append("FILAS:\n");

        for (LinkedHashMap<String, String> row : table.rows) {
            List<String> values = new ArrayList<>();
            for (String column : table.columns) {
                values.add(row.getOrDefault(column, ""));
            }
            sb.append(String.join(" | ", values)).append("\n");
        }

        Files.writeString(getTablePath(table.tableName), sb.toString(), StandardCharsets.UTF_8);
    }

    private Path getTablePath(String tableName) {
        return baseDirectory.resolve(tableName + ".txt");
    }

    private List<String> splitStatements(String input) {
        List<String> statements = new ArrayList<>();
        StringBuilder current = new StringBuilder();
        boolean inString = false;

        for (int i = 0; i < input.length(); i++) {
            char ch = input.charAt(i);

            if (ch == '\'') {
                inString = !inString;
            }

            if (ch == ';' && !inString) {
                String stmt = current.toString().trim();
                if (!stmt.isEmpty()) {
                    statements.add(stmt + ";");
                }
                current.setLength(0);
            } else {
                current.append(ch);
            }
        }

        String last = current.toString().trim();
        if (!last.isEmpty()) {
            statements.add(last);
        }

        return statements;
    }

    private List<String> splitByCommaRespectingParentheses(String text) {
        List<String> parts = new ArrayList<>();
        StringBuilder current = new StringBuilder();
        int level = 0;
        boolean inString = false;

        for (int i = 0; i < text.length(); i++) {
            char ch = text.charAt(i);

            if (ch == '\'') {
                inString = !inString;
            }

            if (!inString) {
                if (ch == '(') level++;
                if (ch == ')') level--;
            }

            if (ch == ',' && level == 0 && !inString) {
                parts.add(current.toString().trim());
                current.setLength(0);
            } else {
                current.append(ch);
            }
        }

        if (!current.toString().trim().isEmpty()) {
            parts.add(current.toString().trim());
        }

        return parts;
    }

    private List<String> splitValuesRespectingQuotes(String text) {
        List<String> parts = new ArrayList<>();
        StringBuilder current = new StringBuilder();
        boolean inString = false;

        for (int i = 0; i < text.length(); i++) {
            char ch = text.charAt(i);

            if (ch == '\'') {
                inString = !inString;
            }

            if (ch == ',' && !inString) {
                parts.add(current.toString().trim());
                current.setLength(0);
            } else {
                current.append(ch);
            }
        }

        if (!current.toString().trim().isEmpty()) {
            parts.add(current.toString().trim());
        }

        return parts;
    }

    private List<String> splitPipeLine(String line) {
        List<String> parts = new ArrayList<>();
        String[] raw = line.split("\\|");

        for (String item : raw) {
            parts.add(item.trim());
        }

        return parts;
    }

    private String normalizeValue(String value) {
        String clean = value.trim();

        if (clean.endsWith(";")) {
            clean = clean.substring(0, clean.length() - 1).trim();
        }

        if ((clean.startsWith("'") && clean.endsWith("'")) || (clean.startsWith("\"") && clean.endsWith("\""))) {
            clean = clean.substring(1, clean.length() - 1);
        }

        return clean;
    }

    private static class TxtTableData {
        String tableName;
        List<String> columns = new ArrayList<>();
        List<LinkedHashMap<String, String>> rows = new ArrayList<>();
    }
}