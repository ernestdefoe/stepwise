<?php

namespace ErnestDefoe\Stepwise\Api;

use ErnestDefoe\Stepwise\GuideCard;
use ErnestDefoe\Stepwise\GuideProgress;
use Flarum\User\User;
use Psr\Http\Message\ServerRequestInterface;
use WeakMap;

/**
 * The reader's own progress for every card in one API document, in ONE query.
 *
 * A card's `progress` getter queues its post and returns a closure; Flarum 2
 * resolves those after every other getter, so the first one loads all queued
 * cards at once. State is keyed by the REQUEST (a WeakMap), never kept on a
 * long-lived object, so one reader's progress can never reach the next.
 */
class ProgressBatch
{
    /** @var WeakMap<ServerRequestInterface, array{queued: array<int, true>, loaded: array<string, GuideProgress>|null}> */
    private WeakMap $requests;

    public function __construct()
    {
        $this->requests = new WeakMap();
    }

    /** @return \Closure(): ?array{step: int, done: int, completed: bool, fingerprint: string, steps: list<int>} */
    public function defer(ServerRequestInterface $request, User $actor, GuideCard $card): \Closure
    {
        $state = $this->requests[$request] ?? ['queued' => [], 'loaded' => null];
        $state['queued'][$card->post_id] = true;
        $this->requests[$request] = $state;

        return function () use ($request, $actor, $card): ?array {
            $progress = $this->load($request, $actor)[$card->post_id.':'.$card->position] ?? null;

            return $progress === null ? null : [
                'step' => min(max(1, $progress->step), max(1, $card->step_count)),
                'done' => count($progress->done),
                'completed' => $progress->completed_at !== null,
                'fingerprint' => $progress->fingerprint,
                'steps' => array_values(array_map('intval', $progress->done)),
            ];
        };
    }

    /** @return array<string, GuideProgress> */
    private function load(ServerRequestInterface $request, User $actor): array
    {
        $state = $this->requests[$request];

        if ($state['loaded'] === null) {
            $state['loaded'] = GuideProgress::query()
                ->where('user_id', $actor->id)
                ->whereIn('post_id', array_keys($state['queued']))
                ->get()
                ->keyBy(fn (GuideProgress $p) => $p->post_id.':'.$p->position)
                ->all();
            $this->requests[$request] = $state;
        }

        return $state['loaded'];
    }
}
