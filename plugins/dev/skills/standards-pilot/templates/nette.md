# Pilot štandardov na Nette projekte — rozdiely oproti Symfony

Prvý pilot bežal na Symfony. Body nižšie sú prenos jeho postupu na Nette; čo projekt robí inak, over na ňom a zapíš do `.STANDARDS-FEEDBACK.md`.

## Prostredie

- Compose podľa projektu (nginx + php-fpm, Apache); docroot `www/`, nie `public/`.
- Lokálny config `config/local.neon` (gitignorovaný) namiesto `.env.local`; vzor `config/local.neon.example` (ENV-02). Agent ho nečíta, hodnoty pripraví človek.
- Heslo DB jedným zdrojom: premenné compose + lokálny neon; keď sa to nedá, napíš to v pláne fázy docker.
- Cache `temp/cache/` maž po každom prepnutí vetvy a po zmene neonu; logy a Tracy v `log/` (`exception-*.html`).
- SEC-02: debug režim z env premennej (`setDebugMode()` z prostredia), nie z IP adresy ani kódu.

## Testy (Nette Tester)

- Existujúce testy v Testeri ostávajú, nové idú tým istým nástrojom (CODE-05).
- `make test`: `vendor/bin/tester -C -d memory_limit=512M tests/` — `-C` použije systémový `php.ini` (bez neho Tester púšťa PHP bez ini a rozšírenia z `conf.d` môžu chýbať), `-d` drží limit pamäte nezávislý od obrazu CI.
- Testovacia DB: testovací neon (napr. `tests/config/test.neon`) prepíše len názov databázy na `<db>_test`, nie celé pripojenie.
- Poistka v `tests/bootstrap.php`: pred prvým pripojením over, že názov DB končí na `_test`, inak `exit(1)`.
- Bootstrap: `Configurator` s `addConfig(<test.neon>)`, `setTempDirectory(<temp/tests>)`, kontajner zostavený raz na beh.

## Smoke test a golden master

- Požiadavka cez presenter: `IPresenterFactory::createPresenter('<Modul:Presenter>')`, `run(new Nette\Application\Request('<Modul:Presenter>', 'GET', ['action' => '<akcia>']))`; očakávaný typ odpovede (`TextResponse`, `RedirectResponse`, `JsonResponse`) a jeden HTTP kód na adresu.
- Zoznam adries: router (`RouteList`) a presentery; adresy s parametrami len so záznamom z testovacích dát.
- Prihlásenie admina: `Nette\Security\User::login()` s identitou (`SimpleIdentity`) testovacieho účtu; over, ako projekt drží session v CLI.
- Golden master: `bootstrap.php` z `golden/` nahraď bootstrapom Nette (kontajner, presenter, prihlásenie); `gm_normalize()`, `gm_record()` (prispôsobené na `Response`), `db.php`, `diff.py` a `run.sh` ostávajú. CSRF pole Nette formulárov (`_token_`) normalizácia pokrýva.
- V `run.sh` nastav `GM_FRAMEWORK=nette` (maže `temp/cache` namiesto `cache:clear`) a `GM_OPENAPI=0`.
- Ak presenter nejde zostaviť bez HTTP kontextu, snímkuj cez webserver worktree (curl s cookie jar) a normalizuj rovnako.

## PHPStan

- `phpstan/phpstan-nette` a `phpstan/phpstan-deprecation-rules`; Dibi bez doctrine rozšírení.
- Nettrine: `phpstan-doctrine` s `objectManagerLoader` = skript, ktorý zostaví DI kontajner a vráti `EntityManager`.
- Skupiny opráv ako v Symfony; namiesto `UserInterface` rieš `Nette\Security\User::getIdentity()` a typ identity, namiesto Knp stránkovania `Nette\Utils\Paginator`.

## Health (ENV-05)

- Samostatný presenter implementujúci `Nette\Application\IPresenter` (`run()` vráti `JsonResponse`), nie potomok `BasePresenter`: nezačne session, neprihlasuje, nespúšťa layout.
- Route `/health` a `/health/details` pred ostatnými; `/health/details` s tokenom v hlavičke, token z env.
- Test: 200 a 503 s mockom spojenia, odpoveď bez `Set-Cookie`, `Cache-Control: no-store`.

## Coding standard a migrácie

- CODE-01: existujúci funkčný nástroj ostáva (php-cs-fixer, ECS, `nette/coding-standard`); bez neho php-cs-fixer podľa pluginu.
- DB-01: nástroj projektu (Phinx, Nextras Migrations); `make migrate` ho volá, reťaz sa skúša na dočasnej prázdnej DB.
- `migrations/` (alebo adresár nástroja) mimo coding standardu.
