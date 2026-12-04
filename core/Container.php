<?php

declare(strict_types=1);

namespace Core;

use Closure;
use ReflectionClass;
use ReflectionException;
use ReflectionNamedType;
use ReflectionParameter;
use Throwable;

/**
 * PSR-11 compatible Dependency Injection container.
 * Supports bindings, singletons, and reflection-based autowiring.
 */
final class Container implements \Psr\Container\ContainerInterface
{
    /** @var array<string, mixed> Singleton instances cache */
    private array $singletons = [];

    /** @var array<string, Closure(Container): object> Bindings */
    private array $bindings = [];

    /** @var array<string, Closure(Container): mixed> Factories (callable resolutions) */
    private array $factories = [];

    public function get(string $id): mixed
    {
        return $this->make($id);
    }

    public function make(string $id): mixed
    {
        // Check singleton cache first
        if (isset($this->singletons[$id])) {
            return $this->singletons[$id];
        }

        // Check factory bindings
        if (isset($this->factories[$id])) {
            return ($this->factories[$id])(clone $this);
        }

        // Check service class exists
        if (class_exists($id)) {
            return $this->build($id);
        }

        // Not found
        throw new \InvalidArgumentException("No binding exists for [{$id}].");
    }

    public function instance(string $id, mixed $instance): void
    {
        $this->singletons[$id] = $instance;
    }

    public function singleton(string $id, Closure $factory): void
    {
        // Remove from singleton cache if exists
        unset($this->singletons[$id]);
        $this->bindings[$id] = 'singleton:' . $factory->getName() . '#' . $factory->getLine();
        $this->factories[$id] = $factory;
    }

    public function bind(string $id, Closure $factory): void
    {
        // Remove from singleton cache if exists
        unset($this->singletons[$id]);
        $this->bindings[$id] = 'bind:' . $factory->getName() . '#' . $factory->getLine();
        $this->factories[$id] = $factory;
    }

    public function define(string $id, Closure $factory): void
    {
        if (isset($this->bindings[$id])) {
            throw new \LogicException("Binding already exists for [{$id}].");
        }
        $this->factories[$id] = $factory;
    }

    public function has(string $id): bool
    {
        return isset($this->singletons[$id]) || isset($this->bindings[$id]);
    }

    /**
     * Attempt to autowire a service by reflecting its constructor.
     */
    private function build(string $class): mixed
    {
        if (!class_exists($class) && !interface_exists($class)) {
            throw new \InvalidArgumentException("Class/interface [{$class}] does not exist.");
        }

        $reflector = new ReflectionClass($class);

        if ($reflector->isAbstract() || $reflector->isInterface()) {
            throw new \LogicException("Cannot build an abstract or interface: {$class}.");
        }

        $constructor = $reflector->getConstructor();

        if ($constructor === null) {
            return new $class();
        }

        return $this->buildFromConstructor($class, $constructor);
    }

    private function buildFromConstructor(string $class, \ReflectionFunctionAbstract $constructor): mixed
    {
        try {
            return $constructor->invokeArgs(
                $this,
                array_map(fn ($param) => $this->resolveParameter($param), $constructor->getParameters())
            );
        } catch (\ReflectionException $e) {
            throw new \RuntimeException("Error reflecting constructor for [{$class}]: " . $e->getMessage());
        }
    }

    private function resolveParameter(ReflectionParameter $param): mixed
    {
        // Skip optional parameters without type or default value
        if (!$param->isDefaultValueAvailable() && !$param->allowsNull()) {
            throw new \RuntimeException("Missing dependency for parameter [{$param->getName()}] in " . get_class($this) . "::get()");
        }

        $type = $param->getType();

        // Built-in types (int, string, bool, float, callable, void)
        if ($type !== null && !($type instanceof ReflectionNamedType)) {
            return $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null;
        }

        $typeName = $type instanceof ReflectionNamedType ? $type->getName() : 'mixed';

        // Built-in PHP types (excluding mixed)
        if ($typeName === 'int' || $typeName === 'float' || $typeName === 'string' || $typeName === 'bool' || $typeName === 'callable') {
            return $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null;
        }

        // Object types - resolve through container or use default
        if ($type instanceof ReflectionNamedType) {
            try {
                return $this->make($typeName);
            } catch (\Throwable $e) {
                // Fall back to default value if not resolvable
                if ($param->isDefaultValueAvailable()) {
                    return $param->getDefaultValue();
                }
                throw $e;
            }
        }

        // Nullables - try to make, fall back to null
        if ($param->allowsNull() || $param->getType()?->allowsNull() === true) {
            if (class_exists($typeName)) {
                return $this->make($typeName);
            }
            return null;
        }

        // Array - try autowire, or use default
        if ($type instanceof ReflectionNamedType && stripos(ltrim($typeName, '\\'), 'array') === 0) {
            $inner = explode(' ', str_replace('\\', '', ltrim($typeName, '[]'))) ?: ['mixed'];
            $itemType = array_shift($inner);

            try {
                return $this->make($itemType ?: 'mixed');
            } catch (\Throwable $e) {
                if ($param->isDefaultValueAvailable()) {
                    return $param->getDefaultValue();
                }
                throw $e;
            }
        }

        // Fallback to default value
        return $param->isDefaultValueAvailable() ? $param->getDefaultValue() : null;
    }
}
