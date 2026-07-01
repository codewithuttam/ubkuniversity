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

class Gallery extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('GeneralSettingModel');
        $this->load->model('BranchModel');
        $this->load->model('CommonModel');
        $this->load->library('ImageUploadService');
    }

    public function addgallery()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $params   = $params = $this->getJsonBody();
            $images   = json_decode($params['image']);
            if (empty($params['image'] || $params['cat_id']) || !is_array($images)) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                $status = false;
                foreach ($images as $val) {
                    $inserteddata = array(
                        'gal_cat_id' => $params['cat_id'],
                        'image' => $val,
                        'fk_branchID' => $branchID
                    );
                    if ($this->CommonModel->data_insert('gallery', $inserteddata)) {
                        $status = true;
                    } else {
                        $status = false;
                    }
                }
                if ($status) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $params,
                        "msg" => "gallery added Successfully"
                    );
                } else {
                    http_response_code('404');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "Please try again later");
                }
            }
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }

        echo json_encode($arr);
    }
    public function editgallery()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();

            $params = method_exists($this, 'getJsonBody') ? $this->getJsonBody() : json_decode(file_get_contents('php://input'), true);
            if (empty($params['image'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                $inserteddata = array(
                    'image' => $params['image'],
                );
                if ($image = $this->CommonModel->getimagebyID('image', 'gallery', array('id' => $params['id']))) {
                    if ($image[0]['image'] != " " || $image[0]['image'] != null) {
                        if ($params['image'] != $image[0]['image']) {
                            $fileToDelete = 'uploads/branch/gallery/' . $image[0]['image'];
                            if (file_exists($fileToDelete)) {
                                unlink($fileToDelete);
                            }
                        }
                    }
                }
                if ($data = $this->CommonModel->data_update('gallery', $inserteddata, array('id' => $params['id']))) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => [$params],
                        "msg" => "Gallery updated Successfully"
                    );
                } else {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => PLEASE_TRY_AGAIN
                    );
                }
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    public function galleryTableList()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $catID = $this->input->get('cat_id');
            if ($data = $this->CommonModel->fetch_all_table_new('gallery', array("fk_branchID" => $branchID, "gal_cat_id" => $catID))) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                );
            } else {
                http_response_code('404');
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
        echo json_encode($arr);
    }

    public function getgallerycategoryList()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            if ($data = $this->CommonModel->fetch_all_table_new('gallery_category', array("fk_branchID" => $branchID))) {
                http_response_code('200');
                $arr = array(
                    'Status' => "Success",
                    'data' => $data,
                );
            } else {
                http_response_code('404');
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
        echo json_encode($arr);
    }

    public function getgalleryDatabyID()
    {
        $this->validateRequest('GET');
        $id = $this->input->get('id');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            if ($data = $this->CommonModel->getdatabyID('gallery', array("id" => $id, "fk_branchID" => $branchID))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    public function deletegallery($id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($image = $this->CommonModel->getimagebyID('image', 'gallery', array('id' => $id))) {
                if ($image[0]['image'] != " " || $image[0]['image'] != null) {
                    $fileToDelete = 'uploads/branch/gallery/' . $image[0]['image'];
                    if (file_exists($fileToDelete)) {
                        unlink($fileToDelete);
                    }
                }
            }
            if ($this->CommonModel->data_remove('gallery', array("id" => $id))) {
                http_response_code('200');
                $arr = new stdClass;
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    //------------------------------------------Gallery Category--------------------------------------------//

    public function addgalleryCategory()
    {
        $this->validateRequest('POST');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $params   = $params = $this->getJsonBody();
            if (empty($params['name'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                $inserteddata = array(
                    'gallery_cat_logo' => $params['logo'],
                    'gallery_name' => $params['name'],
                    'fk_branchID' => $branchID
                );
                if ($this->CommonModel->data_insert('gallery_category', $inserteddata)) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $params,
                        "msg" => "gallery category added Successfully"
                    );
                } else {
                    http_response_code('404');
                    $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
                }
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function editgallerycategory()
    {
        $this->validateRequest('POST');
        try {
            $this->getJwtData();
            $params   = $params = $this->getJsonBody();
            if (empty($params['name'])) {
                $arr = array('Status' => "failed", 'data' => [], "msg" => REQUIRED_FIELD);
            } else {
                $inserteddata = array(
                    'gallery_cat_logo' => $params['logo'],
                    'gallery_name' => $params['name'],
                );

                if ($image = $this->CommonModel->getimagebyID('gallery_cat_logo', 'gallery_category', array('id' => $params['id']))) {
                    if ($image[0]['gallery_cat_logo'] != " " || $image[0]['gallery_cat_logo'] != null) {
                        if ($params['logo'] != $image[0]['gallery_cat_logo']) {
                            $fileToDelete = 'uploads/branch/gallery/' . $image[0]['gallery_cat_logo'];
                            if (file_exists($fileToDelete)) {
                                unlink($fileToDelete);
                            }
                        }
                    }
                }
                if ($this->CommonModel->data_update('gallery_category', $inserteddata, array('id' => $params['id']))) {
                    $arr = array(
                        'Status' => "Success",
                        'data' => [$params],
                        "msg" => "Gallery category updated Successfully"
                    );
                } else {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => PLEASE_TRY_AGAIN
                    );
                }
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    public function getGalleryCatDropdown()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            if ($data = $this->CommonModel->commonDropdown('gallery_category', array("fk_branchID" => $branchID), 'id as value, gallery_name as label')) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data,);
            } else {
                $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    public function gallerycategoryTableList()
    {
        $this->validateRequest('GET');
        $page = $this->input->get('page');
        $perPage = $this->input->get('per_page');
        $all = $this->input->get('all');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            if (isset($all) && $all == 'YES') {
                if ($data = $this->CommonModel->fetch_all_table_new('gallery_category', array("fk_branchID" => $branchID))) {
                    http_response_code('200');
                    $arr = array(
                        'Status' => "Success",
                        'data' => $data,
                    );
                } else {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                }
                echo json_encode($arr);
                return;
            } else {
                $totalRows = $this->CommonModel->fetch_all_table_RowCount('gallery_category', array("fk_branchID" => $branchID));
                if ($totalRows > $perPage) {
                    $totalPages = ceil($totalRows / $perPage);
                } else {
                    $totalPages = 1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => INVALID_PAGE_NUMBER
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if ($data = $this->CommonModel->fetch_all_table_Pagination('gallery_category', array("fk_branchID" => $branchID), $perPage, $offset)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
                            );
                        } else {
                            http_response_code('404');
                            $arr = array('Status' => "Failed", 'data' => [], 'msg' => NO_DATA_FOUND);
                        }
                    }
                }
            }
        } catch (Exception $e) {
            http_response_code(401);
            echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
            return;
        }
        echo json_encode($arr);
    }

    public function getGallerycatDatabyID()
    {
        $this->validateRequest('GET');
        $id = $this->input->get('id');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            if ($data = $this->CommonModel->getdatabyID('gallery_category', array("id" => $id, "fk_branchID" => $branchID))) {
                http_response_code('200');
                $arr = array('Status' => "Success", 'data' => $data, "msg" => "Fees type data");
            } else {
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "No data found");
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    public function deletegalleryCategory($id)
    {
        $this->validateRequest('DELETE');
        try {
            $this->getJwtData();
            if ($image = $this->CommonModel->getimagebyID('gallery_cat_logo', 'gallery_category', array('id' => $id))) {
                if ($image[0]['gallery_cat_logo'] != " " || $image[0]['gallery_cat_logo'] != null) {
                    $fileToDelete = 'uploads/branch/gallery/' . $image[0]['gallery_cat_logo'];
                    if (file_exists($fileToDelete)) {
                        unlink($fileToDelete);
                    }
                }
            }
            if ($this->CommonModel->data_remove('gallery_category', array("id" => $id))) {
                http_response_code('200');
                $arr = new stdClass;
            } else {
                http_response_code('500');
                $arr = array('Status' => "Failed", 'data' => [], "msg" => "sorry please try again");
            }
        } catch (Exception $e) {
            http_response_code('401');
            echo json_encode(array("status" => false, "message" => $e->getMessage()));
            return;
        }
        echo json_encode($arr);
    }

    public function upload_galleryimage()
    {
        $this->validateRequest('POST');
        $result = array('filename' => '');
        try {
            $jwtData  = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $folderPath = 'school_' . $branchID . '/branch/gallery';
            $result = $this->imageuploadservice->uploadRequestFile($folderPath);
            if (!empty($result['success'])) {
                $this->response(200, 'profile photo', $result['filename']);
            }
            $this->response((int) $result['status_code'], 'Profile picture upload failed: ' . $result['message'], $result['filename']);
        } catch (Exception $e) {
            log_message('error', $e->getMessage());
            $this->response(400, 'Profile picture upload failed: ' . $e->getMessage(), $result['filename']);
        }
    }
}
