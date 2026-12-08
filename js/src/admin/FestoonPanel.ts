import app from 'flarum/admin/app';
import Component from 'flarum/common/Component';
import Button from 'flarum/common/components/Button';
import Select from 'flarum/common/components/Select';
import Switch from 'flarum/common/components/Switch';

type Stream = (value?: string) => string;
type Look = Record<string, any> & { id: string; group: string };

interface Attrs {
  timezone: Stream;
  parts: Stream;
  looks: Stream;
  custom: Stream;
}

interface Data {
  looks: Look[];
  next: Record<string, [string, string] | null>;
  today: string | null;
  timezone: string;
  timezones: string[];
  options: Record<'garland' | 'ornament' | 'corner' | 'hat' | 'effect' | 'motion' | 'speed' | 'intensity' | 'strength' | 'area', string[]>;
  falling: string[];
  motions: Record<string, { seconds: number; timing: string; origin: string; frames: Record<string, string> }>;
  speeds: Record<string, number>;
  intl: boolean;
  sticky: boolean;
  pins: Record<string, string>;
}

type Found = { id: string; title: string };

const PARTS = ['colors', 'header', 'effects', 'hats', 'ornaments', 'trims'];
const GROUPS = ['holidays', 'seasons', 'world', 'days', 'custom'];
const SLOTS = ['garland', 'ornament', 'corner', 'hat', 'effect'] as const;

const t = (key: string, params: Record<string, any> = {}) => app.translator.trans(`ernestdefoe-festoon.admin.${key}`, params);

const parse = <T>(stream: Stream, fallback: T): T => {
  try {
    const v = JSON.parse(stream() || '');
    return v && typeof v === 'object' ? v : fallback;
  } catch {
    return fallback;
  }
};

const day = (ymd: string) =>
  new Date(ymd + 'T12:00:00').toLocaleDateString(app.translator.getLocale() || undefined, { month: 'long', day: 'numeric', year: 'numeric' });

const ymd = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;

const shift = (s: string, days: number) => {
  const d = new Date(s + 'T12:00:00');
  d.setDate(d.getDate() + days);
  return d;
};

/** The same 0 to 60 the server holds Days before and after to. */
const clamp = (v: any) => Math.max(0, Math.min(60, Number(v) || 0));

/** The next window of a month-and-day rule ("MM-DD" to "MM-DD"), opened early and held late. */
const yearly = (from: string, to: string, before: number, after: number): [string, string] | null => {
  const today = ymd(new Date());
  const year = new Date().getFullYear();
  for (const y of [year - 1, year, year + 1]) {
    const start = shift(`${y}-${from}`, -before);
    const end = shift(`${y}-${to}`, after);
    if (end < start) end.setFullYear(end.getFullYear() + 1); // December 21 to March 19
    if (ymd(end) >= today) return [ymd(start), ymd(end)];
  }
  return null;
};

/**
 * Every look in four groups, each with its next dates, a switch, Preview and
 * Edit. Changes are kept as small overrides on the built-in defaults, so a
 * look Festoon improves in a later version still gets the improvement unless
 * the administrator changed that very field.
 */
export default class FestoonPanel extends Component<Attrs> {
  data!: Data;
  overrides!: Record<string, Record<string, any>>;
  custom!: Record<string, any>[];
  open: string | null = null;
  /** The discussion search for each look's pin: what was typed, and what it found. */
  pinSearch: Record<string, { q: string; found: Found[]; timer?: number }> = {};

  oninit(vnode: any) {
    super.oninit(vnode);
    this.data = (app.data as any).festoon;
    this.overrides = parse(this.attrs.looks, {});
    this.custom = parse(this.attrs.custom, []);
  }

