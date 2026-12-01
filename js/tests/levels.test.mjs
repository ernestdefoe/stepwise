// Difficulty colors: the numbers in less/forum.less, mixed the way the browser
// mixes them (color-mix in srgb), must stay readable on Flarum's default light
// and dark palettes and on Skylight's: 4.5:1 for the label on its pill, 3:1 for a filled dot.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const less = readFileSync(new URL('../../less/forum.less', import.meta.url), 'utf8');
const variable = (name) => {
  const found = less.match(new RegExp(`@${name}:\\s*([^;]+);`));
  assert.ok(found, `@${name} is defined`);
  return found[1].trim();
};
const percent = (name) => parseFloat(variable(name)) / 100;

const hex = (value) => {
  const h = value.replace('#', '');
  return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16));
};
const hsl = (h, s, l) => {
  s /= 100;
  l /= 100;
  const k = (n) => (n + h / 30) % 12;
  const a = s * Math.min(l, 1 - l);
  return [0, 8, 4].map((n) => Math.round(255 * (l - a * Math.max(-1, Math.min(k(n) - 3, 9 - k(n), 1)))));
};
// color-mix(in srgb, a p, b): p of a, the rest of b.
const mix = (a, p, b) => a.map((c, i) => c * p + b[i] * (1 - p));
const luminance = (rgb) =>
  rgb
    .map((c) => c / 255)
    .map((c) => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4))
    .reduce((sum, c, i) => sum + c * [0.2126, 0.7152, 0.0722][i], 0);
const contrast = (a, b) => {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (hi + 0.05) / (lo + 0.05);
};

// Flarum 2's defaults (vendor/flarum/core/less/common/variables.less), secondary color #4D698E (hue 214).
const palettes = {
  light: { body: hex('#ffffff'), text: hex('#111111') },
  dark: { body: hsl(214, 20, 10), text: hex('#dddddd') },
  // Skylight 1.2.0, measured: a tinted page and a softer text color, the hardest light palette we ship beside.
  'Skylight light': { body: hex('#eef3f7'), text: hex('#1d2633') },
  'Skylight dark': { body: hex('#0e131c'), text: hex('#e6ebf2') },
};

const levels = [1, 2, 3, 4].map((n) => hex(variable(`guide-level-${n}`)));
assert.equal(new Set(levels.map(String)).size, 4, 'every level has its own color');

for (const [name, { body, text }] of Object.entries(palettes)) {
  levels.forEach((level, i) => {
    const pill = mix(level, percent('guide-level-tint'), body);
    const label = mix(level, percent('guide-level-text'), text);
    const dot = mix(level, percent('guide-level-dot'), text);

    assert.ok(contrast(label, pill) >= 4.5, `${name} level ${i + 1}: label ${contrast(label, pill).toFixed(2)}:1 on its pill`);
    assert.ok(contrast(label, body) >= 4.5, `${name} level ${i + 1}: label ${contrast(label, body).toFixed(2)}:1 on the page`);
    assert.ok(contrast(dot, body) >= 3, `${name} level ${i + 1}: dot ${contrast(dot, body).toFixed(2)}:1 on the page`);
    assert.ok(contrast(dot, pill) >= 3, `${name} level ${i + 1}: dot ${contrast(dot, pill).toFixed(2)}:1 on its pill`);
  });
}

console.log('levels: ok');
