<?php

namespace ErnestDefoe\Stepwise\Photos;

use Flarum\Foundation\AbstractImageValidator;
use Flarum\Locale\TranslatorInterface;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Validation\Factory;
use Intervention\Image\ImageManager;
use Psr\Http\Message\UploadedFileInterface;

/**
 * A guide photo: JPEG, PNG or WebP, up to the admin's size limit (10 MB by default).
 *
 * 🚨 Judged by CONTENT. Core's check reads the type the browser claimed, which
 * the uploader controls; the bytes' own signature is checked here first, so a
 * GIF, an SVG or a script renamed `.jpg` and sent as `image/jpeg` is refused
 * before anything decodes it. Core's checks then run as well: the byte size
 * before reading, the pixel count before decoding (a decompression bomb), and
 * a full decode.
 */
class PhotoValidator extends AbstractImageValidator
{
    public const MAX_MB = 'ernestdefoe-stepwise.photo_max_mb';

    private const TYPES = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    public function __construct(Factory $validator, TranslatorInterface $translator, ImageManager $imageManager, private readonly SettingsRepositoryInterface $settings)
    {
        parent::__construct($validator, $translator, $imageManager);
    }

    /** In kilobytes, as core expects; the setting is in megabytes, clamped to 1–50. */
    public function getMaxSize(): int
    {
        return min(50, max(1, (int) $this->settings->get(self::MAX_MB))) * 1024;
    }

    /** @return list<string> */
    protected function getAllowedTypes(): array
    {
        return ['jpeg', 'jpg', 'png', 'webp'];
    }

    protected function assertFileMimes(UploadedFileInterface $file): void
    {
        // The type is in the first bytes; a photo's EXIF block can push a JPEG's frame header past 64 KB.
        $stream = $file->getStream();
        $stream->rewind();
        $info = @getimagesizefromstring($stream->read(262144));
        $stream->rewind();

        if ($info === false || ! in_array($info[2], self::TYPES, true)) {
            $this->raise('mimes', [':values' => implode(', ', $this->getAllowedTypes())]);
        }

        parent::assertFileMimes($file);
    }
}
