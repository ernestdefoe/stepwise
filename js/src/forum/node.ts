import app from 'flarum/forum/app';
import extractText from 'flarum/common/utils/extractText';
import { NODE } from '../common/scribeButton';

export { NODE };

/**
 * The guide block inside a WYSIWYG editor: Scribe and FoF Rich Text are both
 * TipTap, so both get this one node.
 *
 * An atom: the editor never edits the guide's text inline. It shows a card with
 * the title, and the card's Edit button opens the same form the plain composer
 * uses.
 *
 * 🚨 Built from the `Node` the HOST editor hands us, never from an import of
 * `@tiptap/core`: that would put ~430KB into forum.js for every visitor, and
 * give the node a second ProseMirror the editor silently refuses.
 */

/** Scribe's element: src/Formatter/ScribeElement.php aliases the same one. */
export const ELEMENT = 'menu';

/** The title alone, for the editor card. Here rather than in common/source so forum.js does not carry the whole text model. */
function titleOf(body: string): string {
  return /^\s*title\s*:\s*(.+)$/im.exec(body)?.[1].trim() ?? '';
}

function t(key: string, params?: Record<string, string>): string {
  return extractText(app.translator.trans(`ernestdefoe-stepwise.lib.composer.${key}`, params ?? {}));
}

export function openForm(body: string | undefined, onsubmit: (body: string) => void, mode?: 'remix'): void {
  app.modal.show(() => import('./GuideModal'), { body, onsubmit, mode });
}

/** The card a guide shows inside the editor: its title and an Edit button that opens the form. */
function editorCard(): { dom: HTMLElement; title: HTMLElement; edit: HTMLButtonElement } {
  const dom = document.createElement('div');
  dom.className = 'Guide-editorCard';
  dom.contentEditable = 'false';

  const icon = document.createElement('i');
  icon.className = 'icon fas fa-list-check';
  icon.setAttribute('aria-hidden', 'true');

  const title = document.createElement('span');
  title.className = 'Guide-editorTitle';

  const edit = document.createElement('button');
  edit.type = 'button';
  edit.className = 'Button Button--link Guide-editorEdit';
  edit.textContent = t('card_edit');

  dom.append(icon, title, edit);

  return { dom, title, edit };
}

/** ProseMirror's node view for one guide: the card, kept in step with the node's text. */
function nodeView({ node, editor, getPos }: any) {
  let current = node;
  const { dom, title, edit } = editorCard();

  const paint = () => {
    const name = titleOf(current.attrs.body) || t('card_untitled');
    title.textContent = name;
    dom.setAttribute('aria-label', t('card_label', { title: name }));
  };

  const open = () =>
    openForm(current.attrs.body, (body) => {
      const pos = typeof getPos === 'function' ? getPos() : null;
      if (typeof pos !== 'number') return;
      editor
        .chain()
        .focus()
        .command(({ tr }: any) => {
          tr.setNodeMarkup(pos, undefined, { ...current.attrs, body });
          return true;
        })
        .run();
    });

  edit.addEventListener('click', (e) => {
    e.preventDefault();
    open();
  });
  dom.addEventListener('dblclick', open);
  paint();

  return {
    dom,
    update(updated: any) {
      if (updated.type !== current.type) return false;
      current = updated;
      paint();
      return true;
    },
    // The button is ours; ProseMirror should not treat its click as a selection.
    stopEvent: (event: Event) => (event.target as HTMLElement)?.closest?.('button') !== null,
    ignoreMutation: () => true,
  };
}

export function guideNode(Node: any): any {
  return Node.create({
    name: NODE,
    group: 'block',
    atom: true,
    draggable: true,
    selectable: true,

    addAttributes() {
      return {
        body: {
          default: '',
          parseHTML: (element: HTMLElement) => element.textContent || '',
          // Stored as the element's text, never as an attribute (see renderHTML).
          renderHTML: () => ({}),
        },
      };
    },

    /*
     * 🚨 `<menu>`, matching ScribeElement.php. Scribe drops any element its
     * formatter does not know at PARSE time, silently: change one side without
     * the other and posts save with the guide simply gone. A priority above
     * the list nodes, so a guide is never read as an empty list.
     */
    parseHTML() {
      return [{ tag: ELEMENT, priority: 60 }];
    },

    /*
     * The guide is the element's TEXT. As an attribute, the plugins Flarum runs
     * over a post (Autolink, HTMLEntities, Emoji) reach into the start tag and
     * tear it apart; as content, `ignoreTags` keeps them all out.
     */
    renderHTML({ node }: any) {
      return [ELEMENT, {}, node.attrs.body || ''];
    },

    addNodeView() {
      return nodeView;
    },
  });
}
