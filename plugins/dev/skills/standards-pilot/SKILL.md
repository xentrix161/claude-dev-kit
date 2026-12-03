---
name: standards-pilot
description: "Playbook pilotu štandardov (plugin standards@maurit, fázy 0–11) na ďalšom Symfony alebo Nette projekte: príprava worktree a DB, TODO mimo gitu, poradie fáz, PHPStan baseline → 0 s golden masterom, CI, docs a pasce. Použi pri „pilot štandardov“, „zaviesť štandardy na projekte“, „standards na ďalšom projekte“."
argument-hint: "[príprava | fázy | phpstan | golden | ci | docs | feedback]"
---

# Pilot štandardov — playbook

Nadstavba nad pluginom `standards@maurit`. Plugin (STANDARDS.md, RULES.md, `/standards:<fáza>`) hovorí, **čo** má projekt splniť; tento skill hovorí, **ako** pilot viesť a čo si pripraviť. Vychádza z prvého pilotu (Symfony 8.1, PHP 8.4, MySQL, 2026-11-20 až 2026-12-03). Komunikuj po slovensky.

- Argument vyberie sekciu: `príprava` → 2, `fázy` → 4 a Tipy k fázam, `phpstan` → 5, `golden` → 6, `ci` → 4 bod 8, `docs` → 7, `feedback` → 10.
- Bez argumentu zisti stav (`.TODO-standards.md`, `STANDARDS_STATUS.md › Fázy`, `git log --oneline -15`) a navrhni ďalší krok.
- Šablóny: `${CLAUDE_PLUGIN_ROOT}/skills/standards-pilot/templates/` (ďalej `T/`).

## 1. Kedy a čo skill nerobí

- Použi pri zavádzaní štandardov na ďalší projekt, pri pokračovaní pilotu po `/clear` a pri opakovaní časti (PHPStan, golden master, CI, skracovanie docs).
- Nerozhoduje za tím. Každé rozhodnutie ide cez `AskUserQuestion`:
  - odporúčaná možnosť prvá s „(odporúčané)“, vždy aj `Diskutovať` a `Nechať v TODO`
  - odpoveď jedným riadkom do `.TODO-standards.md › Rozhodnuté`; `Nechať v TODO` ide do `Ty` alebo `Neskôr / MAY`
- Fázy nespúšťa namiesto pluginu a jeho pravidlá neprepisuje: STANDARDS.md a RULES.md platia. Vedomú odchýlku (napr. jedna vetva namiesto vetvy na fázu) zapíš do `Rozhodnuté` aj do feedbacku.
- Nikdy: push bez pokynu, zmena produkčnej vetvy, prepis histórie, beh proti produkcii, čítanie `.env.local`, `config/local.neon`, `docker-compose.override.yml`, výpis tajomstiev.
- Počty testov, chýb a časy nepatria do súborov v gite (zastarávajú); do commit správy a reportov vo `var/` áno.

## 2. Príprava (pred fázou 0)

1. **Profil projektu** (len čítanie):
   - framework a verzie (`composer.json`, `composer.lock`), DB a migrácie, testy, compose, cron
   - `.gitlab-ci.yml`: stages, deploy joby, `only:` — poradie stages ovplyvňuje CODE-02, CODE-03 aj SEC-04
   - rozpracované vetvy: `git ls-remote --heads origin`, `git log --oneline <prod>..<vetva>` — ktoré menia env kľúče, `CLAUDE.md` alebo entity (konflikty pri merge)
2. **Prístup k pluginu** cez SSH (HTTPS bez credential helpera zlyhá): `GIT_TERMINAL_PROMPT=0 GIT_SSH_COMMAND="ssh -o BatchMode=yes" git ls-remote <ssh-url>`.
3. **Worktree** z produkčnej vetvy: `git worktree add .claude/worktrees/standards -b standards <prod>`, `.claude/worktrees/` do `.git/info/exclude`.
   - ručný `git worktree add` nekopíruje súbory z `.worktreeinclude` → skopíruj `CLAUDE.local.md`, `REVIEW.md`, `.claude/devkit.json`, `.claude/rules/`, `docs/plans/`
   - vnorený worktree načíta aj `CLAUDE.md` hlavného checkoutu (hľadá sa nahor) → fakty ber z `git show HEAD:<súbor>` vo worktree
