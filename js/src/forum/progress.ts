import app from 'flarum/forum/app';
import type { ApiList } from '../common/api';

interface CardProgress {
  postId: number;
  position: number;
  progress: { step: number; steps: number[]; fingerprint: string; completed: boolean } | null;
}

/**
 * Where a reader is in each guide: which steps are done, which step they are on.
 *
 * Members: saved on the server (`guide-progress`), read with the cards on the
 * page in ONE request. A save that fails (offline, a server hiccup) waits in
 * localStorage and is retried on the next page. Guests: localStorage only.
 *
 * `fingerprint` is a hash of the guide's steps: when the author changes them,
 * saved ticks no longer mean what they meant, so the guide starts again.
 */

export interface Place {
  step: number;
  done: number[];
  fingerprint: string;
  completed?: boolean;
}

const LOCAL = 'stepwise-progress:';
const PENDING = 'stepwise-pending';

function storage(): Storage | null {
  try {
    return window.localStorage;
  } catch {
    return null;
  }
}

function read<T>(key: string): T | null {
  try {
    return JSON.parse(storage()?.getItem(key) || 'null');
  } catch {
    return null;
  }
}

function write(key: string, value: unknown): void {
  try {
    if (value === null) storage()?.removeItem(key);
    else storage()?.setItem(key, JSON.stringify(value));
  } catch {
    /* Private mode or a full store: progress lasts for this page only. */
  }
}

export const keyOf = (postId: number, position: number) => `${postId}:${position}`;

/** A short hash of the steps' text, in the server's allowed shape (^[0-9a-z-]{1,16}$). */
export function fingerprint(text: string): string {
  let hash = 5381;
  for (let i = 0; i < text.length; i++) hash = ((hash << 5) + hash + text.charCodeAt(i)) | 0;
  return (hash >>> 0).toString(36);
}

const member = () => !!app.session.user;

/* ─── reading: one request for every card on the page ─── */

const known = new Map<string, Place | null>();
let queued = new Set<number>();
let flight: Promise<void> | null = null;

/** The reader's place in a guide, or null if they have not started it. */
export function load(postId: number, position: number): Promise<Place | null> {
  const key = keyOf(postId, position);

  if (!member()) return Promise.resolve(read<Place>(LOCAL + key));
  if (known.has(key)) return Promise.resolve(known.get(key) ?? null);

  queued.add(postId);
  flight ??= Promise.resolve().then(fetchQueued);

  return flight.then(() => known.get(key) ?? null);
}

async function fetchQueued(): Promise<void> {
  const ids = [...queued];
  queued = new Set();
  flight = null;
  retryPending();

  // Every card of these posts, page by page: a post can hold several guides.
  for (let i = 0; i < ids.length; i += 20) {
    const post = ids.slice(i, i + 20).join(',');
    for (let offset = 0; offset < 1000; offset += 50) {
      const page = await fetchPage(post, offset);
      for (const { attributes: a } of page.data) {
        const p = a.progress;
        known.set(keyOf(a.postId, a.position), p ? { step: p.step, done: p.steps ?? [], fingerprint: p.fingerprint, completed: p.completed } : null);
      }
      if (!page.links?.next) break;
    }
  }
}

/** One page of the reader's progress for some posts: only the three fields this needs. */
function fetchPage(post: string, offset: number): Promise<ApiList<CardProgress>> {
  return app
    .request<ApiList<CardProgress>>({
      method: 'GET',
      url: `${app.forum.attribute('apiUrl')}/guide-cards`,
      params: { filter: { post }, fields: { 'guide-cards': 'postId,position,progress' }, page: { offset, limit: 50, total: 0 } },
      errorHandler: () => {
        /* Progress is a convenience: the guide still reads without it. */
      },
    })
    .catch(() => ({ data: [] }));
}

/* ─── saving: debounced per guide, retried after a failure ─── */

const timers = new Map<string, number>();

export function save(postId: number, position: number, place: Place): void {
  const key = keyOf(postId, position);

  if (!member()) {
    write(LOCAL + key, place.done.length || place.step > 1 ? place : null);
    return;
  }

  known.set(key, place);
  window.clearTimeout(timers.get(key));
  timers.set(
    key,
    window.setTimeout(() => send(postId, position, place), 800)
  );
}

/** Now, not in 800 ms: the page may be about to go (reading mode closing, the tab hidden). */
export function flush(): void {
  timers.forEach((timer, key) => {
    window.clearTimeout(timer);
    const [postId, position] = key.split(':').map(Number);
    const place = known.get(key);
    if (place) send(postId, position, place);
  });
  timers.clear();
}

function send(postId: number, position: number, place: Place): void {
  timers.delete(keyOf(postId, position));

  app
    .request({
      method: 'POST',
      url: `${app.forum.attribute('apiUrl')}/guide-progress`,
      body: {
        data: { type: 'guide-progress', attributes: { postId, position, step: place.step, done: place.done, fingerprint: place.fingerprint } },
      },
      errorHandler: () => {
        /* Kept below and sent again on the next page. */
      },
    })
    .then(() => dropPending(postId, position))
    .catch((error: { status?: number }) => {
      // Only a failure that may pass next time waits (offline, a server error). A guide
      // that is gone or a save the server refused (404, 422) is dropped, not retried forever.
      const status = error?.status ?? 0;
      if (status && status < 500) {
        dropPending(postId, position);
        return;
      }
      const pending = read<Record<string, Place>>(PENDING) ?? {};
      pending[keyOf(postId, position)] = place;
      write(PENDING, pending);
    });
}

function dropPending(postId: number, position: number): void {
  const pending = read<Record<string, Place>>(PENDING);
  if (!pending || !pending[keyOf(postId, position)]) return;
  delete pending[keyOf(postId, position)];
  write(PENDING, Object.keys(pending).length ? pending : null);
}

function retryPending(): void {
  const pending = read<Record<string, Place>>(PENDING);
  if (!pending) return;
  for (const [key, place] of Object.entries(pending)) {
    const [postId, position] = key.split(':').map(Number);
    if (postId > 0 && position >= 0) send(postId, position, place);
  }
}
