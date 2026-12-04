# MiniMVC

A **teaching-grade but production-shaped** custom MVC framework in **vanilla PHP 8.2+**, built
from scratch with **zero external packages**. Every architectural concept is visible, isolated,
and readable: front controller, PSR-4 autoloading, PSR-11-style DI container, onion-model
middleware, immutable Request/Response, router with `{param}` segments + named routes + groups,
plain-PHP views with layouts + XSS escaping, PDO prepared-statement query builder + active-record
models + migrations, validation, CSRF, sessions/flash, and central exception handling.

---

## Quick start

```bash
composer dump-autoload          # or rely on core/autoload.php fallback
cp .env.example .env            # optional; defaults work with SQLite
php -S localhost:8000 -t public # open http://localhost:8000
php tests/run.php               # lightweight test suite
```

Default driver is **SQLite** (`storage/database.sqlite`) — zero setup. The `users` migration
runs automatically on first boot in non-production. Switch to MySQL/PostgreSQL via `.env`
(`DB_DRIVER=mysql`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_PORT`).

---

## Architecture (request lifecycle)

```
                       +-------------------------------------------+
   HTTP Request        |  public/index.php  (single front controller)|
   ------------->       |  load autoloader, .env, config            |
                       |  new Core\Application(root)               |
                       |  loadRoutes(routes/web.php)               |
                       |  runMigrations (dev)                      |
                       |  $app->run()                              |
                       +----------------------+--------------------+
                                              |
                                              v
                       +-------------------------------------------+
                       |  Core\Request::fromGlobals()              |   reads superglobals ONCE
                       |  (method, uri, query, body, headers...)    |
                       +----------------------+--------------------+
                                              |
                                              v
                       +-------------------------------------------+
                       |  Core\Http\Kernel::handle($request)       |
                       |  builds Core\Http\Pipeline                |
                       +----------------------+--------------------+
                                              |
              onion middleware (array_reduce) |
            +-------------------------------+ |
            | global + route middleware     | v
            |   CsrfMiddleware              | +---> short-circuit Response
            |   AuthMiddleware              |      (no $next call)
            +-----------------+-------------+
                              |
                              v
                       +-------------------------------------------+
                       |  Core\Router::dispatch($request)          |
                       |  match method + uri -> {params}           |
                       |  resolve action (closure|Controller@m)    |
                       |  DI: Container autowires controller ctor   |
                       |  + method params (Request, route params)  |
                       +----------------------+--------------------+
                                              |
                                              v
                       +-------------------------------------------+
                       |  App\Controllers\*  (return Core\Response)|
                       |  view() -> Core\View ; json() ; redirect()|
                       +----------------------+--------------------+
                                              |
                                              v
                       +-------------------------------------------+
                       |  Core\Response::send()  (headers + body)  |
                       +-------------------------------------------+

   Any Throwable -> Core\Exceptions\Handler
       - maps HttpException to status; 404 for missing routes
       - dev: WHOOPS-style trace page ; prod: generic page
       - appends to storage/logs/app.log
```

---

## Layering & responsibilities

| Layer            | Directory                     | Responsibility                                            |
|------------------|-------------------------------|-----------------------------------------------------------|
| Front controller | `public/`                     | Only place output is sent; bootstraps kernel.             |
| Core framework   | `core/`                       | Router, Container, Pipeline, Request/Response, View, DB.  |
| Application      | `app/`                        | Your controllers, models, middleware, views.             |
| Configuration    | `config/` + `.env`            | Immutable settings; env parsed with no package.          |
| Routes           | `routes/web.php`              | Route table.                                              |
| Views            | `app/Views/`                  | Plain PHP templates + layout; `e()` escaping.            |
| Database         | `core/Database/`              | PDO Connection, QueryBuilder, Migrator.                  |
| Migrations       | `database/migrations/`        | `up()`/`down()` callables.                                |
| Tests            | `tests/`                      | Lightweight assertions.                                  |

---

## Dependency Injection (Core\Container)

- `bind(id, fn)` transient; `singleton(id, fn)` shared; `instance(id, obj)`.
- `make(Class)` / `get(Class)` **autowires** via `ReflectionClass`: constructor
  dependencies that are class types are resolved recursively; scalars fall back
  to defaults; bound ids win.
- Controllers are built by the container; constructor injection just works:

```php
final class UserController extends Core\Controller
{
    public function __construct(private readonly Core\Database\Connection $db) {}
}
```

---

## Routing (Core\Router)

```php
$router->get('/', [HomeController::class, 'index'], 'home');
$router->get('/users/{id}', [UserController::class, 'show'], 'users.show');
$router->post('/users', [UserController::class, 'store'], 'users.store');
$router->put('/users/{id}', ...); $router->patch(...); $router->delete(...);

$router->group(['prefix' => '/admin', 'middleware' => [AuthMiddleware::class]], function ($r) {
    $r->get('/dashboard', [AuthController::class, 'dashboard'], 'admin.dashboard');
});

$url = $router->route('users.show', ['id' => 5]); // /users/5
```

Actions: closure, `Controller::class` (invokable), `[Controller::class, 'method']`, or
`'Controller@method'`. Method params are injected: `Request`, named `{params}` (cast to int/float),
class dependencies, or defaults. HTML method spoofing supported (`_method=PUT`).

---

## Middleware (onion model)

```php
final class MyMiddleware
{
    public function handle(Core\Request $request, Closure $next): Core\Response
    {
        // before...
        $response = $next($request);
        // after...
        return $response; // or return early to short-circuit
    }
}
```

Global middleware is registered in `Core\Application`; per-route/per-group via `middleware`.
The pipeline is `array_reduce(array_reverse(...))`. **CsrfMiddleware** protects all
POST/PUT/PATCH/DELETE (419 on token mismatch); **AuthMiddleware** guards authenticated routes.

---

## Database (Core\Database)

- `Connection` lazy PDO factory; `PDO::ERRMODE_EXCEPTION`, `FETCH_ASSOC`,
  `ATTR_EMULATE_PREPARES=false`. Drivers: **mysql**, **pgsql**, **sqlite**. Identifier quoting
  per driver. `withTransaction`-style helpers available.
- `QueryBuilder`: `select`, `where`, `orWhere`, `whereIn`, `whereNotIn`, `whereNull`,
  `whereNotNull`, `whereLike`, `join`/`leftJoin`, `orderBy`, `groupBy`, `limit`, `offset`,
  `get`, `first`, `count`, `exists`, `value`, `insert`, `insertAndGetId`, `update`, `delete`.
  **Prepared statements only; values are always bound, never interpolated.** Identifiers are quoted.
- `Model` (active record): `find`, `all`, `create`, `update`, `destroy`, `query`, `cursor`,
  `chunk`. See `app/Models/User.php`.
- `Migrator`: `migrations` table; ordered `up()`/`down()`; `migrate()`, `rollback()`.

---

## Memory & data-efficiency

For large datasets, **avoid loading full tables into arrays**:

- **Generators (`cursor()`)**: `QueryBuilder::cursor()` / `Model::cursor()` `yield` one row at a
  time over a `PDOStatement`. Peak memory ≈ one row, not N rows. The statement is closed in
  `finally`. (Do not interleave other queries on the same connection while streaming.)
- **`chunk(size, fn)`**: processes `LIMIT/OFFSET` batches; restores original limit/offset.
  Simple, but **OFFSET cost grows** on huge tables.
- **`chunkById(size, fn, 'id')`**: **keyset/seek pagination** (`WHERE id > lastId`). Preferred
  for very large tables; stable under inserts; no growing OFFSET.
- **Unbuffered reads**: cursor paths stream; explicit `closeCursor()`.
- **Fetch only needed columns** (`select([...])`), **no N+1** (use `join`), prefer `count()`
  over `count(fetchAll())`.
- **Batch inserts**: build multi-row statements; wrap bulk ops in a transaction.
- **Don't load whole files**: stream where sensible.
- Add a short comment above memory-critical methods (see `cursor`, `chunk`, `chunkById`).

### Error logging without blocking I/O

`Core\Exceptions\Handler::report()` appends a single formatted entry to
`storage/logs/app.log` (`FILE_APPEND | LOCK_EX`) inside `try/catch`; logging can never break
request handling, and no output is emitted before `Response::send()`. In production, ship logs
to an external sink; keep `APP_DEBUG=false` so no stack traces leak.

---

## Security

- **SQL injection**: PDO prepared statements only; bound params; quoted identifiers; no string
  interpolation of values anywhere.
- **XSS**: `e()` (`htmlspecialchars(ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8')`) on all output;
  `Content-Type` headers; JSON with `JSON_UNESCAPED_*`.
- **CSRF**: session token + `hash_equals`, verified for non-safe methods.
- **Passwords**: `password_hash` / `password_verify` (`PASSWORD_DEFAULT`).
- **Sessions**: `use_strict_mode`, `use_only_cookies`, `httponly`, `samesite=Lax`, regenerate
  id on login, clear + destroy on logout.
- **Central error handling**: no PHP warnings leak; prod returns generic pages.
- **Auth middleware** short-circuits unauthenticated requests.

---

## PSR alignment

- **PSR-4** autoloading (`App\`→`app/`, `Core\`→`core/`) + zero-dependency fallback autoloader.
- **PSR-7-ish** `Request`/`Response`; **PSR-11-ish** `Container::get/has`; **PSR-15-ish**
  onion middleware. No external packages required.

---

## Seed routes

| Method | URI                | Handler                         | Notes                                  |
|--------|--------------------|---------------------------------|----------------------------------------|
| GET    | `/`                | `HomeController@index`          | welcome view                           |
| GET    | `/users`           | `UserController@index`          | list; JSON via `Accept: application/json`|
| GET    | `/users/create`    | `UserController@create`         | form + CSRF token                      |
| GET    | `/users/{id}`      | `UserController@show`           | 404 `HttpException` if missing         |
| POST   | `/users`           | `UserController@store`          | validate -> create -> flash -> redirect|
| POST   | `/login`           | `AuthController@login`          | session auth demo                      |
| POST   | `/logout`          | `AuthController@logout`         | clear session                          |
| GET    | `/admin/dashboard` | `AuthController@dashboard`      | `AuthMiddleware` protected             |

---

## Tests

`php tests/run.php` — lightweight assertions for router, query builder (SQL + injection +
cursor + roundtrip), container, validator, response, escaping. No PHPUnit required.

---

## Memory / performance checklist

- single shared `PDO`; no per-request reconnects; lazy connect
- prepared statements; no SQL interpolation
- generators + `cursor()` + `chunk()` + `chunkById()` for large result sets
- minimal object instantiation; reused container singletons; stateless pipelines
- `Content-Length` on responses; no output buffering leaks; `ob_get_clean()`
- non-blocking appended error logging
