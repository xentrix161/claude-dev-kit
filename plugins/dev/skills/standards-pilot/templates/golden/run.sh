#!/usr/bin/env bash
# Golden master: run.sh <before|after> [koreň kódu v kontajneri]
# Beží na hoste, PHP v kontajneri (env test, testovacia DB). Pri "after" porovná snímku s "before".
# "before" zo stromu HEAD: ./head-tree.sh && ./run.sh before "$GM_CT_ROOT/var/standards-review/golden/head-tree"
set -euo pipefail

MODE="${1:?použitie: run.sh <before|after> [koreň kódu v kontajneri]}"
DIR="$(cd "$(dirname "$0")" && pwd)"

# UPRAV: kontajner a koreň worktree v kontajneri (symlink .claude/worktrees/<meno> -> ../..).
CONTAINER="${GM_CONTAINER:-app-php}"
CT_ROOT="${GM_CT_ROOT:-/app/.claude/worktrees/standards}"
G="$CT_ROOT/var/standards-review/golden"
ROOT="${2:-$CT_ROOT}"
# UPRAV: symfony | nette; OpenAPI export len pri API Platform.
FRAMEWORK="${GM_FRAMEWORK:-symfony}"
OPENAPI="${GM_OPENAPI:-1}"
# UPRAV: beh bez e-mailov a bez siete — URL na seba alebo externé služby nasmeruj na http://127.0.0.1:9.
ENVS=(-e APP_ENV=test -e MAILER_DSN=null://null)

X() { docker exec "${ENVS[@]}" -e GM_ROOT="$ROOT" -w "$ROOT" "$CONTAINER" "$@"; }

clear_cache() {
    if [ "$FRAMEWORK" = symfony ]; then
        X php bin/console cache:clear --env=test -q
    else
        X sh -c 'rm -rf temp/cache/*'
    fi
}

# Predošlú snímku rovnakého režimu neprepísať — presun do archive/<režim>-<čas>/.
OLD=()
for f in "$MODE.json" "$MODE-forms.json" "bodies-$MODE" "bodies-$MODE-forms" "openapi-$MODE.yaml" "$MODE.meta"; do
    [ -e "$DIR/$f" ] && OLD+=("$DIR/$f")
done
if [ ${#OLD[@]} -gt 0 ]; then
    A="$DIR/archive/$MODE-$(date +%Y%m%d-%H%M%S)"
    mkdir -p "$A"
    mv "${OLD[@]}" "$A/"
    echo "== predošlá snímka [$MODE] → ${A#"$DIR"/}"
fi
printf 'root=%s\nstart=%s\n' "$ROOT" "$(date '+%Y-%m-%d %H:%M:%S')" > "$DIR/$MODE.meta"

echo "== [$MODE] cache + DB do baseline (koreň $ROOT)"
clear_cache
X php "$G/db.php" reset
X php "$G/db.php" verify

echo "== [$MODE] 1) HTTP snímka (dočasný seed prázdnych tabuliek)"
X php "$G/db.php" seed > /dev/null
set +e
X php "$G/http.php" "$MODE"
HTTP_EXIT=$?
set -e
X php "$G/db.php" reset
X php "$G/db.php" verify
[ $HTTP_EXIT -eq 0 ] || { echo "http.php zlyhal ($HTTP_EXIT)"; exit $HTTP_EXIT; }

if [ "$FRAMEWORK" = symfony ] && [ "$OPENAPI" = 1 ]; then
    echo "== [$MODE] 1b) api:openapi:export --yaml"
    X php bin/console api:openapi:export --yaml --env=test --output="$G/openapi-$MODE.yaml" -q
fi

echo "== [$MODE] 2) formulárové toky (na konci návrat DB do baseline)"
clear_cache
X php "$G/forms.php" "$MODE"

[ "$MODE" = after ] || exit 0

echo "== diff before → after"
RC=0
python3 "$DIR/diff.py" "$DIR/before.json" "$DIR/after.json" "$DIR/bodies-before" "$DIR/bodies-after" || RC=1
python3 "$DIR/diff.py" "$DIR/before-forms.json" "$DIR/after-forms.json" "$DIR/bodies-before-forms" "$DIR/bodies-after-forms" || RC=1
if [ -e "$DIR/openapi-after.yaml" ]; then
    if diff -q "$DIR/openapi-before.yaml" "$DIR/openapi-after.yaml" > /dev/null; then
        echo "openapi: zhodné"
    else
        echo "openapi: ROZDIEL"; diff -u "$DIR/openapi-before.yaml" "$DIR/openapi-after.yaml" | head -60; RC=1
    fi
fi
if [ "$(sed -n 's/^start=\([0-9-]*\).*/\1/p' "$DIR/before.meta" 2>/dev/null)" != "$(date +%Y-%m-%d)" ]; then
    echo "pozor: before je z iného dňa — dátumy v snímke nesedia, sprav nové before"
fi
if [ $RC -eq 0 ]; then echo "GOLDEN MASTER: bez rozdielov"; else echo "GOLDEN MASTER: ROZDIELY (vyššie)"; fi
exit $RC
