import app from 'flarum/forum/app';
import extractText from 'flarum/common/utils/extractText';

/**
 * One-click step timers: `[30m]` in a step becomes a button that counts down,
 * pauses, and beeps (and buzzes on phones) when it is done. Used by the card
 * and by reading mode.
 */

function t(key: string, params?: Record<string, string>): string {
  return extractText(app.translator.trans(`ernestdefoe-stepwise.forum.timer.${key}`, params ?? {}));
}

let audio: AudioContext | null = null;

function beep(): void {
  try {
    audio ??= new AudioContext();
    for (let i = 0; i < 3; i++) {
      const osc = audio.createOscillator();
      const gain = audio.createGain();
      const at = audio.currentTime + i * 0.35;
      osc.frequency.value = 880;
      gain.gain.setValueAtTime(0.0001, at);
      gain.gain.exponentialRampToValueAtTime(0.3, at + 0.02);
      gain.gain.exponentialRampToValueAtTime(0.0001, at + 0.25);
      osc.connect(gain).connect(audio.destination);
      osc.start(at);
      osc.stop(at + 0.3);
    }
  } catch {
    /* No sound where the browser has no audio: the label still says it is done. */
  }

  navigator.vibrate?.([200, 100, 200]);
}

function clock(seconds: number): string {
  const s = Math.max(0, Math.ceil(seconds));
  const h = Math.floor(s / 3600);
  const m = Math.floor((s % 3600) / 60);
  const pad = (n: number) => String(n).padStart(2, '0');

  return (h ? `${h}:${pad(m)}` : String(m)) + ':' + pad(s % 60);
}

type State = 'idle' | 'running' | 'paused' | 'done';

function timerButton(total: number, label: string): { button: HTMLButtonElement; text: HTMLElement } {
  const button = document.createElement('button');
  button.type = 'button';
  button.className = 'Guide-timer Guide-timer--button';
  button.dataset.seconds = String(total);
  button.dataset.label = label;
  button.innerHTML = '<i class="icon far fa-clock" aria-hidden="true"></i><span class="Guide-timerText"></span>';

  return { button, text: button.lastElementChild as HTMLElement };
}

/** Turns a `.Guide-timer[data-seconds]` span into the timer button. */
export function addTimer(span: HTMLElement): void {
  const total = parseInt(span.dataset.seconds || '', 10);
  if (!Number.isFinite(total) || total <= 0) return;

  const label = span.dataset.label || span.textContent || '';
  const { button, text } = timerButton(total, label);
  const timer = { state: 'idle' as State, remaining: total, endsAt: 0, tick: 0 };

  const render = () => {
    button.dataset.state = timer.state;
    text.textContent = timer.state === 'idle' ? label : timer.state === 'done' ? t('done') : clock(timer.remaining);
    const aria = { idle: t('start', { time: label }), running: t('pause'), paused: t('resume'), done: t('reset') }[timer.state];
    button.setAttribute('aria-label', aria);
    button.title = aria;
  };

  button.addEventListener('click', (e) => {
    e.stopPropagation();
    toggle(timer, total, button, render);
    render();
  });

  render();
  span.replaceWith(button);
}

/** Start, pause, resume or reset, by the timer's state. Measured against the clock: a background tab's intervals crawl. */
function toggle(
  timer: { state: State; remaining: number; endsAt: number; tick: number },
  total: number,
  button: HTMLElement,
  render: () => void
): void {
  const stop = () => {
    window.clearInterval(timer.tick);
    timer.tick = 0;
  };

  if (timer.state === 'idle' || timer.state === 'paused') {
    timer.endsAt = Date.now() + timer.remaining * 1000;
    timer.state = 'running';
    timer.tick = window.setInterval(() => {
      timer.remaining = (timer.endsAt - Date.now()) / 1000;
      if (timer.remaining <= 0) {
        stop();
        timer.state = 'done';
        beep();
      }
      // A card that has left the page takes its timer with it.
      if (!button.isConnected) stop();
      render();
    }, 250);
    try {
      // Created inside the click, so the browser lets it make a sound later.
      audio ??= new AudioContext();
    } catch {
      /* No audio here: the timer still runs and shows when it is done. */
    }
  } else if (timer.state === 'running') {
    stop();
    timer.remaining = (timer.endsAt - Date.now()) / 1000;
    timer.state = 'paused';
  } else {
    timer.remaining = total;
    timer.state = 'idle';
  }
}
