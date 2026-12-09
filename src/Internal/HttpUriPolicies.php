<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Internal;

use InvalidArgumentException;
use Notonza\PhpUriEx\HttpUriPolicy;
use Notonza\PhpUriEx\RepeatedPathSlashes;
use Notonza\PhpUriEx\SchemeAndHostCase;
use Notonza\PhpUriEx\WhenRelativePathWithHost;

/**
 * Closed effective policy set; not a public configuration API.
 *
 * @internal
 */
final readonly class HttpUriPolicies {

    public function __construct(
        public WhenRelativePathWithHost $whenRelativePathWithHost = WhenRelativePathWithHost::ToAbsolutePreservingDots,
        public SchemeAndHostCase        $schemeAndHostCase = SchemeAndHostCase::Preserve,
        public RepeatedPathSlashes      $repeatedPathSlashes = RepeatedPathSlashes::Preserve,
    ) {}

    public static function legacy(): self {
        return new self(
            WhenRelativePathWithHost::ToAbsolutePreservingDots,
            SchemeAndHostCase::Preserve,
            RepeatedPathSlashes::Preserve,
        );
    }

    /** @param array<array-key, mixed> $data */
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

    /** @param array<array-key, mixed> $data */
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

    /** @return array{WhenRelativePathWithHost: string, SchemeAndHostCase: string, RepeatedPathSlashes: string} */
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

    /** @return array<class-string<HttpUriPolicy>, HttpUriPolicy> */
    public function all(): array {
        return [
            WhenRelativePathWithHost::class => $this->whenRelativePathWithHost,
            SchemeAndHostCase::class        => $this->schemeAndHostCase,
            RepeatedPathSlashes::class      => $this->repeatedPathSlashes,
        ];
    }

    /**
     * @template T of HttpUriPolicy
     * @param class-string<T> $type
     * @return T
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

    /** @param array<array-key, HttpUriPolicy> $policies */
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

    public function equals(#[\SensitiveParameter] self $other): bool {
        return $this->whenRelativePathWithHost === $other->whenRelativePathWithHost
            && $this->schemeAndHostCase === $other->schemeAndHostCase
            && $this->repeatedPathSlashes === $other->repeatedPathSlashes;
    }
}
