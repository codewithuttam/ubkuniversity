<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

use Predis\Client;

class RedisLib
{
    protected $client;
    protected $available = false;

    public function __construct()
    {
        $host = config_item('redis_host');
        $port = config_item('redis_port');
        $password = config_item('redis_password');
        $database = config_item('redis_database');

        $parameters = array(
            'scheme' => 'tcp',
            'host' => $host,
            'port' => (int) $port,
        );

        $timeout = config_item('redis_timeout');
        if (!empty($timeout)) {
            $parameters['timeout'] = (float) $timeout;
        }

        if ($password !== null && $password !== '') {
            $parameters['password'] = $password;
        }

        if ($database !== null && $database !== '') {
            $parameters['database'] = (int) $database;
        }

        $this->client = new Client($parameters);
        $this->available = true;
    }

    public function getClient()
    {
        return $this->client;
    }

    public function set($key, $value, $ttl = null)
    {
        if (!$this->available) {
            return false;
        }

        if ($ttl !== null) {
            try {
                return $this->client->setex($key, (int) $ttl, $value);
            } catch (\Exception $e) {
                return false;
            }
        }

        try {
            return $this->client->set($key, $value);
        } catch (\Exception $e) {
            return false;
        }
    }

    public function get($key)
    {
        if (!$this->available) {
            return null;
        }

        try {
            return $this->client->get($key);
        } catch (\Exception $e) {
            return null;
        }
    }

    public function delete($key)
    {
        if (!$this->available) {
            return 0;
        }

        try {
            return $this->client->del(array($key));
        } catch (\Exception $e) {
            return 0;
        }
    }

    public function has($key)
    {
        if (!$this->available) {
            return false;
        }

        try {
            return $this->client->exists($key) > 0;
        } catch (\Exception $e) {
            return false;
        }
    }
}
