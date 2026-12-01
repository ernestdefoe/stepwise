# Stepwise: working rules

- **Commit straight to `main` and push to `origin` (Forgejo). Never push to GitHub (the `github` remote is fetch-only) and never open a pull request.** Forgejo CI runs every check; only a green run pushes the commit to GitHub. Watch it with `fj wait` / `fj status`, never `gh run list`. Subjects are `feat:` / `fix:` / `docs:` / `chore:` (the release drafter bumps from them).
- `js/dist` is committed and is what forums load: after any change under `js/src`, `npm run build` (from a fresh `npm ci`) and commit the bundle.
- Publishing a release is Ernest's call, after the Command Center's OK: publish the GitHub draft (it creates the tag). 1.0.0 = d7bdb40 (2026-11-28); support d/299, Discuss d/40546, Depot 186, KB 215.
- Started 2026-11-28 as a COPY of the Recipes engine (ernestdefoe/recipes 1.3.2), not a fork with history: Recipes stays separate (Ernest). A trap fixed in one may need porting to the other by hand.

## Design rules that exist for a reason

- **One text format, one reader.** Every editor stores the same text (documented in `src/Guide.php`). The server reads it at RENDER time (`Formatter/Render.php` + `Card.php`); the parser only marks where a block is. Never move parsing into the parser: a PHP callback there needs a JS twin for s9e's preview, and a parse bug would be baked into stored posts.
- **Nothing in the start tag.** Autolink, HTMLEntities and Emoji reach into a start tag and tear it apart. Everything lives in the block's content, opaque behind `ignoreTags`.
- **Scribe's element is `<menu>`** (`Formatter/ScribeElement.php` and `js/src/forum/node.ts` must agree). Every other block element is taken: Scribe owns details/aside/section/figure, Recipes `<article>`, Ruffle `<embed>`. Two extensions aliasing one element = one of them silently loses its posts. Registered through `Extend\Conditional` only while Scribe is enabled.
- `guide_cards` / `guide_terms` are an INDEX, never the source: rebuilt from the post on Posted/Revised (`Listener\IndexGuides`), and `stepwise:reindex` for repairs. Visibility is `Post::whereVisibleTo()` at read time (`Access\ScopeGuideCardVisibility`); never store or trust visibility in the index.
- **Progress is keyed by (user, post, position), never card id**: cards are rebuilt on every edit. Its `fingerprint` is the client's hash of the steps' text; a changed list starts over. Only the actor ever reads their own (`Api\ProgressBatch`, one query per document via deferred values keyed by the request).
- **No leading-wildcard LIKE.** Title search and the "needs" filter match `guide_terms` by prefix (`Search\Filter\Like::prefix`).
- Photo pruning goes by FILE NAME through `guide_terms` (kind `photo`), never by URL: a moved forum keeps old URLs. A deleted discussion cascades its cards without a per-post event; `pruneAbandoned()` catches those orphans.
- `CheckImages` (on Saving): our upload must be the saver's own unless a guide already shows it; with web addresses off, only images the post already showed survive an edit.
- Card positions: the JS counts `.Guide:not(.Guide--source)` in a post, the indexer counts non-empty guides; both skip empty blocks, so they agree.
- `localiseCosts` targets `.Guide-cost` and `.Guide-groupCost` only: groups carry a raw `data-cost` for Remix, and a broad `[data-cost]` selector wiped their steps (found in the first screenshot pass).
- Listeners return void, always (Recipes 1.1.1: a `false` from a listener stops every listener after it).
- Constructor dependencies are REQUIRED (Laravel fills `?Foo $x = null` with null).
- extend.php uses string literals for setting keys (never the extension's own constants at load time).
- forum.js loads on every page: card, reading mode, form, preview, remix and the library are lazy chunks with namespaced ids (`webpack.config.js`); `jsDirectory` is declared or they 404.
- Difficulty colors (`@guide-level-*` in forum.less) are mixed toward the theme's `--text-color`/`--body-bg`; `js/tests/levels.test.mjs` checks 4.5:1 labels and 3:1 dots on default light/dark AND Skylight (its tinted page and softer text failed the first yellow). Never color alone: the dot count and label stay.
- LESS: escape every `min()`/`max()` as `~'min(...)'` (an unescaped one 500'd every page of the test forum). Colours only from Flarum 2's CSS properties; link rules prefixed `html:not(#x-hi)` to beat theme link colours.

## Testing

- `composer test:unit`; integration on all three databases, driver confirmed each time:
  `DB_DRIVER=sqlite composer test:setup && composer test:integration`, then MySQL and PostgreSQL with `DB_DRIVER/DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD/DB_PREFIX=sw_`.
- `cd js && npm test && npm run check-typings && npm run format-check`.
- `vendor/bin/phpstan analyse`.
- Local forum: `~/Herd/stepwisedev` (MySQL `stepwisedev`, prefix `sw_`, Scribe + Recipes + Tags + Nicknames). Seed and Puppeteer scripts: `~/github/scopes/guides/build` (`seed.mjs`, `behave.mjs`, `shots.mjs`).
