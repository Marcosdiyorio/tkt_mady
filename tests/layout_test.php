<?php
/**
 * Test CLI del layout compartido (WP-12b).
 * Uso: docker compose exec -T web php tests/layout_test.php
 * Sale 0 si todo está OK, 1 si hay fallas.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../inc/auth.php';

if (!function_exists('layout_check')) {
    function layout_check(string $label, bool $ok, string $detail = ''): void
    {
        echo ($ok ? 'OK   ' : 'FAIL ') . $label
            . ($detail !== '' && !$ok ? ' -> ' . $detail : '') . PHP_EOL;
        $GLOBALS['layout_passed'] += $ok ? 1 : 0;
        $GLOBALS['layout_failed'] += $ok ? 0 : 1;
    }
}

$GLOBALS['layout_passed'] = 0;
$GLOBALS['layout_failed'] = 0;

/** Captura cualquier warning/notice emitido durante el test. */
$layoutWarnings = [];
set_error_handler(static function (int $severity, string $message) use (&$layoutWarnings): bool {
    if ((error_reporting() & $severity) === 0) {
        return false;
    }
    $layoutWarnings[] = $message;

    return true;
});

if (!function_exists('render_layout')) {
    /** Renderiza header + footer con la sesión del usuario indicada. */
    function render_layout(int $userId, string $title, string $nav): string
    {
        $_SESSION['user_id'] = $userId;
        $_SESSION['_last_activity'] = time();

        // Sin $pageCss / $pageJs: también se verifican los valores por defecto.
        $pageTitle = $title;
        $activeNav = $nav;

        ob_start();
        include __DIR__ . '/../inc/layout_header.php';
        include __DIR__ . '/../inc/layout_footer.php';
        $html = ob_get_clean();

        return is_string($html) ? $html : '';
    }
}

if (!function_exists('layout_nav_html')) {
    function layout_nav_html(string $html): string
    {
        return preg_match('~<nav class="tabs"[^>]*>(.*?)</nav>~s', $html, $matches) === 1
            ? $matches[1]
            : '';
    }
}

if (!function_exists('layout_link_count')) {
    function layout_link_count(string $nav): int
    {
        return (int) preg_match_all('/<a\s/i', $nav);
    }
}

// --- Sesión y render (admin) -------------------------------------------------
$adminHtml = render_layout(1, 'Panel <b>&" admin', 'dashboard');

layout_check('doctype, lang es y data-palette', str_contains($adminHtml, '<!doctype html>')
    && preg_match('/<html lang="es" data-theme="light" data-palette="(?:verde|azul|sepia|mady)">/', $adminHtml) === 1);
layout_check('marca tkt Mady', str_contains($adminHtml, '<div class="brand"')
    && str_contains($adminHtml, 'tkt Mady'));
layout_check('título con título escapado', str_contains(
    $adminHtml,
    '<title>Panel &lt;b&gt;&amp;&quot; admin · tkt Mady</title>'
));
layout_check('meta viewport', str_contains($adminHtml, 'name="viewport"'));

$csrfMeta = preg_match('/<meta name="csrf-token" content="([0-9a-f]{64})">/', $adminHtml, $metaMatch);
layout_check('meta CSRF', $csrfMeta === 1 && $metaMatch[1] === csrf_token());

layout_check('tema inline antes del CSS', strpos($adminHtml, '<script>') !== false
    && strpos($adminHtml, 'rel="stylesheet"') !== false
    && strpos($adminHtml, '<script>') < strpos($adminHtml, 'rel="stylesheet"'));
layout_check('link a style.css', preg_match('/href="assets\/css\/style\.css(?:\?v=[^"]*)?"/', $adminHtml) === 1);
layout_check('toggle de tema', str_contains($adminHtml, 'id="themeToggle"'));

layout_check('form logout POST', preg_match(
    '/<form[^>]*method="post"[^>]*action="logout\.php"/i',
    $adminHtml
) === 1);
layout_check('logout con CSRF', preg_match(
    '/<form[^>]*action="logout\.php"[^>]*>.*?name="_csrf".*?<\/form>/s',
    $adminHtml
) === 1);
layout_check('botón Salir', str_contains($adminHtml, '>Salir</button>'));
layout_check('usuario y rol en header', str_contains($adminHtml, '<b>admin</b>')
    && str_contains($adminHtml, '>admin</span>'));
layout_check('avatar con inicial', str_contains($adminHtml, '<div class="avatar" aria-hidden="true">A</div>'));

$adminNav = layout_nav_html($adminHtml);
layout_check('admin: 4 tabs', layout_link_count($adminNav) === 4, 'obtenidos ' . layout_link_count($adminNav));
layout_check('admin: tab de administración', str_contains($adminNav, 'carga_completa.php')
    && !str_contains($adminNav, 'configuracion.php'));
layout_check('tabs sin disabled', !str_contains($adminNav, 'disabled'));
layout_check('admin: tab dashboard activo', preg_match(
    '/<a class="active"[^>]*href="dashboard\.php"/',
    $adminNav
) === 1);

// --- Sesión y render (viewer, con un flash) ---------------------------------
flash('error', 'Falla de prueba & <b>');
$viewerHtml = render_layout(2, 'Panel viewer', 'carga_rapida');

$viewerNav = layout_nav_html($viewerHtml);
layout_check('viewer: 3 tabs', layout_link_count($viewerNav) === 3, 'obtenidos ' . layout_link_count($viewerNav));
layout_check('viewer: sin tabs admin', !str_contains($viewerNav, 'carga_completa.php')
    && !str_contains($viewerNav, 'configuracion.php'));
layout_check('viewer: tab carga rápida activo', preg_match(
    '/<a class="active"[^>]*href="carga_rapida\.php"/',
    $viewerNav
) === 1);
layout_check('viewer: usuario y rol', str_contains($viewerHtml, '<b>viewer</b>')
    && str_contains($viewerHtml, '>viewer</span>'));
layout_check('flash con tipo y escapado', str_contains(
    $viewerHtml,
    '<div class="flash flash-error" role="status">Falla de prueba &amp; &lt;b&gt;</div>'
));
layout_check('flash consumido', !str_contains(
    render_layout(2, 'Sin flash', 'dashboard'),
    '<div class="flash flash-error"'
));

// --- Footer ------------------------------------------------------------------
layout_check('toast en footer', str_contains($adminHtml, '<div class="toast" id="toast"'));
layout_check('app.js en footer', preg_match('/<script src="assets\/js\/app\.js(?:\?v=[^"]*)?"><\/script>/', $adminHtml) === 1);
layout_check('cierre de main y html', str_contains($adminHtml, '</main>')
    && str_contains($adminHtml, '</body>')
    && str_contains($adminHtml, '</html>'));

restore_error_handler();
layout_check('sin warnings/notices', $layoutWarnings === [], implode(' | ', $layoutWarnings));

echo PHP_EOL . 'Resultado: ' . $GLOBALS['layout_passed'] . ' OK, '
    . $GLOBALS['layout_failed'] . ' FAIL' . PHP_EOL;

exit($GLOBALS['layout_failed'] === 0 ? 0 : 1);