4. **Plugin len pre worktree**: `claude plugin marketplace add … --scope local` a `claude plugin install … --scope local` spustené vo worktree zapíšu kľúče do `.claude/settings.local.json` hlavného checkoutu.
   - pred inštaláciou ho zálohuj; kľúče `extraKnownMarketplaces` a `enabledPlugins` presuň do `settings.local.json` worktree, hlavný vráť
   - `/standards:*` potom funguje len v session spustenej z worktree
5. **Vlastný compose projekt**: `docker compose` spúšťaj z adresára worktree (projekt = názov adresára, volume `standards_<db>`) alebo s `COMPOSE_PROJECT_NAME`.
   - rovnaké `container_name` a porty ako hlavný checkout → **nikdy oba naraz**: najprv `make down` v hlavnom, potom `make up` vo worktree, návrat opačne
   - volume hlavného checkoutu ostáva nedotknutý
6. **Symlink pre dev-kit**: vo worktree `ln -s ../.. .claude/worktrees/<meno>`.
   - kontajner worktree mountuje worktree do `appRoot` (`/app`), dev-kit počíta workdir `appRoot/.claude/worktrees/<meno>`; bez symlinku `/dev:check` hlási `worktree mimo mountu kontajnera` (PARTIAL)
   - príkazy: `docker exec -w /app/.claude/worktrees/<meno> <kontajner> …`, nikdy `-it`
7. **Závislosti**: `composer install` vo worktree (vlastný `vendor/`) a hneď `git status` — Symfony auto-script `importmap:install` prepíše sledované `assets/vendor/` → `git restore assets/vendor`. Lock obnovuj `composer update --lock --no-install --no-scripts --no-plugins`.
8. **Lokálna DB z dumpu**: dump dodá človek (anonymizovaný, ak projekt má `make db-export`); import do volume worktree, `migrate`, `schema:validate`. Dump nie je kópia serverov (indexy sa líšia) → keď na tom niečo stojí, vyžiadaj si `SHOW INDEX` zo serverov.
9. **Testovacie účty**: založ príkazom projektu alebo fixtures, e-mail `@example.test`; prihlasovacie údaje len do gitignorovaného súboru (hlavička `.TODO-audit.md`).
10. **Lokálny config** (`.env.local`, `config/local.neon`) len s testovacími hodnotami (`MAILER_DSN=null://null`, prázdne tokeny) — pripraví alebo potvrdí ho človek, agent ho nečíta. Tokeny importov drží override súbor človeka; `T/golden/run_imports.py` ich odovzdá cez `docker exec -e` bez výpisu.
11. **Stav „pred“**: testy, phpstan, cs (ak sú), lint a `/dev:check` vo worktree → `var/standards-review/pred.md`.

Nette: compose podľa projektu (nginx + php-fpm, Apache), docroot `www/`, `config/local.neon` namiesto `.env.local`, testy v Testeri — rozdiely v `T/nette.md`.

## 3. Pracovné súbory mimo gitu

Do `.git/info/exclude` (spoločný pre všetky worktree): `.TODO-standards.md`, `.TODO-audit.md`, `.STANDARDS-FEEDBACK.md`, `.playwright-mcp/`, `var/standards-review/` (ak `var/` nie je ignorovaný).

| Súbor | Obsah | Riadok |
|---|---|---|
| `.TODO-standards.md` (zo `T/TODO-standards.md`) | stav pilotu, jediný zoznam úloh | `- [ ] čo – kde → agent: krok po odpovedi` |
| `.TODO-audit.md` | nálezy mimo štandardov (audity, preklikanie) | `- [ ] (závažnosť, oblasť) čo – URL – reprodukcia` |
| `.STANDARDS-FEEDBACK.md` | podnety pre autora pluginu (sekcia 10) | `- Fáza <N>: príznak – návrh` |
| `var/standards-review/` | `audit-<dátum>.md`, `phpstan-plan.md`, `golden/`, `feedback/` | — |

