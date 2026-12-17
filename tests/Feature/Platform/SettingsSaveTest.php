<?php

use App\SystemSetting;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;

/** A settings form that passes validation, with $overrides merged over it. */
function platformSettingsForm(array $overrides = []): array
{
    return array_merge([
        'url' => 'https://portal.example.com',
        'locale' => 'en',
        'mail_host' => 'smtp.example.com',
        'mail_port' => '587',
        'mail_username' => 'mailer',
        'mail_password' => 'mail-secret',
        'mail_encryption' => '1',
        'mail_from_address' => 'noreply@example.com',
        'mail_from_name' => 'Example Fiber',
        'isp_name' => 'Example Fiber',
        'decimal_separator' => '.',
        'thousands_separator' => ',',
        'currency_symbol' => '$',
        'country' => 'US',
        'state' => 'WI',
        'login_page_message' => '',
        'data_usage_enabled' => '0',
        'contracts_enabled' => '0',
        'password_strength_required' => '3',
        'show_detailed_transactions' => '0',
        'credit_card_payments_enabled' => '1',
        'bank_payments_enabled' => '0',
        'go_cardless_enabled' => '0',
        'stripe_enabled' => '0',
        'paypal_enabled' => '0',
        'ticketing_enabled' => '0',
    ], $overrides);
}

/**
 * Point base_path() at an empty scratch directory for the rest of the test.
 *
 * Saving the settings writes uploads straight into public/assets of the
 * checkout (the logo and cover are tracked files), so upload tests must not
 * run against the real base path.
 */
function platformScratchBasePath(): string
{
    // Resolved while the real base path is still in place, so translations keep loading.
    app('translator');

    $path = sys_get_temp_dir().'/portal-platform-'.bin2hex(random_bytes(6));
    $files = new Filesystem;
    foreach (array_keys(getAvailableLanguages()) as $language) {
        $files->makeDirectory("$path/lang/$language", 0777, true);
    }
    $files->makeDirectory("$path/public/assets/img", 0777, true);
    $files->makeDirectory("$path/public/assets/fcclabels", 0777, true);

    $realPath = base_path();
    app()->setBasePath($path);

    test()->platformRestoreBasePath = function () use ($files, $path, $realPath) {
        app()->setBasePath($realPath);
        $files->deleteDirectory($path);
    };

    return $path;
}

/**
 * A zip archive to upload as the FCC labels. Call platformScratchBasePath() first.
 *
 * @param  array<string, string>  $entries  name => contents
 */
function platformZip(array $entries): UploadedFile
{
    // Inside the scratch base path, so it is removed with it.
    $file = base_path('labels-upload.zip');
    $zip = new ZipArchive;
    $zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach ($entries as $name => $contents) {
        $zip->addFromString($name, $contents);
    }
    $zip->close();

    return new UploadedFile($file, 'labels.zip', 'application/zip', null, true);
}

afterEach(function () {
    if (isset($this->platformRestoreBasePath)) {
        ($this->platformRestoreBasePath)();
    }
});

