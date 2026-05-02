import java.io.IOException;
import java.io.StringReader;
import java.nio.charset.StandardCharsets;
import java.nio.file.Files;
import java.nio.file.Paths;
import java.util.ArrayList;
import java.util.List;

public class Main {

    public static void main(String[] args) {
        boolean jsonOutput = hasFlag(args, "--json");
        String selectedDb = readFlagValue(args, "--db");

        try {
            String input = readInput(args);

            if (input == null || input.trim().isEmpty()) {
                AnalysisResult emptyResult = new AnalysisResult();
                emptyResult.success = false;
                emptyResult.summary = "No se recibi\u00F3 contenido para analizar.";

                ExecutionResult execution = new ExecutionResult();
                execution.enabled = false;
                execution.success = false;
                execution.message = "No se recibi\u00F3 contenido para ejecutar.";
                execution.databaseName = selectedDb == null ? "" : selectedDb;
                emptyResult.execution = execution;

                printResult(emptyResult, jsonOutput);
                return;
            }

            AnalysisResult result = analyze(input, selectedDb);
            printResult(result, jsonOutput);

        } catch (Exception ex) {
            if (jsonOutput) {
                System.out.println("{\"success\":false,\"summary\":\"" + escapeJson(ex.getMessage())
                        + "\",\"statements\":[],\"errors\":[],\"execution\":null}");
            } else {
                System.out.println("Error general: " + ex.getMessage());
            }
        }
    }

    private static void printResult(AnalysisResult result, boolean jsonOutput) {
        if (jsonOutput) {
            System.out.println(result.toJson());
        } else {
            System.out.println(result.toHumanReadable());
        }
    }

    private static boolean hasFlag(String[] args, String flag) {
        for (String arg : args) {
            if (flag.equalsIgnoreCase(arg)) {
                return true;
            }
        }
        return false;
    }

    private static String readFlagValue(String[] args, String flag) {
        for (int i = 0; i < args.length; i++) {
            if (flag.equalsIgnoreCase(args[i])) {
                if (i + 1 < args.length) {
                    return args[i + 1];
                }
                return "";
            }
        }
        return "";
    }

    private static String readInput(String[] args) throws IOException {
        String filePath = null;
        List<String> directText = new ArrayList<>();

        for (int i = 0; i < args.length; i++) {
            if ("--json".equalsIgnoreCase(args[i])) {
                continue;
            }

            if ("--db".equalsIgnoreCase(args[i])) {
                i++;
                continue;
            }

            if ("--file".equalsIgnoreCase(args[i])) {
                if (i + 1 >= args.length) {
                    throw new IllegalArgumentException("Debes indicar la ruta despu\u00E9s de --file.");
                }
                filePath = args[++i];
                continue;
            }

            directText.add(args[i]);
        }

        if (filePath != null) {
            return Files.readString(Paths.get(filePath), StandardCharsets.UTF_8);
        }

        if (!directText.isEmpty()) {
            return String.join(" ", directText);
        }

        return "";
    }

    public static AnalysisResult analyze(String input) {
        return analyze(input, "");
    }

