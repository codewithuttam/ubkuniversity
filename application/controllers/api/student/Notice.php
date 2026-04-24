<?php
    require_once APPPATH . '/libraries/CreatorJwt.php';
 
    class Notice extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Notice_model');
            $this->load->model('Common_model');
            $this->load->model('Homework_model');
        }

        public function noticelist()
        { 
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $page = $this->input->get('page');
                $perPage = $this->input->get('per_page'); 
                $table = 'notice';
                $header= $this->input->request_headers();
                try
                {
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    $branchID = $jwtData['branchID'];
                    $studentID = $jwtData['ID'];
                    $totalRows = $this->Notice_model->getTotalRows($table,$branchID,$studentID); 
                    $totalPages = ceil($totalRows / $perPage);
                    $header= $this->input->request_headers();
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array('Status' => "Failed",'data' => [],'msg' => INVALID_PAGE_NUMBER);
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if($data = $this->Notice_model->fetchnoticelist($table,$branchID,$offset,$perPage,$studentID))
                        {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                            );
                        } else {
                            $arr = array('Status' => "Failed",'data' => [],'msg' => NO_DATA_FOUND);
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
        
    }

