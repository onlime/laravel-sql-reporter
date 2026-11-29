<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Onlime\LaravelSqlReporter\Config;
use Onlime\LaravelSqlReporter\Support\Redactor;
use Onlime\LaravelSqlReporter\Writer;

/**
 * @param  array<int, string>|null  $columns  the redact_columns option, null for the defaults
 */
function redactor(?array $columns = null): Redactor
{
    $queries = $columns === null ? [] : ['redact_columns' => $columns];

    return new Redactor(new Config(new Repository(['sql-reporter' => ['queries' => $queries]])));
}

it('redacts password hashes except for their algorithm identifier, in any column', function (string $hash, string $redacted) {
    // with the default columns, so password is a redacted column
    expect(redactor()->redact('update "users" set "note" = ?, "password" = ? where "id" = ?', [$hash, $hash, 1]))
        ->toBe([0 => $redacted, 1 => $redacted]);
})->with([
    'bcrypt' => [password_hash('secret', PASSWORD_BCRYPT, ['cost' => 4]), '$2y$[redacted]'],
    'bcrypt $2a$' => ['$2a$10$'.str_repeat('a', 53), '$2a$[redacted]'],
    'bcrypt $2b$' => ['$2b$12$'.str_repeat('Z', 53), '$2b$[redacted]'],
    'bcrypt $2x$' => ['$2x$10$'.str_repeat('a', 53), '$2x$[redacted]'],
    'bcrypt $2$' => ['$2$10$'.str_repeat('a', 53), '$2$[redacted]'],
    'Argon2i' => ['$argon2i$v=19$m=65536,t=4,p=1$c29tZXNhbHQ$RdescudvJCsgt3ub+b+dWRWJTmaaJObG', '$argon2i$[redacted]'],
    'Argon2id' => ['$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHQ$RdescudvJCsgt3ub+b+dWRWJTmaaJObG', '$argon2id$[redacted]'],
    'Argon2d' => ['$argon2d$v=19$m=65536,t=4,p=1$c29tZXNhbHQ$RdescudvJCsgt3ub+b+dWRWJTmaaJObG', '$argon2d$[redacted]'],
    'scrypt $7$' => ['$7$CU..../....2Q9obwLhin8qvQl6sisAO/$E1HizYWxBmnIH4sdPkd1UOML9t62Gf.wvNTnt5XFzs8', '$7$[redacted]'],
    'scrypt, e.g. passlib' => ['$scrypt$ln=16,r=8,p=1$aM15713r3Xsvxbi31lqr1Q$nFNh2CVHVjNldFVKDHDlm4CbdRSCdEBsjjJxD+iCs5E', '$scrypt$[redacted]'],
    'PBKDF2, e.g. passlib' => ['$pbkdf2-sha256$29000$N2YMIWQsBWBMae09x1jrPQ$1t8iyB2A.WF/Z5JZv.lfCIhXXN33N23OSgQYThBYRfk', '$pbkdf2-sha256$[redacted]'],
    'PBKDF2 with SHA-512' => ['$pbkdf2-sha512$25000$LyWE0HrP2RsjZCxlDGFMKQ$'.str_repeat('a', 86), '$pbkdf2-sha512$[redacted]'],
    'PBKDF2 with SHA-1' => ['$pbkdf2$131000$r5WythYixPgfA2AMoXSOcQ$'.str_repeat('a', 27), '$pbkdf2$[redacted]'],
    'MD5-crypt (legacy)' => ['$1$saltsalt$qjXMvbEw8oaL.CzflDugX/', '$1$[redacted]'],
    'MD5-crypt of Apache (legacy)' => ['$apr1$saltsalt$qjXMvbEw8oaL.CzflDugX/', '$apr1$[redacted]'],
    'SHA-256-crypt (legacy)' => ['$5$saltsalt$'.str_repeat('a', 43), '$5$[redacted]'],
    'SHA-512-crypt (legacy)' => ['$6$rounds=5000$saltsalt$'.str_repeat('a', 86), '$6$[redacted]'],
    'phpass, e.g. WordPress (legacy)' => ['$P$B'.str_repeat('a', 30), '$P$[redacted]'],
    'phpass, e.g. phpBB (legacy)' => ['$H$9'.str_repeat('a', 30), '$H$[redacted]'],
    'SHA1-crypt (legacy)' => ['$sha1$40000$jtNX3nZ2$hBNaIXkt4wBI2o5rsi8KejSjNqIq', '$sha1$[redacted]'],
    'SunMD5 (legacy)' => ['$md5$rounds=904$Vc3VgyFx44iS8.Yu$Scf90iLWN6O6mT9TA06NK/', '$md5$[redacted]'],
    'yescrypt' => ['$y$j9T$F5Jx5fExrKuPp53xLKQ..1$X3DX6M94c7o.9agCG9G317fhZg9SqC.5i5rd.RhAtQ7', '$y$[redacted]'],
    'yescrypt with GOST' => ['$gy$j9T$F5Jx5fExrKuPp53xLKQ..1$X3DX6M94c7o.9agCG9G317fhZg9SqC.5i5rd.RhAtQ7', '$gy$[redacted]'],
]);

