<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\PostInstall;

use Ibexa\PostInstall\OldContainer;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Ibexa\PostInstall\OldContainer
 */
final class OldContainerTest extends TestCase
{
    private const START = 1_800_000_000;
    private const TARGET = 'var/cache/prod.before-update-';

    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir() . '/post-install-' . bin2hex(random_bytes(6));
        mkdir($this->projectDir . '/vendor/composer', 0777, true);
        $this->setPackagesChanged(self::START + 10);
    }

    protected function tearDown(): void
    {
        $this->remove($this->projectDir);
    }

    public function testContainerFromBeforeUpdateIsMoved(): void
    {
        $this->buildContainer('prod', self::START - 1000);

        $result = $this->moveAway();

        self::assertSame(['var/cache/prod'], array_keys($result['moved']));
        self::assertSame([], $result['byHand']);
        self::assertStringStartsWith(self::TARGET, $result['moved']['var/cache/prod']);
        self::assertDirectoryDoesNotExist($this->projectDir . '/var/cache/prod');
        self::assertFileExists($this->projectDir . '/' . $result['moved']['var/cache/prod'] . '/App_KernelProdContainer.php');
    }

    public function testContainerBuiltByVisitorDuringUpdateIsMoved(): void
    {
        $this->buildContainer('prod', self::START + 11);

        self::assertSame(['var/cache/prod'], array_keys($this->moveAway()['moved']));
    }

    public function testContainerStaysWhenNoPackageChanged(): void
    {
        $this->setPackagesChanged(self::START - 1000);
        $this->buildContainer('prod', self::START - 500);

        self::assertSame(['moved' => [], 'byHand' => []], $this->moveAway());
        self::assertDirectoryExists($this->projectDir . '/var/cache/prod');
    }

    public function testFirstInstallationHasNothingToMove(): void
    {
        self::assertSame(['moved' => [], 'byHand' => []], $this->moveAway());
    }

    public function testOnlyEnvironmentsWithoutDebugAreMoved(): void
    {
        $this->buildContainer('prod', self::START - 1000);
        $this->buildContainer('staging', self::START - 1000);
        $this->buildContainer('dev', self::START - 1000, 'App_KernelDevDebugContainer.php');
        $this->buildContainer('pro_', self::START - 1000, 'App_KernelProdContainer.php');
        $this->buildContainer('prod~', self::START - 1000, 'App_KernelProdContainer.php');

        self::assertSame(['var/cache/prod', 'var/cache/staging'], array_keys($this->moveAway()['moved']));
        self::assertDirectoryExists($this->projectDir . '/var/cache/dev');
    }

    public function testFolderMovedBeforeStaysAndIsNotOverwritten(): void
    {
        $this->buildContainer('prod', self::START - 1000);
        $first = $this->moveAway()['moved']['var/cache/prod'];
        $this->buildContainer('prod', self::START - 1000);
        $second = $this->moveAway()['moved'];

        self::assertSame(['var/cache/prod'], array_keys($second));
        self::assertNotSame($first, $second['var/cache/prod']);
        self::assertDirectoryExists($this->projectDir . '/' . $first);
        self::assertDirectoryExists($this->projectDir . '/' . $second['var/cache/prod']);
    }

    public function testFolderThatCannotBeMovedIsReported(): void
    {
        $this->buildContainer('prod', self::START - 1000);

        $result = (new OldContainer(
            $this->projectDir,
            $this->projectDir . '/vendor',
            self::START,
            static fn (string $from, string $to): bool => false
        ))->moveAway();

        self::assertSame(['moved' => [], 'byHand' => ['var/cache/prod']], $result);
    }

    public function testLinkIsNotFollowed(): void
    {
        $this->buildContainer('prod', self::START - 1000);
        rename($this->projectDir . '/var/cache', $this->projectDir . '/elsewhere');
        symlink($this->projectDir . '/elsewhere', $this->projectDir . '/var/cache');

        self::assertSame(['moved' => [], 'byHand' => ['var/cache/prod']], $this->moveAway());
        self::assertDirectoryExists($this->projectDir . '/elsewhere/prod');
    }

    /**
     * @return array{moved: array<string, string>, byHand: list<string>}
     */
    private function moveAway(): array
    {
        return (new OldContainer($this->projectDir, $this->projectDir . '/vendor', self::START))->moveAway();
    }

    private function setPackagesChanged(int $time): void
    {
        touch($this->projectDir . '/vendor/composer/installed.php', $time);
    }

    private function buildContainer(
        string $environment,
        int $time,
        ?string $file = null
    ): void {
        $folder = $this->projectDir . '/var/cache/' . $environment;
        mkdir($folder, 0777, true);
        touch($folder . '/' . ($file ?? 'App_Kernel' . ucfirst($environment) . 'Container.php'), $time);
    }

    private function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            foreach (array_diff((array)scandir($path), ['.', '..']) as $name) {
                $this->remove($path . '/' . $name);
            }
            rmdir($path);
        } else {
            unlink($path);
        }
    }
}