  /** The look as it stands now: server defaults, then unsaved edits on top. */
  look(id: string): Look {
    const base = this.data.looks.find((l) => l.id === id)!;
    if (base?.group === 'custom') return { ...base, ...this.customRow(id) };
    const o = this.overrides[id] || {};
    const date =
      base.date?.type === 'range'
        ? { ...base.date, ...(o.from ? { from: o.from } : {}), ...(o.to ? { to: o.to } : {}) }
        : base.date?.type === 'date' && o.md
          ? { ...base.date, md: o.md }
          : base.date;
    return { ...base, ...o, date };
  }

  customRow(id: string) {
    const row = this.custom.find((c) => 'custom-' + c.id === id) || {};
    return { ...row, date: { type: 'range', from: row.from || '01-01', to: row.to || '01-01' }, id };
  }

  change(id: string, field: string, value: any) {
    if (id.startsWith('custom-')) {
      const row = this.custom.find((c) => 'custom-' + c.id === id);
      if (row) row[field] = value;
      this.attrs.custom(JSON.stringify(this.custom));
    } else {
      this.overrides[id] = { ...(this.overrides[id] || {}), [field]: value };
      this.attrs.looks(JSON.stringify(this.overrides));
    }
  }

  name(look: Look): string {
    return look.group === 'custom' ? look.name || '' : (app.translator.trans(`ernestdefoe-festoon.lib.looks.${look.id}`) as any);
  }

  view() {
    const today = this.data.today ? this.look(this.data.today) : null;
    const allLooks = [
      ...this.data.looks.filter((l) => l.group !== 'custom'),
      ...this.custom.map((c) => ({ ...this.customRow('custom-' + c.id), group: 'custom' }) as Look),
    ];

    return m('.Festoon', [
      m('p.helpText', t('intro')),
      m('p.Festoon-today', today ? t('today', { name: this.name(today) }) : t('today_none')),
      !this.data.intl && m('.Alert.Alert--warning', t('no_intl')),
      this.timezoneField(),
      this.partsSection(),
      GROUPS.map((group) => this.groupSection(group, allLooks)),
    ]);
  }

  timezoneField() {
    return m('.Form-group', [
      m('label', t('timezone_label')),
      m(Select, {
        value: this.attrs.timezone() || this.data.timezone,
        options: Object.fromEntries(this.data.timezones.map((tz) => [tz, tz])),
        onchange: (v: string) => this.attrs.timezone(v),
      }),
      m('p.helpText', t('timezone_help')),
    ]);
  }

  /** The forum-wide switches for each kind of decoration. */
  partsSection() {
    const parts = parse<Record<string, boolean>>(this.attrs.parts, {});

    return [
      m('h3', t('parts.heading')),
      m(
        '.Festoon-parts',
        PARTS.map((p) =>
          m('.Festoon-part', [
            m(
              Switch,
              { state: parts[p] !== false, onchange: (v: boolean) => this.attrs.parts(JSON.stringify({ ...parts, [p]: v })) },
              t(`parts.${p}`)
            ),
            m('p.helpText', t(`parts.${p}_help`)),
          ])
        )
      ),
    ];
  }

  groupSection(group: string, allLooks: Look[]) {
    return m('section.Festoon-group', [
      m('h3', t(`groups.${group}`)),
      ['seasons', 'world', 'days', 'custom'].includes(group) && m('p.helpText', t(`groups.${group}_help`)),
      m(
        'ul.Festoon-looks',
        allLooks.filter((l) => l.group === group).map((l) => this.row(this.look(l.id)))
      ),
      group === 'custom' && m(Button, { className: 'Button', icon: 'fas fa-plus', onclick: () => this.add() }, t('look.add')),
    ]);
  }

  /**
   * When the look next runs, as it stands in the form. A month-and-day rule is
   * worked out here; a calculated date (Easter, Diwali and the rest) keeps the
   * server's answer, moved by however much Days before or after changed.
   */
  next(look: Look): [string, string] | null {
    const before = clamp(look.before);
    const after = clamp(look.after);
    const type = look.date?.type;

    if (type === 'range') return yearly(look.date.from, look.date.to, 0, 0);
    if (type === 'date') return yearly(look.date.md, look.date.md, before, after);

    const saved = this.data.next[look.id];
    const base = this.data.looks.find((l) => l.id === look.id)!;
    return saved ? [ymd(shift(saved[0], clamp(base.before) - before)), ymd(shift(saved[1], after - clamp(base.after)))] : null;
  }