describe('access control', function () {
    it('refuses to save before the key was entered', function (array $session) {
        systemSetting(['isp_name' => 'Original ISP']);

        $this->withSession($session)
            ->post('/settings', platformSettingsForm(['isp_name' => 'Attacker ISP']))
            ->assertStatus(401);

        expect(SystemSetting::count())->toBe(1)
            ->and(SystemSetting::first()->isp_name)->toBe('Original ISP');
    })->with([
        'no session' => [[]],
        'a logged in customer' => [fn () => customerSession()],
        'a truthy flag' => [['settings_authenticated' => true]],
        'the flag older versions of the portal set' => [['settings_authenticated' => 1]],
        'the fingerprint of a key that is not the current one' => [['settings_authenticated' => hash('sha256', 'old-key')]],
        'the key itself' => [['settings_authenticated' => 'test-settings-key']],
    ]);

    it('refuses to save from a session that was unlocked before the settings key was replaced', function () {
        systemSetting(['isp_name' => 'Original ISP']);
        $session = settingsSession();

        $this->withSession($session)
            ->post('/settings', platformSettingsForm(['isp_name' => 'Before rotation']))
            ->assertRedirect();
        expect(SystemSetting::sole()->isp_name)->toBe('Before rotation');

        Artisan::call('sonar:settingskey');

        $this->withSession($session)
            ->post('/settings', platformSettingsForm(['isp_name' => 'Attacker ISP']))
            ->assertStatus(401);

        expect(SystemSetting::sole()->isp_name)->toBe('Before rotation');
    });

    it('does not create the settings row for a visitor without the key', function () {
        $this->post('/settings', platformSettingsForm())->assertStatus(401);

        expect(SystemSetting::count())->toBe(0);
    });

    it('does not store an upload from a visitor without the key', function () {
        $path = platformScratchBasePath();

        $this->post('/settings', platformSettingsForm([
            'image' => UploadedFile::fake()->createWithContent('logo.png', 'attacker logo'),
            'cover' => UploadedFile::fake()->createWithContent('cover.png', 'attacker cover'),
        ]))->assertStatus(401);

        expect(glob($path.'/public/assets/img/*'))->toBe([]);
    });

    it('cannot be used to change the settings key', function () {
        systemSetting();

        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm(['settings_key' => 'chosen-by-the-form', 'id' => 2]))
            ->assertRedirect('/settings');

        expect(SystemSetting::count())->toBe(1)
            ->and(SystemSetting::first()->id)->toBe(1)
            ->and(SystemSetting::first()->settings_key)->toBe('test-settings-key');
    });
});

