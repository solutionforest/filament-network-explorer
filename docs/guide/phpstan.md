# PHPStan

The package runs PHPStan at level 10 with an empty baseline. If the analyser
fails, fix the type; do not silence it.

## Rules

- No `mixed` leaks across a public boundary. Accept `mixed` only at an edge
  (config, raw database row) and convert it immediately with a typed helper or
  a DTO.
- Type array shapes in PHPDoc:

  ```php
  /** @return array{id: string, count: int} */
  ```

- Prefer `list<T>` over `array<int, T>` when keys are sequential.
- Every public method and property has a native type. PHPDoc adds detail, not a
  substitute.
- Value objects are `final readonly`; their constructor parameters are
  promoted and typed.
- Do not add `@phpstan-ignore`, `assert()` or inline `@var` casts to hide an
  error. Change the code so the type is true.
- Do not add a baseline entry. The baseline file stays empty.

## Useful patterns

```php
final readonly class GraphRebuildResult
{
    public function __construct(
        public string $graph,
        public string $revision,
        public int $nodes = 0,
    ) {}
}
```

Raw rows are converted once:

```php
$data = Row::toArray($row);
$id = Row::string($data, 'id');
```

The rest of the code sees `string`, never `mixed`.