- Sekcie `.TODO-standards.md`: `Ty (servery, GitLab, fakty)` · `Agent (po pokyne)` · `Neskôr / MAY` · `Hotové` · `Rozhodnuté`; jedna položka = jeden riadok.
- Prvý riadok pod nadpisom: stav vetvy (`N commitov nad origin/<vetva>`, na čo čaká).
- `Hotové`: `- [x] čo – YYYY-MM-DD, <hash>`. `Rozhodnuté`: `- YYYY-MM-DD: veta.`; zmenené rozhodnutie nemaž, doplň `(zrušené YYYY-MM-DD: …)`.
- `.TODO-audit.md` nie je podmienka pilotu: nálezy idú do bežných taskov.

## 4. Poradie práce

1. **Rozhodnutia na začiatku** (jedna dávka `AskUserQuestion`):
   - kategória projektu (aktívny, udržiavaný)
   - vetvy: jedna vetva `standards` s commitmi po celkoch (pilot) alebo `standards/<NN>-<fáza>` + MR podľa RULES.md
   - kto pushuje a merguje
2. **Fáza 0 audit** ako subagent so `SKILL.md` a `RULES.md` pluginu a explicitným `CLAUDE_PLUGIN_ROOT`/`CLAUDE_SKILL_DIR` (`T/agent-prompts.md` › Audit). Výsledok `STANDARDS_STATUS.md`.
3. **Fázy 1–11 v poradí pluginu**, každá v novej session s plan mode a schváleným plánom. Pred fázou `version-check.sh` pluginu a stav jej skillu: kostra dodá len plán, vykonanie je rozhodnutie používateľa.
4. **Commity po celkoch**: `[standards] typ: popis (ID bodov)` (`feat`, `fix`, `chore`, `docs`, `refactor`, `test`, `style`), bez AI atribúcie. ID bodov v správe nájde fázu aj pri inom formáte, než čaká RULES (`git log --grep 'fáza' --grep '<ID>' --all-match`).
   - premenovanie súboru samostatne pred prepisom obsahu (`git log --follow`)
   - hromadný `cs-fix` samostatný commit bez logických zmien, jeho hash do `.git-blame-ignore-revs` v ďalšom
   - skutočný bug nájdený popri štandardoch = samostatný `fix:` s testom
5. **Push a merge**: nič nepushuj bez pokynu, produkčnú vetvu nemeň. Commit gate dev-kitu blokuje celý Bash príkaz s `git commit` → edity, `/dev:check` a commit v samostatných príkazoch.
6. **Audit pluginom po každom väčšom celku** (po fázach 1–5, po CI, po PHPStane, pred merge): read-only agent, report `var/standards-review/audit-<dátum>.md`, porovnanie so `STANDARDS_STATUS.md` a zoznam nezhôd. STATUS uprav až po súhlase.
7. **Preklikanie celej appky** pred merge do `dev`:
   - agent na oblasť: verejná časť, admin, CRUD vlastných dát, účty a 2FA, importy a cron (`T/agent-prompts.md` › Preklikanie)
   - Playwright alebo KernelBrowser, screenshoty `.playwright-mcp/<oblasť>/`, nálezy do `.TODO-audit.md`
   - nález over aj na produkčnej vetve: regresiu pilotu oprav hneď, existujúci stav ide do TODO
8. **CI** (fáza `ci`):
   - najprv pripravený `.gitlab-ci.yml` s `include:` šablón pluginu, overený lokálne: `lint:yaml --parse-tags`, resolver `include`/`extends`/`!reference` (zoznam jobov, stage, tags), `make -n` s prázdnym `PHP_RUN=`, testy v CI obraze so službou DB a bez premenných kontajnera
   - `composer audit --format=json` pred zapnutím — ukáže, či prvý beh zablokuje deploy
   - pipeline len pre nasadzované vetvy, MR a ručné spustenie (`workflow: rules`); push pracovnej vetvy nič nespúšťa
   - `GITLEAKS_ALLOW_FAILURE: "true"`, kým nie sú nálezy histórie zrotované a v allowliste (sekcia 9), potom `"false"`
   - deploy joby mení človek; keď ich fáza potrebuje (assety, kontrola configu), len so súhlasom: nový súbor skladaj skriptom z pôvodného (deploy riadky doslovne) a ukáž `git diff <prod> -- .gitlab-ci.yml` po jobe
   - deploy skontroluj: `rsync` klonu bez `/.git` v exclude a `composer install` bez `--no-dev` posielajú na server históriu a dev balíky → úloha pre človeka
   - prvý beh na `dev` serveri pre testerov; rozhodnutia a pasce do `docs/ci.md` (sekcia 7)
