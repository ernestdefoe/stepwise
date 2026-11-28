<?php

namespace ErnestDefoe\Stepwise;

use Carbon\Carbon;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Post\Exception\FloodingException;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Saves a member's place in a guide: one row per member and guide, written on
 * each step they move past (reading mode, or a tick on the card).
 *
 * Only for a guide the member can see right now, and only their own row. A
 * full set of done steps marks it completed; clearing them starts again.
 */
class Progress
{
    /** Reading mode saves at most every couple of seconds; this only stops a runaway client. */
    private const PER_MINUTE = 60;

    public function __construct(private readonly Cache $cache, private readonly TranslatorInterface $translator)
    {
    }

    /**
     * @param array<string, mixed> $attributes postId, position, step, done (step numbers), fingerprint
     */
    public function save(User $actor, array $attributes): GuideProgress
    {
        $actor->assertRegistered();
        $this->throttle($actor);

        $card = GuideCard::query()->visibleTo($actor)
            ->where('post_id', (int) ($attributes['postId'] ?? 0))
            ->where('position', (int) ($attributes['position'] ?? -1))
            ->first() ?? throw new ModelNotFoundException();

        $done = $this->steps($attributes['done'] ?? [], $card->step_count);
        $fingerprint = (string) ($attributes['fingerprint'] ?? '');
        if (! preg_match('/^[0-9a-z-]{1,16}$/', $fingerprint)) {
            throw new ValidationException(['fingerprint' => $this->translator->trans('ernestdefoe-stepwise.api.bad_progress')]);
        }

        $progress = GuideProgress::query()->where('user_id', $actor->id)->where('post_id', $card->post_id)->where('position', $card->position)->first();
        if (! $progress) {
            $progress = new GuideProgress();
            $progress->user_id = (int) $actor->id;
            $progress->post_id = $card->post_id;
            $progress->position = $card->position;
        }
        $now = Carbon::now();

        $progress->done = $done;
        $progress->step = min(max(1, (int) ($attributes['step'] ?? 1)), max(1, $card->step_count));
        $progress->fingerprint = $fingerprint;
        $progress->started_at ??= $now;
        $progress->completed_at = count($done) >= $card->step_count && $card->step_count > 0 ? ($progress->completed_at ?? $now) : null;
        $progress->updated_at = $now;
        $progress->save();

        return $progress;
    }

    /** @return list<int> distinct step numbers within the guide, in order */
    private function steps(mixed $value, int $count): array
    {
        if (! is_array($value) || count($value) > $count) {
            throw new ValidationException(['done' => $this->translator->trans('ernestdefoe-stepwise.api.bad_progress')]);
        }

        $steps = array_values(array_unique(array_map('intval', array_filter($value, 'is_numeric'))));
        sort($steps);

        if ($steps && ($steps[0] < 1 || end($steps) > $count)) {
            throw new ValidationException(['done' => $this->translator->trans('ernestdefoe-stepwise.api.bad_progress')]);
        }

        return $steps;
    }

    /** A window that starts with the first save, so no clock boundary resets it early. */
    private function throttle(User $actor): void
    {
        $key = "stepwise.progress.$actor->id";
        $this->cache->add($key, 0, 60);

        if ($this->cache->increment($key) > self::PER_MINUTE) {
            throw new FloodingException();
        }
    }
}