    public static AnalysisResult analyze(String input, String selectedDb) {
        AnalysisResult result = new AnalysisResult();

        String normalized = input.replace("\r\n", "\n").replace('\r', '\n');
        List<StatementFragment> fragments = splitStatements(normalized);

        if (fragments.isEmpty()) {
            result.success = false;
            result.summary = "No se encontraron sentencias SQL para analizar.";

            ExecutionResult execution = new ExecutionResult();
            execution.enabled = false;
            execution.success = false;
            execution.databaseName = selectedDb == null ? "" : selectedDb;
            execution.message = "No se encontraron sentencias SQL para ejecutar.";
            result.execution = execution;

            return result;
        }

        int validCount = 0;
        int lexicalCount = 0;
        int syntaxCount = 0;

        for (int i = 0; i < fragments.size(); i++) {
            StatementFragment fragment = fragments.get(i);
            int statementNumber = i + 1;

            StatementResult statementResult = new StatementResult();
            statementResult.index = statementNumber;
            statementResult.type = detectStatementType(fragment.text);
            statementResult.preview = buildPreview(fragment.text);

            if (!fragment.endsWithSemicolon) {
                ErrorRecord error = new ErrorRecord();
                error.statement = statementNumber;
                error.type = "SINTACTICO";
                error.line = fragment.endLine;
                error.column = fragment.endColumn + 1;
                error.lexeme = "EOF";
                error.message = "Falta ';' al final de la sentencia.";

                result.errors.add(error);

                statementResult.status = "ERROR_SINTACTICO";
                statementResult.message = "La sentencia no termina con ';'.";
                result.statements.add(statementResult);
                syntaxCount++;
                continue;
            }

            ErrorCollector lexicalCollector = new ErrorCollector();
            try {
                Lexer lexicalLexer = new Lexer(new StringReader(fragment.text), lexicalCollector);
                lexicalLexer.scanAllTokens();
            } catch (Exception ex) {
                lexicalCollector.addLexicalError(1, 1, "", "Error al ejecutar el an\u00E1lisis l\u00E9xico: " + ex.getMessage());
            }

            if (lexicalCollector.hasLexicalErrors()) {
                for (LocalError local : lexicalCollector.getLexicalErrors()) {
                    result.errors.add(toGlobalError(local, fragment, statementNumber, "LEXICO"));
                }

                statementResult.status = "ERROR_LEXICO";
                statementResult.message = "Se encontraron " + lexicalCollector.getLexicalErrors().size()
                        + " error(es) l\u00E9xico(s).";
                result.statements.add(statementResult);
                lexicalCount++;
                continue;
            }

            ErrorCollector syntaxCollector = new ErrorCollector();
            try {
                Lexer parserLexer = new Lexer(new StringReader(fragment.text), syntaxCollector);
                parser sqlParser = new parser(parserLexer, syntaxCollector);
                sqlParser.parse();
            } catch (Exception ex) {
                // El parser ya registra el error sintáctico en el collector.
            }

            if (syntaxCollector.hasSyntaxErrors()) {
                for (LocalError local : syntaxCollector.getSyntaxErrors()) {
                    result.errors.add(toGlobalError(local, fragment, statementNumber, "SINTACTICO"));
                }

                statementResult.status = "ERROR_SINTACTICO";
                statementResult.message = "Se encontraron " + syntaxCollector.getSyntaxErrors().size()
                        + " error(es) sint\u00E1ctico(s).";
                result.statements.add(statementResult);
                syntaxCount++;
            } else {
                statementResult.status = "VALIDA";
                statementResult.message = "Sentencia v\u00E1lida.";
                result.statements.add(statementResult);
                validCount++;
            }
        }

        result.success = lexicalCount == 0 && syntaxCount == 0;
        result.summary = "Se analizaron " + fragments.size() + " sentencia(s): "
                + validCount + " v\u00E1lida(s), "
                + lexicalCount + " con error l\u00E9xico y "
                + syntaxCount + " con error sint\u00E1ctico.";

        result.execution = executeTxtEngineIfPossible(normalized, selectedDb, result.success);

        return result;
    }

    private static ExecutionResult executeTxtEngineIfPossible(String normalizedInput, String selectedDb, boolean canExecute) {
        ExecutionResult execution = new ExecutionResult();
        execution.databaseName = selectedDb == null ? "" : selectedDb;

        if (!canExecute) {
            execution.enabled = false;
            execution.success = false;
            execution.message = "La ejecuci\u00F3n sobre TXT solo se habilita cuando no hay errores l\u00E9xicos ni sint\u00E1cticos.";
            return execution;
        }

        if (selectedDb == null || selectedDb.trim().isEmpty()) {
            execution.enabled = false;
            execution.success = false;
            execution.message = "No se seleccion\u00F3 ninguna carpeta/base de datos TXT.";
            return execution;
        }

        try {
            String dbPath = Paths.get("BasesDeDatos", selectedDb).toString();

            Class<?> engineClass = Class.forName("TxtDatabaseEngine");
            Object engine = engineClass.getConstructor(String.class).newInstance(dbPath);

            Object rawResult = engineClass.getMethod("execute", String.class).invoke(engine, normalizedInput);

            if (rawResult instanceof ExecutionResult) {
                ExecutionResult engineResult = (ExecutionResult) rawResult;
                if (engineResult.databaseName == null || engineResult.databaseName.trim().isEmpty()) {
                    engineResult.databaseName = selectedDb;
                }
                return engineResult;
            }

            execution.enabled = true;
            execution.success = false;
            execution.message = "El motor TXT devolvi\u00F3 un resultado no compatible.";
            return execution;

        } catch (ClassNotFoundException ex) {
            execution.enabled = false;
            execution.success = false;
            execution.message = "El motor TXT a\u00FAn no ha sido agregado al proyecto.";
            return execution;
        } catch (Exception ex) {
            execution.enabled = true;
            execution.success = false;
            execution.message = "Error al ejecutar el motor TXT: " + ex.getMessage();
            return execution;
        }
    }

