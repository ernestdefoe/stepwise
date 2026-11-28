<?php

namespace ErnestDefoe\Stepwise\Photos;

use Carbon\Carbon;
use ErnestDefoe\Stepwise\GuidePhoto;
use ErnestDefoe\Stepwise\GuideTerm;
use Flarum\Filesystem\FilesystemManager;
use Flarum\Foundation\Paths;
use Flarum\Http\UrlGenerator;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Filesystem\Cloud;
use Illuminate\Contracts\Filesystem\Factory;
use Intervention\Image\ImageManager;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * Guide photos members upload, on the extension's own disk
 * (public/assets/guides unless a storage driver says otherwise).
 *
 * Every photo is decoded and RE-ENCODED as WebP, which drops whatever the
 * original carried besides pixels: a phone photo's location, its camera serial,
 * a polyglot payload hiding behind a valid header. The name is random and ours,
 * never the uploader's.
 *
 * A guide refers to a photo by its URL, like any other image, so the card and
 * the JSON-LD need nothing new. `guide_photos` records who uploaded which file;
 * the `photo` rows in `guide_terms` say which guides still show it. A photo no
 * guide shows is deleted (prune()).
 */
class Photos
{
    public const DISK = 'ernestdefoe-stepwise';

    /** Whether a guide may show an image from any web address (on by default). */
    public const ALLOW_URLS = 'ernestdefoe-stepwise.image_urls';

    /** The longest side a stored photo keeps, in pixels (1600 by default: a cover on a retina screen). */
    public const MAX_SIDE = 'ernestdefoe-stepwise.photo_max_px';

    /** The shape of every name store() gives a photo. */
    private const NAME = '/^[0-9a-f]{32}\.webp$/D';

    /** An unattached upload gets this long to end up in a saved post. */
    public const GRACE_HOURS = 24;

    private ?Cloud $disk = null;

    /*
     * Nothing is resolved here: this class is built for every post save (Listener\CheckImages)
     * and API resource, and most of those never touch a photo. The disk is made on first use.
     */
    public function __construct(
        private readonly Factory $filesystems,
        private readonly ImageManager $images,
        private readonly SettingsRepositoryInterface $settings,
    ) {
    }

    private function disk(): Cloud
    {
        if ($this->disk === null) {
            $disk = $this->filesystems->disk(self::DISK);
            assert($disk instanceof Cloud);
            $this->disk = $disk;
        }

        return $this->disk;
    }

    /**
     * The disk's local settings, declared in extend.php.
     *
     * @return array<string, string>
     */
    public static function config(Paths $paths, UrlGenerator $url): array
    {
        return [
            'root' => "$paths->public/assets/guides",
            'url' => $url->to('forum')->path('assets/guides'),
            'visibility' => 'public',
        ];
    }

    /**
     * Purging the extension deletes every photo it stored. Called by the
     * photos table's down(), so disabling alone keeps them.
     *
     * The disk is built here, not taken from the container: a purge runs with
     * the extension already disabled, when extend.php's declaration is gone.
     * It goes through core's resolved storage drivers
     * (`flarum.filesystem.resolved_drivers`, what Flarum's own FilesystemManager
     * reads) so a forum that moved this disk to S3 purges it there, and only
     * names of the shape store() writes are deleted, so a driver pointed at a
     * shared bucket loses nothing else. tests/integration/extension/PurgeTest
     * covers it.
     */
    public static function purge(Container $container): void
    {
        $disk = (new FilesystemManager($container, [self::DISK => self::config(...)], $container->make('flarum.filesystem.resolved_drivers')))->disk(self::DISK);

        $disk->delete(preg_grep(self::NAME, $disk->files()) ?: []);
    }

    /** Re-encode an uploaded file and record it. */
    public function store(UploadedFileInterface $file, int $userId): GuidePhoto
    {
        $side = min(4000, max(400, (int) $this->settings->get(self::MAX_SIDE)));
        $image = $this->images->read((string) $file->getStream());
        $image->scaleDown(width: $side, height: $side);
        $encoded = (string) $image->toWebp(quality: 82, strip: true);

        if ($encoded === '') {
            throw new RuntimeException('The image could not be encoded.');
        }

        $name = bin2hex(random_bytes(16)).'.webp';
        $this->disk()->put($name, $encoded);

        $photo = new GuidePhoto();
        $photo->name = $name;
        $photo->user_id = $userId;
        $photo->created_at = Carbon::now();

        try {
            $photo->save();
        } catch (\Throwable $e) {
            $this->disk()->delete($name);

            throw $e;
        }

        return $photo;
    }

