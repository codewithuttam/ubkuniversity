<?php
class DatabaseConn
{
    /*
    'hostname' => '127.0.0.1',
    'username' => 'root',
	'password' => 'ubk@12345',
	
	'username' =>'ubkin6mk_erp_live',
	'password' => '%Zw]esY[k&&r',
	'database' => 'ubkin6mk_erp_livedatabase',
    */
    private $host = 'localhost';
    private $port = '3306';  // Add port property
    private $dbname = 'ubkin6mk_erp_livedatabase';
    private $user = 'ubkin6mk_erp_live';
    private $pass = '%Zw]esY[k&&r';

    public function connect()
    {
        try {
           $dsn = "mysql:host=" . $this->host . ";port=" . $this->port . ";dbname=" . $this->dbname;
            $pdo = new PDO($dsn, $this->user, $this->pass);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            // echo "connected";
            // var_dump($pdo);
            return $pdo;
        } catch (PDOException $e) {

            echo 'ERROR: ' . $e->getMessage();
        }
    }
}
