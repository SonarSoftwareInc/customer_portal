<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

function loggedPaymentResult(array $overrides = []): array
{
    return array_merge([
        'id' => 42,
        'amount' => '10.00',
        'payment_method_id' => 3,
        'type' => 'credit card',
        'response_message' => json_encode([
            'id' => 't1_txn_0001',
            'first' => 'Renée',
            'last' => "O'Brien",
            'email' => 'renee@example.com',
            'address1' => '2 "Quoted" Ave',
            'token' => 'f00dfeedf00dfeed',
            'origin' => 'https://processor.example/txn',
        ]),
        'transaction_id' => 't1_txn_0001',
        'success' => true,
        'reversed' => false,
        'reversed_at' => null,
        'date' => '2026-12-11 10:00:00',
    ], $overrides);
}

function writePaymentLog(string $level, string $message, array $context = [], string $file = 'laravel.log'): void
{
    Log::build(['driver' => 'single', 'path' => storage_path('logs/'.$file)])->log($level, $message, $context);
}

function loggedPaymentResults(string $file = 'laravel.log'): array
{
    preg_match_all('/^\[[^\]]*\] \S+\.(?:INFO|ERROR): (\{.*\})\s*$/m', File::get(storage_path('logs/'.$file)), $matches);

    return array_map(fn (string $json) => json_decode($json, true), $matches[1]);
}

beforeEach(function () {
    $this->storagePath = sys_get_temp_dir().'/portal-storage-'.Str::random(8);
    File::ensureDirectoryExists($this->storagePath.'/logs');
    $this->app->useStoragePath($this->storagePath);
});

afterEach(function () {
    File::deleteDirectory($this->storagePath);
});

it('redacts the processor response in logged payment results and keeps the rest of each entry', function () {
    $paid = loggedPaymentResult();
    $declined = loggedPaymentResult(['id' => 43, 'success' => false, 'transaction_id' => null]);
    writePaymentLog('info', json_encode((object) $paid));
    writePaymentLog('error', json_encode((object) $declined));
    chmod(storage_path('logs/laravel.log'), 0640);

    $this->artisan('sonar:redactpaymentlogs')
        ->expectsOutput('Redacted 2 logged payment responses.')
        ->assertSuccessful();

    expect(loggedPaymentResults())->toBe([
        array_merge($paid, ['response_message' => '[redacted]']),
        array_merge($declined, ['response_message' => '[redacted]']),
    ])
        ->and(fileperms(storage_path('logs/laravel.log')) & 0777)->toBe(0640)
        ->and(File::get(storage_path('logs/laravel.log')))
        ->not->toContain('renee@example.com')
        ->not->toContain('f00dfeedf00dfeed')
        ->not->toContain('Quoted');
});

it('redacts the short result older portals logged for a failed payment', function () {
    writePaymentLog('error', json_encode((object) ['id' => 7, 'success' => false, 'response_message' => 'Card holder: Renée O\'Brien']));

    $this->artisan('sonar:redactpaymentlogs')->assertSuccessful();

    expect(loggedPaymentResults())->toBe([['id' => 7, 'success' => false, 'response_message' => '[redacted]']]);
});

it('leaves a payment result without a processor response as it is', function () {
    writePaymentLog('info', json_encode((object) loggedPaymentResult(['response_message' => null])));
    $before = File::get(storage_path('logs/laravel.log'));

    $this->artisan('sonar:redactpaymentlogs')
        ->expectsOutput('Redacted 0 logged payment responses.')
        ->assertSuccessful();

    expect(File::get(storage_path('logs/laravel.log')))->toBe($before);
});

