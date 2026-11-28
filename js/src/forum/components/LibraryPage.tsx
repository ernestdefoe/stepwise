import app from 'flarum/forum/app';
import Page from 'flarum/common/components/Page';
import Button from 'flarum/common/components/Button';
import LoadingIndicator from 'flarum/common/components/LoadingIndicator';
import Link from 'flarum/common/components/Link';
import extractText from 'flarum/common/utils/extractText';
import type Mithril from 'mithril';

/**
 * /guides: every guide the reader may see, as cards, with filters (title
 * words, tag, difficulty, time, an item you need) and, for members, the guides
 * they have started. Paged from /api/guide-cards (Search\GuideSearcher);
 * nothing is loaded until someone opens the page.
 */

interface Card {
  postId: number;
  position: number;
  number: number;
  discussionSlug: string;
  title: string;
  image: string | null;
  difficulty: number | null;
  totalSeconds: number | null;
  costMinor: number | null;
  stepCount: number;
  basedOnPostId: number | null;
  author: { username: string; displayName: string; avatarUrl: string | null } | null;
  tags?: { name: string; slug: string; color: string | null; icon: string | null }[];
  progress: { step: number; done: number; completed: boolean } | null;
}

const PAGE = 24;
const TIMES = [1800, 3600, 7200, 14400];
const SORTS = ['-postId', 'totalSeconds', 'stepCount'];

function t(key: string, params: Record<string, any> = {}): string {
  return extractText(app.translator.trans(`ernestdefoe-stepwise.forum.library.${key}`, params));
}

export function duration(seconds: number): string {
  const units: [number, string][] = [
    [86400, 'days'],
    [3600, 'hours'],
    [60, 'minutes'],
  ];
  const parts: string[] = [];
  let rest = seconds;
  for (const [size, unit] of units) {
    const count = Math.floor(rest / size);
    rest %= size;
    if (count) parts.push(extractText(app.translator.trans(`ernestdefoe-stepwise.forum.card.duration.${unit}`, { count })));
  }
  return parts.slice(0, 2).join(' ') || extractText(app.translator.trans('ernestdefoe-stepwise.forum.card.duration.minutes', { count: 1 }));
}

function money(minor: number): string {
  try {
    return new Intl.NumberFormat(app.translator.getLocale?.() || undefined, {
      style: 'currency',
      currency: app.forum.attribute<string>('stepwiseCurrency') || 'USD',
    }).format(minor / 100);
  } catch {
    return String(minor / 100);
  }
}

/** Core components this page builds on, loaded through the registry: some live in lazy chunks. */
export let PageStructure: any;
export let IndexSidebar: any;

export async function loadCore(): Promise<void> {
  const [structure, sidebar] = await Promise.all([
    flarum.reg.asyncModuleImport('flarum/forum/components/PageStructure'),
    flarum.reg.asyncModuleImport('flarum/forum/components/IndexSidebar'),
  ]);
  PageStructure = structure.default || structure;
  IndexSidebar = sidebar.default || sidebar;
}

export default class LibraryPage extends Page {
  cards: Card[] = [];
  started: Card[] = [];
  loading = true;
  more = false;
  filters: Record<string, string> = { title: '', tag: '', difficulty: '', time: '', needs: '' };
  sort = '-postId';
  private debounce = 0;
  private ticket = 0;

  oninit(vnode: Mithril.Vnode) {
    super.oninit(vnode);
    app.history.push('stepwise.library', t('title'));
    this.bodyClass = 'App--guides';
    this.load(0);
    if (app.session.user) this.loadStarted();
  }

  oncreate(vnode: Mithril.VnodeDOM) {
    super.oncreate(vnode);
    app.setTitle(t('title'));
    app.setTitleCount(0);
  }

  request(params: Record<string, any>): Promise<Card[] & { more?: boolean }> {
    return app.request<any>({ method: 'GET', url: `${app.forum.attribute('apiUrl')}/guide-cards`, params }).then((res) =>
      Object.assign(
        res.data.map((item: any) => item.attributes as Card),
        { more: !!res.links?.next }
      )
    );
  }

