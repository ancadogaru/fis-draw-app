<?php

namespace App\Console\Commands;

use App\Domain\Draw\DrawInputException;
use App\Services\RuleSets\RuleSetPublisher;
use Illuminate\Console\Command;

/**
 * Loads the example rule sets from database/fixtures/rule-sets/*.json, one rule
 * set per file. Safe to run again: an unchanged file is skipped, a changed one
 * is published as a new version (published versions are read-only).
 */
class LoadRuleSetFixtures extends Command
{
    protected $signature = 'rule-sets:load-fixtures
        {--path= : Folder or single JSON file (default: database/fixtures/rule-sets)}
        {--force : Run even when APP_ENV is production}';

    protected $description = 'Load example rule sets from fixture files';

    public function handle(RuleSetPublisher $publisher): int
    {
        if (app()->environment('production') && ! $this->option('force')) {
            $this->error('Refusing to load example rule sets in production.');

            return self::FAILURE;
        }

        $path = $this->option('path') ?: database_path('fixtures/rule-sets');
        $files = is_dir($path) ? glob(rtrim($path, '/').'/*.json') : (is_file($path) ? [$path] : []);
        sort($files);
        if ($files === []) {
            $this->error("No rule set files found at $path");

            return self::FAILURE;
        }

        $failed = 0;
        foreach ($files as $file) {
            $data = json_decode((string) file_get_contents($file), true);
            if (! is_array($data) || ! isset($data['key'], $data['name'], $data['definition'])) {
                $this->error(basename($file).': needs key, name and definition');
                $failed++;

                continue;
            }
            try {
                [$version, $created] = $publisher->publish($data, null, true, 'fixture:'.basename($file));
            } catch (DrawInputException $exception) {
                $this->error(basename($file).': '.$exception->getMessage().' '.json_encode($exception->errors));
                $failed++;

                continue;
            }
            $this->line(sprintf('%-28s v%d  %s', $version->key, $version->version, $created ? 'published' : 'unchanged'));
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
