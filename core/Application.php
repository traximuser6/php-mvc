<?php

declare(strict_types=1);

namespace Core;

use Core\Http\Kernel;
use Core\Support\Config;
use Core\Support\Env;

/**
 * WHY: Composition root. Loads config/env, builds the Container, registers
 * core bindings, builds the Router + Kernel, loads routes, and dispatches.
 */
class Application
{
    public static string $rootPath = '';
    public static ?Application $instance = null;

    public readonly Container $container;
    public readonly Router $router;
    public readonly Kernel $kernel;

    public function __construct(string $rootPath)
    {
        self::$rootPath = $rootPath;
        self::$instance = $this;

        // Load .env + config.
        Env::load($rootPath . '/.env');
        Config::load($rootPath . '/config');

        // Build container.
        $this->container = new Container();
        $this->registerCoreBindings($rootPath);

        // Router + kernel.
        $this->router = new Router($this->container);
        $this->kernel = new Kernel($this, $this->container);

        $debug = (bool) Config::get('app.debug', false);
        $this->container->instance(\Core\Exceptions\Handler::class, new \Core\Exceptions\Handler(
            $debug,
            $rootPath . '/storage/logs/app.log'
        ));

        $this->kernel->setMiddleware([
            \App\Middleware\CsrfMiddleware::class,
        ]);
    }

    private function registerCoreBindings(string $rootPath): void
    {
        $this->container->instance(Container::class, $this->container);
        $this->container->instance(self::class, $this);
        $this->container->singleton(View::class, fn (): View => new View($rootPath . '/app/Views'));

        // Database
        $this->container->singleton(\Core\Database\Connection::class, fn (): \Core\Database\Connection =>
            \Core\Database\Connection::fromConfig((array) Config::get('database', []))
        );
        $this->container->singleton(\Core\Database\Migrator::class, fn (Container $c): \Core\Database\Migrator =>
            new \Core\Database\Migrator($c->make(\Core\Database\Connection::class), $rootPath . '/database/migrations')
        );
    }

    /** Load route definitions from a file. */
    public function loadRoutes(string $routesFile): void
    {
        if (is_file($routesFile)) {
            $router = $this->router;
            require $routesFile;
        }
    }

    public function runMigrations(): void
    {
        try {
            $migrator = $this->container->make(\Core\Database\Migrator::class);
            $migrator->migrateDev();
        } catch (\Throwable $e) {
            $this->container->make(\Core\Exceptions\Handler::class)->report($e);
        }
    }

    public function handle(Request $request): Response
    {
        return $this->kernel->handle($request);
    }

    public function run(): void
    {
        $request = Request::fromGlobals();
        $response = $this->handle($request);
        $response->send();
    }
}
