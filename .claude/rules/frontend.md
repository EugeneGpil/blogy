# Templates and styles

## Smarty

- One `View` wrapper sets up Smarty once with `escape_html = true`; `nofilter` / `|escape:'none'` is a finding.
- Templates have no inline `style=` and no logic beyond presentation. One card partial everywhere.
- Links carry parameters in the query string or, for a category or an article, the slug in the path (`/category/travel?sort=views&order=asc`, `/article/golden-river`). Keep `sort` and `order` in pagination links.
- Links are never typed by hand: use the `{home_url}`, `{article_url slug=...}` and `{category_url slug=...}` template functions (`App\Ship\Http\UrlGenerator`).
- Images: `width`/`height` attributes (no layout shift), `loading="lazy"` on cards, `aspect-ratio: 16/10`.
- Semantic HTML5. Font: Work Sans with a system fallback.

## SCSS and BEM

- Blocks in kebab-case, `block__element`, `block--modifier`. Elements one level deep: `article-card__title`,
  never `article-card__body__title`. Every element is flat from the block root through `&__element`; a
  sub-element is never assembled with a nested `&-suffix`.
- **One block per file:** `assets/scss/blocks/<block>.scss`, imported in `assets/scss/app.scss`.
- Nest only through `&` (`&__x`, `&--x`, `&:hover`). No tag, id or descendant selectors inside blocks, no `!important`.
- An element modifier stays nested inside the element's rule through `&--modifier`.
- **Mobile first, `min-width` only,** media queries inside the rule they change, with SCSS breakpoint variables
  (`@media (min-width: ($md2 + px))`). Breakpoints are the lcrm set, as min-width values: `$md1` 1200, `$md2` 992,
  `$md3` 768, `$md4` 576, `$md5` 480, `$md6` 360.
- Design tokens are CSS custom properties on `:root` (`--color-*`, `--gap-*`, `--text-*`, `--radius`). SCSS
  variables only for compile-time values (breakpoints).
- When one block sits inside another, put both classes on one element (`article-card article-grid__item`), not a
  context selector. State goes in modifiers (`sort__link--active`, `pagination__link--current`).
- JS hooks, if any, use `data-*` attributes, never BEM classes.
- Grid: 3 cards in 1 column below 576px, 4 cards in 2 columns from 576px to 991px, 3 cards in 3 columns from 992px;
  the 4th card carries `article-grid__item--spare` on the home page only, hidden outside 576-991px, never 4 columns.
- Colours: dark slate header and footer (about `#36566b`), dark-blue titles, grey text, underlined links (the `sort` links are plain and underline on hover and focus).

## Blocks

`container`, `header`, `footer`, `error-page`, `category-section`, `article-grid`, `article-card`, `category-head`, `sort`, `pagination`,
`article`, `similar`, `debug-bar` (dev only). A new block needs a reason and its own file.
