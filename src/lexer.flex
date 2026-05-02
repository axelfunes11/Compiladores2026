import java_cup.runtime.Symbol;

%%

%public
%class Lexer
%unicode
%cup
%line
%column
%ignorecase
%state STRING

%{
    private ErrorCollector collector;
    private StringBuilder stringBuffer = new StringBuilder();
    private int stringStartLine = 1;
    private int stringStartColumn = 1;

    public Lexer(java.io.Reader in, ErrorCollector collector) {
        this(in);
        this.collector = collector;
    }

    private Symbol symbol(int type) {
        return new Symbol(type, yyline + 1, yycolumn + 1);
    }

    private Symbol symbol(int type, Object value) {
        return new Symbol(type, yyline + 1, yycolumn + 1, value);
    }

    private void addLexicalError(String lexeme, String message) {
        if (collector != null) {
            collector.addLexicalError(yyline + 1, yycolumn + 1, lexeme, message);
        }
    }

    public void scanAllTokens() throws java.io.IOException {
        Symbol token;
        do {
            token = next_token();
        } while (token.sym != sym.EOF);
    }
%}

LineTerminator = \r\n|\r|\n
WhiteSpace     = [ \t\f]+
Digit          = [0-9]
Letter         = [A-Za-z_]
Identifier     = {Letter}({Letter}|{Digit})*
Number         = {Digit}+(\.{Digit}+)?
LineComment    = "--"[^\r\n]*

%%

<YYINITIAL> {

    {WhiteSpace}               { }
    {LineTerminator}           { }
    {LineComment}              { }

    "create"                   { return symbol(sym.CREATE); }
    "table"                    { return symbol(sym.TABLE); }
    "select"                   { return symbol(sym.SELECT); }
    "from"                     { return symbol(sym.FROM); }
    "where"                    { return symbol(sym.WHERE); }
    "update"                   { return symbol(sym.UPDATE); }
    "set"                      { return symbol(sym.SET); }
    "insert"                   { return symbol(sym.INSERT); }
    "into"                     { return symbol(sym.INTO); }
    "values"                   { return symbol(sym.VALUES); }
    "join"                     { return symbol(sym.JOIN); }
    "on"                       { return symbol(sym.ON); }
    "as"                       { return symbol(sym.AS); }

    "int"                      { return symbol(sym.INT_TYPE); }
    "varchar"                  { return symbol(sym.VARCHAR_TYPE); }
    "datetime"                 { return symbol(sym.DATETIME_TYPE); }
    "decimal"                  { return symbol(sym.DECIMAL_TYPE); }

    "conteo"                   { return symbol(sym.CONTEO); }

    "("                        { return symbol(sym.LPAREN); }
    ")"                        { return symbol(sym.RPAREN); }
    ","                        { return symbol(sym.COMMA); }
    ";"                        { return symbol(sym.SEMICOLON); }
    "."                        { return symbol(sym.DOT); }
    "*"                        { return symbol(sym.STAR); }
    "="                        { return symbol(sym.EQUALS); }

    {Number}                   { return symbol(sym.NUMBER, yytext()); }
    {Identifier}               { return symbol(sym.ID, yytext()); }

    "'"                        {
                                   stringBuffer.setLength(0);
                                   stringStartLine = yyline + 1;
                                   stringStartColumn = yycolumn + 1;
                                   yybegin(STRING);
                               }

    .                          {
                                   addLexicalError(yytext(), "S\u00EDmbolo no reconocido: " + yytext());
                                   return symbol(sym.INVALID, yytext());
                               }
}

<STRING> {
    "''"                       { stringBuffer.append("'"); }
    [^'\r\n]+                  { stringBuffer.append(yytext()); }

    "'"                        {
                                   yybegin(YYINITIAL);
                                   return new Symbol(sym.STRING, stringStartLine, stringStartColumn, stringBuffer.toString());
                               }

    {LineTerminator}           {
                                   if (collector != null) {
                                       collector.addLexicalError(
                                           stringStartLine,
                                           stringStartColumn,
                                           stringBuffer.toString(),
                                           "Cadena no terminada. Falta la comilla de cierre."
                                       );
                                   }
                                   yybegin(YYINITIAL);
                               }

    <<EOF>>                    {
                                   if (collector != null) {
                                       collector.addLexicalError(
                                           stringStartLine,
                                           stringStartColumn,
                                           stringBuffer.toString(),
                                           "Cadena no terminada. Se lleg\u00F3 al fin del archivo sin cerrar la comilla."
                                       );
                                   }
                                   return new Symbol(sym.EOF, yyline + 1, yycolumn + 1);
                               }
}

<<EOF>>                        { return symbol(sym.EOF); }