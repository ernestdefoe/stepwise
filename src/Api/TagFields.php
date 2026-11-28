<?php

namespace ErnestDefoe\Stepwise\Api;

use ErnestDefoe\Stepwise\GuideCard;
use Flarum\Api\Schema;
use Flarum\Tags\Tag;

/**
 * A library card's tags (name, colour, icon, slug), only while Tags is enabled
 * (extend.php). Read from the discussion's tags, eager loaded with the page.
 * The reader can see the discussion, so they can see the tags it shows.
 */
class TagFields
{
    /** @return list<Schema\Arr> */
    public function __invoke(): array
    {
        return [
            Schema\Arr::make('tags')->get(function (GuideCard $card): array {
                $discussion = $card->post?->discussion;
                $tags = $discussion && $discussion->relationLoaded('tags') ? $discussion->getRelation('tags') : collect();

                return $tags->sortBy(fn (Tag $tag) => $tag->position === null ? 1 : 0)->values()->take(3)->map(fn (Tag $tag) => [
                    'name' => $tag->name,
                    'slug' => $tag->slug,
                    'color' => $tag->color,
                    'icon' => $tag->icon,
                ])->all();
            }),
        ];
    }
}
