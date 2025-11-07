<?php 
if (!defined('BASEPATH')) exit('No direct script access allowed');
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
    require APPPATH . '/libraries/CreatorJwt.php';
    class PushNotification extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
            $this->load->model('Attendace_model');
			$this->load->model('Student_model');
			$this->load->model('Common_model');
			$this->load->model('Staff_model');
			$this->load->helper('Main_helper');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        }

     public  function index()
       {

                $title='HELLO DCT DOC';
        		$message_body='HELLO DCT DOC';
        		$token='cu1FpG33TMCinT-azqS6gP:APA91bErPlC4xgetG5qbt9aANZpHVUg8_KKx1Y_Zkm0MXojV_FtG7W05AjFy_GIBA5ixYA971njPLBkYjfm8Um_1Egw1Md4pijemqpG_k8TxE36wg_OMHugjQDDkFFD1GYAlz4QDzqxW';
        		//echo $token;exit;
                $target=array();
                $target[].=$token;
                $data = array(
                    'body' => $message_body,
                    'title' => $title,
                    'sound' => "default",
                    'color' => "#d9d323",
                    'path'  => 'attendance',
                    );
                $url = 'https://fcm.googleapis.com/fcm/send';
                $server_key = 'AAAAgZ-dOG0:APA91bGySiT23r5bo6HwVK9kffLCHwIYVTFQbklvme0XNS362wZaD-G13_b4X1pqtBwGtlt28vwval3fMHWxyOKyV9mP_a_ufjt2cU6s0_GmJnyql6c5VBAPJlTeglX52iCekpUb_gjN';
                $fields = array();
                $fields['notification'] = $data;
                $fields['android'] = '[]';
                if(is_array($target)){
                    $fields['registration_ids'] = $target;
                }else{
                    $fields['to'] = $target;
                }
                //header with content_type api key
                $headers = array(
                    'Content-Type:application/json',
                  'Authorization:key='.$server_key
                );
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $url);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
                $result = curl_exec($ch);
              //  print_r($result);
                if ($result === FALSE) {
                    die('FCM Send Error: ' . curl_error($ch));
                }
                else
                {
                     echo 11111; exit;
                          
               
                    
                }
                curl_close($ch);


       }
     public function sendNotification()
       {
            $API_ACCESS_KEY = "AAAAgZ-dOG0:APA91bGySiT23r5bo6HwVK9kffLCHwIYVTFQbklvme0XNS362wZaD-G13_b4X1pqtBwGtlt28vwval3fMHWxyOKyV9mP_a_ufjt2cU6s0_GmJnyql6c5VBAPJlTeglX52iCekpUb_gjN";
            $url = 'https://fcm.googleapis.com/fcm/send';
            $fields = array (
                    'registration_ids' => array (
                            'eS6HlF20StyLse6cwwkzLO:APA91bHTl6q5ffkGgycP3HyVRJN_bXxM93cycuVQJzgC5IYSgCmuWDb9FKeNrSEONE6d4ApXt_8LVgQopr7aNlSR2bYSzkOpgdu1WGbDWLlgV9cC-vINZQm6NTXqU1mIsTtyKy2gBbBX'
                    ),
                    'data' => array (
                            'path'  => 'attendance',
                            "message" => 'Attendance Alert',
                            'message_info' => 'Dear Parents Your Child Soma Raj has reached at 09-01-2024 7:00 AM Regards Principal Demo School ',
                    ),                
                    'priority' => 'high',
                    'notification' => array(
                                'title' => 'Attendance Alert',
                                'body' => 'Dear Parents Your Child Soma Raj has reached at 09-01-2024 7:00 AM Regards Principal Demo School',                            
                    ),
            );
            $fields = json_encode ( $fields );
            $headers = array (
                    'Authorization: key=' . $API_ACCESS_KEY,
                    'Content-Type: application/json'
            );
            $ch = curl_init ();
            curl_setopt ( $ch, CURLOPT_URL, $url );
            curl_setopt ( $ch, CURLOPT_POST, true );
            curl_setopt ( $ch, CURLOPT_HTTPHEADER, $headers );
            curl_setopt ( $ch, CURLOPT_RETURNTRANSFER, true );
            curl_setopt ( $ch, CURLOPT_POSTFIELDS, $fields );
            $result = curl_exec ( $ch );
            curl_close ( $ch );
       }







    }
    ?>
