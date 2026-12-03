<?php

// Stav testovacej DB pre golden master: baseline (raz), návrat do baseline, dočasný seed prázdnych tabuliek.
// Použitie: php db.php capture|reset|seed|seed-capture|verify
// MySQL/MariaDB; pri PostgreSQL UPRAV: FOREIGN_KEY_CHECKS, AUTO_INCREMENT a information_schema dotazy.

require __DIR__.'/bootstrap.php';

const GM_BASELINE = GOLDEN_DIR.'/baseline-db.json';
const GM_SEED_FILE = GOLDEN_DIR.'/seed-data.json';
// UPRAV: vývojová DB na tom istom serveri (zdroj seedu) a počet riadkov na tabuľku.
const GM_DEV_DB = 'app';
const GM_SEED_LIMIT = 5;
// UPRAV: tabuľky, do ktorých harness pridáva riadky (formuláre, fronty, logy) — návrat podľa max(id).
const GM_MUTABLE = [];
// UPRAV: malé tabuľky, ktoré harness mení na mieste (UPDATE) — návrat celých riadkov podľa id.
const GM_RESTORE = [];
// UPRAV: prázdne tabuľky, ktoré sa na čas HTTP snímky naplnia zo seed-data.json.
const GM_SEED = [];
// UPRAV: mazanie testovacích riadkov podľa značky GM- (pred návratom podľa max(id)).
const GM_MARKER_DELETES = [
    // "DELETE FROM article WHERE title LIKE 'GM %'",
    // "DELETE FROM user WHERE email LIKE 'gm%@example.test'",
];

/** @return list<string> */
function gm_tables(): array
{
    return gm_db()->fetchFirstColumn("SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' ORDER BY table_name");
}

/** Identifikátor pre MySQL (názvy tabuliek a stĺpcov z konštánt a information_schema, nie zo vstupu). */
function gm_quote(string $identifier): string
{
    return '`'.str_replace('`', '``', $identifier).'`';
}

/** @return array<string, string> */
function gm_checksums(): array
{
    $db = gm_db();
    $out = [];
    // CHECKSUM TABLE nie je pri JSON stĺpcoch stabilný medzi spojeniami — hash obsahu v PHP.
    foreach (gm_tables() as $t) {
        $rows = $db->fetchAllNumeric('SELECT * FROM '.gm_quote($t).' ORDER BY 1');
        $out[$t] = hash('sha256', (string) json_encode($rows, JSON_UNESCAPED_UNICODE));
    }

    return $out;
}

function gm_capture(): void
{
    $db = gm_db();
    foreach (GM_SEED as $t) {
        if ((int) $db->fetchOne('SELECT COUNT(*) FROM '.gm_quote($t)) > 0) {
            throw new RuntimeException("Tabuľka $t nie je prázdna — baseline sa dá zachytiť len z čistého stavu.");
        }
    }
    $max = [];
    foreach (array_merge(GM_MUTABLE, GM_SEED) as $t) {
        $max[$t] = (int) $db->fetchOne('SELECT COALESCE(MAX(id), 0) FROM '.gm_quote($t));
    }
    $restore = [];
    foreach (GM_RESTORE as $t) {
        $restore[$t] = $db->fetchAllAssociative('SELECT * FROM '.gm_quote($t).' ORDER BY id');
    }
    $data = ['max_id' => $max, 'restore' => $restore, 'checksums' => gm_checksums()];
    file_put_contents(GM_BASELINE, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
    echo 'baseline zachytená: '.count($data['checksums'])." tabuliek\n";
}

/** @return array{max_id: array<string, int>, restore: array<string, list<array<string, mixed>>>, checksums: array<string, string>} */
function gm_baseline(): array
{
    if (!is_file(GM_BASELINE)) {
        gm_capture();
    }

    return json_decode((string) file_get_contents(GM_BASELINE), true, flags: JSON_THROW_ON_ERROR);
}

function gm_reset(): void
{
    $b = gm_baseline();
    $db = gm_db();
    $db->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
    foreach (GM_MARKER_DELETES as $sql) {
        $db->executeStatement($sql);
    }
    foreach ($b['max_id'] as $t => $max) {
        $db->executeStatement('DELETE FROM '.gm_quote($t).' WHERE id > ?', [$max]);
        // MySQL nastaví AUTO_INCREMENT na max(id) + 1, takže nové riadky dostanú rovnaké id ako v before.
        $db->executeStatement('ALTER TABLE '.gm_quote($t).' AUTO_INCREMENT = 1');
    }
    foreach ($b['restore'] as $t => $rows) {
        foreach ($rows as $row) {
            $id = $row['id'];
            unset($row['id']);
            $db->update(gm_quote($t), array_combine(array_map('gm_quote', array_keys($row)), $row), ['id' => $id]);
        }
    }
    $db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
}

function gm_verify(): bool
{
    $b = gm_baseline();
    $now = gm_checksums();
    $diff = [];
    foreach ($b['checksums'] as $t => $c) {
        if (($now[$t] ?? null) !== $c) {
            $diff[] = $t;
        }
    }
    if ([] === $diff) {
        echo 'DB verify: zhodná s baseline ('.count($now)." tabuliek)\n";

        return true;
    }
    echo 'DB verify: ROZDIEL v '.implode(', ', $diff)."\n";

    return false;
}

/**
 * Riadky seedu sa raz zachytia z vývojovej DB do súboru a každý beh ich vkladá odtiaľ. Priama kópia
 * by medzi before a after menila id aj obsah (importy bežia ďalej).
 */
function gm_seed_capture(): void
{
    $db = gm_db();
    $data = [];
    foreach (GM_SEED as $t) {
        $cols = $db->fetchFirstColumn(
            'SELECT a.column_name FROM information_schema.columns a JOIN information_schema.columns b
               ON b.table_schema = ? AND b.table_name = a.table_name AND b.column_name = a.column_name
             WHERE a.table_schema = DATABASE() AND a.table_name = ? ORDER BY a.ordinal_position',
            [GM_DEV_DB, $t]
        );
        $list = implode(', ', array_map('gm_quote', $cols));
        $data[$t] = $db->fetchAllAssociative('SELECT '.$list.' FROM '.gm_quote(GM_DEV_DB).'.'.gm_quote($t).' ORDER BY id LIMIT '.GM_SEED_LIMIT);
    }
    file_put_contents(GM_SEED_FILE, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
    echo 'seed zachytený: '.implode(', ', array_map(fn ($t) => $t.' '.count($data[$t]), GM_SEED))."\n";
}

function gm_seed(): void
{
    if (!is_file(GM_SEED_FILE)) {
        gm_seed_capture();
    }
    $data = json_decode((string) file_get_contents(GM_SEED_FILE), true, flags: JSON_THROW_ON_ERROR);
    $db = gm_db();
    $db->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
    foreach (GM_SEED as $t) {
        foreach ($data[$t] as $row) {
            $db->insert(gm_quote($t), array_combine(array_map('gm_quote', array_keys($row)), $row));
        }
        echo "seed $t: ".count($data[$t])."\n";
    }
    $db->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    match ($argv[1] ?? '') {
        'capture' => gm_capture(),
        'reset' => gm_reset(),
        'seed' => gm_seed(),
        'seed-capture' => gm_seed_capture(),
        'verify' => exit(gm_verify() ? 0 : 1),
        default => fwrite(STDERR, "capture|reset|seed|seed-capture|verify\n"),
    };
}
