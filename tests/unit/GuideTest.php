<?php

namespace ErnestDefoe\Stepwise\Tests\unit;

use ErnestDefoe\Stepwise\Duration;
use ErnestDefoe\Stepwise\Guide;
use ErnestDefoe\Stepwise\Items;
use ErnestDefoe\Stepwise\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class GuideTest extends TestCase
{
    #[Test]
    public function it_reads_groups_estimates_notes_and_images(): void
    {
        $guide = Guide::parse("title: Patch\ndifficulty: hard\ncost: \$12.50\n\nIntro.\n\n[steps]\nPrep [15m] [\$2]:\n1. Cut.\ntip: Square is easier.\nimage: https://example.com/a.webp\nimage: javascript:alert(1)\nFill [1h]:\n- Fill it [30m] then sand.\nwarning: Careful.\n[/steps]");

        $this->assertSame('Patch', $guide->title);
        $this->assertSame(3, $guide->difficulty);
        $this->assertSame(1250, $guide->cost);
        $this->assertSame(4500, $guide->time, 'the groups add up');
        $this->assertSame(2, $guide->stepCount());
        $this->assertSame(['title' => 'Prep', 'time' => 900, 'cost' => 200], array_intersect_key($guide->groups[0], array_flip(['title', 'time', 'cost'])));
        $this->assertSame([['kind' => 'tip', 'text' => 'Square is easier.']], $guide->groups[0]['steps'][0]['notes']);
        $this->assertSame(['https://example.com/a.webp'], $guide->groups[0]['steps'][0]['images'], 'never a javascript: URL');
        $this->assertSame([['text' => 'Fill it '], ['timer' => 1800], ['text' => ' then sand.']], $guide->groups[1]['steps'][0]['parts']);
    }

    #[Test]
    public function steps_before_any_heading_stand_in_an_untitled_group(): void
    {
        $guide = Guide::parse("title: X\n\n[steps]\nOne.\nTwo.\n[/steps]");

        $this->assertNull($guide->groups[0]['title']);
        $this->assertSame(2, $guide->stepCount());
        $this->assertNull($guide->time);
    }

    #[Test]
    public function an_unknown_header_key_stays_hidden_and_a_note_first_is_text(): void
    {
        $this->assertSame('Body.', Guide::parse("title: X\ntype: recipe\n\nBody.")->description);
        $this->assertSame('Note: this is text.', Guide::parse('Note: this is text.')->description);
        $this->assertTrue(Guide::parse('just words')->isEmpty());
    }

    #[Test]
    public function limits_hold(): void
    {
        $guide = Guide::parse("title: X\n\n[steps]\n".str_repeat("Step.\n", 150).'[/steps]');
        $this->assertSame(Guide::MAX_STEPS, $guide->stepCount());
    }

    /** @return array<string, array{string, string}> */
    public static function items(): array
    {
        return [
            'grams' => ['250 g lightweight spackle', 'lightweight spackle'],
            'fraction' => ['1 1/2 cups flour', 'flour'],
            'range' => ['2-3 AA batteries', 'aa batteries'],
            'plain' => ['Drywall saw', 'drywall saw'],
            'note' => ['Primer (any brand)', 'primer'],
            'of' => ['1 roll of tape', 'tape'],
        ];
    }

    #[Test]
    #[DataProvider('items')]
    public function an_item_key_drops_the_amount(string $line, string $key): void
    {
        $this->assertSame($key, Items::key($line));
    }

    #[Test]
    public function money_and_durations(): void
    {
        $this->assertSame(1500, Money::parse('15'));
        $this->assertSame(1250, Money::parse('12,50 €'));
        $this->assertNull(Money::parse('lots'));
        $this->assertSame('12.50', Money::plain(1250));
        $this->assertSame(172800, Duration::parse('2d', Duration::ESTIMATE_MAX));
        $this->assertNull(Duration::parse('2d'), 'a timer stops at twelve hours');
        $this->assertSame('P1DT2H', Duration::iso(93600));
        $this->assertSame('P2D', Duration::iso(172800));
        $this->assertSame('PT30M', Duration::iso(1800));
    }
}
