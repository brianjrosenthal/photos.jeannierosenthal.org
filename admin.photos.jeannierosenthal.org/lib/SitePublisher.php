<?php
declare(strict_types=1);

/** Starts the configured publish command (rebuilds the public site) in the background. */
class SitePublisher
{
    public function __construct(private ActivityLog $activityLog, private string $command, private string $logFile)
    {
    }

    public function startPublishing(UserContext $ctx): void
    {
        if ($this->command === '') {
            throw new RuntimeException("No 'publish_command' is set in config.local.php.");
        }
        $logFile = $this->logFile !== '' ? $this->logFile : '/dev/null';
        if ($logFile !== '/dev/null' && !is_dir(dirname($logFile))) {
            throw new RuntimeException('The publish log directory does not exist: ' . dirname($logFile));
        }
        $shell = sprintf('nohup %s >> %s 2>&1 &', $this->command, escapeshellarg($logFile));
        exec($shell, $output, $exitCode);
        if ($exitCode !== 0) {
            throw new RuntimeException("Could not start the publish command (exit $exitCode).");
        }
        $this->activityLog->record($ctx, 'site.publish');
    }
}
