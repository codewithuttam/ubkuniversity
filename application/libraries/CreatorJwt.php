<?php
require_once APPPATH . '/libraries/JWT.php';

class CreatorJwt
{
    /**
     * Login contexts. Every access/refresh token carries one of these in its
     * "aud" claim and is signed with a key derived from JWT_KEY + audience, so
     * a token issued to one context cannot even be verified in another.
     * The API access gate (hooks/Api_access_gate.php) maps routes to the
     * audiences allowed to call them.
     */
    public const AUD_ADMIN = 'admin';           // branch administrator (role "school")
    public const AUD_STAFF = 'staff';           // staff / teacher / principal apps
    public const AUD_STUDENT = 'student';       // student + parent app
    public const AUD_MARKETING = 'marketing';   // marketing staff app
    public const AUD_SUPERADMIN = 'superadmin';
    public const AUD_NONE = 'none';             // no recognised role - never allowed on a protected route

    public const AUDIENCES = array(
        self::AUD_ADMIN,
        self::AUD_STAFF,
        self::AUD_STUDENT,
        self::AUD_MARKETING,
        self::AUD_SUPERADMIN,
    );

    private $key = '';
    private $algorithm = 'HS256';
    private $tokenTtl = 86400;
    private $acceptLegacyTokens = true;
    private $CI;

    public function __construct()
    {
        if (function_exists('get_instance')) {
            $this->CI = get_instance();
            if ($this->CI && isset($this->CI->config)) {
                $configuredKey = $this->CI->config->item('jwt_key');
                $configuredTtl = $this->CI->config->item('jwt_token_ttl');
                $acceptLegacy = $this->CI->config->item('jwt_accept_legacy_tokens');

                if (is_string($configuredKey) && $configuredKey !== '') {
                    $this->key = $configuredKey;
                }

                if (is_numeric($configuredTtl) && (int) $configuredTtl > 0) {
                    $this->tokenTtl = (int) $configuredTtl;
                }

                if (is_bool($acceptLegacy)) {
                    $this->acceptLegacyTokens = $acceptLegacy;
                }
            }
        }

        if (!is_string($this->key) || trim($this->key) === '') {
            $this->key = $this->loadKeyFromEnvironment();
        }
    }

    public function setAcceptLegacyTokens(bool $accept): void
    {
        $this->acceptLegacyTokens = $accept;
    }

