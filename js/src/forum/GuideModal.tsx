import app from 'flarum/forum/app';
/*
 * 🚨 FormModal, not Modal: in Flarum 2 the base Modal renders no <form>, so a
 * submit button inside it submits nothing and `onsubmit` is never called.
 */
import FormModal from 'flarum/common/components/FormModal';
import type { IInternalModalAttrs } from 'flarum/common/components/Modal';
import Button from 'flarum/common/components/Button';
import type Mithril from 'mithril';
import { trans } from '../common/trans';
import type { ApiItem } from '../common/api';
import { emptyDraft, emptyStep, parse, serialize, type Draft, type NoteKind } from '../common/source';

export interface GuideModalAttrs extends IInternalModalAttrs {
  /** The block's text when editing one; absent when inserting. */
  body?: string;
  /** Receives the block's text (without the [guide] wrapper). */
  onsubmit: (body: string) => void;
  /** 'remix': a copy of someone's guide, about to become the member's own. */
  mode?: 'remix';
}

type Tab = 'overview' | 'needs' | 'steps';
type ListKind = 'before' | 'tools' | 'materials';

/** Rows carry a stable key, never their editable text: a key that changes as you type loses focus (Mithril). */
interface Row {
  key: number;
  text: string;
}
interface StepRow {
  key: number;
  text: string;
  notes: { key: number; kind: NoteKind; text: string }[];
  images: Row[];
}
interface GroupRow {
  key: number;
  title: string;
  time: string;
  cost: string;
  steps: StepRow[];
}

let seq = 0;
const key = () => ++seq;

const t = trans('ernestdefoe-stepwise.lib.form.');
const cardText = trans('ernestdefoe-stepwise.forum.card.');

/**
 * The form behind every editor's Guide button: the plain composer, FoF Rich
 * Text and Scribe all open this, and all receive the same text back. Only how
 * that text is put into the post differs.
 */
export default class GuideModal extends FormModal<GuideModalAttrs> {
  tab: Tab = 'overview';
  draft: Draft = emptyDraft();
  lists: Record<ListKind, Row[]> = { before: [], tools: [], materials: [] };
  groups: GroupRow[] = [];
  uploading: string | null = null;

  oninit(vnode: Mithril.Vnode<GuideModalAttrs, this>) {
    super.oninit(vnode);

    this.draft = this.attrs.body ? parse(this.attrs.body) : emptyDraft();
    for (const kind of ['before', 'tools', 'materials'] as ListKind[]) this.lists[kind] = this.draft[kind].map((text) => ({ key: key(), text }));
    this.groups = this.draft.groups.map((group) => ({
      key: key(),
      title: group.title,
      time: group.time,
      cost: group.cost,
      steps: group.steps.map((step) => ({
        key: key(),
        text: step.text,
        notes: step.notes.map((note) => ({ key: key(), ...note })),
        images: step.images.map((text) => ({ key: key(), text })),
      })),
    }));
    if (!this.groups.length) this.groups.push(this.newGroup());
  }

  className() {
    return 'GuideModal Modal--large';
  }

  title() {
    return t(this.attrs.mode === 'remix' ? 'title_remix' : this.attrs.body ? 'title_edit' : 'title_new');
  }

  newGroup(): GroupRow {
    return { key: key(), title: '', time: '', cost: '', steps: [this.newStep()] };
  }

  newStep(): StepRow {
    return { key: key(), ...emptyStep(), notes: [], images: [] };
  }

  /**
   * An Add button puts the cursor in the field it added, so the member can type
   * straight away. The redraw and focus happen inside the click itself: a focus
   * from a later frame does not open the keyboard on iOS.
   */
  add(id: string, insert: () => void) {
    insert();
    m.redraw.sync();
    document.getElementById(id)?.focus();
  }

  content() {
    const tabs: Tab[] = ['overview', 'needs', 'steps'];

    return [
      <div className="GuideModal-tabs" role="tablist">
        {tabs.map((tab) => (
          <button
            type="button"
            role="tab"
            id={`guide-tab-${tab}`}
            aria-selected={String(this.tab === tab)}
            className={'GuideModal-tab' + (this.tab === tab ? ' is-active' : '')}
            onclick={() => {
              this.tab = tab;
            }}
          >
            {t(`tab_${tab}`)}
          </button>
        ))}
      </div>,
      <div className="Modal-body GuideModal-body" role="tabpanel" aria-labelledby={`guide-tab-${this.tab}`}>
        {this.tab === 'overview' ? this.overview() : this.tab === 'needs' ? this.needs() : this.steps()}
      </div>,
      <div className="Modal-footer GuideModal-footer">
        <span className="GuideModal-summary">{t('summary', { count: this.stepCount() })}</span>
        <Button type="submit" className="Button Button--primary" disabled={!!this.uploading}>
          {t(this.attrs.mode === 'remix' ? 'remix_start' : this.attrs.body ? 'save' : 'insert')}
        </Button>
      </div>,
    ];
  }

