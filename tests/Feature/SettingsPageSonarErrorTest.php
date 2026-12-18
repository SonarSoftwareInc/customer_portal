<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SettingsPageSonarErrorTest extends TestCase
{
    private ?Process $sonar = null;

    private ?string $sonarScript = null;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.connections.sqlite.database' => ':memory:']);
        $this->artisan('migrate');
    }

    protected function tearDown(): void
    {
        $this->sonar?->stop();
        File::delete(array_filter([$this->sonarScript]));
        putenv('SONAR_URL');

        parent::tearDown();
    }

    public function testTheSettingsAreShownWhenSonarResponds(): void
    {
        // Ticket groups are read page by page until one comes back empty.
        $this->startSonar(<<<'PHP'
            <?php
            $lastPage = str_contains($_SERVER['REQUEST_URI'], 'page=2');
            echo json_encode(['data' => $lastPage ? [] : [['id' => 11, 'name' => 'Support inbox']]]);
            PHP);

        $response = $this->openSettings();

        $response->assertOk();
        $response->assertSee('App Configuration');
        $response->assertSee('Support inbox');
        $response->assertDontSee('could not load data from Sonar');
    }

    public function testAnUnreachableSonarShowsWhatToCheck(): void
    {
        putenv('SONAR_URL=http://'.$this->unusedAddress());

        $response = $this->openSettings();

        $this->assertShowsWhatToCheck($response);
        $response->assertDontSee('getResponse');
    }

    #[DataProvider('responsesThatAreNotFromSonar')]
    public function testAUrlThatIsNotSonarShowsWhatToCheck(int $status): void
    {
        $this->startSonar("<?php http_response_code($status); echo '<html>Some other site</html>';");

        $response = $this->openSettings();

        $this->assertShowsWhatToCheck($response);
        $response->assertDontSee('property');
    }

    public static function responsesThatAreNotFromSonar(): array
    {
        return [
            'not found' => [404],
            'an ordinary web page' => [200],
        ];
    }

    public function testAnErrorFromSonarIsShownWithWhatToCheck(): void
    {
        $this->startSonar(<<<'PHP'
            <?php
            http_response_code(401);
            echo '{"error":{"message":"Bad credentials","status_code":401}}';
            PHP);

        $response = $this->openSettings();

        $this->assertShowsWhatToCheck($response);
        $response->assertSee('Bad credentials');
    }

    private function openSettings()
    {
        return $this->withSession(['settings_authenticated' => 1])->get('/settings');
    }

    private function assertShowsWhatToCheck($response): void
    {
        $response->assertOk();
        $response->assertSee('could not load data from Sonar');
        $response->assertSee('SONAR_URL');
        $response->assertSee('id="authForm"', false);
    }

    /**
     * Answer the portal's API requests with a script. The framework creates its own HTTP client, so there is nothing
     * to fake inside the application.
     */
    private function startSonar(string $script): void
    {
        $this->sonarScript = sys_get_temp_dir().'/sonar-stub-'.bin2hex(random_bytes(8)).'.php';
        File::put($this->sonarScript, $script);

        $address = $this->unusedAddress();
        $this->sonar = new Process([PHP_BINARY, '-S', $address, $this->sonarScript]);
        $this->sonar->start();
        $this->sonar->waitUntil(fn (string $type, string $output) => str_contains($output, 'started'));

        putenv('SONAR_URL=http://'.$address);
    }

    private function unusedAddress(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        return $address;
    }
}
