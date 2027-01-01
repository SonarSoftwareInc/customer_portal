<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\View\View;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;

class ContractController extends Controller
{
    private $apiController;

    public function __construct()
    {
        $this->apiController = new \SonarSoftware\CustomerPortalFramework\Controllers\ContractController();
    }

    public function index(): View
    {
        /**
         * This is not cached, as signing a contract outside the portal cannot be detected, and so would create invalid information display here.
         */
        $contracts = $this->apiController->getContracts(get_user()->account_id, 1);

        return view('pages.contracts.index', compact('contracts'));
    }

    public function downloadContractPdf($id): Response
    {
        if (! ctype_digit((string) $id)) {
            abort(404);
        }

        try {
            // Only the agreements the list page shows can be downloaded.
            $contracts = $this->apiController->getContracts(get_user()->account_id, 1);
            if (! collect($contracts)->contains(fn ($contract) => $contract->getId() === (int) $id)) {
                abort(404);
            }

            $base64 = $this->apiController->getSignedContractAsBase64(get_user()->account_id, (int) $id);
        } catch (ApiException $e) {
            abort(404);
        }

        return response()->make(base64_decode($base64), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename=contract.pdf',
        ]);
    }
}
