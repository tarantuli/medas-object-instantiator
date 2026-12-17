<?php

/*
 * Copyright (c) Patrick Morpey
 *
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Medas\ObjectInstantiator\ArgumentResolving\Plans;

use Medas\Core\Interfaces\{Cache, CacheManager};

/**
 * Holds the method plans, compiling them on first use.
 *
 * All plans live in a single cache entry, which is read once per request. Inside that entry each plan is serialized
 * separately, so a request only pays for unserializing the plans it actually uses.
 *
 * Plans are compiled lazily rather than all at once when the service configuration is built, so a problem in a
 * service that is never used (e.g. an ambiguous dependency) only surfaces when it is used, as before.
 *
 * @assumes The `CacheManager` service can be resolved when the first plan is needed.
 * @sideEffect The first plan that's needed reads the cache entry from the `'default'` cache.
 * @sideEffect Compiling a plan registers a shutdown function, once, that writes all plans back to that entry. Two
 *             concurrent requests that both compile plans can overwrite each other's additions; the missing plans
 *             are simply compiled again on a later request.
 * @state Keeps the plans it has used for the lifetime of the process. In a long-running worker, new plans are only
 *        written when the worker stops, unless `save()` is called.
 * @cache The plans depend on the registered resolvers and processors and on the service mapping. They share their life
 *        cycle with the cached service configuration (both live in the `'default'` cache), and the fingerprint
 *        discards them when the resolvers or processors change. In development mode, each plan is checked against
 *        the modification times of its source files the first time it is used in the process. A change to what a
 *        resolver or processor compiles isn't detected that way, so it needs the cache to be cleared, or a new
 *        `FORMAT_VERSION`.
 * @see PlanCompiler
 */
class PlanStore
{
    /**
     * Change this when the structure of the plans changes, so plans cached by an older version are discarded.
     */
    private const string FORMAT_VERSION = '4';
    private const array CACHE_KEY = [self::class];

    /** @var array<string, MethodPlan> */
    private array $plans = [];

    /** @var array<string, string>|null */
    private array|null $serializedPlans = null;

    /**
     * Per class, whether it can be instantiated as a lazy object. Kept apart from the plans, because deciding that a
     * dependency may be injected lazily would otherwise mean unserializing the constructor plan of a class that may
     * never be instantiated at all.
     *
     * @var array<string, bool>
     */
    private array $lazyFlags = [];

    private Cache|null $cache = null;
    private bool $isDirty = false;
    private readonly string $fingerprint;

    /**
     * @param string[] $parameterResolverNames In order of priority, as plans refer to them by position
     * @param string[] $argumentProcessorNames In order of priority, as plans refer to them by position
     */
    public function __construct(
        private readonly PlanCompiler $compiler,
        array                         $parameterResolverNames,
        array                         $argumentProcessorNames,
        private readonly bool         $isDev,
    )
    {
        $this->fingerprint = sha1(self::FORMAT_VERSION . "\0" . implode(
            ',',
            $parameterResolverNames
        ) . "\0" . implode(',', $argumentProcessorNames));
    }

    /**
     * Returns the plan for `$className::$methodName()`, from memory, from the cache, or compiled on the spot.
     *
     * @throws \ReflectionException When the plan has to be compiled, and the class or method doesn't exist.
     */
    public function get(string $className, string $methodName): MethodPlan
    {
        $key = $className . '::' . $methodName;

        if (isset($this->plans[$key])) {
            return $this->plans[$key];
        }

        if ($this->serializedPlans === null) {
            $this->load();
        }

        $plan = isset($this->serializedPlans[$key])
            ? unserialize($this->serializedPlans[$key])
            : null;

        // Anything else means the cache entry is corrupted. A plan that refers to a class that no longer exists still
        // unserialises, so changes like that need the cache to be cleared (see the class docblock)
        if (!$plan instanceof MethodPlan) {
            $plan = null;
        }

        // In development mode, a plan is checked once per request, when it's taken from the cache
        if ($plan === null || ($this->isDev && !$plan->isFresh())) {
            $plan = $this->compiler->compile($className, $methodName);
            $this->serializedPlans[$key] = serialize($plan);

            if ($methodName === '__construct') {
                $this->lazyFlags[$className] = $plan->canBeLazy;
            }

            $this->markDirty();
        }

        return $this->plans[$key] = $plan;
    }

    /**
     * Whether the class can be instantiated as a lazy object, without unserializing its constructor plan.
     */
    public function canBeLazy(string $className): bool
    {
        if ($this->serializedPlans === null) {
            $this->load();
        }

        // In development mode the plan must be checked for changes, which means getting it anyway
        if (!$this->isDev && isset($this->lazyFlags[$className])) {
            return $this->lazyFlags[$className];
        }

        $canBeLazy = $this->get($className, '__construct')->canBeLazy;

        if (($this->lazyFlags[$className] ?? null) !== $canBeLazy) {
            $this->lazyFlags[$className] = $canBeLazy;

            $this->markDirty();
        }

        return $canBeLazy;
    }

    private function load(): void
    {
        // Set this before touching the cache, so that resolving the cache manager can never end up here again
        $this->serializedPlans = [];
        $this->cache = service(CacheManager::class)->get();
        $stored = $this->cache->get(self::CACHE_KEY, static fn() => null);

        if (is_array($stored) && ($stored['fingerprint'] ?? null) === $this->fingerprint) {
            $this->serializedPlans += $stored['plans'];
            $this->lazyFlags += $stored['lazyFlags'];
        }
    }

    private function markDirty(): void
    {
        if ($this->isDirty) {
            return;
        }

        $this->isDirty = true;

        register_shutdown_function($this->save(...));
    }

    /**
     * Writes the plans to the cache, if any were compiled since they were last written. Called automatically at the
     * end of the request when plans were compiled. A failure is logged with `error_log()` rather than thrown.
     */
    public function save(): void
    {
        if (!$this->isDirty || $this->cache === null) {
            return;
        }

        $this->isDirty = false;

        try {
            $this->cache->set(self::CACHE_KEY, [
                'fingerprint' => $this->fingerprint,
                'plans' => $this->serializedPlans,
                'lazyFlags' => $this->lazyFlags,
            ]);
        }
        catch (\Throwable $exception) {
            // Failing to cache the plans only costs performance, so it must not break a request that has otherwise
            // been handled already
            error_log('Could not cache argument resolution plans: ' . $exception->getMessage());
        }
    }
}
