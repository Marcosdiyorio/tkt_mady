#!/usr/bin/env bash
# tkt Mady — smoke integral HTTP (WP-51 / WP-76a v2).
# Uso (dentro del contenedor): bash tests/smoke.sh
# Uso (host): SMOKE_BASE_URL=http://127.0.0.1:8090 bash tests/smoke.sh
#
# Usa curl con cookie jars temporales y lee los conteos esperados desde la DB
# con php -r/PDO (dinámicos: CSV 752 + altas locales 755). No crea tickets:
# sólo hace login, lee páginas/exportaciones y cierra las sesiones al final.
# Limpia todos sus temporales con un trap. No depende de la key de Groq.
set -uo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

TMP_DIR="$(mktemp -d "${TMPDIR:-/tmp}/tktmady-smoke.XXXXXX")"
trap 'rm -rf "$TMP_DIR"' EXIT

pass=0
fail=0

ok() {
    printf 'OK   %s\n' "$1"
    pass=$((pass + 1))
}

ko() {
    printf 'FAIL %s%s\n' "$1" "${2:+ -> $2}"
    fail=$((fail + 1))
}

assert_eq() {
    local label="$1" expected="$2" actual="$3"
    if [[ "$actual" == "$expected" ]]; then
        ok "$label"
    else
        ko "$label" "esperado='$expected' obtenido='$actual'"
    fi
}

header_has() {
    grep -qiE "$2" "$1"
}

# http METODO URL BODYFILE HEADERFILE [JAR] [args extra de curl...]
# Imprime el código HTTP; el cuerpo y las cabeceras van a archivos separados.
http() {
    local method="$1" url="$2" body="$3" headers="$4" jar="${5-}"
    shift 5
    local -a args=(-sS -X "$method" -o "$body" -D "$headers" -w '%{http_code}')
    args+=(--max-time 30 --noproxy '*')
    if [[ -n "$jar" ]]; then
        args+=(-b "$jar" -c "$jar")
    fi
    args+=("$@")
    local code
    code="$(curl "${args[@]}" "$url" 2>>"$TMP_DIR/curl.err")" || code='000'
    printf '%s' "$code"
}

csrf_from_page() {
    grep -oE 'name="_csrf" value="[a-f0-9]{64}"' "$1" 2>/dev/null \
        | head -1 \
        | sed -E 's/.*value="([a-f0-9]+)".*/\1/'
}

csrf_from_meta() {
    grep -oE 'name="csrf-token" content="[a-f0-9]{64}"' "$1" 2>/dev/null \
        | head -1 \
        | sed -E 's/.*content="([a-f0-9]+)".*/\1/'
}