    private static ErrorRecord toGlobalError(LocalError local, StatementFragment fragment, int statementNumber,
            String type) {
        ErrorRecord global = new ErrorRecord();
        global.statement = statementNumber;
        global.type = type;

        int localLine = Math.max(local.line, 1);
        int localColumn = Math.max(local.column, 1);

        if (localLine == 1) {
            global.line = fragment.startLine;
            global.column = fragment.startColumn + localColumn - 1;
        } else {
            global.line = fragment.startLine + localLine - 1;
            global.column = localColumn;
        }

        global.lexeme = local.lexeme == null ? "" : local.lexeme;
        global.message = local.message == null ? "" : local.message;
        return global;
    }

    private static String detectStatementType(String text) {
        String clean = text.trim().toLowerCase();

        if (clean.startsWith("create table"))
            return "CREATE TABLE";
        if (clean.startsWith("select"))
            return "SELECT";
        if (clean.startsWith("update"))
            return "UPDATE";
        if (clean.startsWith("insert"))
            return "INSERT";
        return "DESCONOCIDA";
    }

    private static String buildPreview(String text) {
        String preview = text.replaceAll("\\s+", " ").trim();
        if (preview.length() > 110) {
            return preview.substring(0, 107) + "...";
        }
        return preview;
    }

    private static List<StatementFragment> splitStatements(String input) {
        List<StatementFragment> fragments = new ArrayList<>();

        StringBuilder current = new StringBuilder();
        boolean inString = false;
        boolean started = false;

        int line = 1;
        int column = 1;

        int startLine = 1;
        int startColumn = 1;

        int lastLine = 1;
        int lastColumn = 1;

        for (int i = 0; i < input.length(); i++) {
            char ch = input.charAt(i);

            if (!started && !Character.isWhitespace(ch)) {
                started = true;
                startLine = line;
                startColumn = column;
            }

            if (started) {
                current.append(ch);
                lastLine = line;
                lastColumn = column;
            }

            if (ch == '\'') {
                inString = !inString;
            }

            if (ch == ';' && !inString && started) {
                String sentence = current.toString().trim();
                if (!sentence.isEmpty()) {
                    fragments.add(new StatementFragment(sentence, startLine, startColumn, line, column, true));
                }
                current.setLength(0);
                started = false;
            }

            if (ch == '\n') {
                line++;
                column = 1;
            } else {
                column++;
            }
        }

        String pending = current.toString().trim();
        if (!pending.isEmpty()) {
            fragments.add(new StatementFragment(pending, startLine, startColumn, lastLine, lastColumn, false));
        }

        return fragments;
    }

    static String escapeJson(String value) {
        if (value == null)
            return "";

        StringBuilder sb = new StringBuilder();

        for (int i = 0; i < value.length(); i++) {
            char c = value.charAt(i);

            switch (c) {
                case '\\':
                    sb.append("\\\\");
                    break;
                case '\"':
                    sb.append("\\\"");
                    break;
                case '\b':
                    sb.append("\\b");
                    break;
                case '\f':
                    sb.append("\\f");
                    break;
                case '\n':
                    sb.append("\\n");
                    break;
                case '\r':
                    sb.append("\\r");
                    break;
                case '\t':
                    sb.append("\\t");
                    break;
                default:
                    if (c < 0x20 || c > 0x7E) {
                        sb.append(String.format("\\u%04X", (int) c));
                    } else {
                        sb.append(c);
                    }
                    break;
            }
        }

        return sb.toString();
    }