  row(look: Look) {
    const next = this.next(look);
    const open = this.open === look.id;

    return m('li.Festoon-look', { key: look.id, className: look.enabled ? '' : 'is-off' }, [
      m('.Festoon-lookHead', [
        m('span.Festoon-swatch', { style: { background: `linear-gradient(135deg, ${look.primary} 50%, ${look.secondary} 50%)` } }),
        m('.Festoon-lookName', [
          m('strong', this.name(look) || '—'),
          this.data.today === look.id && m('span.Festoon-now', t('look.on_now')),
          m('small', next ? t('look.next', { start: day(next[0]), end: day(next[1]) }) : t('look.next_none')),
        ]),
        m(Switch, { state: !!look.enabled, onchange: (v: boolean) => this.change(look.id, 'enabled', v) }),
        m(
          Button,
          {
            className: 'Button Button--link',
            icon: 'fas fa-eye',
            onclick: () => window.open(app.forum.attribute('baseUrl') + '/?festoon=' + encodeURIComponent(look.id), '_blank'),
          },
          t('look.preview')
        ),
        m(Button, { className: 'Button Button--link', icon: 'fas fa-pen', onclick: () => (this.open = open ? null : look.id) }, t('look.edit')),
      ]),
      open && this.editor(look),
    ]);
  }

  set(id: string, field: string) {
    return (e: Event) => this.change(id, field, (e.target as HTMLInputElement).value);
  }

  num(id: string, field: string) {
    return (e: Event) => this.change(id, field, parseInt((e.target as HTMLInputElement).value, 10) || 0);
  }

  editor(look: Look) {
    const id = look.id;

    return m('.Festoon-editor', [
      look.group === 'custom' &&
        this.field(t('edit.name_label'), m('input.FormControl', { value: look.name || '', maxlength: 60, oninput: this.set(id, 'name') })),
      this.datesSection(look),
      m('.Festoon-row', [
        this.field(t('edit.primary_label'), m('input.FormControl[type=color]', { value: look.primary, oninput: this.set(id, 'primary') })),
        this.field(t('edit.secondary_label'), m('input.FormControl[type=color]', { value: look.secondary, oninput: this.set(id, 'secondary') })),
        this.field(
          t('edit.priority_label'),
          m('input.FormControl[type=number][min=0][max=100]', { value: look.priority, oninput: this.num(id, 'priority') })
        ),
      ]),
      m('p.helpText', t('edit.priority_help')),
      m(
        '.Festoon-row',
        SLOTS.map((slot) =>
          this.field(
            t(`edit.${slot}_label`),
            this.select(look, slot, this.data.options[slot], (o) => t(`options.${o}`))
          )
        )
      ),
      m('p.helpText', t('edit.slots_help')),
      this.data.falling.includes(look.effect) && [
        m('.Festoon-row', [
          this.field(
            t('edit.strength_label'),
            this.select(look, 'strength', this.data.options.strength, (o) => t(`edit.strength_${o}`), 'Festoon-strength')
          ),
          this.field(
            t('edit.area_label'),
            this.select(look, 'area', this.data.options.area, (o) => t(`edit.area_${o}`), 'Festoon-area')
          ),
        ]),
        m('p.helpText', t('edit.fall_help')),
      ],
      this.ownPicture(look),
      this.data.sticky && this.pinSection(look),
      this.trimSection(look),
      m('.Festoon-actions', [
        look.group === 'custom'
          ? m(Button, { className: 'Button Button--danger', icon: 'fas fa-trash', onclick: () => this.remove(id) }, t('look.delete'))
          : this.overrides[id] && m(Button, { className: 'Button', icon: 'fas fa-undo', onclick: () => this.reset(id) }, t('look.reset')),
      ]),
    ]);
  }

