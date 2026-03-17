<?php
// Set credentials as per config/database.php for development environment
$host = '127.0.0.1';
$user = 'root';
$pass = 'ubk@12345';
$port = 3307;
$db = 'multi_database';

$mysqli = new mysqli($host, $user, $pass, '', $port);

if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error . "\n");
}

echo "Connected successfully to MySQL.\n";

// Create master database if not exists
if ($mysqli->query("CREATE DATABASE IF NOT EXISTS `$db`")) {
    echo "Database $db checked/created.\n";
} else {
    echo "Error creating database: " . $mysqli->error . "\n";
}

$mysqli->select_db($db);

// Create master_table
$sql = "CREATE TABLE IF NOT EXISTS `master_table` ( 
   `branch_id` int NOT NULL AUTO_INCREMENT, 
   `branch_name` varchar(100) NOT NULL, 
   `email` varchar(200) NOT NULL, 
   `password` text NOT NULL, 
   `location_name` varchar(255) NOT NULL, 
   `conatct_person` varchar(255) NOT NULL, 
   `conatct_number` varchar(100) NOT NULL, 
   `status` enum('Active','Deactive','Demo') NOT NULL, 
   `type_branch` enum('single_branch','Multi_branch') NOT NULL DEFAULT 'single_branch', 
   `genrall_settings` enum('Incomplete','Complete') NOT NULL DEFAULT 'Incomplete', 
   `branch_logo` varchar(255) NOT NULL, 
   `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP, 
   `start_date` date DEFAULT NULL, 
   `per_student_cost` decimal(10,2) DEFAULT NULL, 
   `admin_commission` decimal(10,2) DEFAULT NULL, 
   `next_payment_date` date NOT NULL, 
   `schema_name` varchar(255) DEFAULT NULL, 
   PRIMARY KEY (`branch_id`) 
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;";

if ($mysqli->query($sql) === TRUE) {
    echo "Table master_table checked/created.\n";
} else {
    echo "Error creating table: " . $mysqli->error . "\n";
}

// Insert dummy data
$check = $mysqli->query("SELECT * FROM master_table WHERE branch_id = 1");
if ($check && $check->num_rows == 0) {
    $insert = "INSERT INTO `master_table` 
    (`branch_id`, `branch_name`, `email`, `password`, `location_name`, `conatct_person`, `conatct_number`, `status`, `type_branch`, `genrall_settings`, `branch_logo`, `next_payment_date`, `schema_name`) 
    VALUES 
    (1, 'Test Branch', 'test@branch.com', 'password', 'Test Location', 'Test Person', '1234567890', 'Active', 'single_branch', 'Complete', 'logo.png', '2026-01-01', 'tenant_db_1')";
    
    if ($mysqli->query($insert) === TRUE) {
        echo "Inserted test record for branch_id 1 (schema: tenant_db_1).\n";
    } else {
        echo "Error inserting record: " . $mysqli->error . "\n";
    }
} else {
    echo "Record for branch_id 1 already exists.\n";
    // Update just in case
    $mysqli->query("UPDATE master_table SET schema_name = 'tenant_db_1' WHERE branch_id = 1");
}

// Create Tenant Database
$tenant_db = 'tenant_db_1';
if ($mysqli->query("CREATE DATABASE IF NOT EXISTS `$tenant_db`")) {
    echo "Database $tenant_db checked/created.\n";
} else {
    echo "Error creating tenant database: " . $mysqli->error . "\n";
}

$mysqli->close();
?>
