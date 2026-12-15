<?php

namespace Tests\Conventions;

use PHPUnit\Framework\TestCase;

/** Windows cannot check out a file whose name has any of these characters (a stray shell redirect can create one). */
class PortableFileNamesTest extends TestCase
{
    public function test_no_file_name_has_a_character_windows_rejects(): void
    {
        $root = realpath(__DIR__.'/../..');
        $offenders = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
            \RecursiveIteratorIterator::CATCH_GET_CHILD,
        );
        foreach ($files as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            if (str_starts_with($path, 'vendor/') || str_starts_with($path, 'node_modules/') || str_starts_with($path, 'storage/')) {
                continue;
            }
            if (preg_match('/["*:<>?|\[\]]/', $file->getFilename())) {
                $offenders[] = $path;
            }
        }

        $this->assertSame([], $offenders, 'Rename or delete these files: Windows cannot check them out.');
    }
}