  /** Core's Select (its own height and caret), for one of the look's fields. Option keys are words, never numbers. */
  select(look: Look, field: string, options: string[], label: (o: string) => any, className = '') {
    return m(Select, {
      className,
      value: look[field],
      options: Object.fromEntries(options.map((o) => [o, label(o)])),
      onchange: (v: string) => this.change(look.id, field, v),
    });
  }

  /** A range's two ends, or a holiday's day and how long it is up around it. */
  datesSection(look: Look) {
    const id = look.id;
    const type = look.date?.type;
    const fields =
      type === 'range'
        ? [
            this.field(
              t('edit.from_label'),
              this.monthDay(look.date.from, (v) => this.change(id, 'from', v))
            ),
            this.field(
              t('edit.to_label'),
              this.monthDay(look.date.to, (v) => this.change(id, 'to', v))
            ),
          ]
        : [
            type === 'date' &&
              this.field(
                t('edit.day_label'),
                this.monthDay(look.date.md, (v) => this.change(id, 'md', v))
              ),
            this.field(
              t('edit.before_label'),
              m('input.FormControl[type=number][min=0][max=60]', { value: look.before, oninput: this.num(id, 'before') })
            ),
            this.field(
              t('edit.after_label'),
              m('input.FormControl[type=number][min=0][max=60]', { value: look.after, oninput: this.num(id, 'after') })
            ),
          ];

    return [
      m('.Festoon-row', fields),
      m('p.helpText', type === 'range' ? t('edit.dates_help') : type === 'date' ? t('edit.day_help') : t('edit.window_help')),
    ];
  }

  /** Your emoji or SVG picture: what it is, its size beside the name, and how it moves. */
  ownPicture(look: Look) {
    const id = look.id;
    const uses = (kind: string) => look.ornament === kind || look.corner === kind;

    return [
      uses('emoji') && [
        this.field(
          t('edit.emoji_label'),
          m('input.FormControl.Festoon-emoji', { value: look.emoji || '', maxlength: 32, oninput: this.set(id, 'emoji') })
        ),
        m('p.helpText', t('edit.emoji_help')),
      ],
      uses('svg') && [
        this.field(
          t('edit.svg_label'),
          m('textarea.FormControl.Festoon-svg', { value: look.svg || '', rows: 5, maxlength: 20000, spellcheck: false, oninput: this.set(id, 'svg') })
        ),
        m('p.helpText', t('edit.svg_help')),
      ],
      ['emoji', 'svg'].includes(look.ornament) && [
        this.field(
          t('edit.size_label'),
          m('input.FormControl.Festoon-size[type=number][min=16][max=64]', { value: look.size, oninput: this.num(id, 'size') })
        ),
        m('p.helpText', t('edit.size_help')),
      ],
      (uses('emoji') || uses('svg')) && [
        m('.Festoon-row', [
          this.field(
            t('edit.motion_label'),
            this.select(look, 'motion', this.data.options.motion, (o) => t(`edit.motion_${o}`), 'Festoon-motion')
          ),
          look.motion !== 'none' &&
            this.field(
              t('edit.speed_label'),
              this.select(look, 'speed', this.data.options.speed, (o) => t(`edit.speed_${o}`), 'Festoon-speed')
            ),
          !['none', 'spin'].includes(look.motion) &&
            this.field(
              t('edit.intensity_label'),
              this.select(look, 'intensity', this.data.options.intensity, (o) => t(`edit.intensity_${o}`), 'Festoon-intensity')
            ),
          this.preview(look),
        ]),
        m('p.helpText', t('edit.motion_help')),
      ],
    ];
  }

