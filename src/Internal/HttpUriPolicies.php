<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Internal;

use InvalidArgumentException;
use Notonza\PhpUriEx\Policy\HttpUriPolicy;
use Notonza\PhpUriEx\Policy\RepeatedPathSlashes;
use Notonza\PhpUriEx\Policy\SchemeAndHostCase;
use Notonza\PhpUriEx\Policy\WhenRelativePathWithHost;

/**
 * Immutable, complete set of supported HttpUri policy cases.
 * Resolves overrides and versioned policy payloads without applying URI transformations.
 * Not a public configuration API; use HttpUri's factories and policy methods.
 *
 * @internal
 */
final readonly class HttpUriPolicies {

    /**
     * Store one effective case of each supported policy type.
     * Omitted arguments use current defaults; no URI components are converted here.
     */
    public function __construct(
        public WhenRelativePathWithHost $whenRelativePathWithHost = WhenRelativePathWithHost::ToAbsolutePreservingDots,
        public SchemeAndHostCase        $schemeAndHostCase = SchemeAndHostCase::Preserve,
        public RepeatedPathSlashes      $repeatedPathSlashes = RepeatedPathSlashes::Preserve,
    ) {}

    /**
     * Return the fixed historical defaults for unversioned serialized references.
     * Keep these choices independent of any future current-default changes.
     */
    public static function legacy(): self {
        return new self(
            WhenRelativePathWithHost::ToAbsolutePreservingDots,
            SchemeAndHostCase::Preserve,
            RepeatedPathSlashes::Preserve,
        );
    }

    /**
     * Restore the two required policy fields of serialization schema version 1.
     * Use the historical Preserve setting for repeated path slashes.
     * Reject missing, extra or unknown fields and case identifiers.
     *
     * Example:
     * HttpUriPolicies::fromVersionOne([
     *     'WhenRelativePathWithHost' => 'Throw',
     *     'SchemeAndHostCase'        => 'LowerCase',
     * ])->repeatedPathSlashes; // RepeatedPathSlashes::Preserve
     *
     * @param array<array-key, mixed> $data
     * @throws InvalidArgumentException If the version-1 policy payload is invalid.
     */
    public static function fromVersionOne(#[\SensitiveParameter] array $data): self {
        if (count($data) !== 2) {
            throw new InvalidArgumentException('Invalid serialized HTTP URI policies.');
        }

        $relativePath = match ($data['WhenRelativePathWithHost'] ?? null) {
            'Throw'                    => WhenRelativePathWithHost::Throw,
            'ToAbsolutePreservingDots' => WhenRelativePathWithHost::ToAbsolutePreservingDots,
            'ToAbsoluteRemovingDots'   => WhenRelativePathWithHost::ToAbsoluteRemovingDots,
            default                    => throw new InvalidArgumentException('Invalid serialized HTTP URI policies.'),
        };

        $schemeAndHost = match ($data['SchemeAndHostCase'] ?? null) {
            'Preserve'  => SchemeAndHostCase::Preserve,
            'LowerCase' => SchemeAndHostCase::LowerCase,
            default     => throw new InvalidArgumentException('Invalid serialized HTTP URI policies.'),
        };

        return new self($relativePath, $schemeAndHost, RepeatedPathSlashes::Preserve);
    }

    /**
     * Restore all three required policy fields of serialization schema version 2.
     * Validate the stable scalar identifiers, not enum instances.
     *
     * Example:
     * HttpUriPolicies::fromVersionTwo([
     *     'WhenRelativePathWithHost' => 'ToAbsolutePreservingDots',
     *     'SchemeAndHostCase'        => 'Preserve',
     *     'RepeatedPathSlashes'     => 'Collapse',
     * ])->repeatedPathSlashes; // RepeatedPathSlashes::Collapse
     *
     * @param array<array-key, mixed> $data
     * @throws InvalidArgumentException If the version-2 policy payload is invalid.
     */
    public static function fromVersionTwo(#[\SensitiveParameter] array $data): self {
        if (count($data) !== 3) {
            throw new InvalidArgumentException('Invalid serialized HTTP URI policies.');
        }

        $repeatedPathSlashes = match ($data['RepeatedPathSlashes'] ?? null) {
            'Preserve' => RepeatedPathSlashes::Preserve,
            'Collapse' => RepeatedPathSlashes::Collapse,
            default    => throw new InvalidArgumentException('Invalid serialized HTTP URI policies.'),
        };

        unset($data['RepeatedPathSlashes']);

        $previous = self::fromVersionOne($data);

        return new self($previous->whenRelativePathWithHost, $previous->schemeAndHostCase, $repeatedPathSlashes);
    }

    /**
     * Return the stable scalar policy identifiers for serialization schema version 2.
     * Include every effective setting, even when it equals a default.
     *
     * Example:
     * HttpUriPolicies::legacy()->toVersionTwo();
     * // [
     * //     'WhenRelativePathWithHost' => 'ToAbsolutePreservingDots',
     * //     'SchemeAndHostCase'        => 'Preserve',
     * //     'RepeatedPathSlashes'     => 'Preserve',
     * // ]
     *
     * @return array{WhenRelativePathWithHost: string, SchemeAndHostCase: string, RepeatedPathSlashes: string}
     */
    public function toVersionTwo(): array {
        return [
            'WhenRelativePathWithHost' => match ($this->whenRelativePathWithHost) {
                WhenRelativePathWithHost::Throw                    => 'Throw',
                WhenRelativePathWithHost::ToAbsolutePreservingDots => 'ToAbsolutePreservingDots',
                WhenRelativePathWithHost::ToAbsoluteRemovingDots   => 'ToAbsoluteRemovingDots',
            },
            'SchemeAndHostCase' => match ($this->schemeAndHostCase) {
                SchemeAndHostCase::Preserve  => 'Preserve',
                SchemeAndHostCase::LowerCase => 'LowerCase',
            },
            'RepeatedPathSlashes' => match ($this->repeatedPathSlashes) {
                RepeatedPathSlashes::Preserve => 'Preserve',
                RepeatedPathSlashes::Collapse => 'Collapse',
            },
        ];
    }

    /**
     * Return a snapshot of all effective cases keyed by their concrete enum class names.
     * Unlike the serialized form, the values are policy enum instances.
     *
     * Example:
     * HttpUriPolicies::legacy()->all();
     * // [
     * //     WhenRelativePathWithHost::class => WhenRelativePathWithHost::ToAbsolutePreservingDots,
     * //     SchemeAndHostCase::class        => SchemeAndHostCase::Preserve,
     * //     RepeatedPathSlashes::class     => RepeatedPathSlashes::Preserve,
     * // ]
     *
     * @return array<class-string<HttpUriPolicy>, HttpUriPolicy>
     */
    public function all(): array {
        return [
            WhenRelativePathWithHost::class => $this->whenRelativePathWithHost,
            SchemeAndHostCase::class        => $this->schemeAndHostCase,
            RepeatedPathSlashes::class      => $this->repeatedPathSlashes,
        ];
    }

    /**
     * Return the effective enum case for the requested supported policy type.
     *
     * Example:
     * HttpUriPolicies::legacy()->get(SchemeAndHostCase::class);
     * // SchemeAndHostCase::Preserve
     *
     * @template T of HttpUriPolicy
     * @param class-string<T> $type
     * @return T
     * @throws InvalidArgumentException If the requested type is unsupported or invalid.
     */
    public function get(#[\SensitiveParameter] string $type): HttpUriPolicy {
        $policy = match ($type) {
            WhenRelativePathWithHost::class => $this->whenRelativePathWithHost,
            SchemeAndHostCase::class        => $this->schemeAndHostCase,
            RepeatedPathSlashes::class      => $this->repeatedPathSlashes,
            default                        => throw new InvalidArgumentException('Unsupported HTTP URI policy type.'),
        };

        if (!$policy instanceof $type) {
            throw new InvalidArgumentException('Invalid HTTP URI policy type.');
        }

        return $policy;
    }

    /**
     * Return a new complete set, replacing only the supplied policy types.
     * Array indexes and input order do not affect the result. Reject duplicate
     * types even when their cases agree, and reject unsupported implementations.
     * No URI conversion occurs here, and the receiver is unchanged.
     *
     * Example:
     * $original = HttpUriPolicies::legacy();
     * $changed  = $original->with([RepeatedPathSlashes::Collapse]);
     *
     * $changed->repeatedPathSlashes;  // RepeatedPathSlashes::Collapse
     * $changed->schemeAndHostCase;    // SchemeAndHostCase::Preserve
     * $original->repeatedPathSlashes; // RepeatedPathSlashes::Preserve
     *
     * @param array<array-key, HttpUriPolicy> $policies
     * @throws InvalidArgumentException If a policy type is unsupported or duplicated.
     */
    public function with(#[\SensitiveParameter] array $policies): self {
        $relativePath        = null;
        $schemeAndHost       = null;
        $repeatedPathSlashes = null;

        foreach ($policies as $policy) {
            if ($policy instanceof WhenRelativePathWithHost) {
                if ($relativePath !== null) {
                    throw new InvalidArgumentException('Duplicate HTTP URI policy type.');
                }

                $relativePath = $policy;
            } elseif ($policy instanceof SchemeAndHostCase) {
                if ($schemeAndHost !== null) {
                    throw new InvalidArgumentException('Duplicate HTTP URI policy type.');
                }

                $schemeAndHost = $policy;
            } elseif ($policy instanceof RepeatedPathSlashes) {
                if ($repeatedPathSlashes !== null) {
                    throw new InvalidArgumentException('Duplicate HTTP URI policy type.');
                }

                $repeatedPathSlashes = $policy;
            } else {
                throw new InvalidArgumentException('Unsupported HTTP URI policy type.');
            }
        }

        return new self(
            $relativePath        ?? $this->whenRelativePathWithHost,
            $schemeAndHost       ?? $this->schemeAndHostCase,
            $repeatedPathSlashes ?? $this->repeatedPathSlashes,
        );
    }

    /**
     * Compare all effective policy cases by exact enum identity.
     * This compares settings only, independently of any URI value.
     */
    public function equals(#[\SensitiveParameter] self $other): bool {
        return $this->whenRelativePathWithHost === $other->whenRelativePathWithHost
            && $this->schemeAndHostCase === $other->schemeAndHostCase
            && $this->repeatedPathSlashes === $other->repeatedPathSlashes;
    }
}
