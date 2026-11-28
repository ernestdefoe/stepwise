<?php

namespace ErnestDefoe\Stepwise\Api;

use ErnestDefoe\Stepwise\GuidePhoto;
use ErnestDefoe\Stepwise\Photos\Photos;
use ErnestDefoe\Stepwise\Photos\PhotoValidator;
use Flarum\Api\Context;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Serializer;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Post\Exception\FloodingException;
use Flarum\User\User;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Eloquent\Builder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\UploadedFileInterface;
use Tobyz\JsonApiServer\Context as BaseContext;

use function Tobyz\JsonApiServer\json_api_response;

/**
 * A photo for a guide (type `guide-photos`).
 *
 * POST /api/guide-photos   multipart `photo`  →  the stored photo, with its `url`
 *
 * The photo is stored now and checked when the post that shows it is SAVED
 * (Listener\CheckImages), because that post does not exist yet. One that never
 * makes it into a post is deleted after a day. A member only reaches their own.
 *
 * @extends AbstractDatabaseResource<GuidePhoto>
 */
class PhotoResource extends AbstractDatabaseResource
{
    public const PERMISSION = 'ernestdefoe-stepwise.uploadPhotos';

    public function __construct(
        private readonly Photos $photos,
        private readonly PhotoValidator $validator,
        private readonly Cache $cache,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function type(): string
    {
        return 'guide-photos';
    }

    public function model(): string
    {
        return GuidePhoto::class;
    }

    /** @param Builder<GuidePhoto> $query */
    public function scope(Builder $query, BaseContext $context): void
    {
        $actor = $context->getActor();
        $query->where('guide_photos.user_id', $actor->isGuest() ? 0 : $actor->id);
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Endpoint::make('upload')
                ->route('POST', '/')
                ->authenticated()
                ->can(self::PERMISSION)
                ->action(fn (Context $context): GuidePhoto => $this->upload($context->getActor(), $context->request->getUploadedFiles()['photo'] ?? null))
                // A collection-level endpoint has no model in its context, so it says how to answer.
                ->response(fn (Context $context, GuidePhoto $photo): ResponseInterface => json_api_response($this->document($context, $photo), 201)),
        ];
    }

    private function upload(User $actor, mixed $file): GuidePhoto
    {
        // Each upload is a decode and an encode: ten a minute and a hundred a day is plenty for any guide.
        if (! $actor->isAdmin() && (! $this->spend("stepwise.photos.$actor->id.m", 10, 60) || ! $this->spend("stepwise.photos.$actor->id.d", 100, 86400))) {
            throw new FloodingException();
        }

        if (! $file instanceof UploadedFileInterface) {
            throw new ValidationException(['photo' => $this->translator->trans('ernestdefoe-stepwise.api.photo_missing')]);
        }

        $this->validator->assertImageValid('photo', $file);
        $photo = $this->photos->store((string) $file->getStream()->getMetadata('uri'), (int) $actor->id);

        // Tidy up after this member: forums without a scheduler still lose abandoned uploads.
        $this->photos->pruneAbandoned((int) $actor->id, 20);

        return $photo;
    }

    /** A window that starts with the first use, so no clock boundary resets it early. */
    private function spend(string $counter, int $limit, int $ttl): bool
    {
        $this->cache->add($counter, 0, $ttl);

        return $this->cache->increment($counter) <= $limit;
    }

    /** @return array{data: mixed} */
    private function document(Context $context, GuidePhoto $photo): array
    {
        $serializer = new Serializer($context);
        $serializer->addPrimary($this, $photo, []);
        [$primary] = $serializer->serialize();

        return ['data' => $primary[0]];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('url')->get(fn (GuidePhoto $photo) => $this->photos->url($photo->name)),
        ];
    }
}
