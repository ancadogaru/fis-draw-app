<?php

namespace Tests\Conventions;

use PHPUnit\Framework\TestCase;

/**
 * Every class in app/ has its own unit test class at the mirrored path:
 * app/Services/DrawService.php -> tests/Unit/Services/DrawServiceTest.php.
 *
 * Exempt: the HTTP layer (tested end to end in tests/Feature), exception
 * classes, interfaces, enums that only list cases, the service provider, and models with no behaviour of their own.
 * A new class either gets a test or a line here with the reason.
 */
class UnitTestPerClassTest extends TestCase
{
    private const EXEMPT_DIRECTORIES = [
        'Http/Controllers/' => 'tests/Feature',
        'Http/Requests/' => 'tests/Feature',
        'Http/Resources/' => 'tests/Feature',
    ];

    private const EXEMPT_CLASSES = [
        'Providers/AppServiceProvider.php' => 'container bindings and gates; the gates are tested through the routes in tests/Feature',
        'Domain/Randomness/BeaconUnavailable.php' => 'exception',
        'Domain/Draw/DrawInputException.php' => 'exception',
        'Services/DrawConflict.php' => 'exception',
        'Services/IdempotencyConflict.php' => 'exception',
        'Services/Failures/DrawFailed.php' => 'exception',
        'Models/AlertNotification.php' => 'casts and relations only',
        'Models/AuditEvent.php' => 'casts only; the chain is tested in AuditLoggerTest',
        'Models/DrawFailure.php' => 'casts only',
        'Models/DrawResult.php' => 'casts only',
        'Models/Incident.php' => 'casts and relations only',
        'Models/Monitor.php' => 'casts only; open incidents are tested in EloquentMonitoringRepositoryTest',
        'Models/RuleSetVersion.php' => 'casts only; immutability is tested in Concerns/ImmutableTest',
    ];

    public function test_every_class_has_its_own_unit_test(): void
    {
        $app = realpath(__DIR__.'/../../app');
        $missing = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($app, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($app) + 1));
            if ($file->getExtension() !== 'php' || isset(self::EXEMPT_CLASSES[$relative])) {
                continue;
            }
            // An interface, or an enum that only lists cases, has no behaviour of its own.
            $source = file_get_contents($file->getPathname());
            if (preg_match('/^interface\s/m', $source) || (preg_match('/^enum\s/m', $source) && ! str_contains($source, 'function '))) {
                continue;
            }
            foreach (array_keys(self::EXEMPT_DIRECTORIES) as $dir) {
                if (str_starts_with($relative, $dir)) {
                    continue 2;
                }
            }
            $test = __DIR__.'/../Unit/'.substr($relative, 0, -4).'Test.php';
            if (! is_file($test)) {
                $missing[] = $relative;
            }
        }
        sort($missing);

        $this->assertSame([], $missing, 'These classes have no tests/Unit/<same path>Test.php');
    }

    public function test_every_unit_test_points_at_an_existing_class(): void
    {
        $unit = realpath(__DIR__.'/../Unit');
        $orphans = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($unit, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen($unit) + 1);
            if (! str_ends_with($relative, 'Test.php')) {
                continue;
            }
            if (! is_file(__DIR__.'/../../app/'.substr($relative, 0, -8).'.php')) {
                $orphans[] = $relative;
            }
        }

        $this->assertSame([], $orphans, 'Unit tests must sit at the path of the class they test');
    }
}