9. **Merge do `dev`** (lokálne alebo MR podľa rozhodnutia v bode 1), zelený pipeline, opravy na `standards`, znova merge. Do produkčnej vetvy až po rozhodnutí tímu.
10. **Tag** CalVer `vYYYY.MM.N` pri nasadení na produkciu: `CHANGELOG.md` pripraví agent, tag a push človek; najprv over, či push tagu nespustí deploy.

### Tipy k fázam

- **0 audit**: SEC-01 kontroluj tvarom hodnôt bez výpisu (`git grep -nE '^KĽÚČ=' | cut -d: -f1,2`) a históriou (`git log -G`); nálezy bývajú v histórii, nie v HEAD.
- **1 secrets**: tvar hodnoty (dĺžka, znaky, `user:pass@`) over skriptom nad `git grep -n` a `git show --unified=0`; `gitleaks dir` nad kópiou `git ls-files --cached --others`; v migráciách a fixtures hľadaj `$2y$` a `$argon2`. Symfony: `cp .env.example .env` by prepísal sledovaný `.env`, prázdny `KEY=` v `.env.local` prepíše default.
- **2 readme**: príkazy over mechanicky (`grep -oE 'make [a-z-]+'` proti Makefile, `bin/console list --raw`, cesty `[ -e ]`); objednávateľa uveď len so súhlasom.
- **3 claude-md**: tabuľka „sekcia → cieľ“ (`CLAUDE.md`, README, `docs/<téma>.md`), mená tried a metód over grepom, príkazy z Overenia raz spusti cez `-w`.
- **4 docker**: verzie PHP a DB z produkcie dodá človek (`php -v`, `php-fpm<verzia> -m`, `php -i`); `latest` pripni podľa RepoDigest; compose porovnaj `docker compose config --format json` pred a po (sekcia 9); FrankenPHP beží ako root a šablóna pluginu ráta s php-fpm.
- **5 repo**: odsadenie zmeraj per prípona pred `.editorconfig`; `git ls-files -ci --exclude-standard` (sledované, hoci ignorované); `git status --short --ignored` pred a po zmene `.gitignore`.
- **6 migrations**: reťaz spusti na dočasnej prázdnej DB v produkčnom `sql_mode` (grep nestačí); indexy zo schémy porovnaj s dumpom aj serverami; drift názvov indexov rieš podmienenou migráciou (`fetchOne` v `up()` beží hneď, `addSql` až po `up()`).
- **7 tests**: routy najprv sonduj cez KernelBrowser (status, `Content-Type`, `Location`), posielaj `Accept` ako prehliadač; v CI `SMOKE_REQUIRE_DB=1`, inak smoke test bez DB ticho preskočí.
- **8 cs**: pred inštaláciou zmeraj testy, phpstan a lint; `composer require --no-scripts`; config z Flex receptu prepíš zo šablóny pluginu; „bez logických zmien“ dokáž porovnaním AST (nikic/php-parser), nie diffom bez medzier; záznamy `class@anonymous` v baseline sa posunú.
- **9 phpstan**: sekcia 5.
- **10 ops**: health = unit test s mockom spojenia (200/503) + smoke test na telo, `no-store` a bez cookies; SEC-02 kontroluje aj predvolený `APP_ENV` v sledovanom `.env`; CHANGELOG `[Unreleased]` z `git log <prod>..HEAD`.
- **11 ci**: bod 8 vyššie.

## 5. PHPStan: level 6 bez baseline

1. **Meranie** bez zmeny repa: dočasný `var/standards-review/phpstan-nobaseline.neon` (kópia `phpstan.dist.neon` bez baseline, cesty `../../`), `-l 5` a `-l 6`, `--error-format=json`, počty podľa `identifier` → tabuľka do `var/standards-review/phpstan-plan.md`.
2. **Vedomé tolerancie** (komentár v neone, rozhodnutie v TODO):
   - `doctrine.allowNullablePropertyForRequiredField: true` — nullable property nad NOT NULL stĺpcom (`?string $code = null`); opačný, nebezpečný smer kontrola stráži ďalej
   - DBAL 4.6: `ignoreErrors` s `identifier: classConstant.deprecated` a `message: '#class constant (DATETIME|DATE)_MUTABLE of class Doctrine#'`; prechod na `*_IMMUTABLE` mení typ hodnôt → samostatná úloha
   - `ignoreErrors` pre `missingType.*` nie: platí aj pre nový kód a zruší prínos levelu 6