    public function url(string $name): string
    {
        return $this->disk()->url($name);
    }

    /**
     * The file name, when a URL points at a photo on this disk; null for any
     * other address. Matched on the disk's own URL prefix and our name shape,
     * so `../`, a query string or a look-alike host never count as ours.
     */
    public function nameOf(string $url): ?string
    {
        $prefix = substr($this->disk()->url('x.webp'), 0, -strlen('x.webp'));

        if (! str_starts_with($url, $prefix)) {
            return null;
        }

        $name = substr($url, strlen($prefix));

        return preg_match(self::NAME, $name) ? $name : null;
    }

    /**
     * The names of this disk's photos among a guide's image URLs.
     *
     * @param iterable<string> $urls
     * @return list<string>
     */
    public function namesIn(iterable $urls): array
    {
        $names = [];
        foreach ($urls as $url) {
            if (($name = $this->nameOf($url)) !== null) {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * A saved post now shows these photos. Only unclaimed uploads are claimed:
     * a remix showing the original's photo leaves it with the original.
     *
     * @param list<string> $names
     */
    public function attach(int $postId, array $names): void
    {
        if ($names) {
            GuidePhoto::query()->whereIn('name', $names)->whereNull('post_id')->update(['post_id' => $postId]);
        }
    }

    /**
     * A post was edited or deleted: the photos it brought in that it no longer
     * shows are pruned (or handed to a remix that still shows them).
     *
     * @param list<string> $keep the photos the post still shows
     */
    public function release(int $postId, array $keep = []): void
    {
        $names = GuidePhoto::query()->where('post_id', $postId)->pluck('name')->all();

        if ($names = array_values(array_diff($names, $keep))) {
            $this->prune($names);
        }
    }

    /**
     * Delete each photo no guide shows any more; one still shown by another
     * post (a remix) is handed to that post instead. By file name, never full
     * URL: a forum that moved to a new address still has the old one in its posts.
     *
     * @param list<string> $names
     */
    public function prune(array $names): int
    {
        $deleted = 0;

        foreach (array_chunk(array_values(array_unique($names)), 100) as $batch) {
            $deleted += $this->pruneBatch($batch);
        }

        return $deleted;
    }

    /** @param list<string> $names */
    private function pruneBatch(array $names): int
    {
        // One read: which posts still show each photo.
        $holders = GuideTerm::query()
            ->join('guide_cards', 'guide_cards.id', '=', 'guide_terms.card_id')
            ->where('guide_terms.kind', GuideTerm::PHOTO)
            ->whereIn('guide_terms.term', $names)
            ->orderBy('guide_cards.post_id')
            ->get(['guide_terms.term', 'guide_cards.post_id'])
            ->groupBy('term')
            ->map(fn ($rows) => (int) $rows->first()?->getAttribute('post_id'))
            ->all();

        $handed = [];
        foreach ($holders as $name => $postId) {
            $handed[$postId][] = (string) $name;
        }
        foreach ($handed as $postId => $kept) {
            GuidePhoto::query()->whereIn('name', $kept)->update(['post_id' => $postId]);
        }

        $gone = array_values(array_diff($names, array_map('strval', array_keys($holders))));
        if ($gone) {
            $this->disk()->delete($gone);
            GuidePhoto::query()->whereIn('name', $gone)->delete();
        }

        return count($gone);
    }

    /**
     * Uploads past their grace period that never made it into a saved post, and
     * photos whose guides are all gone (a deleted discussion takes its posts
     * and their cards with it, without a per-post event). Bounded per run; the
     * schedule comes back.
     *
     * @param int|null $userId only this member's unattached uploads (the upload endpoint tidies up after its caller)
     */
    public function pruneAbandoned(?int $userId = null, int $limit = 200): int
    {
        $names = GuidePhoto::query()
            ->whereNull('post_id')
            ->where('created_at', '<', Carbon::now()->subHours(self::GRACE_HOURS))
            ->when($userId !== null, fn ($q) => $q->where('user_id', $userId))
            ->orderBy('id')
            ->limit($limit)
            ->pluck('name')
            ->all();

        if ($userId === null) {
            $orphans = GuidePhoto::query()
                ->whereNotNull('post_id')
                ->whereNotIn('name', GuideTerm::query()->select('term')->where('kind', GuideTerm::PHOTO))
                ->orderBy('id')
                ->limit($limit)
                ->pluck('name')
                ->all();
            $names = array_merge($names, $orphans);
        }

        return $names ? $this->prune($names) : 0;
    }
}
