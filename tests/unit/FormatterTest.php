<?php

namespace ErnestDefoe\Stepwise\Tests\unit;

use ErnestDefoe\Stepwise\Formatter\Configure;
use ErnestDefoe\Stepwise\Formatter\Labels;
use ErnestDefoe\Stepwise\Formatter\Render;
use ErnestDefoe\Stepwise\Formatter\ScribeElement;
use Flarum\Http\RouteCollectionUrlGenerator;
use Flarum\Http\UrlGenerator;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\SettingsRepositoryInterface;
use PHPUnit\Framework\TestCase;
use s9e\TextFormatter\Configurator;

/**
 * A post with a guide in it, through the real s9e parser and renderer, with the
 * plugins a forum actually runs beside it. Every way a block breaks is an
 * interaction (Autolink grabbing a URL, Emoticons a ":)", Litedown turning
 * lines into paragraphs), so a test with GUIDE alone would prove nothing.
 */
class FormatterTest extends TestCase
{
    private const GUIDE = <<<'TXT'
title: Patch a hole in drywall & ceiling :)
difficulty: moderate
cost: 15
yields: A wall ready to paint
image: https://example.com/cover.webp?a=1&b=2

Fix a fist-sized hole. See https://example.com for more.

[before]
Turn the power off first.
[/before]

[tools]
- Drywall saw
- Utility knife
[/tools]

[materials]
1 mesh patch
250 g spackle
[/materials]

[steps]
Prepare the hole [15m] [$2]:
Cut the edges square.
tip: A square is easier to cover :)
image: https://example.com/step.webp
Patch and fill [45m]:
Press the patch on.
warning: Don't dent the paper.
Let it dry [30m], then sand.
[/steps]
TXT;

    /** @return array{0: \s9e\TextFormatter\Parser, 1: \s9e\TextFormatter\Renderer} */
    private function formatter(bool $scribe): array
    {
        $config = new Configurator();
        $config->rootRules->enableAutoLineBreaks();
        $config->plugins->load('Autolink');
        $config->plugins->load('Escaper');
        $config->plugins->load('Emoticons')->add(':)', '<img alt=":)" src="smile.png"/>');
        $config->BBCodes->addFromRepository('B');

        if ($scribe) {
            $config->HTMLElements->allowElement('p');
            $config->plugins->load('HTMLEntities');
        } else {
            $config->plugins->load('Litedown');
        }

        (new Configure())($config);
        if ($scribe) {
            (new ScribeElement())($config);
        }

        $objects = $config->finalize();

        return [$objects['parser'], $objects['renderer']];
    }

    private function render(string $xml): string
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(fn (?string $id) => (string) $id);
        $translator->method('getLocale')->willReturn('en');
        $settings = $this->createStub(SettingsRepositoryInterface::class);
        $settings->method('get')->willReturn('USD');
        $routes = $this->createStub(RouteCollectionUrlGenerator::class);
        $routes->method('route')->willReturnCallback(fn (string $name, array $p = []) => '/guides/from/'.($p['id'] ?? ''));
        $url = $this->createStub(UrlGenerator::class);
        $url->method('to')->willReturn($routes);

        return (new Render(new Labels($translator, $settings), $url))($this->createStub(\s9e\TextFormatter\Renderer::class), null, $xml);
    }

    public function test_bbcode_block_renders_as_a_card(): void
    {
        [$parser, $renderer] = $this->formatter(false);
        $xml = $parser->parse("Before\n\n[guide]\n".self::GUIDE."\n[/guide]\n\nAfter :)");
        $html = $renderer->render($this->render($xml));

        $this->assertStringContainsString('class="Guide"', $html);
        $this->assertStringContainsString('Patch a hole in drywall &amp; ceiling :)', $html);
        $this->assertStringContainsString('data-steps="3"', $html);
        $this->assertStringContainsString('data-time="3600"', $html, 'the groups add up when no time is written');
        $this->assertStringContainsString('src="https://example.com/cover.webp?a=1&amp;b=2"', $html);
        $this->assertStringContainsString('<li class="Guide-item">Drywall saw</li>', $html);
        $this->assertStringContainsString('Guide-note--tip', $html);
        $this->assertStringContainsString('Guide-note--warning', $html);
        $this->assertStringContainsString('class="Guide-stepImage" src="https://example.com/step.webp"', $html);
        $this->assertStringContainsString('data-seconds="1800"', $html);
        $this->assertStringContainsString('data-step="3"', $html);
        $this->assertStringNotContainsString('[/guide]', $html);
        $this->assertStringNotContainsString('smile.png" alt=":)"/> ceiling', $html, 'no emoticon inside the block');
        $this->assertStringContainsString('smile.png', $html, 'the emoticon after the block still works');
    }

    public function test_scribe_menu_element_renders_as_a_card(): void
    {
        [$parser, $renderer] = $this->formatter(true);
        $body = htmlspecialchars(self::GUIDE, ENT_QUOTES);
        $xml = $parser->parse("<p>Intro</p><menu>$body</menu><p>After</p>");
        $html = $renderer->render($this->render($xml));

        $this->assertStringContainsString('class="Guide"', $html);
        $this->assertStringContainsString('Patch a hole in drywall &amp; ceiling', $html);
        $this->assertStringContainsString('Don\'t dent the paper.', html_entity_decode($html, ENT_QUOTES));
        $this->assertStringContainsString('data-steps="3"', $html);
    }

    public function test_empty_block_stays_as_source(): void
    {
        [$parser, $renderer] = $this->formatter(false);
        $html = $renderer->render($this->render($parser->parse("[guide]\njust words\n[/guide]")));

        $this->assertStringContainsString('Guide--source', $html);
    }
}