it('redacts password hashes anywhere in a value', function (string $value, string $redacted) {
    expect(redactor()->redact('insert into "audits" ("event", "new_values") values (?, ?)', ['updated', $value]))
        ->toBe([1 => $redacted]);
})->with([
    'json of an audit, with an escaped slash' => [
        '{"name":"Alice","password":"$2y$12$R9h\/cIPz0gi.URNNX3kh2OPST9\/PgBkqquzi.Ss7KIUgO2t0jWMUW","active":true}',
        '{"name":"Alice","password":"$2y$[redacted]","active":true}',
    ],
    'several hashes in json' => [
        '{"hash":"$argon2id$v=19$m=65536,t=4,p=1$c2FsdHNhbHQ$aGFzaGhhc2g","crypt":"$6$rounds=5000$saltsalt$c2FsdHNhbHRzYWx0","price":"$5$ only"}',
        '{"hash":"$argon2id$[redacted]","crypt":"$6$[redacted]","price":"$5$ only"}',
    ],
    'text' => [
        'hash: $2y$12$R9h/cIPz0gi.URNNX3kh2OPST9/PgBkqquzi.Ss7KIUgO2t0jWMUW (bcrypt)',
        'hash: $2y$[redacted] (bcrypt)',
    ],
    'text with other $…$ parts' => [
        'at Outer$Inner$1.run(Outer.java:42) with $1$saltsalt$abcdefghijklmnop (MD5-crypt)',
        'at Outer$Inner$1.run(Outer.java:42) with $1$[redacted] (MD5-crypt)',
    ],
    'several lines' => ["a\n\$2y\$12\$".str_repeat('a', 53)."\nb", "a\n\$2y\$[redacted]\nb"],
    'with a scheme, e.g. Dovecot' => ['{BLF-CRYPT}$2y$05$'.str_repeat('a', 53), '{BLF-CRYPT}$2y$[redacted]'],
    'with a prefix, e.g. WordPress 6.8+' => ['$wp$2y$10$'.str_repeat('a', 53), '$wp$2y$[redacted]'],
    'binary' => ["\xff\0\$2y\$12\$".str_repeat('a', 53)."\xfe", "\xff\0\$2y\$[redacted]\xfe"],
]);

it('redacts the whole value of a redacted column or callback, keeping only the known identifier of a hash at its start', function (string $value, string $redacted) {
    expect(redactor()->redact('update "users" set "password" = ?', [$value]))->toBe([0 => $redacted]);

    Writer::redactBindingUsing(fn () => true);
    expect(redactor([])->redact('update "users" set "nickname" = ?', [$value]))->toBe([0 => $redacted]);
})->with([
    'unknown identifier' => ['$Summer-2024$Abcdefghijklmnop1', '[redacted]'],
    'hash within text' => ['s3cret, hash: $2y$12$'.str_repeat('a', 53).' (bcrypt)', '[redacted]'],
    'hash in json' => ['{"secret":"s3cret","password":"$2y$12$'.str_repeat('a', 53).'"}', '[redacted]'],
    'hash followed by text' => ['$2y$12$'.str_repeat('a', 53).' s3cret', '$2y$[redacted]'],
    'too short for a hash' => ['$2y$s3cret', '[redacted]'],
]);

