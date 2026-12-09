<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Maintained spelling of the actual raw scheme and host components.
 */
enum SchemeAndHostCase implements HttpUriPolicy {
    case Preserve;
    case LowerCase;
}