  stepCount(): number {
    return this.groups.reduce((sum, group) => sum + group.steps.filter((step) => step.text.trim()).length, 0);
  }

  field(id: string, label: string, input: Mithril.Children, help?: string) {
    return (
      <div className="Form-group">
        <label for={id}>{label}</label>
        {input}
        {help ? <div className="helpText">{help}</div> : null}
      </div>
    );
  }

  text(id: string, value: string, set: (value: string) => void, attrs: Record<string, unknown> = {}) {
    return <input id={id} className="FormControl" value={value} oninput={(e: InputEvent) => set((e.target as HTMLInputElement).value)} {...attrs} />;
  }

  overview() {
    const d = this.draft;

    return (
      <div className="Form">
        {this.field(
          'guide-title',
          t('name'),
          this.text('guide-title', d.title, (v) => (d.title = v), { maxlength: 200, placeholder: t('name_placeholder') })
        )}
        {this.field(
          'guide-description',
          t('description'),
          <textarea
            id="guide-description"
            className="FormControl"
            rows={3}
            value={d.description}
            oninput={(e: InputEvent) => (d.description = (e.target as HTMLTextAreaElement).value)}
          />
        )}
        {this.photo('guide-cover', t('cover'), d.image, (v) => (d.image = v))}
        {this.facts()}
        {this.field(
          'guide-yields',
          t('yields'),
          this.text('guide-yields', d.yields, (v) => (d.yields = v), { maxlength: 200, placeholder: t('yields_placeholder') })
        )}
      </div>
    );
  }

  /** Difficulty, total time and cost, side by side. */
  facts() {
    const d = this.draft;
    const levels = ['', '1', '2', '3', '4'];

    return (
      <div className="GuideModal-row">
        {this.field(
          'guide-difficulty',
          t('difficulty'),
          <span className="Select">
            <select
              id="guide-difficulty"
              className="Select-input FormControl"
              value={d.difficulty}
              onchange={(e: Event) => (d.difficulty = (e.target as HTMLSelectElement).value)}
            >
              {levels.map((level) => (
                <option value={level}>{level ? cardText(`level_${level}`) : t('difficulty_none')}</option>
              ))}
            </select>
            <i className="icon fas fa-sort Select-caret" aria-hidden="true" />
          </span>
        )}
        {this.field(
          'guide-time',
          t('time'),
          this.text('guide-time', d.time, (v) => (d.time = v), { placeholder: t('time_placeholder') }),
          t('time_help')
        )}
        {this.field(
          'guide-cost',
          t('cost', { currency: app.forum.attribute<string>('stepwiseCurrency') }),
          this.text('guide-cost', d.cost, (v) => (d.cost = v), { inputmode: 'decimal', placeholder: '0' })
        )}
      </div>
    );
  }

  needs() {
    return (
      <div className="Form">
        {(['before', 'tools', 'materials'] as ListKind[]).map((kind) => (
          <fieldset className="GuideModal-list">
            <legend>{t(`list_${kind}`)}</legend>
            <div className="helpText">{t(`list_${kind}_help`)}</div>
            {this.lists[kind].map((row, i) => (
              <div className="GuideModal-listRow" key={row.key}>
                {this.text(`guide-${kind}-${row.key}`, row.text, (v) => (row.text = v), {
                  'aria-label': t(`list_${kind}`) + ` ${i + 1}`,
                  maxlength: 500,
                })}
                {this.iconButton('fas fa-xmark', t('remove'), () => this.lists[kind].splice(i, 1))}
              </div>
            ))}
            <Button
              className="Button"
              icon="fas fa-plus"
              onclick={() => {
                const row = { key: key(), text: '' };
                this.add(`guide-${kind}-${row.key}`, () => this.lists[kind].push(row));
              }}
            >
              {t(`add_${kind}`)}
            </Button>
          </fieldset>
        ))}
      </div>
    );
  }

