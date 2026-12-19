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
 * Union member that declares the key the narrow member does not know.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/MIT
 * @link    https://github.com/magicsunday/jsonmapper/
 */
final class UnknownKeyWideMember
{
    /**
     * Declared value.
     */
    public string $a = '';

    /**
     * Value the narrow member does not declare.
     */
    public int $extra = 0;
}
