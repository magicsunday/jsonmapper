<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Test\Classes;

use MagicSunday\JsonMapper\Attribute\UnknownPropertyCollector;

final class UnknownPropertyCollectorNullableEntity
{
    public string $name = '';

    /** @var array<string, mixed>|null */
    #[UnknownPropertyCollector]
    public ?array $extra = null;
}
