<?php

use Tests\Support\SonarApi;

/*
 * Agreements (contracts): the list, and downloading a signed one.
 */

const ACCOUNT_CONTRACTS_PATH = '/accounts/'.SonarApi::ACCOUNT_ID.'/contracts';

/** A contract as Sonar returns it; unsigned unless given an acceptance_datetime. */
function accountContract(array $overrides = []): array
{
    return array_merge([
        'id' => 8001,
        'contract_name' => 'Fibre service agreement',
        'contact_id' => SonarApi::CONTACT_ID,
        'term_in_months' => 12,
        'acceptance_datetime' => null,
        'expiration_date' => null,
        'signer_name' => null,
        'signer_ip' => null,
        'unique_link_key' => 'k3y-8001',
    ], $overrides);
}

beforeEach(function () {
    systemSetting(['contracts_enabled' => true]);
    refreshApplicationConfig();

    sonar()->respondWith('GET', ACCOUNT_CONTRACTS_PATH, [
        accountContract(),
        accountContract([
            'id' => 8002,
            'contract_name' => 'Equipment lease',
            'acceptance_datetime' => '2029-06-01 12:00:00',
            'signer_name' => 'Ada Example',
            'signer_ip' => '203.0.113.7',
            'unique_link_key' => 'k3y-8002',
        ]),
    ]);
});

describe('the agreement list', function () {
    it('lists the agreements of the logged in account with their status', function () {
        $this->withSession(customerSession())
            ->get('/portal/agreements')
            ->assertOk()
            ->assertSeeInOrder(['Fibre service agreement', 'Pending Signature', 'Equipment lease', 'Signed']);

        $requests = sonar()->requestsTo('GET', ACCOUNT_CONTRACTS_PATH);

        expect($requests)->toHaveCount(1)
            ->and($requests[0]['query'])->toBe(['page' => '1']);
    });

    it('sends the customer to Sonar to sign a pending agreement', function () {
        $signingLink = 'href="'.getenv('SONAR_URL').'/contract_signing/k3y-8001"';

        $this->withSession(customerSession())
            ->get('/portal/agreements')
            ->assertOk()
            ->assertSee($signingLink, false)
            ->assertDontSee('/portal/agreements/8001');
    });

    it('offers a signed agreement as a download and no longer for signing', function () {
        $this->withSession(customerSession())
            ->get('/portal/agreements')
            ->assertOk()
            ->assertSee('href="http://localhost/portal/agreements/8002"', false)
            ->assertDontSee('/contract_signing/k3y-8002');
    });

    it('says so when there are no agreements', function () {
        sonar()->respondWith('GET', ACCOUNT_CONTRACTS_PATH, []);

        $this->withSession(customerSession())
            ->get('/portal/agreements')
            ->assertOk()
            ->assertSee('There are currently no agreements available.');
    });

    it('escapes HTML in an agreement name', function () {
        sonar()->respondWith('GET', ACCOUNT_CONTRACTS_PATH, [
            accountContract(['contract_name' => '<script>alert("contract")</script>']),
        ]);

        $this->withSession(customerSession())
            ->get('/portal/agreements')
            ->assertOk()
            ->assertDontSee('<script>alert("contract")</script>', false);
    });

    it('asks Sonar every time, because an agreement can be signed outside the portal', function () {
        $this->withSession(customerSession())->get('/portal/agreements')->assertSee('Pending Signature');

        sonar()->respondWith('GET', ACCOUNT_CONTRACTS_PATH, [
            accountContract(['acceptance_datetime' => '2030-01-01 09:00:00']),
        ]);

        $this->withSession(customerSession())
            ->get('/portal/agreements')
            ->assertOk()
            ->assertDontSee('Pending Signature')
            ->assertSee('href="http://localhost/portal/agreements/8001"', false);
    });
});

describe('downloading a signed agreement', function () {
    it('serves the PDF Sonar holds as a download', function () {
        $pdf = "%PDF-1.4\n% a made up contract \x00\xff\n%%EOF";
        sonar()->respondWith('GET', ACCOUNT_CONTRACTS_PATH.'/8002/base64', ['base64' => base64_encode($pdf)]);

        $response = $this->withSession(customerSession())
            ->get('/portal/agreements/8002')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename=contract.pdf');

        expect($response->getContent())->toBe($pdf);
    });

    it('only asks Sonar for the PDF of an agreement on the logged in account', function () {
        // Contract 8500 belongs to account 1002, so it is not in this customer's list.
        sonar()->respondWith('GET', '/accounts/1002/contracts/8500/base64', ['base64' => base64_encode('%PDF secret')]);

        $response = $this->withSession(customerSession())->get('/portal/agreements/8500');

        $response->assertNotFound();
        expect($response->getContent())->not->toContain('%PDF secret')
            ->and(array_column(sonar()->requestsBeyondContact(), 'path'))->toBe([ACCOUNT_CONTRACTS_PATH]);
    });

    it('answers "not found" for an agreement that cannot be downloaded', function (string $id) {
        sonar()->failWith('GET', ACCOUNT_CONTRACTS_PATH.'/8500/base64', 404, 'Contract not found.');

        $this->withSession(customerSession())
            ->get('/portal/agreements/'.$id)
            ->assertNotFound();
    })->with([
        'one that is not on this account' => ['8500'],
        'an id that is not a number' => ['abc'],
    ]);

    it('answers "not found" when Sonar does not return the PDF of an agreement on the account', function () {
        sonar()->failWith('GET', ACCOUNT_CONTRACTS_PATH.'/8002/base64', 404, 'Contract not found.');

        $this->withSession(customerSession())
            ->get('/portal/agreements/8002')
            ->assertNotFound();
    });
});

describe('when agreements are switched off', function () {
    beforeEach(function () {
        systemSetting(['contracts_enabled' => false]);
        refreshApplicationConfig();
    });

    it('turns the customer back with an explanation and asks Sonar nothing', function (string $uri) {
        $this->withSession(customerSession())
            ->from('/portal/billing')
            ->get($uri)
            ->assertRedirect('/portal/billing');

        expect(session('errors')->all())->toBe(['That section is disabled.'])
            ->and(sonar()->requestsBeyondContact())->toBeEmpty();
    })->with([
        'the list' => ['/portal/agreements'],
        'a download' => ['/portal/agreements/8002'],
    ]);

    it('leaves agreements out of the navigation', function () {
        $this->withSession(customerSession())
            ->get('/portal/profile')
            ->assertOk()
            ->assertDontSee('/portal/agreements');
    });
});

it('links to agreements in the navigation when they are on', function () {
    $this->withSession(customerSession())
        ->get('/portal/profile')
        ->assertOk()
        ->assertSee('href="http://localhost/portal/agreements"', false);
});

it('keeps guests away from agreements', function (string $uri) {
    $this->get($uri)->assertRedirect('/');

    expect(sonar()->requests())->toBeEmpty();
})->with([
    '/portal/agreements',
    '/portal/agreements/8002',
]);
