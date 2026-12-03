<!-- šablóna dev-kit standards-pilot: jedna položka = jeden riadok; „→ agent:“ = krok agenta po odpovedi; súbor je mimo gitu (.git/info/exclude) -->
# TODO standards

Vetva `standards`: 0 commitov nad `origin/<prod>`, čaká na fázu 0 (audit).

## Ty (servery, GitLab, fakty)
- [ ] Verzie na serveroch (prod, test, dev): `php -v`, `php-fpm<verzia> -m`, `php -i` (timezone, upload, post, memory_limit), DB, webserver → agent: pripne verzie (ENV-01, ENV-03).
- [ ] Tajomstvá z histórie (SEC-01): rotovať, alebo potvrdiť lokálnu hodnotu → agent: allowlist hodnoty v `.gitleaks.toml`, `GITLEAKS_ALLOW_FAILURE: "false"`.
- [ ] Ochrana vetiev v GitLabe (GIT-02): produkčná a `dev` bez force-push → agent: STATUS GIT-02.
- [ ] Fakty pre `DOPLNIŤ:` v README a `CLAUDE.md` (crony, monitoring, zálohy, kto nasadzuje, zdroj hodnôt configu) → agent: zapíše.
- [ ] Kľúče lokálneho configu na serveroch (nové premenné z `.env.example`) → agent: README › Konfigurácia.

## Agent (po pokyne)
- [ ] Fáza 0: audit pluginom ako subagent → `STANDARDS_STATUS.md`.

## Neskôr / MAY
- [ ] CODE-07 Rector, až po baseline PHPStanu 0.
- [ ] DB-05 SchemaSpy, až po popisoch stĺpcov (DB-03).

## Hotové
- [x] Príprava: worktree, vlastný compose projekt, DB z dumpu, testovacie účty, stav „pred“ – YYYY-MM-DD

## Rozhodnuté
- YYYY-MM-DD: Kategória projektu: aktívny.
- YYYY-MM-DD: Jedna vetva `standards`, commity `[standards] typ: popis (ID bodov)`, push a merge robí človek.
