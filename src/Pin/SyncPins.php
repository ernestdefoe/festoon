<?php

namespace ErnestDefoe\Festoon\Pin;

use Flarum\Console\AbstractCommand;

/** Pins and unpins occasions' discussions; scheduled every five minutes. */
class SyncPins extends AbstractCommand
{
    public function __construct(protected Pinner $pinner)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('festoon:pins')->setDescription("Pin each occasion's discussion while it is up, and unpin it after.");
    }

    protected function fire(): int
    {
        $result = $this->pinner->sync();
        $this->info(sprintf('Pinned %d, unpinned %d.', count($result['pinned']), count($result['unpinned'])));

        return self::SUCCESS;
    }
}
