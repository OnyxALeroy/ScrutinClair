<?php

namespace App\EventListener;

use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleCommandEvent;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

final class ImportLockListener
{
    private const COMMANDS = [
        'app:import-personnalites', 'app:import-assemblee', 'app:import-senat',
        'app:import-votes', 'app:backfill-textes-an',
    ];

    private ?LockInterface $lock = null;

    public function __construct(private readonly LockFactory $factory)
    {
    }

    #[AsEventListener(event: ConsoleEvents::COMMAND)]
    public function lock(ConsoleCommandEvent $event): void
    {
        if (!\in_array($event->getCommand()?->getName(), self::COMMANDS, true)) {
            return;
        }

        $lock = $this->factory->createLock('scrutinclair-import', null);
        if (!$lock->acquire()) {
            throw new \RuntimeException('Un autre import est déjà en cours.');
        }
        $this->lock = $lock;
    }

    #[AsEventListener(event: ConsoleEvents::TERMINATE)]
    public function unlock(ConsoleTerminateEvent $event): void
    {
        $this->lock?->release();
        $this->lock = null;
    }
}
