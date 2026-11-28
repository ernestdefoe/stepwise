<?php

namespace ErnestDefoe\Stepwise\Tests\integration\api;

use Carbon\Carbon;
use ErnestDefoe\Stepwise\Tests\integration\Seeds;
use Flarum\Discussion\Discussion;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use Laminas\Diactoros\UploadedFile;
use PHPUnit\Framework\Attributes\Test;

/** Uploading guide photos, and the server's say on which images a saved guide may show. */
class PhotosTest extends TestCase
{
    use RetrievesAuthorizedUsers;
    use Seeds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->extension('ernestdefoe-stepwise');
        $this->prepareDatabase([
            User::class => [$this->normalUser(), ['id' => 3, 'username' => 'other', 'email' => 'other@machine.local', 'is_email_confirmed' => 1, 'password' => 'too-obscure']],
            Discussion::class => [['id' => 1, 'title' => 'Open', 'created_at' => Carbon::now()->subDay(), 'user_id' => 2, 'first_post_id' => 1, 'comment_count' => 1, 'last_post_number' => 1]],
            \Flarum\Post\Post::class => [['id' => 1, 'discussion_id' => 1, 'number' => 1, 'created_at' => Carbon::now()->subDay(), 'user_id' => 2, 'type' => 'comment', 'content' => '<t>Hello</t>']],
        ]);
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(40, 30);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 120, 40));
        $path = (string) tempnam(sys_get_temp_dir(), 'sw').'.png';
        imagepng($image, $path);

        return $path;
    }

    private function upload(?int $as, ?string $path = null): \Psr\Http\Message\ResponseInterface
    {
        $path ??= $this->png();
        $file = new UploadedFile($path, (int) filesize($path), UPLOAD_ERR_OK, 'photo.png', 'image/png');

        $request = $this->request('POST', '/api/guide-photos', $as ? ['authenticatedAs' => $as] : [])->withUploadedFiles(['photo' => $file]);

        return $this->send($as ? $request : $this->asGuest($request));
    }

    private function post(int $as, string $image): \Psr\Http\Message\ResponseInterface
    {
        return $this->send($this->request('POST', '/api/posts', [
            'authenticatedAs' => $as,
            'json' => ['data' => ['type' => 'posts', 'attributes' => ['content' => "[guide]\n".self::guide('With a photo', "image: $image")."\n[/guide]"], 'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => '1']]]]],
        ]));
    }

    #[Test]
    public function a_guest_cannot_upload_and_a_member_gets_a_webp(): void
    {
        $this->assertSame(401, $this->upload(null)->getStatusCode());

        $json = $this->json($this->upload(2), 201);
        $this->assertMatchesRegularExpression('#/assets/guides/[0-9a-f]{32}\.webp$#', $json['data']['attributes']['url']);
    }

    #[Test]
    public function a_file_that_is_not_an_image_is_refused(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'sw');
        file_put_contents($path, '<?php echo 1;');
        $this->assertSame(422, $this->upload(2, $path)->getStatusCode());
    }

    #[Test]
    public function nobody_can_post_someone_elses_unused_upload(): void
    {
        $url = $this->json($this->upload(2), 201)['data']['attributes']['url'];

        $this->assertSame(422, $this->post(3, $url)->getStatusCode());
        $this->json($this->post(2, $url), 201);
        $this->assertSame(1, $this->database()->table('guide_photos')->whereNotNull('post_id')->count(), 'the saved post claimed it');

        // Once a guide shows it, a remix elsewhere may show it too.
        $this->json($this->post(3, $url), 201);
    }

    #[Test]
    public function a_photo_an_edit_drops_is_deleted_by_the_daily_prune_not_the_request(): void
    {
        $url = $this->json($this->upload(2), 201)['data']['attributes']['url'];
        $postId = (int) $this->json($this->post(2, $url), 201)['data']['id'];

        $this->json($this->send($this->request('PATCH', "/api/posts/$postId", [
            'authenticatedAs' => 1,
            'json' => ['data' => ['type' => 'posts', 'id' => (string) $postId, 'attributes' => ['content' => "[guide]\n".self::guide('No photo now')."\n[/guide]"]]],
        ])));
        $this->assertSame(1, $this->database()->table('guide_photos')->count(), 'kept until the prune runs');

        $this->assertSame(1, $this->app()->getContainer()->make(\ErnestDefoe\Stepwise\Photos\Photos::class)->pruneAbandoned());
        $this->assertSame(0, $this->database()->table('guide_photos')->count());
    }

    #[Test]
    public function web_addresses_can_be_turned_off_for_new_images(): void
    {
        $this->setting('ernestdefoe-stepwise.image_urls', '0');

        $this->assertSame(422, $this->post(2, 'https://example.com/a.jpg')->getStatusCode());
        $this->json($this->post(2, $this->json($this->upload(2), 201)['data']['attributes']['url']), 201);
    }
}
