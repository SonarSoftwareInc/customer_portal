<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

class RedactPaymentLogs extends Command
{
    private const PAYMENT_RESULT = '/^\[[^\]]*\] \S+\.(?:INFO|ERROR): \{.*"success":(?:true|false)/';

    private const RESPONSE_MESSAGE = '/"response_message":"(?:[^"\\\\]++|\\\\.)*+"/';

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sonar:redactpaymentlogs';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Redact the processor response in payment results written to the logs.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $redacted = 0;
        foreach (glob(storage_path('logs/laravel*.log')) ?: [] as $path) {
            try {
                $redacted += $this->redact($path);
            } catch (Throwable $e) {
                $this->error('Could not redact the payment responses in '.basename($path).': '.$e->getMessage());

                return self::FAILURE;
            }
        }

        $this->info('Redacted '.$redacted.' logged payment responses.');

        return self::SUCCESS;
    }

    private function redact(string $path): int
    {
        $redactedPath = $path.'.redacting';
        $source = fopen($path, 'r');
        $target = fopen($redactedPath, 'w');
        $redacted = 0;

        try {
            while (($line = fgets($source)) !== false) {
                $redactedLine = preg_match(self::PAYMENT_RESULT, $line)
                    ? preg_replace(self::RESPONSE_MESSAGE, '"response_message":"[redacted]"', $line)
                    : $line;
                if ($redactedLine === null || preg_last_error() !== PREG_NO_ERROR) {
                    throw new RuntimeException(preg_last_error_msg());
                }
                if ($redactedLine !== $line) {
                    $redacted++;
                }
                fwrite($target, $redactedLine);
            }
            fclose($source);
            fclose($target);

            if ($redacted > 0) {
                chmod($redactedPath, fileperms($path) & 0777);
                rename($redactedPath, $path);
            }
        } finally {
            if (file_exists($redactedPath)) {
                unlink($redactedPath);
            }
        }

        return $redacted;
    }
}
