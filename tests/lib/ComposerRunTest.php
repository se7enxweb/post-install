<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace Ibexa\Tests\PostInstall;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Runs Composer in a small project, without the network.
 *
 * @coversNothing
 */
final class ComposerRunTest extends TestCase
{
    private const MOVED = 'var/cache/prod was built before this update';
    private const REMOVE = 'You can remove that folder after the update.';

    private Filesystem $filesystem;

    private string $dir;

    protected function setUp(): void
    {
        $this->filesystem = new Filesystem();
        $this->dir = sys_get_temp_dir() . '/post-install-run-' . bin2hex(random_bytes(6));

        $this->createPlugin('1.0.0', '<?php
            namespace Ibexa\PostInstall;
            class PostInstall implements \Composer\Plugin\PluginInterface
            {
                public function activate(\Composer\Composer $composer, \Composer\IO\IOInterface $io): void {}
                public function deactivate(\Composer\Composer $composer, \Composer\IO\IOInterface $io): void {}
                public function uninstall(\Composer\Composer $composer, \Composer\IO\IOInterface $io): void {}
            }');
        $this->createPlugin('2.0.0', null);
        $this->filesystem->mkdir([$this->dir . '/library-1.0.0', $this->dir . '/library-2.0.0', $this->dir . '/project']);
    }

    protected function tearDown(): void
    {
        $this->filesystem->chmod($this->dir . '/project', 0777, 0, true);
        $this->filesystem->remove($this->dir);
    }

    public function testUpdateFromOlderPluginMovesContainerInSameRun(): void
    {
        $this->installAndBuild('1.0.0', '1.0.0');

        $this->assertMoved($this->runComposer('update', '2.0.0', '2.0.0'));
    }

    /**
     * @dataProvider provideOptions
     */
    public function testUpdateMovesContainerBeforeScripts(string ...$options): void
    {
        $this->installAndBuild('2.0.0', '1.0.0');

        $this->assertMoved($this->runComposer('update', '2.0.0', '2.0.0', [], ...$options));
    }

    /**
     * @return iterable<string, list<string>>
     */
    public static function provideOptions(): iterable
    {
        yield 'no option' => [];
        yield '--no-dev' => ['--no-dev'];
    }

    public function testUpdateWithoutScriptsMovesContainer(): void
    {
        $this->installAndBuild('2.0.0', '1.0.0');

        $output = $this->runComposer('update', '2.0.0', '2.0.0', [], '--no-scripts');

        self::assertStringContainsString(self::MOVED, $output);
        self::assertStringNotContainsString('script:', $output);
        self::assertDirectoryDoesNotExist($this->dir . '/project/var/cache/prod');
    }

    public function testStoredFilesAreNamedBeforeFolderIsRemoved(): void
    {
        $this->installAndBuild('2.0.0', '1.0.0');
        $this->filesystem->dumpFile($this->dir . '/project/var/cache/prod/flysystem/report.txt', 'kept');

        $output = $this->runComposer('update', '2.0.0', '2.0.0');

        $this->assertMoved($output);
        self::assertStringContainsString('Copy them before you remove it', $output);
        self::assertStringNotContainsString(self::REMOVE, $output);
        self::assertCount(1, (array)glob($this->dir . '/project/var/cache/prod.before-update-*/flysystem/report.txt'));
    }

    public function testEmptyFileStorageIsNotNamed(): void
    {
        $this->installAndBuild('2.0.0', '1.0.0');
        $this->filesystem->mkdir($this->dir . '/project/var/cache/prod/flysystem');

        self::assertStringContainsString(self::REMOVE, $this->runComposer('update', '2.0.0', '2.0.0'));
    }

    public function testInstallWithoutChangesLeavesContainer(): void
    {
        $this->installAndBuild('2.0.0', '1.0.0');

        self::assertStringNotContainsString(self::MOVED, $this->runComposer('install', '2.0.0', '1.0.0'));
        self::assertDirectoryExists($this->dir . '/project/var/cache/prod');
    }

    public function testFirstInstallationPrintsNothing(): void
    {
        self::assertStringNotContainsString('var/cache', $this->runComposer('update', '2.0.0', '1.0.0'));
    }

    public function testSettingSwitchesItOff(): void
    {
        $this->installAndBuild('2.0.0', '1.0.0');

        $output = $this->runComposer('update', '2.0.0', '2.0.0', ['se7enxweb/post-install' => ['move-old-container' => false]]);

        self::assertStringNotContainsString(self::MOVED, $output);
        self::assertDirectoryExists($this->dir . '/project/var/cache/prod');
    }

    public function testUpdateSucceedsWithoutPermission(): void
    {
        $this->installAndBuild('2.0.0', '1.0.0');
        chmod($this->dir . '/project/var/cache', 0555);
        if (is_writable($this->dir . '/project/var/cache')) {
            self::markTestSkipped('This user may write everywhere.');
        }

        $output = $this->runComposer('update', '2.0.0', '2.0.0');

        self::assertStringContainsString('could not be moved', $output);
        self::assertStringContainsString('script: container there', $output);
    }

    private function assertMoved(string $output): void
    {
        self::assertStringContainsString(self::MOVED, $output);
        self::assertStringContainsString('script: container gone', $output);
        self::assertCount(1, (array)glob($this->dir . '/project/var/cache/prod.before-update-*/App_KernelProdContainer.php'));
    }

    private function installAndBuild(
        string $plugin,
        string $library
    ): void {
        $this->runComposer('update', $plugin, $library);
        sleep(1);
        $this->filesystem->dumpFile($this->dir . '/project/var/cache/prod/App_KernelProdContainer.php', '');
        sleep(1);
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function runComposer(
        string $command,
        string $plugin,
        string $library,
        array $extra = [],
        string ...$options
    ): string {
        $repositories = [
            ['packagist.org' => false],
            $this->createRepository('plugin-' . $plugin, [
                'name' => 'se7enxweb/post-install',
                'version' => $plugin,
                'type' => 'composer-plugin',
                'require' => ['composer-plugin-api' => '^2.0'],
                'autoload' => ['psr-4' => ['Ibexa\\PostInstall\\' => 'src/lib/']],
                'extra' => ['class' => 'Ibexa\\PostInstall\\PostInstall'],
            ]),
            $this->createRepository('library-' . $library, ['name' => 'example/library', 'version' => $library]),
        ];

        $this->filesystem->dumpFile($this->dir . '/project/script.php', '<?php
            echo "script: container ", is_dir("var/cache/prod") ? "there" : "gone", "\n";');
        $this->filesystem->dumpFile($this->dir . '/project/composer.json', json_encode([
            'name' => 'example/project',
            'version' => '1.0.0',
            'repositories' => $repositories,
            'require' => ['se7enxweb/post-install' => $plugin, 'example/library' => $library],
            'scripts' => ['post-install-cmd' => '@php script.php', 'post-update-cmd' => '@php script.php'],
            'extra' => (object)$extra,
            'config' => ['allow-plugins' => ['se7enxweb/post-install' => true]],
        ], JSON_THROW_ON_ERROR));

        $process = new Process(
            [PHP_BINARY, dirname(__DIR__, 2) . '/vendor/composer/composer/bin/composer', $command, '--no-interaction', '--no-ansi', ...$options],
            $this->dir . '/project',
            ['COMPOSER_HOME' => $this->dir . '/home', 'COMPOSER_ALLOW_SUPERUSER' => '1']
        );
        $process->mustRun();

        return $process->getOutput() . $process->getErrorOutput();
    }

    /**
     * @param array<string, mixed> $package
     *
     * @return array{type: string, package: array<string, mixed>}
     */
    private function createRepository(
        string $folder,
        array $package
    ): array {
        return ['type' => 'package', 'package' => $package + [
            'dist' => ['type' => 'path', 'url' => $this->dir . '/' . $folder],
            'transport-options' => ['symlink' => false],
        ]];
    }

    private function createPlugin(
        string $version,
        ?string $code
    ): void {
        $target = $this->dir . '/plugin-' . $version . '/src/lib';
        if ($code === null) {
            $this->filesystem->mirror(dirname(__DIR__, 2) . '/src/lib', $target);
        } else {
            $this->filesystem->dumpFile($target . '/PostInstall.php', $code);
        }
    }
}
