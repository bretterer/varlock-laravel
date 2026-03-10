<?php

namespace Bretterer\VarlockLaravel\Console;

use Illuminate\Console\Command;

class ScanCommand extends Command
{
    protected $signature = 'varlock:scan
        {--staged : Only scan staged files}
        {--install-hook : Install a pre-commit git hook for scanning}';

    protected $description = 'Scan project files for leaked sensitive values';

    public function handle(): int
    {
        $binary = config('varlock.binary', 'npx varlock');
        $command = "{$binary} scan";

        if ($this->option('staged')) {
            $command .= ' --staged';
        }

        if ($this->option('install-hook')) {
            $command .= ' --install-hook';
        }

        $this->info('Running varlock scan...');
        $this->newLine();

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes, base_path());

        if (! is_resource($process)) {
            $this->error('Failed to execute varlock CLI.');

            return self::FAILURE;
        }

        fclose($pipes[0]);

        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitCode = proc_close($process);

        if ($stdout) {
            $this->line($stdout);
        }

        if ($stderr) {
            $this->error($stderr);
        }

        return $exitCode === 0 ? self::SUCCESS : self::FAILURE;
    }
}