describe('what is stored', function () {
    beforeEach(fn () => systemSetting());

    it('stores every setting of the form and returns to the settings page', function () {
        $form = platformSettingsForm([
            'url' => 'https://my.example-fiber.net',
            'locale' => 'es',
            'mail_host' => 'mail.example-fiber.net',
            'mail_port' => '2525',
            'mail_username' => 'portal',
            'mail_password' => 'p4ss',
            'mail_from_address' => 'portal@example-fiber.net',
            'mail_from_name' => 'Example Fiber Portal',
            'isp_name' => 'Example Fiber Co',
            'decimal_separator' => ',',
            'thousands_separator' => '.',
            'currency_symbol' => '€',
            'country' => 'CA',
            'state' => 'ON',
            'password_strength_required' => '5',
            'return_refund_policy_link' => 'https://example.com/refunds',
            'privacy_policy_link' => 'https://example.com/privacy',
            'customer_service_contact_email' => 'help@example.com',
            'customer_service_contact_phone' => '555-0100',
            'company_address' => '1 Main St, Springfield',
            'transaction_currency' => 'CAD',
            'delivery_policy_link' => 'https://example.com/delivery',
            'consumer_data_privacy_policy_link' => 'https://example.com/data',
            'secure_checkout_policy_link' => 'https://example.com/checkout',
            'terms_and_conditions_link' => 'https://example.com/terms',
        ]);

        $this->withSession(settingsSession())
            ->post('/settings', $form)
            ->assertRedirect('/settings')
            ->assertSessionHasNoErrors();

        $stored = SystemSetting::first();
        foreach ([
            'url', 'locale', 'mail_host', 'mail_username', 'mail_password', 'mail_from_address', 'mail_from_name',
            'isp_name', 'decimal_separator', 'thousands_separator', 'currency_symbol', 'country', 'state',
            'return_refund_policy_link', 'privacy_policy_link', 'customer_service_contact_email',
            'customer_service_contact_phone', 'company_address', 'transaction_currency', 'delivery_policy_link',
            'consumer_data_privacy_policy_link', 'secure_checkout_policy_link', 'terms_and_conditions_link',
        ] as $field) {
            expect($stored->$field)->toBe($form[$field], $field);
        }
        expect((int) $stored->mail_port)->toBe(2525)
            ->and((int) $stored->password_strength_required)->toBe(5)
            ->and((bool) $stored->mail_encryption)->toBeTrue()
            ->and($stored->settings_key)->toBe('test-settings-key');
    });

    it('refuses to create the settings row when there is no settings key to have unlocked it', function () {
        $session = settingsSession();
        SystemSetting::query()->delete();

        // Only sonar:settingskey creates the first row. Without a row there is
        // no key, so no session counts as unlocked and the form creates nothing.
        $this->withSession($session)
            ->post('/settings', platformSettingsForm())
            ->assertStatus(401);

        expect(SystemSetting::count())->toBe(0);
    });

    it('stores each feature switch', function (string $switch) {
        $extra = [
            'go_cardless_enabled' => ['go_cardless_access_token' => 'token', 'go_cardless_currency_code' => 'GBP'],
            'stripe_enabled' => ['stripe_private_api_key' => 'sk_test', 'stripe_public_api_key' => 'pk_test'],
            'paypal_enabled' => ['paypal_api_client' => 'client', 'paypal_api_client_secret' => 'secret', 'paypal_currency_code' => 'EUR'],
            'ticketing_enabled' => ['inbound_email_account_id' => '11', 'ticket_group_id' => '21', 'ticket_priority' => '2'],
        ][$switch] ?? [];

        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm(array_merge($extra, [$switch => '1'])))
            ->assertRedirect('/settings');
        expect((bool) SystemSetting::first()->$switch)->toBeTrue();

        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm(array_merge($extra, [$switch => '0'])))
            ->assertRedirect('/settings');
        expect((bool) SystemSetting::first()->$switch)->toBeFalse();
    })->with([
        'mail_encryption',
        'data_usage_enabled',
        'contracts_enabled',
        'show_detailed_transactions',
        'credit_card_payments_enabled',
        'bank_payments_enabled',
        'go_cardless_enabled',
        'stripe_enabled',
        'paypal_enabled',
        'ticketing_enabled',
    ]);

    it('stores the payment provider credentials', function () {
        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm([
                'go_cardless_enabled' => '1',
                'go_cardless_access_token' => 'gc-token',
                'go_cardless_currency_code' => 'GBP',
                'stripe_enabled' => '1',
                'stripe_private_api_key' => 'sk_test_123',
                'stripe_public_api_key' => 'pk_test_123',
                'paypal_enabled' => '1',
                'paypal_api_client' => 'paypal-client',
                'paypal_api_client_secret' => 'paypal-secret',
                'paypal_currency_code' => 'EUR',
            ]))
            ->assertRedirect('/settings');

        expect(SystemSetting::first())
            ->go_cardless_access_token->toBe('gc-token')
            ->go_cardless_currency_code->toBe('GBP')
            ->stripe_private_api_key->toBe('sk_test_123')
            ->stripe_public_api_key->toBe('pk_test_123')
            ->paypal_api_client->toBe('paypal-client')
            ->paypal_api_client_secret->toBe('paypal-secret')
            ->paypal_currency_code->toBe('EUR');
    });

    it('stores the ticketing settings', function () {
        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm([
                'ticketing_enabled' => '1',
                'inbound_email_account_id' => '11',
                'ticket_group_id' => '21',
                'ticket_priority' => '2',
            ]))
            ->assertRedirect('/settings');

        $stored = SystemSetting::first();
        expect((int) $stored->inbound_email_account_id)->toBe(11)
            ->and((int) $stored->ticket_group_id)->toBe(21)
            ->and((int) $stored->ticket_priority)->toBe(2);
    });

    it('stores the login page message as HTML entities', function () {
        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm(['login_page_message' => '<p>Bob\'s "outage" & more</p>']))
            ->assertRedirect('/settings');

        expect(SystemSetting::first()->login_page_message)
            ->toBe('&lt;p&gt;Bob&#039;s &quot;outage&quot; &amp; more&lt;/p&gt;');
    });

    it('shows the saved login page message as HTML on the login page', function () {
        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm(['login_page_message' => '<p><strong>Planned outage</strong> on Friday</p>']));
        $this->flushSession();

        $this->get('/')->assertOk()->assertSee('<p><strong>Planned outage</strong> on Friday</p>', false);
    });

    it('clears the login page message when it is left empty', function () {
        systemSetting(['login_page_message' => 'Old message']);

        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm(['login_page_message' => '']))
            ->assertRedirect('/settings');

        expect(SystemSetting::first()->login_page_message)->toBe('');
    });

    it('clears an optional link that is left empty', function () {
        systemSetting(['privacy_policy_link' => 'https://example.com/old']);

        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm(['privacy_policy_link' => '']))
            ->assertRedirect('/settings');

        expect(SystemSetting::first()->privacy_policy_link)->toBeNull();
    });

    it('ignores fields that are not settings', function () {
        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm(['created_at' => '2001-01-01 00:00:00', 'no_such_column' => 'x']))
            ->assertRedirect('/settings');

        expect(SystemSetting::first()->created_at->year)->not->toBe(2001);
    });

    it('applies the saved settings to the next request', function () {
        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm(['isp_name' => 'Example Fiber Co', 'currency_symbol' => '£']))
            ->assertRedirect('/settings');

        refreshApplicationConfig();

        expect(config('app.name'))->toBe('Example Fiber Co')
            ->and(config('customer_portal.currency_symbol'))->toBe('£');
    });

    it('ignores a go_cardless_environment field, which the portal has no setting for', function () {
        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm(['go_cardless_environment' => '1', 'isp_name' => 'Example Fiber Co']))
            ->assertRedirect('/settings')
            ->assertSessionHasNoErrors();

        expect(SystemSetting::sole()->isp_name)->toBe('Example Fiber Co')
            ->and(SystemSetting::sole()->getAttributes())->not->toHaveKey('go_cardless_environment');
    });
});

