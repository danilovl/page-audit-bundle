<?php declare(strict_types=1);

namespace Danilovl\PageAuditBundle\Helper;

class PageAuditSqlHelper
{
    private const array PATTERNS = [
        '~\'(?:[^\'\\\\]|\\\\.)*\'~s' => '?',
        '~"(?:[^"\\\\]|\\\\.)*"~s' => '?',
        '~\b\d+(?:\.\d+)?\b~' => '?',
        '~\(\s*\?(?:\s*,\s*\?)+\s*\)~' => '(?)',
        '~\s+~' => ' '
    ];

    private const string KEYWORDS = 'SELECT|DISTINCT|FROM|WHERE|AND|OR|NOT|IN|IS|NULL|AS|ON|JOIN|INNER|LEFT|RIGHT|OUTER|CROSS|GROUP|BY|ORDER|HAVING|LIMIT|OFFSET|UNION|ALL|INSERT|INTO|VALUES|UPDATE|SET|DELETE|CASE|WHEN|THEN|ELSE|END|ASC|DESC|LIKE|BETWEEN|EXISTS|WITH|FOR|LOCK|SHARE|DUPLICATE|KEY|TRUE|FALSE|COUNT|SUM|AVG|MIN|MAX|COALESCE|IFNULL|CAST|DATE|INTERVAL';

    private const string CLAUSE_PATTERN = '~\s+(FROM|WHERE|LEFT JOIN|RIGHT JOIN|INNER JOIN|CROSS JOIN|JOIN|GROUP BY|ORDER BY|HAVING|LIMIT|UNION|SET|VALUES)\b~i';

    private const string TOKEN_PATTERN = '~(\'(?:[^\'\\\\]|\\\\.)*\')|(`[^`]*`)|(\b\d+(?:\.\d+)?\b)|(\?)|\b(%s)\b|\b([A-Za-z_][A-Za-z0-9_]*)(?=\()|([^\'`?\w]+|.)~is';

    private const array TOKEN_CLASSES = [
        1 => 'pa-sql-string',
        2 => 'pa-sql-name',
        3 => 'pa-sql-number',
        4 => 'pa-sql-param',
        5 => 'pa-sql-keyword',
        6 => 'pa-sql-function'
    ];

    private const string NAME = '((?:[`"\[]?[A-Za-z0-9_$]+[`"\]]?\.)?[`"\[]?[A-Za-z0-9_$]+)';

    private const string WRITE_PATTERN = '~^\s*(?:WITH\b.*?\)\s*)?(INSERT(?:\s+IGNORE)?\s+INTO|REPLACE\s+INTO|UPDATE(?:\s+IGNORE)?|DELETE\s+FROM)\s+' . self::NAME . '~is';

    private const string TABLE_PATTERN = '~\bFROM\s+' . self::NAME . '~i';

    private const string LEADING_COMMENT_PATTERN = '~^(?:\s*(?:/\*.*?\*/|--[^\n]*(?:\n|$)|\#[^\n]*(?:\n|$)))+~s';

    private const string NAME_SEPARATOR = '.';

    private const string QUOTE_CHARS = '`"[]';

    private const string SPACE_PATTERN = '~\s+~';

    public static function writeStatement(string $sql, string $ignoreTablePattern = ''): ?string
    {
        $statement = self::withoutLeadingComments($sql);
        $isWrite = preg_match(self::WRITE_PATTERN, $statement, $matches) === 1;
        if (!$isWrite) {
            return null;
        }

        $table = self::tableName($matches[2]);
        $isIgnored = $ignoreTablePattern !== '' && preg_match($ignoreTablePattern, $table) === 1;
        if ($isIgnored) {
            return null;
        }

        $verb = preg_replace(self::SPACE_PATTERN, ' ', $matches[1]) ?? $matches[1];
        $verb = mb_strtoupper($verb);

        return $verb . ' ' . $table;
    }

    public static function table(string $sql): ?string
    {
        $statement = self::withoutLeadingComments($sql);
        $isWrite = preg_match(self::WRITE_PATTERN, $statement, $writeMatches) === 1;
        if ($isWrite) {
            return self::tableName($writeMatches[2]);
        }

        $isMatched = preg_match(self::TABLE_PATTERN, $statement, $matches) === 1;

        return $isMatched ? self::tableName($matches[1]) : null;
    }

    private static function withoutLeadingComments(string $sql): string
    {
        return preg_replace(self::LEADING_COMMENT_PATTERN, '', $sql) ?? $sql;
    }

    private static function tableName(string $name): string
    {
        $parts = explode(self::NAME_SEPARATOR, $name);
        $table = end($parts);

        return mb_trim($table, self::QUOTE_CHARS);
    }

    public static function normalize(string $sql): string
    {
        $normalized = $sql;
        foreach (self::PATTERNS as $pattern => $replacement) {
            $normalized = preg_replace($pattern, $replacement, $normalized) ?? $normalized;
        }

        return mb_trim($normalized);
    }

    public static function highlight(string $sql): string
    {
        $formatted = preg_replace(self::CLAUSE_PATTERN, "\n$1", $sql) ?? $sql;
        $pattern = sprintf(self::TOKEN_PATTERN, self::KEYWORDS);
        $html = preg_replace_callback($pattern, self::token(...), $formatted, -1, $count, PREG_UNMATCHED_AS_NULL);

        return $html ?? htmlspecialchars($sql, ENT_QUOTES);
    }

    /**
     * @param array<int|string, string|null> $match
     */
    private static function token(array $match): string
    {
        $text = htmlspecialchars($match[0] ?? '', ENT_QUOTES);
        foreach (self::TOKEN_CLASSES as $group => $class) {
            $groupMatch = $match[$group] ?? null;
            if ($groupMatch !== null) {
                return '<span class="' . $class . '">' . $text . '</span>';
            }
        }

        return $text;
    }
}
