#!/usr/bin/env bash
# tkt Mady — suite integral de tests (WP-51 / WP-76a v2).
# Uso (dentro del contenedor): bash tests/run_all.sh
#
# Ejecuta php -l sobre toda la app, luego todos los tests PHP de tests/
# (incluidas las suites v2: migration, workflow, filters, ticket_actions y
# cron) y por último el smoke HTTP. No usa docker compose: se supone que ya
# estamos dentro del contenedor web. Sale 0 sólo si todo pasa.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

PHP_BIN="${PHP_BIN:-php}"
LOG_DIR="$(mktemp -d "${TMPDIR:-/tmp}/tktmady-runall.XXXXXX")"
trap 'rm -rf "$LOG_DIR"' EXIT

passed=0
failed=0

echo '== tkt Mady · suite integral v2 =='

# --- php -l de toda la app (excluye trabajo previo no versionado) -------------
echo '-- php -l (toda la app; excluye "inferencia de datos/") --'
linted=0
lint_errors=0
while IFS= read -r -d '' file; do
    if "$PHP_BIN" -l "$file" >"$LOG_DIR/lint.out" 2>&1; then
        linted=$((linted + 1))
    else
        printf 'FAIL lint: %s\n' "$file"
        cat "$LOG_DIR/lint.out"
        lint_errors=$((lint_errors + 1))
    fi
done < <(find . -type f -name '*.php' \
    -not -path './inferencia de datos/*' \
    -not -path './.git/*' \
    -not -path './vendor/*' \
    -not -path './node_modules/*' \
    -not -path './storage/*' \
    -print0 | sort -z)
printf 'php -l: %d archivos revisados, %d con errores\n' "$linted" "$lint_errors"
if (( lint_errors == 0 )); then
    passed=$((passed + 1))
else
    failed=$((failed + 1))
fi

# --- Descubrir y verificar las suites obligatorias ----------------------------
mapfile -d '' TESTS < <(find ./tests -maxdepth 1 -type f -name '*.php' -print0 | sort -z)
required=(
    './tests/migration_test.php'
    './tests/workflow_test.php'
    './tests/filters_test.php'
    './tests/ticket_actions_test.php'
    './tests/cron_test.php'
)
for suite in "${required[@]}"; do
    found=0
    for discovered in "${TESTS[@]}"; do
        if [[ "$discovered" == "$suite" ]]; then
            found=1
            break
        fi
    done
    if (( found == 1 )); then
        printf '[OK] suite v2 incluida: %s\n' "${suite#./}"
        passed=$((passed + 1))
    else
        printf '[FAIL] suite v2 faltante: %s\n' "${suite#./}"
        failed=$((failed + 1))
    fi
done
printf 'suites PHP descubiertas: %d\n' "${#TESTS[@]}"

# --- Cada test PHP ------------------------------------------------------------
echo '-- tests PHP --'
for test in "${TESTS[@]}"; do
    name="${test#./}"
    if "$PHP_BIN" "$test" >"$LOG_DIR/test.out" 2>&1; then
        tail -n 2 "$LOG_DIR/test.out"
        printf '[OK] %s\n' "$name"
        passed=$((passed + 1))
    else
        printf '[FAIL] %s\n' "$name"
        cat "$LOG_DIR/test.out"
        failed=$((failed + 1))
    fi
done

# --- Smoke HTTP ---------------------------------------------------------------
echo '-- smoke HTTP --'
if bash tests/smoke.sh >"$LOG_DIR/smoke.out" 2>&1; then
    tail -n 4 "$LOG_DIR/smoke.out"
    printf '[OK] tests/smoke.sh\n'
    passed=$((passed + 1))
else
    cat "$LOG_DIR/smoke.out"
    printf '[FAIL] tests/smoke.sh\n'
    failed=$((failed + 1))
fi

# --- Resultado ----------------------------------------------------------------
printf '\n=== RESUMEN ===\n'
printf 'OK: %d  FAIL: %d\n' "$passed" "$failed"
if (( failed == 0 )); then
    echo 'SUITE VERDE'
    exit 0
fi
echo 'SUITE CON FALLOS'
exit 1
