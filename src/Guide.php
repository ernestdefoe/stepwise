<?php

namespace ErnestDefoe\Stepwise;

/**
 * One guide, read from the text inside a `[guide]` block.
 *
 *     [guide]
 *     title: Patch a hole in drywall
 *     difficulty: 2                 ← 1 easy … 4 expert (or easy/moderate/hard/expert)
 *     time: 1h30m                   ← the whole guide; left out, the groups add up
 *     cost: 15                      ← in the forum's currency (one setting)
 *     yields: A wall ready to paint
 *     image: https://example.com/cover.webp
 *     based-on: 123                 ← a remix: the post id of the original
 *
 *     A short description.
 *
 *     [before]
 *     Turn the power off first.
 *     [/before]
 *
 *     [tools]
 *     Drywall saw
 *     [/tools]
 *
 *     [materials]
 *     1 mesh patch
 *     [/materials]
 *
 *     [steps]
 *     Prepare the hole [15m] [$2]:  ← a group: a line ending in ":", with an optional estimate
 *     Cut the edges square.
 *     tip: A square is easier to cover.
 *     image: https://example.com/step.webp
 *     Let it dry [30m], then sand.  ← [30m] is a timer
 *     [/steps]
 *     [/guide]
 *
 * Every editor stores this same text: the plain composer and FoF Rich Text as
 * written, Scribe as the content of a `<menu>` element. So there is ONE reader,
 * here, and it runs at render time: a fix to it applies to every guide already
 * posted, with nothing to re-parse or migrate.
 *
 * The keys (`title:`, `[steps]`, `tip:`) are syntax, the same in every
 * language. Readers never see them; the composer's form writes them.
 */
final class Guide
{
    public const MAX_ITEMS = 200;
    public const MAX_STEPS = 100;
    public const MAX_GROUPS = 20;
    public const MAX_NOTES = 5;
    public const MAX_LINE = 500;
    public const MAX_TITLE = 200;
    public const MAX_YIELDS = 200;

    public const NOTE_KINDS = ['tip', 'warning', 'note'];

    private const DIFFICULTY_WORDS = ['easy' => 1, 'moderate' => 2, 'medium' => 2, 'hard' => 3, 'expert' => 4];

    private const SECTIONS = ['before', 'tools', 'materials', 'steps'];

    /**
     * @param list<string> $before
     * @param list<string> $tools
     * @param list<string> $materials
     * @param list<array{title: ?string, time: ?int, cost: ?int, steps: list<array{parts: list<array{text: string}|array{timer: int}>, notes: list<array{kind: string, text: string}>, images: list<string>}>}> $groups
     */
    public function __construct(
        public readonly string $title,
        public readonly ?int $difficulty,
        public readonly ?int $time,
        public readonly ?int $cost,
        public readonly string $yields,
        public readonly ?string $image,
        public readonly ?int $basedOn,
        public readonly string $description,
        public readonly array $before,
        public readonly array $tools,
        public readonly array $materials,
        public readonly array $groups,
    ) {
    }

