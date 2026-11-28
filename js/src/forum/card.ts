import app from 'flarum/forum/app';
import extractText from 'flarum/common/utils/extractText';
import { addTimer } from './timer';
import { fingerprint, flush, load, save, type Place } from './progress';

/**
 * What a guide card does once it is on the page. The server already drew it
 * (Formatter\Card); this adds only what needs a reader: Start / Continue and
 * reading mode, ticks on steps and on what you need, timers, local currency,
 * Print and Remix.
 *
 * Runs on every refresh of a post (CommentPost.refreshContent), so a card that
 * is already set up is left alone.
 */

const READY = 'guideReady';

export function t(key: string, params?: Record<string, any>): string {
  return extractText(app.translator.trans(`ernestdefoe-stepwise.forum.card.${key}`, params ?? {}));
}

/** One guide on the page and the reader's place in it; the card and reading mode share it. */
export interface Guide {
  card: HTMLElement;
  postId: number;
  position: number;
  total: number;
  fingerprint: string;
  place: Place;
  /** Repaint everything that shows the place: the card's steps and controls, reading mode. */
  changed(): void;
  listeners: (() => void)[];
}

export default function decorate(root: HTMLElement | null | undefined, post?: any): void {
  if (!root) return;

  root.querySelectorAll<HTMLElement>('.Guide:not(.Guide--source)').forEach((card, position) => {
    if (card.dataset[READY]) return;
    card.dataset[READY] = '1';

    const postId = Number(post?.id?.() ?? 0);
    const guide = create(card, postId, position);

    anchors(guide, Number(post?.number?.() ?? 0));
    localiseCosts(card);
    addNeedsTicks(card, `${postId}:${position}`);
    addStepToggles(guide);
    card.querySelectorAll<HTMLElement>('.Guide-timer[data-seconds]').forEach(addTimer);
    addControls(guide, post);

    if (postId > 0) {
      load(postId, position).then((place) => {
        if (place && place.fingerprint === guide.fingerprint) guide.place = { ...place, fingerprint: guide.fingerprint };
        guide.changed();
      });
    }
  });
}

function create(card: HTMLElement, postId: number, position: number): Guide {
  const steps = card.querySelectorAll('.Guide-stepText');
  const guide: Guide = {
    card,
    postId,
    position,
    total: steps.length,
    fingerprint: fingerprint(Array.from(steps, (step) => step.textContent).join('\n')),
    place: { step: 1, done: [], fingerprint: '' },
    listeners: [],
    changed: () => guide.listeners.forEach((listener) => listener()),
  };
  guide.place.fingerprint = guide.fingerprint;

  return guide;
}

/** Save the reader's place (server or browser) and repaint every view of it. */
export function setPlace(guide: Guide, place: Partial<Place>): void {
  const done = [...new Set(place.done ?? guide.place.done)].filter((n) => n >= 1 && n <= guide.total).sort((a, b) => a - b);
  guide.place = { ...guide.place, ...place, done, fingerprint: guide.fingerprint, completed: done.length === guide.total };
  if (guide.postId > 0) save(guide.postId, guide.position, guide.place);
  guide.changed();
}

/**
 * Every step gets an address. The first guide of a discussion's first post gets
 * the short one (#step-3), which is also what its HowTo data points at.
 */
function anchors(guide: Guide, number: number): void {
  const prefix = number === 1 && guide.position === 0 ? 'step-' : `guide-${guide.postId}-${guide.position}-step-`;
  guide.card.querySelectorAll<HTMLElement>('.Guide-step').forEach((step) => (step.id = prefix + step.dataset.step));
}

