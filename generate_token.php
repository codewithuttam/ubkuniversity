<?php
// Mock CI environment to load libraries
define('BASEPATH', 'system/');
define('APPPATH', 'application/');
define('ENVIRONMENT', 'development');

// Mock get_instance if needed by library (though JWT usually doesn't need it if static)
// But CreatorJwt might depend on CI
// Let's check CreatorJwt.php content again.
// It requires APPPATH . '/libraries/JWT.php';
// And it uses JWT::encode. It doesn't seem to use CI instance.

require_once 'application/libraries/JWT.php';

class CreatorJwt
{
    private $key = "1234567890qwertyuiopmnbvcxzasdfghjkl"; 
    public function GenerateToken($data)
    {          
        $jwt = JWT::encode($data, $this->key);
        return $jwt;
    }
}

$jwt = new CreatorJwt();
$tokenData = [
    'branchID' => 1,
    'role' => 'school',
    'uniqueId' => 'test@branch.com',
    'timeStamp' => date('Y-m-d H:i:s')
];

$token = $jwt->GenerateToken($tokenData);
echo "Bearer " . $token;
?>
