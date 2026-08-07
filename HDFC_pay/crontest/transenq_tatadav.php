<?php
session_start();
include_once('config/database.php');
require_once 'Authentication.php';

// Cron job configuration - 30 minutes


// Log start time for monitoring

// echo "Cron job started at: " . date('Y-m-d H:i:s') . "\n";
/*
 client_code: 'TATAD',
            aes_iv: 'PYIw7Mv1NZjL48gdenCrM2Gr2S75m56lXn07e12FEacKb0+z/ugu55KFGawBbRvN',
            aes_key: '9vSG5YP6l9sJMq4vk2JrJ6NbMvPw9MaXTxzzxD4hIOM=',


*/

try {
    // Create database connection instance
    $database = new DatabaseConn();
    $connection = $database->connect();

    $decText = '';
    $encData = null;
    $clientCode = 'TATAD';
    $authKey = '9vSG5YP6l9sJMq4vk2JrJ6NbMvPw9MaXTxzzxD4hIOM=';
    $authIV = '9vSG5YP6l9sJMq4vk2JrJ6NbMvPw9MaXTxzzxD4hIOM';
    $branch_id = 22;

    if ($connection) {
        // Remove LIMIT for cron job to process all records
        $stmt2 = $connection->prepare("SELECT * FROM fee_receipt_info WHERE fk_branchID=?");
        $stmt2->execute([$branch_id]);
        $num_rows2 = $stmt2->rowCount();
        if ($num_rows2 == 1) {
            $receipt_info = $stmt2->fetchAll();
            $prefix = $receipt_info[0]['receipt_prefix'];
            $start_number = $receipt_info[0]['recipt_start_number'];
            $stmt3 = $connection->prepare("SELECT receipt_no FROM fee_receipt WHERE fk_branchID = ? ORDER BY id DESC LIMIT 1");
            $stmt3->execute([$branch_id]);
            $num_rows3 = $stmt3->rowCount();
            if ($num_rows3 > 0) {
                $data = $stmt3->fetchAll();
                $previous_receipt_no =  $data[0]['receipt_no'];
                preg_match('/([A-Za-z]+)([0-9]+)/', $previous_receipt_no, $matches);
                $numberPart = $matches[2];
                $newNumberPart = intval($numberPart) + 1;
                $numDigits = strlen($numberPart);
                $formattedNumberPart = sprintf('%0' . $numDigits . 'd', $newNumberPart);
                $receipt_no = $prefix . $formattedNumberPart;
            } else {
                $receipt_no = $prefix . $start_number;
            }
        }
        $sql = "SELECT * FROM before_paymentgateway WHERE recipt_genrated=? AND created_at >= DATE_SUB(NOW(), INTERVAL 45 DAY) AND branch_id=?";
        $stmt2222 = $connection->prepare($sql);

        if ($stmt2222->execute(['NO', $branch_id])) {
            $num_rows = $stmt2222->rowCount();
            echo "Total records to process: $num_rows\n";

            if ($num_rows >= 1) {
                $processed = 0;
                $successful = 0;
                $failed = 0;

                while ($result = $stmt2222->fetch(PDO::FETCH_ASSOC)) {
                    // Show progress every 10 records
                    

                    $before_amount = $result['order_amount'];
                    $clientTxnId = $result['order_id'];
                    $student_id = $result['student_id'];
                    $academy_session_id = $result['session_id'];

                    $encData = "clientCode=" . $clientCode . "&clientTxnId=" . $clientTxnId;
                    $encryptedData = AES256HMACSHA384HEX::encrypt($authKey, $authIV, $encData);
                    $url = 'https://txnenquiry.sabpaisa.in/SPTxtnEnquiry/getTxnStatusByClientxnId';
                    $data = array("clientCode" => $clientCode, "statusTransEncData" => $encryptedData);
                    $postdata = json_encode($data);

                    $ch = curl_init($url);
                    curl_setopt($ch, CURLOPT_POST, 1);
                    curl_setopt($ch, CURLOPT_POSTFIELDS, $postdata);
                    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                    curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
                    curl_setopt($ch, CURLOPT_TIMEOUT, 60); // Increased timeout for cron job
                    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);

                    $curl_result = curl_exec($ch);

                    if (curl_error($ch)) {
                        $failed++;
                        echo "CURL Error for order $clientTxnId: " . curl_error($ch) . "\n";
                        curl_close($ch);
                        continue;
                    }

                    curl_close($ch);
                    $response = json_decode($curl_result, true);

                    if ($response && isset($response['statusResponseData'])) {
                        try {
                            $enc_response = $response['statusResponseData'];
                            $decText = AES256HMACSHA384HEX::decrypt($authKey, $authIV, $enc_response);
                            parse_str($decText, $api_result);

                            if ($api_result['status'] == 'SUCCESS' && $api_result['amount'] == $before_amount) {
                                echo "<pre>";
                                print_r($api_result);
                                
                                // Start database transaction for this successful payment
                                    $transDate = date("Y-m-d", strtotime($api_result['transDate']));
                                    $fees_data = json_decode($result['order_data'], true); // fetch the before payment fees details data
                                    $recipt_amount = $api_result['amount'];
                                    $sabpaisaTxnId = $api_result['sabpaisaTxnId'];
                                    
                                    // // Generate receipt number
                                     //$receipt_no = 'IPM' . time() . rand(100, 999);
                                    
                                    $stmt4 = $connection->prepare("INSERT INTO fee_receipt (receipt_no,Fees_info,fees_discount,due_amount,receipt_amount,total_payable_amount,receipt_date,fk_student_id,fk_branchID,receipt_type,payment_mode,recived_by,role_type,payment_status,academy_session_id,fk_emi_id,TxnId) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)");
                                    $success = $stmt4->execute([$receipt_no, 'fess master payment', '0', '0', $recipt_amount, $recipt_amount, $transDate, $student_id, $branch_id, 'Fees_master', 'online', $branch_id, 'Parent', 'paid', $academy_session_id, '0', $sabpaisaTxnId]);
                                    
                                    if ($success) {
                                        $fees_recipt_id = $connection->lastInsertId();
                                        $all_collect = false;
                                            foreach ($fees_data as $key => $fees_masterData) {
                                                if ($fees_masterData['fess_type'] == 'fess') {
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
                                                        $transDate,
                                                        $fees_recipt_id
                                                    ]);

                                                    if ($success) {

                                                        echo 'student_fees_master inserted successfully======='.$clientTxnId."<br>";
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
                                            
                                            $transaction_id = 'TXN' . time() . rand(100, 999); // Default transaction ID
                                            if ($num_rows10 > 0) {
                                                $receipt_info = $stmt10->fetchAll();
                                                $transaction_id = $receipt_info[0]['trans_id_prefix'] . '/' . $random_str . '/' . date('d-m-Y');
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
                                                $recipt_amount,
                                                $api_result['transDate'],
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
                                            $stmt11->execute(['YES', $clientTxnId]);
                                            $successful++;
                                            echo "Successfully processed and saved payment for Order ID: $clientTxnId\n";
                                            
                                        }
                                    }
                                     
                                    
                                
                            } else {
                              //  echo "Payment not successful or amount mismatch for Order ID: $clientTxnId\n";
                            }
                         
                        } catch (Exception $e) {
                          //  echo "Decryption failed for order $clientTxnId: " . $e->getMessage() . "\n";
                        }
                    } else {
                        echo "Invalid response for order $clientTxnId\n";
                    }

                    // Small delay to avoid overwhelming the API

                }

                // Final summary
                

                // echo "\n=== CRON JOB SUMMARY ===\n";
                // echo "Total processed: $processed\n";
                // echo "Successful: $successful\n";
                // echo "Failed: $failed\n";
                // echo "Execution time: $execution_time seconds\n";
                // echo "Completed at: " . date('Y-m-d H:i:s') . "\n";
            }
        }
    }
} catch (Exception $e) {
    echo "Fatal Error: " . $e->getMessage() . "\n";
}
