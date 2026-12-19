# Comments and docblocks

- **Default: none.** A meaningful name and a signature document the code. A comment earns its place only by
  carrying a *why* the code cannot: an external quirk, an ordering dependency, a deliberate deviation that
  looks like a bug, a performance or safety trade-off.
- Never: a comment that restates the line below it, a docblock that repeats the method name or the native
  types, divider banners (`// --- helpers ---`), narration of test phases (`// arrange`), commented-out code,
  changelog or attribution lines, IDE file headers.
- **A docblock is all or nothing.** If nothing can be clarified beyond the native signature, write no docblock.
  If one `@param`/`@return` carries a refinement (`string[]`, `list<Article>`, `array<int, Category>`), list
  every parameter plus `@return`. From five parameters up, document only the parameters that clarify something.
- `array` in a signature gets an element type in a docblock (`int[]`, `list<Article>`); a bare `@param array`
  is noise and is not written.
- A regular expression always gets a comment: what it matches, and one `input -> output` example.
- Everything a developer reads is English: comments, docblocks, test names, assertion messages, commit messages.
- ASCII punctuation only: `->`, `=>`, `-`, `...`; no typographic dashes or quotes in code and comments.
- Comments in the README and in code read as the author's own notes about this project.