  steps() {
    let n = 0;

    return (
      <div className="Form GuideModal-steps">
        <div className="helpText">{t('steps_help')}</div>
        {this.groups.map((group, gi) => (
          <fieldset className="GuideModal-group" key={group.key}>
            <legend className="visually-hidden">{t('group', { n: gi + 1 })}</legend>
            <div className="GuideModal-groupHead">
              {this.text(`guide-group-${group.key}`, group.title, (v) => (group.title = v), {
                'aria-label': t('group_title'),
                placeholder: t('group_placeholder', { n: gi + 1 }),
              })}
              {this.text(`guide-group-time-${group.key}`, group.time, (v) => (group.time = v), {
                'aria-label': t('group_time'),
                placeholder: t('time_placeholder'),
                className: 'FormControl GuideModal-short',
              })}
              {this.text(`guide-group-cost-${group.key}`, group.cost, (v) => (group.cost = v), {
                'aria-label': t('group_cost'),
                placeholder: '$',
                inputmode: 'decimal',
                className: 'FormControl GuideModal-short',
              })}
              {this.moveButtons(this.groups, gi, t('group_title'))}
            </div>
            {group.steps.map((step, si) => this.step(group, step, si, ++n))}
            <Button
              className="Button"
              icon="fas fa-plus"
              onclick={() => {
                const step = this.newStep();
                this.add(`guide-step-${step.key}`, () => group.steps.push(step));
              }}
            >
              {t('add_step')}
            </Button>
          </fieldset>
        ))}
        <Button
          className="Button"
          icon="fas fa-layer-group"
          onclick={() => {
            const group = this.newGroup();
            this.add(`guide-group-${group.key}`, () => this.groups.push(group));
          }}
        >
          {t('add_group')}
        </Button>
      </div>
    );
  }

  step(group: GroupRow, step: StepRow, index: number, n: number) {
    return (
      <div className="GuideModal-step" key={step.key}>
        <span className="GuideModal-stepNumber" aria-hidden="true">
          {n}
        </span>
        <textarea
          id={`guide-step-${step.key}`}
          className="FormControl"
          rows={2}
          aria-label={t('step', { n })}
          placeholder={t('step_placeholder')}
          value={step.text}
          oninput={(e: InputEvent) => (step.text = (e.target as HTMLTextAreaElement).value)}
        />
        <div className="GuideModal-attach">
          {this.attachments(step)}
          {this.stepActions(group, step, index, n)}
        </div>
      </div>
    );
  }

  /** A step's tips, warnings, notes and photos. */
  attachments(step: StepRow) {
    return [
      step.notes.map((note, i) => (
        <div className={`GuideModal-note GuideModal-note--${note.kind}`} key={note.key}>
          <span className="GuideModal-noteKind">{t(`note_${note.kind}`)}</span>
          {this.text(`guide-note-${note.key}`, note.text, (v) => (note.text = v), { 'aria-label': t(`note_${note.kind}`), maxlength: 500 })}
          {this.iconButton('fas fa-xmark', t('remove'), () => step.notes.splice(i, 1))}
        </div>
      )),
      step.images.map((image, i) => (
        <div className="GuideModal-stepImage" key={image.key}>
          {this.photo(
            `guide-image-${image.key}`,
            t('step_photo'),
            image.text,
            (v) => (image.text = v),
            () => step.images.splice(i, 1)
          )}
        </div>
      )),
    ];
  }

  /** Add a tip, warning, note or photo; duplicate, move or delete the step. */
  stepActions(group: GroupRow, step: StepRow, index: number, n: number) {
    return (
      <div className="GuideModal-adds">
        {(['tip', 'warning', 'note'] as NoteKind[]).map((kind) => (
          <Button
            className="Button Button--text"
            icon="fas fa-plus"
            onclick={() => {
              const note = { key: key(), kind, text: '' };
              this.add(`guide-note-${note.key}`, () => step.notes.push(note));
            }}
          >
            {t(`note_${kind}`)}
          </Button>
        ))}
        <Button
          className="Button Button--text"
          icon="fas fa-camera"
          onclick={() => {
            const image = { key: key(), text: '' };
            this.add(`guide-image-${image.key}`, () => step.images.push(image));
          }}
        >
          {t('step_photo')}
        </Button>
        <Button
          className="Button Button--text"
          icon="far fa-copy"
          onclick={() => {
            const copy = { ...this.newStep(), text: step.text };
            this.add(`guide-step-${copy.key}`, () => group.steps.splice(index + 1, 0, copy));
          }}
        >
          {t('duplicate')}
        </Button>
        {this.moveTo(group, index)}
        {this.moveButtons(group.steps, index, t('step', { n }))}
        {this.iconButton('fas fa-trash', t('remove_step'), () => {
          group.steps.splice(index, 1);
          if (!group.steps.length) group.steps.push(this.newStep());
        })}
      </div>
    );
  }