3. **Level 6 s baseline** (commit) a cieľ `make phpstan-baseline` = `phpstan analyse --generate-baseline=phpstan-baseline.neon --allow-empty-baseline`.
4. **Golden master „before“** pred prvou skupinou (sekcia 6).
5. **Skupiny opráv** v tomto poradí (typy základných tried a rozhraní menia texty nálezov u volajúcich):
   - latentné chyby (skutočné bugy z nálezov) — samostatné `fix:` s testom
   - typy repozitárov a formulárov: generický base repozitár (`@template T of object`), `@extends AbstractType<Entita>` (bez `data_class` `<mixed>`), typovaná továreň repozitárov
   - argumenty a mŕtve vetvy (`argument.type`, `arguments.count`, `*.alwaysTrue`, `nullCoalesce.*`); pri externých dátach radšej spresni typ ako zmaž kontrolu
   - testy s aserciou garantovanou typom (`method.alreadyNarrowedType` → zmazať assert), mocky `Foo&MockObject`
   - mŕtvy kód (`property.onlyWritten`, `method.unused`; pri službe aj argument v DI configu)
   - `UserInterface`, session a Knp typy (`instanceof User`, `FlashBagAwareSessionInterface`, `SlidingPagination`)
   - entity a zvyšok (`missingType.iterableValue`, `missingType.generics`)
6. **Pravidlá typov**:
   - surové dáta z API = `array<string, mixed>`, presný `array{…}` len pre tvary z vlastného kódu
   - typ píš do rozhrania alebo základnej triedy, implementácie ho zdedia
   - presný tvar odhalí zbytočné `??` a `isset` — zmaž ich v tom istom commite
7. **Každá skupina** (agent, `T/agent-prompts.md` › PHPStan skupina): oprava → regenerovať baseline (diff smie len mazať, nový záznam = stop) → `phpstan` `[OK] No errors` → testy → `cs` → lint (container, yaml, twig, `schema:validate`) → golden `after` = `GOLDEN MASTER: bez rozdielov`.
8. **Overenie a review** po skupine: nezávislý agent (golden diff, importy, testy), potom adversariálny agent hľadá zmenu správania; nález → oprava → znova overenie.
9. **Commity po skupinách**, keď opravy vznikli naraz:
   - zmenené súbory (`git diff --name-only`) zálohuj do `var/standards-review/phpstan-backup/`, potom `git checkout -- <súbory>`
   - po skupine: skopírovať jej súbory → regenerovať baseline → `phpstan` OK → commit `[standards] refactor: PHPStan level 6 — <skupina> (−N nálezov, baseline A → B)`
10. **Koniec**: `phpstan-baseline.neon` zmaž aj s include, `make phpstan` = `[OK] No errors`; `make phpstan-baseline` ostáva na vedomé prevzatie dlhu (komentár v neone). Rector (CODE-07) až potom.
11. **Nette**: `phpstan/phpstan-nette`, bez doctrine rozšírení pri Dibi; pri Nettrine `phpstan-doctrine` s `objectManagerLoader` z DI kontajnera (`T/nette.md`).

## 6. Golden master (dôkaz „bez zmeny správania“)

- Kedy: refaktor bez zmeny správania (skupiny PHPStanu, hromadný `cs-fix`, upgrade knižnice). Pri zmene funkcie stačia testy.
- `T/golden/` skopíruj do `var/standards-review/golden/` projektu a doplň každé `UPRAV:` (kontajner, koreň v kontajneri, admin účet, tabuľky, URL, toky).
- **Symfony** (KernelBrowser, env test, testovacia DB):
  - `http.php`: všetky GET routy bez parametrov ako anonym aj admin (bez odhlásenia, 2FA a GET meniacich stav), URL s parametrami zo zoznamu, POST (DataTables, AJAX) s variantmi, API vo všetkých formátoch aj s neznámym parametrom, RSS
  - `forms.php`: toky (vytvoriť → upraviť → zneplatniť → zmazať) so stavom DB po každom kroku a príkazmi konzoly (fronta, odoslanie)
  - OpenAPI export (`api:openapi:export --yaml`), ak projekt má API Platform
