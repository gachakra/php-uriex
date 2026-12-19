<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

/**
 * Key representation for an explicit query selection operation.
 * The selected fields retain their raw spelling in either case.
 *
 * Raw (the default) matches the stored raw key exactly. Decoded compares the
 * percent-decoded key with the supplied decoded key; '+' remains a literal plus.
 */
enum QueryKeyMatching {
    case Raw;
    case Decoded;
}
