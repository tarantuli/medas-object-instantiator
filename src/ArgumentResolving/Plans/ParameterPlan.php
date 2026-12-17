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

/**
 * The pre-analysed resolution of a single parameter.
 *
 * A step is a tuple of the index of a resolver (or processor) in the priority-ordered list of resolvers (or
 * processors), and the object its `compile()` returned for this parameter. Resolvers and processors that returned
 * `null` from `compile()` are left out, because they never apply to this parameter. A step with `null` as its
 * compiled object belongs to a resolver or processor that is not compilable, which is called the classic way, with a
 * reflection object.
 *
 * @assumes The indexes match the order of the resolvers and processors the plan was compiled with. `PlanStore`
 *          discards plans when the registered resolvers or processors change.
 */
readonly class ParameterPlan
{
    /**
     * @param list<array{int, object|null}> $resolverSteps In order of priority
     * @param list<array{int, object|null}> $processorSteps In order of priority
     */
    public function __construct(
        public string   $name,
        public int      $position,
        public array    $resolverSteps,
        public array    $processorSteps,
        public Fallback $fallback,

        /** Only used with `Fallback::DefaultValue`. */
        public mixed    $defaultValue = null,
    )
    {
    }

    /**
     * A positional list keeps the cached plans small.
     */
    public function __serialize(): array
    {
        return [
            $this->name,
            $this->position,
            $this->resolverSteps,
            $this->processorSteps,
            $this->fallback->value,
            $this->defaultValue,
        ];
    }

    public function __unserialize(array $data): void
    {
        [
            $this->name,
            $this->position,
            $this->resolverSteps,
            $this->processorSteps,
            $fallback,
            $this->defaultValue,
        ] = $data;

        $this->fallback = Fallback::from($fallback);
    }
}
