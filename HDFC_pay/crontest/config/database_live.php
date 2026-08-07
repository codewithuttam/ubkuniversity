<?php
class DatabaseConn
{
    private $host = '103.53.43.45';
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
