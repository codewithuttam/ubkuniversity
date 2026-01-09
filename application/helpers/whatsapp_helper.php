<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) exit('No direct script access allowed');
if (!function_exists('sendWhatsappMessage')) {
    function sendWhatsappMessage($title, $message, $phone, $branchID, $attchement)
    {
        $uniqueId = md5($branchID);
        $nextline = "\n\n";
        if ($attchement != '') {
            $data = array(
                'chatId' => '91' . $phone . '@c.us',
                'contentType' => 'MessageMediaFromURL',
                'content' => base_url() . 'uploads/' . $attchement,
                'options' => array('caption' => '*' . $title . '*' . $nextline . $message)
            );
        } else {
            $data = array(
                'chatId' => '91' . $phone . '@c.us',
                'contentType' => 'string',
                'content' => '*' . $title . '*' . $nextline . $message
            );
        }
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://automessage.in:3000/client/sendMessage/' . $uniqueId);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, FALSE);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST,  2);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Content-Type: application/x-www-form-urlencoded'
        ));
        header("Access-Control-Allow-Origin: *");
        $response = curl_exec($ch); // Execute the request
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE); // Get the HTTP status code
        print_r($response);
        // Check for errors
        if (curl_errno($ch)) {
            $error_msg = curl_error($ch);
            curl_close($ch);
            return ['success' => false, 'error' => $error_msg];
        }

        curl_close($ch);
        return ['success' => true, 'response' => $response, 'httpCode' => $httpCode];
    }
}  
function createWhatappGroup($name,$chatId,$members)
	{
	    
         $url= "https://automessage.in/api/createWhatsappGroup";
          $ch = curl_init($url);
            $data = [
                "name" => $name,
                "chatId" => $chatId,
                "member" => $members
            ];
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($data),
                CURLOPT_HTTPHEADER => ["Content-Type: application/json"],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_SSL_VERIFYPEER => false, // <--- ignore SSL
                CURLOPT_SSL_VERIFYHOST => false, // <--- ignore SSL
            ]);
             $response = curl_exec($ch); 
             return json_decode($response, true);

	   
	}