<?php

declare(strict_types=1);

namespace Onlime\LaravelSqlReporter\Support;

use Illuminate\Support\Str;
use Onlime\LaravelSqlReporter\Config;
use Onlime\LaravelSqlReporter\Writer;

/**
 * Redacts the secrets among the values (bindings) of a logged query: the values of the columns in the redact_columns
 * option, the values the Writer::redactBindingUsing() callback asks for, and password hashes anywhere in a value, of
 * which only the algorithm identifier is kept (e.g. $2y$[redacted]).
 */
class Redactor
{
    /**
     * Replacement for redacted values.
     */
    public const string REDACTED = '[redacted]';

    /**
     * A password hash in the modular crypt format, $<identifier>$…, of a known algorithm: $2y$ (bcrypt, also $2$, $2a$,
     * $2b$, $2x$), $argon2id$ (also $argon2i$, $argon2d$), $y$ and $gy$ (yescrypt), $7$ and $scrypt$, $pbkdf2$ (also with
     * the digest, e.g. $pbkdf2-sha256$), or legacy ones like $1$ and $apr1$ (MD5-crypt), $5$ and $6$ (SHA-256/512-crypt),
     * $P$ and $H$ (phpass), $sha1$ or $md5$. It is followed by at least 16 characters of a hash, also a JSON-escaped
     * slash (\/), unlike short or spaced values like $5$ or $x$ + $y$. Its identifier is the first group, the only part
     * kept, e.g. $2y$[redacted]. Only known ones are kept, as any other part of a value like $Summer-2024$… could be
     * part of a password.
     */
    private const string HASH = '(\$(?:2[abxy]?|argon2(?:id?|d)|g?y|scrypt|pbkdf2(?:-sha\d{1,3})?|[1567PH]|apr1|sha1|md5)\$)[\w.\/\\\\+=,$-]{16,}';

    public function __construct(
        private readonly Config $config
    ) {}

    /**
     * Get the redacted values of a query, by the keys of its bindings. Null values are never redacted.
     *
     * @param  array<mixed>  $bindings
     * @return array<array-key, string>
     */
    public function redact(string $query, array $bindings, string $tablePrefix = ''): array
    {
        $patterns = array_map(Str::lower(...), $this->config->redactColumns());
        $columns = null;
        $redacted = [];
        $position = 0;

        foreach ($bindings as $key => $value) {
            $index = $position++;

            if ($value === null) {
                continue;
            }

            [$table, $column] = ($columns ??= QueryColumns::resolve($query, $tablePrefix))[$index] ?? [null, null];

            if (($column !== null && $this->matches($patterns, $table, $column))
                || Writer::shouldRedactBinding($value, $column, $table, $query)) {
                $redacted[$key] = $this->redactValue($value);
            } elseif (is_string($value) && ($withoutHashes = $this->redactHashes($value)) !== $value) {
                $redacted[$key] = $withoutHashes;
            }
        }

        return $redacted;
    }

    /**
     * Get the replacement for a whole value. If it's a password hash, it keeps its algorithm identifier, e.g.
     * $2y$[redacted].
     */
    private function redactValue(mixed $value): string
    {
        return (is_string($value) ? Str::match('/^'.self::HASH.'/', $value) : '').self::REDACTED;
    }

    /**
     * Redact the password hashes anywhere in a value, e.g. in JSON, except for their algorithm identifier. On a PCRE
     * failure (null), never fall back to the original value.
     */
    private function redactHashes(string $value): string
    {
        return preg_replace('/'.self::HASH.'/', '${1}'.self::REDACTED, $value) ?? self::REDACTED;
    }

    /**
     * Whether a column matches any of the patterns, which are column names or table.column, lowercase.
     *
     * @param  array<int, string>  $patterns
     */
    private function matches(array $patterns, ?string $table, string $column): bool
    {
        $table = $table !== null ? Str::lower($table) : null;
        $column = Str::lower($column);

        foreach ($patterns as $pattern) {
            if (! str_contains($pattern, '.')) {
                if (Str::is($pattern, $column)) {
                    return true;
                }
            } elseif ($table !== null) {
                [$tablePattern, $columnPattern] = explode('.', $pattern, 2);
                if (Str::is($tablePattern, $table) && Str::is($columnPattern, $column)) {
                    return true;
                }
            }
        }

        return false;
    }
}
