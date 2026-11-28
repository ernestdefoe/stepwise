// The form's text model: what it writes, the server's format reads back the same.
import assert from 'node:assert/strict';
import { parse, serialize, heading } from '../../.test-build/source.js';

const text = `title: Patch a hole
difficulty: 2
cost: 15
image: https://example.com/a.webp
type: future-key

A short description.

[before]
Turn the power off.
[/before]

[tools]
Drywall saw
[/tools]

[materials]
250 g spackle
[/materials]

[steps]
Prepare [15m] [$2]:
Cut it square.
tip: A square is easier.
image: https://example.com/b.webp
Fill [45m]:
Fill it [30m] then sand.
warning: Careful.
[/steps]`;

const draft = parse(text);
assert.equal(draft.title, 'Patch a hole');
assert.deepEqual(draft.extra, ['type: future-key'], 'an unknown header line is kept');
assert.deepEqual(draft.before, ['Turn the power off.']);
assert.equal(draft.groups.length, 2);
assert.deepEqual({ ...draft.groups[0], steps: undefined }, { title: 'Prepare', time: '15m', cost: '2', steps: undefined });
assert.deepEqual(draft.groups[0].steps[0], { text: 'Cut it square.', notes: [{ kind: 'tip', text: 'A square is easier.' }], images: ['https://example.com/b.webp'] });

// Round trip: serialize(parse(x)) parses to the same draft.
assert.deepEqual(parse(serialize(draft)), draft);

// A step that ends in ":" must not turn into a group heading.
draft.groups[1].steps.push({ text: 'Check these:', notes: [], images: [] });
assert.equal(parse(serialize(draft)).groups.length, 2);

// Newlines typed into a field never break the format.
draft.title = 'Two\nlines';
assert.equal(parse(serialize(draft)).title, 'Two lines');

assert.equal(heading('Not a heading'), null);
assert.deepEqual(heading('Finish [30m]:'), { title: 'Finish', time: '30m', cost: '' });
console.log('source.test.mjs: ok');
