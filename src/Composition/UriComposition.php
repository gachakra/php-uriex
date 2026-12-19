<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Composition;

use BackedEnum;

/**
 * Inspect a named composition in its own component vocabulary.
 *
 * @template TComponent of BackedEnum
 */
interface UriComposition {

    /**
     * Return the selected component bits.
     * This inspection does not by itself guarantee vocabulary validation.
     *
     * Example:
     * HttpUriComposition::Origin->mask(); // \Notonza\PhpUriEx\Component\HttpUriComponent::ORIGIN
     */
    public function mask(): int;

    /**
     * Return the selected component cases in declaration order.
     * Implementations are responsible for preserving that order.
     *
     * Example:
     * HttpUriComposition::Path_Query->components();
     * // [\Notonza\PhpUriEx\Component\HttpUriComponent::Path, \Notonza\PhpUriEx\Component\HttpUriComponent::Query]
     *
     * @return list<TComponent>
     */
    public function components(): array;
}
