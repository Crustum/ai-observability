<?php
declare(strict_types=1);

/**
 * PHP built-in server router for the Playwright e2e suite.
 *
 * Mirrors the Nexus `CakeHttpServer` split: static frontend files are served
 * from the committed `webroot/frontend` build, every other path is dispatched
 * through the Cake stack. Run via the `webServer` entry in
 * `resources/frontend/playwright.config.js`, never by hand:
 *
 *   db_dsn=sqlite:///abs/path/tmp/e2e.sqlite php -S 127.0.0.1:8765 -t webroot tests/e2e-router.php
 *
 * The `db_dsn` environment variable is required and must point at the seeded
 * file database (see `tests/seed-e2e.php`). Schema setup lives in the seed
 * script; this router never touches the schema so seeded rows survive across
 * requests.
 */

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($uri === '/favicon.ico') {
    http_response_code(204);

    return;
}

$assetsPrefix = '/ai-observability-frontend/';

if (str_starts_with($uri, $assetsPrefix)) {
    $base = (string)realpath(__DIR__ . '/../webroot/frontend');
    $candidate = $base . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, substr($uri, strlen($assetsPrefix))), DIRECTORY_SEPARATOR);
    $real = realpath($candidate);

    if ($real !== false && str_starts_with($real, $base) && is_file($real)) {
        $types = [
            'js' => 'application/javascript',
            'mjs' => 'application/javascript',
            'css' => 'text/css',
            'json' => 'application/json',
            'map' => 'application/json',
        ];
        header('Content-Type: ' . ($types[strtolower(pathinfo($real, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
        readfile($real);

        return;
    }

    http_response_code(404);

    return;
}

if ((getenv('db_dsn') ?: '') === '') {
    http_response_code(500);
    header('Content-Type: text/plain');
    echo "e2e router requires the db_dsn environment variable.\n";

    return;
}

// Skip the test-schema load in tests/bootstrap.php: it drops every table and
// would wipe seeded rows on each request. Schema setup belongs to seed-e2e.php.
$GLOBALS['__PHPUNIT_BOOTSTRAP'] = true;

require __DIR__ . '/bootstrap.php';

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Server;
use Cake\Http\ServerRequestFactory;
use Cake\Routing\Router;
use TestApp\Application;

// php -S reports PHP_SELF as the request path, which makes Cake detect a
// bogus base directory and strip it before routing. Pin an empty base:
// the e2e server always runs at the domain root.
Configure::write('App.base', '');

$tables = ConnectionManager::get('test')->getSchemaCollection()->listTables();

if (!in_array('ai_observatory_traces', $tables, true)) {
    http_response_code(500);
    header('Content-Type: text/plain');
    echo "e2e database has no schema. Run: php tests/seed-e2e.php\n";

    return;
}

// Same as the test harness: fresh route collection per process, routes are
// (re)connected by the RoutingMiddleware on every request.
Router::reload();

$server = new Server(new Application(CONFIG));
$response = $server->run(ServerRequestFactory::fromGlobals());

if (getenv('E2E_DEBUG') !== false && getenv('E2E_DEBUG') !== '') {
    error_log(sprintf('e2e %d %s', $response->getStatusCode(), $_SERVER['REQUEST_URI'] ?? '?'));
}

$server->emit($response);
