<?php

namespace ErnestDefoe\Stepwise\Formatter;

use s9e\TextFormatter\Configurator;
use s9e\TextFormatter\Configurator\Items\Tag;

/**
 * Teaches s9e\TextFormatter that a post can hold a guide: `[guide]…[/guide]`
 * for the plain composer, Markdown and FoF Rich Text (which stores Markdown).
 * Scribe's HTML element is added by ScribeElement, only where Scribe runs.
 *
 * 🚨 Everything lives in the block's CONTENT, never in its start tag. Every
 * plugin Flarum runs reaches inside a start tag (Autolink takes a URL in an
 * attribute, HTMLEntities an `&amp;`, Emoji a ":)"), each claims a piece of the
 * tag and s9e tears it apart. Content, with `ignoreTags`, is opaque to all of
 * them. Recipes learnt this first; this is its rule, copied.
 *
 * 🚨 The parser does not understand the guide. It only marks where one is.
 * Render reads the text and builds the card at render time, so a parse that
 * fails cannot lose a post's content, labels follow the READER's language, and
 * s9e's JavaScript copy (the composer preview) compiles without a PHP callback:
 * the preview draws its approximation from the same text in forum/preview.ts.
 *
 * The child tags below are never produced by any syntax. They exist so their
 * templates compile; Render writes them into the XML just before rendering.
 */
class Configure
{
    public const TAG = 'GUIDE';

    public function __invoke(Configurator $config): void
    {
        // Another extension owns this name: doing nothing beats re-templating its posts.
        if ($config->tags->exists(self::TAG)) {
            return;
        }

        $tag = $config->tags->add(self::TAG);
        $this->attributes($tag, [
            'v', 'title', 'difficulty', 'l_difficulty', 'difficulty_label', 'time', 'time_s', 'l_time', 'cost', 'cost_minor', 'l_cost',
            'yields', 'l_yields', 'steps', 'based_on', 'l_based_on',
        ]);
        $this->urls($tag, ['image', 'based_on_url']);

        // Opaque contents, read line by line by Render; no <br>, no <p>.
        $tag->rules->ignoreTags();
        $tag->rules->disableAutoLineBreaks();
        $tag->rules->createParagraphs(false);
        $tag->template = $this->guideTemplate();

        $this->children($config);

        // 🚨 Through the property, never plugins->load(): load() builds a NEW
        // BBCodes plugin and replaces the one flarum/bbcode already filled.
        $config->BBCodes->add(self::TAG, [
            'tagName' => self::TAG,
            'forceLookahead' => true,
        ]);
    }

    private function guideTemplate(): string
    {
        $facts = '<xsl:if test="@difficulty"><div class="Guide-fact Guide-fact--difficulty" data-level="{@difficulty}"><dt><xsl:value-of select="@l_difficulty"/></dt>'
            .'<dd><span class="Guide-dots" aria-hidden="true"><i></i><i></i><i></i><i></i></span><xsl:text> </xsl:text><xsl:value-of select="@difficulty_label"/></dd></div></xsl:if>';
        foreach (['time', 'cost', 'yields'] as $key) {
            $data = $key === 'cost' ? '<xsl:attribute name="data-cost"><xsl:value-of select="@cost_minor"/></xsl:attribute>' : '';
            $facts .= '<xsl:if test="@'.$key.'"><div class="Guide-fact Guide-fact--'.$key.'"><dt><xsl:value-of select="@l_'.$key.'"/></dt>'
                .'<dd class="Guide-'.$key.'">'.$data.'<xsl:value-of select="@'.$key.'"/></dd></div></xsl:if>';
        }

        return '<div><xsl:choose>'
            .'<xsl:when test="@v">'
            .'<xsl:attribute name="class">Guide</xsl:attribute>'
            .'<xsl:attribute name="data-steps"><xsl:value-of select="@steps"/></xsl:attribute>'
            .'<xsl:if test="@based_on"><xsl:attribute name="data-based-on"><xsl:value-of select="@based_on"/></xsl:attribute></xsl:if>'
            // Raw values for Remix, which rebuilds the guide's text from the card.
            .'<xsl:if test="@difficulty"><xsl:attribute name="data-difficulty"><xsl:value-of select="@difficulty"/></xsl:attribute></xsl:if>'
            .'<xsl:if test="@time_s"><xsl:attribute name="data-time"><xsl:value-of select="@time_s"/></xsl:attribute></xsl:if>'
            .'<xsl:if test="@cost_minor"><xsl:attribute name="data-cost"><xsl:value-of select="@cost_minor"/></xsl:attribute></xsl:if>'
            .'<xsl:if test="@image"><img class="Guide-cover" src="{@image}" alt="" loading="lazy"/></xsl:if>'
            .'<div class="Guide-body">'
            .'<xsl:if test="@title"><h3 class="Guide-title"><xsl:value-of select="@title"/></h3></xsl:if>'
            .'<xsl:if test="@difficulty or @time or @cost or @yields"><dl class="Guide-facts">'.$facts.'</dl></xsl:if>'
            // Resolved as each reader by /guides/from/{id} (Http\BasedOnRedirect).
            .'<xsl:if test="@based_on_url"><p class="Guide-basedOn"><a href="{@based_on_url}"><xsl:value-of select="@l_based_on"/></a></p></xsl:if>'
            .'<xsl:apply-templates/>'
            .'</div>'
            .'</xsl:when>'
            /*
             * Not expanded: the composer preview, where only s9e's JavaScript
             * runs and Render never sees the post. s9e calls `onrender` on the
             * new element BEFORE diffing it into the page, so forum/preview.ts
             * draws the card there and the diff keeps it. s9e strips every
             * `data-s9e-livepreview-*` attribute from the PHP renderer.
             */
            .'<xsl:otherwise><xsl:attribute name="class">Guide Guide--source</xsl:attribute>'
            .'<div class="Guide-source" data-s9e-livepreview-onrender="if(window.ernestdefoeStepwise)window.ernestdefoeStepwise.preview(this)">'
            .'<xsl:apply-templates/></div></xsl:otherwise>'
            .'</xsl:choose></div>';
    }

