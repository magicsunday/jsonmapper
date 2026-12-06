<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Test\Classes;

use DateTimeImmutable;

/**
 * Holds a union of an object type and a date type.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/MIT
 * @link    https://github.com/magicsunday/jsonmapper/
 */
final class UnknownKeyDateHolder
{
    /**
     * Nested object or date.
     */
    public UnknownKeyDetail|DateTimeImmutable|null $d = null;
}
