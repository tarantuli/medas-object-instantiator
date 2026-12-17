<?php

/*
 * Copyright (c) Patrick Morpey
 *
 * This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at https://mozilla.org/MPL/2.0/.
 */

declare(strict_types=1);

namespace Medas\ObjectInstantiator\CircularDependencies;

/**
 * A class that's being instantiated, as recorded by `CheckerWithVerboseTracing`.
 */
readonly class VerboseFrame
{
    public function __construct(
        public string $type,

        /** Where the class was requested, like `parameter $logger of method Foo::__construct()`. */
        public string $source,
    )
    {
    }
}
