<?php

namespace ErnestDefoe\Stepwise\Listener;

use ErnestDefoe\Stepwise\Formatter\Blocks;
use ErnestDefoe\Stepwise\Guide;
use ErnestDefoe\Stepwise\GuidePhoto;
use ErnestDefoe\Stepwise\GuideTerm;
use ErnestDefoe\Stepwise\Photos\Photos;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Post\CommentPost;
use Flarum\Post\Event\Saving;
use Flarum\Settings\SettingsRepositoryInterface;

/**
 * The server's say on a guide's images, when a post is SAVED, whoever wrote the
 * text: the form, a hand-written block, an API client.
 *
 * - One of our uploads must have been uploaded by the person saving, unless a
 *   guide on the forum already shows it (an edit that keeps it, a remix), so
 *   nobody can claim a file someone else uploaded and has not used yet.
 * - Any other address is refused while the admin has turned web addresses off,
 *   unless this post already showed it before the edit: turning the switch off
 *   must not break old posts the next time someone fixes a typo.
 *
 * Costs nothing on a post whose content did not change or has no guide image.
 */
class CheckImages
{
    public function __construct(
        private readonly Photos $photos,
        private readonly SettingsRepositoryInterface $settings,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function handle(Saving $event): void
    {
        $post = $event->post;

        if (! $post instanceof CommentPost || ! $post->isDirty('content')) {
            return;
        }

        if (! $images = $this->images((string) $post->getParsedContentAttribute())) {
            return;
        }

        $names = $this->photos->namesIn($images);
        $unknown = $names ? array_values(array_diff($names, GuideTerm::query()->where('kind', GuideTerm::PHOTO)->whereIn('term', $names)->pluck('term')->all())) : [];

        if ($unknown && GuidePhoto::query()->whereIn('name', $unknown)->where('user_id', $event->actor->id)->count() !== count($unknown)) {
            $this->fail('photo_unavailable');
        }

        $external = array_values(array_filter($images, fn ($url) => $this->photos->nameOf($url) === null));
        if ($external && ! $this->settings->get(Photos::ALLOW_URLS)) {
            $before = $post->exists ? $this->images((string) $post->getRawOriginal('content')) : [];
            if (array_diff($external, $before)) {
                $this->fail('image_urls_off');
            }
        }
    }

    /** @return list<string> */
    private function images(string $xml): array
    {
        return array_values(array_unique(array_merge([], ...array_map(fn (Guide $guide) => $guide->images(), Blocks::guides($xml)))));
    }

    private function fail(string $key): never
    {
        throw new ValidationException(['content' => $this->translator->trans('ernestdefoe-stepwise.api.'.$key)]);
    }
}
