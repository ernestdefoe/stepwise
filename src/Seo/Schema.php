<?php

namespace ErnestDefoe\Stepwise\Seo;

use ErnestDefoe\Stepwise\Duration;
use ErnestDefoe\Stepwise\Formatter\Labels;
use ErnestDefoe\Stepwise\Guide;
use ErnestDefoe\Stepwise\Money;

/** One guide as schema.org HowTo: sections for named groups, steps with their tips, tools and supplies. */
class Schema
{
    public function __construct(private readonly Labels $labels)
    {
    }

    /**
     * @param array{name: string, author: ?string, published: ?string, url: string, currency: string} $page
     * @return array<string, mixed>
     */
    public function howTo(Guide $guide, array $page): array
    {
        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'HowTo',
            'name' => $guide->title !== '' ? $guide->title : $page['name'],
            'description' => $guide->description ?: null,
            'image' => $guide->image ? [$guide->image] : null,
            'author' => $page['author'] ? ['@type' => 'Person', 'name' => $page['author']] : null,
            'datePublished' => $page['published'],
            'totalTime' => $guide->time !== null ? Duration::iso($guide->time) : null,
            'estimatedCost' => $guide->cost !== null ? ['@type' => 'MonetaryAmount', 'currency' => $page['currency'], 'value' => Money::plain($guide->cost)] : null,
            'yield' => $guide->yields ?: null,
            'tool' => array_map(fn ($name) => ['@type' => 'HowToTool', 'name' => $name], $guide->tools) ?: null,
            'supply' => array_map(fn ($name) => ['@type' => 'HowToSupply', 'name' => $name], $guide->materials) ?: null,
            'step' => $this->steps($guide, $page['url']) ?: null,
        ], fn ($value) => $value !== null && $value !== '');

        return $data;
    }

    /** @return list<array<string, mixed>> */
    private function steps(Guide $guide, string $url): array
    {
        $out = [];
        $n = 0;

        foreach ($guide->groups as $group) {
            $steps = [];
            foreach ($group['steps'] as $step) {
                $n++;
                $steps[] = $this->step($step, $url !== '' ? $url.'#step-'.$n : null);
            }

            // A named group is a HowToSection; steps before any heading stand on their own.
            if ($group['title'] !== null) {
                $out[] = ['@type' => 'HowToSection', 'name' => $group['title'], 'itemListElement' => $steps];
            } else {
                array_push($out, ...$steps);
            }
        }

        return $out;
    }

    /**
     * @param array{parts: list<array{text: string}|array{timer: int}>, notes: list<array{kind: string, text: string}>, images: list<string>} $step
     * @return array<string, mixed>
     */
    private function step(array $step, ?string $url): array
    {
        $text = '';
        foreach ($step['parts'] as $part) {
            // A timer reads as the reader sees it on the card: "Let it dry 30 min".
            $text .= $part['text'] ?? $this->labels->duration($part['timer']);
        }

        $data = ['@type' => 'HowToStep', 'text' => trim((string) preg_replace('/\s+/', ' ', $text))];
        if ($url !== null) {
            $data['url'] = $url;
        }
        if ($step['images']) {
            $data['image'] = $step['images'][0];
        }
        if ($step['notes']) {
            $data['itemListElement'] = array_map(fn ($note) => ['@type' => $note['kind'] === 'tip' ? 'HowToTip' : 'HowToDirection', 'text' => $note['text']], $step['notes']);
            array_unshift($data['itemListElement'], ['@type' => 'HowToDirection', 'text' => $data['text']]);
        }

        return $data;
    }
}