    public static function parse(string $body): self
    {
        $meta = ['title' => '', 'difficulty' => '', 'time' => '', 'cost' => '', 'yields' => '', 'image' => '', 'based-on' => ''];
        $description = [];
        $lists = ['before' => [], 'tools' => [], 'materials' => []];
        $groups = [];
        $state = 'head';
        $seen = false;
        $stepCount = 0;

        $lines = preg_split('/\R/u', str_replace("\0", '', $body)) ?: [];

        foreach ($lines as $raw) {
            $line = trim($raw);

            if (preg_match('/^\[(\/?)('.implode('|', self::SECTIONS).')\]$/i', $line, $section)) {
                $state = $section[1] === '/' ? 'text' : strtolower($section[2]);
                continue;
            }

            if ($state === 'head') {
                if ($line === '') {
                    // A blank line ends the header, once there is one to end.
                    if ($seen) {
                        $state = 'text';
                    }
                    continue;
                }

                /*
                 * A known key, or, once a header has begun, any key: a key from
                 * a later version (`type:`) stays hidden instead of spilling into
                 * the description. Requiring a header first keeps a guide that
                 * simply opens with "Note: …" as text.
                 */
                if (preg_match('/^([a-z][a-z0-9-]{0,29})\s*:\s*(.*)$/i', $line, $kv)) {
                    $key = strtolower($kv[1]);
                    if (array_key_exists($key, $meta) || $seen) {
                        $meta[$key] = trim($kv[2]);
                        $seen = true;
                        continue;
                    }
                }

                $state = 'text';
            }

            if ($line === '') {
                if ($state === 'text' && $description && end($description) !== '') {
                    $description[] = '';
                }
                continue;
            }

            $line = self::clip($line, self::MAX_LINE);

            if ($state === 'text') {
                if (count($description) < self::MAX_ITEMS) {
                    $description[] = $line;
                }
            } elseif ($state === 'steps') {
                self::stepLine($groups, $stepCount, $line);
            } elseif (count($lists[$state]) < self::MAX_ITEMS) {
                $item = self::unbullet($line);
                if ($item !== '') {
                    $lists[$state][] = $item;
                }
            }
        }

        // A group nobody put a step in is a heading over nothing.
        $groups = array_values(array_filter($groups, fn ($group) => $group['steps'] !== []));

        return new self(
            self::clip($meta['title'], self::MAX_TITLE),
            self::difficulty($meta['difficulty']),
            Duration::parse($meta['time'], Duration::ESTIMATE_MAX) ?? self::sum(array_column($groups, 'time')),
            Money::parse($meta['cost']) ?? self::sum(array_column($groups, 'cost')),
            self::clip($meta['yields'], self::MAX_YIELDS),
            self::url($meta['image']),
            preg_match('/^\s*(\d{1,10})\s*$/', $meta['based-on'], $id) && (int) $id[1] > 0 ? (int) $id[1] : null,
            trim(implode("\n", $description)),
            $lists['before'],
            $lists['tools'],
            $lists['materials'],
            $groups,
        );
    }

    /** Nothing a reader could use: no title and no steps. */
    public function isEmpty(): bool
    {
        return $this->title === '' && $this->stepCount() === 0;
    }

    public function stepCount(): int
    {
        return array_sum(array_map(fn ($group) => count($group['steps']), $this->groups));
    }

    /**
     * Every image the guide shows: the cover, then the steps' images.
     *
     * @return list<string>
     */
    public function images(): array
    {
        $urls = $this->image !== null ? [$this->image] : [];
        foreach ($this->groups as $group) {
            foreach ($group['steps'] as $step) {
                array_push($urls, ...$step['images']);
            }
        }

        return array_values(array_unique($urls));
    }

    /**
     * One line of the [steps] section: a group heading, a note or image for the
     * step above it, or a new step.
     *
     * @param list<array<string, mixed>> $groups
     */
    private static function stepLine(array &$groups, int &$stepCount, string $line): void
    {
        $line = self::unbullet($line, true);

        if (($group = self::heading($line)) !== null) {
            if (count($groups) < self::MAX_GROUPS) {
                $groups[] = $group + ['steps' => []];
            }

            return;
        }

        $last = array_key_last($groups);
        $step = $last === null ? null : array_key_last($groups[$last]['steps']);

        // `tip:`, `warning:`, `note:` and `image:` belong to the step above.
        if ($step !== null && preg_match('/^(tip|warning|note|image)\s*:\s*(.+)$/i', $line, $m)) {
            $kind = strtolower($m[1]);
            $current = &$groups[$last]['steps'][$step];

            if ($kind === 'image') {
                if (($url = self::url($m[2])) !== null && count($current['images']) < self::MAX_NOTES) {
                    $current['images'][] = $url;
                }
            } elseif (count($current['notes']) < self::MAX_NOTES) {
                $current['notes'][] = ['kind' => $kind, 'text' => trim($m[2])];
            }

            return;
        }

        if ($stepCount >= self::MAX_STEPS) {
            return;
        }

        if ($last === null) {
            $groups[] = ['title' => null, 'time' => null, 'cost' => null, 'steps' => []];
            $last = 0;
        }

        $groups[$last]['steps'][] = ['parts' => self::parts($line), 'notes' => [], 'images' => []];
        $stepCount++;
    }

