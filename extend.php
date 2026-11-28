<?php

/*
 * Stepwise: step-by-step guides in Flarum posts.
 *
 * The SERVER marks a guide in the post and, at render time, reads it into a
 * card (Formatter\Render) and into schema.org HowTo data (Seo\HowToJsonLd).
 * The index (`guide_cards`, `guide_terms`) feeds the library; the BROWSER adds
 * what needs a reader: ticks, timers, reading mode and saved progress. Every
 * editor writes the same text (src/Guide.php).
 *
 * 🚨 String literals only at load time: reading the extension's own class
 * constants here autoloads them during boot and fatals every request while a
 * deploy is updating composer.
 */

use ErnestDefoe\Stepwise\Access;
use ErnestDefoe\Stepwise\Api;
use ErnestDefoe\Stepwise\Console;
use ErnestDefoe\Stepwise\Formatter;
use ErnestDefoe\Stepwise\GuideCard;
use ErnestDefoe\Stepwise\Http;
use ErnestDefoe\Stepwise\Listener;
use ErnestDefoe\Stepwise\Photos\DiskConfig;
use ErnestDefoe\Stepwise\Search;
use ErnestDefoe\Stepwise\Seo;
use Flarum\Api\Endpoint\Index;
use Flarum\Api\Resource\ForumResource;
use Flarum\Extend;
use Flarum\Post\Event\Deleted;
use Flarum\Post\Event\Posted;
use Flarum\Post\Event\Revised;
use Flarum\Post\Event\Saving;
use Flarum\Search\Database\DatabaseSearchDriver;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        /*
         * 🚨 Not optional. The card, reading mode, the form and the library are
         * dynamic imports; Flarum does not publish an extension's chunk files
         * unless their directory is declared, and without it they 404.
         */
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/less/forum.less')
        ->content(Seo\HowToJsonLd::class)
        ->route('/guides', 'stepwise.library', Http\LibraryContent::class),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js'),

    (new Extend\Routes('forum'))
        ->get('/guides/from/{id:\d+}', 'stepwise.from', Http\BasedOnRedirect::class),

    // A guide is visible exactly when its post is.
    (new Extend\ModelVisibility(GuideCard::class))
        ->scope(Access\ScopeGuideCardVisibility::class),

    new Extend\ApiResource(Api\GuideCardResource::class),
    new Extend\ApiResource(Api\ProgressResource::class),
    new Extend\ApiResource(Api\PhotoResource::class),

    (new Extend\ApiResource(ForumResource::class))
        ->fields(Api\ForumFields::class),

    (new Extend\SearchDriver(DatabaseSearchDriver::class))
        ->addSearcher(GuideCard::class, Search\GuideSearcher::class)
        ->addFilter(Search\GuideSearcher::class, Search\Filter\TitleFilter::class)
        ->addFilter(Search\GuideSearcher::class, Search\Filter\NeedsFilter::class)
        ->addFilter(Search\GuideSearcher::class, Search\Filter\DifficultyFilter::class)
        ->addFilter(Search\GuideSearcher::class, Search\Filter\TimeFilter::class)
        ->addFilter(Search\GuideSearcher::class, Search\Filter\PostFilter::class)
        ->addFilter(Search\GuideSearcher::class, Search\Filter\StartedFilter::class),

    (new Extend\Event())
        ->listen(Posted::class, Listener\IndexGuides::class)
        ->listen(Revised::class, Listener\IndexGuides::class)
        ->listen(Deleted::class, Listener\ForgetGuides::class)
        ->listen(Saving::class, Listener\CheckImages::class),

    (new Extend\Console())
        ->command(Console\ReindexCommand::class)
        ->command(Console\PrunePhotosCommand::class)
        ->schedule(Console\PrunePhotosCommand::class, function (ScheduledEvent $event): void {
            $event->daily();
        }),

    // Uploaded photos: re-encoded WebP with random names, on a disk of their own so a storage driver can move them.
    (new Extend\Filesystem())
        ->disk('ernestdefoe-stepwise', DiskConfig::class),

    (new Extend\Settings())
        ->default('ernestdefoe-stepwise.currency', 'USD')
        ->default('ernestdefoe-stepwise.image_urls', true)
        ->default('ernestdefoe-stepwise.photo_max_mb', 10)
        ->default('ernestdefoe-stepwise.photo_max_px', 1600)
        ->serializeToForum('stepwiseCurrency', 'ernestdefoe-stepwise.currency')
        ->serializeToForum('stepwiseImageUrls', 'ernestdefoe-stepwise.image_urls', 'boolval')
        // Clamped as PhotoValidator clamps it, so the form never refuses what the server would take.
        ->serializeToForum('stepwisePhotoMaxMb', 'ernestdefoe-stepwise.photo_max_mb', fn ($value) => min(50, max(1, (int) $value))),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\Formatter())
        ->configure(Formatter\Configure::class)
        ->render(Formatter\Render::class),

    // Scribe stores HTML: there a guide is a <menu> element. Only where Scribe runs (it boots first: optional dependency).
    (new Extend\Conditional())
        ->whenExtensionEnabled('ernestdefoe-scribe', fn () => [
            (new Extend\Formatter())->configure(Formatter\ScribeElement::class),
        ])
        // The library's tag filter and the tags on its cards exist only while Tags is enabled.
        ->whenExtensionEnabled('flarum-tags', fn () => [
            (new Extend\SearchDriver(DatabaseSearchDriver::class))
                ->addFilter(Search\GuideSearcher::class, Search\Filter\TagFilter::class),
            (new Extend\ApiResource(Api\GuideCardResource::class))
                ->fields(Api\TagFields::class)
                ->endpoint(Index::class, fn (Index $endpoint) => $endpoint->eagerLoad(['post.discussion.tags'])),
        ]),
];
