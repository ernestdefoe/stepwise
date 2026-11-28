import app from 'flarum/forum/app';
import Component from 'flarum/common/Component';
import type Mithril from 'mithril';
import { setPlace, t, type Guide } from './card';
import { addTimer } from './timer';
import { flush } from './progress';

/**
 * Reading mode: the guide one step at a time, full screen, in big type.
 *
 * Next marks the step done and moves on; Back moves back. Arrow keys, a swipe
 * on phones and Esc to close. The steps list sits beside the step on wide
 * screens; what you need is a drawer. The screen is kept awake where the
 * browser allows it. Every move is saved (card.ts setPlace): the server for
 * members, the browser for guests.
 *
 * The step's content is the server's own rendered HTML, CLONED from the card
 * (never rebuilt from text), so it is exactly what the card shows.
 */

interface Step {
  n: number;
  group: string;
  body: HTMLElement;
}

interface Attrs {
  guide: Guide;
  close: () => void;
}

function steps(card: HTMLElement): Step[] {
  return Array.from(card.querySelectorAll<HTMLElement>('.Guide-step')).map((step) => {
    const body = (step.querySelector('.Guide-stepBody') as HTMLElement).cloneNode(true) as HTMLElement;
    // A timer that already became a button on the card goes back to its plain form, and is made a button anew here.
    body.querySelectorAll<HTMLElement>('.Guide-timer--button').forEach((button) => {
      const span = document.createElement('span');
      span.className = 'Guide-timer';
      span.dataset.seconds = button.dataset.seconds || '';
      span.dataset.label = button.dataset.label || '';
      span.textContent = button.dataset.label || '';
      button.replaceWith(span);
    });

    return {
      n: Number(step.dataset.step),
      group: step.closest('.Guide-group')?.querySelector('.Guide-groupTitle')?.textContent ?? '',
      body,
    };
  });
}

class ReadingMode extends Component<Attrs> {
  steps: Step[] = [];
  finished = false;
  needsOpen = false;
  private lock: any = null;
  private swipeX: number | null = null;
  private returnFocus: Element | null = null;

  oninit(vnode: Mithril.Vnode<Attrs, this>) {
    super.oninit(vnode);
    this.steps = steps(this.attrs.guide.card);
    this.returnFocus = document.activeElement;
    this.attrs.guide.listeners.push(this.repaint);
  }

  oncreate(vnode: Mithril.VnodeDOM<Attrs, this>) {
    super.oncreate(vnode);
    document.documentElement.classList.add('Guide-readingOpen');
    document.addEventListener('keydown', this.onkey);
    document.addEventListener('visibilitychange', this.wake);
    this.wake();
    this.placeBody();
    (this.element.querySelector('.Guide-readingStep') as HTMLElement | null)?.focus();
  }

  onupdate() {
    this.placeBody();
  }

  onremove() {
    document.documentElement.classList.remove('Guide-readingOpen');
    document.removeEventListener('keydown', this.onkey);
    document.removeEventListener('visibilitychange', this.wake);
    this.lock?.release?.().catch(() => {
      /* Already released by the browser. */
    });
    const listeners = this.attrs.guide.listeners;
    listeners.splice(listeners.indexOf(this.repaint), 1);
    flush();
    (this.returnFocus as HTMLElement | null)?.focus?.();
  }

  repaint = () => m.redraw();

  /** Keep the screen on while a guide is open (Screen Wake Lock), again after the tab comes back. */
  wake = () => {
    const wakeLock = (navigator as any).wakeLock;
    if (!wakeLock || document.visibilityState !== 'visible') return;
    wakeLock
      .request('screen')
      .then((lock: any) => (this.lock = lock))
      .catch(() => {
        /* Not allowed here (battery saver, an iframe): the screen dims as usual. */
      });
  };

