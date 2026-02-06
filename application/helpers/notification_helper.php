<?php 
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) exit('No direct script access allowed');
use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\HttpHandler\HttpHandlerFactory;
require 'vendor/autoload.php';
if (!function_exists('pushnotification')) {
	function pushnotification($title, $message_body, $target, $path, $branchID)
	{
       // echo 22222222222222; exit;
		$CI = get_instance();
		$firebase_json = $CI->Common_model->fetch_all_table_new('settings', array("fk_branchId" => $branchID));
	
		if (empty($firebase_json[0]['json_file'])) {
		   // echo 2222;exit;
			return json_encode(array('status' => 200, 'data' => "Firebase Json File not uploaded"));
			//exit;
		}

		if (!file_exists(FCPATH . 'uploads/firebase-token/' . $firebase_json[0]['json_file'])) {
			return json_encode(array('status' => 200, 'data' => "Firebase Json File not found!"));
			//exit;
		}

	    $file_path=	FCPATH . 'uploads/firebase-token/' . $firebase_json[0]['json_file'];
	    $firebase = json_decode(file_get_contents($file_path), true);
     
		$credential = new ServiceAccountCredentials(
			"https://www.googleapis.com/auth/firebase.messaging",
			$firebase
		);
		$token = $credential->fetchAuthToken(HttpHandlerFactory::build());
		$ch = curl_init("https://fcm.googleapis.com/v1/projects/" . $firebase['project_id'] . "/messages:send");
		curl_setopt($ch, CURLOPT_HTTPHEADER, [
			'Content-Type: application/json',
			'Authorization: Bearer ' . $token['access_token']
		]);
		//print_r($ch);exit;


		$CI = get_instance();
		$CI->load->model('Notification_model');
		$server_key = $CI->Common_model->fetch_all_table_new('notification_settings', array("fk_branchID" => $branchID));

		// $target=array();
		// $target[].=$token;
		//print_r($target);exit;;
		$data = array(
			'body' => $message_body,
			'title' => $title,
			// 'sound' => "default",
			// 'color' => "#d9d323",
			// 'path'  => $path,
		);
		$url = 'https://fcm.googleapis.com/v1/projects/' . $firebase['project_id'] . '/messages:send';
		$fields = array();
		$fields['message']['notification'] = $data;
		$fields['message']['data'] = ['path'  => $path];
		// $fields['android'] = '[]';
		if (is_array($target)) {
			$fields['registration_ids'] = $target;
		} else {
			$fields['message']['token'] = $target;
		}
		$fields['message']['webpush']['fcm_options'] = ['link' => "https://google.com"];


		// curl_setopt($ch, CURLOPT_POSTFIELDS, '{
		// 	"message": {
		// 	  "token": "cCu3rvM_zkPePysRgi-ogM:APA91bH6Xb0XD0l1iQvr0G81sSp5TTzxLc3S91LXAWNTC6wUVv3uCT9q9KJLuc-X3FstUfhiiIYiagc0Q2uvfFqihgxQPPOwPFyiN2hqrdrVE1yjs6hmflmov7MIDGIaCSABHZioSIcq",
		// 	  "notification": {
		// 		"title": "Background Message Title",
		// 		"body": "Background message body",
		// 		"image": "https://cdn.shopify.com/s/files/1/1061/1924/files/Sunglasses_Emoji.png?2976903553660223024"
		// 	  },
		// 	  "webpush": {
		// 		"fcm_options": {
		// 		  "link": "https://google.com"
		// 		}
		// 	  }
		// 	}
		//   }');



		$headers = array(
			'Content-Type:application/json',
			'Authorization: Bearer ' . $token['access_token']
		);
//	print_r(json_encode($fields));exit;

		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
		$result = curl_exec($ch);
		//print_r($result);exit;
		if ($result === FALSE) {
			die('FCM Send Error: ' . curl_error($ch));
		} else {
			//return $result;
		}
		curl_close($ch);
		return true;
	}
}

