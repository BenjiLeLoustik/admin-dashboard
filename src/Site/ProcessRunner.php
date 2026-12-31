<?php

declare(strict_types=1);

namespace App\Site;

use NeoPHP\Component\Container\Attribute\Autowire;

/**
 * Runs programs without a shell: the arguments are never interpreted.
 *
 * The environment is built from scratch. A site must not inherit the variables of this application:
 * NeoPHP gives them priority over .env files, so a migration would run on our own database.
 */
class ProcessRunner
{
    private const TIMEOUT = '900';

    private const READ_TIMEOUT = '10';

    private const NULL_DEVICE = '/dev/null';

    public function __construct(#[Autowire('%kernel.root_path%')] private string $rootPath)
    {
    }

    /** Appends the output to the log file. @param list<string> $command */
    public function run(array $command, string $directory, string $log): bool
    {
        file_put_contents($log, "\n$ " . implode(' ', $command) . "\n", FILE_APPEND);

        $process = proc_open(
            // --foreground: stays in the process group of the operation, which can then be stopped as a whole
            ['timeout', '--foreground', self::TIMEOUT, ...$command],
            [['file', self::NULL_DEVICE, 'r'], ['file', $log, 'a'], ['file', $log, 'a']],
            $pipes,
            $directory,
            $this->environment(),
        );

        return is_resource($process) && proc_close($process) === 0;
    }

    /** Returns the output, null when the command fails. @param list<string> $command */
    public function read(array $command, string $directory): ?string
    {
        $process = proc_open(
            ['timeout', self::READ_TIMEOUT, ...$command],
            [['file', self::NULL_DEVICE, 'r'], ['pipe', 'w'], ['file', self::NULL_DEVICE, 'w']],
            $pipes,
            $directory,
            $this->environment(),
        );

        if (!is_resource($process)) {
            return null;
        }

        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return proc_close($process) === 0 ? trim($output) : null;
    }

    /** Starts a process that outlives the HTTP request. @param list<string> $command */
    public function detach(array $command, string $log): bool
    {
        $process = proc_open(
            ['setsid', '--fork', ...$command],
            [['file', self::NULL_DEVICE, 'r'], ['file', $log, 'a'], ['file', $log, 'a']],
            $pipes,
            $this->rootPath,
            $this->environment(),
        );

        return is_resource($process) && proc_close($process) === 0;
    }

    /** Stops a detached process and everything it started. */
    public function stop(int $pid): bool
    {
        return $pid > 1 && $this->read(['sh', '-c', 'kill -TERM -- "-$1"', 'sh', (string) $pid], '/') !== null;
    }

    /** @return array<string, string> */
    private function environment(): array
    {
        $home = $this->rootPath . '/var/home';

        if (!is_dir($home)) {
            @mkdir($home, 0o700, true);
        }

        return [
            'PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
            'HOME' => $home,
            'COMPOSER_HOME' => $home . '/composer',
            'LANG' => 'C.UTF-8',
            // Where Xdebug is installed, it would fill the logs with huge traces and slow everything down
            'XDEBUG_MODE' => 'off',
            // Fail instead of waiting for a password
            'GIT_TERMINAL_PROMPT' => '0',
            'GIT_SSH_COMMAND' => 'ssh -oBatchMode=yes',
        ];
    }
}