  load(offset: number) {
    const ticket = ++this.ticket;
    const filter: Record<string, string> = {};
    for (const [key, value] of Object.entries(this.filters)) if (value.trim()) filter[key] = value.trim();

    this.loading = true;
    this.request({ filter, sort: this.sort, page: { offset, limit: PAGE, total: 0 } })
      .then((cards) => {
        // A slower, older search must not overwrite a newer one.
        if (ticket !== this.ticket) return;
        this.cards = offset ? this.cards.concat(cards) : cards;
        this.more = !!cards.more;
      })
      .catch(() => {
        /* app.request already showed the error. */
      })
      .finally(() => {
        if (ticket === this.ticket) this.loading = false;
        m.redraw();
      });
  }

  loadStarted() {
    this.request({ filter: { started: '1' }, page: { limit: 4, total: 0 } })
      .then((cards) => (this.started = cards))
      .catch(() => {
        /* The strip is a shortcut: the library works without it. */
      })
      .finally(() => m.redraw());
  }

  set(key: string, value: string, debounce = false) {
    this.filters[key] = value;
    window.clearTimeout(this.debounce);
    if (debounce) this.debounce = window.setTimeout(() => this.load(0), 300);
    else this.load(0);
  }

  view() {
    return (
      <PageStructure className="LibraryPage" sidebar={() => <IndexSidebar />}>
        <div className="LibraryPage-head">
          <h2 className="LibraryPage-title">{t('title')}</h2>
        </div>
        {this.toolbar()}
        {this.started.length ? this.continueStrip() : null}
        {this.cards.length ? (
          <ul className="LibraryPage-grid">{this.cards.map((card) => this.card(card))}</ul>
        ) : this.loading ? null : (
          <p className="LibraryPage-empty">{t(Object.values(this.filters).some(Boolean) ? 'no_results' : 'empty')}</p>
        )}
        {this.loading ? (
          <LoadingIndicator />
        ) : this.more ? (
          <div className="LibraryPage-more">
            <Button className="Button" onclick={() => this.load(this.cards.length)}>
              {t('load_more')}
            </Button>
          </div>
        ) : null}
      </PageStructure>
    );
  }

  toolbar() {
    const select = (key: string, label: string, options: [string, string][]) => (
      <select
        className="FormControl LibraryPage-filter"
        aria-label={label}
        value={this.filters[key]}
        onchange={(e: Event) => this.set(key, (e.target as HTMLSelectElement).value)}
      >
        <option value="">{label}</option>
        {options.map(([value, text]) => (
          <option value={value}>{text}</option>
        ))}
      </select>
    );

    // Option keys are strings so the browser never re-sorts them (rules: numeric object keys sort first).
    const tags = (app.store.all('tags') as any[]).filter((tag) => tag.position?.() !== null);
    const levels: [string, string][] = ['1', '2', '3', '4'].map((n) => [
      n,
      extractText(app.translator.trans(`ernestdefoe-stepwise.forum.card.level_${n}`)),
    ]);
    const times: [string, string][] = TIMES.map((s) => [String(s), t('under', { time: duration(s) })]);

    return (
      <div className="LibraryPage-toolbar">
        <input
          className="FormControl LibraryPage-search"
          type="search"
          placeholder={t('search_placeholder')}
          aria-label={t('search_placeholder')}
          value={this.filters.title}
          oninput={(e: InputEvent) => this.set('title', (e.target as HTMLInputElement).value, true)}
        />
        <div className="LibraryPage-filters">
          {tags.length
            ? select(
                'tag',
                t('all_tags'),
                tags.sort((a, b) => (a.position() ?? 999) - (b.position() ?? 999)).map((tag) => [tag.slug(), tag.name()])
              )
            : null}
          {select('difficulty', t('any_difficulty'), levels)}
          {select('time', t('any_time'), times)}
          <input
            className="FormControl LibraryPage-needs"
            type="search"
            placeholder={t('needs_placeholder')}
            aria-label={t('needs_placeholder')}
            value={this.filters.needs}
            oninput={(e: InputEvent) => this.set('needs', (e.target as HTMLInputElement).value, true)}
          />
          <select
            className="FormControl LibraryPage-sort"
            aria-label={t('sort')}
            value={this.sort}
            onchange={(e: Event) => {
              this.sort = (e.target as HTMLSelectElement).value;
              this.load(0);
            }}
          >
            {SORTS.map((sort) => (
              <option value={sort}>{t(`sort_${sort.replace('-', '')}`)}</option>
            ))}
          </select>
        </div>
      </div>
    );
  }