if (!function_exists('pushnotificationCommunicationNew')) {
	function pushnotificationCommunicationNew($title, $message_body, $target, $path, $branchID)
	{
	//	print_r($target);exit;
		$CI = get_instance();
		$firebase_json = $CI->Common_model->fetch_all_table_new('settings', array("fk_branchId" => $branchID));
	
	//echo $firebase; exit;
		
		if (empty($firebase_json[0]['json_file'])) {
			return json_encode(array('status' => 200, 'data' => "Firebase Json File not uploaded"));
			exit;
		}
		if (!file_exists(FCPATH . 'uploads/firebase-token/' . $firebase_json[0]['json_file'])) {
		    //echo 222222222222222; exit;
			return json_encode(array('status' => 200, 'data' => "Firebase Json File not found!"));
			exit;
		}

        $file_path=	FCPATH . 'uploads/firebase-token/' . $firebase_json[0]['json_file'];
	    $firebase = json_decode(file_get_contents($file_path), true);

		$credential = new ServiceAccountCredentials(
			"https://www.googleapis.com/auth/firebase.messaging",
			$firebase
		);
		$token = $credential->fetchAuthToken(HttpHandlerFactory::build());
		$ch = curl_init("https://fcm.googleapis.com/v1/projects/" . $firebase['project_id'] . "/messages:send");
		curl_setopt($ch, CURLOPT_HTTPHEADER, [
			'Content-Type: application/json',
			'Authorization: Bearer ' . $token['access_token']
		]);
		$CI = get_instance();
		$CI->load->model('Notification_model');

		$datassss = [];
		foreach ($target as $dt) {
			$data = array(
				'body' => $message_body,
				'title' => $title,
				// 'sound' => "default",
				// 'color' => "#d9d323",
				// 'path'  => $path,
			);
			$url = 'https://fcm.googleapis.com/v1/projects/' . $firebase['project_id'] . '/messages:send';
			$fields = array();
			$fields['message']['notification'] = $data;
			$fields['message']['data'] = ['path'  => $path];
			$fields['message']['token'] = $dt;
			$fields['message']['webpush']['fcm_options'] = ['link' => "https://google.com"];

			$headers = array(
				'Content-Type:application/json',
				'Authorization: Bearer ' . $token['access_token']
			);
			// print_r(json_encode($fields));exit;

			$ch = curl_init();
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
			curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
			curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
			$result = curl_exec($ch);
			$result = json_decode($result, true);
			// print_r($result);
			// exit;
			if (isset($result['error']['code']) && $result['error']['code'] == 400) {
				$datassss[] = $dt;
			} else {
				// $datassss[] = true;
			}
			curl_close($ch);
		}
		return $datassss;
	}
}

if (!function_exists('pushnotificationCommunication')) {
	function pushnotificationCommunication($title, $message_body, $target, $path, $branchID)
	{
		// print_r($target);exit;
		$CI = get_instance();
		$firebase_json = $CI->Common_model->fetch_all_table_new('settings', array("fk_branchId" => $branchID));
		if (empty($firebase_json[0]['json_file'])) {
			return json_encode(array('status' => 200, 'data' => "Firebase Json File not uploaded"));
			exit;
		}
        $file_path=	FCPATH . 'uploads/firebase-token/' . $firebase_json[0]['json_file'];
    	$firebase = json_decode(file_get_contents($file_path), true);
		$credential = new ServiceAccountCredentials(
			"https://www.googleapis.com/auth/firebase.messaging",
		   $firebase
		);
		$token = $credential->fetchAuthToken(HttpHandlerFactory::build());
		$ch = curl_init("https://fcm.googleapis.com/v1/projects/'".$firebase['project_id'] ."'/messages:send");
		curl_setopt($ch, CURLOPT_HTTPHEADER, [
			'Content-Type: application/json',
			'Authorization: Bearer ' . $token['access_token']
		]);


		$CI = get_instance();
		$CI->load->model('Notification_model');
		$server_key = $CI->Common_model->fetch_all_table_new('notification_settings', array("fk_branchID" => $branchID));
		//print_r($server_key);exit;
		// $target=array();
		// $target[].=$token;
		//print_r($target);exit;;
		$data = array(
			'body' => $message_body,
			'title' => $title,
			// 'sound' => "default",
			// 'color' => "#d9d323",
			// 'path'  => $path,
		);
		$url = 'https://fcm.googleapis.com/v1/projects/' . $firebase['project_id'] . '/messages:send';
		$fields = array();
		$fields['message']['notification'] = $data;
		$fields['message']['data'] = ['path'  => $path];
		// $fields['android'] = '[]';
		if (is_array($target)) {
			$fields['registration_ids'] = $target;
		} else {
			$fields['message']['token'] = $target;
		}
		$fields['message']['webpush']['fcm_options'] = ['link' => "https://google.com"];

		$headers = array(
			'Content-Type:application/json',
			'Authorization: Bearer ' . $token['access_token']
		);
		// print_r(json_encode($fields));exit;

		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
		$result = curl_exec($ch);
	 //print_r($result);exit;
		if ($result === FALSE) {
			die('FCM Send Error: ' . curl_error($ch));
		} else {
			//return $result;
		}
		curl_close($ch);
	}
}
