<?php

require_once __DIR__.'/helpers.php';

/*
 * Downloading an invoice as a PDF (BillingController::getInvoicePdf).
 */

it('downloads the invoice Sonar returns as a PDF attachment', function () {
    $pdf = "%PDF-1.4\nnot really a pdf\n%%EOF";
    sonar()->respondWith('GET', billingAccountPath('/invoices/3001/pdf'), ['base64' => base64_encode($pdf)]);

    $response = $this->withSession(customerSession())->get('/portal/billing/invoices/3001');

    $response
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename=Invoice 3001.pdf');
    expect($response->getContent())->toBe($pdf);
});

it('only ever asks Sonar for an invoice of the logged in account', function () {
    sonar()->respondWith('GET', billingAccountPath('/invoices/9999/pdf'), ['base64' => base64_encode('x')]);

    $this->withSession(customerSession())->get('/portal/billing/invoices/9999')->assertOk();

    $paths = array_column(sonar()->requestsBeyondContact(), 'path');
    expect($paths)->toBe([billingAccountPath('/invoices/9999/pdf')]);
});

it('goes back with an error when Sonar does not return the invoice', function () {
    sonar()->failWith('GET', billingAccountPath('/invoices/3001/pdf'), 404, 'Invoice not found.');

    $this->withSession(customerSession())
        ->from('/portal/billing')
        ->get('/portal/billing/invoices/3001')
        ->assertRedirect('/portal/billing');

    expect(billingFlashedErrors())->toBe(['Failed to download invoice. Please try again later.']);
});

it('does not let a guest download an invoice', function () {
    $this->get('/portal/billing/invoices/3001')->assertRedirect('/');

    expect(sonar()->requests())->toBe([]);
});
