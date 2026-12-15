<?php

namespace Tests\Conventions;

use PHPUnit\Framework\TestCase;

/**
 * Multi-line arrays hold one key per line, so a diff shows exactly which key changed and
 * a reviewer never has to hunt along a long line. PHP CS Fixer has no rule for it.
 *
 * Flagged: a line that starts with 'key' => value and carries another 'key' => after a comma.
 * An array that fits on one line is fine.
 */
class OneArrayKeyPerLineTest extends TestCase
{
    private const DIRECTORIES = ['app', 'database', 'routes', 'config', 'tests'];

    public function test_no_line_holds_two_keys_of_a_multi_line_array(): void
    {
        $root = realpath(__DIR__.'/../..');
        $offenders = [];
        foreach (self::DIRECTORIES as $directory) {
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$directory, \FilesystemIterator::SKIP_DOTS));
            foreach ($files as $file) {
                if ($file->getExtension() !== 'php' || $file->getRealPath() === __FILE__) {
                    continue;
                }
                foreach (file($file->getPathname()) as $number => $line) {
                    if (preg_match("/^\s+'\w+' => [^\[\]]*, '\w+' =>/", $line)) {
                        $offenders[] = substr($file->getPathname(), strlen($root) + 1).':'.($number + 1);
                    }
                }
            }
        }

        $this->assertSame([], $offenders, 'Put each array key on its own line.');
    }
}
