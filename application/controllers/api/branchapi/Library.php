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

class Library extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('CommonModel');
        $this->load->model('LibraryModel');
        $this->load->model('LibraryCardNumberModel');
        $this->load->model('LibraryCardModel');
        $this->load->model('StudentModel');
        $this->load->model('FeesCollectionModel');
        $this->load->model('Account_model');
        $this->load->library('AccountingService');
        $this->load->library('LibraryFineService');
        $this->load->library('LibraryRenewalService');
        $this->load->helper('main_helper');
        $this->load->model('NotificationModel');
        $this->load->model('BranchModel');
        $this->load->helper('notification_helper');
        $this->load->helper('data_fetch_helper');
    }

    /*------------------------------------------TESTED OK---------------------------------------------**/
    public function addBook()
    {
        $params = $this->validateRequest('POST');
        if (empty($params['title'])) {
            $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $jwtData = $this->getJwtData();
                $branchID =  $jwtData['branchID'];
                $barcode = $params['barcode'];
                if ($params['barcode'] == '') {
                    $barcode = generateBarcode();
                }
                $data = array(
                    'book_title' => $params['title'],
                    'author' => $params['author'],
                    'publish' => $params['publisher'],
                    'total_qty' => $params['quantity'],
                    'available_qty' => $params['quantity'],
                    'perunitcost' => $params['price'],
                    'fine_amount' => $params['fine'],
                    'subject' => $params['subject_id'],
                    'barcode' => $barcode,
                    'class' => $params['class_id'],
                    'fk_category_id' => $params['cat_id'],
                    'fk_branchID' => $branchID,
                    'is_active' => 'yes',
                );
                if ($inserted_id = $this->CommonModel->data_insert('books', $data)) {
                    $data['id'] = $inserted_id;
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "books added Successfully"
                    );
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
        }

        echo json_encode($arr);
    }

    /*------------------------------------------TESTED OK---------------------------------------------**/
    public function uploadcsv()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID =  $jwtData['branchID'];

            if (isset($_FILES["file"]) && !empty($_FILES['file']['name'])) {
                $ext = pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION);
                if ($ext == 'csv') {
                    $file = $_FILES['file']['tmp_name'];
                    $this->load->library('CSVReader');
                    $result = $this->csvreader->parse_file($file);
                    $validationPassed = true;
                    foreach ($result as $val) {
                        if (empty($val['title']) || empty($val['quantity']) || empty($val['price']) || empty($val['author'])) {
                            $validationPassed = false;
                            break;
                        }
                    }
                    if ($validationPassed) {
                        if (!empty($result)) {
                            foreach ($result as $val) {
                                $barcode = $val['barcode'];
                                if ($val['barcode'] == '') {
                                    $barcode = generateBarcode();
                                }
                                $books = array(
                                    'book_title' => $val['title'],
                                    'author' => $val['author'],
                                    'publish' => $val['publisher'],
                                    'total_qty' => $val['quantity'],
                                    'available_qty' => $val['quantity'],
                                    'perunitcost' => $val['price'],
                                    'fine_amount' => $val['fine'],
                                    'subject' => $this->input->post('subject_id'),
                                    'barcode' => $barcode,
                                    'class' => $this->input->post('class_id'),
                                    'fk_category_id' => $this->input->post('cat_id'),
                                    'fk_branchID' => $branchID,
                                    'is_active' => 'yes',
                                );
                                if ($data = $this->CommonModel->data_insert('books', $books)) {
                                    http_response_code('200');
                                    $arr = array(
                                        'Status' => "Success",
                                        'data' => $data,
                                        "msg" => "books added Successfully"
                                    );
                                } else {
                                    http_response_code('500');
                                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                                }
                            }
                        } else {
                            http_response_code('500');
                            $arr = array('Status' => "Failed", 'data' => [], "msg" => "please enter all field");
                        }
                    } else {
                        http_response_code('500');
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            "msg" => "Validation failed for Books"
                        );
                    }
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "please upload a csv file");
                }
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "please choose a file");
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
        echo json_encode($arr);
    }
    /*------------------------------------------TESTED OK---------------------------------------------**/
    public function editbook()
    {
        $params = $this->validateRequest('POST');
        $id = $params['id'];
        if (empty($params['title'])) {
            $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
        } else {
            try {
                $this->getJwtData();
                $cat_arr = array(
                    'book_title' => $params['title'],
                    'author' => $params['author'],
                    'publish' => $params['publisher'],
                    'total_qty' => $params['quantity'],
                    'perunitcost' => $params['price'],
                    'fine_amount' => $params['fine'],
                    'subject' => $params['subject_id'],
                    'barcode' => $params['barcode'],
                    'class' => $params['class_id'],
                    'fk_category_id' => $params['cat_id']
                );
                if ($data = $this->CommonModel->data_update('books', $cat_arr, array('id' => $id))) {
                    $cat_arr['id'] = $data;
                    http_response_code('200');
                    $arr = array('Status' => "Success", 'data' => [$cat_arr], "msg" => "Books updated Successfully");
                } else {
                    http_response_code('500');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
                echo json_encode($arr);
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
        }
    }
    /*------------------------------------------TESTED OK END ---------------------------------------------**/
    /*------------------------------------------TESTED OK START---------------------------------------------**/

    public function booksShowdata()
    {
        $params = $this->validateRequest('GET');
        $id = $params['id'] ?? $this->input->get('id');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->showalldata('books', $id, $branchID)) {
                http_response_code('200');
                echo json_encode($data);
                return;
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK END ---------------------------------------------**/
    /*------------------------------------------TESTED OK START---------------------------------------------**/
    public function booktable()
    {
        $params = $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $page = $params['page'] ?? $this->input->get('page');
            $perPage = $params['per_page'] ?? $this->input->get('per_page');
            $totalRows = $this->CommonModel->getTotalRows('books', $branchID);
            if ($totalRows > $perPage) {
                $totalPages = ceil($totalRows / $perPage);
            } else {
                $totalPages = 1;
            }
            if ($totalRows == 0) {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            } else {
                if ($page <= 0 || $page > $totalPages) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                } else {
                    $offset = ($page - 1) * $perPage;
                    if ($data = $this->LibraryModel->fetchbooktable($branchID, $offset, $perPage)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => NO_DATA_FOUND
                        );
                    }
                }
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function deletebooks(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($data = $this->CommonModel->data_remove('books', array('id' => $id))) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                    "msg" => "Data deleted Successfully"
                );
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK START addBookCategory---------------------------------------------**/
    public function addBookCategory()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if (empty($params['title'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            $data = array(
                'name' => $params['title'],
                'fk_branchID' => $branchID,
            );
            if ($inserted_id = $this->CommonModel->data_insert('book_category', $data)) {
                $cat_arr['id'] = $inserted_id;
                $this->response(200, "books category added Successfully", $cat_arr);
            } else {
                $this->response(400, PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK START editBookCategory---------------------------------------------**/
    public function editBookCategory()
    {
        $params = $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $id = $params['id'];
            if (empty($params['title'])) {
                $this->response(400, REQUIRED_FIELD);
            }
            $cat_arr = array(
                'name' => $params['title'],
            );
            if ($this->CommonModel->data_update('book_category', $cat_arr, array('id' => $id))) {
                $cat_arr['id'] = $id;
                $this->response(200, "books category updated Successfully", [$cat_arr]);
            } else {
                $this->response(400, PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK START bookCategoryShowdata---------------------------------------------**/
    public function bookCategoryShowdata()
    {
        $params = $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $id = $params['id'] ?? $this->input->get('id');
            if ($data = $this->CommonModel->showalldata('book_category', $id, $branchID)) {
                $this->response(200, "books category data", $data);
            } else {
                $this->response(400, NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK START bookCategoryTable---------------------------------------------**/
    public function bookCategoryTable()
    {
        $params = $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $page = $params['page'] ?? $this->input->get('page');
            $perPage = $params['per_page'] ?? $this->input->get('per_page');
            $arr = withpagination('book_category', array("fk_branchID" => $branchID), $page, $perPage);
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK START deleteBookCategory---------------------------------------------**/
    public function deleteBookCategory(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($data = $this->CommonModel->data_remove('book_category', array('id' => $id))) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                    "msg" => "Data deleted Successfully"
                );
                $this->response(200, "books category deleted Successfully", $arr);
            } else {
                http_response_code('500');
                $this->response(500, PLEASE_TRY_AGAIN, []);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK START bookCategorydropdown---------------------------------------------**/
    public function bookCategorydropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->getdropdown('book_category', $branchID, 'id', 'name')) {
                http_response_code('200');
                echo json_encode($data);
            } else {
                http_response_code('500');
                echo json_encode($data = array());
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK START studenttableForLibrary---------------------------------------------**/
    public function studenttableForLibrary()
    {
        $params = $this->validateRequest('GET');
        $page = $params['page'] ?? $this->input->get('page');
        $perPage = $params['per_page'] ?? $this->input->get('per_page');
        $classID = $params['cID'] ?? $this->input->get('cID');
        $sectionID = $params['sID'] ?? $this->input->get('sID');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $academy_session_id = $jwtData['active_session'];      
            $totalRows = $this->StudentModel->getstudentTotalRows($branchID, $classID, $sectionID, $academy_session_id);
            if ($totalRows > $perPage) {
                $totalPages = ceil($totalRows / $perPage);
            } else {
                $totalPages = 1;
            }
            if ($totalRows == 0) {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            } else {
                if ($page <= 0 || $page > $totalPages) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                } else {
                    $offset = ($page - 1) * $perPage;
                    if ($data = $this->LibraryModel->fetchstudenttablefoLibrary($branchID, $offset, $perPage, $classID, $sectionID)) {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                        );
                    } else {
                        $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                    }
                }
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK START studentsearchByNameID---------------------------------------------**/
    public function studentsearchByNameID()
    {
        $params = $this->validateRequest('GET');
        $libraryID = $params['id'] ?? $this->input->get('id');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($libraryID != '') {
                if ($data = $this->LibraryModel->studentlistforlibrary($branchID, $libraryID)) {
                    http_response_code('200');
                    echo json_encode($data);
                    return;
                } else {
                    http_response_code('200');
                    echo json_encode([]);
                    return;
                }
            } else {
                http_response_code('200');
                echo json_encode([]);
                return;
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /**
     * Leave library_num empty to get an automatic card number (needs the
     * card number migration and auto_generate on for the branch).
     */
    public function addmembershipforStudent()
    {
        $params = $this->validateRequest('POST');
        try {
            $cardNo = trim((string) ($params['library_num'] ?? ''));
            $studentID = (int) ($params['id'] ?? 0);
            if ($studentID <= 0) {
                $this->response(400, REQUIRED_FIELD);
                return;
            }
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];

            if ($this->LibraryCardNumberModel->isSchemaReady()) {
                $this->addMembershipWithCardSettings($branchID, $studentID, $cardNo, isset($jwtData['ID']) ? (int) $jwtData['ID'] : null);
                return;
            }

            // Card number tables not migrated yet: manual entry only.
            if ($cardNo === '') {
                $this->response(400, REQUIRED_FIELD);
                return;
            }
            if ($this->LibraryModel->isLibraryCardNoTaken($cardNo)) {
                $this->response(409, "Library card number already assigned to another member");
                return;
            }
            $data = array(
                'library_card_no'  => $cardNo,
                'member_type'  => 'student',
                'member_id'  => $studentID,
                'is_active' => 'yes',
            );
            if ($data = $this->CommonModel->data_insert('libarary_members', $data)) {
                $this->response(200, "Library Number added Successfully", $data);
            } else {
                $this->response(400, PLEASE_TRY_AGAIN);
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function removemembershipforStudent(int $id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($data = $this->CommonModel->data_remove('libarary_members', array('id' => $id))) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                    "msg" => "Membership removed Successfully"
                );
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    private function addMembershipWithCardSettings(int $branchID, int $studentID, string $cardNo, ?int $userID = null): void
    {
        if (!$this->LibraryCardNumberModel->studentBelongsToBranch($studentID, $branchID)) {
            $this->response(404, 'Student not found in this branch');
            return;
        }
        $existing = $this->LibraryCardNumberModel->studentMembership($studentID);
        if ($existing !== null) {
            $this->response(409, 'This student is already a library member (card ' . $existing['library_card_no'] . ')');
            return;
        }

        $settings = $this->LibraryCardNumberModel->resolveSettings($branchID);
        if ($cardNo === '') {
            if (!$settings['auto_generate']) {
                $this->response(400, 'Automatic card numbers are turned off for this branch. Enter a card number.');
                return;
            }
            $result = $this->LibraryCardNumberModel->createAutoMembership($branchID, $studentID, $userID);
            $this->response($result['code'], $result['msg'], $result['data']);
            return;
        }

        if (!$settings['allow_manual_entry']) {
            $this->response(403, 'Manual card numbers are turned off for this branch. Leave the card number empty to generate one.');
            return;
        }
        if ($this->LibraryModel->isLibraryCardNoTaken($cardNo)) {
            $this->response(409, "Library card number already assigned to another member");
            return;
        }
        $result = $this->LibraryCardNumberModel->createManualMembership($studentID, $cardNo, $branchID, $userID);
        $this->response($result['code'], $result['msg'], $result['data']);
    }

    /**
     * Stops with 503 when the card number migration has not been run on
     * this school's database.
     */
    private function requireCardNumberSchema(): void
    {
        if (!$this->LibraryCardNumberModel->isSchemaReady()) {
            $this->response(
                503,
                'Library card number tables are missing. Run database/library_card_number_migration.sql on this school database.',
                ['schema_ready' => false]
            );
        }
    }

    private function isAdminToken(array $jwtData): bool
    {
        return $this->objOfJwt->audienceOf($jwtData) === CreatorJwt::AUD_ADMIN;
    }

    /**
     * GET  - card number settings + next number preview (admin, staff)
     * POST - save settings (admin). Send only the fields to change; moving
     *        next_number backwards needs "reason".
     */
    public function cardNumberConfig()
    {
        $method = $this->input->server('REQUEST_METHOD');
        $params = $this->validateRequest($method === 'POST' ? 'POST' : 'GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $this->requireCardNumberSchema();

            if ($method !== 'POST') {
                $data = $this->LibraryCardNumberModel->settingsPayload($branchID);
                $data['schema_ready'] = true;
                $this->response(200, 'Card number settings', $data);
                return;
            }

            if (!$this->isAdminToken($jwtData)) {
                $this->response(403, 'Only the ' . strtolower($this->institutionWord('institution')) . ' administrator can change card number settings');
                return;
            }
            $reason = trim((string) ($params['reason'] ?? ''));
            unset($params['reason']);
            $result = $this->LibraryCardNumberModel->saveSettings(
                $branchID,
                $params,
                isset($jwtData['ID']) ? (int) $jwtData['ID'] : null,
                $reason
            );
            $this->response($result['code'], $result['msg'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /** GET - the card number the next new member would get. Reserves nothing. */
    public function cardNumberPreview()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $this->requireCardNumberSchema();

            $settings = $this->LibraryCardNumberModel->resolveSettings($branchID);
            $next = $this->LibraryCardNumberModel->previewNext($settings);
            $this->response(200, 'Next card number', array(
                'auto_generate'      => $settings['auto_generate'],
                'allow_manual_entry' => $settings['allow_manual_entry'],
                'configured'         => $settings['configured'],
                'next_card_no'       => $next['card_no'],
            ));
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /** GET cardBarcode/{membership_id} - Code 128 SVG of the card number. */
    public function cardBarcode(int $id = 0)
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $this->requireCardNumberSchema();

            $member = $this->LibraryCardNumberModel->membershipForBranch($id, $branchID);
            if ($member === null) {
                $this->response(404, 'Library membership not found');
                return;
            }
            $settings = $this->LibraryCardNumberModel->resolveSettings($branchID);
            if (!$settings['barcode_enabled']) {
                $this->response(400, 'Barcodes are turned off in the card number settings');
                return;
            }
            $this->load->library('Code128Barcode');
            $cardNo = (string) $member['library_card_no'];
            if (!Code128Barcode::canEncode($cardNo)) {
                $this->response(422, 'This card number contains characters a barcode cannot hold (tab, space at the start, or non-English letters). Correct the card number first.');
                return;
            }
            $this->response(200, 'Card barcode', array(
                'membership_id'   => (int) $member['id'],
                'member_id'       => (int) $member['member_id'],
                'name'            => trim($member['firstname'] . ' ' . $member['lastname']),
                'admission_no'    => $member['admission_no'],
                'library_card_no' => $cardNo,
                'barcode_type'    => 'CODE128',
                'svg'             => $this->code128barcode->svg($cardNo),
            ));
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /** POST {membership_id, library_card_no, reason} - change an issued number (admin, audited). */
    public function correctCardNumber()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $this->requireCardNumberSchema();

            if (!$this->isAdminToken($jwtData)) {
                $this->response(403, 'Only the ' . strtolower($this->institutionWord('institution')) . ' administrator can correct card numbers');
                return;
            }
            $membershipID = (int) ($params['membership_id'] ?? 0);
            $cardNo = trim((string) ($params['library_card_no'] ?? ''));
            $reason = trim((string) ($params['reason'] ?? ''));
            if ($membershipID <= 0 || $cardNo === '' || $reason === '') {
                $this->response(400, 'membership_id, library_card_no and reason are required');
                return;
            }
            if (mb_strlen($cardNo) > 50) {
                $this->response(400, 'Card number can be at most 50 characters');
                return;
            }
            $result = $this->LibraryCardNumberModel->correctCardNumber(
                $branchID,
                $membershipID,
                $cardNo,
                $reason,
                isset($jwtData['ID']) ? (int) $jwtData['ID'] : null
            );
            $this->response($result['code'], $result['msg'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /** GET - recent card number setting changes, resets and corrections (admin). */
    public function cardNumberAudit()
    {
        $params = $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $this->requireCardNumberSchema();

            if (!$this->isAdminToken($jwtData)) {
                $this->response(403, 'Only the ' . strtolower($this->institutionWord('institution')) . ' administrator can view the card number history');
                return;
            }
            $limit = (int) ($params['limit'] ?? $this->input->get('limit') ?? 50);
            $limit = min(200, max(1, $limit));
            $this->response(200, 'Card number history', $this->LibraryCardNumberModel->auditLog($branchID, $limit));
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /*------------------------------------------ LIBRARY CARD PRINTING ---------------------------------------------**/
    // Spec: docs/api/library-card.md section 7. Needs both card migrations.

    private const CARD_LIST_MAX_PER_PAGE = 100;
    private const CARD_BULK_CREATE_MAX = 500;
    private const CARD_PRINT_MAX = 200;

    private function requireCardPrintSchema(): void
    {
        $this->requireCardNumberSchema();
        if (!$this->LibraryCardModel->isSchemaReady()) {
            $this->response(
                503,
                'Library card printing tables are missing. Run database/library_card_print_migration.sql on this school database.',
                ['schema_ready' => false]
            );
        }
    }

    /** Value from the JSON body, falling back to the query string. */
    private function param(array $params, string $key)
    {
        return $params[$key] ?? $this->input->get($key);
    }

    /** Positive, unique integer ids from an array input. */
    private function idList($value): array
    {
        if (!is_array($value)) {
            return [];
        }
        $ids = array_filter(array_map('intval', $value), static fn ($id) => $id > 0);

        return array_values(array_unique($ids));
    }

    /**
     * GET ?page=1&per_page=25&search=&cID=&sID=&membership=all|member|non_member
     * Students of the current session with membership and card status.
     */
    public function libraryCardList()
    {
        $params = $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $this->requireCardPrintSchema();

            $page = max(1, (int) ($this->param($params, 'page') ?: 1));
            $perPage = min(self::CARD_LIST_MAX_PER_PAGE, max(1, (int) ($this->param($params, 'per_page') ?: 25)));
            $membership = (string) ($this->param($params, 'membership') ?: 'all');
            if (!in_array($membership, ['all', 'member', 'non_member'], true)) {
                $this->response(400, 'membership must be all, member or non_member');
                return;
            }
            $search = trim((string) $this->param($params, 'search'));
            if (mb_strlen($search) > 100) {
                $this->response(400, 'Search text can be at most 100 characters');
                return;
            }
            $sessionID = $this->LibraryCardModel->resolveSessionID($jwtData, $branchID);
            $result = $this->LibraryCardModel->listStudents($branchID, $sessionID, [
                'search'     => $search,
                'class_id'   => (int) $this->param($params, 'cID'),
                'section_id' => (int) $this->param($params, 'sID'),
                'membership' => $membership,
            ], ($page - 1) * $perPage, $perPage);

            $this->response(200, 'Library cards', array(
                'rows'       => $result['rows'],
                'pagination' => array(
                    'current_page' => $page,
                    'per_page'     => $perPage,
                    'total_rows'   => $result['total'],
                    'total_pages'  => max(1, (int) ceil($result['total'] / $perPage)),
                ),
            ));
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /** GET libraryCardDetail/{membership_id} - member, current card and card history. */
    public function libraryCardDetail(int $id = 0)
    {
        $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $this->requireCardPrintSchema();

            $sessionID = $this->LibraryCardModel->resolveSessionID($jwtData, $branchID);
            $row = $this->LibraryCardModel->membershipsForBranch([$id], $branchID, $sessionID)[$id] ?? null;
            if ($row === null) {
                $this->response(404, 'Library membership not found');
                return;
            }
            $data = $this->LibraryCardModel->formatListRow($row);
            $data['photo_url'] = $this->LibraryCardModel->photoUrl($branchID, $row['image']);
            $data['cards'] = $this->LibraryCardModel->cardHistory($id);
            $this->response(200, 'Library card', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /**
     * POST {"student_ids": [1,2]} or {"cID": 4, "sID": 7}
     * Creates auto-numbered memberships; students who already have one are
     * returned under "existing", never duplicated.
     */
    public function libraryCardBulkCreate()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $userID = isset($jwtData['ID']) ? (int) $jwtData['ID'] : null;
            $this->requireCardPrintSchema();

            $settings = $this->LibraryCardNumberModel->resolveSettings($branchID);
            if (!$settings['auto_generate']) {
                $this->response(400, 'Turn on automatic card numbers in the card number settings before creating memberships in bulk.');
                return;
            }

            $studentIDs = $this->idList($params['student_ids'] ?? null);
            $classID = (int) ($params['cID'] ?? 0);
            if (empty($studentIDs) && $classID > 0) {
                $sessionID = $this->LibraryCardModel->resolveSessionID($jwtData, $branchID);
                $studentIDs = $this->LibraryCardModel->nonMemberStudentIDs(
                    $branchID, $sessionID, $classID, (int) ($params['sID'] ?? 0), self::CARD_BULK_CREATE_MAX + 1
                );
            }
            if (empty($studentIDs)) {
                $this->response(400, 'Send student_ids, or cID (and optional sID) of a class with students who are not members yet');
                return;
            }
            if (count($studentIDs) > self::CARD_BULK_CREATE_MAX) {
                $this->response(400, 'At most ' . self::CARD_BULK_CREATE_MAX . ' students per request');
                return;
            }

            $created = $existing = $failed = [];
            foreach ($studentIDs as $studentID) {
                if (!$this->LibraryCardNumberModel->studentBelongsToBranch($studentID, $branchID)) {
                    $failed[] = ['student_id' => $studentID, 'msg' => 'Student not found in this branch'];
                    continue;
                }
                $member = $this->LibraryCardNumberModel->studentMembership($studentID);
                if ($member !== null) {
                    $existing[] = ['student_id' => $studentID, 'membership_id' => (int) $member['id'], 'library_card_no' => $member['library_card_no']];
                    continue;
                }
                $result = $this->LibraryCardNumberModel->createAutoMembership($branchID, $studentID, $userID);
                if ($result['code'] === 200) {
                    $created[] = ['student_id' => $studentID, 'membership_id' => $result['data']['id'], 'library_card_no' => $result['data']['library_card_no']];
                } elseif (!empty($result['data']['existing'])) {
                    $existing[] = ['student_id' => $studentID, 'membership_id' => $result['data']['id'], 'library_card_no' => $result['data']['library_card_no']];
                } else {
                    $failed[] = ['student_id' => $studentID, 'msg' => $result['msg']];
                }
            }

            $this->response(200, count($created) . ' created, ' . count($existing) . ' already members, ' . count($failed) . ' failed', array(
                'created'  => $created,
                'existing' => $existing,
                'failed'   => $failed,
            ));
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /**
     * Print-ready card data. Issues the first physical card on first use;
     * reprints keep the same number and QR token.
     *   POST {"membership_ids": [3,4], "mode": "print"|"preview"}
     *   GET  libraryCardPrint/{membership_id}?mode=preview
     * Only mode=print counts as a print.
     */
    public function libraryCardPrint(int $id = 0)
    {
        $method = $this->input->server('REQUEST_METHOD');
        $params = $this->validateRequest($method === 'POST' ? 'POST' : 'GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $userID = isset($jwtData['ID']) ? (int) $jwtData['ID'] : null;
            $this->requireCardPrintSchema();

            $membershipIDs = $method === 'POST' ? $this->idList($params['membership_ids'] ?? null) : ($id > 0 ? [$id] : []);
            if (empty($membershipIDs)) {
                $this->response(400, 'membership_ids is required');
                return;
            }
            if (count($membershipIDs) > self::CARD_PRINT_MAX) {
                $this->response(400, 'At most ' . self::CARD_PRINT_MAX . ' cards per request');
                return;
            }
            $mode = (string) ($this->param($params, 'mode') ?: 'preview');
            if (!in_array($mode, ['print', 'preview'], true)) {
                $this->response(400, 'mode must be print or preview');
                return;
            }

            $sessionID = $this->LibraryCardModel->resolveSessionID($jwtData, $branchID);
            $school = $this->LibraryCardModel->schoolDetails($branchID, $sessionID);
            $design = $this->LibraryCardModel->getDesign($branchID, $school['color_code']);
            unset($school['color_code']);
            $numberSettings = $this->LibraryCardNumberModel->resolveSettings($branchID);
            $members = $this->LibraryCardModel->membershipsForBranch($membershipIDs, $branchID, $sessionID);
            $this->load->library('Code128Barcode');

            $cards = $errors = $printedCardIDs = [];
            foreach ($membershipIDs as $membershipID) {
                $row = $members[$membershipID] ?? null;
                if ($row === null) {
                    $errors[] = ['membership_id' => $membershipID, 'msg' => 'Library membership not found'];
                    continue;
                }
                if ($row['membership_active'] !== 'yes') {
                    $errors[] = ['membership_id' => $membershipID, 'msg' => 'Membership is inactive'];
                    continue;
                }
                $card = $this->LibraryCardModel->ensureActiveCard($membershipID, $branchID, $userID);
                if ($card === null) {
                    $errors[] = ['membership_id' => $membershipID, 'msg' => PLEASE_TRY_AGAIN];
                    continue;
                }
                $cards[] = $this->buildPrintCard($row, $card, $branchID, $design, (bool) $numberSettings['barcode_enabled']);
                $printedCardIDs[] = (int) $card['id'];
            }
            if ($mode === 'print') {
                $this->LibraryCardModel->markPrinted($printedCardIDs, $userID);
            }

            $this->response(200, count($cards) . ' card(s) ready', array(
                'mode'   => $mode,
                'school' => $school,
                'design' => $design,
                'cards'  => $cards,
                'errors' => $errors,
            ));
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    private function buildPrintCard(array $row, array $card, int $branchID, array $design, bool $barcodeEnabled): array
    {
        $cardNo = (string) $row['library_card_no'];
        $qrPayload = $this->LibraryCardModel->qrPayload($card['card_token']);
        $barcodeSvg = null;
        $barcodeMinWidthMm = null;
        $warnings = [];

        if ($design['code_type'] === 'barcode' && $barcodeEnabled) {
            if (Code128Barcode::canEncode($cardNo)) {
                $barcodeSvg = $this->code128barcode->svg($cardNo, 2, 50, false);
                // 0.25 mm per module keeps the code readable by ordinary USB scanners.
                $modules = array_sum(Code128Barcode::moduleWidths($cardNo)) + 20;
                $barcodeMinWidthMm = round($modules * 0.25, 1);
            } else {
                $warnings[] = 'Card number has characters a barcode cannot hold; correct the number to print a barcode.';
            }
        }

        $listRow = $this->LibraryCardModel->formatListRow($row);

        return array(
            'membership_id'        => (int) $row['membership_id'],
            'student_id'           => (int) $row['student_id'],
            'name'                 => $listRow['name'],
            'admission_no'         => $row['admission_no'],
            'roll_no'              => $row['roll_no'],
            'class'                => $row['class'],
            'section'              => $row['section'],
            'photo_url'            => $this->LibraryCardModel->photoUrl($branchID, $row['image']),
            'library_card_no'      => $cardNo,
            'card_version'         => (int) $card['card_version'],
            'issued_at'            => $card['issued_at'],
            'qr_payload'           => $qrPayload,
            'qr_svg'               => $design['code_type'] === 'qr' ? $this->LibraryCardModel->qrSvg($qrPayload) : null,
            'barcode_svg'          => $barcodeSvg,
            'barcode_min_width_mm' => $barcodeMinWidthMm,
            'warnings'             => $warnings,
        );
    }

    /** POST {membership_id, reason: lost|damaged|other, note} - new card version, old QR stops working. */
    public function libraryCardReplace()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $this->requireCardPrintSchema();

            $membershipID = (int) ($params['membership_id'] ?? 0);
            $reason = strtolower(trim((string) ($params['reason'] ?? '')));
            $note = trim((string) ($params['note'] ?? ''));
            if ($membershipID <= 0 || !in_array($reason, LibraryCardModel::REPLACE_REASONS, true)) {
                $this->response(400, 'membership_id and reason (lost, damaged or other) are required');
                return;
            }
            if ($reason === 'other' && $note === '') {
                $this->response(400, 'A note is required when the reason is other');
                return;
            }
            if (mb_strlen($note) > 200) {
                $this->response(400, 'Note can be at most 200 characters');
                return;
            }
            if ($this->LibraryCardNumberModel->membershipForBranch($membershipID, $branchID) === null) {
                $this->response(404, 'Library membership not found');
                return;
            }
            $result = $this->LibraryCardModel->replaceCard(
                $membershipID, $branchID, $reason, $note, isset($jwtData['ID']) ? (int) $jwtData['ID'] : null
            );
            $this->response($result['code'], $result['msg'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /** GET ?code= - scanned QR payload/token or printed card number. 410 = replaced card. */
    public function libraryCardLookup()
    {
        $params = $this->validateRequest('GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $this->requireCardPrintSchema();

            $code = trim((string) $this->param($params, 'code'));
            if ($code === '' || mb_strlen($code) > 64) {
                $this->response(400, 'code is required (at most 64 characters)');
                return;
            }
            $sessionID = $this->LibraryCardModel->resolveSessionID($jwtData, $branchID);
            $result = $this->LibraryCardModel->lookup($code, $branchID, $sessionID);
            $this->response($result['code'], $result['msg'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /**
     * GET  - card design (colours, visible fields, code type, print layout)
     * POST - save design (admin). Send only the keys to change.
     */
    public function libraryCardDesign()
    {
        $method = $this->input->server('REQUEST_METHOD');
        $params = $this->validateRequest($method === 'POST' ? 'POST' : 'GET');
        try {
            $jwtData = (array) $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $this->requireCardPrintSchema();

            $school = $this->LibraryCardModel->schoolDetails($branchID, 0);
            $current = $this->LibraryCardModel->getDesign($branchID, $school['color_code']);
            if ($method !== 'POST') {
                $this->response(200, 'Card design', $current);
                return;
            }
            if (!$this->isAdminToken($jwtData)) {
                $this->response(403, 'Only the ' . strtolower($this->institutionWord('institution')) . ' administrator can change the card design');
                return;
            }
            [$errors, $design] = $this->LibraryCardModel->validateDesign($params, $current);
            if (!empty($errors)) {
                $this->response(400, 'Please correct the highlighted fields', ['errors' => $errors]);
                return;
            }
            $result = $this->LibraryCardModel->saveDesign($branchID, $design, isset($jwtData['ID']) ? (int) $jwtData['ID'] : null);
            $this->response($result['code'], $result['msg'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK START booksearchBybookname---------------------------------------------**/
    public function booksearchBybookname()
    {
        $params = $this->validateRequest('GET');
        $book = $params['book'] ?? $this->input->get('book');
        $mermber_id = $params['mermber_id'] ?? $this->input->get('mermber_id');
        $catID = $params['catID'] ?? $this->input->get('catID');
        $subID = $params['sID'] ?? $this->input->get('sID');
        $classID = $params['cID'] ?? $this->input->get('cID');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $assignedBookIds = $this->LibraryModel->getAssignedBook($mermber_id, $branchID);
            if ($data = $this->LibraryModel->libraryBooklist($branchID, $book, $catID, $subID, $classID, $mermber_id, $assignedBookIds)) {
                http_response_code('200');
                echo json_encode($data);
                return;
            } else {
                http_response_code('200');
                echo json_encode([]);
                return;
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK START issueLibrarybook---------------------------------------------**/
    public function issueLibrarybook()
    {
        $post_data = $this->validateRequest('POST');
        $params = (array) ($post_data['arg'] ?? []);
        if (!empty($params)) {
            try {
                $jwtData = $this->getJwtData();
                $branchID = $jwtData['branchID'];
                $member_id = $params['member_id'];
                $issue_status = true;
                $totalBooksIssued = count($params['books']);
                $getReturnDate = $this->LibraryModel->returnDate($branchID);
                foreach ($params['books'] as $value) {
                    $bookID = $value['id'];
                    $availableBooks = $value['available_qty'];
                    $data = array(
                        'book_id' => $bookID,
                        'return_date' => $value['return_date'],
                        'issue_date' => date('Y-m-d'),
                        'is_returned' => 'no',
                        'member_id' => $member_id,
                        'is_active'  => 'yes',
                        'fk_branchId' => $branchID,
                    );
                    if ($availableBooks === 0) {
                        $this->response(200,  "Sorry, this book is not available", []);
                        return;
                    } else {
                        if ($this->LibraryModel->bookissue($data, $member_id, $branchID)) {
                            $currentQyt = $availableBooks - 1;
                            $bookData = array(
                                'available_qty' => $currentQyt,
                            );
                            $this->CommonModel->data_update('books', $bookData, array('id' => $bookID));
                        } else {
                            $this->response(200,  "Book Already Assigned");
                        }
                    }
                }
                if ($issue_status) {
                    $branchName = $this->BranchModel->getBranchDetails($branchID);
                    $student_token = $this->NotificationModel->getpushNotificationStudentAndNameById($branchID, $member_id, false);
                    if (!empty($student_token)) {
                        $title = "Book Collected From Library";
                        $studentName = $student_token[0]['full_name'];
                        $date = date('Y-m-d');
                        $returnDate = $getReturnDate;
                        $message = "Dear Parents,\n\n";
                        $message .= "This is to inform you that your student, $studentName, has collected $totalBooksIssued books from the library on $date. ";
                        $message .= "The return date for these books is $returnDate.\n\n";
                        $message .= "Thank you.\n\nSincerely,\n";
                        $message .= $branchName[0]['branch_name'] ? "library department of " . $branchName[0]['branch_name'] : "Library";
                        $this->sendLibraryAlerts((int) $branchID, (int) $member_id, (string) $student_token[0]['device_token'], (string) $title, (string) $message);
                    }
                    $this->response(200, "Book issued Successfully", $params);
                } else {
                    $this->response(400, PLEASE_TRY_AGAIN, $params);
                }
            } catch (Exception $e) {
                $this->response(401, $e->getMessage());
            }
        }
    }
    /*------------------------------------------TESTED OK START returnedLibrarybook---------------------------------------------**/
    public function returnedLibrarybook()
    {
        $post_data = $this->validateRequest('POST');
        $params = (array) ($post_data['arg'] ?? []);
        if (empty($params)) {
            return;
        }

        $books = json_decode((string) ($params['books'] ?? ''), true);
        if (!is_array($books)) {
            $books = [];
        }

        try {
            $jwtData = $this->getJwtData();
            $staffID = $jwtData['ID'];
            $branchID = $jwtData['branchID'];
            $roleType = $jwtData['role'] == 'school' ? 'Branch_manager' : 'Employee';
            $activeSession = $jwtData['active_session'];
            $studentID = $params['member_id'];

            $result = $this->libraryfineservice->processBookReturn([
                'member_id' => $studentID,
                'branch_id' => $branchID,
                'staff_id' => $staffID,
                'session_id' => $activeSession,
                'role_type' => $roleType,
                'collection_type' => $this->resolveCollectionType($params),
                'payment_type' => $params['payment_type'] ?? 'Cash',
                'amount' => (float) ($params['amount'] ?? 0),
                'books' => $books,
            ]);

            if (!$result['success']) {
                $this->response(400, $result['message'], []);
                return;
            }

            $this->sendBookReturnNotification($branchID, $studentID, count($books), $result['data']);

            $this->response(200, $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /**
     * Settle (fully or partially) a previously deferred library fine.
     */
    public function payLibraryFine()
    {
        $post_data = $this->validateRequest('POST');
        $params = (array) ($post_data['arg'] ?? []);
        if (empty($params)) {
            return;
        }

        try {
            $jwtData = $this->getJwtData();
            $staffID = $jwtData['ID'];
            $branchID = $jwtData['branchID'];
            $roleType = $jwtData['role'] == 'school' ? 'Branch_manager' : 'Employee';
            $activeSession = $jwtData['active_session'];
            $result = $this->libraryfineservice->payFine([
                'book_issue_id' => (int) ($params['book_issue_id'] ?? 0),
                'member_id' => (int) ($params['member_id'] ?? 0),
                'branch_id' => $branchID,
                'staff_id' => $staffID,
                'session_id' => $activeSession,
                'role_type' => $roleType,
                'payment_type' => $params['payment_type'] ?? 'Cash',
                'amount' => (float) ($params['amount'] ?? 0),
            ]);

            if (!$result['success']) {
                $this->response(400, $result['message'], []);
                return;
            }

            $this->response(200, $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /**
     * Student-wise, paginated list of outstanding (unpaid or partially paid)
     * library fines, with optional class/section/student/fine filters.
     */
    public function getUnpaidLibraryFines()
    {
        $post_data = $this->validateRequest('POST');
        $params = (array) ($post_data['arg'] ?? []);

        $validationError = $this->validateUnpaidFineParams($params);
        if ($validationError !== null) {
            $this->response(400, $validationError, []);
            return;
        }

        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $activeSession = $jwtData['active_session'];

            $result = $this->libraryfineservice->getUnpaidFines([
                'branch_id' => $branchID,
                'session_id' => $activeSession,
                'class_id' => $params['class_id'] ?? '',
                'section_id' => $params['section_id'] ?? '',
                'student_id' => $params['student_id'] ?? '',
                'student_name' => $params['student_name'] ?? '',
                'fine_id' => $params['fine_id'] ?? '',
                'page' => $params['page'] ?? 1,
                'limit' => $params['limit'] ?? 20,
            ]);

            $this->response(200, $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /**
     * Per-fine breakdown of a single student's outstanding library fines,
     * used to select which fine(s) to settle via payLibraryFine.
     */
    public function getUnpaidLibraryFineDetails()
    {
        $post_data = $this->validateRequest('POST');
        $params = (array) ($post_data['arg'] ?? []);
        $studentId = (int) ($params['student_id'] ?? 0);

        if ($studentId <= 0) {
            $this->response(400, REQUIRED_FIELD, []);
            return;
        }

        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];

            $result = $this->libraryfineservice->getUnpaidFineDetails($studentId, $branchID);

            if (!$result['success']) {
                $this->response(400, $result['message'], []);
                return;
            }

            $this->response(200, $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /**
     * Numeric-filter and pagination validation for getUnpaidLibraryFines.
     */
    private function validateUnpaidFineParams(array $params): ?string
    {
        foreach (['class_id', 'section_id', 'student_id', 'fine_id'] as $field) {
            if (isset($params[$field]) && $params[$field] !== '' && !is_numeric($params[$field])) {
                return ucfirst(str_replace('_', ' ', $field)) . ' must be numeric';
            }
        }

        if (isset($params['page']) && $params['page'] !== '' && (!is_numeric($params['page']) || (int) $params['page'] < 1)) {
            return 'Page must be a positive integer';
        }

        if (isset($params['limit']) && $params['limit'] !== '' && (!is_numeric($params['limit']) || (int) $params['limit'] < 1)) {
            return 'Limit must be a positive integer';
        }

        return null;
    }

    /**
     * Read-only renewal eligibility check for a single book issue.
     */
    public function getRenewalInfo()
    {
        $post_data = $this->validateRequest('POST');
        $params = (array) ($post_data['arg'] ?? []);
        if (empty($params)) {
            return;
        }
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $bookIssueId = (int) ($params['book_issues_id']);
            $memberId = (int) ($params['member_id']);
            $result = $this->libraryrenewalservice->getRenewalInfo($bookIssueId, $memberId, $branchID);

            if (!$result['success']) {
                $this->response(400, $result['message'], []);
                return;
            }

            $this->response(200, $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /**
     * Renew a single book issue's due date.
     */
    public function renewBook()
    {
        $post_data = $this->validateRequest('POST');
        $params = (array) ($post_data['arg'] ?? []);
        if (empty($params)) {
            return;
        }

        try {
            $jwtData = $this->getJwtData();
            $staffID = $jwtData['ID'];
            $branchID = $jwtData['branchID'];
            $bookIssueId = (int) ($params['book_issues_id'] ?? 0);
            $memberId = (int) ($params['member_id'] ?? 0);
            $renewDate = $params['new_date'] ?? '';
            $result = $this->libraryrenewalservice->renewBook($bookIssueId, $memberId, $branchID, $staffID, $renewDate);

            if (!$result['success']) {
                $this->response(400, $result['message'], []);
                return;
            }

            $this->sendRenewalNotification($branchID, $memberId, $result['data']);

            $this->response(200, $result['message'], $result['data']);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    private function sendRenewalNotification(int $branchID, int $memberId, array $resultData): void
    {
        $branchName = $this->BranchModel->getBranchDetails($branchID);
        $student_token = $this->NotificationModel->getpushNotificationStudentAndNameById($branchID, $memberId, false);
        if (empty($student_token)) {
            return;
        }

        $title = "Library Book Renewed";
        $studentName = $student_token[0]['full_name'];
        $newDueDate = $resultData['new_due_date'];
        $message = "Dear Parents,\n\n";
        $message .= "This is to inform you that your student, $studentName, has renewed a library book. ";
        $message .= "The new due date is $newDueDate.\n\n";
        $message .= "Thank you.\n\nSincerely,\n";
        $message .= $branchName[0]['branch_name'] ? "Library Department of " . $branchName[0]['branch_name'] : "Library";
        $this->sendLibraryAlerts($branchID, $memberId, (string) $student_token[0]['device_token'], $title, $message);
    }

    /**
     * Push to the student's device (when the app is installed) and WhatsApp
     * to the parent (when the branch has the add-on).
     */
    private function sendLibraryAlerts(int $branchID, int $studentID, string $deviceToken, string $title, string $message): void
    {
        if (trim($deviceToken) !== '') {
            $this->load->library('PushNotificationQueue');
            $this->pushnotificationqueue->dispatch($branchID, $title, $message, 'NoticeBoard', ['type' => 'tokens', 'tokens' => [$deviceToken]], ['module' => 'library']);
        }
        $this->load->library('WhatsAppNotificationQueue');
        $this->whatsappnotificationqueue->dispatch($branchID, 'library', $title, $message, ['type' => 'student_ids', 'ids' => [$studentID]], ['module' => 'library']);
    }

    /**
     * Map the request's fine selection onto a LibraryFineService collection
     * type. Prefers the explicit `collection_type`; falls back to the
     * legacy `fine` boolean so existing clients keep working unchanged.
     */
    private function resolveCollectionType(array $params): string
    {
        if (!empty($params['collection_type'])) {
            return strtoupper((string) $params['collection_type']);
        }

        return !empty($params['fine'])
            ? LibraryFineService::COLLECTION_FINE_PAID
            : LibraryFineService::COLLECTION_NO_FINE;
    }

    private function sendBookReturnNotification(int $branchID, int $studentID, int $totalBooks, array $resultData): void
    {
        $branchName = $this->BranchModel->getBranchDetails($branchID);
        $student_token = $this->NotificationModel->getpushNotificationStudentAndNameById($branchID, $studentID, false);
        if (empty($student_token) || count($student_token) === 0) {
            return;
        }

        $title = "Book Returned";
        $studentName = $student_token[0]['full_name'];
        $returnDate = date('Y-m-d');
        $message = "Dear Parents,\n\n";
        $message .= "This is to inform you that your student, $studentName, has returned $totalBooks books to the library on $returnDate. ";
        if ($resultData['collection_type'] === LibraryFineService::COLLECTION_FINE_PAID) {
            $fineAmount = $resultData['paid_amount'];
            $receiptNumber = $resultData['receipt_no'];
            $message .= "Additionally, a fine of $fineAmount has been imposed for late return. ";
            $message .= "The receipt number for the fine payment is $receiptNumber.\n\n";
        } elseif ($resultData['collection_type'] === LibraryFineService::COLLECTION_FINE_PAY_LATER) {
            $dueAmount = $resultData['due_amount'];
            $message .= "Additionally, a fine of $dueAmount has been imposed for late return and is due to be paid. ";
        }

        $message .= "Thank you.\n\nSincerely,\n";
        $message .= $branchName[0]['branch_name'] ? "Library Department of " . $branchName[0]['branch_name'] : "Library";
        $this->sendLibraryAlerts($branchID, $studentID, (string) $student_token[0]['device_token'], $title, $message);
    }

    public function searchStudentandBook()
    {
        $params = $this->validateRequest('GET');
        $page = $params['page'] ?? $this->input->get('page');
        $perPage = $params['per_page'] ?? $this->input->get('per_page');
        $sectionID = $params['section_id'] ?? $this->input->get('section_id');
        $classID = $params['class_id'] ?? $this->input->get('class_id');
        $start_date = $params['start_date'] ?? $this->input->get('start_date');
        $end_date = $params['end_date'] ?? $this->input->get('end_date');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $totalRows = $this->LibraryModel->getTotalRowsofStudentwithBook($branchID, $classID, $sectionID, $start_date, $end_date);
            if ($totalRows > $perPage) {
                $totalPages = ceil($totalRows / $perPage);
            } else {
                $totalPages = 1;
            }

            if ($totalRows == 0) {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            } else {
                if ($page <= 0 || $page > $totalPages) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => INVALID_PAGE_NUMBER);
                } else {
                    $offset = ($page - 1) * $perPage;
                    if ($data = $this->LibraryModel->libraryBooklistofStudent($branchID, $offset, $perPage, $classID, $sectionID, $start_date, $end_date)) {
                        foreach ($data as &$book) {
                            $returnDate = strtotime($book['return_date']);
                            $currentDate = time();

                            if ($returnDate < $currentDate) {
                                $daysLate = floor(($currentDate - $returnDate) / (60 * 60 * 24));
                                $fineAmount = floatval($book['fine_amount']);
                                $totalFine = $fineAmount * $daysLate;
                                $book['day_late'] = $daysLate;
                                $book['totalfine'] = $totalFine;
                            } else {
                                $book['day_late'] = "0";
                                $book['totalfine'] = "0";
                            }
                        }

                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                            'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                        );
                    } else {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => NO_DATA_FOUND
                        );
                    }
                }
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function notissuedBooklistbyID()
    {
        $params = $this->validateRequest('POST');
        $studentID = $params['id'] ?? null;
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($bookid = $this->LibraryModel->issuedbooklistID($studentID, $branchID)) {
                $issued_Book = array();
                foreach ($bookid as $val) {
                    array_push($issued_Book, $val['book_id']);
                }
                if ($notIssuedBooks = $this->LibraryModel->notissuedbooklist($issued_Book, $branchID)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $notIssuedBooks,
                        "msg" => "Not Issued book list"
                    );
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "no books left");
                }
            } else {
                if ($data = $this->LibraryModel->allbooklist($studentID, $branchID)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                        "msg" => "Issued book list"
                    );
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => PLEASE_TRY_AGAIN);
                }
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function issuedBookList()
    {
        $params = $this->validateRequest('GET');
        $studentID = $params['id'] ?? $this->input->get('id');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->LibraryModel->issuedbooklist($studentID, $branchID)) {
                foreach ($data as &$book) {
                    $returnDate = strtotime($book['return_date']);
                    $currentDate = time();
                    if ($returnDate < $currentDate) {
                        $daysLate = floor(($currentDate - $returnDate) / (60 * 60 * 24));
                        $fineAmount = floatval($book['fine_amount']);
                        $totalFine = $fineAmount * $daysLate;
                        $book['day_late'] = $daysLate;
                        $book['totalfine'] = $totalFine;
                    } else {
                        $book['day_late'] = "0";
                        $book['totalfine'] = "0";
                    }
                }
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                    "msg" => "Issued book list"
                );
            } else {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => [], "msg" => "No Books Assigned");
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function yeardropdownforLibrary()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->LibraryModel->fetchyeardropdown($branchID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data,);
            } else {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function monthdropdownforLibrary()
    {
        $params = $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->LibraryModel->fetchmonthdropdown($params['year'], $branchID)) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data,);
            } else {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function studentMemberId()
    {
        $params = $this->validateRequest('GET');
        $barcode = $params['barcode'] ?? $this->input->get('barcode');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->LibraryModel->libraryIDbyBarcode($barcode, $branchID)) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data
                );
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    'msg' => NO_DATA_FOUND
                );
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    /*------------------------------------------TESTED OK START bookSearchByBarCode---------------------------------------------**/
    public function bookSearchByBarCode()
    {
        $params = $this->validateRequest('GET');
        $barcode = $params['barcode'] ?? $this->input->get('barcode');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->LibraryModel->bookbyBarcode($barcode, $branchID)) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data
                );
            } else {
                $arr = array(
                    'Status' => "Failed",
                    'data' => [],
                    'msg' => NO_DATA_FOUND
                );
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function memberDropdown()
    {
        $params = $this->validateRequest('GET');
        $arr = [];
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $class_id = $params['class'] ?? $this->input->get("class");
            $section_id = $params['section'] ?? $this->input->get("section");
            if ($student_data = $this->LibraryModel->memberDropdown($branchID, $class_id, $section_id)) {
                http_response_code('200');
                echo json_encode($student_data);
                return;
            } else {
                http_response_code('400');
                $arr = array('Status' => "Failed", "data" => []);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