  /**
   * Your emoji or picture, moving as it will on the forum: the same keyframes,
   * speed and intensity the stylesheet gets. Still for an administrator whose
   * device asks for less motion, as it is for members.
   */
  preview(look: Look) {
    const kind = ['emoji', 'svg'].includes(look.ornament) ? look.ornament : look.corner;
    const preset = this.data.motions[look.motion];
    let piece: any = null;

    if (kind === 'emoji' && look.emoji) {
      piece = m('span.Festoon-previewPiece', look.emoji);
    } else if (kind === 'svg' && /<svg[\s>]/i.test(look.svg || '')) {
      // An <img> runs no script and loads nothing, whatever the code says.
      let svg = String(look.svg).replace(/currentColor/g, look.primary);
      if (!/xmlns=/.test(svg)) svg = svg.replace(/<svg/i, '<svg xmlns="http://www.w3.org/2000/svg"');
      piece = m('img.Festoon-previewPiece', { src: 'data:image/svg+xml,' + encodeURIComponent(svg), alt: '' });
    }

    if (!piece) return null;

    const name = `festoon-preview-${look.motion}-${look.intensity}`;
    const seconds = preset ? preset.seconds * (this.data.speeds[look.speed] ?? 1) : 0;

    return m('.Festoon-field.Festoon-previewField', [
      m('label', t('edit.preview_label')),
      m('.Festoon-preview', { title: t('edit.preview_label') }, [
        preset && m('style', `@keyframes ${name}{${preset.frames[look.intensity] ?? preset.frames.normal}}`),
        m(
          '.Festoon-previewMover',
          {
            style: preset
              ? { animation: `${name} ${Math.round(seconds * 100) / 100}s ${preset.timing}`, transformOrigin: preset.origin || undefined }
              : undefined,
          },
          piece
        ),
      ]),
    ]);
  }

  /** The discussion pinned while the look is up: search by title, pick one, or remove it. */
  pinSection(look: Look) {
    const id = look.id;
    const search = (this.pinSearch[id] ||= { q: '', found: [] });
    const title = this.data.pins[look.pin];

    const control = look.pin
      ? m('.Festoon-pinned', [
          m('i.fas.fa-thumbtack', { 'aria-hidden': 'true' }),
          m('span.Festoon-pinnedTitle', title || t('edit.pin_missing', { id: look.pin })),
          m(Button, { className: 'Button Button--link', icon: 'fas fa-times', onclick: () => this.change(id, 'pin', 0) }, t('edit.pin_remove')),
        ])
      : [
          m('input.FormControl.Festoon-pinSearch[type=search]', {
            value: search.q,
            placeholder: t('edit.pin_placeholder'),
            'aria-label': t('edit.pin_label'),
            oninput: (e: Event) => this.searchDiscussions(id, (e.target as HTMLInputElement).value),
          }),
          search.found.length > 0 &&
            m(
              'ul.Festoon-pinResults',
              search.found.map((d) =>
                m(
                  'li',
                  m(
                    'button.Button.Button--link[type=button]',
                    {
                      onclick: () => {
                        this.data.pins[d.id] = d.title;
                        this.pinSearch[id] = { q: '', found: [] };
                        this.change(id, 'pin', Number(d.id));
                      },
                    },
                    d.title
                  )
                )
              )
            ),
        ];

    return [this.field(t('edit.pin_label'), control), m('p.helpText', t('edit.pin_help'))];
  }

  /** Searches discussions by title as the admin types, a moment after they stop. */
  searchDiscussions(id: string, q: string) {
    const search = this.pinSearch[id];
    search.q = q;
    window.clearTimeout(search.timer);
    if (q.trim().length < 2) {
      search.found = [];
      return;
    }

    search.timer = window.setTimeout(() => {
      app
        .request<{ data: { id: string; attributes: { title: string } }[] }>({
          method: 'GET',
          url: app.forum.attribute('apiUrl') + '/discussions',
          params: { filter: { q }, page: { limit: 6 } },
        })
        .then((res) => {
          // Only the latest search counts.
          if (search.q !== q) return;
          search.found = res.data.map((d) => ({ id: d.id, title: d.attributes.title }));
          m.redraw();
        });
    }, 250);
  }