/** The server wrote "$15.00" (or "15 USD"); the reader's own locale writes it their way. */
function localiseCosts(card: HTMLElement): void {
  const currency = app.forum.attribute<string>('stepwiseCurrency') || 'USD';
  const locale = app.translator.getLocale?.() || undefined;
  try {
    card.querySelectorAll<HTMLElement>('.Guide-cost[data-cost], .Guide-groupCost[data-cost]').forEach((el) => {
      const minor = parseInt(el.dataset.cost || '', 10);
      // Whole amounts without cents ("$15"), others with them ("$12.50").
      if (Number.isFinite(minor))
        el.textContent = new Intl.NumberFormat(locale, { style: 'currency', currency, minimumFractionDigits: minor % 100 ? 2 : 0 }).format(
          minor / 100
        );
    });
  } catch {
    /* An unknown currency code: the server's text stays. */
  }
}

/* ───────── ticks on "You'll need": this browser only, for a day ───────── */

const NEEDS = 'stepwise-needs:';
const NEEDS_TTL = 24 * 3600 * 1000;

function addNeedsTicks(card: HTMLElement, key: string): void {
  const items = card.querySelectorAll<HTMLElement>('.Guide-section--needs .Guide-item');
  if (!items.length) return;

  let saved: { t: number; i: number[] } | null = null;
  try {
    saved = JSON.parse(window.localStorage.getItem(NEEDS + key) || 'null');
  } catch {
    /* No storage: ticks last for this page. */
  }
  if (saved && Date.now() - saved.t > NEEDS_TTL) saved = null;

  const boxes: HTMLInputElement[] = [];
  const store = () => {
    const ticked = boxes.flatMap((box, i) => (box.checked ? [i] : []));
    try {
      if (ticked.length) window.localStorage.setItem(NEEDS + key, JSON.stringify({ t: Date.now(), i: ticked }));
      else window.localStorage.removeItem(NEEDS + key);
    } catch {
      /* No storage: ticks last for this page. */
    }
  };

  items.forEach((item, index) => {
    const box = document.createElement('input');
    box.type = 'checkbox';
    box.className = 'Guide-check';
    box.checked = !!saved?.i.includes(index);

    const label = document.createElement('label');
    label.className = 'Guide-checkLabel';
    const text = document.createElement('span');
    text.className = 'Guide-checkText';
    text.append(...Array.from(item.childNodes));
    label.append(box, text);
    item.append(label);

    const mark = () => item.classList.toggle('is-got', box.checked);
    box.addEventListener('change', () => {
      mark();
      store();
    });
    mark();
    boxes.push(box);
  });
}

/* ───────── steps: the number is the tick ───────── */

function addStepToggles(guide: Guide): void {
  const steps = Array.from(guide.card.querySelectorAll<HTMLElement>('.Guide-step'));

  steps.forEach((step) => {
    const n = Number(step.dataset.step);
    const number = step.querySelector<HTMLElement>('.Guide-stepNumber');
    if (!number) return;

    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'Guide-stepNumber Guide-stepToggle';
    button.textContent = String(n);
    button.addEventListener('click', () => {
      const done = guide.place.done.includes(n) ? guide.place.done.filter((d) => d !== n) : [...guide.place.done, n];
      setPlace(guide, { done, step: Math.min(guide.total, Math.max(n + (done.includes(n) ? 1 : 0), 1)) });
    });
    number.replaceWith(button);
  });

  guide.listeners.push(() => {
    steps.forEach((step) => {
      const n = Number(step.dataset.step);
      const done = guide.place.done.includes(n);
      step.classList.toggle('is-done', done);
      step.classList.toggle('is-current', !guide.place.completed && n === guide.place.step && guide.place.done.length > 0);
      const button = step.querySelector<HTMLElement>('.Guide-stepToggle');
      if (button) {
        button.setAttribute('aria-pressed', String(done));
        button.setAttribute('aria-label', t(done ? 'step_undo' : 'step_done', { n }));
        button.textContent = done ? '✓' : String(n);
      }
    });
  });
}

/* ───────── Start / Continue, progress, Remix, Print ───────── */

