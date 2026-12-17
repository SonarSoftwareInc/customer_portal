<?php

/*
 * The state/province lists the address forms load when the country changes
 * (SubdivisionController), for customers and for the settings page.
 */

describe('for a logged in customer', function () {
    it('returns the subdivisions of a country keyed by code', function () {
        $this->withSession(customerSession())
            ->getJson('/portal/billing/subdivisions/US')
            ->assertOk()
            ->assertJsonPath('subdivisions.WI', 'Wisconsin')
            ->assertJsonMissingPath('subdivisions.ON');
    });

    it('returns the subdivisions of Canada', function () {
        $this->withSession(customerSession())
            ->getJson('/portal/billing/subdivisions/CA')
            ->assertOk()
            ->assertJsonPath('subdivisions.ON', 'Ontario');
    });

    it('keys the subdivisions of other countries by name', function () {
        $this->withSession(customerSession())
            ->getJson('/portal/billing/subdivisions/AU')
            ->assertOk()
            ->assertJsonPath('subdivisions.Queensland', 'Queensland')
            ->assertJsonMissingPath('subdivisions.QLD');
    });

    it('rejects an unknown country', function () {
        $this->withSession(customerSession())
            ->getJson('/portal/billing/subdivisions/XX')
            ->assertStatus(422)
            ->assertExactJson(['error' => 'XX is not a valid country code.']);
    });

    it('does not answer a guest', function () {
        $this->get('/portal/billing/subdivisions/US')->assertRedirect('/');
    });
});

describe('for the settings page', function () {
    it('returns the subdivisions once the settings key has been entered', function () {
        $this->withSession(['settings_authenticated' => 1])
            ->getJson('/settings/subdivisions/US')
            ->assertOk()
            ->assertJsonPath('subdivisions.WI', 'Wisconsin');
    });

    it('rejects an unknown country', function () {
        $this->withSession(['settings_authenticated' => 1])
            ->getJson('/settings/subdivisions/XX')
            ->assertStatus(422)
            ->assertExactJson(['error' => 'XX is not a valid country code.']);
    });

    it('refuses when the settings key has not been entered', function (array $session) {
        $this->withSession($session)
            ->getJson('/settings/subdivisions/US')
            ->assertStatus(422)
            ->assertExactJson(['error' => 'Invalid settings key.']);
    })->with([
        'guest' => [[]],
        'logged in customer' => [fn () => customerSession()],
    ]);
});
