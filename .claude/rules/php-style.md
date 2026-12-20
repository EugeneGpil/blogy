# PHP style

Mandatory for new code and every edit. Check the changed code against this file before saying "done".

## Formatting

- String interpolation `"$var"`, never `"{$var}"` (braces only to resolve an ambiguity). Casts without a space: `(int)$x`.
- Every `->method()` of a chain on its own line, `$this->` chains too; `->property` stays on its receiver's line.
- A blank line before `return` when statements precede it; a blank line after `parent::__construct()`.
- `static fn(Type $x): Type => ...` for closures that do not use `$this`.
- Time in seconds as a product (`24 * 60 * 60`), never `86400`.
- No Yoda conditions. Never mix `&&` and `||` in one expression: name the sub-expression with a question-shaped variable.
- Five or more arguments in a call: named arguments, one per line.
- Curly braces even for a one-line body. Constructor promotion with `readonly`.
- **Early return:** the short case of a guard on a result or a failed precondition (`if (!$row)`, `=== null`, a check that throws) leaves first; a named flag is checked positively, see Naming; the main path is never wrapped in an `if`; no
  `else` after a branch that returned; a loop body is not wrapped in one `if` (`continue`); no result
  variable overwritten by a row of `if`s - return from each branch, most specific first.

## Naming

- Methods start with a verb: `findById()`, `buildPage()`. Name the role, not the construct: no `Helper`,
  `Manager`, `Util`, `Data`, `process()`. A name says what the thing is, holds or does, with its unit.
- A bool reads as a question: `isActive`, `hasNext`, `canRetry`, `shouldShowPanel`. Imperative bool names
  (`$skipCache`, `$excludeHidden`) are forbidden.
- **Only positive names** (not `$isNotFound`, `hasNoItems()`, `$unverified`): name the positive state, negate at the call site.
- **Only positive conditions on a named flag:** `if ($isFresh)`, not `if (!$isFresh)`. When the positive branch is
  the long one, do not invert the condition to put the short case first: give each mode its own positive check
  with a `return`, the default case last. Guards on results (`if (!$row)`, `if ($x === null)`) stay as they are.
- Interfaces are named after their role, no `Interface` suffix, no `I` prefix. Abstract classes keep `Abstract`.
- No bare literals for states (`=== 9`): a constant or an enum case. A constant for repeated numbers (`PER_PAGE = 9`).

## Class structure

- Member order: constants, properties, abstract methods, constructor, public, protected, private. The calling
  method sits above the called one. A method is `public` only if called from outside.
- Properties filled by the constructor are `readonly`. Unused parameters are removed. A duplicated block goes into a private method.
- **No flag parameters**, private methods included: a method that branches on a `bool` does two jobs. Give each
  case its own method and pass the differing step as a `Closure` when they share code. A `bool` that is data
  (stored, sent as is) is fine.
- **Our own types dispatch by method, not by `instanceof`:** callers call a method and each type answers it
  (an interface method, an abstract method or an enum method); they never check the type first. `instanceof`
  stays for vendor input whose other branches really run.
- **Interface or abstract class:** a contract with no shared code is an interface (`Command`). An abstract class is
  only for a base that carries shared code or state; never an abstract class holding nothing but abstract methods.
- A trait is not a way to reuse code. Shared logic is a class both consumers call. A trait is justified only when
  the code must live inside the consumer (`$this`).

## Data shape

- A known set of named fields is a DTO or Entity: plain `readonly` class, constructor promotion, `camelCase`,
  no array-fed constructor. Not an associative array, not `stdClass`, not `array<string, mixed>` in a signature.
- Arrays are fine for homogeneous lists (`int[]`), genuinely dynamic maps, and the bound-parameter array of a query.
- **Convert at the boundary:** rows become Entities inside the repository; the HTTP query becomes a query DTO in
  the controller (from `Request` typed getters) and travels down as that DTO. `$_GET`/`$_SERVER` are read only in `Request`.
- If callers fill different subsets of a DTO, use a named constructor per case instead of nullable fields.
- A Task or Action returns an Entity, a DTO or a list of them, never a rendered or encoded form (no `json_encode`
  or `->toArray()` in the chain).

## Other

- ASCII only in code and comments (`->`, `=>`, `-`, `...`). The one exception is user-visible text in templates.
- No dead code, no commented-out code, no speculative abstraction, no unused imports.
