<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Maintained spelling of the actual raw scheme and host components.
 *
 * Preserve (the default) keeps their spelling. LowerCase lowercases ASCII
 * letters in the scheme and host without rewriting percent-encoded triplets.
 */
enum SchemeAndHostCase implements HttpUriPolicy {
    case Preserve;
    case LowerCase;
}
