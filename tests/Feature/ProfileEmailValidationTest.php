<?php

namespace Tests\Feature;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use SonarSoftware\CustomerPortalFramework\Models\Contact;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ProfileEmailValidationTest extends TestCase
{
    private const CONTACT_ID = 7;

    private ?Process $sonar = null;

    private ?string $sonarDirectory = null;

    private string $previousSonarUrl = '';

    protected function setUp(): void
    {
        parent::setUp();

        // The portal reads the customer's saved language from the database on every request.
        config(['database.connections.sqlite.database' => ':memory:']);
        $this->artisan('migrate');

        $this->startSonar();

        // A cached contact is used as is, so the profile is not fetched from Sonar.
        Cache::tags('profile.details')->put(self::CONTACT_ID, new Contact([
            'contact_id' => self::CONTACT_ID,
            'account_id' => 3,
            'name' => 'Jane Doe',
            'role' => 'Owner',
            'email_address' => 'old@example.com',
            'phone_numbers' => [],
        ]));
    }

    protected function tearDown(): void
    {
        if ($this->sonar !== null) {
            $this->sonar->stop();
            File::deleteDirectory($this->sonarDirectory);
            // Put back the address of the suite's fake Sonar API for the tests that follow.
            putenv('SONAR_URL='.$this->previousSonarUrl);
        }

        parent::tearDown();
    }

    #[DataProvider('emailsSonarRejects')]
    public function testAnEmailSonarWouldRejectShowsAnErrorOnTheEmailField(string $email): void
    {
        $response = $this->submitProfile($email);

        $response->assertRedirect('/portal/profile');
        $response->assertSessionHasErrors('email_address');
        $response->assertSessionHasInput('email_address', $email);
    }

    public static function emailsSonarRejects(): array
    {
        return [
            'no top-level domain' => ['user@example'],
            'numeric top-level domain' => ['user@example.123'],
        ];
    }

    #[DataProvider('emailsSonarAccepts')]
    public function testAnEmailSonarAcceptsIsSaved(string $email): void
    {
        $response = $this->submitProfile($email);

        $response->assertRedirect('/portal/profile');
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');

        $request = json_decode(file_get_contents($this->sonarDirectory.'/request.json'), true);
        $this->assertSame('PATCH /api/v1/accounts/3/contacts/7', $request['target']);
        $this->assertSame($email, $request['body']['email_address']);
    }

    public static function emailsSonarAccepts(): array
    {
        return [
            'ordinary address' => ['new@example.com'],
            'digit in the top-level domain' => ['new@example.xyz2'],
        ];
    }

    public function testAnEmailTheFrameworkRejectsReturnsToTheForm(): void
    {
        // Stands in for the form rule and the framework's own check disagreeing about an address.
        $this->app->bind(ProfileUpdateRequest::class, fn () => new class extends ProfileUpdateRequest {
            public function rules(): array
            {
                return [];
            }
        });

        $response = $this->submitProfile('user@example');

        $response->assertRedirect('/portal/profile');
        $response->assertSessionHasErrors();
        $response->assertSessionDoesntHaveErrors('current_password');
        $response->assertSessionHasInput('email_address', 'user@example');
    }

    private function submitProfile(string $email)
    {
        return $this
            ->withSession([
                'authenticated' => true,
                'user' => (object) [
                    'username' => 'jane',
                    'contact_id' => self::CONTACT_ID,
                    'account_id' => 3,
                    'email_address' => 'old@example.com',
                ],
                'credential_change_id' => 0,
            ])
            ->from('/portal/profile')
            ->patch('/portal/profile', [
                'name' => 'Jane Doe',
                'email_address' => $email,
                'work_phone' => '5555550100',
                'mobile_phone' => '5555550100',
                'home_phone' => '5555550100',
                'fax' => '5555550100',
                'current_password' => 'jane-password',
            ]);
    }

    /**
     * Run a local stand-in for the Sonar API that records the last request it receives and knows the contact. The framework creates its own
     * HTTP client, so there is nothing to fake inside the application.
     */
    private function startSonar(): void
    {
        $this->sonarDirectory = sys_get_temp_dir().'/sonar-stub-'.bin2hex(random_bytes(8));
        File::makeDirectory($this->sonarDirectory);
        File::put($this->sonarDirectory.'/index.php', <<<'PHP'
            <?php
            file_put_contents(__DIR__.'/request.json', json_encode([
                'target' => $_SERVER['REQUEST_METHOD'].' '.$_SERVER['REQUEST_URI'],
                'body' => json_decode(file_get_contents('php://input'), true),
            ]));
            header('Content-Type: application/json');
            echo '{"data":{"username":"jane","email_address":"old@example.com"}}';
            PHP);

        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $this->sonar = new Process([PHP_BINARY, '-S', $address, $this->sonarDirectory.'/index.php']);
        $this->sonar->start();
        $this->sonar->waitUntil(fn (string $type, string $output) => str_contains($output, 'started'));

        $this->previousSonarUrl = (string) getenv('SONAR_URL');
        putenv('SONAR_URL=http://'.$address);
    }
}