- **Normalizácia** (`bootstrap.php`):
  - CSRF a iné tokeny, nonce, hex tokeny, profiler tokeny, `draw`, `lastBuildDate`/`pubDate`
  - dnešný, včerajší a zajtrajší dátum v bežných formátoch
  - ID objektov VarDumpera a čísla riadkov `src/` v stack trace; 5xx sa porovnáva titulkom výnimky
  - poradie riadkov s rovnakým časom (`<tr>`, `<item>`) sa neporovnáva
- **DB** (`db.php`):
  - `capture` raz z čistého stavu: max(id) tabuliek, ktoré harness mení, celé riadky malých tabuliek menených na mieste a hash obsahu všetkých tabuliek
  - `reset` zmaže riadky so značkou `GM-` a všetko nad max(id), `verify` porovná hash
  - prázdne tabuľky na čas snímky naplní `seed` zo súboru, nie zo živej DB (import medzi behmi mení id)
- **Beh**:
  - `head-tree.sh` — kópia stromu HEAD bez `var/`, overí, že každý sledovaný súbor je blob z HEAD
  - `run.sh before <koreň head-tree v kontajneri>`, potom zmena kódu a `run.sh after`
  - zdravý výstup `GOLDEN MASTER: bez rozdielov`; inak `diff.py` vypíše kľúče a výrezy tiel
- **Importy** (`run_imports.py '<príkaz>' <tabuľka,…>`):
  - najprv nad stromom HEAD, potom nad pracovným; počty tabuliek sa nesmú líšiť
  - druhý beh nad tými istými dátami nesmie pridať riadky changelogu (falošné zmeny)
  - živý zdroj sa medzi behmi mení → porovnávaj prírastky, nie absolútne počty
- Vypni e-maily a self-requesty (`MAILER_DSN=null://null`, URL na seba alebo externé služby → `http://127.0.0.1:9`); medzi vytvorením a úpravou `sleep(1)`, ak appka porovnáva časy na sekundy.
- **Nette**: požiadavky cez `Nette\Application\Application` alebo presenter, normalizácia rovnaká (`T/nette.md`).

## 7. Dokumentácia

- `STANDARDS_STATUS.md`: Poznámka 1–2 vety na riadok — čo platí a čo chýba; bez histórie auditov.
- `README.md`: fakty, príkazy, rozhodnutia (dôvod ako odsek v Známe pasce), `DOPLNIŤ:` tam, kde fakt dodá človek; bez počtov a histórie.
- `CLAUDE.md`: pokyny pre agenta, nie popis projektu; dlhé pravidlá z regresií presuň do `docs/<téma>.md` + riadok „Kde čo je“ a grepom over, že sa text nestratil.
- `docs/*.md`: pravidlá z reálnych chýb (príznak → pravidlo → prečo), nie plány.
- `docs/ci.md` namiesto plánu CI: Kedy pipeline vzniká · Stages a joby · Čo zastaví deploy a čo len varuje · Červený job · Pasce · Rozhodnutia.
- `CHANGELOG.md`: Keep a Changelog, `[Unreleased]`, jedna veta na položku.
- **Skracovanie** na konci pilotu:
  - agent na súbor (`T/agent-prompts.md` › Skracovanie) s pravidlom „fakty, príkazy, rozhodnutia a `DOPLNIŤ:` ostávajú; história, počty a opakovanie idú preč“
  - potom mŕtve odkazy: `](…)` a cesty cez `[ -e ]`, `make <cieľ>` proti Makefile, `bin/console <príkaz>` proti `list --raw`, kotvy sekcií
- Tvrdenia v docs over proti kódu vetvy pilotu, nie proti `CLAUDE.md` hlavného checkoutu.

## 8. Rozhodnutia — návrhy (default, nie pravidlo)

Ponúkni ich ako odporúčanú možnosť v `AskUserQuestion`; tím ich môže zmeniť.