it('redacts a value entirely if searching it for password hashes fails', function () {
    $backtrackLimit = ini_set('pcre.backtrack_limit', '1');

    try {
        $redacted = redactor([])->redact('update "notes" set "body" = ?', ['$2y$12$'.str_repeat('a', 53)]);
    } finally {
        ini_set('pcre.backtrack_limit', (string) $backtrackLimit);
    }

    expect($redacted)->toBe([0 => '[redacted]']);
});

it('does not mistake other values for password hashes', function (string $value) {
    expect(redactor([])->redact('update "users" set "note" = ?', [$value]))->toBe([]);
})->with([
    'too short' => ['$2y$hello'],
    'a price' => ['$5$'],
    'with whitespace, e.g. LaTeX' => ['$x$ + $y$ = $z$, where $x$ is the number of items'],
    'unknown identifier' => ['$MyPass$0123456789abcdefgh'],
    'identifier starting like a known one' => ['$pbkdf2-MyPass$0123456789abcdefgh'],
    'unknown identifier in json' => ['{"name":"$MyName$0123456789abcdefgh"}'],
    'not starting with $, e.g. Django' => ['pbkdf2_sha256$260000$c2FsdHNhbHQ$'.str_repeat('a', 44)],
    'hex digest, e.g. MD5' => [md5('secret')],
]);

it('redacts the values of the default columns', function () {
    $sql = 'insert into "users" ("name", "password", "smtp_password", "password_changed_at", "remember_token", "api_token", "two_factor_secret", "token_count") values (?, ?, ?, ?, ?, ?, ?, ?)';

    expect(redactor()->redact($sql, ['Alice', 'plain', 'smtp', '2026-11-15 12:00:00', 'abc', 'def', 'ghi', 5]))
        ->toBe([1 => '[redacted]', 2 => '[redacted]', 4 => '[redacted]', 5 => '[redacted]', 6 => '[redacted]']);
});

it('redacts the values of table.column only in that table', function () {
    $redactor = redactor();

    expect($redactor->redact('update "sessions" set "payload" = ?, "user_id" = ? where "id" = ?', ['YToz', 1, 'abc']))
        ->toBe([0 => '[redacted]', 2 => '[redacted]'])
        ->and($redactor->redact('select * from "users" where "id" = ?', [1]))->toBe([]);
});

it('matches columns case-insensitively, with wildcards', function () {
    expect(redactor(['PASSWORD', 'secret_*', 'Users.Pin'])->redact(
        'update "Users" set "Password" = ?, "SECRET_ANSWER" = ?, "pin" = ?, "name" = ?',
        ['a', 'b', '1234', 'Alice']
    ))->toBe([0 => '[redacted]', 1 => '[redacted]', 2 => '[redacted]']);
});

it('never redacts null values', function () {
    expect(redactor()->redact('update "users" set "remember_token" = ?', [null]))->toBe([]);
});

it('redacts no columns without patterns', function () {
    expect(redactor([])->redact('update "users" set "password" = ?', ['plain']))->toBe([]);
});

it('redacts the values a callback asks for', function () {
    $calls = [];
    Writer::redactBindingUsing(function (mixed $value, ?string $column, ?string $table, string $query) use (&$calls) {
        $calls[] = [$value, $column, $table, $query];

        return $column === 'email';
    });

    $sql = 'select * from "users" where "email" = ? and lower("name") = ?';

    expect(redactor([])->redact($sql, ['alice@example.com', 'alice', null]))->toBe([0 => '[redacted]'])
        ->and($calls)->toBe([
            ['alice@example.com', 'email', 'users', $sql],
            ['alice', null, 'users', $sql],
        ]);
});
