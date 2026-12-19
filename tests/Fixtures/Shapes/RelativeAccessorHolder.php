<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Test\Fixtures\Shapes;

/** Holds a native setter-only type for one field and a private declaration for the other. */
class RelativeAccessorHolder
{
    private ?self $storedChild = null;

    private ?self $relative = null;

    public string $name = '';

    public function getChild(): ?self
    {
        return $this->storedChild;
    }

    public function setChild(?self $child): void
    {
        $this->storedChild = $child;
    }

    public function getRelative(): ?self
    {
        return $this->relative;
    }

    public function setRelative(?object $relative): void
    {
        if ($relative instanceof self || $relative === null) {
            $this->relative = $relative;
        }
    }
}
