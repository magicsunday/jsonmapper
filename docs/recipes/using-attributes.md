# Using mapper attributes

JsonMapper ships with attributes that can refine how JSON data is mapped to PHP objects.

## `ReplaceNullWithDefaultValue`
Use this attribute on properties that should fall back to their default value when the JSON payload explicitly contains `null`.

```php
<?php
declare(strict_types=1);

namespace App\Dto;

use MagicSunday\JsonMapper\Attribute\ReplaceNullWithDefaultValue;

final class User
{
    /**
     * @var list<string>
     */
    #[ReplaceNullWithDefaultValue]
    public array $roles = [];
}
```

When a payload contains `{ "roles": null }`, the mapper keeps the default empty array instead of overwriting it with `null`.

Test coverage: `tests/JsonMapperTest.php::mapNullToDefaultValueUsingAttribute`.

## `ReplaceProperty`
Apply this attribute at class level to redirect one or more incoming property names to a different target property.

```php
<?php
declare(strict_types=1);

namespace App\Dto;

use MagicSunday\JsonMapper\Attribute\ReplaceProperty;

#[ReplaceProperty('fullName', replaces: 'first_name')]
#[ReplaceProperty('fullName', replaces: 'name')]
final class Contact
{
    public string $fullName;
}
```

Both `first_name` and `name` keys populate the `$fullName` property. Declare one attribute per alias.

The attributes are collected into a map keyed by the alias, so their declaration order carries no
meaning: distinct aliases never compete. Two attributes declaring the *same* alias are a
redeclaration - the last one wins. If a single payload carries several aliases for one property,
the first key the payload supplies is applied and every later one is reported as an
`AmbiguousPropertyException`, so a payload should not send more than one alias for the same target.

Test coverage: `tests/Attribute/ReplacePropertyTest.php::replaceProperty`.

## `UnknownPropertyCollector`
Mark one property as the sink for every source key that matches no declared property. Instead of being ignored (lenient mode) or reported (strict mode), the unknown keys are collected into an associative `array<array-key, mixed>` — the original payload key mapped to its raw, unconverted value — and assigned to the marked property as-is. This preserves unmodelled input rather than losing it.

```php
<?php
declare(strict_types=1);

namespace App\Dto;

use MagicSunday\JsonMapper\Attribute\UnknownPropertyCollector;

final class Record
{
    /**
     * @param array $additional A raw map of unknown key to value.
     */
    public function __construct(
        public readonly string $name = '',
        #[UnknownPropertyCollector]
        public readonly array $additional = [],
    ) {
    }
}
```

Mapping `{ "name": "Ada", "age": "36", "city": "London" }` yields `$name = 'Ada'` and `$additional = ['age' => '36', 'city' => 'London']`. The collection is recursive: a nested typed child with its own collector captures the unknown keys at its level. Notes:

* The per-value conversion pipeline is bypassed, so the value is stored verbatim and the marked property's element type is deliberately open (`mixed`) — the consumer interprets the raw map itself.
* If the property is not supplied explicitly, it is only assigned when at least one unknown key is present. If the property is absent and there are no unknown keys, it keeps its constructor default.
* The marked property must be array-typed. Declare at most one collector per class (a second raises an error). A source key that matches the collector property's name is mapped as that declared property, not collected.
* Key and value are both stored verbatim. A name converter (or a `ReplaceProperty` alias) decides *whether* a key is unknown — `full_name` that camelises onto a declared `fullName` is mapped, not collected — but neither rewrites a key that is unknown: `favourite_colour` is collected as `favourite_colour`, not `favouriteColour`.
* A payload key PHP canonicalises to an integer (`"42"`, `"0"`) is collected under that integer key, so the map is a faithful copy of the unmapped part of the payload and its keys are `array-key`, not only strings. A class without a collector still skips such a key, like a list handed to a single object. A collector written through a variadic setter receives the map spread into its arguments, so there an integer key becomes a position and loses its number.
* Two source keys that normalize to the same **declared** property collide. The first one is applied and the later one is reported as an `AmbiguousPropertyException`. Two **collected** keys cannot collide. They keep their distinct original spellings, so a converter that would once have merged them no longer loses either.
* When an explicit collector value and an implicitly collected key name the same entry, the explicit entry is kept in either input order, including when its value is `null`. Non-conflicting entries are still collected without reindexing. The rejected source key is reported as a `CollectorEntryCollisionException` with its path and the declared collector property. `mapWithReport()` collects this error in both modes. Lenient `map()` keeps the explicit entry and continues; strict `map()` throws the exception. An otherwise matching nullable or union member is still retained in a report.


Test coverage: `tests/Attribute/UnknownPropertyCollectorTest.php`.

Attributes can be combined with PHPDoc annotations and work alongside the classic DocBlock metadata.