function addControls(guide: Guide, post: any): void {
  const bar = document.createElement('div');
  bar.className = 'Guide-controls';

  const start = button('Button Button--primary Guide-start', 'fas fa-book-open', '');
  start.addEventListener('click', () => openReading(guide));

  const meter = document.createElement('div');
  meter.className = 'Guide-progress';
  meter.innerHTML = '<span class="Guide-progressBar"><i></i></span><span class="Guide-progressText"></span>';

  const reset = button('Button Button--link Guide-reset', '', t('reset'));
  reset.addEventListener('click', () => setPlace(guide, { step: 1, done: [] }));

  const tools = document.createElement('div');
  tools.className = 'Guide-tools';
  const print = button('Button Button--icon Button--flat', 'fas fa-print', '', t('print'));
  print.addEventListener('click', () => printCard(guide.card));
  tools.append(print);

  if (post && app.session.user && app.forum.attribute('canStartDiscussion')) {
    const remix = button('Button Button--icon Button--flat', 'fas fa-code-branch', '', t('remix'));
    remix.addEventListener('click', () => import('./remix').then((module) => module.default(guide.card, post)));
    tools.append(remix);
  }

  bar.append(start, meter, reset, tools);
  (guide.card.querySelector('.Guide-facts') ?? guide.card.querySelector('.Guide-title'))?.after(bar);

  guide.listeners.push(() => paintControls(guide, start, meter, reset));
  paintControls(guide, start, meter, reset);
}

function paintControls(guide: Guide, start: HTMLElement, meter: HTMLElement, reset: HTMLElement): void {
  const { done, step, completed } = guide.place;
  const label = completed ? t('read_again') : done.length ? t('continue', { step, count: guide.total }) : t('start');

  (start.querySelector('.Guide-buttonLabel') as HTMLElement).textContent = label;
  (meter.querySelector('i') as HTMLElement).style.width = `${guide.total ? Math.round((done.length / guide.total) * 100) : 0}%`;
  (meter.querySelector('.Guide-progressText') as HTMLElement).textContent = done.length
    ? t(app.session.user ? 'done_saved' : 'done_local', { done: done.length, count: guide.total })
    : t('steps_count', { count: guide.total });
  meter.classList.toggle('is-started', done.length > 0);
  reset.hidden = done.length === 0;
}

function button(className: string, icon: string, label: string, aria?: string): HTMLButtonElement {
  const el = document.createElement('button');
  el.type = 'button';
  el.className = className;
  if (icon) el.innerHTML = `<i class="icon ${icon} Button-icon" aria-hidden="true"></i>`;
  const text = document.createElement('span');
  text.className = 'Button-label Guide-buttonLabel';
  text.textContent = label;
  if (label || !aria) el.append(text);
  if (aria) {
    el.setAttribute('aria-label', aria);
    el.title = aria;
  }
  return el;
}

function openReading(guide: Guide): void {
  import('./reading').then((reading) => reading.default(guide));
}

// Leaving the page saves now rather than in 800 ms.
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'hidden') flush();
});

/**
 * Print this guide and nothing else: a copy goes into a container of its own
 * at the top of <body>, and the print stylesheet hides every other child.
 */
function printCard(card: HTMLElement): void {
  const root = document.createElement('div');
  root.className = 'Guide-printRoot';

  const copy = card.cloneNode(true) as HTMLElement;
  copy.classList.add('Guide--print');
  copy.querySelectorAll('.is-done, .is-got, .is-current').forEach((el) => el.classList.remove('is-done', 'is-got', 'is-current'));
  root.appendChild(copy);

  const source = document.createElement('p');
  source.className = 'Guide-printSource';
  source.textContent = window.location.href;
  root.appendChild(source);

  document.body.appendChild(root);
  document.body.classList.add('Guide-printing');

  const done = () => {
    root.remove();
    document.body.classList.remove('Guide-printing');
    window.removeEventListener('afterprint', done);
  };
  window.addEventListener('afterprint', done);
  window.print();
}