  trimSection(look: Look) {
    const trim = look.trim;
    const kind = trim === 'snow' ? 'snow' : Array.isArray(trim) || trim?.stripe ? 'stripe' : 'none';
    const stripes: string[] = Array.isArray(trim) ? trim : trim?.stripe || [look.primary, look.secondary];
    const setStripe = (i: number) => (e: Event) => {
      const next = [...stripes];
      next[i] = (e.target as HTMLInputElement).value;
      this.change(look.id, 'trim', next);
    };

    return m('.Festoon-row.Festoon-trim', [
      this.field(
        t('edit.trim_label'),
        m(Select, {
          value: kind,
          options: Object.fromEntries(['snow', 'stripe', 'none'].map((o) => [o, t(`edit.trim_${o}`)])),
          onchange: (v: string) => this.change(look.id, 'trim', v === 'stripe' ? stripes : v),
        })
      ),
      kind === 'stripe' && stripes.map((c, i) => this.field('', m('input.FormControl[type=color]', { value: c, oninput: setStripe(i) }))),
    ]);
  }

  field(label: import('mithril').Children, control: import('mithril').Children) {
    return m('.Form-group.Festoon-field', [label && m('label', label), control]);
  }

  /** A month and a day, stored as "MM-DD" so the look repeats every year. */
  monthDay(value: string, onchange: (v: string) => void) {
    const [mm, dd] = (value || '01-01').split('-');
    const months = Array.from({ length: 12 }, (_, i) =>
      new Date(2001, i, 1).toLocaleDateString(app.translator.getLocale() || undefined, { month: 'long' })
    );
    const pad = (n: number) => String(n).padStart(2, '0');

    // Keys like "m10" keep their order: JavaScript sorts number-like keys ("10") first.
    return m('.Festoon-monthDay', [
      m(Select, {
        value: 'm' + mm,
        options: Object.fromEntries(months.map((name, i) => ['m' + pad(i + 1), name])),
        onchange: (v: string) => onchange(`${v.slice(1)}-${dd}`),
      }),
      m(Select, {
        value: 'd' + dd,
        options: Object.fromEntries(Array.from({ length: 31 }, (_, i) => ['d' + pad(i + 1), String(i + 1)])),
        onchange: (v: string) => onchange(`${mm}-${v.slice(1)}`),
      }),
    ]);
  }

  add() {
    const id = Math.random().toString(36).slice(2, 10);
    this.custom.push({
      id,
      name: '',
      enabled: true,
      from: '01-01',
      to: '01-01',
      primary: '#536f90',
      secondary: '#536f90',
      trim: 'none',
      emoji: '',
      svg: '',
    });
    this.attrs.custom(JSON.stringify(this.custom));
    // The server lists a look once it is saved; until then show it from here.
    this.data.looks.push({
      id: 'custom-' + id,
      group: 'custom',
      enabled: true,
      priority: 30,
      before: 0,
      after: 0,
      primary: '#536f90',
      secondary: '#536f90',
      garland: 'none',
      ornament: 'none',
      corner: 'none',
      hat: 'none',
      effect: 'none',
      trim: 'none',
      emoji: '',
      svg: '',
      size: 36,
      motion: 'none',
      speed: 'normal',
      intensity: 'normal',
      strength: 's100',
      area: 'page',
      date: { type: 'range', from: '01-01', to: '01-01' },
    });
    this.open = 'custom-' + id;
  }

  remove(id: string) {
    this.custom = this.custom.filter((c) => 'custom-' + c.id !== id);
    this.attrs.custom(JSON.stringify(this.custom));
    this.open = null;
  }

  reset(id: string) {
    delete this.overrides[id];
    this.attrs.looks(JSON.stringify(this.overrides));
  }
}
