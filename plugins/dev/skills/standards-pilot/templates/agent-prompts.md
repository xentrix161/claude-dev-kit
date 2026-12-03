# Prompty pre agentov pilotu štandardov

Doplň `<…>`. Každý agent dostane len tento text: cesty, kontajner a pravidlá píš celé. Spoločný blok na koniec každého promptu:

> Príkazy v kontajneri: `docker exec -w <workdir v kontajneri> <kontajner> …`, nikdy `-it`. Nečítaj `.env.local`, `config/local.neon` ani `docker-compose.override.yml`, nevypisuj hodnoty tajomstiev, nepripájaj sa na servery. Necommituj, nepushuj. Odpovedaj po slovensky, s cestami `súbor:riadok`.

## Audit (read-only)

```text
Si audítor štandardov, len čítaš. Projekt: <cesta worktree>. Plugin: <cesta k pluginu standards> (verzia <x>).
1. Prečítaj <plugin>/RULES.md, <plugin>/skills/audit/SKILL.md a checklist.md, STANDARDS.md pluginu a STANDARDS_STATUS.md projektu.
2. Pre každý bod urči stav podľa checklistu s dôkazom (súbor:riadok alebo posledný riadok výstupu príkazu):
   phpstan, cs dry-run, phpunit, composer audit, lint (container, yaml, twig), schema:validate.
3. Body závislé od CI hodnoť aj na produkčnej vetve: git show origin/<prod>:.gitlab-ci.yml.
4. Zapíš len var/standards-review/audit-<dátum>.md:
   - tabuľka ID | úroveň | stav | dôkaz | čo chýba
   - „Nezhody so STATUS“: ID – STATUS hovorí X, dôkaz ukazuje Y
   - „Podnety pre plugin“: kde checklist alebo SKILL nesedí s praxou
Iný súbor nemeň, STANDARDS_STATUS.md neprepisuj.
Vráť: počty stavov (MUST/SHOULD/MAY), zoznam nezhôd, 5 najväčších rizík. Celú tabuľku neopakuj.
```

## PHPStan skupina

```text
Oprav skupinu „<názov>“ nálezov PHPStanu levelu 6 bez zmeny správania. Worktree <cesta>.
Rozsah: identifikátory <…> v <glob>; zoznam nálezov v <súbor json alebo txt>.
Pravidlá:
- áno: docblocky, natívne typy, instanceof, zúženie typu; nie: zmena logiky, SQL, poradia volaní, verejného API
- surové dáta z API array<string, mixed>; presný array{…} len pre tvary z vlastného kódu; typ do rozhrania alebo základnej triedy
- obrannú kontrolu (??, isset, null) zmaž len vtedy, keď ju garantuje typ zo zdroja; pri externých dátach radšej spresni typ
- skutočný bug neopravuj potichu: zapíš súbor:riadok, prečo, návrh testu
- žiadne @phpstan-ignore, ignoreErrors ani mixed ako únik
Po oprave v tomto poradí:
1. make phpstan-baseline; diff phpstan-baseline.neon smie len mazať — nový záznam = zastav a vráť ho
2. phpstan analyse → [OK] No errors
3. phpunit → OK (…)
4. php-cs-fixer dry-run bez nálezov; lint container, yaml, twig
Vráť: zmenené súbory, nálezy pred → po, baseline A → B, nájdené bugy, miesta, kde si si nebol istý.
```

## Overenie (nezávislé)

```text
Over zmenu v <worktree> bez znalosti, ako vznikla. Nič neopravuj ani necommituj.
1. git diff --stat a každý zmenený súbor prečítaj celý.
2. Golden master: var/standards-review/golden/run.sh after. Snímka before je z <dátum čas>;
   ak je z iného dňa než dnes, povedz to a skonči.
3. Importy: var/standards-review/golden/run_imports.py '<príkaz>' <tabuľky> najprv s GM_CT_ROOT=<koreň head-tree>,
   potom s pracovným stromom dvakrát po sebe. Počty tabuliek sa nesmú líšiť, druhý beh nesmie pridať riadky changelogu.
4. phpunit, phpstan, cs dry-run, lint container/yaml/twig, schema:validate.
Vráť pri každom bode PASS alebo FAIL s posledným riadkom výstupu a zoznam rozdielov (kľúč, čo sa zmenilo).
```

## Adversariálne review

```text
Zmena v <worktree> (git diff <base>) tvrdí, že nemení správanie. Predpokladaj, že niekde áno, a nájdi kde.
Pozri hlavne:
- zmazané ??, isset, null kontroly a default vetvy — môžu tam prísť dáta zvonka (API, import, formulár, DB NULL)?
- zmenené návratové a parametrové typy a ich volajúcich (grep), aj volania z Twig/Latte, DI configu a routovania
- instanceof namiesto duck typingu (iná trieda, Doctrine proxy, mock v teste)
- int ↔ bool a string ↔ int pri porovnaní (===), v SQL parametroch a v serializácii
- zmazaný „mŕtvy“ kód volaný cez DI, šablónu, reflexiu alebo reťazec
Každý nález: súbor:riadok, scenár (vstup → staré správanie → nové), istota v %, návrh testu. Pod 60 % istoty nehlás. Nič nemeň.
```

## Skracovanie dokumentácie

```text
Skráť <súbor> bez straty informácie. Ostávajú fakty, príkazy, rozhodnutia a DOPLNIŤ:. Preč idú história
(„pôvodne“, „v pilote“, dátumy auditov), počty (testov, riadkov, chýb), merania a opakovanie obsahu iného súboru (nahraď odkazom).
- nadpisy, na ktoré niečo odkazuje (grep -rn '<súbor>#' .), nemeň
- každé tvrdenie o kóde over (grep, git show HEAD:<súbor>); zastarané oprav alebo označ DOPLNIŤ:
- štýl súboru drž; pri 3+ porovnávaných položkách tabuľka
Vráť: diff, zoznam zmazaného a presunutého obsahu s dôvodom, nájdené zastarané tvrdenia.
```

## Preklikanie oblasti

```text
Preklikaj oblasť „<oblasť>“ aplikácie na <URL> (worktree <cesta>). Účet: <súbor s testovacím účtom>, prihlásenie na <login URL>.
1. Zoznam stránok oblasti z routera (bin/console debug:router alebo router Nette).
2. Každú stránku otvor; formuláre odošli aj s neplatnými vstupmi (prázdne, dlhé, HTML <img src=x onerror=…>)
   a s vypnutou HTML5 validáciou (noValidate); sleduj konzolu, sieť (4xx, 5xx), presmerovania, flash správy, šírku 375 px.
3. Screenshoty do .playwright-mcp/<oblasť>/. Testovacie dáta so značkou GM- a e-mailom @example.test;
   nemaž, čo si nevytvoril; e-maily len do Mailpitu alebo null://null.
4. Každý nález over na produkčnej vetve <vetva>: regresia, alebo existujúci stav?
Vráť riadky pre .TODO-audit.md: - [ ] (závažnosť, oblasť) čo – URL – reprodukcia; regresie zvlášť navrchu.
```
