import Extend from 'flarum/common/extenders';

/**
 * The library. Its page is its own chunk: only its visitors load it, and it
 * loads the two core components it builds on first (some live in lazy chunks).
 */
export default [
  new Extend.Routes().add('stepwise.library', '/guides', () =>
    import('./components/LibraryPage').then(async (page) => {
      await page.loadCore();
      return page;
    })
  ),
];
