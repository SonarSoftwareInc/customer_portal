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
        $failed = false;
        foreach (glob(storage_path('logs/laravel*.log')) ?: [] as $path) {
            try {
                $redacted += $this->redact($path);
            } catch (Throwable $e) {
                $this->error('Could not redact the payment responses in '.basename($path).': '.$e->getMessage());
                $failed = true;
            }
        }

        $this->info('Redacted '.$redacted.' logged payment responses.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Overwrites each response in place, at its original length. The portal can be
     * logging meanwhile, and replacing the file would lose those entries and could
     * change the file's owner.
     */
    private function redact(string $path): int
    {
        $log = fopen($path, 'r+');
        $redacted = 0;

        try {
            $lineStart = 0;
            while (($line = fgets($log)) !== false) {
                $lineEnd = $lineStart + strlen($line);
                $redactedLine = preg_match(self::PAYMENT_RESULT, $line)
                    ? preg_replace_callback(self::RESPONSE_MESSAGE, fn (array $match) => $this->mask($match[0]), $line)
                    : $line;
                if ($redactedLine === null || preg_last_error() !== PREG_NO_ERROR) {
                    throw new RuntimeException(preg_last_error_msg());
                }
                if ($redactedLine !== $line) {
                    fseek($log, $lineStart);
                    fwrite($log, $redactedLine);
                    fseek($log, $lineEnd);
                    $redacted++;
                }
                $lineStart = $lineEnd;
            }
        } finally {
            fclose($log);
        }

        return $redacted;
    }

    /**
     * Pads with spaces after the value, which JSON ignores. A response too short
     * to hold "[redacted]" becomes asterisks.
     */
    private function mask(string $response): string
    {
        $length = strlen($response);
        $masked = '"response_message":"[redacted]"';

        return $length >= strlen($masked)
            ? str_pad($masked, $length)
            : '"response_message":"'.str_repeat('*', $length - strlen('"response_message":""')).'"';
    }
}
