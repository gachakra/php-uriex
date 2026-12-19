<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx\Option;

/**
 * Key representation for an explicit query selection operation.
 * The selected fields retain their raw spelling in either case.
 *
 * Raw (the default) matches the stored raw key exactly. Decoded compares the
 * percent-decoded key with the supplied decoded key; '+' remains a literal plus.
 */
enum QueryKeyMatching {
    /**
     * Match raw keys exactly (default).
     *
     * Example:
     * \Notonza\PhpUriEx\UriQuery::parse('a=1&%61=2')->only(['a'], QueryKeyMatching::Raw)->value();
     * // 'a=1'
     */
    case Raw;

    /**
     * Match decoded keys while preserving the raw spelling of retained fields.
     *
     * Example:
     * \Notonza\PhpUriEx\UriQuery::parse('a=1&%61=2')->only(['a'], QueryKeyMatching::Decoded)->value();
     * // 'a=1&%61=2'
     */
    case Decoded;
}
