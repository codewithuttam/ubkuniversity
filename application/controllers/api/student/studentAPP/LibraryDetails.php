<?php
    require_once APPPATH . '/libraries/CreatorJwt.php';
    class LibraryDetails extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Student_model');
            $this->load->model('Library_model');
        }

        public function index()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => BAD_REQUEST));
            } else {
                $header= $this->input->request_headers();
                try{
                    $jwtData = $this->objOfJwt->DecodeToken($header['authorization']);    
                    if($jwtData['role'] == 'student')
                    {
                        $studentID = $jwtData['ID'];
                        $branchID = $jwtData['branchID'];
                        if ($data = $this->Library_model->issuedbooklist($studentID,$branchID)) {
                            foreach ($data as &$book) {
                                $returnDate = strtotime($book['return_date']);
                                $currentDate = time();
                                if ($returnDate < $currentDate) {
                                    $daysLate = floor(($currentDate - $returnDate) / (60 * 60 * 24));
                                    $fineAmount = floatval($book['fine_amount']);
                                    $totalFine = $fineAmount * $daysLate;
                                    $book['day_late'] = $daysLate;
                                    $book['totalfine'] = $totalFine;
                                }else{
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
                            $arr = array('Status' => "Success",'data' => [],"msg" => "No Books Assigned");
                        }
                    }else{
                        http_response_code('401');
                        $arr = array('Status' => "Failed", 'data' => [],'msg'=>'Try To unauthorized Access');
                        echo json_encode($arr);exit;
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

