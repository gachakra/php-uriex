<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Composition;

use BackedEnum;
use LogicException;

/**
 * Expand an integer-backed composition in its concrete component vocabulary.
 * Intended for native enum compositions over non-overlapping single-bit cases.
 *
 * @template TComponent of BackedEnum
 */
trait UriCompositionTrait {

    /**
     * Return the component vocabulary in its enum declaration order.
     * The provider is responsible for this order; the trait preserves it
     * without sorting or independently verifying the declaration order.
     *
     * @return list<TComponent>
     */
    abstract protected static function componentCases(): array;

    /**
     * Return the nonnegative integer backing mask.
     * This checks integer backing and nonnegativity, not vocabulary membership.
     *
     * Example:
     * HttpUriComposition::Origin->mask(); // 0b0001101
     *
     * @throws LogicException If the composition is not backed by a nonnegative integer.
     */
    public function mask(): int {
        if (!$this instanceof BackedEnum || !is_int($this->value) || $this->value < 0) {
            throw new LogicException('URI composition requires a nonnegative integer backing mask.');
        }

        return $this->value;
    }

    /**
     * Expand the mask in the order supplied by the component-case provider.
     * Validate the vocabulary and mask membership; the provider must supply declaration order.
     *
     * Example:
     * HttpUriComposition::Path_Query->components();
     * // [\Notonza\PhpUriEx\Component\HttpUriComponent::Path, \Notonza\PhpUriEx\Component\HttpUriComponent::Query]
     *
     * @return list<TComponent>
     * @throws LogicException If the vocabulary or backing mask is invalid.
     */
    public function components(): array {
        $mask       = $this->mask();
        $known      = 0;
        $components = [];
        $type       = null;

        foreach (static::componentCases() as $component) {
            if (!$component instanceof BackedEnum || !is_int($component->value)) {
                throw new LogicException('URI composition requires integer-backed component cases.');
            }

            $type ??= $component::class;
            $bit    = $component->value;

            if ($component::class !== $type || $bit <= 0 || ($bit & ($bit - 1)) !== 0 || ($known & $bit) !== 0) {
                throw new LogicException('URI composition requires distinct single-bit cases of one component enum.');
            }

            $known |= $bit;

            if (($mask & $bit) !== 0) {
                $components[] = $component;
            }
        }

        if (($mask & ~$known) !== 0) {
            throw new LogicException('URI composition mask contains undefined component bits.');
        }

        return $components;
    }
}
