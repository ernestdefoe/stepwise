<?php

namespace ErnestDefoe\Stepwise\Api;

use ErnestDefoe\Stepwise\GuideProgress;
use ErnestDefoe\Stepwise\Progress;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Serializer;
use Illuminate\Database\Eloquent\Builder;
use Psr\Http\Message\ResponseInterface;
use Tobyz\JsonApiServer\Context as BaseContext;

use function Tobyz\JsonApiServer\json_api_response;

/**
 * A member's place in a guide (type `guide-progress`).
 *
 * POST /api/guide-progress  { data: { attributes: { postId, position, step, done, fingerprint } } }
 *
 * One endpoint that saves or replaces the member's row (Progress::save): the
 * reader does not need to know whether one exists yet. Reading goes through the
 * guide cards (`progress`), so there is no index here, and a member only ever
 * reaches their own rows.
 *
 * @extends AbstractDatabaseResource<GuideProgress>
 */
class ProgressResource extends AbstractDatabaseResource
{
    public function __construct(private readonly Progress $saver)
    {
    }

    public function type(): string
    {
        return 'guide-progress';
    }

    public function model(): string
    {
        return GuideProgress::class;
    }

    /** @param Builder<GuideProgress> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $actor = $context->getActor();
        $query->where('guide_progress.user_id', $actor->isGuest() ? 0 : $actor->id);
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Endpoint::make('save')
                ->route('POST', '/')
                ->authenticated()
                ->action(fn (Context $context): GuideProgress => $this->saver->save(
                    $context->getActor(),
                    (array) ($context->body()['data']['attributes'] ?? [])
                ))
                ->response(fn (Context $context, GuideProgress $progress): ResponseInterface => json_api_response($this->document($context, $progress))),
        ];
    }

    /** @return array{data: mixed} */
    private function document(Context $context, GuideProgress $progress): array
    {
        $serializer = new Serializer($context);
        $serializer->addPrimary($this, $progress, []);
        [$primary] = $serializer->serialize();

        return ['data' => $primary[0]];
    }

    public function fields(): array
    {
        return [
            Schema\Integer::make('postId'),
            Schema\Integer::make('position'),
            Schema\Integer::make('step'),
            Schema\Arr::make('done'),
            Schema\Str::make('fingerprint'),
            Schema\DateTime::make('completedAt')->nullable(),
            Schema\DateTime::make('updatedAt'),
        ];
    }
}
