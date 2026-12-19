<?php

/**
 * This file is part of the package magicsunday/jsonmapper.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\JsonMapper\Exception;

/**
 * An implicitly collected key was rejected because the explicit collector already has that entry.
 */
final class CollectorEntryCollisionException extends MappingException
{
    /** @param string $path Path to the rejected source key. */
    public function __construct(string $path, private readonly string $collectorProperty)
    {
        parent::__construct('A collected key conflicts with an explicit collector entry.', $path);
    }

    /**
     * Returns the declared property holding the collector.
     */
    public function getCollectorProperty(): string
    {
        return $this->collectorProperty;
    }
}
