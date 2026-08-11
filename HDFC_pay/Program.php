<?php
namespace mYnameSpace;
date_default_timezone_set('UTC');
use Juspay\RequestOptions;
require realpath(__DIR__ .  '/vendor/autoload.php'); # Required while running it as standalone, not required while integrating into existing project
use Juspay\Exception\JuspayException;
use Juspay\JuspayEnvironment;
use Juspay\Model\JuspayJWT;
use Juspay\Model\Order;
use Juspay\Model\OrderSession;
include_once('config/database.php');
 
class PHPKit {

    public $orderId;

    private $config;

    public function __construct($orderId, $config) {
        $this->orderId = $orderId;
        $this->config = $config;
    }

    // block:start:order-status-function
    public function orderStatus() {
       
       try {
           
        $params = array();
        $params ['order_id'] = $this->orderId;
        $requestOption = new RequestOptions();
        $requestOption->withCustomerId("testing-customer-one");
        $order = Order::status($params, $requestOption);
        $orderJson= json_encode($order);
        

         try {
             
            $db = new \DatabaseConn();
            $connection = $db->connect();
            if (!$connection) {
                throw new Exception("Database connection failed");
            }
            $connection->beginTransaction();
            $sql = "SELECT * FROM before_paymentgateway WHERE order_id=? AND recipt_genrated=?";
            $stmt = $connection->prepare($sql);
            
            if ($stmt->execute([$this->orderId,'NO'])) {
                $num_rows = $stmt->rowCount();
                if($num_rows==1)
                {
               
                $rows = $stmt->fetchAll(); 
                $before_amount=$rows[0]['order_amount'];
                $student_id=$rows[0]['student_id'];
                $academy_session_id=$rows[0]['session_id'];
                $branch_id=$rows[0]['branch_id'];
                $total_fine=$rows[0]['total_fine'];
                $fine_details=$rows[0]['fine_details'];   
                $after_amount= $order['amount'];
                $after_order_id= $order['order_id'];
                $status= $order['status'];
                $fees_data= json_decode($rows[0]['order_data'],true);
               if($after_order_id==$this->orderId && $before_amount==$after_amount && $status=='CHARGED')
               {
                        $sql = "INSERT INTO hdfc_trans (trans_logs,order_id) VALUES (?,?)";
                        $stmt1 = $connection->prepare($sql);
                        $stmt1->execute([$orderJson,$this->orderId]);

                        
                        $stmt2 = $connection->prepare("SELECT * FROM fee_receipt_info WHERE fk_branchID=?");
                        $stmt2->execute([$branch_id]);
                        $num_rows2 = $stmt2->rowCount();
                        if($num_rows2==1)
                        {
                             $receipt_info = $stmt2->fetchAll(); 
                             $prefix = $receipt_info[0]['receipt_prefix'];
                             $start_number = $receipt_info[0]['recipt_start_number'];
             
                                $stmt3 = $connection->prepare("SELECT receipt_no FROM fee_receipt WHERE fk_branchID = ? ORDER BY id DESC LIMIT 1");
                                $stmt3->execute([$branch_id]);
                                $num_rows3 = $stmt3->rowCount();
                                if($num_rows3>0)
                                {
                                    $data= $stmt3->fetchAll();
                                    $previous_receipt_no =  $data[0]['receipt_no'];
                                    preg_match('/([A-Za-z]+)([0-9]+)/', $previous_receipt_no, $matches);
                                    $numberPart = $matches[2];
                                    $newNumberPart = intval($numberPart) + 1;
                                    $numDigits = strlen($numberPart);
                                    $formattedNumberPart = sprintf('%0' . $numDigits . 'd', $newNumberPart);
                                    $receipt_no = $prefix . $formattedNumberPart;
                                }else{
                                     $receipt_no = $prefix . $start_number;
                                }
                                $today = date('Y-m-d');              
                                $stmt4 = $connection->prepare("INSERT INTO fee_receipt (receipt_no,Fees_info,fees_discount,due_amount,receipt_amount,total_payable_amount,receipt_date,fk_student_id,fk_branchID,receipt_type,payment_mode,recived_by,role_type,payment_status,academy_session_id,fk_emi_id,total_fine,fine_details) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                                $success= $stmt4->execute(["$receipt_no",'fess master payment','0','0',"$after_amount","$after_amount","$today", "$student_id","$branch_id",'Fees_master','online',"$branch_id",'Parent','paid',"$academy_session_id",'0',"$total_fine","$fine_details"]);
                                if ($success) {
                                   $fees_recipt_id = $connection->lastInsertId();
                                  // echo "Inserted successfully. Last ID: " . $lastInsertId;
                                  $all_collect = false;

                            foreach ($fees_data as $key => $fees_masterData) {
                                if ($fees_masterData['fess_type'] == 'fess') {
                                    // Prepare insert for student_fees_master
                                    $stmt = $connection->prepare("
                                        INSERT INTO student_fees_master (
                                            student_id,
                                            fee_session_group_id,
                                            academy_session_id,
                                            fee_collect_for,
                                            late_fine,
                                            amount,
                                            fess_collect_date,
                                            fk_receipt_id
                                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                                    ");

                                    $success = $stmt->execute([
                                        $student_id,
                                        $fees_masterData['id'],
                                        $fees_masterData['session_id'],
                                        $fees_masterData['next_due_date'],
                                        $fees_masterData['late_fine'],
                                        $fees_masterData['due_amount'],
                                        date('Y-m-d'),
                                        $fees_recipt_id
                                    ]);

                                    if ($success) {
                                        $all_collect = true;
                                    }

                                } else {
                                    $stmt = $connection->prepare("
                                        INSERT INTO student_trasport_fees_master (
                                            fk_student_id,
                                            academy_session_id,
                                            fee_collect_for,
                                            amount,
                                            late_fine,
                                            fess_collect_date,
                                            fk_receipt_id,
                                            payment_status
                                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                                    ");

                                    $success = $stmt->execute([
                                        $student_id,
                                        $fees_masterData['session_id'],
                                        $fees_masterData['next_due_date'],
                                        $fees_masterData['due_amount'],
                                        $fees_masterData['late_fine'],
                                        date('Y-m-d'),
                                        $fees_recipt_id,
                                        'Paid'
                                    ]);

                                    if ($success) {
                                        $all_collect = true;
                                    }
                                }
                               }

                                 if ($all_collect) {

                                        $str_result = '0123456789';
                                        $random_str = substr(str_shuffle($str_result), 0, 8);
                                         $stmt10 = $connection->prepare("SELECT * FROM settings WHERE fk_branchID = ?");
                                         $stmt10->execute([$branch_id]);
                                         $num_rows10 = $stmt10->rowCount();
                                         if($num_rows10>0)
                                            {
                                                $receipt_info =  $stmt10->fetchAll();
                                                 $transaction_id=  $receipt_info[0]['trans_id_prefix'] . '/' . $random_str . '/' . date('d-m-Y');
                                            }
                                            $stmt = $connection->prepare("
                                                INSERT INTO transactions (
                                                    transaction_id,
                                                    transaction_amount,
                                                    transaction_date,
                                                    trans_type,
                                                    type,
                                                    fk_branchID
                                                ) VALUES (?, ?, ?, ?, ?, ?)
                                            ");

                                    $stmt->execute([
                                        $transaction_id,
                                        $after_amount,
                                        date('Y-m-d H:i:s'),
                                        'Credit',
                                        'Parent',
                                        $branch_id
                                    ]);
                                    $fk_transaction_id = $connection->lastInsertId();
                                    $stmt2 = $connection->prepare("
                                        INSERT INTO transaction_fee_collection (
                                            fk_transaction_id,
                                            receipt_id,
                                            student_id,
                                            employee_id
                                        ) VALUES (?, ?, ?, ?)
                                    ");

                                    $stmt2->execute([
                                        $fk_transaction_id,
                                        $fees_recipt_id,
                                        $student_id,
                                        $branch_id
                                    ]);
                                    /*---------UPDATE THE STATUS--------------------------*/    
                                    $stmt11 = $connection->prepare("UPDATE before_paymentgateway SET recipt_genrated = ? WHERE order_id = ?");
                                    $stmt11->execute(['YES', $this->orderId]);
                                    $connection->commit();
                                    return $order;

                                } else {
                                    // If fees weren't collected successfully
                                    $connection->rollBack();
                                    return false;
                                }

                               }
                        }
                        

                }else{
                   // echo 333333333333; exit;
                      $connection->rollBack();
                     return array(
                        'status'=>'Failed'
                     );
                }
            
               }else{
                      $connection->rollBack();
                     return array(
                        'status'=>'Failed'
                     );
               }


              

            } else {
                throw new Exception("Failed to execute query");
            }



           
        } catch (Exception $e) {
           // echo 11111; exit;
            http_response_code(500);
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        
    



       // print_r($order);
      //   echo json_encode($order);
       // echo "id: ". $order->orderId . PHP_EOL;
      //  echo "amount: ". $order->amount;
       // echo "status: " . $order->status . PHP_EOL;
       // echo "order env" . getenv("ORDER_ID") . PHP_EOL;
       } catch ( JuspayException $e ) {
          
          //  echo "error code" . $e->getHttpResponseCode() . PHP_EOL;
           // echo "error message: " . $e->getErrorMessage() . PHP_EOL;
           // echo "error code" . $e->getErrorCode() . PHP_EOL;
        }
    }
    // block:end:order-status-function
    
    // block:start:session-function
    public function session() {
        try {
            $params = array();
            $params['amount'] = 1;
            $params['order_id'] = $this->orderId;
            $params["merchant_id"] = $this->config["MERCHANT_ID"]; # Add merchant id
            $params['customer_id'] = "testing-customer-one";
            $params['payment_page_client_id'] = $this->config["MERCHANT_ID"];
            $params['action'] = "paymentPage";
            $params['return_url'] = "http://0.0.0.0:5000/handleResponse";
            $requestOption = new RequestOptions();
            $requestOption->withCustomerId("testing-customer-one");
            $session = OrderSession::create($params, $requestOption);
          //  echo "id: " . $session->id . PHP_EOL;
           // echo "order id: ". $session->orderId . PHP_EOL;
           // echo "status" . $session->status . PHP_EOL;
           // echo "payment link: " . $session->paymentLinks["web"] . PHP_EOL;
           // echo "sdk payload" . json_encode($session->sdkPayload) . PHP_EOL;
        } catch ( JuspayException $e ) {
           // echo "error code" . $e->getHttpResponseCode() . PHP_EOL;
           // echo "error message: " . $e->getErrorMessage() . PHP_EOL;
           // echo "error code" . $e->getErrorCode() . PHP_EOL;
        }
    }
    // block:end:session-function
}


$config = file_get_contents("config.json");
$config = json_decode($config, true);
$privateKey = array_key_exists("PRIVATE_KEY", $config) ? $config["PRIVATE_KEY"] : file_get_contents($config["PRIVATE_KEY_PATH"]);
$publicKey =  array_key_exists("PUBLIC_KEY", $config) ? $config["PUBLIC_KEY"] : file_get_contents($config["PUBLIC_KEY_PATH"]);

if ($privateKey == false || $publicKey == false) {
    if ($privateKey == false) {
        throw new Exception ("private key file not found");
    }
    throw new Exception ("public key file not found");
}

JuspayEnvironment::init()
->withBaseUrl("https://smartgateway.hdfcbank.com")
->withMerchantId($config["MERCHANT_ID"])
->withJuspayJWT(new JuspayJWT($config["KEY_UUID"], $publicKey, $privateKey)); #Add key id

$orderId = uniqid();

//echo "order id: " . $orderId . PHP_EOL;

//$phpKit = new PHPKit($orderId, $config);

//echo "Executing Session" . PHP_EOL;
//$phpKit->session();
//echo "Executing Order Status:" . PHP_EOL;
//$phpKit->orderStatus();
