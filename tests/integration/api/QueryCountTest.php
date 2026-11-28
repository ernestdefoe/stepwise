<?php

namespace ErnestDefoe\Stepwise\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Stepwise\Tests\integration\Seeds;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** The library costs the same number of queries for one guide as for twenty, as a guest and as a member with progress. */
class QueryCountTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use Seeds;

    private function seed(int $from, int $to): void
    {
        $old = Carbon::now()->subDay();
        $discussions = [];
        $posts = [];
        $progress = [];
        for ($i = $from; $i <= $to; $i++) {
            $discussions[] = ['id' => $i, 'title' => "Guide $i", 'created_at' => $old, 'user_id' => 2, 'first_post_id' => $i, 'comment_count' => 1, 'last_post_number' => 1];
            $posts[] = ['id' => $i, 'discussion_id' => $i, 'number' => 1, 'created_at' => $old, 'user_id' => 2, 'type' => 'comment', 'content' => self::stored(self::guide("Guide $i"))];
            $progress[] = ['user_id' => 2, 'post_id' => $i, 'position' => 0, 'done' => '[1]', 'step' => 2, 'fingerprint' => 'x', 'started_at' => $old, 'updated_at' => $old];
        }
        $this->prepareDatabase(($from === 1 ? [User::class => [$this->normalUser()]] : []) + [Discussion::class => $discussions, Post::class => $posts, 'guide_progress' => $progress]);
        $this->index(range($from, $to));
    }

    private function queries(?int $as): int
    {
        $db = $this->app()->getContainer()->make(ConnectionInterface::class);
        $db->flushQueryLog();
        $db->enableQueryLog();
        $json = $this->json($this->send($this->get('/api/guide-cards?page[total]=0&page[limit]=50'.($as ? '&filter[started]=1' : ''), $as)));
        $this->assertNotEmpty($json['data']);
        $queries = count(array_filter($db->getQueryLog(), fn ($q) => ! str_contains($q['query'], 'access_tokens')));
        $db->disableQueryLog();

        return $queries;
    }

    /** @return array<string, array{?int}> */
    public static function visitors(): array
    {
        return ['guest' => [null], 'member' => [2]];
    }

    #[Test]
    #[DataProvider('visitors')]
    public function one_or_twenty_guides_cost_the_same(?int $as): void
    {
        $this->extension('ernestdefoe-stepwise');
        $this->seed(1, 1);
        // The first request of a test also warms core's caches; count from the second.
        $this->queries($as);
        $one = $this->queries($as);

        $this->seed(2, 20);
        $twenty = $this->queries($as);

        $this->assertSame($one, $twenty, "1 guide: $one queries, 20 guides: $twenty");
    }
}