# --- Conteos dinámicos desde la DB (dentro del contenedor) -------------------
cat > "$TMP_DIR/db_value.php" <<'PHP'
<?php
$dsn = sprintf(
    'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
    getenv('DB_HOST') ?: 'db',
    getenv('DB_PORT') ?: '3306',
    getenv('DB_NAME') ?: 'tkt_mady'
);
try {
    $pdo = new PDO($dsn, getenv('DB_USER') ?: 'tkt', getenv('DB_PASSWORD') ?: 'tktpass', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    echo (string) $pdo->query($argv[1])->fetchColumn();
} catch (Throwable $e) {
    fwrite(STDERR, 'DB');
    exit(1);
}
PHP

db_value() {
    php "$TMP_DIR/db_value.php" "$1" 2>/dev/null
}

TOTAL="$(db_value 'SELECT COUNT(*) FROM tickets')"
ABIERTOS="$(db_value "SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id=t.estado_id WHERE e.es_final=0")"
CERRADOS="$(db_value "SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id=t.estado_id WHERE e.nombre='Cerrado'")"
FINALIZADOS="$(db_value "SELECT COUNT(*) FROM tickets t JOIN estados e ON e.id=t.estado_id WHERE e.es_final=1")"

if [[ ! "$TOTAL" =~ ^[0-9]+$ || ! "$ABIERTOS" =~ ^[0-9]+$ \
    || ! "$CERRADOS" =~ ^[0-9]+$ || ! "$FINALIZADOS" =~ ^[0-9]+$ ]] \
    || (( TOTAL < 752 || CERRADOS < 749 || ABIERTOS < 3 )); then
    ko "conteos dinámicos de la DB" \
        "tickets='$TOTAL' abiertos='$ABIERTOS' cerrados='$CERRADOS' finalizados='$FINALIZADOS'"
    printf '\nResumen: %d OK, %d FAIL\n' "$pass" "$fail"
    exit 1
fi
ok "conteos dinámicos de la DB ($TOTAL / $ABIERTOS abiertos / $CERRADOS cerrados)"

# Extrae el total del encabezado de tickets.php.
tickets_total() {
    sed -nE 's/.*<h3>Tickets <span class="muted">· ([0-9.]+)<\/span><\/h3>.*/\1/p' "$1" \
        | head -1
}

# --- Descubrir la base URL ----------------------------------------------------
BASE_URL="${SMOKE_BASE_URL:-}"
if [[ -z "$BASE_URL" ]]; then
    for candidate in "http://127.0.0.1" "http://localhost" "${TKT_URL:-}" "http://127.0.0.1:8090"; do
        [[ -z "$candidate" ]] && continue
        code="$(http GET "${candidate%/}/index.php" "$TMP_DIR/probe.html" "$TMP_DIR/probe.h" "")"
        if [[ "$code" == "200" ]]; then
            BASE_URL="${candidate%/}"
            break
        fi
    done
fi
if [[ -z "$BASE_URL" ]]; then
    ko "servidor web alcanzable" "ningún candidato respondió 200 en /index.php"
    printf '\nResumen: %d OK, %d FAIL\n' "$pass" "$fail"
    exit 1
fi
ok "servidor web alcanzable ($BASE_URL)"

ADMIN_JAR="$TMP_DIR/admin.cookies"
VIEWER_JAR="$TMP_DIR/viewer.cookies"

# --- 1. GET / ----------------------------------------------------------------
code="$(http GET "$BASE_URL/" "$TMP_DIR/root.html" "$TMP_DIR/root.h" "")"
assert_eq "GET / -> 200" 200 "$code"

# --- 2/4. Login con CSRF -----------------------------------------------------
login() {
    local user="$1" password="$2" jar="$3" tag="$4" code csrf
    rm -f "$jar"
    code="$(http GET "$BASE_URL/index.php" "$TMP_DIR/${tag}_login.html" "$TMP_DIR/${tag}_login.h" "$jar")"
    assert_eq "GET /index.php ($tag) -> 200" 200 "$code"
    csrf="$(csrf_from_page "$TMP_DIR/${tag}_login.html")"
    if [[ ${#csrf} -ne 64 ]]; then
        ko "CSRF del login ($tag)" "no se obtuvo token de 64 hex"
        return 1
    fi
    ok "CSRF del login ($tag)"
    code="$(http POST "$BASE_URL/api/auth.php" \
        "$TMP_DIR/${tag}_auth.html" "$TMP_DIR/${tag}_auth.h" "$jar" \
        --data-urlencode "username=$user" \
        --data-urlencode "password=$password" \
        --data-urlencode "_csrf=$csrf")"
    assert_eq "POST /api/auth.php ($tag) -> 303" 303 "$code"
    if header_has "$TMP_DIR/${tag}_auth.h" '^Location:[[:space:]]*/dashboard\.php'; then
        ok "redirect del login ($tag) a /dashboard.php"
    else
        ko "redirect del login ($tag) a /dashboard.php" \
            "$(grep -i '^Location:' "$TMP_DIR/${tag}_auth.h" | head -1)"
    fi
}

login 'admin' 'admin123' "$ADMIN_JAR" 'admin'

# --- 3. Dashboard v2: KPI Finalizados, sin tabla ni export -------------------
code="$(http GET "$BASE_URL/dashboard.php" "$TMP_DIR/admin_dashboard.html" \
    "$TMP_DIR/admin_dashboard.h" "$ADMIN_JAR")"
assert_eq "dashboard admin -> 200" 200 "$code"

finalizados_html="$(tr -d '\n' < "$TMP_DIR/admin_dashboard.html" \
    | sed -nE 's/.*Finalizados<\/div>[[:space:]]*<div class="value kpi-ok">([0-9.]+).*/\1/p' \
    | head -1)"
assert_eq "dashboard KPI Finalizados = $FINALIZADOS" "$FINALIZADOS" "$finalizados_html"

if grep -qiE '<table|id="ticketTable"' "$TMP_DIR/admin_dashboard.html"; then
    ko "dashboard sin tabla de tickets" "se encontró una tabla"
else
    ok "dashboard sin tabla de tickets"
fi

if grep -qi 'Exportar' "$TMP_DIR/admin_dashboard.html"; then
    ko "dashboard sin botón Exportar" "cadena 'Exportar' presente"
else
    ok "dashboard sin botón Exportar"
fi

code="$(http GET "$BASE_URL/carga_rapida.php" "$TMP_DIR/quick.html" \
    "$TMP_DIR/quick.h" "$ADMIN_JAR")"
assert_eq "carga_rapida.php admin -> 200" 200 "$code"
if grep -qiE 'api_key|modelo' "$TMP_DIR/quick.html"; then
    ko "carga_rapida.php sin api_key/modelo" "cadena prohibida presente"
else
    ok "carga_rapida.php sin api_key/modelo"
fi

code="$(http GET "$BASE_URL/carga_completa.php" "$TMP_DIR/full.html" \
    "$TMP_DIR/full.h" "$ADMIN_JAR")"
assert_eq "carga_completa.php admin -> 200" 200 "$code"

for tab in ia catalogos usuarios; do
    code="$(http GET "$BASE_URL/configuracion.php?tab=$tab" \
        "$TMP_DIR/config_$tab.html" "$TMP_DIR/config_$tab.h" "$ADMIN_JAR")"
    assert_eq "configuracion.php?tab=$tab admin -> 200" 200 "$code"
done

# --- 4. Tickets v2: tabs, modal, total y pestañas ----------------------------
code="$(http GET "$BASE_URL/tickets.php" "$TMP_DIR/admin_tickets.html" \
    "$TMP_DIR/admin_tickets.h" "$ADMIN_JAR")"
assert_eq "tickets.php admin -> 200" 200 "$code"
if grep -q 'class="tickets-tabs' "$TMP_DIR/admin_tickets.html" \
    && grep -q 'id="ticketModal"' "$TMP_DIR/admin_tickets.html"; then
    ok "tickets.php con tabs y #ticketModal"
else
    ko "tickets.php con tabs y #ticketModal" "marcadores no encontrados"
fi
assert_eq "tickets.php total = $TOTAL" "$TOTAL" "$(tickets_total "$TMP_DIR/admin_tickets.html")"

code="$(http GET "$BASE_URL/tickets.php?tab=abiertos" "$TMP_DIR/tickets_abiertos.html" \
    "$TMP_DIR/tickets_abiertos.h" "$ADMIN_JAR")"
assert_eq "tickets.php?tab=abiertos -> 200" 200 "$code"
assert_eq "tab=abiertos = $ABIERTOS" "$ABIERTOS" "$(tickets_total "$TMP_DIR/tickets_abiertos.html")"

code="$(http GET "$BASE_URL/tickets.php?tab=cerrados" "$TMP_DIR/tickets_cerrados.html" \
    "$TMP_DIR/tickets_cerrados.h" "$ADMIN_JAR")"
assert_eq "tickets.php?tab=cerrados -> 200" 200 "$code"
assert_eq "tab=cerrados = $CERRADOS" "$CERRADOS" "$(tickets_total "$TMP_DIR/tickets_cerrados.html")"

# --- 5. Viewer: dashboard y Tickets permitidos; pantallas admin denegadas ----
login 'viewer' 'viewer123' "$VIEWER_JAR" 'viewer'

code="$(http GET "$BASE_URL/dashboard.php" "$TMP_DIR/viewer_dashboard.html" \
    "$TMP_DIR/viewer_dashboard.h" "$VIEWER_JAR")"
assert_eq "dashboard viewer -> 200" 200 "$code"

code="$(http GET "$BASE_URL/tickets.php" "$TMP_DIR/viewer_tickets.html" \
    "$TMP_DIR/viewer_tickets.h" "$VIEWER_JAR")"
assert_eq "tickets.php viewer -> 200" 200 "$code"
if grep -q 'class="tickets-tabs' "$TMP_DIR/viewer_tickets.html" \
    && grep -q 'id="ticketModal"' "$TMP_DIR/viewer_tickets.html"; then
    ok "tickets.php viewer con tabs y #ticketModal"
else
    ko "tickets.php viewer con tabs y #ticketModal" "marcadores no encontrados"
fi

code="$(http GET "$BASE_URL/carga_completa.php" "$TMP_DIR/viewer_full.html" \
    "$TMP_DIR/viewer_full.h" "$VIEWER_JAR")"
assert_eq "carga_completa.php viewer -> 403" 403 "$code"

code="$(http GET "$BASE_URL/configuracion.php?tab=ia" "$TMP_DIR/viewer_config.html" \
    "$TMP_DIR/viewer_config.h" "$VIEWER_JAR")"
assert_eq "configuracion.php?tab=ia viewer -> 403" 403 "$code"

# --- 6. Exportaciones ---------------------------------------------------------
code="$(http GET "$BASE_URL/export.php" "$TMP_DIR/export.xlsx" \
    "$TMP_DIR/export.h" "$ADMIN_JAR")"
assert_eq "export.php xlsx -> 200" 200 "$code"
if header_has "$TMP_DIR/export.h" \
    '^Content-Type:[[:space:]]*(application/vnd\.openxmlformats-officedocument\.spreadsheetml\.sheet|application/zip)'; then
    ok "Content-Type de Excel/ZIP en XLSX"
else
    ko "Content-Type de Excel/ZIP en XLSX" \
        "$(grep -i '^Content-Type:' "$TMP_DIR/export.h" | head -1)"
fi
if [[ "$(head -c 2 "$TMP_DIR/export.xlsx" 2>/dev/null)" == 'PK' ]]; then
    ok "firma ZIP (PK) del XLSX"
else
    ko "firma ZIP (PK) del XLSX"
fi

code="$(http GET "$BASE_URL/export.php?formato=csv" "$TMP_DIR/export.csv" \
    "$TMP_DIR/export_csv.h" "$ADMIN_JAR")"
assert_eq "export.php?formato=csv -> 200" 200 "$code"
if header_has "$TMP_DIR/export_csv.h" '^Content-Type:[[:space:]]*text/csv'; then
    ok "Content-Type text/csv"
else
    ko "Content-Type text/csv" \
        "$(grep -i '^Content-Type:' "$TMP_DIR/export_csv.h" | head -1)"
fi
bom="$(od -An -tx1 -N3 "$TMP_DIR/export.csv" 2>/dev/null | tr -d ' \n')"
assert_eq "BOM UTF-8 al inicio del CSV" 'efbbbf' "$bom"
columns="$(awk -F';' 'NR == 1 { print NF; exit }' "$TMP_DIR/export.csv" 2>/dev/null)"
assert_eq "separador ; en el CSV (19 columnas)" 19 "$columns"

# --- 7. Acceso sin sesión -----------------------------------------------------
code="$(http GET "$BASE_URL/export.php" "$TMP_DIR/anon_export.html" \
    "$TMP_DIR/anon_export.h" "")"
assert_eq "export.php sin sesión -> 302" 302 "$code"
if header_has "$TMP_DIR/anon_export.h" '^Location:.*index\.php'; then
    ok "export.php sin sesión redirige a login"
else
    ko "export.php sin sesión redirige a login"
fi

code="$(http POST "$BASE_URL/api/quick_ticket.php" "$TMP_DIR/anon_quick.json" \
    "$TMP_DIR/anon_quick.h" "" \
    -H 'Content-Type: application/json' --data '{}')"
assert_eq "api/quick_ticket.php sin sesión -> 401" 401 "$code"

code="$(http GET "$BASE_URL/api/ticket_detail.php?id=T0750" \
    "$TMP_DIR/anon_detail.json" "$TMP_DIR/anon_detail.h" "")"
assert_eq "api/ticket_detail.php sin sesión -> 401" 401 "$code"

# --- 8. .htaccess bloquea archivos internos -----------------------------------
for path in /docs/mockups/dashboard.html /tickets_final.csv \
    /inc/config.example.php /tests/health.php /storage/logs/app.log \
    /cron/auto_close_tickets.php; do
    code="$(http GET "$BASE_URL$path" "$TMP_DIR/denied.html" "$TMP_DIR/denied.h" "")"
    assert_eq ".htaccess bloquea $path -> 403" 403 "$code"
done

# --- 9. Sin claves de Groq en el árbol versionado -----------------------------
# El patrón se arma en dos partes para que el propio script no contenga la
# cadena buscada (evita un falso positivo al scanning).
SECRET_PATTERN="$(printf '%s%s' 'g' 'sk_')[A-Za-z0-9]{20,}"
secret_hits="$(grep -R -n -I -E \
    --exclude-dir=.git \
    --exclude-dir='inferencia de datos' \
    --exclude-dir=storage \
    --exclude-dir=vendor \
    --exclude-dir=node_modules \
    --exclude='tickets_final.csv' \
    --exclude='.env' \
    --exclude='*.log' \
    "$SECRET_PATTERN" . 2>/dev/null || true)"
if [[ -z "$secret_hits" ]]; then
    ok "sin claves de Groq en el árbol versionado"
else
    ko "sin claves de Groq en el árbol versionado" \
        "$(printf '%s\n' "$secret_hits" | head -3 | tr '\n' ' ')"
fi

# --- 10. Limpieza: cerrar sesiones y borrar cookies/temporales ---------------
logout() {
    local jar="$1" page="$2" tag="$3" code token
    [[ -s "$jar" ]] || return 0
    token="$(csrf_from_meta "$page")"
    if [[ ${#token} -ne 64 ]]; then
        ko "logout ($tag): token CSRF" "no disponible"
        return 0
    fi
    code="$(http POST "$BASE_URL/logout.php" "$TMP_DIR/${tag}_logout.html" \
        "$TMP_DIR/${tag}_logout.h" "$jar" --data-urlencode "_csrf=$token")"
    if [[ "$code" == "303" ]]; then
        ok "logout ($tag) -> 303"
    else
        ko "logout ($tag) -> 303" "status=$code"
    fi
    rm -f "$jar"
}

logout "$ADMIN_JAR" "$TMP_DIR/admin_dashboard.html" 'admin'
logout "$VIEWER_JAR" "$TMP_DIR/viewer_dashboard.html" 'viewer'
rm -f "$TMP_DIR"/*.cookies

printf '\nResumen: %d OK, %d FAIL\n' "$pass" "$fail"
if (( fail == 0 )); then
    exit 0
fi
exit 1
