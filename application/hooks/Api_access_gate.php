<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

require_once APPPATH . 'libraries/CreatorJwt.php';
require_once APPPATH . 'libraries/ApiAccessPolicy.php';
require_once APPPATH . 'libraries/SecurityLog.php';

/**
 * Central, deny-by-default API authorization. Runs as the first
 * post_controller_constructor hook, i.e. after routing and before any
 * controller action - for every controller, whatever base class it extends.
 *
 * - Resolves the policy for the routed class/method (config/api_access.php).
 * - 'public' routes pass through untouched.
 * - Otherwise a valid access token is required (401) and its login audience
 *   must be listed in the policy (403).
 *
 * Controllers keep doing their own token decoding; this only decides
 * whether the call may reach them.
 */
class Api_access_gate
{
    public function enforce()
    {
        if (function_exists('is_cli') && is_cli()) {
            return;
        }
        if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) === 'OPTIONS') {
            return;
        }

        $CI =& get_instance();
        $CI->config->load('api_access', true);
        $settings = (array) $CI->config->item('api_access');
        if (array_key_exists('enabled', $settings) && $settings['enabled'] === false) {
            return;
        }

        $route = ApiAccessPolicy::routeKey(
            $CI->router->fetch_directory(),
            $CI->router->fetch_class(),
            $CI->router->fetch_method()
        );
        $decision = self::decide(
            new ApiAccessPolicy($settings),
            new CreatorJwt(),
            $route,
            $this->requestToken($CI)
        );

        if ($decision['allowed']) {
            return;
        }

        SecurityLog::write($decision['code'] === 401 ? 'api_unauthenticated' : 'api_forbidden', array(
            'route'   => $route,
            'reason'  => $decision['reason'],
            'aud'     => $decision['claims']['aud'] ?? $decision['audience'],
            'role'    => isset($decision['claims']['role']) && is_scalar($decision['claims']['role']) ? (string) $decision['claims']['role'] : null,
            'user_id' => $decision['claims']['ID'] ?? null,
            'branch'  => $decision['claims']['branchID'] ?? null,
            'schema'  => $decision['claims']['schema_name'] ?? null,
        ));

        $this->deny($CI, $decision['code']);
    }

    /**
     * Pure decision function (unit-tested).
     *
     * @return array{allowed:bool, code:int, reason:string, audience:?string, claims:array}
     */
    public static function decide(ApiAccessPolicy $policy, CreatorJwt $jwt, string $route, ?string $token): array
    {
        $rule = $policy->resolve($route);
        if ($rule === ApiAccessPolicy::PUBLIC_ACCESS) {
            return array('allowed' => true, 'code' => 200, 'reason' => 'public', 'audience' => null, 'claims' => array());
        }

        if ($token === null || trim($token) === '') {
            return array('allowed' => false, 'code' => 401, 'reason' => 'token_missing', 'audience' => null, 'claims' => array());
        }

        try {
            $claims = (array) $jwt->DecodeToken($token);
        } catch (Throwable $e) {
            return array('allowed' => false, 'code' => 401, 'reason' => 'token_invalid: ' . $e->getMessage(), 'audience' => null, 'claims' => array());
        }

        $audience = $jwt->audienceOf($claims);
        if (!ApiAccessPolicy::allows($rule, $audience)) {
            return array('allowed' => false, 'code' => 403, 'reason' => 'audience_not_allowed', 'audience' => $audience, 'claims' => $claims);
        }

        return array('allowed' => true, 'code' => 200, 'reason' => 'allowed', 'audience' => $audience, 'claims' => $claims);
    }

    /**
     * Authorization header first. Some legacy endpoints (api/Public_data)
     * take the token as a "token" query/form/JSON field instead.
     */
    private function requestToken($CI): ?string
    {
        $CI->load->helper('jwt_auth');
        $header = jwt_get_authorization_header();
        if (is_string($header) && trim($header) !== '' && stripos(trim($header), 'Basic ') !== 0) {
            return $header;
        }

        foreach (array($CI->input->get('token'), $CI->input->post('token')) as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        $body = json_decode((string) $CI->input->raw_input_stream, true);
        if (is_array($body) && isset($body['token']) && is_string($body['token']) && $body['token'] !== '') {
            return $body['token'];
        }

        return null;
    }

    private function deny($CI, int $code)
    {
        $message = $code === 401 ? 'Unauthorized' : 'Forbidden';
        $CI->output
            ->set_status_header($code)
            ->set_content_type('application/json')
            ->set_output(json_encode(array(
                'status'  => $code,
                'Status'  => 'Failed',
                'message' => $message,
                'msg'     => $code === 401 ? 'Please login again.' : 'You are not allowed to access this resource.',
            )))
            ->_display();

        exit;
    }
}