- **DB-02 bez initial schema**: reťaz migrácií overená behom od prázdnej DB v produkčnom `sql_mode` + `schema:validate` bez `--skip-sync` v CI; squash zahodí dátové migrácie a opravy starých migrácií.
- **DOC-07 bez ADR**: dôvody rozhodnutí ako odsek v README › Známe pasce.
- **GIT-07 bez CODEOWNERS**: stačia práva na push.
- **GIT-02**: lokálny merge bez MR, chránené vetvy len proti force-push a zmazaniu; výnimka zapísaná v README › Deploy.
- **GIT-05**: CalVer `vYYYY.MM.N`, tag pri nasadení na produkciu.
- **CODE-01**: php-cs-fixer `@PER-CS` + `@Symfony` bez risky pravidiel; `migrations/` mimo findera (nasadené migrácie sa nemenia).
- **ENV-05**: `/health` 200/503 len s kontrolou DB, bez detailov, `stateless`, `Cache-Control: no-store`, bez `Set-Cookie`; `/health/details` s tokenom v hlavičke (`X-Health-Token`), token v env.
- **DB-04**: anonymizovaný `make db-export` + príkaz na lokálny admin účet namiesto seedu.
- **SEC-03**: Sentry v kóde, bundle len v prod, DSN prázdny do nastavenia servera.
- **SEC-04**: Renovate nie, mesačný `composer outdated` + `composer audit` v README › Prevádzka.
- **CODE-07**: Rector až po baseline PHPStanu 0.
- **DB-05**: SchemaSpy až po popisoch stĺpcov (DB-03).
- **DB-03**: popis stĺpca = názov poľa z FE + upresnenie do 8 slov; zdroje hodnôt a mapovanie importov v `docs/`, hodnoty enumov v docblocku enumu.

## 9. Pasce (príznak → riešenie)

- gitleaks v plytkom CI klone pripíše historický nález hraničným commitom a fingerprint v `.gitleaksignore` nesedí → allowlist hodnoty v `.gitleaks.toml`: `[[allowlists]]` s `regexTarget = "secret"` a `regexes = ['''^<hodnota>$''']` **bez `paths`**.
  - s `paths` gitleaks 8.30 vynechá celý súbor (predvolená podmienka OR); `condition = "AND"` pomôže len v režime `git`, `dir` súbor aj tak preskočí
  - allowlist over testovacím tajomstvom v kópii súboru: nové tajomstvo musí gitleaks nájsť
- gitleaks v Dockeri nad worktree hlási „0 commits scanned“ s exit 0 (`.git` je súbor) → mountni spoločný `.git` na rovnakú cestu a over počet commitov > 0.
- CI `phpunit` padá na `Allowed memory size` (obraz má CLI 128M) → `<ini name="memory_limit" value="512M"/>` v `phpunit.xml.dist`; Tester `-d memory_limit=512M`.
- CI vidí len sledovaný `.env`: zástupná hodnota (`MAILER_DSN=mailer`) zhodí stránky s formulárom na 500 → testovacia hodnota do `.env.test`.
- Symfony v kontajneri s `APP_ENV=dev` v prostredí spustí testy v dev → `<env name="APP_ENV" value="test" force="true"/>` v `phpunit.xml.dist`.
- `composer install` prepíše sledované `assets/vendor/` → `git restore assets/vendor`, pri update locku `--no-scripts`.
- `composer validate` hlási chýbajúce `name`/`description` → pri aplikácii `composer validate --no-check-publish`.
- PHPUnit 13 nepozná `-v` (od verzie 10) → bez prepínača, podrobnosti cez `--debug`.
- `make restart` neaplikuje zmenu compose (`environment:`, porty, override) → `make up` (recreate).
- zsh nerozdelí `$VAR` na slová → `bash -c '…'` alebo pole.
- `grep` na hoste je obal (ugrep) a regexy sa správajú inak → `command grep`.
- macOS nemá `timeout` → `gtimeout` (coreutils) alebo beh na pozadí.
- dev-kit commit gate blokuje celý Bash príkaz s `git commit`, kým nie je PASS pre presný obsah → commit samostatným príkazom.
- `/health/` s lomkou: router presmeruje 301 a `access_control` `^/health$` ju nepustí → `^/health(/details)?/?$`; route `stateless: true`, inak globálny listener založí session (`Set-Cookie`).
- DBAL 4.6 deprecuje `DATETIME_MUTABLE`/`DATE_MUTABLE` → ignore s identifikátorom a message (sekcia 5).
- golden master cez polnoc posunie dátumy → nové `before`.
- `docker compose config` vypíše aj hodnoty z override (tajomstvá) → len `docker compose config --format json | jq '.services[].ports'`.
- worktree maž `git worktree remove <cesta>`, nie `rm -rf`; vetvy `git branch -d` až po merge.
- po `git checkout` v mounte kontajnera ostane stará cache → `cache:clear` (Symfony), zmazať `temp/cache` (Nette).
- `make` vo worktree volá `docker compose exec` do kontajnerov hlavného checkoutu → vlastný compose projekt (sekcia 2) alebo `docker exec -w`.
- DDL v MySQL nie je transakčné a staré migrácie padajú na `NO_ZERO_DATE` → reťaz skúšaj na dočasnej prázdnej DB v produkčnom `sql_mode`.

