<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

use BackedEnum;

/**
 * Inspect a named composition in its own component vocabulary.
 *
 * @template TComponent of BackedEnum
 */
interface UriComposition {

    /**
     * Return the selected component bits.
     *
     * Example:
     * HttpUriComposition::Origin->mask(); // HttpUriComponent::ORIGIN
     */
    public function mask(): int;

    /**
     * Return the selected component cases in declaration order.
     *
     * Example:
     * HttpUriComposition::Path_Query->components();
     * // [HttpUriComponent::Path, HttpUriComponent::Query]
     *
     * @return list<TComponent>
     */
    public function components(): array;
}
