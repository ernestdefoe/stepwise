<?php

namespace ErnestDefoe\Stepwise\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Stepwise\Tests\integration\Seeds;
use Flarum\Discussion\Discussion;
use Flarum\Post\Post;
use Flarum\Tags\Tag;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use PHPUnit\Framework\Attributes\Test;

/** The library as each kind of visitor sees it, and its filters. */
class LibraryTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use Seeds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('flarum-tags', 'ernestdefoe-stepwise');

        $old = Carbon::now()->subDay();
        $d = fn (int $id, string $title, array $extra = []) => ['id' => $id, 'title' => $title, 'slug' => strtolower(str_replace(' ', '-', $title)), 'created_at' => $old, 'user_id' => 2, 'first_post_id' => $id * 10 + 1, 'comment_count' => 1, 'last_post_number' => 1] + $extra;
        $p = fn (int $id, int $discussion, string $body, array $extra = []) => ['id' => $id, 'discussion_id' => $discussion, 'number' => 1, 'created_at' => $old, 'user_id' => 2, 'type' => 'comment', 'content' => self::stored($body)] + $extra;

        $this->prepareDatabase([
            User::class => [$this->normalUser()],
            Tag::class => [
                ['id' => 1, 'name' => 'Home', 'slug' => 'home', 'position' => 0],
                ['id' => 2, 'name' => 'Staff', 'slug' => 'staff', 'position' => 1, 'is_restricted' => true],
            ],
            Discussion::class => [$d(1, 'Drywall'), $d(2, 'Private', ['is_private' => true]), $d(3, 'Staff only'), $d(4, 'Hidden'), $d(5, 'Bikes')],
            'discussion_tag' => [['discussion_id' => 1, 'tag_id' => 1], ['discussion_id' => 3, 'tag_id' => 2]],
            Post::class => [
                $p(11, 1, self::guide('Patch a hole in drywall', "difficulty: 2\ncost: 15")),
                $p(21, 2, self::guide('Secret guide')),
                $p(31, 3, self::guide('Staff guide')),
                $p(41, 4, self::guide('Withheld guide'), ['hidden_at' => $old, 'hidden_user_id' => 1]),
                $p(51, 5, "title: Replace a bike chain\ndifficulty: 3\ntime: 3h\n\n[tools]\nChain tool\n[/tools]\n\n[steps]\nBreak the chain.\n[/steps]"),
            ],
        ]);
        $this->index([11, 21, 31, 41, 51]);
    }

    /** @return list<string> */
    private function titles(string $query = '', ?int $as = null): array
    {
        $json = $this->json($this->send($this->get('/api/guide-cards'.$query, $as)));

        return array_map(fn ($card) => $card['attributes']['title'], $json['data']);
    }

    #[Test]
    public function a_guest_sees_only_guides_in_posts_they_may_read(): void
    {
        $this->assertSame(['Replace a bike chain', 'Patch a hole in drywall'], $this->titles());
    }

    #[Test]
    public function an_admin_sees_the_restricted_tag_and_hidden_post_too(): void
    {
        $titles = $this->titles('', 1);
        $this->assertContains('Staff guide', $titles);
        $this->assertContains('Withheld guide', $titles);
    }

    #[Test]
    public function the_card_carries_its_index_values(): void
    {
        $json = $this->json($this->send($this->get('/api/guide-cards?filter[post]=11')));
        $card = $json['data'][0]['attributes'];

        $this->assertSame(2, $card['difficulty']);
        $this->assertSame(3600, $card['totalSeconds'], 'the groups add up');
        $this->assertSame(1500, $card['costMinor']);
        $this->assertSame(3, $card['stepCount']);
        $this->assertSame(['Home', 'home'], [$card['tags'][0]['name'], $card['tags'][0]['slug']]);
        $this->assertNull($card['progress'], 'a guest has no progress');
    }

    #[Test]
    public function title_words_match_by_prefix_only(): void
    {
        $this->assertSame(['Patch a hole in drywall'], $this->titles('?filter[title]=dry%20pat'));
        $this->assertSame([], $this->titles('?filter[title]=rywall'), 'no leading wildcard');
    }

    #[Test]
    public function the_other_filters_narrow_the_library(): void
    {
        $this->assertSame(['Patch a hole in drywall'], $this->titles('?filter[needs]=drywall'));
        $this->assertSame(['Patch a hole in drywall'], $this->titles('?filter[needs]=1%20kg%20spackle'), 'the amount is not part of the item');
        $this->assertSame(['Replace a bike chain'], $this->titles('?filter[difficulty]=3'));
        $this->assertSame(['Patch a hole in drywall'], $this->titles('?filter[time]=3600'));
        $this->assertSame(['Patch a hole in drywall'], $this->titles('?filter[tag]=home'));
        $this->assertSame([], $this->titles('?filter[tag]=staff'), 'a tag the guest may not see matches nothing');
        $this->assertSame(['Replace a bike chain', 'Patch a hole in drywall'], $this->titles('?sort=-totalSeconds'));
    }

    #[Test]
    public function writing_editing_and_deleting_a_post_keeps_the_index_current(): void
    {
        $created = $this->json($this->send($this->request('POST', '/api/discussions', [
            'authenticatedAs' => 2,
            'json' => ['data' => ['type' => 'discussions', 'attributes' => ['title' => 'New one', 'content' => "[guide]\n".self::guide('Fresh guide')."\n[/guide]"], 'relationships' => ['tags' => ['data' => [['type' => 'tags', 'id' => '1']]]]]],
        ])), 201);
        $postId = (int) $created['data']['relationships']['firstPost']['data']['id'];
        $this->assertContains('Fresh guide', $this->titles());

        // As the admin: core throttles a member's writes seconds apart.
        $this->json($this->send($this->request('PATCH', "/api/posts/$postId", [
            'authenticatedAs' => 1,
            'json' => ['data' => ['type' => 'posts', 'id' => (string) $postId, 'attributes' => ['content' => "[guide]\n".self::guide('Renamed guide')."\n[/guide]"]]],
        ])));
        $this->assertContains('Renamed guide', $this->titles());
        $this->assertNotContains('Fresh guide', $this->titles());

        // Editing the guide out of the post takes it out of the library.
        $this->json($this->send($this->request('PATCH', "/api/posts/$postId", [
            'authenticatedAs' => 1,
            'json' => ['data' => ['type' => 'posts', 'id' => (string) $postId, 'attributes' => ['content' => 'No guide here any more.']]],
        ])));
        $this->assertNotContains('Renamed guide', $this->titles('', 1));
        $this->assertSame(0, $this->database()->table('guide_cards')->where('post_id', $postId)->count());

        $this->send($this->request('DELETE', "/api/posts/$postId", ['authenticatedAs' => 1]));
        $this->assertNotContains('Renamed guide', $this->titles('', 1));
        $this->assertSame(0, $this->database()->table('guide_terms')->whereNotIn('card_id', $this->database()->table('guide_cards')->select('id'))->count());
    }

    #[Test]
    public function the_based_on_link_resolves_as_the_visitor(): void
    {
        $response = $this->send($this->request('GET', '/guides/from/11'));
        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('/d/1-drywall/1', $response->getHeaderLine('Location'));

        $this->assertSame(404, $this->send($this->request('GET', '/guides/from/21'))->getStatusCode(), 'a private original is not named');
    }

    #[Test]
    public function the_discussion_page_carries_howto_data_and_the_library_page_its_links(): void
    {
        $page = (string) $this->send($this->request('GET', '/d/1'))->getBody();
        $this->assertStringContainsString('"@type":"HowTo"', $page);
        $this->assertStringContainsString('"name":"Patch a hole in drywall"', $page);

        $library = (string) $this->send($this->request('GET', '/guides'))->getBody();
        $this->assertStringContainsString('Patch a hole in drywall', $library);
        $this->assertStringNotContainsString('Secret guide', $library);
    }
}
