<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Resolves which login audiences (see CreatorJwt::AUDIENCES) may call a
 * routed controller method, from application/config/api_access.php.
 *
 * Rule keys are lower-case and matched against the *resolved* route
 * (router directory + class + method), so every URL alias / custom route to
 * the same method gets the same policy. Lookup order, most specific first:
 *   "api/student/login::studentlogin"   exact method
 *   "api/student/login"                 whole controller
 *   "api/student/studentapp/", "api/student/", "api/"   directory prefixes
 *   default
 * A rule value is either 'public' (no token needed) or a list of audiences.
 */
class ApiAccessPolicy
{
    public const PUBLIC_ACCESS = 'public';

    /** @var array<string, string|string[]> */
    private $rules;

    /** @var string[] */
    private $default;

    public function __construct(array $params = array())
    {
        $rules = isset($params['rules']) && is_array($params['rules']) ? $params['rules'] : array();
        $this->rules = array();
        foreach ($rules as $key => $policy) {
            $this->rules[strtolower((string) $key)] = $policy;
        }
        $this->default = isset($params['default']) && is_array($params['default']) ? array_values($params['default']) : array();
    }

    public static function routeKey(?string $directory, ?string $class, ?string $method): string
    {
        $directory = strtolower(trim(str_replace('\\', '/', (string) $directory), '/'));
        $prefix = $directory === '' ? '' : $directory . '/';

        return $prefix . strtolower((string) $class) . '::' . strtolower((string) ($method ?: 'index'));
    }

    /**
     * @return string|string[] 'public' or the list of allowed audiences
     */
    public function resolve(string $routeKey)
    {
        $routeKey = strtolower($routeKey);
        if (isset($this->rules[$routeKey])) {
            return $this->rules[$routeKey];
        }

        $controller = strstr($routeKey, '::', true);
        $controller = $controller === false ? $routeKey : $controller;
        if (isset($this->rules[$controller])) {
            return $this->rules[$controller];
        }

        $segments = explode('/', $controller);
        array_pop($segments);
        while (!empty($segments)) {
            $prefix = implode('/', $segments) . '/';
            if (isset($this->rules[$prefix])) {
                return $this->rules[$prefix];
            }
            array_pop($segments);
        }

        return $this->default;
    }

    /**
     * @param string|string[] $policy
     */
    public static function allows($policy, string $audience): bool
    {
        if ($policy === self::PUBLIC_ACCESS) {
            return true;
        }

        return is_array($policy) && in_array($audience, $policy, true);
    }
}
