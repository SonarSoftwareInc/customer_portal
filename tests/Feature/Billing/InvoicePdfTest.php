<?php

require_once __DIR__.'/helpers.php';

/*
 * Downloading an invoice as a PDF (BillingController::getInvoicePdf).
 */

it('downloads the invoice Sonar returns as a PDF attachment', function () {
    $pdf = "%PDF-1.4\nnot really a pdf\n%%EOF";
    sonar()->respondWith('GET', billingAccountPath('/invoices'), [billingInvoicePayload(['id' => 3001])]);
    sonar()->respondWith('GET', billingAccountPath('/invoices/3001/pdf'), ['base64' => base64_encode($pdf)]);

    $response = $this->withSession(customerSession())->get('/portal/billing/invoices/3001');

    $response
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename=Invoice 3001.pdf');
    expect($response->getContent())->toBe($pdf);
});

it('downloads an outstanding invoice the make payment page links to', function () {
    sonar()->respondWith('GET', billingAccountPath('/invoices'), [billingInvoicePayload(['id' => 3001])]);
    sonar()->respondWith('GET', billingAccountPath('/invoices/outstanding'), [billingInvoicePayload(['id' => 2950])]);
    sonar()->respondWith('GET', billingAccountPath('/invoices/2950/pdf'), ['base64' => base64_encode('%PDF older')]);

    $response = $this->withSession(customerSession())->get('/portal/billing/invoices/2950');

    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->getContent())->toBe('%PDF older');
});

it('downloads an invoice issued after the invoice list was cached', function () {
    sonar()->respondWith('GET', billingAccountPath('/invoices'), [billingInvoicePayload(['id' => 3001])]);
    sonar()->respondWith('GET', billingAccountPath('/invoices/3001/pdf'), ['base64' => base64_encode('%PDF first')]);
    $this->withSession(customerSession())->get('/portal/billing/invoices/3001')->assertOk();

    sonar()->respondWith('GET', billingAccountPath('/invoices'), [
        billingInvoicePayload(['id' => 3002]),
        billingInvoicePayload(['id' => 3001]),
    ]);
    sonar()->respondWith('GET', billingAccountPath('/invoices/3002/pdf'), ['base64' => base64_encode('%PDF new')]);

    $response = $this->withSession(customerSession())->get('/portal/billing/invoices/3002');

    $response->assertOk();
    expect($response->getContent())->toBe('%PDF new');
});

it('does not ask Sonar for the PDF of an invoice that is not on the account after refreshing a cached list', function () {
    sonar()->respondWith('GET', billingAccountPath('/invoices'), [billingInvoicePayload(['id' => 3001])]);
    sonar()->respondWith('GET', billingAccountPath('/invoices/outstanding'), []);
    $this->withSession(customerSession())->get('/portal/billing/invoices/3001')->assertOk();

    $this->withSession(customerSession())->get('/portal/billing/invoices/9999')->assertNotFound();

    expect(sonar()->requestsTo('GET', billingAccountPath('/invoices/9999/pdf')))->toBeEmpty();
});

it('only ever asks Sonar for an invoice of the logged in account', function () {
    sonar()->respondWith('GET', billingAccountPath('/invoices'), [billingInvoicePayload(['id' => 3001])]);

    $this->withSession(customerSession())->get('/portal/billing/invoices/3001')->assertOk();

    $paths = array_column(sonar()->requestsBeyondContact(), 'path');
    expect($paths)->toBe([billingAccountPath('/invoices'), billingAccountPath('/invoices/3001/pdf')]);
});

it('answers "not found" for an invoice that is not on the account, without asking Sonar for its PDF', function (string $id) {
    sonar()->respondWith('GET', billingAccountPath('/invoices'), [billingInvoicePayload(['id' => 3001])]);
    sonar()->respondWith('GET', billingAccountPath('/invoices/outstanding'), [billingInvoicePayload(['id' => 3001])]);

    $this->withSession(customerSession())
        ->get('/portal/billing/invoices/'.$id)
        ->assertNotFound();

    $pdfRequests = array_filter(sonar()->requests(), fn (array $request) => str_ends_with($request['path'], '/pdf'));
    expect($pdfRequests)->toBeEmpty();
})->with([
    'another account\'s invoice' => ['9999'],
    'an id that is not a number' => ['3001abc'],
]);

it('goes back with an error when Sonar does not return the invoice', function () {
    sonar()->respondWith('GET', billingAccountPath('/invoices'), [billingInvoicePayload(['id' => 3001])]);
    sonar()->failWith('GET', billingAccountPath('/invoices/3001/pdf'), 404, 'Invoice not found.');

    $this->withSession(customerSession())
        ->from('/portal/billing')
        ->get('/portal/billing/invoices/3001')
        ->assertRedirect('/portal/billing');

    expect(billingFlashedErrors())->toBe(['Failed to download invoice. Please try again later.']);
});

it('goes back with an error when Sonar cannot list the invoices', function () {
    sonar()->failWith('GET', billingAccountPath('/invoices'), 500, 'Sonar is down.');

    $this->withSession(customerSession())
        ->from('/portal/billing')
        ->get('/portal/billing/invoices/3001')
        ->assertRedirect('/portal/billing');

    expect(billingFlashedErrors())->toBe(['Failed to download invoice. Please try again later.'])
        ->and(sonar()->requestsTo('GET', billingAccountPath('/invoices/3001/pdf')))->toBeEmpty();
});

it('does not let a guest download an invoice', function () {
    $this->get('/portal/billing/invoices/3001')->assertRedirect('/');

    expect(sonar()->requests())->toBe([]);
});
