<?php
    require_once APPPATH . '/libraries/CreatorJwt.php';
 
    class Gallerylist extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Gallery_model');
            $this->load->model('Common_model');
        }

        public function galleryCategoryTableList()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try
                {
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                        $branchID= $jwtData['branchID'];
                        if($data = $this->Common_model->fetch_all_table_new('gallery_category',array("fk_branchID" => $branchID)))
                        {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                            );
                        } else {
                            http_response_code('200');
                            $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                        }
                    
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
                }
                echo json_encode($arr);
            }
        }
        public function galleryTableList()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));exit;
            } else {
                $header= $this->input->request_headers();
                try
                {
                       $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);
                        $branchID= $jwtData['branchID'];
                        $catID = $this->input->get('cat_id');
                        if($data = $this->Common_model->fetch_all_table_new('gallery',array("fk_branchID" => $branchID,"gal_cat_id" => $catID)))
                        {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                            );
                        } else {
                            http_response_code('404');
                            $arr = array('Status' => "Success",'data' => [],'msg' => NO_DATA_FOUND);
                        }
                    
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
                }
                echo json_encode($arr);
            }
        }
    }