  onkey = (e: KeyboardEvent) => {
    if (e.target instanceof HTMLInputElement || e.target instanceof HTMLTextAreaElement) return;
    if (e.key === 'ArrowRight') {
      e.preventDefault();
      this.next();
    } else if (e.key === 'ArrowLeft') {
      e.preventDefault();
      this.back();
    } else if (e.key === 'Escape') {
      e.preventDefault();
      this.attrs.close();
    }
  };

  get current(): number {
    return Math.min(Math.max(1, this.attrs.guide.place.step), this.steps.length);
  }

  next() {
    const n = this.current;
    const done = [...this.attrs.guide.place.done, n];
    if (n >= this.steps.length) {
      setPlace(this.attrs.guide, { done, step: n });
      this.finished = true;
    } else {
      setPlace(this.attrs.guide, { done, step: n + 1 });
    }
    m.redraw();
  }

  back() {
    if (this.finished) {
      this.finished = false;
    } else if (this.current > 1) {
      setPlace(this.attrs.guide, { step: this.current - 1 });
    }
    m.redraw();
  }

  go(n: number) {
    this.finished = false;
    setPlace(this.attrs.guide, { step: n });
    this.needsOpen = false;
    m.redraw();
  }

  /** The current step's cloned body goes into its slot after each draw; Mithril never owns it. */
  placeBody() {
    const slot = this.element.querySelector<HTMLElement>('.Guide-readingBody');
    const step = this.steps[this.current - 1];
    if (!slot || !step || slot.dataset.step === String(step.n)) return;
    slot.dataset.step = String(step.n);
    const body = step.body.cloneNode(true) as HTMLElement;
    body.querySelectorAll<HTMLElement>('.Guide-timer[data-seconds]').forEach(addTimer);
    slot.replaceChildren(...Array.from(body.childNodes));
  }

  view() {
    const guide = this.attrs.guide;
    const title = guide.card.querySelector('.Guide-title')?.textContent ?? '';

    return (
      <div
        className="Guide-reading"
        role="dialog"
        aria-modal="true"
        aria-label={title || t('reading.label')}
        onpointerdown={(e: PointerEvent) => {
          this.swipeX = e.pointerType === 'touch' ? e.clientX : null;
        }}
        onpointerup={(e: PointerEvent) => this.swipe(e)}
      >
        {this.header(title)}
        {this.meter()}
        <div className="Guide-readingMain">
          {this.rail()}
          {this.finished ? this.finish() : this.stepView()}
        </div>
        {this.footer()}
        {this.needsOpen ? this.needs() : null}
      </div>
    );
  }

  swipe(e: PointerEvent) {
    if (this.swipeX === null) return;
    const dx = e.clientX - this.swipeX;
    this.swipeX = null;
    if (Math.abs(dx) < 60) return;
    if (dx < 0) this.next();
    else this.back();
  }

  header(title: string) {
    const awake = !!(navigator as any).wakeLock;

    return (
      <div className="Guide-readingTop">
        <button
          type="button"
          className="Button Button--icon Button--flat"
          aria-label={t('reading.close')}
          title={t('reading.close')}
          onclick={() => this.attrs.close()}
        >
          <i className="icon fas fa-xmark Button-icon" aria-hidden="true" />
        </button>
        <span className="Guide-readingTitle">{title}</span>
        {awake ? (
          <span className="Guide-readingAwake">
            <i className="icon far fa-sun" aria-hidden="true" /> {t('reading.awake')}
          </span>
        ) : null}
        {this.attrs.guide.card.querySelector('.Guide-section--needs') ? (
          <button
            type="button"
            className="Button Button--icon Button--flat"
            aria-label={t('reading.needs')}
            title={t('reading.needs')}
            aria-expanded={String(this.needsOpen)}
            onclick={() => {
              this.needsOpen = !this.needsOpen;
            }}
          >
            <i className="icon fas fa-toolbox Button-icon" aria-hidden="true" />
          </button>
        ) : null}
      </div>
    );
  }

