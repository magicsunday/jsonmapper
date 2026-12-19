<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Test\Fixtures\Shapes;

/** Target containing the ordinary DTO union used by the shape tests. */
final class ShapeChoiceHolder
{
    public FirstShapeChoice|SecondShapeChoice $choice;
}
