<?php
require_once APPPATH . '/libraries/CreatorJwt.php';

class Gallerylist extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('GalleryModel');
        $this->load->model('CommonModel');
    }

    public function galleryCategoryTableList()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            if ($data = $this->CommonModel->fetch_all_table_new('gallery_category', array("fk_branchID" => $branchID))) {
                $this->response(200, "Success", $data);
            } else {
                $this->response(400, "Failed", []);
            }
        } catch (Exception $e) {
            $this->response($e->getMessage(), 401);
        }
    }
    public function galleryTableList()
    { {
            $this->validateRequest('GET');
            try {
                $jwtData = $this->getJwtData();
                $branchID = $jwtData['branchID'];
                $catID = $this->input->get('cat_id');
                if ($data = $this->CommonModel->fetch_all_table_new('gallery', array("fk_branchID" => $branchID, "gal_cat_id" => $catID))) {
                    $this->response(200, "Success", $data);
                } else {
                    $this->response(400, NO_DATA_FOUND, []);
                }
            } catch (Exception $e) {
                $this->response($e->getMessage(), 401);
            }
        }
    }
}
