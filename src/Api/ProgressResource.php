<?php

namespace ErnestDefoe\Stepwise\Api;

use Carbon\Carbon;
use ErnestDefoe\Stepwise\GuideCard;
use ErnestDefoe\Stepwise\GuideProgress;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Post\Exception\FloodingException;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Tobyz\JsonApiServer\Context as BaseContext;

/**
 * A member's place in a guide (type `guide-progress`).
 *
 * POST /api/guide-progress  { data: { attributes: { postId, position, step, done, fingerprint } } }
 *
 * One row per member and guide: a POST for a guide the member already has a
 * row for updates it (newModel), so the reader never needs to know whether one
 * exists. Only for a guide the member can see right now. Reading goes through
 * the guide cards (`progress`), and a member only ever reaches their own rows.
 *
 * @extends AbstractDatabaseResource<GuideProgress>
 */
class ProgressResource extends AbstractDatabaseResource
{
    /** Reading mode saves at most every couple of seconds; this only stops a runaway client. */
    public const PER_MINUTE = 60;

    public function __construct(private readonly RateLimiter $limiter, private readonly TranslatorInterface $translator)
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
            Endpoint\Create::make()->authenticated(),
        ];
    }

    /** The member's existing row for this guide, or a new one. */
    public function newModel(BaseContext $context): object
    {
        $attributes = (array) ($context->body()['data']['attributes'] ?? []);

        return GuideProgress::query()
            ->where('user_id', $context->getActor()->id)
            ->where('post_id', (int) ($attributes['postId'] ?? 0))
            ->where('position', (int) ($attributes['position'] ?? -1))
            ->first() ?? new GuideProgress();
    }

    public function fields(): array
    {
        return [
            Schema\Integer::make('postId')->writableOnCreate()->requiredOnCreate()->min(1),
            Schema\Integer::make('position')->writableOnCreate()->requiredOnCreate()->min(0)->max(65535),
            Schema\Integer::make('step')->writableOnCreate()->requiredOnCreate()->min(1)->max(65535),
            Schema\Arr::make('done')->writableOnCreate()->requiredOnCreate()->rule('max:200')->rule('array'),
            Schema\Str::make('fingerprint')->writableOnCreate()->requiredOnCreate()->regex('/^[0-9a-z-]{1,16}$/'),
            Schema\DateTime::make('completedAt')->nullable(),
            Schema\DateTime::make('updatedAt'),
        ];
    }

    /** The guide must be one the member can see now; its steps bound what may be done. */
    public function saving(object $model, BaseContext $context): ?object
    {
        /** @var GuideProgress $model */
        $actor = $context->getActor();

        if ($this->limiter->tooManyAttempts("stepwise.progress.$actor->id", self::PER_MINUTE)) {
            throw new FloodingException();
        }
        $this->limiter->hit("stepwise.progress.$actor->id", 60);

        $card = GuideCard::query()->whereVisibleTo($actor)->where('post_id', $model->post_id)->where('position', $model->position)->first()
            ?? throw new ModelNotFoundException();

        $done = $this->steps($model->done, $card->step_count);
        $now = Carbon::now();

        $model->user_id = (int) $actor->id;
        $model->done = $done;
        $model->step = min($model->step, max(1, $card->step_count));
        $model->started_at ??= $now;
        $model->completed_at = $card->step_count > 0 && count($done) >= $card->step_count ? ($model->completed_at ?? $now) : null;

        return $model;
    }

    /**
     * Two first saves at once (a debounced one and a flush as the page closes)
     * both find no row; the unique key stops the second insert, which then
     * becomes an update of the row the first one wrote.
     */
    protected function saveModel(Model $model, BaseContext $context): void
    {
        /** @var GuideProgress $model */
        try {
            $model->save();
        } catch (UniqueConstraintViolationException) {
            $row = GuideProgress::query()->where('user_id', $model->user_id)->where('post_id', $model->post_id)->where('position', $model->position)->firstOrFail();
            $row->forceFill($model->only(['done', 'step', 'fingerprint', 'completed_at']))->save();
            $model->setRawAttributes($row->getAttributes(), true);
            $model->exists = true;
        }
    }

    /** @return list<int> distinct step numbers within the guide, in order */
    private function steps(mixed $value, int $count): array
    {
        $steps = is_array($value) ? array_values(array_unique(array_map('intval', array_filter($value, 'is_numeric')))) : [];
        sort($steps);

        if (count($steps) > $count || ($steps && ($steps[0] < 1 || end($steps) > $count))) {
            throw new ValidationException(['done' => $this->translator->trans('ernestdefoe-stepwise.api.bad_progress')]);
        }

        return $steps;
    }
}
