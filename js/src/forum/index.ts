import app from 'flarum/forum/app';
import { extend } from 'flarum/common/extend';
import type ItemList from 'flarum/common/utils/ItemList';
import CommentPost from 'flarum/forum/components/CommentPost';
import TextEditor from 'flarum/common/components/TextEditor';
import TextEditorButton from 'flarum/common/components/TextEditorButton';
import LinkButton from 'flarum/common/components/LinkButton';
import { registerWithRichText, registerWithScribe } from './editors';
import { openForm } from './node';

export { default as extend } from './extend';

/**
 * Scribe's editor is actually running here, not merely installed. Asking
 * whether its registry LOADED is the honest question: Scribe can be enabled
 * yet stood down (it does so when FoF Rich Text is on). Either way the plain
 * composer button is then the only way to insert a guide, so it must stay.
 * `checkModule`, not `get`: `get` throws for a missing module in debug mode.
 */
function scribeEditorActive(): boolean {
  return typeof flarum !== 'undefined' && !!flarum.reg && flarum.reg.checkModule('ernestdefoe-scribe', 'registry') !== false;
}

/** Where the cursor sits inside a `[guide]…[/guide]` block of a plain textarea, if it does. */
function blockAt(text: string, cursor: number): { start: number; end: number; body: string } | null {
  const lower = text.toLowerCase();
  const start = lower.lastIndexOf('[guide]', cursor);
  if (start === -1) return null;

  const close = lower.indexOf('[/guide]', start);
  if (close === -1 || close + '[/guide]'.length < cursor) return null;

  return { start, end: close + '[/guide]'.length, body: text.slice(start + '[guide]'.length, close).replace(/^\n|\n$/g, '') };
}

app.initializers.add('ernestdefoe/stepwise', () => {
  // String form: IndexSidebar may sit in a lazy chunk, and extending an imported copy would patch one core never renders.
  extend('flarum/forum/components/IndexSidebar', 'navItems', function (items: ItemList<any>) {
    items.add(
      'ernestdefoe-stepwise',
      LinkButton.component(
        { href: app.route('stepwise.library'), icon: 'fas fa-list-check' },
        app.translator.trans('ernestdefoe-stepwise.forum.library.nav')
      ),
      85
    );
  });

  registerWithScribe();
  registerWithRichText();

  /*
   * 🚨 `refreshContent`, not `oncreate`: it runs on create AND update, so a
   * reply that arrives live or a post edited in place gets its card too.
   */
  extend(CommentPost.prototype, 'refreshContent', function (this: any) {
    const element = this.element as HTMLElement;
    // The card's code is fetched by the first page that has a card on it.
    if (element?.querySelector('.Guide:not(.Guide--source)')) import('./card').then((card) => card.default(element, this.attrs.post));
  });

  /*
   * The composer preview's hook (see Formatter/Configure). Loaded when a
   * composer opens: the preview must be drawn synchronously when s9e asks, and
   * a reader who never posts never needs it.
   */
  let preview: ((source: HTMLElement) => void) | null = null;
  (window as any).ernestdefoeStepwise = {
    preview: (source: HTMLElement) => preview?.(source),
  };

  extend(TextEditor.prototype, 'oninit', function () {
    if (!preview) import('./preview').then((module) => (preview = module.default));
  });

  /*
   * The button for Flarum's own composer: plain text, Markdown, and FoF Rich
   * Text, which keeps the composer's toolbar items and parses what this
   * inserts as Markdown (editors.ts teaches it the block). Left out while
   * Scribe's editor runs: Scribe's registry supplies its own button there.
   */
  if (scribeEditorActive()) return;

  extend(TextEditor.prototype, 'toolbarItems', function (this: any, items: ItemList<any>) {
    items.add(
      'ernestdefoe-guide',
      TextEditorButton.component(
        {
          icon: 'fas fa-list-check',
          onclick: () => {
            const editor = this.attrs.composer.editor;
            const textarea: HTMLTextAreaElement | null = editor?.el instanceof HTMLTextAreaElement ? editor.el : null;

            // In a plain textarea, a cursor inside an existing block edits that block.
            const existing = textarea ? blockAt(textarea.value, textarea.selectionStart) : null;

            openForm(existing?.body, (body) => {
              const block = `[guide]\n${body}\n[/guide]`;

              if (existing) {
                editor.insertBetween(existing.start, existing.end, block);
                return;
              }

              // On a line of its own: FoF Rich Text only reads the block there.
              const before = editor.getLastNChars(1);
              editor.insertAtCursor((before && before !== '\n' ? '\n\n' : '') + block + '\n', false);
            });
          },
        },
        app.translator.trans('ernestdefoe-stepwise.lib.composer.button')
      ),
      -6
    );
  });
});
