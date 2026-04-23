<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Auth\HttpHandler\HttpHandlerFactory;
require_once 'vendor/autoload.php';
if (!function_exists('pushnotification')) {
	function pushnotification($title, $message_body, $target, $path, $branchID)
	{
		$ci = get_instance();
		$ci->load->model('Notification_model');
		$firebase_json = $ci->Common_model->fetch_all_table_new('settings', array("fk_branchId" => $branchID));
	
		if (empty($firebase_json[0]['json_file'])) {
			return json_encode(array('status' => 200, 'data' => "Firebase Json File not uploaded"));
		}
		if (!file_exists(FCPATH . 'uploads/firebase-token/' . $firebase_json[0]['json_file'])) {
			return json_encode(array('status' => 200, 'data' => "Firebase Json File not found!"));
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
		$data = array(
			'body' => $message_body,
			'title' => $title,
		);
		$url = 'https://fcm.googleapis.com/v1/projects/' . $firebase['project_id'] . '/messages:send';
		$fields = array();
		$fields['message']['notification'] = $data;
		$fields['message']['data'] = ['path'  => $path];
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
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
		$result = curl_exec($ch);
		if ($result === false) {
			die('FCM Send Error: ' . curl_error($ch));
		}
		curl_close($ch);
		return true;
	}
}

if (!function_exists('pushnotificationCommunicationNew')) {
	function pushnotificationCommunicationNew($title, $message_body, $target, $path, $branchID)
	{
		$ci = get_instance();
		$firebase_json = $ci->Common_model->fetch_all_table_new('settings', array("fk_branchId" => $branchID));

		if (empty($firebase_json[0]['json_file'])) {
			return json_encode(array('status' => 200, 'data' => "Firebase Json File not uploaded"));
			die("Firebase Json File not uploaded");
		}
		if (!file_exists(FCPATH . 'uploads/firebase-token/' . $firebase_json[0]['json_file'])) {
			return json_encode(array('status' => 200, 'data' => "Firebase Json File not found!"));
			die("Firebase Json File not found!");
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
			$ch = curl_init();
			curl_setopt($ch, CURLOPT_URL, $url);
			curl_setopt($ch, CURLOPT_POST, true);
			curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
			curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
			curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
			curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
			curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
			$result = curl_exec($ch);
			$result = json_decode($result, true);
			if (isset($result['error']['code']) && $result['error']['code'] == 400) {
				$datassss[] = $dt;
			} else {
				
			}
			curl_close($ch);
		}
		return $datassss;
	}
}

if (!function_exists('pushnotificationCommunication')) {
	function pushnotificationCommunication($title, $message_body, $target, $path, $branchID)
	{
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
		$data = array(
			'body' => $message_body,
			'title' => $title,
		);
		$url = 'https://fcm.googleapis.com/v1/projects/' . $firebase['project_id'] . '/messages:send';
		$fields = array();
		$fields['message']['notification'] = $data;
		$fields['message']['data'] = ['path'  => $path];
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
		$ch = curl_init();
		curl_setopt($ch, CURLOPT_URL, $url);
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
		curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($fields));
		$result = curl_exec($ch);
		if ($result === false) {
			die('FCM Send Error: ' . curl_error($ch));
		}
		curl_close($ch);
	}
}
