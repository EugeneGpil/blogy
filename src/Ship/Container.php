<?php

declare(strict_types=1);

namespace App\Ship;

use Closure;
use ReflectionClass;
use ReflectionNamedType;

final class Container
{
    /** @var array<class-string, Closure(Container): object> */
    private array $factories = [];
    /** @var array<class-string, object> */
    private array $instances = [];
    /** @var array<class-string, true> */
    private array $resolving = [];

    /**
     * @param class-string $class
     * @param Closure(Container): object $factory
     */
    public function bind(string $class, Closure $factory): void
    {
        if (isset($this->instances[$class])) {
            throw new ContainerException("cannot bind $class: already resolved");
        }

        $this->factories[$class] = $factory;
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    public function get(string $class): object
    {
        if (isset($this->instances[$class])) {
            /** @var T */
            return $this->instances[$class];
        }

        if (isset($this->resolving[$class])) {
            $path = implode(' -> ', [...array_keys($this->resolving), $class]);
            throw new ContainerException("circular dependency: $path");
        }

        $this->resolving[$class] = true;
        try {
            /** @var T $instance */
            $instance = $this->build($class);

            return $this->instances[$class] = $instance;
        } finally {
            unset($this->resolving[$class]);
        }
    }

    /**
     * @template T of object
     * @param class-string<T> $class
     * @return T
     */
    private function build(string $class): object
    {
        $instance = isset($this->factories[$class]) ? $this->factories[$class]($this) : $this->autowire($class);
        if (!$instance instanceof $class) {
            throw new ContainerException("factory for $class returned another class");
        }

        /** @var T $instance */
        return $instance;
    }

    /**
     * @param class-string $class
     */
    private function autowire(string $class): object
    {
        $reflection = class_exists($class) ? new ReflectionClass($class) : null;
        if ($reflection === null || !$reflection->isInstantiable()) {
            throw new ContainerException("cannot instantiate $class: not an instantiable class");
        }

        $arguments = [];
        foreach ($reflection->getConstructor()?->getParameters() ?? [] as $parameter) {
            $type = $parameter->getType();
            $isClass = $type instanceof ReflectionNamedType && !$type->isBuiltin();
            if ($isClass) {
                /** @var class-string $dependency */
                $dependency = $type->getName();
                $arguments[] = $this->get($dependency);

                continue;
            }

            if ($parameter->isDefaultValueAvailable()) {
                $arguments[] = $parameter->getDefaultValue();

                continue;
            }

            throw new ContainerException("cannot resolve parameter \$$parameter->name of $class: no default and not a class");
        }

        return $reflection->newInstanceArgs($arguments);
    }
}
