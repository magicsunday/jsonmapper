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
 * Holds a union of a list whose elements are a union and a list of another object type.
 *
 * @author  Rico Sonntag <mail@ricosonntag.de>
 * @license https://opensource.org/licenses/MIT
 * @link    https://github.com/magicsunday/jsonmapper/
 */
final class UnknownKeyListOfUnionHolder
{
    /**
     * Objects of either type.
     *
     * @var list<UnknownKeyNarrowMember|int>|list<UnknownKeyWideMember>
     */
    public array $d = [];
}
