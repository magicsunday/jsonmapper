<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Test\Classes;

/**
 * Collection properties with distinct nullability and default values.
 */
final class CollectionPayloadHolder
{
    public BaseCollection $required;

    public ?BaseCollection $optional = null;

    /** @var list<string>|null */
    public ?array $withDefault = ['default'];
}
