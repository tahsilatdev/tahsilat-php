<?php

declare(strict_types=1);

namespace Tahsilat\Tests;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tahsilat\Tahsilat;

class PackageTest extends TestCase
{
    public function testVersionMatchesTheChangelog(): void
    {
        preg_match('/^## \[(\d[^\]]*)\]/m', (string) file_get_contents(__DIR__ . '/../CHANGELOG.md'), $match);

        $this->assertSame($match[1], Tahsilat::VERSION);
    }

    public function testInitLoadsEverySourceFileWithoutComposer(): void
    {
        $init = (string) realpath(__DIR__ . '/../init.php');
        $output = (string) shell_exec(sprintf(
            '%s -r %s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg('require ' . var_export($init, true) . '; echo json_encode(get_included_files());')
        ));
        $loaded = json_decode($output, true);

        $this->assertIsArray($loaded, $output);

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname($init) . '/src', RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $this->assertContains($file->getPathname(), $loaded);
        }
    }
}
