<?php
if(!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
    require_once APPPATH . '/libraries/CreatorJwt.php';
 
    class Gallery extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('GeneralSetting_model');
            $this->load->model('Branch_model');
            $this->load->model('Common_model');
        }

        public function addgallery()
        { 
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $branchID = $jwtData['ID'];
                    }else{
                        $branchID = $jwtData['branchID'];
                    }
                    $params   = $this->input->post();
                    $images   = json_decode($params['image']);
                    if (empty($params['image'] || $params['cat_id']) || !is_array($images)) {
                        $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                    }else{
                        $status = false;
                        foreach($images as $val){
                            $inserteddata = array(
                                'gal_cat_id' => $params['cat_id'],
                                'image' => $val,
                                'fk_branchID' =>$branchID
                            );
                            if ($this->Common_model->data_insert('gallery', $inserteddata)) {
                                $status = true;
                            }else{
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
                            $arr = array('Status' => "Failed",'data' => [],"msg" => "Please try again later");
                        }
                    }
                }
                catch (Exception $e)
                {
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                
                echo json_encode($arr);
            }
            
        }
        public function editgallery()
        { 
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }

                    $params   = json_decode(file_get_contents('php://input'), true);
                    if (empty($params['image'])) {
                        $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                    }else{
                        $inserteddata = array(
                            'image' => $params['image'],
                        );
                        if($image = $this->Common_model->getimagebyID('image','gallery',array('id'=>$params['id']))){
                            if($image[0]['image'] != " " || $image[0]['image'] != null){
                                if($params['image'] != $image[0]['image']){
                                    $fileToDelete = 'uploads/branch/gallery/' . $image[0]['image'];
                                    if (file_exists($fileToDelete)) {
                                        unlink($fileToDelete);
                                    } 
                                }
                            }
                        }
                        if($data = $this->Common_model->data_update('gallery',$inserteddata,array('id'=>$params['id']))){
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
                    }
                    catch (Exception $e)
                    {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
                echo json_encode($arr);
            }
        }

        public function galleryTableList()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $branchID = $jwtData['ID'];
                    }else{
                        $branchID = $jwtData['branchID'];
                    }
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

        public function getgallerycategoryList()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if($data = $this->Common_model->fetch_all_table_new('gallery_category',array("fk_branchID" => $branchID)))
                    {
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $data,
                        );
                    } else {
                        http_response_code('404');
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

        public function getgalleryDatabyID()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                $id = $this->input->get('id');
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if ($data = $this->Common_model->getdatabyID('gallery',array("id" => $id,"fk_branchID" => $branchID)))
                    {    
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,"msg" => "Fees type data");
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],"msg" => "No data found");
                    }
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

        public function deletegallery($id)
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'DELETE') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($image = $this->Common_model->getimagebyID('image','gallery',array('id'=>$id))){
                        if($image[0]['image'] != " " || $image[0]['image'] != null){
                            $fileToDelete = 'uploads/branch/gallery/' . $image[0]['image'];
                            if (file_exists($fileToDelete)) {
                                unlink($fileToDelete);
                            } 
                        }    
                    }
                    if($this->Common_model->data_remove('gallery',array("id" => $id))){
                        http_response_code('200');
                        $arr= new stdClass;
                    }else{
                        http_response_code('500');
                        $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"sorry please try again");
                    }
                }
                catch (Exception $e)
                {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

//------------------------------------------Gallery Category--------------------------------------------//

        public function addgalleryCategory()
        { 
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $params   = $this->input->post();
                    if (empty($params['name'])) {
                        $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                    }else{
                        $inserteddata = array(
                            'gallery_cat_logo' => $params['logo'],
                            'gallery_name' => $params['name'],
                            'fk_branchID' =>$branchID
                        );
                        if ($data = $this->Common_model->data_insert('gallery_category', $inserteddata)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $params,
                                "msg" => "gallery category added Successfully"
                            );
                        } else {
                            http_response_code('404');
                            $arr = array('Status' => "Failed",'data' => [],"msg" => "No data found");
                        }
                    }
                }
                catch (Exception $e)
                {
                http_response_code('401');
                echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                
                echo json_encode($arr);
            }
            
        }
        public function editgallerycategory()
        { 
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    $params   = $this->input->post();
                    if (empty($params['name'])) {
                        $arr = array('Status' => "failed",'data' => [],"msg" => REQUIRED_FIELD);
                    }else{
                        $inserteddata = array(
                            'gallery_cat_logo' => $params['logo'],
                            'gallery_name' => $params['name'],
                        );

                        if($image = $this->Common_model->getimagebyID('gallery_cat_logo','gallery_category',array('id'=>$params['id']))){
                            if($image[0]['gallery_cat_logo'] != " " || $image[0]['gallery_cat_logo'] != null){
                                if($params['logo'] != $image[0]['gallery_cat_logo']){
                                    $fileToDelete = 'uploads/branch/gallery/' . $image[0]['gallery_cat_logo'];
                                    if (file_exists($fileToDelete)) {
                                        unlink($fileToDelete);
                                    } 
                                }
                            }
                        }
                        if($data = $this->Common_model->data_update('gallery_category',$inserteddata,array('id'=>$params['id']))){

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
                    }
                    catch (Exception $e)
                    {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
                echo json_encode($arr);
            }
        }

        public function getGalleryCatDropdown()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if($data = $this->Common_model->commonDropdown('gallery_category',array("fk_branchID" => $branchID),'id as value, gallery_name as label'))
                    {
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,);
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                    }
                }
                catch (Exception $e)
                {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

        public function gallerycategoryTableList()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $all = $this->input->get('all');
                $header= $this->input->request_headers();
                try {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if(isset($all)&&$all=='YES')
                    {
                        if($data = $this->Common_model->fetch_all_table_new('gallery_category',array("fk_branchID" => $branchID)))
                            {
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                );
                            } else {
                                $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                            }
                            exit;
                    }else{
                        $totalRows = $this->Common_model->fetch_all_table_RowCount('gallery_category',array("fk_branchID" => $branchID));
                        if($totalRows > $perPage ){
                            $totalPages = ceil($totalRows / $perPage);
                        }else{
                            $totalPages =1;
                        }
                        if ($totalRows == 0) {
                            $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                        } else {
                            if ($page <= 0 || $page > $totalPages) {
                                $arr = array(
                                    'Status' => "Failed",
                                    'data' => [],
                                    'msg' => INVALID_PAGE_NUMBER
                                );
                            } else {
                                $offset = ($page - 1) * $perPage;
                                if($data = $this->Common_model->fetch_all_table_Pagination('gallery_category',array("fk_branchID" => $branchID),$perPage,$offset))
                                {
                                    http_response_code('200');
                                    $arr = array(
                                        'Status' => "Success",
                                        'data' => $data,
                                        'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                                    );
                                } else {
                                    http_response_code('404');
                                    $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
                                }
                            }
                        }
                    }
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => INVALID_TOKEN));
                    exit;
                }
                echo json_encode($arr);
            }
        }

        public function getGallerycatDatabyID()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                $id = $this->input->get('id');
                try{    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($jwtData['role'] == 'school')
                    {
                        $staffID = '';
                        $branchID = $jwtData['ID'];
                    }else{
                        $staffID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                    }
                    if ($data = $this->Common_model->getdatabyID('gallery_category',array("id" => $id,"fk_branchID" => $branchID)))
                    {    
                        http_response_code('200');
                        $arr = array('Status' => "Success",'data' => $data,"msg" => "Fees type data");
                    } else {
                        $arr = array('Status' => "Failed",'data' => [],"msg" => "No data found");
                    }
                }
                catch (Exception $e){
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

        public function deletegalleryCategory($id)
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'DELETE') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($image = $this->Common_model->getimagebyID('gallery_cat_logo','gallery_category',array('id'=>$id))){
                        if($image[0]['gallery_cat_logo'] != " " || $image[0]['gallery_cat_logo'] != null){
                            $fileToDelete = 'uploads/branch/gallery/' . $image[0]['gallery_cat_logo'];
                            if (file_exists($fileToDelete)) {
                                unlink($fileToDelete);
                            } 
                        }
                    }
                    if($data = $this->Common_model->data_remove('gallery_category',array("id" => $id))){
                        http_response_code('200');
                        //$arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Data deleted Successfully");
                        $arr= new stdClass;
                    }else{
                        http_response_code('500');
                        $arr= array('Status'=>"Failed",'data'=>[],"msg"=>"sorry please try again");
                    }
                }
                catch (Exception $e)
                {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                }
                echo json_encode($arr);
            }
        }

        public function upload_galleryimage()
        { 
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                if($_FILES['file']['name']!='')
                {
                    if(!is_dir('uploads/branch/gallery/')) {
                        mkdir('uploads/branch/gallery/',0777);
                    }
                    $time=time();
                    $config['upload_path'] = 'uploads/branch/gallery/';
                    $config['file_name'] = $time.$_FILES['file']['name'];
                    $uploadfile = $config['file_name'];
                    $config['allowed_types'] = 'gif|jpg|png|bmp|jpeg';
                    $config['image_library'] = 'gd2';
                    $config['overwrite'] = TRUE;
                    $config['encrypt_name'] = FALSE;
                    $config['remove_spaces'] = FALSE;

                    $this->load->library('upload',$config);

                    if ( ! is_dir($config['upload_path']) ) die("THE UPLOAD DIRECTORY DOES NOT EXIST"); 
                    if ( ! $this->upload->do_upload('file'))
                    {
                        echo 'error';
                    } else {
                        $this->upload->initialize($config);
                        $source_image=realpath('uploads/branch/gallery/'.$uploadfile);
                        $config['image_library']   = 'gd2';
                        $config['source_image']    = $source_image;
                        $config['create_thumb']    = TRUE;
                        $config['maintain_ratio']  = FALSE;
                        $config['new_image']       =    'uploads/branch/gallery/'.$time.$_FILES['file']['name'];
                        $config['thumb_marker']    = '';
                    }
                    $arr = array(
                        'Status' => "Success",
                        'data' => $uploadfile,
                        "msg" => "photo added successfully"
                    );
                }else{
                    $arr = array(
                        'Status' => "Success",
                        'data' => [],
                        "msg" => "something is wrong"
                    );
                }
                echo json_encode($arr);
            }
        }
    }


