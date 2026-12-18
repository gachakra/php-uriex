<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Key representation for an explicit query selection operation.
 * The selected fields retain their raw spelling in either case.
 */
enum QueryKeyMatching {
    case Raw;
    case Decoded;
}
