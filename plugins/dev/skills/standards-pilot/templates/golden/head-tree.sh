#!/usr/bin/env bash
# Strom kódu z HEAD pre snímku "before": kópia worktree bez var/, upravené súbory z HEAD.
# Na konci overí, že každý sledovaný súbor v strome je blob z HEAD. Git stav worktree nemení.
# Leží v <worktree>/var/standards-review/golden/, strom vznikne v head-tree/ vedľa neho.
set -euo pipefail

DIR="$(cd "$(dirname "$0")" && pwd)"
WT="$(cd "$DIR/../../.." && pwd)"
T="$DIR/head-tree"

[ -z "$(git -C "$WT" diff --cached --name-only)" ] || { echo "v indexe sú zmeny — strom by nebol HEAD"; exit 1; }
[ -z "$(git -C "$WT" diff --name-only --diff-filter=ADR HEAD)" ] || { echo "pridané, zmazané alebo premenované súbory — doplň ich spracovanie"; exit 1; }
[ -z "$(git -C "$WT" ls-files --others --exclude-standard -- . ':!var')" ] || { echo "nesledované súbory mimo var/ — strom by nebol HEAD"; exit 1; }

# macOS: APFS klon (rýchly, bez miesta na disku); inde bežná kópia.
copy() {
    if [ "$(uname)" = Darwin ]; then
        cp -Rc "$1" "$2" 2>/dev/null || cp -R "$1" "$2"
    else
        cp -R "$1" "$2"
    fi
}

rm -rf "$T"
mkdir -p "$T/var"
shopt -s dotglob
for e in "$WT"/*; do
    # UPRAV: ďalšie veľké alebo generované adresáre, ktoré snímka nepotrebuje (node_modules, temp …)
    case "$(basename "$e")" in var|.git|.php-cs-fixer.cache|.phpunit.result.cache) continue ;; esac
    copy "$e" "$T/"
done
shopt -u dotglob
rm -rf "$T/.claude/worktrees"

git -C "$WT" -c core.quotePath=false diff --name-only --diff-filter=M HEAD | while IFS= read -r f; do
    git -C "$WT" cat-file blob "HEAD:$f" > "$T/$f"
done

git -C "$WT" -c core.quotePath=false ls-tree -r HEAD \
    | awk -F'\t' '{ split($1, m, " "); if (m[1] != "120000" && m[1] != "160000") print m[3] "\t" $2 }' > "$T/var/head-blobs.txt"
cut -f2 "$T/var/head-blobs.txt" | sed "s#^#$T/#" | git -C "$WT" hash-object --no-filters --stdin-paths > "$T/var/tree-blobs.txt"
BAD=$(paste "$T/var/head-blobs.txt" "$T/var/tree-blobs.txt" | awk -F'\t' '$1 != $3' | wc -l | tr -d ' ')
echo "head-tree: $(wc -l < "$T/var/head-blobs.txt" | tr -d ' ') sledovaných súborov, odlišných od HEAD: $BAD"
[ "$BAD" = 0 ]