  /** Move the step to the end of another group. */
  moveTo(group: GroupRow, index: number) {
    const others = this.groups.filter((g) => g !== group);
    if (!others.length) return null;

    return (
      <span className="Select GuideModal-moveTo">
        <select
          className="Select-input FormControl"
          aria-label={t('move_to')}
          onchange={(e: Event) => {
            const target = this.groups.find((g) => String(g.key) === (e.target as HTMLSelectElement).value);
            if (target) target.steps.push(...group.steps.splice(index, 1));
            if (!group.steps.length) group.steps.push(this.newStep());
          }}
        >
          <option value="">{t('move_to')}</option>
          {others.map((g) => (
            <option value={String(g.key)}>{g.title.trim() || t('group_placeholder', { n: this.groups.indexOf(g) + 1 })}</option>
          ))}
        </select>
        <i className="icon fas fa-sort Select-caret" aria-hidden="true" />
      </span>
    );
  }

  moveButtons<T>(list: T[], index: number, label: string) {
    const move = (to: number) => {
      const [item] = list.splice(index, 1);
      list.splice(to, 0, item);
    };

    return (
      <span className="GuideModal-move">
        {this.iconButton('fas fa-chevron-up', t('move_up', { name: label }), () => move(index - 1), index === 0)}
        {this.iconButton('fas fa-chevron-down', t('move_down', { name: label }), () => move(index + 1), index === list.length - 1)}
      </span>
    );
  }

  iconButton(icon: string, label: string, onclick: () => void, disabled = false) {
    return <Button className="Button Button--icon Button--flat" icon={icon} aria-label={label} title={label} onclick={onclick} disabled={disabled} />;
  }

  /** A picture: uploaded here (when the member may) or a web address (when the admin allows them). */
  photo(id: string, label: string, value: string, set: (value: string) => void, remove?: () => void) {
    const canUpload = !!app.forum.attribute('canUploadGuidePhotos');
    const urls = app.forum.attribute('stepwiseImageUrls') !== false;

    return (
      <div className="Form-group GuideModal-photo">
        <label for={id}>{label}</label>
        <div className="GuideModal-photoRow">
          {/^https?:\/\//i.test(value) ? <img className="GuideModal-preview" src={value} alt="" /> : null}
          {urls ? this.text(id, value, set, { type: 'url', inputmode: 'url', placeholder: 'https://' }) : null}
          {canUpload ? (
            <label className={'Button GuideModal-upload' + (this.uploading === id ? ' disabled' : '')}>
              <i className="icon fas fa-upload Button-icon" aria-hidden="true" />
              <span className="Button-label">{t(this.uploading === id ? 'uploading' : 'upload')}</span>
              <input
                id={urls ? undefined : id}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                className="GuideModal-file"
                disabled={!!this.uploading}
                onchange={(e: Event) => {
                  const input = e.target as HTMLInputElement;
                  if (input.files?.[0]) this.upload(id, input.files[0], set);
                  input.value = '';
                }}
              />
            </label>
          ) : null}
          {remove || value ? this.iconButton('fas fa-xmark', t('remove'), remove ?? (() => set(''))) : null}
        </div>
      </div>
    );
  }

  upload(id: string, file: File, set: (value: string) => void) {
    // Mirrors Photos\PhotoValidator, to save a pointless upload; the server checks the bytes.
    const max = app.forum.attribute<number>('stepwisePhotoMaxMb');
    if (!/^image\/(jpeg|png|webp)$/.test(file.type) || file.size > max * 1024 * 1024) {
      this.alertAttrs = { type: 'error', content: t('photo_invalid', { max }) };
      return;
    }

    const body = new FormData();
    body.append('photo', file);
    this.uploading = id;
    this.alertAttrs = null;

    app
      .request<ApiItem<{ url: string }>>({
        method: 'POST',
        url: app.forum.attribute('apiUrl') + '/guide-photos',
        serialize: (raw: FormData) => raw,
        body,
      })
      .then((response) => set(response.data.attributes.url))
      .catch(() => {
        /* app.request already showed the error. */
      })
      .finally(() => {
        this.uploading = null;
        m.redraw();
      });
  }

  onsubmit(e: SubmitEvent) {
    e.preventDefault();

    const draft: Draft = {
      ...this.draft,
      before: this.lists.before.map((row) => row.text),
      tools: this.lists.tools.map((row) => row.text),
      materials: this.lists.materials.map((row) => row.text),
      groups: this.groups.map((group) => ({
        title: group.title,
        time: group.time,
        cost: group.cost,
        steps: group.steps.map((step) => ({
          text: step.text,
          notes: step.notes.map(({ kind, text }) => ({ kind, text })),
          images: step.images.map((row) => row.text),
        })),
      })),
    };

    if (!draft.title.trim() && !this.stepCount()) {
      this.alertAttrs = { type: 'error', content: t('empty') };
      return;
    }

    this.attrs.onsubmit(serialize(draft));
    this.hide();
  }
}
