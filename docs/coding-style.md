# EnumEx Coding Style

EnumEx uses a consistent PHP style that makes declarations and conceptual groups easy to scan. These conventions complement the architecture and type contracts; formatting must not change behavior. Apply them to source code, tests, executable examples, and current documentation snippets. Preserve historical documentation and intentionally recorded historical examples.

## Method Organization

Organize methods by responsibility rather than alphabetically or solely by visibility. The default order is:

1. Constructor
2. Static Factories
3. Normal Methods
    1. Object Access
    2. Value Access
    3. Derived Information
    4. Transformations / Operations
4. Predicates
5. Magic Methods

Place the constructor first among methods. With constructor property promotion, it describes the object's stored state and initialization contract as well as its initialization logic. Reading this structure first helps explain the factories that follow. Although `__construct()` is a PHP magic method, treat it separately from other magic methods. This rule does not require placing the constructor before constants, properties, or trait declarations.

Place static factories that create instances after the constructor (for example, `of()`, `from()`, `parse()`, or `create()`). If no constructor is declared, place them at the beginning of the method group. Classify a method by its actual responsibility, not merely by its name or static modifier.

Within Normal Methods, prefer the following conceptual progression:

- **Object Access:** access the represented object or its constituent objects, such as `unwrap()` and `at()`.
- **Value Access:** access values and basic characteristics, such as `name()`, `value()`, and `count()`.
- **Derived Information:** obtain derived descriptions or representations, such as `qualifiedName()` and `qualifiedInfo()`.
- **Transformations / Operations:** perform operations on the represented concept, such as `filter()`, `only()`, and `iterate()`.

Object access generally precedes scalar value access, but the return type alone does not determine placement. For example, returning a Generator or Closure does not make an operation an object accessor. Derived information precedes predicates: obtaining information and evaluating the truth of a proposition are distinct responsibilities.

Treat this progression as a default, not a mechanical sort order. Preserve cohesive API families, such as mapping operations grouped by their source concept, and arrange related accessors according to the structure of the represented concept rather than alphabetically.

Group predicates such as `isEmpty()`, `isNotEmpty()`, `has()`, `hasAll()`, and `equals()` after normal methods. Classify them by their responsibility for logical decisions, not simply by a bool return type.

Place other magic methods, such as `__toString()`, `__debugInfo()`, `__serialize()`, and `__unserialize()`, near the end of the class.

```php
final readonly class CaseLabel implements Stringable {

    private function __construct(
        private UnitEnum $case,
    ) {}

    public static function of(UnitEnum $case): self {
        return new self($case);
    }

    public function unwrap(): UnitEnum {
        return $this->case;
    }

    public function name(): string {
        return $this->case->name;
    }

    public function qualifiedName(): string {
        return $this->case::class . '::' . $this->case->name;
    }

    public function withCase(UnitEnum $case): self {
        return new self($case);
    }

    public function is(UnitEnum $other): bool {
        return $this->case === $other;
    }

    public function __toString(): string {
        return $this->name();
    }
}
```

The example illustrates method placement only; public API documentation is omitted for brevity. The ordering is a default for new and revised code, not a requirement to rearrange unrelated existing methods. The placement of trait declarations, constants, properties, non-factory static methods, protected methods, private helpers, abstract methods, interface implementations, and enum cases is not yet prescribed by a complete ordering rule. Preserve meaningful existing organization for these members. Do not let a formatter determine their semantic placement.

## Basic Layout

- Use four spaces for indentation, not tabs.
- Place opening braces on the same line as class, enum, trait, method, and control-structure declarations, following existing code.
- Preserve the established blank line immediately inside a class when appropriate. Do not add an unnecessary blank line immediately after an enum's opening brace.
- Use trailing commas in multiline parameter and argument lists where supported and appropriate.
- Keep empty method bodies compact where appropriate, including empty constructors (`) {}`).

```php
final readonly class OrderStatusPolicy extends EnumComposite {

    public function __construct(
        public OrderStatus $status,
        public UserRole    $role,
    ) {
        parent::__construct(
            CompositeOrder::Insensitive,
            CompositeDuplicates::Reject,
            $status,
            $role,
        );
    }
}
```

## Declaration Alignment

Align consecutive related declarations within the same conceptual group. Do not align unrelated groups across meaningful blank lines.

Align the assignment operators of backed enum cases and constants, and the variable names of consecutive property declarations where appropriate.

```php
enum FilePermission: int {
    case READ    = 0b000001;
    case WRITE   = 0b000010;
    case EXECUTE = 0b000100;
}
```

