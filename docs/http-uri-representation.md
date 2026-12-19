# HttpUri slash representations

HttpUri::value() returns the exact current raw reference by default. Optional slash controls produce a transient string projection; they neither change the completed URI nor establish URI validity, resource identity or request suitability for the returned string.

~~~php
use Notonza\PhpUriEx\Composition\HttpUriComposition;
use Notonza\PhpUriEx\HttpUri;
use Notonza\PhpUriEx\Option\UriSlash;

$uri = HttpUri::parse('https://example.com:00443/orders///?page=2');

$uri->value(without: UriSlash::Trailing);
// 'https://example.com:00443/orders?page=2'

$uri->as(HttpUriComposition::Host_Port_Path)->value(
    without: [UriSlash::AuthorityPrefix, UriSlash::Leading, UriSlash::Trailing],
);
// 'example.com:00443/orders'

$uri->path(); // '/orders///'
~~~

Both with and without accept one UriSlash case or a list of cases. Empty lists preserve the default. Duplicates within one argument are harmless; order is irrelevant. An invalid list or a case present in both arguments is rejected with InvalidArgumentException, even if that case would not apply.

## Applicability

With ensures a relevant slash is present without collapsing existing runs. Without removes the entire relevant boundary run when applicable. Inapplicable options are ignored; they are not invalid input. Applicability depends on the original URI structure, not the partially rendered string.

- AuthorityPrefix controls the authority-introducing // delimiter. Removal applies only to scheme-less authorities. With cannot invent an authority. A scheme-bearing URI retains its prefix.
- Leading controls the path's leading slash. A hostless nonempty non-root path may gain or lose its leading slash. A host-bearing path retains the authority/path boundary, even when its authority prefix is omitted.
- Trailing controls the path's trailing slash, before query and fragment. It does not affect interior slashes or percent-encoded slashes.
- Hostless empty and root paths are preserved by both path options. A host-bearing empty path may gain one slash with Leading or Trailing. A host-bearing slash-only path may lose its entire path with without Trailing. In this degenerate host-bearing case, without Trailing governs optional path presence, even with Leading; removing Leading alone does not remove the authority/path boundary.

| Input | without Leading | without Trailing |
| --- | --- | --- |
| /orders/// | orders/// | /orders |
| /?page=2 | /?page=2 | /?page=2 |
| https://example.com/ | https://example.com/ | https://example.com |
| https://example.com// | https://example.com// | https://example.com |
| https://example.com//a/// | https://example.com//a/// | https://example.com//a |

A projected string can intentionally change the interpretation of a reference if parsed again. Use as() for a checked structural composition, not value() with options. Neither casting to string nor serialization retains representation options. Query and fragment values and presence, raw port spelling and all other components are preserved.

See [ADR 0005](adr/0005-separate-formatting-normalization-and-representation.md).