    static String executionToJson(ExecutionResult execution) {
        if (execution == null) {
            return "null";
        }

        StringBuilder sb = new StringBuilder();
        sb.append("{");
        sb.append("\"enabled\":").append(execution.enabled).append(",");
        sb.append("\"success\":").append(execution.success).append(",");
        sb.append("\"message\":\"").append(escapeJson(execution.message)).append("\",");
        sb.append("\"executedQuery\":\"").append(escapeJson(execution.executedQuery)).append("\",");
        sb.append("\"databaseName\":\"").append(escapeJson(execution.databaseName)).append("\",");
        sb.append("\"action\":\"").append(escapeJson(execution.action)).append("\",");
        sb.append("\"tableName\":\"").append(escapeJson(execution.tableName)).append("\",");
        sb.append("\"affectedRows\":").append(execution.affectedRows).append(",");
        sb.append("\"selectResult\":").append(selectResultToJson(execution.selectResult));
        sb.append("}");
        return sb.toString();
    }

    static String selectResultToJson(SelectResult selectResult) {
        if (selectResult == null) {
            return "null";
        }

        StringBuilder sb = new StringBuilder();
        sb.append("{");
        sb.append("\"query\":\"").append(escapeJson(selectResult.query)).append("\",");
        sb.append("\"rowCount\":").append(selectResult.getRowCount()).append(",");
        sb.append("\"columns\":").append(stringListToJson(selectResult.columns)).append(",");
        sb.append("\"rows\":").append(rowsToJson(selectResult.rows));
        sb.append("}");
        return sb.toString();
    }

    static String stringListToJson(List<String> values) {
        if (values == null) {
            return "[]";
        }

        StringBuilder sb = new StringBuilder();
        sb.append("[");

        for (int i = 0; i < values.size(); i++) {
            if (i > 0) {
                sb.append(",");
            }
            sb.append("\"").append(escapeJson(values.get(i))).append("\"");
        }

        sb.append("]");
        return sb.toString();
    }

    static String rowsToJson(List<List<String>> rows) {
        if (rows == null) {
            return "[]";
        }

        StringBuilder sb = new StringBuilder();
        sb.append("[");

        for (int i = 0; i < rows.size(); i++) {
            if (i > 0) {
                sb.append(",");
            }
            sb.append(stringListToJson(rows.get(i)));
        }

        sb.append("]");
        return sb.toString();
    }
}

class StatementFragment {
    String text;
    int startLine;
    int startColumn;
    int endLine;
    int endColumn;
    boolean endsWithSemicolon;

    StatementFragment(String text, int startLine, int startColumn, int endLine, int endColumn,
            boolean endsWithSemicolon) {
        this.text = text;
        this.startLine = startLine;
        this.startColumn = startColumn;
        this.endLine = endLine;
        this.endColumn = endColumn;
        this.endsWithSemicolon = endsWithSemicolon;
    }
}

class LocalError {
    int line;
    int column;
    String lexeme;
    String message;

    LocalError(int line, int column, String lexeme, String message) {
        this.line = line;
        this.column = column;
        this.lexeme = lexeme;
        this.message = message;
    }
}

class ErrorCollector {
    private final List<LocalError> lexicalErrors = new ArrayList<>();
    private final List<LocalError> syntaxErrors = new ArrayList<>();

    public void addLexicalError(int line, int column, String lexeme, String message) {
        lexicalErrors.add(new LocalError(line, column, lexeme, message));
    }

    public void addSyntaxError(int line, int column, String lexeme, String message) {
        syntaxErrors.add(new LocalError(line, column, lexeme, message));
    }

    public boolean hasLexicalErrors() {
        return !lexicalErrors.isEmpty();
    }

    public boolean hasSyntaxErrors() {
        return !syntaxErrors.isEmpty();
    }

    public List<LocalError> getLexicalErrors() {
        return lexicalErrors;
    }

    public List<LocalError> getSyntaxErrors() {
        return syntaxErrors;
    }
}

class StatementResult {
    int index;
    String type;
    String status;
    String message;
    String preview;

