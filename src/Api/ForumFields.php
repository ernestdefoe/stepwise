<?php

namespace ErnestDefoe\Stepwise\Api;

use ErnestDefoe\Stepwise\Api\PhotoResource;
use Flarum\Api\Context;
use Flarum\Api\Schema;

/** On every page: whether this visitor may upload guide photos. Permissions are already loaded, so no query. */
class ForumFields
{
    /** @return list<Schema\Boolean> */
    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('canUploadGuidePhotos')->get(fn ($forum, Context $context) => $context->getActor()->can(PhotoResource::PERMISSION)),
        ];
    }
}
