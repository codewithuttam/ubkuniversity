<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/JWT.php';

/**
 * Verifies a Firebase Authentication ID token (what the app gets after a
 * successful phone-OTP sign-in) per
 * https://firebase.google.com/docs/auth/admin/verify-id-tokens#verify_id_tokens_using_a_third-party_jwt_library
 *
 * Allowed Firebase projects come from env FIREBASE_PROJECT_IDS (comma
 * separated - one per white-label student app). With none configured,
 * verification always fails, so OTP-gated actions stay closed.
 */
class FirebaseIdTokenVerifier
{
    private const CERTS_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

    /** @var string[] */
    private $projectIds;

    /** @var callable|null fn(): array<string,string> kid => PEM, for tests */
    private $certFetcher;

    public function __construct(array $params = array())
    {
        $ids = $params['project_ids'] ?? (string) getenv('FIREBASE_PROJECT_IDS');
        if (is_string($ids)) {
            $ids = explode(',', $ids);
        }
        $this->projectIds = array_values(array_filter(array_map('trim', (array) $ids)));
        $this->certFetcher = $params['cert_fetcher'] ?? null;
    }

    public function isConfigured(): bool
    {
        return !empty($this->projectIds);
    }

    /**
     * @return array verified claims (includes phone_number)
     * @throws UnexpectedValueException on any verification failure
     */
    public function verify(string $idToken): array
    {
        if (!$this->isConfigured()) {
            throw new UnexpectedValueException('Firebase project not configured');
        }

        $claims = (array) JWT::decode($idToken, $this->publicKeys(), array('RS256'));

        $aud = (string) ($claims['aud'] ?? '');
        if (!in_array($aud, $this->projectIds, true)) {
            throw new UnexpectedValueException('Invalid Firebase audience');
        }
        if (($claims['iss'] ?? '') !== 'https://securetoken.google.com/' . $aud) {
            throw new UnexpectedValueException('Invalid Firebase issuer');
        }
        if (!isset($claims['sub']) || !is_string($claims['sub']) || $claims['sub'] === '') {
            throw new UnexpectedValueException('Invalid Firebase subject');
        }
        if (!isset($claims['exp'])) {
            throw new UnexpectedValueException('Firebase token has no expiry');
        }
        if (isset($claims['auth_time']) && (int) $claims['auth_time'] > time() + 60) {
            throw new UnexpectedValueException('Invalid Firebase auth_time');
        }

        return $claims;
    }

    /** Last 10 digits - Indian mobile numbers with or without +91 / 0 prefix. */
    public static function normalizePhone($phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 10 ? substr($digits, -10) : $digits;
    }

    /** @return array<string,string> kid => PEM certificate */
    private function publicKeys(): array
    {
        if ($this->certFetcher !== null) {
            return call_user_func($this->certFetcher);
        }

        $cacheFile = APPPATH . 'cache' . DIRECTORY_SEPARATOR . 'firebase_securetoken_certs.json';
        if (is_readable($cacheFile)) {
            $cached = json_decode((string) file_get_contents($cacheFile), true);
            if (is_array($cached) && ($cached['expires'] ?? 0) > time() && !empty($cached['keys'])) {
                return $cached['keys'];
            }
        }

        $ch = curl_init(self::CERTS_URL);
        curl_setopt_array($ch, array(
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ));
        $response = curl_exec($ch);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if (!is_string($response) || $status !== 200) {
            throw new UnexpectedValueException('Unable to fetch Firebase public keys');
        }
        $keys = json_decode(substr($response, $headerSize), true);
        if (!is_array($keys) || empty($keys)) {
            throw new UnexpectedValueException('Invalid Firebase public keys');
        }

        $maxAge = 3600;
        if (preg_match('/max-age=(\d+)/i', substr($response, 0, $headerSize), $m)) {
            $maxAge = (int) $m[1];
        }
        @file_put_contents($cacheFile, json_encode(array('expires' => time() + $maxAge, 'keys' => $keys)), LOCK_EX);

        return $keys;
    }
}