    /**
     * "Prepare the wall [15m] [$2]:" starts a group with its estimate.
     *
     * @return array{title: string, time: ?int, cost: ?int}|null
     */
    private static function heading(string $line): ?array
    {
        if (! str_ends_with($line, ':') || mb_strlen($line) > 120) {
            return null;
        }

        $text = rtrim(substr($line, 0, -1));
        $time = null;
        $cost = null;

        while (preg_match('/\s*\[([^\]]{1,14})\]$/', $text, $m)) {
            $token = trim($m[1]);
            if (str_starts_with($token, '$') && ($minor = Money::parse(substr($token, 1))) !== null) {
                $cost = $minor;
            } elseif (($seconds = Duration::parse($token, Duration::ESTIMATE_MAX)) !== null) {
                $time = $seconds;
            } else {
                break;
            }
            $text = substr($text, 0, -strlen($m[0]));
        }

        $title = trim($text);

        return $title === '' ? null : ['title' => $title, 'time' => $time, 'cost' => $cost];
    }

    /**
     * A step's text with its timers: `[25m]`, `[1h 30m]`, exactly where the author put them.
     *
     * @return list<array{text: string}|array{timer: int}>
     */
    private static function parts(string $line): array
    {
        $parts = [];
        $offset = 0;

        if (preg_match_all('/\[([0-9dhms ]{1,12})\]/i', $line, $matches, PREG_OFFSET_CAPTURE)) {
            foreach ($matches[0] as $i => [$token, $at]) {
                $seconds = Duration::parse($matches[1][$i][0]);
                if ($seconds === null) {
                    continue;
                }

                if ($at > $offset) {
                    $parts[] = ['text' => substr($line, $offset, $at - $offset)];
                }
                $parts[] = ['timer' => $seconds];
                $offset = $at + strlen($token);
            }
        }

        if ($offset < strlen($line)) {
            $parts[] = ['text' => substr($line, $offset)];
        }

        return $parts;
    }

    /** Markdown habits are welcome in the lists; the bullet itself is ours to draw. */
    private static function unbullet(string $line, bool $numbers = false): string
    {
        $pattern = $numbers ? '/^(?:[-*•+]|\d{1,3}[.)])\s+/u' : '/^[-*•+]\s+/u';

        return trim((string) preg_replace($pattern, '', $line));
    }

    private static function difficulty(string $text): ?int
    {
        $text = strtolower(trim($text));

        if (preg_match('/^[1-4]$/', $text)) {
            return (int) $text;
        }

        return self::DIFFICULTY_WORDS[$text] ?? null;
    }

    /** @param list<?int> $values */
    private static function sum(array $values): ?int
    {
        $values = array_filter($values, fn ($value) => $value !== null);

        return $values ? (int) array_sum($values) : null;
    }

    /**
     * 🚨 The only URLs a guide carries, so the only place one is checked: http
     * or https, nothing else. They end up in <img src> and in JSON-LD, and
     * `javascript:` in either is the obvious thing someone will try.
     */
    private static function url(string $text): ?string
    {
        $text = trim($text);

        if ($text === '' || strlen($text) > 2000 || ! preg_match('#^https?://[^\s"<>]+$#i', $text)) {
            return null;
        }

        return filter_var($text, FILTER_VALIDATE_URL) ? $text : null;
    }

    private static function clip(string $text, int $max): string
    {
        $text = trim($text);

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max)).'…' : $text;
    }
}