    public function GenerateToken($data, $withRefreshToken = false)
    {
        $this->ensureKeyConfigured();

        $payload = is_array($data)
            ? $data
            : (array) $data;

        $issuedAt = time();

        // Set issued at time
        if (!isset($payload['iat'])) {
            $payload['iat'] = $issuedAt;
        }

        // Not before
        if (!isset($payload['nbf'])) {
            $payload['nbf'] = $issuedAt;
        }

        // Only expiring access tokens when refresh-token flow is enabled keeps
        // legacy one-token logins non-expiring.
        if ($withRefreshToken && !isset($payload['exp'])) {
            $payload['exp'] = $issuedAt + $this->tokenTtl;
        }

        // Optional schema name logic
        if (
            empty($payload['schema_name'])
            && !empty($payload['branchID'])
        ) {
            $schemaName = $this->resolveSchemaName(
                (int) $payload['branchID']
            );

            if ($schemaName !== null) {
                $payload['schema_name'] = $schemaName;
            }
        }

        // Bind the token to its login context. Role-less payloads get no
        // audience and are only verifiable while legacy tokens are accepted;
        // the access gate never lets them through a protected route.
        $audience = $this->audienceOf($payload);
        if ($audience !== self::AUD_NONE) {
            $payload['aud'] = $audience;
        } else {
            unset($payload['aud']);
        }

        // Token Type
        $payload['type'] = 'access';

        // Generate Access Token
        $accessToken = JWT::encode(
            $payload,
            $this->signingKey($payload),
            $this->algorithm
        );

        // Backward Compatibility
        // Old system returns only access token
        if (!$withRefreshToken) {
            return $accessToken;
        }

        /**
         * Generate Refresh Token
         * Expiry: 30 Days
         */
        $refreshPayload = $payload;
        $refreshPayload['type'] = 'refresh';
        $refreshPayload['exp'] = $issuedAt + (30 * 24 * 60 * 60);

        $refreshToken = JWT::encode(
            $refreshPayload,
            $this->signingKey($refreshPayload),
            $this->algorithm
        );

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'expires_in' => (5 * 60)//$this->tokenTtl
        ];
    }

    /**
     * Refresh Access Token
     */
    public function RefreshToken($refreshToken)
    {
        try {
            $this->ensureKeyConfigured();
            $decoded = $this->verify($this->extractToken($refreshToken));

            // Validate token type
            if (
                !isset($decoded['type']) ||
                $decoded['type'] !== 'refresh'
            ) {
                return [
                    'status' => false,
                    'message' => 'Invalid refresh token'
                ];
            }

            // Remove old JWT fields
            unset(
                $decoded['iat'],
                $decoded['nbf'],
                $decoded['exp'],
                $decoded['type']
            );

            // A refreshed access token must expire like the one it replaces.
            $decoded['exp'] = time() + $this->tokenTtl;

            // Generate new access token
            $newAccessToken = $this->GenerateToken($decoded);

            return [
                'status' => true,
                'access_token' => $newAccessToken,
                'expires_in' => $this->tokenTtl
            ];
        } catch (Exception $e) {
            return [
                'status' => false,
                'message' => $e->getMessage()
            ];
        }
    }

    /**
     * Short-lived token for a single purpose (e.g. the 2FA login challenge).
     * Signed with a key derived from the JWT key + scope, so DecodeToken()
     * rejects it and it can never be used as an access token.
     */
    public function GenerateScopedToken(array $payload, string $scope, int $ttl)
    {
        $this->ensureKeyConfigured();

        $issuedAt = time();
        $payload['iat'] = $issuedAt;
        $payload['nbf'] = $issuedAt;
        $payload['exp'] = $issuedAt + $ttl;
        $payload['type'] = $scope;

        return JWT::encode($payload, $this->scopedKey($scope), $this->algorithm);
    }

    public function DecodeScopedToken($token, string $scope): array
    {
        $this->ensureKeyConfigured();
        $jwt = $this->extractToken($token);
        $decoded = (array) JWT::decode($jwt, $this->scopedKey($scope), array($this->algorithm));

        if (!isset($decoded['type']) || $decoded['type'] !== $scope) {
            throw new UnexpectedValueException('Invalid token scope');
        }

        return $decoded;
    }

    /**
     * Signed fee row handed to the app and posted back at payment time
     * (udf5), so the payable amount cannot be tampered with. Scoped key:
     * it can never be used as an access token.
     */
    public function GenerateFeeItemToken(array $fee, int $ttl = 86400): string
    {
        return $this->GenerateScopedToken(array('fee' => $fee), 'fee_item', $ttl);
    }

    public function DecodeFeeItemToken($token): array
    {
        try {
            $decoded = $this->DecodeScopedToken($token, 'fee_item');

            return (array) ($decoded['fee'] ?? array());
        } catch (Throwable $e) {
            // Fee rows signed before this change were plain role-less
            // access tokens; accept those only during the legacy window.
            if (!$this->acceptLegacyTokens) {
                throw new UnexpectedValueException('Invalid fee item token');
            }
            $legacy = $this->DecodeToken($token);
            if ($this->audienceOf($legacy) !== self::AUD_NONE) {
                throw new UnexpectedValueException('Invalid fee item token');
            }

            return $legacy;
        }
    }

    private function scopedKey(string $scope): string
    {
        return hash_hmac('sha256', 'scope:' . $scope, $this->key);
    }

    private function audienceKey(string $audience): string
    {
        return hash_hmac('sha256', 'aud:' . $audience, $this->key);
    }

    private function signingKey(array $payload): string
    {
        return isset($payload['aud']) ? $this->audienceKey((string) $payload['aud']) : $this->key;
    }

    /**
     * Login context of a verified claim set. Uses the signed "aud" claim when
     * present; legacy tokens (no aud) are classified from their role claim.
     * Anything unrecognised is AUD_NONE, which no protected route allows.
     */
    public function audienceOf(array $claims): string
    {
        if (isset($claims['aud']) && is_string($claims['aud'])) {
            return in_array($claims['aud'], self::AUDIENCES, true) ? $claims['aud'] : self::AUD_NONE;
        }

        if (($claims['role_type'] ?? null) === 'marketing_person') {
            return self::AUD_MARKETING;
        }

        $role = isset($claims['role']) && is_scalar($claims['role']) ? trim((string) $claims['role']) : '';
        if ($role === 'school') {
            return self::AUD_ADMIN;
        }
        if ($role === 'student') {
            return self::AUD_STUDENT;
        }
        if ($role === 'superadmin') {
            return self::AUD_SUPERADMIN;
        }
        // Staff logins put either "staff", "principal" or the per-tenant
        // roles.id (numeric) in the role claim.
        if ($role === 'staff' || $role === 'principal' || ctype_digit($role)) {
            return self::AUD_STAFF;
        }

        return self::AUD_NONE;
    }

    public function DecodeToken($token)
    {
        $this->ensureKeyConfigured();
        $jwt = $this->extractToken($token);
        $decodedData = $this->verify($jwt);

        // Refresh tokens (and any other typed token) are not access tokens.
        if (isset($decodedData['type']) && $decodedData['type'] !== 'access') {
            throw new UnexpectedValueException('Invalid token type');
        }

        if (empty($decodedData['schema_name']) && !empty($decodedData['branchID'])) {
            $schemaName = $this->resolveSchemaName((int) $decodedData['branchID']);
            if ($schemaName !== null) {
                $decodedData['schema_name'] = $schemaName;
            }
        }

        return $decodedData;
    }

    /**
     * Verify signature, algorithm and time claims. The key is chosen from the
     * token's (unverified) aud claim; a forged aud just selects a key the
     * attacker cannot sign with, so verification fails.
     */
    private function verify(string $jwt): array
    {
        $audience = $this->peekAudience($jwt);

        if ($audience !== null) {
            if (!in_array($audience, self::AUDIENCES, true)) {
                throw new UnexpectedValueException('Invalid token audience');
            }
            $decoded = (array) JWT::decode($jwt, $this->audienceKey($audience), array($this->algorithm));
            if (($decoded['aud'] ?? null) !== $audience) {
                throw new UnexpectedValueException('Invalid token audience');
            }

            return $decoded;
        }

        if (!$this->acceptLegacyTokens) {
            throw new UnexpectedValueException('Token expired. Please login again.');
        }

        return (array) JWT::decode($jwt, $this->key, array($this->algorithm));
    }

    private function peekAudience(string $jwt): ?string
    {
        $segments = explode('.', $jwt);
        if (count($segments) !== 3) {
            throw new UnexpectedValueException('Wrong number of segments');
        }

        $payload = json_decode((string) JWT::urlsafeB64Decode($segments[1]), true);
        if (!is_array($payload)) {
            throw new UnexpectedValueException('Invalid claims encoding');
        }
        if (!array_key_exists('aud', $payload)) {
            return null;
        }

        return is_string($payload['aud']) ? $payload['aud'] : '';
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

        $masterDb = $this->CI->load->database('master', true);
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
