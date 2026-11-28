<?php

namespace ErnestDefoe\Stepwise\Index;

use ErnestDefoe\Stepwise\Formatter\Blocks;
use ErnestDefoe\Stepwise\Guide;
use ErnestDefoe\Stepwise\GuideCard;
use ErnestDefoe\Stepwise\GuideTerm;
use ErnestDefoe\Stepwise\Items;
use ErnestDefoe\Stepwise\Photos\Photos;
use ErnestDefoe\Stepwise\Words;
use Illuminate\Database\ConnectionInterface;

/**
 * Keeps `guide_cards` and `guide_terms` in step with the posts that hold guides.
 *
 * A post's rows are replaced wholesale whenever its content is saved: its
 * guides are read by the same Blocks/Guide code that renders them, so the
 * library can never list a title the card itself would not show. The photos
 * the post shows become its own; the ones it stopped showing are left to the
 * daily prune (Photos::pruneAbandoned).
 */
class Indexer
{
    public function __construct(private readonly ConnectionInterface $db, private readonly Photos $photos)
    {
    }

    /** @return list<Guide> the post's guides, as indexed */
    public function sync(int $postId, ?string $xml): array
    {
        $guides = $xml !== null ? Blocks::guides($xml) : [];
        $shown = [];

        $this->db->transaction(function () use ($postId, $guides, &$shown) {
            $this->forget($postId);

            $terms = [];
            foreach ($guides as $position => $guide) {
                $card = $this->card($postId, $position, $guide);
                $photos = $this->photos->namesIn($guide->images());
                array_push($shown, ...$photos);
                array_push($terms, ...$this->terms($card->id, $guide, $photos));
            }

            foreach (array_chunk($terms, 500) as $chunk) {
                GuideTerm::query()->insert($chunk);
            }
        });

        // The post claims the uploads it now shows. Photos it stopped showing are deleted by
        // the daily stepwise:prune-photos, never inside the request that saved the post.
        $this->photos->attach($postId, array_values(array_unique($shown)));

        return $guides;
    }

    /** The post's rows, terms first: SQLite may not enforce the foreign key that would cascade. */
    public function forget(int $postId): void
    {
        $ids = GuideCard::query()->where('post_id', $postId)->pluck('id')->all();

        if ($ids) {
            GuideTerm::query()->whereIn('card_id', $ids)->delete();
            GuideCard::query()->whereIn('id', $ids)->delete();
        }
    }

    private function card(int $postId, int $position, Guide $guide): GuideCard
    {
        $card = new GuideCard();
        $card->post_id = $postId;
        $card->position = $position;
        $card->title = mb_substr($guide->title, 0, 255);
        $card->image = $guide->image;
        $card->difficulty = $guide->difficulty;
        $card->total_seconds = $guide->time;
        $card->cost_minor = $guide->cost;
        $card->yields = $guide->yields === '' ? null : mb_substr($guide->yields, 0, 255);
        $card->step_count = $guide->stepCount();
        // A remix of itself is not a remix.
        $card->based_on_post_id = $guide->basedOn !== $postId ? $guide->basedOn : null;
        $card->save();

        return $card;
    }

    /**
     * @param list<string> $photos
     * @return list<array{card_id: int, kind: string, term: string}>
     */
    private function terms(int $cardId, Guide $guide, array $photos): array
    {
        $rows = [];
        $add = function (string $kind, string $term) use ($cardId, &$rows) {
            if ($term !== '') {
                $rows[$kind.':'.$term] ??= ['card_id' => $cardId, 'kind' => $kind, 'term' => $term];
            }
        };

        foreach (Words::split($guide->title) as $word) {
            $add(GuideTerm::WORD, $word);
        }
        foreach ([GuideTerm::TOOL => $guide->tools, GuideTerm::MATERIAL => $guide->materials] as $kind => $items) {
            foreach ($items as $item) {
                $add($kind, Items::key($item));
            }
        }
        foreach ($photos as $name) {
            $add(GuideTerm::PHOTO, $name);
        }

        return array_values($rows);
    }
}
