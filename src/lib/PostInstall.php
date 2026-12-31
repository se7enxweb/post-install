<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\PostInstall;

use Composer\Composer;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\IO\IOInterface;
use Composer\Plugin\Capability\CommandProvider;
use Composer\Plugin\Capable;
use Composer\Plugin\PluginInterface;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use Ibexa\PostInstall\CommandProvider as SetupToolCommandProvider;

class PostInstall implements PluginInterface, Capable, EventSubscriberInterface
{
    /**
     * Runs before the project's own scripts.
     */
    private const PRIORITY = 1000;

    /**
     * The key of this package's settings under "extra" in the composer.json of the project.
     */
    private const NAME = 'se7enxweb/post-install';

    /**
     * What to do with stored files in a folder that was moved away.
     */
    private const STORED_FILES = 'https://github.com/se7enxweb/post-install/blob/5.0/README.md#stored-files-in-the-old-folder';

    public function activate(
        Composer $composer,
        IOInterface $io
    ): void {
        $io->write('[Ibexa PostInstall tool] Activate', true, IOInterface::DEBUG);
    }

    public function deactivate(
        Composer $composer,
        IOInterface $io
    ): void {
        $io->write('[Ibexa PostInstall tool] Deactivate', true, IOInterface::DEBUG);
    }

    public function uninstall(
        Composer $composer,
        IOInterface $io
    ): void {
        $io->write('[Ibexa PostInstall tool] Uninstall', true, IOInterface::DEBUG);
    }

    public function getCapabilities(): array
    {
        return [
            CommandProvider::class => SetupToolCommandProvider::class,
        ];
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            ScriptEvents::POST_INSTALL_CMD => ['moveOldContainerAway', self::PRIORITY],
            ScriptEvents::POST_UPDATE_CMD => ['moveOldContainerAway', self::PRIORITY],
        ];
    }

    /**
     * Moves the cache of production away when its container was built before the packages changed, so that the
     * project's own scripts and the next command start with a new one. It never stops the update.
     */
    public function moveOldContainerAway(Event $event): void
    {
        $io = $event->getIO();
        $extra = $event->getComposer()->getPackage()->getExtra();
        if (($extra[self::NAME]['move-old-container'] ?? true) === false) {
            return;
        }

        $container = new OldContainer(
            (string)getcwd(),
            rtrim((string)$event->getComposer()->getConfig()->get('vendor-dir'), '/\\'),
            (int)($_SERVER['REQUEST_TIME'] ?? time())
        );
        $result = $container->moveAway();

        foreach ($result['moved'] as $folder => $target) {
            $io->write(sprintf(
                $container->hasStoredFiles($target)
                    ? '<info>%1$s was built before this update and is now %2$s.</info> <comment>That folder also holds files of the default file storage, in %2$s/flysystem. Copy them before you remove it: %3$s</comment>'
                    : '<info>%1$s was built before this update and is now %2$s. You can remove that folder after the update.</info>',
                $folder,
                $target,
                self::STORED_FILES
            ));
        }
        foreach ($result['byHand'] as $folder) {
            $io->writeError(sprintf(
                '<warning>%s was built before this update and could not be moved. If the console stops, move that folder away yourself, then run: php bin/console cache:clear</warning>',
                $folder
            ));
        }
    }
}
