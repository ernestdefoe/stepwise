<?php

namespace ErnestDefoe\Stepwise\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Stepwise\Tests\integration\Seeds;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/** A member's place in a guide: theirs alone, only for guides they can see, validated. */
class ProgressTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use Seeds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-stepwise');

        $old = Carbon::now()->subDay();
        $this->prepareDatabase([
            User::class => [$this->normalUser(), ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1, 'password' => 'too-obscure']],
            Discussion::class => [
                ['id' => 1, 'title' => 'Open', 'created_at' => $old, 'user_id' => 2, 'first_post_id' => 11, 'comment_count' => 1, 'last_post_number' => 1],
                ['id' => 2, 'title' => 'Private', 'created_at' => $old, 'user_id' => 1, 'first_post_id' => 21, 'comment_count' => 1, 'last_post_number' => 1, 'is_private' => true],
            ],
            Post::class => [
                ['id' => 11, 'discussion_id' => 1, 'number' => 1, 'created_at' => $old, 'user_id' => 2, 'type' => 'comment', 'content' => self::stored(self::guide('Open guide'))],
                ['id' => 21, 'discussion_id' => 2, 'number' => 1, 'created_at' => $old, 'user_id' => 1, 'type' => 'comment', 'content' => self::stored(self::guide('Private guide')), 'is_private' => true],
            ],
        ]);
        $this->index([11, 21]);
    }

    /** @param array<string, mixed> $attributes */
    private function save(array $attributes, ?int $as = 2): \Psr\Http\Message\ResponseInterface
    {
        $request = $this->request('POST', '/api/guide-progress', [
            'authenticatedAs' => $as,
            'json' => ['data' => ['type' => 'guide-progress', 'attributes' => $attributes + ['postId' => 11, 'position' => 0, 'step' => 2, 'done' => [1], 'fingerprint' => 'abc123']]],
        ]);

        return $this->send($as ? $request : $this->asGuest($request));
    }

    /** @return array<string, mixed>|null */
    private function progress(?int $as): ?array
    {
        $json = $this->json($this->send($this->get('/api/guide-cards?filter[post]=11', $as)));

        return $json['data'][0]['attributes']['progress'];
    }

    #[Test]
    public function a_guest_cannot_save(): void
    {
        $this->assertSame(401, $this->save([], null)->getStatusCode());
    }

    #[Test]
    public function a_member_saves_and_only_they_read_it_back(): void
    {
        $this->json($this->save(['done' => [2, 1, 1], 'step' => 3]), 201);

        $this->assertSame(['step' => 3, 'done' => 2, 'completed' => false, 'fingerprint' => 'abc123', 'steps' => [1, 2]], $this->progress(2));
        $this->assertNull($this->progress(3), 'another member sees nothing of it');

        // Saving again replaces the row rather than adding one.
        $this->json($this->save(['done' => [1, 2, 3], 'step' => 3]), 201);
        $this->assertSame(1, $this->database()->table('guide_progress')->count());
        $this->assertTrue($this->progress(2)['completed']);

        // Clearing every tick (Start over) is a save with no steps done, not an error.
        $this->json($this->save(['done' => [], 'step' => 1]), 201);
        $this->assertSame(0, $this->progress(2)['done']);
        $this->assertFalse($this->progress(2)['completed']);
    }

    #[Test]
    public function the_started_filter_lists_unfinished_guides_of_the_reader_only(): void
    {
        $this->json($this->save([]), 201);
        $titles = fn (?int $as) => array_map(fn ($c) => $c['attributes']['title'], $this->json($this->send($this->get('/api/guide-cards?filter[started]=1', $as)))['data']);

        $this->assertSame(['Open guide'], $titles(2));
        $this->assertSame([], $titles(3));
        $this->assertSame([], $titles(null));

        $notStarted = fn (?int $as) => array_map(fn ($c) => $c['attributes']['title'], $this->json($this->send($this->get('/api/guide-cards?filter[-started]=1', $as)))['data']);
        $this->assertSame([], $notStarted(2));
        $this->assertSame(['Open guide'], $notStarted(3));
        $this->assertSame(['Open guide'], $notStarted(null));
    }

    #[Test]
    public function a_guide_the_member_cannot_see_is_not_found(): void
    {
        $this->assertSame(404, $this->save(['postId' => 21])->getStatusCode());
        $this->assertSame(0, $this->database()->table('guide_progress')->count());
    }

    #[Test]
    public function steps_outside_the_guide_or_a_bad_fingerprint_are_refused(): void
    {
        $this->assertSame(422, $this->save(['done' => [9]])->getStatusCode());
        $this->assertSame(422, $this->save(['done' => [1, 2, 3, 4]])->getStatusCode());
        $this->assertSame(422, $this->save(['fingerprint' => '<script>'])->getStatusCode());
    }
}
