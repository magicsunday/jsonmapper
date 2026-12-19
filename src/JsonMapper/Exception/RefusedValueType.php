<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\JsonMapper\Exception;

use function get_debug_type;
use function is_object;

/**
 * Formats the actual type in native declaration refusals without exposing payload-derived classes.
 *
 * @internal
 */
final class RefusedValueType
{
    private function __construct()
    {
    }

    /**
     * Names the type of a value that the property write or the constructor argument guard refuses.
     *
     * An object that reaches one of these refusals is either one the mapper built, from a class a
     * class-map resolver may have chosen from the payload, or one the payload itself carried. Naming
     * its class could disclose which classes exist, so these two guards report every object by the
     * token "object". Anything else keeps its debug type.
     */
    public static function describe(mixed $value): string
    {
        return is_object($value) ? 'object' : get_debug_type($value);
    }
}
