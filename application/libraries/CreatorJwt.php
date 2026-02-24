<?php
 //application/libraries/CreatorJwt.php
 require APPPATH . '/libraries/JWT.php';
 class CreatorJwt
{
    private $key;
    private $CI;

    public function __construct()
    {
        $this->CI =& get_instance();
        $this->CI->load->config('config');
        $this->CI->load->library('redislib');
        // Load key from config instead of hardcoding
        $this->key = $this->CI->config->item('jwt_key');
    }

    public function GenerateToken($data)
    {
        $issuedAt = time();
        $expirationTime = $issuedAt + (12 * 60 * 60); // 12 hours
        
        // Merge standard claims with user data
        $payload = array_merge((array)$data, [
            'iat' => $issuedAt,
            'exp' => $expirationTime
        ]);

        $jwt = JWT::encode($payload, $this->key);
        return $jwt;
    }

    public function DecodeToken($token)
    {
        try {
            // Now validates expiration automatically
            $decoded = JWT::decode($token, $this->key, array('HS256'));
            return (array) $decoded;
        } catch (Exception $e) {
            return null;
        }
    }

    // New: Generate Refresh Token
    public function GenerateRefreshToken($userId)
    {
        $refreshToken = bin2hex(random_bytes(32)); // Secure random string
        
        // Store in Redis: key "refresh_token:{token}" -> value "{userId}"
        // Expires in 7 days (604800 seconds)
        $this->CI->redislib->set('refresh_token:' . $refreshToken, $userId, 604800);
        
        return $refreshToken;
    }

    // New: Validate Refresh Token
    public function ValidateRefreshToken($refreshToken)
    {
        // Check Redis for the token
        $userId = $this->CI->redislib->get('refresh_token:' . $refreshToken);
        if ($userId) {
            return $userId;
        }
        return false;
    }
}