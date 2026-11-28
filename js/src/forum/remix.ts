import app from 'flarum/forum/app';
import { emptyDraft, serialize, type Draft } from '../common/source';
import type Post from 'flarum/common/models/Post';
import { ELEMENT, openForm } from './node';
import { scribeEditorActive } from './scribe';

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
 * The guide as the composer's opening text, in the form its editor reads:
 * Scribe stores HTML, so the guide is its `<menu>` element (node.ts turns it into
 * a card); the plain composer and FoF Rich Text read the [guide] block.
 */
function opening(body: string): string {
  if (scribeEditorActive()) {
    const element = document.createElement(ELEMENT);
    element.textContent = body;
    return element.outerHTML;
  }

  return `[guide]\n${body}\n[/guide]\n`;
}

/** Opens the form with the copy; what the member keeps starts a new discussion. */
export default function remix(card: HTMLElement, post: Post): void {
  openForm(
    serialize(fromCard(card, Number(post.id()))),
    (body) => {
      flarum.reg
        .asyncModuleImport('flarum/forum/components/DiscussionComposer')
        .then((module: any) => {
          app.composer.load(module.default || module, { user: app.session.user, originalContent: opening(body) });
          app.composer.show();
        })
        .catch(() => {
          app.alerts.show({ type: 'error' }, app.translator.trans('ernestdefoe-stepwise.forum.card.remix_failed'));
        });
    },
    'remix'
  );
}
