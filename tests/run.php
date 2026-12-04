<?php

declare(strict_types=1);

/**
 * Lightweight test runner (no PHPUnit dependency). Run: php tests/run.php
 */

$root = dirname(__DIR__);
if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php';
} else {
    require $root . '/core/autoload.php';
}

use Core\Container;
use Core\Database\Connection;
use Core\Database\QueryBuilder;
use Core\Request;
use Core\Response;
use Core\Router;
use Core\Validation\Validator;

$passed = 0;
$failed = 0;

function check(string $label, bool $condition): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "PASS: {$label}\n";
    } else {
        $failed++;
        echo "FAIL: {$label}\n";
    }
}

// --- Router ---------------------------------------------------------
$router = new Router();
$router->get('/users/{id}', fn () => new Response('ok'), 'users.show');
check('named route registration', $router->route('users.show', ['id' => 5]) === '/users/5');

$request = new Request(method: 'GET', uri: '/users/42');
$resp = $router->dispatch($request);
check('dynamic param dispatch 200', $resp->getStatus() === 200);

$threw404 = false;
try {
    $router->dispatch(new Request(method: 'GET', uri: '/nope'));
} catch (\Core\Exceptions\HttpException $e) {
    $threw404 = $e->statusCode === 404;
}
check('unmatched route 404', $threw404);

// --- QueryBuilder (no DB needed for SQL building) -------------------
$conn = new Connection(driver: 'sqlite', database: ':memory:');
$qb = (new QueryBuilder($conn))->from('users')->select(['id', 'name'])->where('status', '=', 'active')->orderBy('id', 'DESC')->limit(10);
[$sql, $params] = $qb->buildSelect();
check('QB emits bound placeholder', str_contains($sql, 'WHERE') && str_contains($sql, '?'));
check('QB param value bound separately', $params === ['active']);
check('QB does not interpolate value into SQL', ! str_contains($sql, 'active'));
check('QB LIMIT applied', str_contains($sql, 'LIMIT 10'));
check('QB identifier quoting', str_contains($sql, '"id"') || str_contains($sql, '`id`'));

// injection attempt stays a bound param
$qbInj = (new QueryBuilder($conn))->from('users')->where('name', '=', "x' OR 1=1 --");
[$sqlInj, $paramsInj] = $qbInj->buildSelect();
check('SQL injection attempt remains bound', ! str_contains($sqlInj, 'OR 1=1') && in_array("x' OR 1=1 --", $paramsInj, true));

// real sqlite in-memory execution
$conn->pdo()->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT, status TEXT)');
$q = new QueryBuilder($conn);
$q->from('users')->insert(['name' => 'Alice', 'status' => 'active']);
$row = (new QueryBuilder($conn))->from('users')->where('name', '=', 'Alice')->first();
check('QB insert + select roundtrip', $row !== null && $row['name'] === 'Alice');
$count = (new QueryBuilder($conn))->from('users')->count();
check('QB count', $count === 1);
$upd = (new QueryBuilder($conn))->from('users')->where('name', '=', 'Alice')->update(['status' => 'inactive']);
check('QB update', $upd === 1);

// cursor generator
$gen = (new QueryBuilder($conn))->from('users')->cursor();
check('QB cursor is Generator', $gen instanceof \Generator);
$first = null;
foreach ($gen as $r) { $first = $r; break; }
check('QB cursor yields row', $first !== null && $first['name'] === 'Alice');

// --- Container ------------------------------------------------------
$c = new Container();
$c->singleton('greeting', fn () => new \stdClass());
check('container singleton', $c->make('greeting') === $c->make('greeting'));
$c->bind('value', fn () => new \stdClass());
check('container bind (new each time)', $c->make('value') !== $c->make('value'));
check('container autowire Container', $c->make(Container::class) instanceof Container);

// --- Validator ------------------------------------------------------
$v = new Validator(['name' => 'A', 'email' => 'not-an-email'], null);
$ok = $v->validate(['name' => 'required|min:2', 'email' => 'required|email']);
check('validator rejects', ! $ok && ! empty($v->errors()['name']) && ! empty($v->errors()['email']));

$v2 = new Validator(['name' => 'Alice', 'email' => 'alice@example.com'], null);
check('validator accepts', $v2->validate(['name' => 'required|min:2', 'email' => 'required|email']));

// --- Response -------------------------------------------------------
$r = Response::json(['a' => 1], 201);
check('json response status', $r->getStatus() === 201);
check('json content type', str_contains($r->getHeaders()['Content-Type'] ?? '', 'application/json'));
check('json body', $r->getBody() === '{"a":1}');

// --- CSRF / e() escaping --------------------------------------------
check('e() escapes HTML', e('<script>alert(1)</script>') === '&lt;script&gt;alert(1)&lt;/script&gt;');

echo "\n{$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
