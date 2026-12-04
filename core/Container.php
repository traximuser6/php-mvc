<?php

declare(strict_types=1);

namespace Core;

use Closure;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;

/**
 * WHY: Dependency Injection container. Maps ids to factories, supports
 * bind (transient) vs singleton (shared), instances, and reflection
 * autowiring so controllers receive their constructor dependencies.
 * PSR-11 compatible shape (get/has) without requiring external packages.
 */
final class Container
{
    /** @var array<string, array{factory: Closure(self): mixed, shared: bool}> */
    private array $bindings = [];

    /** @var array<string, mixed> shared instances cached for singletons */
    private array $singletons = [];

    /** @var array<string, mixed> explicitly bound concrete instances */
    private array $instances = [];

    /** Transient binding: new instance each resolve. */
    public function bind(string $id, Closure $factory): void
    {
        $this->bindings[$id] = ['factory' => $factory, 'shared' => false];
        unset($this->singletons[$id], $this->instances[$id]);
    }

    /** Shared binding: cache first result. */
    public function singleton(string $id, Closure $factory): void
    {
        $this->bindings[$id] = ['factory' => $factory, 'shared' => true];
        unset($this->singletons[$id], $this->instances[$id]);
    }

    /** Bind an already-constructed instance. */
    public function instance(string $id, mixed $instance): void
    {
        $this->instances[$id] = $instance;
        unset($this->singletons[$id]);
    }

    public function bound(string $id): bool
    {
        return isset($this->bindings[$id]) || isset($this->instances[$id]) || isset($this->singletons[$id]);
    }

    public function has(string $id): bool
    {
        return $this->bound($id) || class_exists($id) || interface_exists($id);
    }

    public function get(string $id): mixed
    {
        return $this->resolve($id);
    }

    public function make(string $id, array $parameters = []): mixed
    {
        return $this->resolve($id, $parameters);
    }

    public function resolve(string $id, array $parameters = []): mixed
    {
        if (isset($this->instances[$id])) {
            return $this->instances[$id];
        }

        $binding = $this->bindings[$id] ?? null;

        if ($binding === null) {
            return $this->build($id, $parameters);
        }

        // shared singleton already built?
        if ($binding['shared'] && array_key_exists($id, $this->singletons)) {
            return $this->singletons[$id];
        }

        $object = ($binding['factory'])($this);

        if ($binding['shared']) {
            $this->singletons[$id] = $object;
        }

        return $object;
    }

    /** Autowire a concrete class, recursively resolving constructor dependencies. */
    public function build(string $id, array $parameters = []): object
    {
        if (! class_exists($id)) {
            throw new \RuntimeException("Cannot build [{$id}]: class not found.");
        }

        $reflector = new ReflectionClass($id);

        if (! $reflector->isInstantiable()) {
            throw new \RuntimeException("Cannot build [{$id}]: not instantiable.");
        }

        $constructor = $reflector->getConstructor();

        if ($constructor === null) {
            return new $id();
        }

        $args = [];
        foreach ($constructor->getParameters() as $param) {
            $name = $param->getName();

            if (array_key_exists($name, $parameters)) {
                $args[] = $parameters[$name];
                continue;
            }

            $args[] = $this->resolveParameter($param, $id);
        }

        return $reflector->newInstanceArgs($args);
    }

    private function resolveParameter(ReflectionParameter $param, string $class): mixed
    {
        $type = $param->getType();

        if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
            $typeName = $type->getName();
            try {
                return $this->resolve($typeName);
            } catch (\Throwable $e) {
                if ($param->isDefaultValueAvailable()) {
                    return $param->getDefaultValue();
                }
                if ($type->allowsNull()) {
                    return null;
                }
                throw new \RuntimeException(
                    "Cannot resolve [{$typeName}] for parameter \${$param->getName()} in [{$class}].",
                    0,
                    $e
                );
            }
        }

        if ($param->isDefaultValueAvailable()) {
            return $param->getDefaultValue();
        }
        if ($type instanceof ReflectionNamedType && $type->allowsNull()) {
            return null;
        }

        throw new \RuntimeException(
            "Cannot resolve parameter \${$param->getName()} in [{$class}]: no type and no default."
        );
    }
}
