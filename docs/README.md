# PHP UriEx documentation

Start with the [project README](../README.md) and [executable examples](../examples/README.md).

## HttpUri

| Guide | Responsibility |
| --- | --- |
| [HttpUri contracts](http-uri.md) | Parsing, raw access, presence and security boundaries |
| [Components and composition](http-uri-components.md) | Inspection, selection, composition and scoped equality |
| [Comparison conditions](http-uri-comparison.md) | Explicit trailing-slash comparison |
| [Behavioral policies](http-uri-policies.md) | Retained settings, equality and serialization |
| [Representation](http-uri-representation.md) | Transient slash controls |
| [Replacement and transformation](http-uri-replacement.md) | Individual and atomic changes |
| [Overlay](http-uri-overlay.md) | Presence-based component application |
| [Builder](http-uri-builder.md) | Mutable construction and independent branches |
| [Resolution](http-uri-resolution.md) | Base-dependent reference interpretation |
| [Normalization](http-uri-normalization.md) | Explicit standards-based normalization |

## Component value objects

- [UriPath](uri-path.md): Raw path form, segment inspection, transformation and construction.
- [UriQuery](uri-query.md): Ordered raw fields, lookup, selection, transformation and construction.

## Development and design

- [Namespace migration (v2.0.0)](namespace-migration.md)
- [Local development](development/setup.md)
- [Development roadmap](roadmap.md)
- [Architecture decision records](adr/README.md)
- [Coding style](coding-style.md)

These guides describe the implemented contracts unless explicitly marked as proposals. The roadmap and proposed ADRs do not establish public APIs.
