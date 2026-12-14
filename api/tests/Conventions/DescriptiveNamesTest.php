<?php

namespace Tests\Conventions;

use PHPUnit\Framework\TestCase;

/**
 * Variables say what they hold (AI.md, rule 7): no one- or two-letter names such as $a, $e, $rs.
 * `$id` is the only short name allowed, because it is a word.
 */
class DescriptiveNamesTest extends TestCase
{
    /** Shorter than this, counting the $, is refused. */
    private const MIN_LENGTH = 4;

    private const ALLOWED = ['$id'];

    private const FOLDERS = ['app', 'config', 'database', 'routes', 'tests'];

    public function test_no_variable_has_a_one_or_two_letter_name(): void
    {
        $root = realpath(__DIR__.'/../..');
        $found = [];
        foreach (self::FOLDERS as $folder) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$folder", \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if (! str_ends_with($file->getFilename(), '.php')) {
                    continue;
                }
                foreach (token_get_all(file_get_contents($file->getPathname())) as $token) {
                    if (is_array($token) && $token[0] === T_VARIABLE && strlen($token[1]) < self::MIN_LENGTH
                        && ! in_array($token[1], self::ALLOWED, true)) {
                        $found[] = substr($file->getPathname(), strlen($root) + 1).":{$token[2]} {$token[1]}";
                    }
                }
            }
        }

        $this->assertSame([], array_values(array_unique($found)), 'Give these variables names that say what they hold');
    }
}
