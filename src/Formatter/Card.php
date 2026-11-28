<?php

namespace ErnestDefoe\Stepwise\Formatter;

use ErnestDefoe\Stepwise\Guide;

/**
 * Writes one guide into its block element as the child tags Configure
 * templated: the facts on the element, then description, Before you start,
 * You'll need and the steps in their groups.
 */
final class Card
{
    private ?\DOMNode $end = null;

    public function __construct(private readonly \DOMDocument $dom, private readonly \DOMElement $element, private readonly Labels $labels)
    {
    }

    public function build(Guide $guide, ?string $basedOnUrl): void
    {
        $this->clear();
        $this->facts($guide, $basedOnUrl);

        if ($guide->description !== '') {
            $this->add($this->node('GUIDE_DESC', [], $guide->description));
        }

        if ($guide->before) {
            $section = $this->node('GUIDE_SECTION', ['kind' => 'before', 'label' => $this->labels->get('before')]);
            $section->appendChild($this->list('before', null, $guide->before));
            $this->add($section);
        }

        if ($guide->tools || $guide->materials) {
            $section = $this->node('GUIDE_SECTION', ['kind' => 'needs', 'label' => $this->labels->get('needs')]);
            foreach (['tools' => $guide->tools, 'materials' => $guide->materials] as $kind => $items) {
                if ($items) {
                    $section->appendChild($this->list($kind, $this->labels->get($kind), $items));
                }
            }
            $this->add($section);
        }

        if ($guide->groups) {
            $this->add($this->steps($guide));
        }
    }

    /** Keep the s/e markers (they keep the XML shaped as s9e wrote it); drop the source text and attributes. */
    private function clear(): void
    {
        foreach (iterator_to_array($this->element->childNodes) as $node) {
            if ($node instanceof \DOMElement && in_array($node->nodeName, ['s', 'e'], true)) {
                if ($node->nodeName === 'e') {
                    $this->end = $node;
                }
                continue;
            }
            $this->element->removeChild($node);
        }
        foreach (iterator_to_array($this->element->attributes ?? []) as $attribute) {
            $this->element->removeAttribute($attribute->nodeName);
        }
    }

    private function facts(Guide $guide, ?string $basedOnUrl): void
    {
        $this->set($this->element, [
            'v' => '1',
            'title' => $guide->title,
            'image' => $guide->image,
            'steps' => (string) $guide->stepCount(),
        ]);

        if ($guide->difficulty !== null) {
            $this->set($this->element, ['difficulty' => (string) $guide->difficulty, 'l_difficulty' => $this->labels->get('difficulty'), 'difficulty_label' => $this->labels->get('level_'.$guide->difficulty)]);
        }
        if ($guide->time !== null) {
            $this->set($this->element, ['time' => $this->labels->duration($guide->time), 'time_s' => (string) $guide->time, 'l_time' => $this->labels->get('time')]);
        }
        if ($guide->cost !== null) {
            $this->set($this->element, ['cost' => $this->labels->money($guide->cost), 'cost_minor' => (string) $guide->cost, 'l_cost' => $this->labels->get('cost')]);
        }
        if ($guide->yields !== '') {
            $this->set($this->element, ['yields' => $guide->yields, 'l_yields' => $this->labels->get('yields')]);
        }
        if ($guide->basedOn !== null && $basedOnUrl !== null) {
            $this->set($this->element, ['based_on' => (string) $guide->basedOn, 'based_on_url' => $basedOnUrl, 'l_based_on' => $this->labels->get('based_on')]);
        }
    }

    /** @param list<string> $items */
    private function list(string $kind, ?string $label, array $items): \DOMElement
    {
        $list = $this->node('GUIDE_LIST', ['kind' => $kind, 'label' => $label]);
        foreach ($items as $item) {
            $list->appendChild($this->node('GUIDE_ITEM', [], $item));
        }

        return $list;
    }

    private function steps(Guide $guide): \DOMElement
    {
        $section = $this->node('GUIDE_SECTION', ['kind' => 'steps', 'label' => $this->labels->get('steps')]);
        $n = 0;

        foreach ($guide->groups as $index => $group) {
            $node = $this->node('GUIDE_GROUP', [
                'n' => (string) ($index + 1),
                'title' => $group['title'],
                'time' => $group['time'] === null ? null : $this->labels->duration($group['time']),
                'time_s' => $group['time'] === null ? null : (string) $group['time'],
                'l_time' => $this->labels->get('time'),
                'cost' => $group['cost'] === null ? null : $this->labels->money($group['cost']),
                'cost_minor' => $group['cost'] === null ? null : (string) $group['cost'],
                'l_cost' => $this->labels->get('cost'),
            ]);

            foreach ($group['steps'] as $step) {
                $node->appendChild($this->step(++$n, $step));
            }
            $section->appendChild($node);
        }

        return $section;
    }

    /** @param array{parts: list<array{text: string}|array{timer: int}>, notes: list<array{kind: string, text: string}>, images: list<string>} $step */
    private function step(int $n, array $step): \DOMElement
    {
        $node = $this->node('GUIDE_STEP', ['n' => (string) $n]);

        $text = $this->node('GUIDE_TEXT');
        foreach ($step['parts'] as $part) {
            $text->appendChild(isset($part['timer'])
                ? $this->node('GUIDE_TIMER', ['s' => (string) $part['timer'], 'label' => $this->labels->duration($part['timer'])])
                : $this->dom->createTextNode($part['text']));
        }
        $node->appendChild($text);

        foreach ($step['images'] as $src) {
            $node->appendChild($this->node('GUIDE_IMG', ['src' => $src]));
        }
        foreach ($step['notes'] as $note) {
            $node->appendChild($this->node('GUIDE_NOTE', ['kind' => $note['kind'], 'label' => $this->labels->get($note['kind'])], $note['text']));
        }

        return $node;
    }

    private function add(\DOMNode $node): void
    {
        $this->element->insertBefore($node, $this->end);
    }

    /** @param array<string, ?string> $attributes */
    private function node(string $name, array $attributes = [], ?string $text = null): \DOMElement
    {
        $node = $this->dom->createElement($name);
        $this->set($node, $attributes);
        if ($text !== null) {
            $node->appendChild($this->dom->createTextNode($text));
        }

        return $node;
    }

    /** @param array<string, ?string> $attributes */
    private function set(\DOMElement $element, array $attributes): void
    {
        foreach ($attributes as $name => $value) {
            if ($value !== null && $value !== '') {
                $element->setAttribute($name, $value);
            }
        }
    }
}
