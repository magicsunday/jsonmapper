<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Test\Fixtures\Shapes;

use MagicSunday\JsonMapper\Attribute\ReplaceProperty;

/** A DTO candidate with an observable count of actual constructions. */
#[ReplaceProperty('name', 'label')]
final class SecondShapeChoice
{
    public static int $constructed = 0;

    public string $name;

    public string $detail = '';

    public FirstShapeChoice|SecondShapeChoice|null $child = null;

    public function __construct()
    {
        ++self::$constructed;
    }
}
