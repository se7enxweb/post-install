<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\PostInstall;

use Closure;
use Throwable;

/**
 * Moves the cache of an environment away when its container was built before the packages changed.
 *
 * Without debug, Symfony starts with the container it finds. After an update, that container can call new classes with
 * old arguments, and then every console command stops, cache:clear included. Environments with debug rebuild it.
 *
 * Composer runs the code of an updated plugin in the same process as the old one, so this class must not use the
 * plugin class. It only renames, and it never throws.
 *
 * @internal
 */
final class OldContainer
{
    private const SUFFIX = '.before-update-';

    private string $projectDir;

    private string $vendorDir;

    private int $startTime;

    private Closure $rename;

    public function __construct(
        string $projectDir,
        string $vendorDir,
        int $startTime,
        ?Closure $rename = null
    ) {
        $this->projectDir = $projectDir;
        $this->vendorDir = $vendorDir;
        $this->startTime = $startTime;
        $this->rename = $rename ?? static fn (string $from, string $to): bool => @rename($from, $to);
    }

    /**
     * @return array{moved: array<string, string>, byHand: list<string>} folders relative to the project
     */
    public function moveAway(): array
    {
        $result = ['moved' => [], 'byHand' => []];

        try {
            if ($this->projectDir === '') {
                return $result;
            }

            clearstatcache();
            $changed = @filemtime($this->vendorDir . '/composer/installed.php');
            if ($changed === false) {
                return $result;
            }

            foreach ($this->findCaches() as $folder => $built) {
                // A visitor can have built a container while the packages were being replaced
                if ($built > $changed && $changed < $this->startTime) {
                    continue;
                }

                $target = $this->findTarget($folder);
                if ($this->isLinked($folder) || !($this->rename)($this->projectDir . '/' . $folder, $this->projectDir . '/' . $target)) {
                    $result['byHand'][] = $folder;
                } else {
                    $result['moved'][$folder] = $target;
                }
            }
        } catch (Throwable $exception) {
            $result['byHand'][] = 'var/cache/prod';
        }

        return $result;
    }

    /**
     * Project templates used to keep the default file storage of Flysystem in the cache folder.
     */
    public function hasStoredFiles(string $folder): bool
    {
        $storage = $this->projectDir . '/' . $folder . '/flysystem';
        if (!is_dir($storage)) {
            return false;
        }

        // The folder can belong to the user of the web server alone
        $files = @scandir($storage);

        return $files === false || count($files) > 2;
    }

    /**
     * @return array<string, int> the time the container was built, by folder
     */
    private function findCaches(): array
    {
        $caches = [];
        foreach (@scandir($this->projectDir . '/var/cache') ?: [] as $environment) {
            // Not the folders of Symfony (prod~, pro_) and those moved away before
            if (preg_match('/^[a-z0-9_-]+$/iD', $environment) !== 1) {
                continue;
            }

            $folder = 'var/cache/' . $environment;
            $suffix = ucfirst($environment) . 'Container.php';
            foreach (@scandir($this->projectDir . '/' . $folder) ?: [] as $file) {
                if (substr($file, -strlen($suffix)) === $suffix) {
                    $caches[$folder] = max($caches[$folder] ?? 0, (int)@filemtime($this->projectDir . '/' . $folder . '/' . $file));
                }
            }
        }

        return $caches;
    }

    private function isLinked(string $folder): bool
    {
        foreach (['var', 'var/cache', $folder] as $path) {
            if (is_link($this->projectDir . '/' . $path)) {
                return true;
            }
        }

        return false;
    }

    private function findTarget(string $folder): string
    {
        $target = $folder . self::SUFFIX . date('Ymd-His', $this->startTime);
        $number = 1;
        $name = $target;
        while (file_exists($this->projectDir . '/' . $name)) {
            $name = $target . '-' . ++$number;
        }

        return $name;
    }
}
