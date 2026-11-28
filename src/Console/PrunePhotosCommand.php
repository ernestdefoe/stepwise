<?php

namespace ErnestDefoe\Stepwise\Console;

use ErnestDefoe\Stepwise\Photos\Photos;
use Flarum\Console\AbstractCommand;

/** Deletes uploads that never made it into a post, and photos no guide shows any more. Scheduled daily. */
class PrunePhotosCommand extends AbstractCommand
{
    public function __construct(private readonly Photos $photos)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('stepwise:prune-photos')->setDescription('Delete guide photos that no guide shows.');
    }

    protected function fire(): int
    {
        $this->info('Deleted '.$this->photos->pruneAbandoned().' photos.');

        return 0;
    }
}
