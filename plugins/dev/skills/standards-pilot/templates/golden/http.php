<?php

// HTTP snímka cez KernelBrowser (env test, testovacia DB). Použitie: php http.php <before|after>
// Výstup: <mode>.json (kľúč "METÓDA URL [rola] variant") a normalizované telá v bodies-<mode>/.

require __DIR__.'/bootstrap.php';

use Symfony\Component\DomCrawler\Crawler;

// UPRAV: GET bez parametrov, ktoré admin neotvára (odhlásenie, 2FA, akcie meniace stav cez GET).
const GM_ADMIN_SKIP = ['/logout'];
// UPRAV: GET bez parametrov, ktoré sa nevolajú vôbec.
const GM_SKIP = [];
// UPRAV: URL s parametrami (detail, neexistujúce id 999999, filtre, RSS, ?invalid=1 …).
const GM_EXTRA_ANON = [];
const GM_EXTRA_ADMIN = [];
// UPRAV: POST požiadavky [rola, URL, parametre, variant] — DataTables, AJAX, export.
// Napr. ['anon', '/datatables/article', ['draw' => 1, 'start' => 0, 'length' => 10, 'columns' => [], 'order' => [], 'search' => ['value' => '']], 'base']
const GM_POSTS = [];
// UPRAV: API Platform — formáty a varianty query pre collection routy.
const GM_API_FORMATS = ['json', 'jsonld', 'xml', 'csv'];
const GM_API_QUERIES = ['?neznamy=1'];

$mode = $argv[1] ?? 'before';
$bodies = GOLDEN_DIR.'/bodies-'.$mode;
if (is_dir($bodies)) {
    array_map('unlink', glob($bodies.'/*.txt') ?: []);
}
$out = [];
$routes = gm_kernel()->getContainer()->get('router')->getRouteCollection();

$clients = [];
// Jeden klient na rolu; session admina drží mock storage klienta.
$client = function (string $role) use (&$clients) {
    return $clients[$role] ??= gm_client('anon' === $role ? null : $role);
};

$get = function (string $role, string $url, string $variant = '') use ($client, &$out, $bodies): ?Crawler {
    $key = trim('GET '.$url.' ['.$role.'] '.$variant);
    if (isset($out[$key])) {
        return null;
    }
    $c = $client($role);
    $crawler = $c->request('GET', $url);
    $out[$key] = gm_record($c);
    gm_dump_body($bodies, $key, $c);

    return $crawler;
};

$post = function (string $role, string $url, array $params, string $variant) use ($client, &$out, $bodies): void {
    $key = 'POST '.$url.' ['.$role.'] '.$variant;
    $c = $client($role);
    $c->request('POST', $url, $params, [], ['HTTP_ACCEPT' => 'application/json, text/javascript, */*; q=0.01', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
    $out[$key] = gm_record($c);
    gm_dump_body($bodies, $key, $c);
};

// (a) GET routy bez parametrov — anonym aj admin
$plain = [];
foreach ($routes as $name => $route) {
    $path = $route->getPath();
    $methods = $route->getMethods();
    if (str_contains($path, '{') || str_starts_with($path, '/_') || ([] !== $methods && !in_array('GET', $methods, true)) || in_array($path, GM_SKIP, true)) {
        continue;
    }
    $plain[$name] = $path;
}
ksort($plain);
foreach ($plain as $path) {
    $get('anon', $path);
}
foreach ($plain as $path) {
    if (!in_array($path, GM_ADMIN_SKIP, true)) {
        $get('admin', $path);
    }
}

// (b) URL s parametrami
foreach (GM_EXTRA_ANON as $u) {
    $get('anon', $u);
}
foreach (GM_EXTRA_ADMIN as $u) {
    $get('admin', $u);
}
// UPRAV: dynamické URL z testovacej DB, napr. detail prvého záznamu:
// $id = gm_db()->fetchOne('SELECT id FROM article ORDER BY id LIMIT 1');
// $get('anon', '/clanky/'.$id);
// $get('admin', '/admin/clanky/upravit/'.$id);

// (c) POST
foreach (GM_POSTS as [$role, $url, $params, $variant]) {
    $post($role, $url, $params, $variant);
}

// (d) API Platform: collection routy bez iných parametrov ako formát ({._format} alebo .{_format})
foreach ($routes as $name => $route) {
    $path = $route->getPath();
    $base = str_replace(['{._format}', '.{_format}'], '', $path);
    if (!str_ends_with((string) $name, '_get_collection') || $base === $path || str_contains($base, '{')) {
        continue;
    }
    $get('anon', $base);
    $get('admin', $base.'.json');
    foreach (GM_API_FORMATS as $f) {
        $get('anon', $base.'.'.$f);
    }
    foreach (GM_API_QUERIES as $q) {
        $get('anon', $base.'.json'.$q);
    }
}

gm_write_json(GOLDEN_DIR.'/'.$mode.'.json', $out);
$st = [];
foreach ($out as $r) {
    $st[$r['status']] = ($st[$r['status']] ?? 0) + 1;
}
ksort($st);
echo 'http: '.count($out).' záznamov, statusy '.json_encode($st)."\n";
