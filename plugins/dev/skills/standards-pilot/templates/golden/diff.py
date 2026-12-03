#!/usr/bin/env python3
"""Porovná dve snímky golden mastera (JSON kľúč -> záznam).

Použitie: diff.py before.json after.json [bodies-before bodies-after]
Exit 0 = bez rozdielov, 1 = rozdiely (vypíše kľúče, zmenené polia a výrez diffu normalizovaných tiel).
"""
import difflib
import hashlib
import json
import os
import sys


def load(path):
    with open(path, encoding='utf-8') as fh:
        return json.load(fh)


def read_lines(path):
    with open(path, encoding='utf-8') as fh:
        return fh.read().splitlines()


a = load(sys.argv[1])
b = load(sys.argv[2])
bodies = sys.argv[3:5]
changed = [k for k in sorted(set(a) & set(b)) if a[k] != b[k]]
only_a = sorted(set(a) - set(b))
only_b = sorted(set(b) - set(a))
for k in only_a:
    print('CHÝBA v after:', k)
for k in only_b:
    print('NAVYŠE v after:', k)
for k in changed:
    fields = sorted(f for f in set(a[k]) | set(b[k]) if a[k].get(f) != b[k].get(f))
    print('ZMENA:', k, '|', ', '.join(f'{f}: {a[k].get(f)!r} -> {b[k].get(f)!r}' for f in fields if f != 'sha'))
    if len(bodies) == 2:
        name = hashlib.sha256(k.encode()).hexdigest()[:16] + '.txt'
        pa, pb = (os.path.join(d, name) for d in bodies)
        if os.path.exists(pa) and os.path.exists(pb):
            for line in list(difflib.unified_diff(read_lines(pa), read_lines(pb), lineterm='', n=1))[:40]:
                print('    ' + line[:300])
print(f'diff: {len(a)} vs {len(b)} kľúčov, zmenených {len(changed)}, chýba {len(only_a)}, navyše {len(only_b)}')
sys.exit(1 if changed or only_a or only_b else 0)
