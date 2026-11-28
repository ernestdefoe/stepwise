import app from 'flarum/forum/app';
import { emptyDraft, serialize, type Draft } from '../common/source';
import { NODE, openForm } from './node';

/**
 * Remix: start a new discussion from a copy of this guide, marked as based on
 * it ("Based on another guide" links back, resolved as each reader).
 *
 * The copy is rebuilt from the CARD, which anyone who can read the guide can
 * see, so remixing never needs the post's source (which only its editors get).
 * Raw values ride on data attributes the server wrote for this (Configure).
 */

function duration(seconds: number): string {
  const d = Math.floor(seconds / 86400);
  const h = Math.floor((seconds % 86400) / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const s = seconds % 60;
  return [d && `${d}d`, h && `${h}h`, m && `${m}m`, s && `${s}s`].filter(Boolean).join('') || '';
}

const money = (minor?: string) => (minor ? String(Number(minor) / 100) : '');
const text = (el: Element | null | undefined) => el?.textContent?.trim() ?? '';

/** A step's text with its timers written back as `[30m]`. */
function stepText(body: Element): string {
  const copy = body.cloneNode(true) as HTMLElement;
  copy.querySelectorAll<HTMLElement>('.Guide-timer').forEach((timer) => timer.replaceWith(`[${duration(Number(timer.dataset.seconds))}]`));
  return text(copy);
}

export function fromCard(card: HTMLElement, postId: number): Draft {
  const draft = emptyDraft();
  const items = (selector: string) =>
    Array.from(card.querySelectorAll(`${selector} .Guide-item`), (item) => text(item.querySelector('.Guide-checkText') ?? item));

  draft.title = text(card.querySelector('.Guide-title'));
  draft.difficulty = card.dataset.difficulty ?? '';
  draft.time = card.dataset.time ? duration(Number(card.dataset.time)) : '';
  draft.cost = money(card.dataset.cost);
  draft.yields = text(card.querySelector('.Guide-yields'));
  draft.image = card.querySelector<HTMLImageElement>('.Guide-cover')?.getAttribute('src') ?? '';
  draft.basedOn = String(postId);
  draft.description = text(card.querySelector('.Guide-description'));
  draft.before = items('.Guide-list--before');
  draft.tools = items('.Guide-list--tools');
  draft.materials = items('.Guide-list--materials');
  draft.groups = Array.from(card.querySelectorAll<HTMLElement>('.Guide-group'), (group) => ({
    title: text(group.querySelector('.Guide-groupTitle')),
    time: group.dataset.time ? duration(Number(group.dataset.time)) : '',
    cost: money(group.dataset.cost),
    steps: Array.from(group.querySelectorAll('.Guide-step'), (step) => ({
      text: stepText(step.querySelector('.Guide-stepText') as Element),
      images: Array.from(step.querySelectorAll('.Guide-stepImage'), (img) => img.getAttribute('src') ?? ''),
      notes: Array.from(step.querySelectorAll<HTMLElement>('.Guide-note'), (note) => {
        const copy = note.cloneNode(true) as HTMLElement;
        copy.querySelector('.Guide-noteLabel')?.remove();
        return { kind: (/Guide-note--(tip|warning|note)/.exec(note.className)?.[1] ?? 'note') as any, text: text(copy) };
      }),
    })),
  }));

  return draft;
}

/**
 * Put a guide into whichever editor the composer runs: Scribe and FoF Rich Text
 * are TipTap and get the guide as a node, so it is a card from the start; the
 * plain composer gets the [guide] text.
 */
function insert(body: string): void {
  const driver = (app.composer as any).editor;
  const tiptap = driver?.editor;

  if (tiptap?.schema?.nodes?.[NODE]) {
    tiptap.chain().focus().insertContent({ type: NODE, attrs: { body } }).run();
    return;
  }

  const before = driver.getLastNChars(1);
  driver.insertAtCursor((before && before !== '\n' ? '\n\n' : '') + `[guide]\n${body}\n[/guide]\n`, false);
}

/** The composer's editor is built asynchronously (Scribe and Rich Text load a chunk first). */
function whenEditorReady(): Promise<void> {
  return new Promise((resolve, reject) => {
    const started = Date.now();
    const check = () => {
      if ((app.composer as any).editor) return resolve();
      if (Date.now() - started > 8000) return reject(new Error('composer did not open'));
      window.setTimeout(check, 100);
    };
    check();
  });
}

/** Opens the form with the copy; what the member keeps goes into a new discussion. */
export default function remix(card: HTMLElement, post: any): void {
  openForm(serialize(fromCard(card, Number(post.id()))), async (body) => {
    try {
      const sidebar = await flarum.reg.asyncModuleImport('flarum/forum/components/IndexSidebar');
      await (sidebar.default || sidebar).prototype.newDiscussionAction.call({});
      await whenEditorReady();
      insert(body);
    } catch {
      /* The composer did not open (signed out meanwhile): nothing was lost but the copy. */
    }
  });
}
