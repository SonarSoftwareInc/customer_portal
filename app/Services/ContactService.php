<?php

namespace App\Services;

use Carbon\Carbon;
use SonarSoftware\CustomerPortalFramework\Controllers\ContactController;
use SonarSoftware\CustomerPortalFramework\Exceptions\ApiException;
use SonarSoftware\CustomerPortalFramework\Models\Contact;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ContactService
{
  /**
   * Get info on the current user via the Sonar API.
   *
   * @throws ApiException
   */
  public function getContact(): Contact
  {
    if (! Cache::tags('profile.details')->has(get_user()->contact_id)) {
      $contactController = new ContactController();
      $contact = $contactController->getContact(get_user()->contact_id, get_user()->account_id);
      Cache::tags('profile.details')->put(get_user()->contact_id, $contact, Carbon::now()->addMinutes(10));
    }

    return Cache::tags('profile.details')->get(get_user()->contact_id);
  }

  /**
   * A contact as Sonar has it now, never cached. Unlike the framework's Contact it includes the portal username.
   *
   * Every page of a logged in customer waits for this, so it gives up on a Sonar that does not answer. The framework's
   * HttpHelper never does: it sends its timeout as a request header.
   *
   * @throws ApiException
   */
  public function fetch(int $accountId, int $contactId): object
  {
    $timeout = (int) config('services.sonar.timeout');

    try {
      $response = Http::withBasicAuth((string) getenv('API_USERNAME'), (string) getenv('API_PASSWORD'))
        ->connectTimeout($timeout)
        ->timeout($timeout)
        ->get(getenv('SONAR_URL')."/api/v1/accounts/$accountId/contacts/$contactId");
    } catch (ConnectionException $e) {
      throw new ApiException('The Sonar API could not be reached.', 0, $e);
    }

    $contact = $response->object()->data ?? null;

    if (! $response->successful() || ! is_object($contact)) {
      throw new ApiException("The Sonar API returned an unexpected response (HTTP {$response->status()}).");
    }

    return $contact;
  }
}
