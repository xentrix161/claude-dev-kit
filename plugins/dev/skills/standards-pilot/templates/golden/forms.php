<?php

// Formulárové toky cez KernelBrowser: po každom kroku status, presmerovanie, flash a riadky DB.
// Použitie: php forms.php <before|after>. Testovacie dáta nesú značku GM-; na konci návrat DB do baseline.

require __DIR__.'/db.php';

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

// UPRAV: riadky, ktoré toky menia — bez id a časov, len so značkou GM-.
const GM_ROWS = [
    // 'article' => "SELECT title, slug, published, created_by FROM article WHERE title LIKE 'GM %' ORDER BY id",
    // 'queue' => 'SELECT COUNT(*) AS c FROM messenger_messages',
];
// UPRAV: selektor flash správ a súhrnu chýb formulára.
const GM_FLASH = '.alert, .flash, [role=alert]';
// UPRAV: konzola projektu (Symfony bin/console; Nette napr. bin/console z contributte/console).
const GM_CONSOLE = 'php bin/console';

$mode = $argv[1] ?? 'before';
$bodies = GOLDEN_DIR.'/bodies-'.$mode.'-forms';
if (is_dir($bodies)) {
    array_map('unlink', glob($bodies.'/*.txt') ?: []);
}
$steps = [];
$n = 0;

/** @return array<string, mixed> */
function gm_rows(): array
{
    $out = [];
    foreach (GM_ROWS as $t => $sql) {
        $rows = gm_db()->fetchAllAssociative($sql);
        $out[$t] = json_decode(gm_normalize((string) json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'application/json'), true);
    }

    return $out;
}

/** Zapíše výsledok kroku: odpoveď, po presmerovaní cieľová stránka a flash, stav DB. */
function gm_step(string $name, KernelBrowser $c, array &$steps, string $bodies, int &$n): ?Crawler
{
    $key = sprintf('%02d %s', ++$n, $name);
    // UPRAV: stránky, kde poradie riadkov s rovnakým časom nie je stabilné (výpisy zmien, RSS).
    $unordered = (bool) preg_match('#/rss|/zmeny#', $name);
    $rec = gm_record($c, $unordered);
    gm_dump_body($bodies, $key, $c, $unordered);
    $crawler = null;
    if ($c->getResponse()->isRedirection()) {
        $crawler = $c->followRedirect();
        $rec['after_redirect'] = gm_record($c);
        gm_dump_body($bodies, $key.' (redirect)', $c);
        $rec['flash'] = array_values(array_filter(array_map('trim', $crawler->filter(GM_FLASH)->each(fn (Crawler $x) => (string) preg_replace('/\s+/', ' ', $x->text(''))))));
    }
    $rec['db'] = gm_rows();
    $steps[$key] = $rec;
    echo $key.' → '.$rec['status'].(isset($rec['loc']) ? ' '.$rec['loc'] : '')."\n";

    return $crawler;
}

/** Príkaz konzoly (fronta, odoslanie, prepočet) s normalizovaným výstupom a stavom DB. */
function gm_console(string $name, array &$steps, int &$n, string $cmd): void
{
    $key = sprintf('%02d %s', ++$n, $name);
    exec('cd '.escapeshellarg(GM_ROOT).' && '.GM_CONSOLE.' '.$cmd.' --env=test --no-interaction 2>&1', $lines, $code);
    $text = gm_normalize(implode("\n", $lines), '');
    $text = (string) preg_replace('/\d+(?:\.\d+)?\s*(?:ms|s|sec|MB|MiB)\b/u', '{N}', $text);
    $steps[$key] = ['exit' => $code, 'output' => explode("\n", $text), 'db' => gm_rows()];
    echo $key.' → exit '.$code."\n";
}

if (!gm_verify()) {
    fwrite(STDERR, "DB nie je v baseline — spusti db.php reset\n");
    exit(1);
}
if ([] === GM_ROWS) {
    fwrite(STDERR, "forms.php: GM_ROWS je prázdne — doplň dotazy a toky (UPRAV)\n");
}

$c = gm_client('admin');
$observe = function (string $url) use ($c, &$steps, $bodies, &$n): Crawler {
    $cr = $c->request('GET', $url);
    gm_step('GET '.$url, $c, $steps, $bodies, $n);

    return $cr;
};

// UPRAV: toky projektu. Vzor: vytvoriť → zoznam → upraviť → zmazať, po kroku pozorovať dotknuté stránky.
// $cr = $c->request('GET', '/admin/clanky/vytvorit');
// $c->submit($cr->selectButton('Uložiť')->form(['article[title]' => 'GM Článok', 'article[validFrom]' => '2030-01-01']));
// gm_step('článok vytvoriť', $c, $steps, $bodies, $n);
// $observe('/admin/clanky');
// $observe('/rss/clanky');
// gm_console('fronta po vytvorení', $steps, $n, 'messenger:consume async --limit=10 --time-limit=10');
// $id = (int) gm_db()->fetchOne("SELECT id FROM article WHERE title = 'GM Článok'");
// sleep(1); // štítok „upravené“ porovnáva časy na sekundy
// $cr = $c->request('GET', '/admin/clanky/upravit/'.$id);
// $c->submit($cr->selectButton('Uložiť zmeny')->form(['article[title]' => 'GM Článok upravený']));
// gm_step('článok upraviť', $c, $steps, $bodies, $n);
// Neplatný vstup: rovnaký formulár s prázdnym povinným poľom → očakávaný 422/200 s chybou, nie 500.

gm_write_json(GOLDEN_DIR.'/'.$mode.'-forms.json', $steps);

gm_reset();
exit(gm_verify() ? 0 : 1);