describe('validation', function () {
    beforeEach(fn () => systemSetting(['isp_name' => 'Original ISP']));

    it('rejects an invalid value', function (string $field, mixed $value, array $with = []) {
        $this->withSession(settingsSession())
            ->from('/settings')
            ->post('/settings', platformSettingsForm(array_merge($with, [$field => $value])))
            ->assertRedirect('/settings')
            ->assertSessionHasErrors($field);

        expect(SystemSetting::first()->isp_name)->toBe('Original ISP');
    })->with([
        'url missing' => ['url', ''],
        'url not a URL' => ['url', 'portal.example.com'],
        'locale missing' => ['locale', ''],
        'locale without a translation' => ['locale', 'de'],
        'locale path traversal' => ['locale', '../en'],
        'mail_host missing' => ['mail_host', ''],
        'mail_username missing' => ['mail_username', ''],
        'mail_password missing' => ['mail_password', ''],
        'mail_port missing' => ['mail_port', ''],
        'mail_port not a number' => ['mail_port', 'smtp'],
        'mail_port negative' => ['mail_port', '-1'],
        'mail_port too high' => ['mail_port', '65536'],
        'mail_encryption not a boolean' => ['mail_encryption', 'tls'],
        'mail_from_address missing' => ['mail_from_address', ''],
        'mail_from_name missing' => ['mail_from_name', ''],
        'isp_name missing' => ['isp_name', ''],
        'decimal_separator missing' => ['decimal_separator', ''],
        'thousands_separator missing' => ['thousands_separator', ''],
        'currency_symbol missing' => ['currency_symbol', ''],
        'country missing' => ['country', ''],
        'country unknown' => ['country', 'XX'],
        'country by name' => ['country', 'United States'],
        'state missing' => ['state', ''],
        'data_usage_enabled not a boolean' => ['data_usage_enabled', 'yes'],
        'contracts_enabled not a boolean' => ['contracts_enabled', 'yes'],
        'password strength below 1' => ['password_strength_required', '0'],
        'password strength above 5' => ['password_strength_required', '6'],
        'password strength not a number' => ['password_strength_required', 'strong'],
        'show_detailed_transactions not a boolean' => ['show_detailed_transactions', 'yes'],
        'credit_card_payments_enabled not a boolean' => ['credit_card_payments_enabled', 'yes'],
        'bank_payments_enabled not a boolean' => ['bank_payments_enabled', 'yes'],
        'go_cardless_enabled not a boolean' => ['go_cardless_enabled', 'yes'],
        'GoCardless on without a token' => ['go_cardless_access_token', '', ['go_cardless_enabled' => '1', 'go_cardless_currency_code' => 'EUR']],
        'GoCardless on without a currency' => ['go_cardless_currency_code', '', ['go_cardless_enabled' => '1', 'go_cardless_access_token' => 't']],
        'stripe_enabled not a boolean' => ['stripe_enabled', 'yes'],
        'Stripe on without a private key' => ['stripe_private_api_key', '', ['stripe_enabled' => '1', 'stripe_public_api_key' => 'pk']],
        'Stripe on without a public key' => ['stripe_public_api_key', '', ['stripe_enabled' => '1', 'stripe_private_api_key' => 'sk']],
        'paypal_enabled not a boolean' => ['paypal_enabled', 'yes'],
        'PayPal on without a client' => ['paypal_api_client', '', ['paypal_enabled' => '1', 'paypal_api_client_secret' => 's', 'paypal_currency_code' => 'USD']],
        'PayPal on without a secret' => ['paypal_api_client_secret', '', ['paypal_enabled' => '1', 'paypal_api_client' => 'c', 'paypal_currency_code' => 'USD']],
        'PayPal on without a currency' => ['paypal_currency_code', '', ['paypal_enabled' => '1', 'paypal_api_client' => 'c', 'paypal_api_client_secret' => 's']],
        'ticketing_enabled not a boolean' => ['ticketing_enabled', 'yes'],
        'ticketing on without an inbound account' => ['inbound_email_account_id', '', ['ticketing_enabled' => '1', 'ticket_group_id' => '1', 'ticket_priority' => '1']],
        'inbound account not a positive id' => ['inbound_email_account_id', '0'],
        'ticketing on without a group' => ['ticket_group_id', '', ['ticketing_enabled' => '1', 'inbound_email_account_id' => '1', 'ticket_priority' => '1']],
        'ticket group not a positive id' => ['ticket_group_id', '0'],
        'ticketing on without a priority' => ['ticket_priority', '', ['ticketing_enabled' => '1', 'inbound_email_account_id' => '1', 'ticket_group_id' => '1']],
        'ticket priority below 1' => ['ticket_priority', '0'],
        'ticket priority above 4' => ['ticket_priority', '5'],
        'refund link not a URL' => ['return_refund_policy_link', 'refunds'],
        'privacy link not a URL' => ['privacy_policy_link', 'privacy'],
        'contact email not an email' => ['customer_service_contact_email', 'help'],
        'delivery link not a URL' => ['delivery_policy_link', 'delivery'],
        'data privacy link not a URL' => ['consumer_data_privacy_policy_link', 'data'],
        'checkout link not a URL' => ['secure_checkout_policy_link', 'checkout'],
        'terms link not a URL' => ['terms_and_conditions_link', 'terms'],
    ]);

    it('does not require provider credentials while the provider is off', function () {
        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm([
                'go_cardless_access_token' => '',
                'stripe_private_api_key' => '',
                'stripe_public_api_key' => '',
                'paypal_api_client' => '',
                'paypal_api_client_secret' => '',
            ]))
            ->assertRedirect('/settings')
            ->assertSessionHasNoErrors();
    });

    it('accepts the lowest and highest allowed numbers', function (string $field, string $value) {
        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm([$field => $value]))
            ->assertRedirect('/settings')
            ->assertSessionHasNoErrors();

        expect((int) SystemSetting::first()->$field)->toBe((int) $value);
    })->with([
        ['mail_port', '0'],
        ['mail_port', '65535'],
        ['password_strength_required', '1'],
        ['password_strength_required', '5'],
        ['ticket_priority', '1'],
        ['ticket_priority', '4'],
    ]);

    it('validates before it checks the key, without revealing or changing anything', function () {
        $this->from('/settings')
            ->post('/settings', ['isp_name' => 'Attacker ISP'])
            ->assertRedirect('/settings')
            ->assertSessionHasErrors('url');

        expect(SystemSetting::first()->isp_name)->toBe('Original ISP');
    });
});

