/**
 * A guide's text as the form edits it, read from and written back to the one
 * format every editor stores (src/Guide.php documents it).
 *
 * The SERVER is the reader that matters: this only has to round-trip what the
 * form writes, and keep what it does not understand (an unknown header line,
 * a note kind from a later version) instead of dropping it.
 */

export type NoteKind = 'tip' | 'warning' | 'note';

export interface Step {
  text: string;
  notes: { kind: NoteKind; text: string }[];
  images: string[];
}

export interface Group {
  title: string;
  time: string;
  cost: string;
  steps: Step[];
}

export interface Draft {
  title: string;
  difficulty: string;
  time: string;
  cost: string;
  yields: string;
  image: string;
  basedOn: string;
  description: string;
  before: string[];
  tools: string[];
  materials: string[];
  groups: Group[];
  /** Header lines this version does not know, kept as written. */
  extra: string[];
}

const KEYS: Record<string, keyof Draft> = {
  title: 'title',
  difficulty: 'difficulty',
  time: 'time',
  cost: 'cost',
  yields: 'yields',
  image: 'image',
  'based-on': 'basedOn',
};

const SECTIONS = ['before', 'tools', 'materials', 'steps'];

export function emptyDraft(): Draft {
  return {
    title: '',
    difficulty: '',
    time: '',
    cost: '',
    yields: '',
    image: '',
    basedOn: '',
    description: '',
    before: [],
    tools: [],
    materials: [],
    groups: [],
    extra: [],
  };
}

export function emptyStep(): Step {
  return { text: '', notes: [], images: [] };
}

export function emptyGroup(title = ''): Group {
  return { title, time: '', cost: '', steps: [emptyStep()] };
}

/** "Prepare the hole [15m] [$2]:" → its title and estimate; null for any other line. */
export function heading(line: string): { title: string; time: string; cost: string } | null {
  if (!line.endsWith(':') || line.length > 120) return null;

  let text = line.slice(0, -1).trimEnd();
  let time = '';
  let cost = '';
  let m: RegExpExecArray | null;

  while ((m = /\s*\[([^\]]{1,14})\]$/.exec(text))) {
    const token = m[1].trim();
    if (token.startsWith('$')) cost = token.slice(1).trim();
    else if (/^[0-9dhms ]+$/i.test(token)) time = token;
    else break;
    text = text.slice(0, -m[0].length);
  }

  const title = text.trim();
  return title ? { title, time, cost } : null;
}

export function parse(body: string): Draft {
  const draft = emptyDraft();
  const description: string[] = [];
  let state = 'head';
  let seen = false;

  for (const raw of body.replace(/\r\n?/g, '\n').split('\n')) {
    const line = raw.trim();
    const section = /^\[(\/?)(before|tools|materials|steps)\]$/i.exec(line);

    if (section) {
      state = section[1] === '/' ? 'text' : section[2].toLowerCase();
      continue;
    }

    if (state === 'head') {
      if (line === '') {
        if (seen) state = 'text';
        continue;
      }
      const kv = /^([a-z][a-z0-9-]{0,29})\s*:\s*(.*)$/i.exec(line);
      if (kv && (KEYS[kv[1].toLowerCase()] || seen)) {
        const key = KEYS[kv[1].toLowerCase()];
        if (key) (draft as any)[key] = kv[2].trim();
        else draft.extra.push(line);
        seen = true;
        continue;
      }
      state = 'text';
    }

    if (state === 'text') {
      if (line !== '' || (description.length && description[description.length - 1] !== '')) description.push(line);
    } else if (state === 'steps') {
      if (line) stepLine(draft, line);
    } else if (line && SECTIONS.includes(state)) {
      (draft as any)[state].push(line.replace(/^[-*•+]\s+/, ''));
    }
  }

  draft.description = description.join('\n').trim();
  return draft;
}

function stepLine(draft: Draft, raw: string): void {
  const line = raw.replace(/^(?:[-*•+]|\d{1,3}[.)])\s+/, '');
  const group = heading(line);

  if (group) {
    draft.groups.push({ ...group, steps: [] });
    return;
  }

  const last = draft.groups[draft.groups.length - 1];
  const step = last?.steps[last.steps.length - 1];
  const extra = /^(tip|warning|note|image)\s*:\s*(.+)$/i.exec(line);

  if (step && extra) {
    const kind = extra[1].toLowerCase();
    if (kind === 'image') step.images.push(extra[2].trim());
    else step.notes.push({ kind: kind as NoteKind, text: extra[2].trim() });
    return;
  }

  if (!last) draft.groups.push({ title: '', time: '', cost: '', steps: [] });
  draft.groups[draft.groups.length - 1].steps.push({ text: line, notes: [], images: [] });
}

/** One line, whatever was typed: a newline would end the step (or the header) early. */
const flat = (text: string) => text.replace(/\s*\n+\s*/g, ' ').trim();

export function serialize(draft: Draft): string {
  const out: string[] = [];
  const head: [string, string][] = [
    ['title', draft.title],
    ['difficulty', draft.difficulty],
    ['time', draft.time],
    ['cost', draft.cost],
    ['yields', draft.yields],
    ['image', draft.image],
    ['based-on', draft.basedOn],
  ];

  for (const [key, value] of head) if (flat(value)) out.push(`${key}: ${flat(value)}`);
  out.push(...draft.extra);

  // A description that opens with "Word:" would be read as a header line: a blank line first keeps it text.
  if (draft.description.trim()) out.push('', draft.description.trim());

  for (const kind of ['before', 'tools', 'materials'] as const) {
    const items = draft[kind].map(flat).filter(Boolean);
    if (items.length) out.push('', `[${kind}]`, ...items, `[/${kind}]`);
  }

  const steps: string[] = [];
  for (const group of draft.groups) {
    const filled = group.steps.filter((step) => flat(step.text));
    if (!filled.length) continue;

    const title = flat(group.title).replace(/:+$/, '');
    if (title) steps.push(`${title}${flat(group.time) ? ` [${flat(group.time)}]` : ''}${flat(group.cost) ? ` [$${flat(group.cost)}]` : ''}:`);

    for (const step of filled) {
      // A step that itself ends in ":" would read as a group heading.
      steps.push(flat(step.text).replace(/:$/, ':​'));
      for (const image of step.images) if (flat(image)) steps.push(`image: ${flat(image)}`);
      for (const note of step.notes) if (flat(note.text)) steps.push(`${note.kind}: ${flat(note.text)}`);
    }
  }
  if (steps.length) out.push('', '[steps]', ...steps, '[/steps]');

  return out.join('\n').replace(/^\n+/, '');
}

/** The title alone, for the editor card: cheap enough to run on every repaint. */
export function titleOf(body: string): string {
  return /^\s*title\s*:\s*(.+)$/im.exec(body)?.[1].trim() ?? '';
}
