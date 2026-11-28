<?php

namespace ErnestDefoe\Stepwise\Formatter;

use s9e\TextFormatter\Configurator;

/**
 * Scribe stores posts as HTML, so there a guide is a `<menu>` element whose
 * text is the guide. Registered only while Scribe is enabled (extend.php,
 * Extend\Conditional): on a Markdown forum raw HTML is escaped, which is that
 * admin's choice, and this must not punch a hole through it.
 *
 * 🚨 `<menu>` because every other block element is taken: Scribe owns details,
 * aside, section (its reply gate) and figure, Recipes owns `<article>` and
 * Ruffle `<embed>`. Two extensions aliasing one element means one of them
 * silently loses its posts. js/src/forum/node.ts parses and writes the same
 * element; change one side without the other and Scribe drops guides at parse
 * time.
 */
class ScribeElement
{
    public const ELEMENT = 'menu';

    public function __invoke(Configurator $config): void
    {
        if ($config->tags->exists(Configure::TAG) && isset($config->HTMLElements)) {
            $config->HTMLElements->aliasElement(self::ELEMENT, Configure::TAG);
        }
    }
}
