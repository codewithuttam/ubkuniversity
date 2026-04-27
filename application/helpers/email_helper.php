<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Email_helper
{

    private $api_key;
    private $api_url;

    public function __construct()
    {
        $this->api_key = 'Zoho-enczapikey PHtE6r1fFuu4jzMuphRWtKWxF5L2ZIstqOM0LAVAudtHCfYBGU1dqNEoxDLmqR54A/lLHP+SwIg54OzN4OuHJDvoZ2dECWqyqK3sx/VYSPOZsbq6x00VtlgZfkXbVYLmetFr0CHRutnTNA==';
        $this->api_url = 'https://api.zeptomail.in/v1.1/email';
    }

    /**
     * Upload file to ZeptoMail and get cache key
     * @param string $file_path - Full path to the file
     * @return string|false - File cache key or false on failure
     */
    public function upload_file($file_path, $filename = null)
    {
        if (!file_exists($file_path)) {
            log_message('error', 'ZeptoMail: File not found - ' . $file_path);
            return false;
        }

        // Get filename if not provided
        if (!$filename) {
            $filename = basename($file_path);
        }

        // ZeptoMail file upload URL with filename parameter
        $file_upload_url = 'https://api.zeptomail.in/v1.1/files?name=' . urlencode($filename);

        // Read file content
        $file_content = file_get_contents($file_path);
        if ($file_content === false) {
            log_message('error', 'ZeptoMail: Unable to read file content - ' . $file_path);
            return false;
        }

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $file_upload_url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $file_content,
            CURLOPT_HTTPHEADER => [
                'Authorization:' . $this->api_key,
                'Content-Type: text/plain'
            ]
        ]);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curl_error = curl_error($ch);
        curl_close($ch);

        if ($curl_error) {
            log_message('error', 'ZeptoMail cURL error during file upload: ' . $curl_error);
            return false;
        }

        if ($http_code === 200 || $http_code === 201) {
            $result = json_decode($response, true);
            if (isset($result['data']['file_cache_key'])) {
                return $result['data']['file_cache_key'];
            } elseif (isset($result['file_cache_key'])) {
                // Alternative response format
                return $result['file_cache_key'];
            }
        }

        log_message('error', 'ZeptoMail file upload failed. HTTP Code: ' . $http_code . ', Response: ' . $response);
        return false;
    }

    
    public function send_email_with_attachment($email_data)
    {
        $required_fields = ['from_email', 'from_name', 'to_email', 'to_name', 'subject', 'html_body'];
        foreach ($required_fields as $field) {
            if (empty($email_data[$field])) {
                return [
                    'success' => false,
                    'message' => "Missing required field: {$field}"
                ];
            }
        }

        $attachments = [];
        if (!empty($email_data['attachment_path'])) {
            $file_cache_key = $this->upload_file($email_data['attachment_path'], $email_data['attachment_name']);
            if (!$file_cache_key) {
                return [
                    'success' => false,
                    'message' => 'Failed to upload attachment'
                ];
            }
            $attachments[] = ['file_cache_key' => $file_cache_key];
        }

        $payload = [
            'from' => [
                'address' => $email_data['from_email'],
                'name' => $email_data['from_name']
            ],
            'to' => [
                [
                    'email_address' => [
                        'address' => $email_data['to_email'],
                        'name' => $email_data['to_name']
                    ]
                ]
            ],
            'subject' => $email_data['subject'],
            'htmlbody' => $email_data['html_body']
        ];

        if (!empty($email_data['cc_email']) && !empty($email_data['cc_name'])) {
            $payload['cc'] = [
                [
                    'email_address' => [
                        'address' => $email_data['cc_email'],
                        'name' => $email_data['cc_name']
                    ]
                ]
            ];
        }

        if (!empty($email_data['reply_to_email']) && !empty($email_data['reply_to_name'])) {
            $payload['reply_to'] = [
                [
                    'address' => $email_data['reply_to_email'],
                    'name' => $email_data['reply_to_name']
                ]
            ];
        }

        if (!empty($attachments)) {
            $payload['attachments'] = $attachments;
        }

        // Add tracking options
        $payload['track_clicks'] = isset($email_data['track_clicks']) ? $email_data['track_clicks'] : true;
        $payload['track_opens'] = isset($email_data['track_opens']) ? $email_data['track_opens'] : true;

        if (!empty($email_data['client_reference'])) {
            $payload['client_reference'] = $email_data['client_reference'];
        }

        // Send email
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $this->api_url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => [
                "accept: application/json",
                "Authorization:" . $this->api_key,
                "cache-control: no-cache",
                "content-type: application/json",
            ]
        ]);

        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            log_message('error', 'ZeptoMail cURL error: ' . $error);
            return [
                'success' => false,
                'message' => 'Network error occurred'
            ];
        }

        $result = json_decode($response, true);

        // echo $response;
        // exit;

        if ($http_code === 201 && isset($result['data'])) {
            return [
                'success' => true,
                'message' => 'Email sent successfully',
                'data' => $result['data']
            ];
        } else {
            $error_message = isset($result['message']) ? $result['message'] : 'Unknown error';
            log_message('error', 'ZeptoMail API error: ' . $response);
            return [
                'success' => false,
                'message' => $error_message
            ];
        }
    }
}
