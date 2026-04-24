<?php
    /*
	Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
	© CODE COPY RIGHT: UBK INFOTCH PVT LTD
	® ALL RIGHT RESERVED
	® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
if (!function_exists('feesReciptalert')) {
    function feesReciptalert($type,$msg_type,$student_id,$amount,$receipt_no,$branchID,)
    {
            $dtNow = date('Y-m-d H:i:s');
            $CI =& get_instance();
            $CI->load->model('Common_model');
            $CI->load->model('Notification_model');
         	$student_data = $CI->Notification_model->getpushNotificationStudentAndNameById($branchID, $student_id);
            $title='Payment '.$msg_type;
        	if($msg_type == 'Success'){
            $message = "Dear Parent,\n\nThis is to inform you that a payment of {$amount} has been successfully received for {$student_data[0]['full_name']}. The payment was made using online on {$dtNow}. The receipt number for the transaction is {$receipt_no}.\n\nThank you.\n\nSincerely,\n";
			$message .= $student_data[0]['branch_name'] ? $student_data[0]['branch_name'] : "Principal";
            }else{
            $message = "Dear Parent,\n\nThis is to inform you that a payment of {$amount} has been failed for {$student_data[0]['full_name']}. The payment was made using online on {$dtNow}. The receipt number for the transaction is {$receipt_no}.\n\nThank you.\n\nSincerely,\n";
            }
            $guardian_phone = $student_data[0]['guardian_phone'];
            $student_name = $student_data[0]['full_name'];
            $notification_data = array(
                    "student_id" => $student_id,
                    "fk_branchID" => $branchID,
                    "type" => 'student',
                    "message" => $message,
                    "title" => $title
                );
			$notificationID = $CI->Common_model->data_insert('notification_table', $notification_data);
         
             switch ($type) {
                    case "all":
                        sendSms($message,$guardian_phone,$student_name,$dtNow);
                        sendWhatsapp($branchID,$message,$guardian_phone);
                        $token = $student_data[0]['device_token'];
				    	if ($token != NULL || !empty($token)) {
					   	pushnotificationCommunication($title, $message, $token, 'NoticeBoard', $branchID);
				    	}
                        break;
                
                    case "sms":
                       // echo "sms!";
                        sendSms($message,$guardian_phone,$student_name,$dtNow);
                        $token = $student_data[0]['device_token'];
				    	if ($token != NULL || !empty($token)) {
					   	pushnotificationCommunication($title, $message, $token, 'NoticeBoard', $branchID);
				    	}
                        break;
                
                    case "wp":
                       sendWhatsapp($branchID,$message,$guardian_phone);
                       $token = $student_data[0]['device_token'];
				    	if ($token != NULL || !empty($token)) {
					   	pushnotificationCommunication($title, $message, $token, 'NoticeBoard', $branchID);
				    	}
                        break;
                
                    case "notification":
                        $token = $student_data[0]['device_token'];
				    	if ($token != NULL || !empty($token)) {
					     	pushnotificationCommunication($title, $message, $token, 'NoticeBoard', $branchID);
				    	}
                       
                        break;
					}
       
    }

}				
                    
                    
                    
                   