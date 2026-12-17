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
 * What to do with a parameter when none of the parameter resolvers handled it.
 *
 * Backed by an int to keep cached plans small.
 */
enum Fallback: int
{
    /**
     * Use the default value stored in the plan.
     */
    case DefaultValue = 1;

    /**
     * Read the default value through reflection each time. Used when the default value is a constant (which may only
     * be defined at runtime) or contains objects (`new` in initialisers), which must be a fresh instance every time.
     */
    case DefaultValueFromReflection = 2;

    /**
     * Use `null`. Only for parameters without a default value that allow `null`.
     */
    case null = 3;

    /**
     * Throw @class(Medas\Core\Exceptions\CouldNotResolveParameter).
     */
    case Fail = 4;
}
