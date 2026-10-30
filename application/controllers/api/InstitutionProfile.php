<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
require_once APPPATH . '/libraries/CreatorJwt.php';

/**
 * Institution profile: the words and feature switches of the current
 * school / college (see InstitutionProfileService). Access rules are in
 * config/api_access.php: profile for every login, the rest admin only.
 */
class InstitutionProfile extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->library('InstitutionProfileService');
    }

    /** GET api/InstitutionProfile/profile - same block as "institution" in the login response. */
    public function profile()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $this->response(200, 'Institution profile', $this->institutionprofileservice->profileFor((int) $jwtData['branchID']), array());
    }

    /** GET api/InstitutionProfile/settings - defaults vs. this school's own words, for the settings screen. */
    public function settings()
    {
        $this->validateRequest('GET');
        $jwtData = $this->requireJwtData();
        $this->response(200, 'Institution profile settings', $this->institutionprofileservice->settingsFor((int) $jwtData['branchID']), array());
    }

    /** POST api/InstitutionProfile/saveTerms {"terms": {key: {singular, plural}}, "reset": [key]} */
    public function saveTerms()
    {
        $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $result = $this->institutionprofileservice->saveTerms((int) $jwtData['branchID'], $this->getJsonBody(), (int) $jwtData['ID']);
        $this->respondToSave($result, 'Labels saved');
    }

    /** POST api/InstitutionProfile/saveFeatures {"features": {key: value}, "reset": [key]} */
    public function saveFeatures()
    {
        $this->validateRequest('POST');
        $jwtData = $this->requireJwtData();
        $result = $this->institutionprofileservice->saveFeatures((int) $jwtData['branchID'], $this->getJsonBody(), (int) $jwtData['ID']);
        $this->respondToSave($result, 'Settings saved');
    }

    private function respondToSave(array $result, string $savedMessage): void
    {
        switch ($result['status']) {
            case 'saved':
                $this->response(200, $savedMessage, $result['profile'], array());
                break;
            case 'invalid':
                $this->response(422, 'Please correct the highlighted fields', array(), $result['errors']);
                break;
            case 'not_ready':
                $this->response(503, 'This school database is not updated yet. Please contact support.', array('schema_ready' => false), array());
                break;
            default:
                $this->response(500, 'Could not save. Please try again.', array(), array());
        }
    }
}
