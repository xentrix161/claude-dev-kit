<?php

// Spoločný základ golden master harnessu (Symfony): kernel v env test, klient, normalizácia, zápis snímky.
// Leží v <worktree>/var/standards-review/golden/. Nette: pozri nette.md.

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Security\Core\User\UserInterface;

// UPRAV: kernel, admin účet v testovacej DB (entita, pole, hodnota), firewall, časová zóna aplikácie.
const GM_KERNEL_CLASS = 'App\\Kernel';
const GM_ADMIN_CLASS = 'App\\Entity\\User';
const GM_ADMIN_FIELD = 'email';
const GM_ADMIN_VALUE = 'admin@example.test';
const GM_FIREWALL = 'main';
const GM_TIMEZONE = 'Europe/Bratislava';
// UPRAV: hlavičky odpovede, ktoré sa porovnávajú (bez dátumov a cache).
const GM_HEADERS = ['Content-Disposition', 'Allow'];
// UPRAV: projektové nestále časti tela, regex => náhrada (napr. čas poslednej zmeny v päte).
const GM_EXTRA_PATTERNS = [];

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'test';
putenv('APP_ENV=test');
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '1';

// Koreň testovaného kódu: worktree, pre snímku "before" strom z HEAD (run.sh before <koreň>).
define('GM_ROOT', rtrim((string) (getenv('GM_ROOT') ?: dirname(__DIR__, 3)), '/'));
require GM_ROOT.'/vendor/autoload.php';
(new Dotenv())->bootEnv(GM_ROOT.'/.env');

ini_set('memory_limit', '2G');
error_reporting(E_ALL);

const GOLDEN_DIR = __DIR__;

function gm_kernel(): KernelInterface
{
    static $kernel = null;
    if (null === $kernel) {
        $class = GM_KERNEL_CLASS;
        $kernel = new $class('test', true);
        $kernel->boot();
    }

    return $kernel;
}

