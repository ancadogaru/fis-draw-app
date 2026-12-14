<?php

namespace Tests\Conventions;

use PHPUnit\Framework\TestCase;

/**
 * Code lives in the domain it belongs to (AI.md, rule 5): every enum is declared
 * under app/Domain/<domain>/, next to the classes it describes, never in a folder
 * grouped by kind such as app/Enums.
 */
class EnumsInDomainTest extends TestCase
{
    private const DOMAIN = 'Domain/';

    private const KIND_FOLDERS = ['Enums', 'Enum'];

    public function test_there_is_no_folder_grouped_by_kind(): void
    {
        foreach (self::KIND_FOLDERS as $folder) {
            $this->assertDirectoryDoesNotExist(__DIR__.'/../../app/'.$folder, "Move what is in app/$folder to its domain under app/Domain");
        }
    }

    public function test_every_enum_is_declared_in_a_domain(): void
    {
        $app = realpath(__DIR__.'/../../app');
        $outside = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($app, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($app) + 1));
            if (str_ends_with($relative, '.php') && preg_match('/^\s*enum\s+\w+/m', file_get_contents($file->getPathname()))
                && ! str_starts_with($relative, self::DOMAIN)) {
                $outside[] = $relative;
            }
        }

        $this->assertSame([], $outside, 'These enums are not in a domain under app/Domain');
    }
}