  meter() {
    const { done } = this.attrs.guide.place;

    return (
      <div className="Guide-readingMeter" aria-hidden="true">
        {this.steps.map((step, i) => (
          <i
            className={[
              done.includes(step.n) ? 'is-done' : '',
              !this.finished && step.n === this.current ? 'is-current' : '',
              i && this.steps[i - 1].group !== step.group ? 'is-newGroup' : '',
            ].join(' ')}
          />
        ))}
      </div>
    );
  }

  rail() {
    const { done } = this.attrs.guide.place;
    let group: string | null = null;

    return (
      <nav className="Guide-readingRail" aria-label={t('reading.steps')}>
        {this.steps.map((step) => {
          const heading = step.group !== group && step.group ? <h6 className="Guide-readingRailGroup">{step.group}</h6> : null;
          group = step.group;
          const text = step.body.querySelector('.Guide-stepText')?.textContent ?? '';
          const state = done.includes(step.n) ? 'is-done' : !this.finished && step.n === this.current ? 'is-current' : '';

          return [
            heading,
            <button
              type="button"
              className={`Guide-readingRailStep ${state}`}
              aria-current={state === 'is-current' ? 'step' : undefined}
              onclick={() => this.go(step.n)}
            >
              <b>{done.includes(step.n) ? '✓' : step.n}</b>
              <span>{text}</span>
            </button>,
          ];
        })}
      </nav>
    );
  }

  stepView() {
    const step = this.steps[this.current - 1];

    return (
      <section className="Guide-readingStep" tabindex="-1" aria-live="polite">
        <p className="Guide-readingWhere">
          {step?.group ? `${step.group} · ` : ''}
          {t('reading.step_of', { n: this.current, count: this.steps.length })}
        </p>
        <div className="Guide-readingBody" />
      </section>
    );
  }

  finish() {
    return (
      <section className="Guide-readingStep Guide-readingDone" tabindex="-1" aria-live="polite">
        <i className="icon fas fa-circle-check" aria-hidden="true" />
        <h3>{t('reading.done_title')}</h3>
        <p>{t(app.session.user ? 'reading.done_saved' : 'reading.done_local', { count: this.steps.length })}</p>
        <button type="button" className="Button Button--primary" onclick={() => this.attrs.close()}>
          {t('reading.done_close')}
        </button>
      </section>
    );
  }

  footer() {
    const last = this.current >= this.steps.length;

    return (
      <div className="Guide-readingNav">
        <span className="Guide-readingHint">{t('reading.hint')}</span>
        <button type="button" className="Button Guide-readingBack" disabled={this.current <= 1 && !this.finished} onclick={() => this.back()}>
          {t('reading.back')}
        </button>
        {this.finished ? null : (
          <button type="button" className="Button Button--primary Guide-readingNext" onclick={() => this.next()}>
            {last ? t('reading.finish') : t('reading.next')}
          </button>
        )}
      </div>
    );
  }

  /** What you need, as the card lists it (its ticks included, read live). */
  needs() {
    const lists = Array.from(this.attrs.guide.card.querySelectorAll<HTMLElement>('.Guide-section--needs .Guide-list'));

    return (
      <aside className="Guide-readingNeeds" aria-label={t('reading.needs')}>
        {lists.map((list) => (
          <div>
            <h5>{list.querySelector('.Guide-listTitle')?.textContent}</h5>
            <ul>
              {Array.from(list.querySelectorAll<HTMLElement>('.Guide-item')).map((item) => (
                <li className={item.classList.contains('is-got') ? 'is-got' : ''}>{item.textContent}</li>
              ))}
            </ul>
          </div>
        ))}
      </aside>
    );
  }
}

/** Opens reading mode over the page; closing removes it and gives focus back. */
export default function open(guide: Guide): void {
  const root = document.createElement('div');
  root.className = 'Guide-readingRoot';
  document.body.appendChild(root);

  // A finished guide opens at the start, ready to read again.
  if (guide.place.completed) setPlace(guide, { step: 1, done: [] });

  const close = () => {
    m.mount(root, null);
    root.remove();
  };

  m.mount(root, { view: () => <ReadingMode guide={guide} close={close} /> });
}
