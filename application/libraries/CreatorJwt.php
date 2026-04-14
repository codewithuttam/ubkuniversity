<?php
require APPPATH . '/libraries/JWT.php';

class CreatorJwt
{
    private $key = '';
    private $algorithm = 'HS256';
    private $tokenTtl = 86400;
    private $CI;

    public function __construct()
    {
        if (function_exists('get_instance')) {
            $this->CI =& get_instance();
            if ($this->CI && isset($this->CI->config)) {
                $configuredKey = $this->CI->config->item('jwt_key');
                $configuredTtl = $this->CI->config->item('jwt_token_ttl');

                if (is_string($configuredKey) && $configuredKey !== '') {
                    $this->key = $configuredKey;
                }

                if (is_numeric($configuredTtl) && (int) $configuredTtl > 0) {
                    $this->tokenTtl = (int) $configuredTtl;
                }
            }
        }

        if (!is_string($this->key) || trim($this->key) === '') {
            $this->key = $this->loadKeyFromEnvironment();
        }
    }

    public function GenerateToken($data)
    {
        $this->ensureKeyConfigured();
        $payload = is_array($data) ? $data : (array) $data;
        $issuedAt = time();

        if (!isset($payload['iat'])) {
            $payload['iat'] = $issuedAt;
        }

        if (!isset($payload['nbf'])) {
            $payload['nbf'] = $issuedAt;
        }

        if (!isset($payload['exp'])) {
            $payload['exp'] = $issuedAt + $this->tokenTtl;
        }

        if (empty($payload['schema_name']) && !empty($payload['branchID'])) {
            $schemaName = $this->resolveSchemaName((int) $payload['branchID']);
            if ($schemaName !== null) {
                $payload['schema_name'] = $schemaName;
            }
        }

        return JWT::encode($payload, $this->key, $this->algorithm);
    }

    public function DecodeToken($token)
    {
        $this->ensureKeyConfigured();
        $jwt = $this->extractToken($token);
        $decoded = JWT::decode($jwt, $this->key, array($this->algorithm));
        $decodedData = (array) $decoded;

        if (empty($decodedData['schema_name']) && !empty($decodedData['branchID'])) {
            $schemaName = $this->resolveSchemaName((int) $decodedData['branchID']);
            if ($schemaName !== null) {
                $decodedData['schema_name'] = $schemaName;
            }
        }

        return $decodedData;
    }

    public function extractToken($token)
    {
        if (!is_string($token)) {
            throw new UnexpectedValueException('Authorization token missing');
        }

        $token = trim($token);
        if ($token === '') {
            throw new UnexpectedValueException('Authorization token missing');
        }

        if (stripos($token, 'Bearer ') === 0) {
            $token = trim(substr($token, 7));
        }

        if ($token === '') {
            throw new UnexpectedValueException('Authorization token missing');
        }

        return $token;
    }

    private function resolveSchemaName($branchID)
    {
        if ($branchID <= 0 || !$this->CI) {
            return null;
        }

        $masterDb = $this->CI->load->database('master', TRUE);
        $query = $masterDb->select('schema_name')
            ->from('schools')
            ->where('id', $branchID)
            ->limit(1)
            ->get();

        if ($query && $query->num_rows() > 0) {
            $schemaName = (string) $query->row()->schema_name;
            if ($schemaName !== '' && preg_match('/^[a-zA-Z0-9_\-]+$/', $schemaName)) {
                return $schemaName;
            }
        }

        return null;
    }

    private function ensureKeyConfigured()
    {
        if (!is_string($this->key) || trim($this->key) === '') {
            throw new UnexpectedValueException('JWT signing key not configured');
        }
    }

    private function loadKeyFromEnvironment()
    {
        $jwtKey = getenv('JWT_KEY');
        if (!$jwtKey && isset($_ENV['JWT_KEY'])) {
            $jwtKey = $_ENV['JWT_KEY'];
        }
        if (!$jwtKey && isset($_SERVER['JWT_KEY'])) {
            $jwtKey = $_SERVER['JWT_KEY'];
        }

        $jwtKeyFile = getenv('JWT_KEY_FILE');
        if (!$jwtKeyFile && isset($_ENV['JWT_KEY_FILE'])) {
            $jwtKeyFile = $_ENV['JWT_KEY_FILE'];
        }
        if (!$jwtKeyFile && isset($_SERVER['JWT_KEY_FILE'])) {
            $jwtKeyFile = $_SERVER['JWT_KEY_FILE'];
        }
        if (!$jwtKey && is_string($jwtKeyFile) && $jwtKeyFile !== '' && is_readable($jwtKeyFile)) {
            $jwtKey = trim((string) file_get_contents($jwtKeyFile));
        }

        return is_string($jwtKey) ? trim($jwtKey) : '';
    }
}