  continueStrip() {
    return (
      <section className="LibraryPage-continue">
        <h3>{t('continue')}</h3>
        <ul>
          {this.started.map((card) => (
            <li key={`${card.postId}-${card.position}`}>
              <Link href={this.url(card)} className="LibraryPage-continueItem">
                <span className="LibraryPage-continueThumb">
                  {card.image ? <img src={card.image} alt="" loading="lazy" /> : <i className="icon fas fa-list-check" aria-hidden="true" />}
                </span>
                <span className="LibraryPage-continueText">
                  <b>{card.title}</b>
                  <small>{t('continue_step', { step: card.progress?.step ?? 1, count: card.stepCount })}</small>
                  {this.meter(card)}
                </span>
              </Link>
            </li>
          ))}
        </ul>
      </section>
    );
  }

  url(card: Card): string {
    return app.route('discussion.near', { id: card.discussionSlug, near: card.number });
  }

  meter(card: Card) {
    const done = card.progress?.done ?? 0;
    return (
      <span className="Guide-progressBar" aria-hidden="true">
        <i style={{ width: `${card.stepCount ? Math.round((done / card.stepCount) * 100) : 0}%` }} />
      </span>
    );
  }

  card(card: Card) {
    const tag = card.tags?.[0];

    return (
      <li key={`${card.postId}-${card.position}`} className="LibraryPage-item">
        <Link href={this.url(card)} className="LibraryPage-card">
          <span className="LibraryPage-image">
            {card.image ? (
              <img src={card.image} alt="" loading="lazy" decoding="async" />
            ) : (
              <i className="icon fas fa-list-check" aria-hidden="true" />
            )}
          </span>
          <span className="LibraryPage-body">
            {tag || card.basedOnPostId ? (
              <span className="LibraryPage-badges">
                {tag ? (
                  <span className="LibraryPage-tag" style={tag.color ? { '--tag-bg': tag.color } : undefined}>
                    {tag.name}
                  </span>
                ) : null}
                {card.basedOnPostId ? <span className="LibraryPage-remix">{t('remix')}</span> : null}
              </span>
            ) : null}
            <span className="LibraryPage-cardTitle">{card.title}</span>
            <span className="LibraryPage-facts">
              {card.difficulty ? (
                <span
                  className={`Guide-dots Guide-dots--small`}
                  data-level={card.difficulty}
                  title={extractText(app.translator.trans(`ernestdefoe-stepwise.forum.card.level_${card.difficulty}`))}
                >
                  <i />
                  <i />
                  <i />
                  <i />
                </span>
              ) : null}
              {card.totalSeconds ? (
                <span>
                  <i className="icon far fa-clock" aria-hidden="true" /> {duration(card.totalSeconds)}
                </span>
              ) : null}
              {card.costMinor !== null ? (
                <span>
                  <i className="icon fas fa-coins" aria-hidden="true" /> {money(card.costMinor)}
                </span>
              ) : null}
              <span>
                <i className="icon fas fa-list-ol" aria-hidden="true" /> {t('steps', { count: card.stepCount })}
              </span>
            </span>
            {card.progress ? this.meter(card) : null}
            {card.author ? (
              <span className="LibraryPage-by">
                {card.author.avatarUrl ? (
                  <img className="Avatar" src={card.author.avatarUrl} alt="" loading="lazy" />
                ) : (
                  <span className="Avatar">{card.author.displayName.charAt(0).toUpperCase()}</span>
                )}{' '}
                {card.author.displayName}
              </span>
            ) : null}
          </span>
        </Link>
      </li>
    );
  }
}
