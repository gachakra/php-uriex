<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Internal;

use InvalidArgumentException;

/**
 * Temporary raw component tuple; not a completed or independently validated URI.
 *
 * @internal
 */
final readonly class RawComponents {

    public function __construct(
        #[\SensitiveParameter]
        public ?string $scheme,
        #[\SensitiveParameter]
        public ?string $userInfo,
        #[\SensitiveParameter]
        public ?string $host,
        #[\SensitiveParameter]
        public ?string $port,
        #[\SensitiveParameter]
        public string  $path,
        #[\SensitiveParameter]
        public ?string $query,
        #[\SensitiveParameter]
        public ?string $fragment,
    ) {}

    /**
     * Render raw components with delimiters determined by presence.
     * Rendering alone does not validate syntax or preserve intended roles on reparse.
     */
    public function render(): string {
        $value = $this->scheme === null ? '' : $this->scheme . ':';

        if ($this->host !== null) {
            $value .= '//';

            if ($this->userInfo !== null) {
                $value .= $this->userInfo . '@';
            }

            $value .= $this->host;

            if ($this->port !== null) {
                $value .= ':' . $this->port;
            }
        } elseif ($this->userInfo !== null || $this->port !== null) {
            throw new InvalidArgumentException('URI authority components require a host.');
        }

        $value .= $this->path;

        if ($this->query !== null) {
            $value .= '?' . $this->query;
        }

        if ($this->fragment !== null) {
            $value .= '#' . $this->fragment;
        }

        return $value;
    }
}
