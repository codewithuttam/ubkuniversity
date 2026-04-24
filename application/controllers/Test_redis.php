<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class Test_redis extends CI_Controller {

    public function index()
    {
        echo "<h1>Redis Connection Test</h1>";
        
        // 1. Check if Redis extension is loaded
        if (!extension_loaded('redis')) {
            echo "<p style='color:red'>PHP Redis extension is NOT loaded.</p>";
        } else {
            echo "<p style='color:green'>PHP Redis extension is loaded.</p>";
        }

        // 2. Show Configuration
        echo "<h2>Configuration</h2>";
        $this->config->load('config');
        $redis_host = $this->config->item('redis_host');
        $redis_port = $this->config->item('redis_port');
        $redis_password = $this->config->item('redis_password');
        
        echo "Host: " . $redis_host . "<br>";
        echo "Port: " . $redis_port . "<br>";
        echo "Password: " . ($redis_password ? '******' : 'None') . "<br>";

        // 3. Test Connection using RedisLib (Predis)
        echo "<h2>Connection Test (RedisLib/Predis)</h2>";
        try {
            // Load the library
            // Assuming RedisLib is in application/libraries/RedisLib.php
            // Since it's a custom library, we might need to load it manually or via CI loader if it follows naming conventions
            
            if (file_exists(APPPATH . 'libraries/RedisLib.php')) {
                require_once APPPATH . 'libraries/RedisLib.php';
                
                // We need to ensure config items are available to the library if it uses config_item() helper
                // config_item() is a CI helper function.
                
                $redisLib = new RedisLib();
                
                // Test Set
                $key = 'test_key_predis';
                $value = 'Hello from Predis!';
                $setResult = $redisLib->set($key, $value);
                
                if ($setResult) {
                     echo "<p style='color:green'>Successfully connected and SET key using RedisLib.</p>";
                     
                     // Test Get
                     $getValue = $redisLib->get($key);
                     echo "Get Value: " . $getValue . "<br>";
                     
                     if ($getValue === $value) {
                         echo "<p style='color:green'>Value matches!</p>";
                     } else {
                         echo "<p style='color:red'>Value mismatch!</p>";
                     }
                     
                } else {
                     echo "<p style='color:red'>Failed to SET key using RedisLib. Connection might be down.</p>";
                }
                
            } else {
                echo "<p style='color:red'>RedisLib.php not found in application/libraries/</p>";
            }

        } catch (Exception $e) {
            echo "<p style='color:red'>Exception: " . $e->getMessage() . "</p>";
            echo "<pre>" . $e->getTraceAsString() . "</pre>";
        }
    }
}