    String toJson() {
        return "{"
                + "\"index\":" + index + ","
                + "\"type\":\"" + Main.escapeJson(type) + "\","
                + "\"status\":\"" + Main.escapeJson(status) + "\","
                + "\"message\":\"" + Main.escapeJson(message) + "\","
                + "\"preview\":\"" + Main.escapeJson(preview) + "\""
                + "}";
    }
}

class ErrorRecord {
    int statement;
    String type;
    int line;
    int column;
    String lexeme;
    String message;

    String toJson() {
        return "{"
                + "\"statement\":" + statement + ","
                + "\"type\":\"" + Main.escapeJson(type) + "\","
                + "\"line\":" + line + ","
                + "\"column\":" + column + ","
                + "\"lexeme\":\"" + Main.escapeJson(lexeme) + "\","
                + "\"message\":\"" + Main.escapeJson(message) + "\""
                + "}";
    }
}

class SelectResult {
    String query = "";
    List<String> columns = new ArrayList<>();
    List<List<String>> rows = new ArrayList<>();

    int getRowCount() {
        return rows == null ? 0 : rows.size();
    }
}

class ExecutionResult {
    boolean enabled = false;
    boolean success = false;
    String message = "";
    String executedQuery = "";
    String databaseName = "";
    String action = "";
    String tableName = "";
    int affectedRows = 0;
    SelectResult selectResult = null;
}

class AnalysisResult {
    boolean success;
    String summary = "";
    List<StatementResult> statements = new ArrayList<>();
    List<ErrorRecord> errors = new ArrayList<>();
    ExecutionResult execution = null;

    String toJson() {
        StringBuilder sb = new StringBuilder();
        sb.append("{");
        sb.append("\"success\":").append(success).append(",");
        sb.append("\"summary\":\"").append(Main.escapeJson(summary)).append("\",");

        sb.append("\"statements\":[");
        for (int i = 0; i < statements.size(); i++) {
            if (i > 0)
                sb.append(",");
            sb.append(statements.get(i).toJson());
        }
        sb.append("],");

        sb.append("\"errors\":[");
        for (int i = 0; i < errors.size(); i++) {
            if (i > 0)
                sb.append(",");
            sb.append(errors.get(i).toJson());
        }
        sb.append("],");

        sb.append("\"execution\":").append(Main.executionToJson(execution));

        sb.append("}");
        return sb.toString();
    }

    String toHumanReadable() {
        StringBuilder sb = new StringBuilder();
        sb.append(summary).append("\n\n");

        for (StatementResult st : statements) {
            sb.append("Sentencia ").append(st.index)
                    .append(" [").append(st.type).append("] - ")
                    .append(st.status).append(": ")
                    .append(st.message).append("\n");
        }

        if (!errors.isEmpty()) {
            sb.append("\nDetalle de errores:\n");
            for (ErrorRecord err : errors) {
                sb.append("- Sentencia ").append(err.statement)
                        .append(" | ").append(err.type)
                        .append(" | L\u00EDnea ").append(err.line)
                        .append(", Columna ").append(err.column)
                        .append(" | Lexema: ").append(err.lexeme)
                        .append(" | ").append(err.message)
                        .append("\n");
            }
        }

        if (execution != null) {
            sb.append("\nEjecuci\u00F3n TXT:\n");
            sb.append("- Habilitada: ").append(execution.enabled).append("\n");
            sb.append("- Exitosa: ").append(execution.success).append("\n");
            sb.append("- Base: ").append(execution.databaseName).append("\n");
            sb.append("- Acci\u00F3n: ").append(execution.action).append("\n");
            sb.append("- Tabla: ").append(execution.tableName).append("\n");
            sb.append("- Filas afectadas: ").append(execution.affectedRows).append("\n");
            sb.append("- Mensaje: ").append(execution.message).append("\n");

            if (execution.executedQuery != null && !execution.executedQuery.isEmpty()) {
                sb.append("- Sentencia ejecutada: ").append(execution.executedQuery).append("\n");
            }

            if (execution.selectResult != null) {
                sb.append("- Filas obtenidas: ").append(execution.selectResult.getRowCount()).append("\n");
            }
        }

        return sb.toString();
    }
}