    private function children(Configurator $config): void
    {
        $this->child($config, 'GUIDE_DESC', [], '<div class="Guide-description"><xsl:apply-templates/></div>');

        $this->child($config, 'GUIDE_SECTION', ['kind', 'label'], '<section class="Guide-section Guide-section--{@kind}">'
            .'<h4 class="Guide-sectionTitle"><xsl:value-of select="@label"/></h4><xsl:apply-templates/></section>');

        $this->child($config, 'GUIDE_LIST', ['kind', 'label'], '<div class="Guide-list Guide-list--{@kind}">'
            .'<xsl:if test="@label"><h5 class="Guide-listTitle"><xsl:value-of select="@label"/></h5></xsl:if>'
            .'<ul class="Guide-items"><xsl:apply-templates/></ul></div>');

        $this->child($config, 'GUIDE_ITEM', [], '<li class="Guide-item"><xsl:apply-templates/></li>');

        $this->child($config, 'GUIDE_GROUP', ['n', 'title', 'time', 'time_s', 'cost', 'cost_minor', 'l_time', 'l_cost'], '<div class="Guide-group" data-group="{@n}">'
            .'<xsl:if test="@time_s"><xsl:attribute name="data-time"><xsl:value-of select="@time_s"/></xsl:attribute></xsl:if>'
            .'<xsl:if test="@cost_minor"><xsl:attribute name="data-cost"><xsl:value-of select="@cost_minor"/></xsl:attribute></xsl:if>'
            .'<xsl:if test="@title"><div class="Guide-groupHead"><span class="Guide-groupNumber"><xsl:value-of select="@n"/></span>'
            .'<h5 class="Guide-groupTitle"><xsl:value-of select="@title"/></h5>'
            .'<xsl:if test="@time"><span class="Guide-groupTime" title="{@l_time}"><xsl:value-of select="@time"/></span></xsl:if>'
            .'<xsl:if test="@cost"><span class="Guide-groupCost" title="{@l_cost}" data-cost="{@cost_minor}"><xsl:value-of select="@cost"/></span></xsl:if>'
            .'</div></xsl:if>'
            .'<ol class="Guide-steps"><xsl:apply-templates/></ol></div>');

        $this->child($config, 'GUIDE_STEP', ['n'], '<li class="Guide-step" data-step="{@n}">'
            .'<span class="Guide-stepNumber"><xsl:value-of select="@n"/></span><div class="Guide-stepBody"><xsl:apply-templates/></div></li>');

        $this->child($config, 'GUIDE_TEXT', [], '<div class="Guide-stepText"><xsl:apply-templates/></div>');

        $this->child($config, 'GUIDE_NOTE', ['kind', 'label'], '<div class="Guide-note Guide-note--{@kind}">'
            .'<strong class="Guide-noteLabel"><xsl:value-of select="@label"/></strong><xsl:text> </xsl:text><xsl:apply-templates/></div>');

        $image = $config->tags->add('GUIDE_IMG');
        $this->urls($image, ['src']);
        $image->template = '<img class="Guide-stepImage" src="{@src}" alt="" loading="lazy"/>';

        // A span, not a button: with no JavaScript (an email, a feed reader) it
        // cannot do anything, so it must not look like it can. card.ts makes the button.
        $this->child($config, 'GUIDE_TIMER', ['s', 'label'], '<span class="Guide-timer" data-seconds="{@s}"><xsl:value-of select="@label"/></span>');
    }

    /** @param list<string> $attributes */
    private function child(Configurator $config, string $name, array $attributes, string $template): void
    {
        $tag = $config->tags->add($name);
        $this->attributes($tag, $attributes);
        $tag->template = $template;
    }

    /** @param list<string> $names */
    private function attributes(Tag $tag, array $names): void
    {
        foreach ($names as $name) {
            $tag->attributes->add($name)->required = false;
        }
    }

    /** @param list<string> $names */
    private function urls(Tag $tag, array $names): void
    {
        foreach ($names as $name) {
            $attribute = $tag->attributes->add($name);
            $attribute->filterChain->append('#url');
            $attribute->required = $name === 'src';
        }
    }
}