## 10. Feedback pre autora pluginu

- Priebežne do `.STANDARDS-FEEDBACK.md`: `## Podnety` (fáza: príznak – návrh), `## Pre ďalší projekt`, `## Opakovaný audit <verzia>`; jeden riadok na podnet, bez názvov serverov a tajomstiev.
- Na konci kópia do `var/standards-review/feedback/<projekt>.md` a `md2doc <súbor>.md` (Word aj PDF vedľa zdroja; upravuj len `.md`).
- Prvý pilot ukázal (v novej verzii pluginu over, či ešte platí):
  1. DB-02 má uznať overenú reťaz migrácií od prázdnej DB + `schema:validate` v CI ako rovnocennú s initial schema; squash stratí dátové migrácie.
  2. Kostry fáz `phpstan`, `ops`, `ci` sa museli dopisovať ad hoc; `ci` potrebuje režim „deploy joby so súhlasom“ a priložené overenie (resolver include/extends/`!reference`, testy v CI obraze).
  3. CI beží inak než lokál: CLI `memory_limit` 128M, len sledovaný `.env`, obraz bez `pdo_mysql` — testy treba pred zapnutím spustiť v CI obraze so službou DB.
  4. gitleaks: plytký klon a fingerprint v `.gitleaksignore` pre historické nálezy nestačia; šablóna má radiť `git fetch --unshallow` alebo allowlist hodnoty.
  5. Opakovaný audit: zachované poznámky zastarávajú, `DOPLNIŤ:` nemá pravidlo pre stav, checklist hodnotí auditovanú vetvu namiesto produkčnej.

## 11. Ukončenie pilotu

1. Záverečný audit pluginom (read-only), `STANDARDS_STATUS.md` podľa neho po súhlase.
2. Skracovanie docs a kontrola mŕtvych odkazov (sekcia 7).
3. `.TODO-standards.md › Ty` = odovzdávací zoznam pre človeka (servery, GitLab, rotácie, fakty pre `DOPLNIŤ:`), pri každej položke krok agenta po odpovedi.
4. Feedback do `md2doc` (sekcia 10) a odovzdanie autorovi pluginu.
5. Merge do `dev` podľa sekcie 4; produkčná vetva a tag až s tímom.
6. Čo bolo na projekte inak než v tomto skille → návrh úpravy skillu alebo jeho šablón (zmena šablóny kitu = záznam v `CHANGELOG.md` kitu).
7. Upratanie až po merge a so súhlasom: `make down` vo worktree, `make up` v hlavnom checkoute, `git worktree remove .claude/worktrees/standards`, `git branch -d standards`; volume worktree (`docker volume rm`) len na výslovný pokyn.
8. Ak beží `.claude/checklist.md`, po poslednom `- [x]` ho zmaž.

## 12. Výstup

- Kde pilot je (fáza, vetva, čo čaká na človeka) a ďalší krok jednou vetou.
- Otvorené rozhodnutia ako `AskUserQuestion`, nie text.
- Zmenené pracovné súbory (`.TODO-*`, `.STANDARDS-FEEDBACK.md`, `var/standards-review/…`); v gite nič bez pokynu.
