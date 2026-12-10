<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityVendorService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';

/**
 * University vendor management API (module M7).
 * Routes: application/config/routes.php (api/university/vendor...).
 * Docs: docs/api/university-module/vendors.md.
 * The school vendor screen (api/accounts/vendor) is unchanged; both work on
 * the same vendor rows. Administrator: everything. Staff: vendors of org units
 * in their scope (service). Needs tenant migration 20261209_012.
 */
class Vendors extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_vendors';
    private ?UniversityVendorService $service = null;

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityVendorModel');
        $this->load->model('UniversityScopeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/vendor-options */
    public function options()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->options($actor), 'Vendor options.', self::CONTEXT);
    }

    /** GET | PUT api/university/vendor-number-settings */
    public function numberSettings()
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->saveNumberSettings($actor, $this->body()), 'Vendor number settings saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->numberSettings($actor), 'Vendor number settings.', self::CONTEXT);
    }

    /** GET api/university/vendors?status=&msme_category=&supply_type=&org_unit_id=&q= | POST */
    public function index()
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->create($actor, $this->body()), 'Vendor registered.', self::CONTEXT);

            return;
        }
        $filters = [];
        foreach (['status', 'msme_category', 'supply_type', 'org_unit_id', 'q'] as $key) {
            $filters[$key] = $this->input->get($key, true);
        }
        $this->handle('GET', fn (array $actor) => $this->service()->vendors($actor, $filters), 'Vendors.', self::CONTEXT);
    }

    /** GET api/university/vendors/unregistered?q= (school vendors without a university profile) */
    public function unregistered()
    {
        $this->handle('GET', fn (array $actor) => $this->service()->legacyVendors($actor, $this->input->get('q', true)), 'School vendors.', self::CONTEXT);
    }

    /** GET | PUT api/university/vendors/{vendorId} */
    public function vendor(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'PUT') {
            $this->handle('PUT', fn (array $actor) => $this->service()->update($actor, (int) $id, $this->body()), 'Vendor updated.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->detail($actor, (int) $id), 'Vendor.', self::CONTEXT);
    }

    /** POST api/university/vendors/{vendorId}/submit */
    public function submit(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->submit($actor, (int) $id), 'Vendor submitted for approval.', self::CONTEXT);
    }

    /** POST api/university/vendors/{vendorId}/status {status, reason} */
    public function status(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->setStatus($actor, (int) $id, $this->body()), 'Vendor status changed.', self::CONTEXT);
    }

    /** POST api/university/vendors/{vendorId}/reopen {reason} */
    public function reopen(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->reopen($actor, (int) $id, $this->body()), 'Vendor reopened.', self::CONTEXT);
    }

    /** GET | POST api/university/vendors/{vendorId}/contacts (GET returns the vendor detail's contacts) */
    public function contacts(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->addContact($actor, (int) $id, $this->body()), 'Contact added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->detail($actor, (int) $id)['contacts'], 'Contacts.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/vendors/{vendorId}/contacts/{contactId} */
    public function contact(string $id, string $contactId)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteContact($actor, (int) $id, (int) $contactId), 'Contact deleted.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->updateContact($actor, (int) $id, (int) $contactId, $this->body()), 'Contact updated.', self::CONTEXT);
    }

    /** GET | POST api/university/vendors/{vendorId}/addresses */
    public function addresses(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->addAddress($actor, (int) $id, $this->body()), 'Address added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->detail($actor, (int) $id)['addresses'], 'Addresses.', self::CONTEXT);
    }

    /** PUT | DELETE api/university/vendors/{vendorId}/addresses/{addressId} */
    public function address(string $id, string $addressId)
    {
        if ($this->input->server('REQUEST_METHOD') === 'DELETE') {
            $this->handle('DELETE', fn (array $actor) => $this->service()->deleteAddress($actor, (int) $id, (int) $addressId), 'Address deleted.', self::CONTEXT);

            return;
        }
        $this->handle('PUT', fn (array $actor) => $this->service()->updateAddress($actor, (int) $id, (int) $addressId, $this->body()), 'Address updated.', self::CONTEXT);
    }

    /** GET | POST api/university/vendors/{vendorId}/bank-accounts */
    public function bankAccounts(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->addBankAccount($actor, (int) $id, $this->body()), 'Bank account added.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->detail($actor, (int) $id)['bank_accounts'], 'Bank accounts.', self::CONTEXT);
    }

    /** PUT api/university/vendors/{vendorId}/bank-accounts/{accountId} */
    public function bankAccount(string $id, string $accountId)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->updateBankAccount($actor, (int) $id, (int) $accountId, $this->body()), 'Bank account updated.', self::CONTEXT);
    }

    /** POST api/university/vendors/{vendorId}/bank-accounts/{accountId}/verify {result, remarks?} */
    public function verifyBankAccount(string $id, string $accountId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->verifyBankAccount($actor, (int) $id, (int) $accountId, $this->body()), 'Bank account verification saved.', self::CONTEXT);
    }

    /** GET | POST (multipart: file, doc_type, valid_till?) api/university/vendors/{vendorId}/documents */
    public function documents(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', function (array $actor) use ($id) {
                $input = ['doc_type' => $this->input->post('doc_type', true), 'valid_till' => $this->input->post('valid_till', true)];

                return $this->service()->uploadDocument($actor, (int) $id, $input, $this->uploadedFile());
            }, 'Document uploaded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->detail($actor, (int) $id)['documents'], 'Documents.', self::CONTEXT);
    }

    /** GET api/university/vendors/{vendorId}/documents/{documentId}/download */
    public function downloadDocument(string $id, string $documentId)
    {
        $this->handle('GET', function (array $actor) use ($id, $documentId) {
            $file = $this->service()->downloadDocument($actor, (int) $id, (int) $documentId);
            $this->sendFile($file['content'], $file['name'], $file['mime']);
        }, '', self::CONTEXT);
    }

    /** POST api/university/vendors/{vendorId}/documents/{documentId}/review {status, remarks?} */
    public function reviewDocument(string $id, string $documentId)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->reviewDocument($actor, (int) $id, (int) $documentId, $this->body()), 'Document reviewed.', self::CONTEXT);
    }

    /** GET | POST api/university/vendors/{vendorId}/verifications */
    public function verifications(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->addVerification($actor, (int) $id, $this->body()), 'Verification recorded.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->verifications($actor, (int) $id), 'Verifications.', self::CONTEXT);
    }

    /** POST api/university/vendors/{vendorId}/blacklist {reason, from_date?, to_date?, order_reference?} */
    public function requestBlacklist(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->requestBlacklist($actor, (int) $id, $this->body()), 'Blacklist request submitted for approval.', self::CONTEXT);
    }

    /** GET api/university/vendor-blacklist?vendor_id=&status= */
    public function blacklist()
    {
        $filters = ['vendor_id' => $this->input->get('vendor_id', true), 'status' => $this->input->get('status', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->blacklist($actor, $filters), 'Vendor blacklist.', self::CONTEXT);
    }

    /** POST api/university/vendor-blacklist/{id}/lift {reason} */
    public function liftBlacklist(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->liftBlacklist($actor, (int) $id, $this->body()), 'Debarment lifted.', self::CONTEXT);
    }

    /** GET | POST api/university/vendors/{vendorId}/ratings */
    public function ratings(string $id)
    {
        if ($this->input->server('REQUEST_METHOD') === 'POST') {
            $this->handle('POST', fn (array $actor) => $this->service()->addRating($actor, (int) $id, $this->body()), 'Rating saved.', self::CONTEXT);

            return;
        }
        $this->handle('GET', fn (array $actor) => $this->service()->ratings($actor, (int) $id), 'Ratings.', self::CONTEXT);
    }

    /** POST api/university/vendors/{vendorId}/complaints {subject, details, severity?} */
    public function addComplaint(string $id)
    {
        $this->handle('POST', fn (array $actor) => $this->service()->addComplaint($actor, (int) $id, $this->body()), 'Complaint raised.', self::CONTEXT);
    }

    /** GET api/university/vendor-complaints?vendor_id=&status= */
    public function complaints()
    {
        $filters = ['vendor_id' => $this->input->get('vendor_id', true), 'status' => $this->input->get('status', true)];
        $this->handle('GET', fn (array $actor) => $this->service()->complaints($actor, $filters), 'Vendor complaints.', self::CONTEXT);
    }

    /** PUT api/university/vendor-complaints/{id} {status, resolution?} */
    public function complaint(string $id)
    {
        $this->handle('PUT', fn (array $actor) => $this->service()->updateComplaint($actor, (int) $id, $this->body()), 'Complaint updated.', self::CONTEXT);
    }

    private function service(): UniversityVendorService
    {
        if ($this->service === null) {
            require_once APPPATH . 'libraries/PaymentCredentialEncryption.php';
            $vault = new UniversityVendorVault(FCPATH . 'secure/univendor/', new PaymentCredentialEncryption(UniversityVendorVault::ENV_KEY), UniversityVendorVault::secretFromEnvironment());
            $this->service = new UniversityVendorService($this->UniversityVendorModel, new UniversityScopeService($this->UniversityScopeModel), $this->buildWorkflowService(), $vault, $this->auditCallback());
        }

        return $this->service;
    }
}
