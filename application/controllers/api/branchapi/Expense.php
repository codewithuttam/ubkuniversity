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
 
class Expense extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('IncomeExpense_model');
        $this->load->model('Common_model');
        $this->load->model('FeesCollection_model');
        $this->load->helper('main_helper');
    }

    public function addexpensehead()
    {
        $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            } else {
                $header= $this->input->request_headers();
                $params   = $this->input->post();
                if (empty($params['expensehead'])) {
                    $arr = array('Status' => "failed",'data' => [],"msg" => "please entered all required field");
                }else{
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
                        $data = array(
                            'exp_category' => $params['expensehead'],
                            'description' => $params['description'],
                            'fk_branchID' =>$branchID
                        );
                        if ($data = $this->Common_model->data_insert('expense_head', $data)) {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => array(
                                    'inserted_id' => $data,
                                    'exp_category' => $params['expensehead'],
                                    'description' => $params['description'],
                                    'fk_branchID' =>$branchID
                                ),
                                "msg" => "Expense head added Successfully"
                            );
                        } else {
                            http_response_code('404');
                            $arr = array('Status' => "Failed",'data' => [],"msg" => "No data found");
                        }
                    }
                    catch (Exception $e)
                    {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
                }
                echo json_encode($arr);
            }
    }

    public function editexpensehead()
    { 
        $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            } else {
                $header= $this->input->request_headers();
                $params   = $this->input->post();
                if (empty($params['expensehead'])) {
                    $arr = array('Status' => "failed",'data' => [],"msg" => "please entered all required field");
                }else{
                    try{
                        $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                        if($jwtData['role'] == 'school')
                        {
                            $branchID = $jwtData['ID'];
                        }else{
                            $staffID = $jwtData['ID'];
                            $branchID = $jwtData['branchID'];
                        }
                        $data = array(
                            'exp_category' => $params['expensehead'],
                            'description' => $params['description'],
                        );
                        if($data = $this->Common_model->data_update('expense_head',$data,array('id'=>$params['id']))){
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => [array(
                                    'exp_category' => $params['expensehead'],
                                    'description' => $params['description'],
                                    'fk_branchID' =>$branchID
                                )],
                                "msg" => "Expense head updated Successfully"
                            );
                        } else {
                            $arr = array(
                                'Status' => "Failed",
                                'data' => [],
                                "msg" => "Sorry, please try again"
                            );
                        }
                    }
                    catch (Exception $e)
                    {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
                }
                echo json_encode($arr);
            }
    }

    public function expenseheadDropdown()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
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
                if($data = $this->Common_model->getdropdown('expense_head',$branchID,'id','exp_category'))
                {
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data,);
                } else {
                    $arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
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

        public function expenseheadTableList()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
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
                        if($data = $this->Common_model->fetchfrontofficeAllDdata('expense_head',$branchID))
                            {
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                );
                            } else {
                                $arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
                            }
                            exit;
                    }else{
                        $totalRows = $this->Common_model->getTotalRows('expense_head',$branchID);
                        if($totalRows > $perPage ){
                            $totalPages = ceil($totalRows / $perPage);
                        }else{
                            $totalPages =1;
                        }
                        if ($totalRows == 0) {
                            $arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
                        } else {
                            if ($page <= 0 || $page > $totalPages) {
                                $arr = array(
                                    'Status' => "Failed",
                                    'data' => [],
                                    'msg' => "Invalid page number."
                                );
                            } else {
                                $offset = ($page - 1) * $perPage;
                                if($data = $this->Common_model->fetchfrontofficetable('expense_head',$branchID,$offset,$perPage))
                                {
                                    http_response_code('200');
                                    $arr = array(
                                        'Status' => "Success",
                                        'data' => $data,
                                        'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                                    );
                                } else {
                                    http_response_code('404');
                                    $arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
                                }
                            }
                        }
                    }
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
                    exit;
                }
                echo json_encode($arr);
            }
        }

        public function expenseheadShowdata()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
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
                    if ($data = $this->Common_model->showalldata('expense_head',$id,$branchID))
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

        public function deleteexpensehead($id)
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'DELETE') {
                echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($data = $this->Common_model->data_remove('expense_head',array("id" => $id))){
                        http_response_code('200');
                        //$arr= array('Status'=>"Success",'data'=>$data,"msg"=>"Data deleted Successfully");
                        $arr= new stdClass;
                    }else{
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


    public function addexpense()
    { 
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'POST') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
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
                if (empty($params['expense_head']) || empty($params['name']) || empty($params['date']) || empty($params['amount'])) {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => "please entered all required field"
                    );
                }else{
                    $voucher = voucherNumber($branchID);
                    $invoice = voucherNumber($branchID);
                    $expense_data = array(
                        'exp_head_id' => $params['expense_head'],
                        'name' => $params['name'],
                        'fk_vendor_id' => $params['vendor'],
                        'invoice_no' => $invoice,
                        'voucher_number' => $voucher,
                        'payment_mode' => $params['payment_mode'],
                        'date' => $params['date'],
                        'note' => $params['note'],
                        'amount' => $params['amount'],
                        'documents' => $params['doc'],
                        'fk_branchID' =>$branchID,
                        'is_active' =>'yes'
                    );
                    
                    $receiptID = transactionreceiptNumber($branchID);
                    $transactionData = array(
                        'transaction_id' => $receiptID,
                        'transaction_amount' => $params['amount'],
                        'trans_type' => 'Debit',
                        'type' => $jwtData['role'],
                        'fk_branchID' =>$branchID,
                        'transaction_date'=>date('Y-m-d')
                    );
                    if ($data = $this->IncomeExpense_model->addexpense($expense_data,$transactionData)) {
                        $income_data['id'] = $data;
                        http_response_code('200');
                        $arr = array(
                            'Status' => "Success",
                            'data' => $income_data,
                            "msg" => "Expense data added Successfully");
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
    public function editexpense()
    { 
        $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'POST') {
                echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            } else {
                $header= $this->input->request_headers();
                $params   = $this->input->post();
                if (empty($params['expense_head']) || empty($params['name']) || empty($params['date']) || empty($params['amount'])) {
                    $arr = array(
                        'Status' => "Failed",
                        'data' => [],
                        "msg" => "please entered all required field"
                    );
                }else{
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
                        $expensedata = array(
                            'exp_head_id' => $params['expense_head'],
                            'name' => $params['name'],
                            'fk_vendor_id' => $params['vendor'],
                            'payment_mode' => $params['payment_mode'],
                            'date' => $params['date'],
                            'note' => $params['note'],
                            'amount' => $params['amount'],
                            'documents' => $params['doc']
                        );

                        if($image = $this->Common_model->getimagebyID('documents','expenses',array('id'=>$params['id']))){
                            if($image[0]['documents'] != " " || $image[0]['documents'] != NULL){
                                if($params['doc'] != $image[0]['documents']){
                                    $fileToDelete = 'uploads/branch/frontoffice/' . $image[0]['documents'];
                                    if (file_exists($fileToDelete)) {
                                        unlink($fileToDelete);
                                    } 
                                }
                            }
                        }
                        if($this->IncomeExpense_model->edit_expense($expensedata,$params['id'])){
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' =>[$params],
                                "msg" => "Expenses data updated Successfully");
                        } else {
                            http_response_code('404');
                            $arr = array('Status' => "Failed",'data' => [],"msg" => "No data found");
                        }
                    }
                    catch (Exception $e)
                    {
                    http_response_code('401');
                    echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
                    }
                }
                echo json_encode($arr);
            }
        }

        public function expenseTableList()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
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
                        if($data = $this->Common_model->fetchfrontofficeAllDdata('expenses',$branchID))
                            {
                                http_response_code('200');
                                $arr = array(
                                    'Status' => "Success",
                                    'data' => $data,
                                );
                            } else {
                                $arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
                            }
                            exit;
                    }else{
                        $totalRows = $this->Common_model->getTotalRows('expenses',$branchID);
                        if($totalRows > $perPage ){
                            $totalPages = ceil($totalRows / $perPage);
                        }else{
                            $totalPages =1;
                        }
                        if ($totalRows == 0) {
                            $arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
                        } else {
                            if ($page <= 0 || $page > $totalPages) {
                                $arr = array(
                                    'Status' => "Failed",
                                    'data' => [],
                                    'msg' => "Invalid page number."
                                );
                            } else {
                                $offset = ($page - 1) * $perPage;
                                if($data = $this->IncomeExpense_model->fetchExpensetable($branchID,$offset,$perPage))
                                {
                                    http_response_code('200');
                                    $arr = array(
                                        'Status' => "Success",
                                        'data' => $data,
                                        'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                                    );
                                } else {
                                    http_response_code('404');
                                    $arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
                                }
                            }
                        }
                    }
                } catch (Exception $e) {
                    http_response_code(401);
                    echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
                    exit;
                }
                echo json_encode($arr);
            }
        }

        public function expenseShowdata()
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'GET') {
                echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            } else {
                $header= $this->input->request_headers();
                $id =   $all = $this->input->get('id');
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
                    if ($data = $this->Common_model->showalldata('expenses',$id,$branchID))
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

        public function deleteExpense($id)
        {
            $method = $this->input->server('REQUEST_METHOD');
            if ($method != 'DELETE') {
                echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
            } else {
                $header= $this->input->request_headers();
                try
                {    
                    $jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
                    if($data = $this->IncomeExpense_model->deleteExpense($id)){
                        http_response_code('200');
                        $arr= new stdClass;
                    }else{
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
    public function searchexpensebydates()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            $page = $this->input->get('page');
            $perPage = $this->input->get('per_page');
            $from_date = $this->input->get('from_date');
            $to_date = $this->input->get('to_date');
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
                $totalRows = $this->IncomeExpense_model->getTotalRowsofexpense($branchID,$from_date,$to_date);
                if($totalRows > $perPage ){
                    $totalPages = ceil($totalRows / $perPage);
                }else{
                    $totalPages =1;
                }
                if ($totalRows == 0) {
                    $arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
                } else {
                    if ($page <= 0 || $page > $totalPages) {
                        $arr = array(
                            'Status' => "Failed",
                            'data' => [],
                            'msg' => "Invalid page number."
                        );
                    } else {
                        $offset = ($page - 1) * $perPage;
                        if($data = $this->IncomeExpense_model->searchexpensebydate($branchID,$offset,$perPage,$from_date,$to_date))
                        {
                            http_response_code('200');
                            $arr = array(
                                'Status' => "Success",
                                'data' => $data,
                                'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
                            );
                        } else {
                            http_response_code('404');
                            $arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
                        }
                    }
                }
            } catch (Exception $e) {
                http_response_code(401);
                echo json_encode(array('status' => false, 'message' => 'Invalid or expired token.'));
                exit;
            }
            echo json_encode($arr);
        }
    }

    public function expenseVoucherbyID()
    {
        $method = $this->input->server('REQUEST_METHOD');
        if ($method != 'GET') {
            echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
        } else {
            $header= $this->input->request_headers();
            $id =   $all = $this->input->get('id');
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
                if ($data = $this->IncomeExpense_model->getExpenseVoucher($id))
                {    
                    $receipt_info= $this->Common_model->fetch_all_table_new('fee_receipt_info',array('fk_branchID'=>$branchID));
                    $receipt_settings= $this->FeesCollection_model->receipt_settings($branchID);
                    http_response_code('200');
                    $arr = array('Status' => "Success",'data' => $data,'receipt_info'=>$receipt_info,'receipt_settings'=>$receipt_settings);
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
}
?>
