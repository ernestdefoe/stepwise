<?php

namespace ErnestDefoe\Stepwise\Api;

use ErnestDefoe\Stepwise\GuideCard;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Discussion\Discussion;
use Flarum\Http\SlugManager;
use Illuminate\Database\Eloquent\Builder;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * The library (type `guide-cards`): guides in posts the reader may see, with
 * the filters in Search\Filter. Read-only: a card is rebuilt from its post,
 * never written through the API.
 *
 * Where a guide lives and who wrote it come from its post, eager loaded once
 * per page; the reader's own progress is one batched query (ProgressBatch).
 *
 * The author and tags are flat attributes on purpose, not relationships: a
 * card is a read-only summary, and including `post` would serialize the whole
 * post (its rendered content) for every card in the library.
 *
 * @extends AbstractDatabaseResource<GuideCard>
 */
class GuideCardResource extends AbstractDatabaseResource
{
    public const PER_PAGE = 24;

    public function __construct(private readonly SlugManager $slugs, private readonly ProgressBatch $progress)
    {
    }

    public function type(): string
    {
        return 'guide-cards';
    }

    public function model(): string
    {
        return GuideCard::class;
    }

    /** @param Builder<GuideCard> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $query->whereVisibleTo($context->getActor());
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Index::make()
                ->paginate(self::PER_PAGE, 50)
                ->defaultSort('-postId')
                ->eagerLoad(['post.discussion', 'post.user']),
        ];
    }

    public function sorts(): array
    {
        return [
            SortColumn::make('postId'),
            SortColumn::make('totalSeconds'),
            SortColumn::make('stepCount'),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('title')->get(fn (GuideCard $card) => $card->title !== '' ? $card->title : (string) $card->post?->discussion?->title),
            Schema\Str::make('image')->nullable(),
            Schema\Integer::make('difficulty')->nullable(),
            Schema\Integer::make('totalSeconds')->nullable(),
            Schema\Integer::make('costMinor')->nullable(),
            Schema\Str::make('yields')->nullable(),
            Schema\Integer::make('stepCount'),
            Schema\Integer::make('position'),
            Schema\Integer::make('postId'),
            Schema\Integer::make('basedOnPostId')->nullable(),
            Schema\Integer::make('number')->get(fn (GuideCard $card) => (int) $card->post?->number),
            Schema\Str::make('discussionSlug')->get(fn (GuideCard $card) => $card->post?->discussion ? $this->slugs->forResource(Discussion::class)->toSlug($card->post->discussion) : ''),
            Schema\DateTime::make('createdAt')->nullable()->get(fn (GuideCard $card) => $card->post?->created_at),
            Schema\Arr::make('author')->nullable()->get(fn (GuideCard $card) => $card->post?->user ? [
                'username' => $card->post->user->username,
                'displayName' => $card->post->user->display_name,
                'avatarUrl' => $card->post->user->avatar_url,
            ] : null),
            // Only ever the reader's own; a guest has none, and nobody sees another member's.
            Schema\Arr::make('progress')->nullable()->get(fn (GuideCard $card, Context $context) => $context->getActor()->isGuest()
                ? null
                : $this->progress->defer($context->request, $context->getActor(), $card)),
        ];
    }
}