it('leaves every other log entry exactly as it is', function () {
    writePaymentLog('error', 'Payment failed, please try another payment method.', ['exception' => new RuntimeException('Card declined')]);
    writePaymentLog('info', json_encode((object) loggedPaymentResult()));
    writePaymentLog('warning', json_encode(['success' => true, 'response_message' => 'not a payment result']));
    writePaymentLog('info', 'A message that mentions "success":true and "response_message":"text"');
    writePaymentLog('info', json_encode(['status' => 'ok']));
    $before = explode("\n", File::get(storage_path('logs/laravel.log')));

    $this->artisan('sonar:redactpaymentlogs')
        ->expectsOutput('Redacted 1 logged payment responses.')
        ->assertSuccessful();

    $after = explode("\n", File::get(storage_path('logs/laravel.log')));
    $changed = array_keys(array_diff_assoc($before, $after));
    expect($after)->toHaveCount(count($before))
        ->and($changed)->toHaveCount(1)
        ->and($after[$changed[0]])->toContain('"response_message":"[redacted]"');
});

it('changes nothing when it runs again', function () {
    writePaymentLog('info', json_encode((object) loggedPaymentResult()));
    $this->artisan('sonar:redactpaymentlogs')->assertSuccessful();
    $redacted = File::get(storage_path('logs/laravel.log'));

    $this->artisan('sonar:redactpaymentlogs')
        ->expectsOutput('Redacted 0 logged payment responses.')
        ->assertSuccessful();

    expect(File::get(storage_path('logs/laravel.log')))->toBe($redacted)
        ->and(File::files(storage_path('logs')))->toHaveCount(1);
});

it('also redacts daily log files', function () {
    writePaymentLog('info', json_encode((object) loggedPaymentResult()), file: 'laravel-2026-12-11.log');
    writePaymentLog('info', json_encode((object) loggedPaymentResult(['id' => 44])), file: 'laravel-2026-12-12.log');

    $this->artisan('sonar:redactpaymentlogs')
        ->expectsOutput('Redacted 2 logged payment responses.')
        ->assertSuccessful();

    expect(loggedPaymentResults('laravel-2026-12-11.log')[0]['response_message'])->toBe('[redacted]')
        ->and(loggedPaymentResults('laravel-2026-12-12.log')[0]['response_message'])->toBe('[redacted]');
});

it('redacts the other logs and fails when one cannot be redacted', function () {
    File::ensureDirectoryExists(storage_path('logs/laravel-2026-12-11.log'));
    writePaymentLog('info', json_encode((object) loggedPaymentResult()));

    $this->artisan('sonar:redactpaymentlogs')
        ->expectsOutputToContain('Could not redact the payment responses in laravel-2026-12-11.log')
        ->assertFailed();

    expect(loggedPaymentResults()[0]['response_message'])->toBe('[redacted]');
});

it('keeps the same file, so entries logged while it runs are not lost', function () {
    writePaymentLog('info', json_encode((object) loggedPaymentResult()));
    $path = storage_path('logs/laravel.log');
    $portal = fopen($path, 'a');
    $inode = fileinode($path);
    $size = filesize($path);

    $this->artisan('sonar:redactpaymentlogs')->assertSuccessful();
    fwrite($portal, "logged by a request that was already running\n");
    fclose($portal);
    clearstatcache();

    expect(fileinode($path))->toBe($inode)
        ->and(filesize($path))->toBe($size + strlen("logged by a request that was already running\n"))
        ->and(loggedPaymentResults()[0]['response_message'])->toBe('[redacted]')
        ->and(File::get($path))->toEndWith("logged by a request that was already running\n");
});

it('redacts a response shorter than the redaction text', function () {
    writePaymentLog('info', json_encode((object) loggedPaymentResult(['response_message' => 'Jo Li'])));
    writePaymentLog('info', json_encode((object) loggedPaymentResult(['id' => 43])));

    $this->artisan('sonar:redactpaymentlogs')
        ->expectsOutput('Redacted 2 logged payment responses.')
        ->assertSuccessful();

    expect(array_column(loggedPaymentResults(), 'response_message'))->toBe(['*****', '[redacted]']);
    $this->artisan('sonar:redactpaymentlogs')->expectsOutput('Redacted 0 logged payment responses.');
});

it('succeeds when there are no logs', function () {
    $this->artisan('sonar:redactpaymentlogs')
        ->expectsOutput('Redacted 0 logged payment responses.')
        ->assertSuccessful();
});
