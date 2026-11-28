import app from 'flarum/forum/app';
import extractText from 'flarum/common/utils/extractText';
import { parse } from '../common/source';

/**
 * The card as the composer preview shows it.
 *
 * The preview is rendered by s9e's JavaScript alone; the server's Render never
 * sees it. So this draws an approximation from the same text: the title, the
 * facts as written, what you need, and the steps with their groups.
 *
 * 🚨 Called by s9e from the template's `data-s9e-livepreview-onrender`, on the
 * NEW element, synchronously, before the diff. It must not be async: whatever
 * it has not done by the time it returns, the diff throws away.
 */

function label(key: string): string {
  return extractText(app.translator.trans(`ernestdefoe-stepwise.forum.card.${key}`));
}

function el<K extends keyof HTMLElementTagNameMap>(tag: K, className: string, text?: string): HTMLElementTagNameMap[K] {
  const node = document.createElement(tag);
  node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

function list(kind: string, title: string | null, items: string[]): HTMLElement {
  const box = el('div', `Guide-list Guide-list--${kind}`);
  if (title) box.append(el('h5', 'Guide-listTitle', title));
  const ul = el('ul', 'Guide-items');
  items.forEach((item) => ul.append(el('li', 'Guide-item', item)));
  box.append(ul);
  return box;
}

function section(kind: string, ...children: HTMLElement[]): HTMLElement {
  const box = el('section', `Guide-section Guide-section--${kind}`);
  box.append(el('h4', 'Guide-sectionTitle', label(kind)), ...children);
  return box;
}

export default function preview(source: HTMLElement): void {
  const draft = parse(source.textContent || '');
  const parts: HTMLElement[] = [];

  if (draft.title) parts.push(el('h3', 'Guide-title', draft.title));

  const facts = el('dl', 'Guide-facts');
  for (const [key, value] of [
    ['time', draft.time],
    ['cost', draft.cost],
    ['yields', draft.yields],
  ]) {
    if (!value) continue;
    const fact = el('div', `Guide-fact Guide-fact--${key}`);
    fact.append(el('dt', '', label(key)), el('dd', '', value));
    facts.append(fact);
  }
  if (facts.childElementCount) parts.push(facts);
  if (draft.description) parts.push(el('div', 'Guide-description', draft.description));
  if (draft.before.length) parts.push(section('before', list('before', null, draft.before)));
  if (draft.tools.length || draft.materials.length) {
    const lists = [];
    if (draft.tools.length) lists.push(list('tools', label('tools'), draft.tools));
    if (draft.materials.length) lists.push(list('materials', label('materials'), draft.materials));
    parts.push(section('needs', ...lists));
  }

  let n = 0;
  const groups = draft.groups.map((group) => {
    const box = el('div', 'Guide-group');
    if (group.title) box.append(el('h5', 'Guide-groupTitle', group.title));
    const ol = el('ol', 'Guide-steps');
    group.steps.forEach((step) => {
      const li = el('li', 'Guide-step');
      li.append(el('span', 'Guide-stepNumber', String(++n)), el('div', 'Guide-stepText', step.text));
      step.notes.forEach((note) => li.append(el('div', `Guide-note Guide-note--${note.kind}`, `${label(note.kind)} ${note.text}`)));
      ol.append(li);
    });
    box.append(ol);
    return box;
  });
  if (groups.length) parts.push(section('steps', ...groups));

  source.replaceChildren(...parts);
  source.className = 'Guide-source Guide-source--card';
  source.parentElement?.classList.add('Guide--preview');
}
