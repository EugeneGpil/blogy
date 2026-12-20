#!/usr/bin/env bash
# Stack and layering gate. Silent and exit 0 when clean; prints offenders and exits 1 otherwise.
# `--lengths` prints text files over 200 lines instead (used by the doc-length agent).
set -u
root="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$root" || exit 2

if [ "${1:-}" = "--lengths" ]; then
  find .claude CLAUDE.md README.md -type f \( -name '*.md' -o -name '*.txt' \) 2>/dev/null \
    | while read -r f; do n=$(wc -l < "$f"); [ "$n" -gt 200 ] && echo "$f $n"; done
  exit 0
fi

hits=0

if [ -f composer.json ]; then
  extra=$(sed -n '/"require"[[:space:]]*:/,/}/p' composer.json | grep -oE '"[a-z0-9_.-]+/[a-z0-9_.-]+"' | grep -v '"smarty/smarty"')
  [ -n "$extra" ] && { echo "== extra runtime dependencies =="; echo "$extra"; hits=1; }
fi

out=$(grep -rnE "\\\$_(GET|POST|SERVER|REQUEST|COOKIE)\b" src templates 2>/dev/null | grep -v "^src/Ship/Http/Request.php")
[ -n "$out" ] && { echo "== superglobals outside Request =="; echo "$out"; hits=1; }

out=$(grep -rnEi "new PDO\(|->(prepare|query|exec)\(" src 2>/dev/null | grep -vE "^src/(Ship/Database|Ship/Console|Repository)/")
[ -n "$out" ] && { echo "== SQL or PDO outside Database/Repository =="; echo "$out"; hits=1; }

out=$(grep -rnE "nofilter|escape:'none'|escape:\"none\"| style=" templates 2>/dev/null)
[ -n "$out" ] && { echo "== unescaped output or inline style in templates =="; echo "$out"; hits=1; }

out=$(grep -rnE "!important" assets/scss 2>/dev/null)
[ -n "$out" ] && { echo "== !important in SCSS =="; echo "$out"; hits=1; }

out=$(grep -rLE "declare\(strict_types=1\);" --include='*.php' src bin config public 2>/dev/null)
[ -n "$out" ] && { echo "== missing declare(strict_types=1) =="; echo "$out"; hits=1; }

exit $hits