Prefer binary literals for bit flags when they make bit positions easier to understand. Bit shifts remain appropriate when they express the intent more directly, such as powers of two for byte units.

```php
private int    $count;
private string $name;
```

Align consecutive related local assignments where doing so helps the reader see their relationship.

```php
$name  = $case->name();
$value = $case->value();
```

Do not force alignment on every expression or across unrelated declarations.

Pure enum cases do not need artificial padding.

```php
enum CompositeOrder {
    case Sensitive;
    case Insensitive;
}
```

## Multiline Parameter Alignment

Align the starting position of the variable name (the dollar sign) in consecutive multiline parameter declarations, including promoted properties and variadic parameters.

```php
protected function __construct(
    private CompositeOrder $order,
    CompositeDuplicates    $duplicates,
    UnitEnum            ...$cases,
) {
    // ...
}
```

```php
final public static function as(
    CompositeOrder      $order = CompositeOrder::Sensitive,
    CompositeDuplicates $duplicates = CompositeDuplicates::Preserve,
): EnumCompositeBuilder {
    // ...
}
```

Keep the variadic or reference marker attached to its variable. Do not add padding to ordinary argument expressions merely to align them. Alignment of default-value assignment operators in parameter declarations is not required.

## Match Arm Alignment

Align the `=>` operators within each related group of match arms, including `default`. Align nested match expressions independently.

```php
return match ([$this->status, $this->role]) {
    [OrderStatus::Pending, UserRole::Admin] => true,
    [OrderStatus::Pending, UserRole::Guest] => true,
    [OrderStatus::Paid, UserRole::Admin]    => true,
    default                                 => false,
};
```

```php
$decimals = match ($this->unwrap()) {
    Currency::JPY                => 0,
    Currency::USD, Currency::EUR => 2,
};
```

## Semantic Whitespace

Use blank lines to separate operations and conceptual groups, not as an indiscriminate rule applied between all statements.

```php
$presentation = new OrderStatusPresentation(
    OrderStatus::Paid,
    'ja',
);

$badge = new OrderStatusBadge($presentation);

$badge->label();
$badge->color();
```

Preserve intentional spacing in existing code. Avoid unrelated formatting churn when changing behavior.

## Types and PHPDoc

Use precise native types and PHPDoc generics that express the actual type contract. Prefer modern PHP features where appropriate, including strict types, readonly, final, constructor property promotion, first-class callables, match expressions, and named arguments. These are design choices, not unconditional automatic transformations.

Write current PHPDoc in English. Document important behavior, exceptions, and return shapes. As a general rule, public methods should include an `Example:` section with a concrete call and an inline comment showing the result, following the existing EnumCase and EnumCollection documentation style. Show meaningful boundary values, null, empty strings, or exceptions where relevant. Use multiline examples when needed. For factories, explain the meaning of the resulting instance; for void operations, describe the resulting effect or state. Private helpers do not need examples by default.

```php
/**
 * Returns the retained native cases as a zero-based list in input order.
 *
 * Example:
 * $route->unwrap(); // [Country::Japan, Country::France, Country::Japan]
 *
 * @return list<UnitEnum>
 */
```

Keep example results consistent with the implementation and executable examples. Do not add misleading or redundant annotations solely for formatting consistency.

## Formatting Tools

These conventions are project-specific. PSR-12 and PER Coding Style may inform the rules, but full compliance is not a goal. Prefer conventions that communicate structure and meaning to humans and AI-assisted development.

Keep agreed style conventions and any future shared tooling configuration in the repository, rather than relying solely on local IDE settings. Tool selection, configuration, custom rules, Composer scripts, and CI integration remain separate decisions; no formatter is mandated by this document.

Distinguish three responsibilities:

- **Formatting:** safe changes to indentation, braces, spacing, and alignment.
- **Style validation:** report violations without automatically changing code when a safe correction cannot be established.
- **Design review:** evaluate semantic method placement, responsibilities, naming, types, and the accuracy of PHPDoc examples.

A mechanical check for an `Example:` section is not a verification of the example's meaning or correctness. Method ordering by responsibility may also require human or AI review.

Before introducing tooling, verify support for the project's PHP versions (8.4 and 8.5), intentional alignment, semantic whitespace, compact empty constructors, and PHPDoc examples. Do not introduce unnecessary overlapping tools. Any future CI integration should check rather than automatically rewrite and push source files.

Do not run blanket automated formatting that removes meaningful organization or changes behavior. Exclude preserved historical material from formatting and style validation; respect existing historical documentation. Keep broad style-only changes separate from functional changes, and review configuration and resulting diffs before adoption.