function gm_client(?string $role = null): KernelBrowser
{
    $kernel = gm_kernel();
    $kernel->boot();
    /** @var KernelBrowser $client */
    $client = $kernel->getContainer()->get('test.client');
    // Accept ako prehliadač: bez neho sa mení vyjednaný formát odpovede.
    $client->setServerParameter('HTTP_ACCEPT', 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8');
    $client->setServerParameter('HTTP_HOST', 'localhost');
    $client->setServerParameter('REMOTE_ADDR', '127.0.0.1');
    $client->followRedirects(false);
    if ('admin' === $role) {
        $user = $client->getContainer()->get('doctrine')->getRepository(GM_ADMIN_CLASS)->findOneBy([GM_ADMIN_FIELD => GM_ADMIN_VALUE]);
        if (!$user instanceof UserInterface) {
            throw new RuntimeException('Admin účet '.GM_ADMIN_VALUE.' v testovacej DB chýba');
        }
        $client->loginUser($user, GM_FIREWALL);
    }

    return $client;
}

function gm_db(): Connection
{
    return gm_kernel()->getContainer()->get('doctrine.dbal.default_connection');
}

/** Nestále časti tela: tokeny, session, dnešné dátumy, draw, nonce, miesta v stack trace. */
function gm_normalize(string $body, string $contentType): string
{
    static $today = null;
    if (null === $today) {
        $d = new DateTimeImmutable('today', new DateTimeZone(GM_TIMEZONE));
        $today = [];
        foreach (['T' => $d, 'TOMORROW' => $d->modify('+1 day'), 'YESTERDAY' => $d->modify('-1 day')] as $k => $x) {
            foreach (['Y-m-d', 'd.m.Y', 'j.n.Y', 'Y-m-d\\TH', 'd. m. Y', 'j. n. Y'] as $f) {
                $today[$x->format($f)] = '{'.$k.':'.$f.'}';
            }
        }
        uksort($today, fn ($a, $b) => strlen($b) <=> strlen($a));
    }

    // Cesty k stromu kódu a harnessu (before a after bežia z rôznych stromov), aj JSON-escapované.
    $body = strtr($body, [
        GOLDEN_DIR => '{GOLDEN}', GM_ROOT => '{ROOT}',
        str_replace('/', '\\/', GOLDEN_DIR) => '{GOLDEN}', str_replace('/', '\\/', GM_ROOT) => '{ROOT}',
    ]);

    $patterns = [
        // Výpis výnimky: čísla riadkov v src/ sa posúvajú refaktorom, ID objektov VarDumpera závisia od behu.
        '#(\{ROOT\}/src/[\w/]+\.php):\d+#' => '$1:{LINE}',
        '#(\#file: "\{ROOT\}/src/[^"]+"\n\s*\#line: )\d+#' => '${1}{LINE}',
        '#("file":"\{ROOT\}\\\\/src\\\\/[^"]+","line":)\d+#' => '${1}{LINE}',
        '/\{#\d+\b/' => '{#ID}',
        // CSRF a iné tokeny vo formulároch, meta tagoch a JSON
        '/(name="[^"]*(?:_token|token|csrf)[^"]*"[^>]*value=")[^"]*(")/i' => '$1{TOKEN}$2',
        '/(value=")[^"]*("[^>]*name="[^"]*(?:_token|token|csrf)[^"]*")/i' => '$1{TOKEN}$2',
        '/(data-csrf[a-z_-]*=")[^"]*(")/i' => '$1{TOKEN}$2',
        '/(<meta[^>]+name="csrf[^"]*"[^>]+content=")[^"]*(")/i' => '$1{TOKEN}$2',
        '/("(?:_token|csrf_token|token)"\s*:\s*")[^"]*(")/i' => '$1{TOKEN}$2',
        '/(data-[a-z-]*token=")[^"]*(")/i' => '$1{TOKEN}$2',
        '/(nonce=")[^"]*(")/i' => '$1{NONCE}$2',
        // Symfony CSRF token maskovaný proti BREACH (hex.base64url.base64url) kdekoľvek, aj v URL
        '/\b[0-9a-f]{0,64}\.[A-Za-z0-9_-]{20,}\.[A-Za-z0-9_-]{20,}/' => '{CSRF}',
        // náhodné tokeny (napr. bearer token nového používateľa)
        '/\b[0-9a-f]{64}\b/' => '{HEX64}',
        // DataTables draw
        '/("draw"\s*:\s*)\d+/' => '${1}0',
        // profiler a debug toolbar
        '/(_profiler\/)[0-9a-f]{6}/' => '$1{PROF}',
        '/(X-Debug-Token[^0-9a-f]*)[0-9a-f]{6}/i' => '$1{PROF}',
        // čas generovania RSS
        '/<lastBuildDate>[^<]*<\/lastBuildDate>/' => '<lastBuildDate>{DATE}</lastBuildDate>',
        '/<pubDate>[^<]*<\/pubDate>/' => '<pubDate>{DATE}</pubDate>',
    ] + GM_EXTRA_PATTERNS;
    foreach ($patterns as $re => $rep) {
        $body = (string) preg_replace($re, $rep, $body);
    }
    $body = strtr($body, $today);
    // čas pri dnešnom dátume (časové pečiatky v API chybách a pod.)
    $body = (string) preg_replace('/(\{(?:T|TOMORROW|YESTERDAY):[^}]+\})(?:[T ]?\d{2}:\d{2}(?::\d{2})?(?:\.\d+)?(?:[+-]\d{2}:?\d{2}|Z)?)?/', '$1{TIME}', $body);

    return (string) preg_replace('/\{TIME\}[_-]\d{2}-\d{2}(?:-\d{2})?/', '{TIME}', $body);
}

/** Pri 5xx debug stránka obsahuje stack trace — porovnáva sa len titulok výnimky. */
function gm_error_summary(string $body): string
{
    if (preg_match('/<title>(.*?)<\/title>/s', $body, $m)) {
        return 'ERROR:'.html_entity_decode(trim((string) preg_replace('/\s+/', ' ', $m[1])));
    }

    return 'ERROR:'.substr($body, 0, 300);
}

/** Riadky s rovnakým časom zmeny (výpisy zmien, RSS) appka radí bez ďalšieho kľúča — poradie sa neporovnáva. */
function gm_unordered(string $body): string
{
    $parts = preg_split('/(?=<tr[\s>]|<item>)/', $body) ?: [$body];
    $head = array_shift($parts);
    sort($parts);

    return $head.implode('', $parts);
}

/** @return array<string, int|string> */
function gm_record(KernelBrowser $client, bool $unordered = false): array
{
    $r = $client->getResponse();
    $ct = (string) $r->headers->get('Content-Type');
    $body = (string) $r->getContent();
    $status = $r->getStatusCode();
    $rec = ['status' => $status, 'ct' => $ct];
    if ($status >= 500) {
        $norm = gm_error_summary($body);
        $rec['err'] = substr($norm, 0, 300);
    } else {
        $norm = gm_normalize($body, $ct);
        if ($unordered) {
            $norm = gm_unordered($norm);
        }
    }
    $rec['sha'] = hash('sha256', $norm);
    $rec['len'] = strlen($norm);
    if ($r->isRedirection()) {
        $rec['loc'] = (string) $r->headers->get('Location');
    }
    foreach (GM_HEADERS as $h) {
        if ($r->headers->has($h)) {
            $rec['h:'.$h] = gm_normalize((string) $r->headers->get($h), '');
        }
    }

    return $rec;
}

/** Normalizované telo pre ladenie rozdielov (diff.py ho nájde podľa hashu kľúča). */
function gm_dump_body(string $dir, string $key, KernelBrowser $client, bool $unordered = false): void
{
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    $r = $client->getResponse();
    $body = (string) $r->getContent();
    $norm = $r->getStatusCode() >= 500 ? gm_error_summary($body) : gm_normalize($body, (string) $r->headers->get('Content-Type'));
    if ($unordered && $r->getStatusCode() < 500) {
        $norm = gm_unordered($norm);
    }
    file_put_contents($dir.'/'.substr(hash('sha256', $key), 0, 16).'.txt', $key."\n".$norm);
}

/** @param array<string, mixed> $data */
function gm_write_json(string $file, array $data): void
{
    ksort($data);
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
}
