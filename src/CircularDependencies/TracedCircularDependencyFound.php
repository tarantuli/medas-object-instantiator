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

use Medas\Core\{Exceptions\BaseException, Interfaces\DeclaresMaxStringLength};

class TracedCircularDependencyFound extends BaseException implements DeclaresMaxStringLength
{
    /** @param VerboseFrame[]  $frames */
    public function __construct(array $frames, string $requestedType, string $source)
    {
        $history = '';

        foreach ($frames as $frame) {
            $history .= sprintf("   -  %s   from %s\n", $frame->type, $frame->source);
        }

        parent::__construct("triggered by instantiation request for $requestedType from $source\n\n" . $history);
    }

    public function pattern(): string
    {
        return "%s";
    }

    public function maxStringLength(): int
    {
        return 10000;
    }
}
