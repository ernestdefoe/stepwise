<?php

namespace ErnestDefoe\Stepwise\Photos;

use Flarum\Foundation\Paths;
use Flarum\Http\UrlGenerator;

/** The photo disk's local settings (extend.php), resolved only when the disk is first used. */
class DiskConfig
{
    /** @return array<string, string> */
    public function __invoke(Paths $paths, UrlGenerator $url): array
    {
        return Photos::config($paths, $url);
    }
}
