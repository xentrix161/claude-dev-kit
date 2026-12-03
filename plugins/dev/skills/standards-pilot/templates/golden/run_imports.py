#!/usr/bin/env python3
"""Spustí príkaz importu v kontajneri s tokenmi z override súboru človeka; hodnoty tokenov nevypisuje.

Použitie: run_imports.py '<príkaz konzoly>' tabuľka1,tabuľka2
Výstup: JSON (príkaz, exit, trvanie, COUNT(*) tabuliek a changelogu pred a po), potom riadky logu s chybami a zmenami.
Tokeny idú do kontajnera ako `docker exec -e KĽÚČ` z prostredia procesu, nie v argumentoch príkazu.
"""
import json
import os
import re
import subprocess
import sys
import time

# UPRAV: override súbor (mimo gitu), mená premenných s tokenmi, kontajnery, koreň v kontajneri, changelog.
OVERRIDE = os.environ.get('GM_OVERRIDE', 'docker-compose.override.yml')
TOKEN_KEYS = ('API_TOKEN',)
PHP_CONTAINER = os.environ.get('GM_CONTAINER', 'app-php')
DB_CONTAINER = os.environ.get('GM_DB_CONTAINER', 'app-db')
WORKDIR = os.environ.get('GM_CT_ROOT', '/app/.claude/worktrees/standards')
CHANGELOG = ''  # napr. 'entity_changelog'; prázdne = bez počtu changelogu
# UPRAV: beh bez e-mailov a self-requestov; Symfony --no-debug drží pamäť pri veľkom importe.
ENV = {'MAILER_DSN': 'null://null'}
CONSOLE = ['php', 'bin/console']
CONSOLE_FLAGS = ['--no-debug', '--no-interaction']
KEYWORDS = ('error', 'exception', 'warning', 'success', 'imported', 'changed', 'created', 'deleted', 'updated')
IDENT = re.compile(r'^[A-Za-z0-9_]+$')


def read_tokens(path):
    """Riadky `KĽÚČ: hodnota` alebo `- KĽÚČ=hodnota` (environment v compose)."""
    found = {}
    with open(path, encoding='utf-8') as fh:
        for line in fh:
            s = line.strip().lstrip('-').strip()
            for key in TOKEN_KEYS:
                rest = s[len(key):].lstrip() if s.startswith(key) else ''
                if rest[:1] in (':', '='):
                    found[key] = rest[1:].strip().strip('"\'')
    return found


def counts(tables):
    parts = [f"SELECT '{t}', COUNT(*) FROM `{t}`" for t in tables]
    if CHANGELOG:
        parts += [f"SELECT 'changelog', COUNT(*) FROM `{CHANGELOG}`",
                  f"SELECT 'changelog_max_id', IFNULL(MAX(id), 0) FROM `{CHANGELOG}`"]
    # Meno, heslo a DB berie klient z prostredia DB kontajnera — skript ich nepozná.
    out = subprocess.run(['docker', 'exec', '-i', DB_CONTAINER, 'sh', '-c',
                          'mysql -N -B -u"$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"'],
                         input=' UNION ALL '.join(parts), capture_output=True, text=True)
    if out.returncode != 0:
        sys.exit('počty z DB zlyhali (exit %d)' % out.returncode)
    return {row.split('\t')[0]: int(row.split('\t')[1]) for row in out.stdout.strip().splitlines() if row}


def main():
    if len(sys.argv) != 3:
        sys.exit(__doc__)
    cmd, tables = sys.argv[1].split(), sys.argv[2].split(',')
    bad = [t for t in tables + ([CHANGELOG] if CHANGELOG else []) if not IDENT.match(t)]
    if bad:
        sys.exit('neplatný názov tabuľky: ' + ', '.join(bad))
    tokens = read_tokens(OVERRIDE)
    missing = sorted(set(TOKEN_KEYS) - set(tokens))
    print('tokeny: ' + (', '.join(sorted(tokens)) or '—') + (' (chýba: ' + ', '.join(missing) + ')' if missing else ''), file=sys.stderr)

    env = {**os.environ, **ENV, **tokens}
    args = ['docker', 'exec', '-w', WORKDIR]
    for key in list(ENV) + list(tokens):
        args += ['-e', key]
    args += [PHP_CONTAINER] + CONSOLE + cmd + CONSOLE_FLAGS

    start = counts(tables)
    t0 = time.time()
    p = subprocess.run(args, capture_output=True, text=True, env=env)
    end = counts(tables)
    print(json.dumps({'cmd': sys.argv[1], 'exit': p.returncode, 'sec': int(time.time() - t0),
                      'start': start, 'end': end}, ensure_ascii=False))
    log = [ln for ln in (p.stdout + p.stderr).splitlines() if any(w in ln.lower() for w in KEYWORDS)]
    print('\n'.join(log)[:1500])
    sys.exit(p.returncode)


if __name__ == '__main__':
    main()