describe('uploads', function () {
    beforeEach(fn () => systemSetting());

    it('replaces the logo and the cover image', function () {
        $path = platformScratchBasePath();

        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm([
                'image' => UploadedFile::fake()->createWithContent('my company logo.jpg', 'new logo'),
                'cover' => UploadedFile::fake()->createWithContent('cover-photo.jpeg', 'new cover'),
            ]))
            ->assertRedirect('/settings');

        expect(file_get_contents($path.'/public/assets/img/logo.png'))->toBe('new logo')
            ->and(file_get_contents($path.'/public/assets/img/cover.png'))->toBe('new cover')
            ->and(array_map('basename', glob($path.'/public/assets/img/*')))->toBe(['cover.png', 'logo.png']);
    });

    it('always stores an upload under the fixed image name, never the uploaded one', function () {
        $path = platformScratchBasePath();

        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm([
                'image' => UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;'),
            ]))
            ->assertRedirect('/settings');

        expect(array_map('basename', glob($path.'/public/assets/img/*')))->toBe(['logo.png']);
    });

    it('leaves the images alone when none is uploaded', function () {
        $path = platformScratchBasePath();
        file_put_contents($path.'/public/assets/img/logo.png', 'current logo');

        $this->withSession(settingsSession())
            ->post('/settings', platformSettingsForm())
            ->assertRedirect('/settings');

        expect(file_get_contents($path.'/public/assets/img/logo.png'))->toBe('current logo');
    });

    it('does not store an upload when the form fails validation', function () {
        $path = platformScratchBasePath();

        $this->withSession(settingsSession())
            ->from('/settings')
            ->post('/settings', platformSettingsForm([
                'url' => 'not a url',
                'image' => UploadedFile::fake()->createWithContent('logo.png', 'new logo'),
            ]))
            ->assertSessionHasErrors('url');

        expect(glob($path.'/public/assets/img/*'))->toBe([]);
    });

    describe('FCC label archive', function () {
        // A beforeEach of the enclosing describe does not run for a nested one.
        beforeEach(fn () => systemSetting());

        it('extracts only the label files and nothing else from the archive', function () {
            $path = platformScratchBasePath();

            $this->withSession(settingsSession())
                ->post('/settings', platformSettingsForm([
                    'fcclabels' => platformZip([
                        'label_12_34.svg' => '<svg>12-34</svg>',
                        'label_5_6.svg' => '<svg>5-6</svg>',
                        'shell.php' => '<?php echo 1;',
                        'label_1_2.svg.php' => '<?php echo 1;',
                        'label_1_2.php' => '<?php echo 1;',
                        'LABEL_1_2.svg' => 'wrong case',
                        'label_a_b.svg' => 'not numeric',
                        'label_1.svg' => 'one number',
                        'nested/label_7_8.svg' => 'in a directory',
                        '../label_9_9.svg' => 'outside the directory',
                        '.htaccess' => 'AddType application/x-httpd-php .svg',
                    ]),
                ]))
                ->assertRedirect('/settings');

            expect(array_map('basename', glob($path.'/public/assets/fcclabels/{,.}[!.]*', GLOB_BRACE)))
                ->toBe(['label_12_34.svg', 'label_5_6.svg'])
                ->and(file_get_contents($path.'/public/assets/fcclabels/label_12_34.svg'))->toBe('<svg>12-34</svg>')
                ->and(glob($path.'/public/assets/*.svg'))->toBe([]);
        });

        it('replaces a label that already exists', function () {
            $path = platformScratchBasePath();
            file_put_contents($path.'/public/assets/fcclabels/label_1_2.svg', 'old');

            $this->withSession(settingsSession())
                ->post('/settings', platformSettingsForm(['fcclabels' => platformZip(['label_1_2.svg' => 'new'])]))
                ->assertRedirect('/settings');

            expect(file_get_contents($path.'/public/assets/fcclabels/label_1_2.svg'))->toBe('new');
        });

        it('still saves the settings when the upload is not an archive', function () {
            $path = platformScratchBasePath();

            ob_start();
            try {
                $response = $this->withSession(settingsSession())
                    ->post('/settings', platformSettingsForm([
                        'isp_name' => 'Saved Anyway',
                        'fcclabels' => UploadedFile::fake()->createWithContent('labels.zip', 'this is not a zip file'),
                    ]));
            } finally {
                ob_end_clean();
            }

            $response->assertRedirect('/settings');
            expect(SystemSetting::first()->isp_name)->toBe('Saved Anyway')
                ->and(glob($path.'/public/assets/fcclabels/*'))->toBe([]);
        });
    })->skip(! class_exists(ZipArchive::class), 'The zip extension is not installed.');
});
