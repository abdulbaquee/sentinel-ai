<?php

namespace Sentinel\Utils;

use InvalidArgumentException;
use ReflectionClass;
use ReflectionException;

/**
 * Simple Dependency Injection Container
 * Provides service registration and resolution with automatic constructor injection
 */
class Container
{
    /** @var array<string, mixed> */
    private array $services = [];
    
    /** @var array<string, callable> */
    private array $factories = [];
    
    /** @var array<string, bool> */
    private array $singletons = [];

    /**
     * Register a service with its implementation
     */
    public function register(string $id, callable $factory, bool $singleton = true): void
    {
        $this->factories[$id] = $factory;
        $this->singletons[$id] = $singleton;
    }

    /**
     * Register a singleton service
     */
    public function singleton(string $id, callable $factory): void
    {
        $this->register($id, $factory, true);
    }

    /**
     * Register a transient service (new instance each time)
     */
    public function transient(string $id, callable $factory): void
    {
        $this->register($id, $factory, false);
    }

    /**
     * Bind a concrete instance to a service ID
     */
    public function instance(string $id, mixed $instance): void
    {
        $this->services[$id] = $instance;
        $this->singletons[$id] = true;
    }

    /**
     * Get a service instance
     */
    public function get(string $id): mixed
    {
        // Return cached instance if singleton
        if (isset($this->services[$id]) && $this->singletons[$id]) {
            return $this->services[$id];
        }

        // Create new instance using factory
        if (isset($this->factories[$id])) {
            $instance = $this->factories[$id]($this);
            
            // Cache if singleton
            if ($this->singletons[$id]) {
                $this->services[$id] = $instance;
            }
            
            return $instance;
        }

        // Try auto-wiring for classes
        if (class_exists($id)) {
            return $this->autowire($id);
        }

        throw new InvalidArgumentException("Service '{$id}' not found in container");
    }

    /**
     * Check if a service is registered
     */
    public function has(string $id): bool
    {
        return isset($this->factories[$id]) || isset($this->services[$id]) || class_exists($id);
    }

    /**
     * Auto-wire a class by resolving its constructor dependencies
     */
    private function autowire(string $className): object
    {
        try {
            $reflection = new ReflectionClass($className);
            
            if (!$reflection->isInstantiable()) {
                throw new InvalidArgumentException("Class '{$className}' is not instantiable");
            }

            $constructor = $reflection->getConstructor();
            
            if ($constructor === null) {
                return new $className();
            }

            $parameters = $constructor->getParameters();
            $dependencies = [];

            foreach ($parameters as $parameter) {
                $type = $parameter->getType();
                
                if ($type === null) {
                    if ($parameter->isDefaultValueAvailable()) {
                        $dependencies[] = $parameter->getDefaultValue();
                    } else {
                        throw new InvalidArgumentException(
                            "Cannot resolve parameter '{$parameter->getName()}' for class '{$className}'"
                        );
                    }
                    continue;
                }

                if ($type instanceof \ReflectionNamedType) {
                    $typeName = $type->getName();
                } else {
                    // Handle union types or other complex types
                    if ($parameter->isDefaultValueAvailable()) {
                        $dependencies[] = $parameter->getDefaultValue();
                        continue;
                    } else {
                        throw new InvalidArgumentException(
                            "Cannot resolve complex type parameter '{$parameter->getName()}' for class '{$className}'"
                        );
                    }
                }
                
                // Handle primitive types
                if ($type->isBuiltin()) {
                    if ($parameter->isDefaultValueAvailable()) {
                        $dependencies[] = $parameter->getDefaultValue();
                    } else {
                        throw new InvalidArgumentException(
                            "Cannot resolve primitive parameter '{$parameter->getName()}' for class '{$className}'"
                        );
                    }
                    continue;
                }

                // Resolve dependency
                $dependencies[] = $this->get($typeName);
            }

            return $reflection->newInstanceArgs($dependencies);
        } catch (ReflectionException $e) {
            throw new InvalidArgumentException("Cannot auto-wire class '{$className}': " . $e->getMessage());
        }
    }

    /**
     * Clear all services and factories (useful for testing)
     */
    public function clear(): void
    {
        $this->services = [];
        $this->factories = [];
        $this->singletons = [];
    }
}
