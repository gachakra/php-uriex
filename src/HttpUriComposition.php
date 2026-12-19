<?php

declare(strict_types=1);

namespace Notonza\PhpUriEx;

use Notonza\PhpUriEx\Traits\UriCompositionTrait;

/**
 * Named structural projections of an HTTP URI's current components.
 * HttpUri::as() retains only the selected components and validates the result;
 * a composition neither synthesizes missing components nor repairs the projection.
 *
 * @implements UriComposition<HttpUriComponent>
 */
enum HttpUriComposition: int implements UriComposition {
    /** @use UriCompositionTrait<HttpUriComponent> */
    use UriCompositionTrait;

    case Full                 = HttpUriComponent::ALL;
    case Origin               = HttpUriComponent::ORIGIN;
    case Origin_Path          = HttpUriComponent::ORIGIN | HttpUriComponent::Path->value;
    case Origin_Path_Query    = HttpUriComponent::ORIGIN | HttpUriComponent::Path->value | HttpUriComponent::Query->value;
    case Authority            = HttpUriComponent::AUTHORITY;
    case Authority_Path       = HttpUriComponent::AUTHORITY | HttpUriComponent::Path->value;
    case Authority_Path_Query = HttpUriComponent::AUTHORITY | HttpUriComponent::Path->value | HttpUriComponent::Query->value;
    case Host_Port            = HttpUriComponent::Host->value | HttpUriComponent::Port->value;
    case Host_Port_Path       = HttpUriComponent::Host->value | HttpUriComponent::Port->value | HttpUriComponent::Path->value;
    case Host_Port_Path_Query = HttpUriComponent::Host->value | HttpUriComponent::Port->value | HttpUriComponent::Path->value | HttpUriComponent::Query->value;
    case Path                 = HttpUriComponent::Path->value;
    case Path_Query           = HttpUriComponent::Path->value | HttpUriComponent::Query->value;
    case Path_Fragment        = HttpUriComponent::Path->value | HttpUriComponent::Fragment->value;
    case Path_Query_Fragment  = HttpUriComponent::Path->value | HttpUriComponent::Query->value | HttpUriComponent::Fragment->value;
    case WithoutQuery         = HttpUriComponent::ALL & ~HttpUriComponent::Query->value;
    case WithoutFragment      = HttpUriComponent::ALL & ~HttpUriComponent::Fragment->value;

    /**
     * Supply the HTTP component vocabulary in its declaration order for mask expansion.
     *
     * @return list<HttpUriComponent>
     */
    protected static function componentCases(): array {
        return HttpUriComponent::cases();
    }
}
