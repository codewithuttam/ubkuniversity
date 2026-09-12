<?php
/**
 * One-off migration: add report_card_exams.exam_type (periodic_test /
 * half_yearly / annual) to every tenant schema that already has the
 * Report Card Exam Management module's table. New provisioning already
 * gets the column via database/report_card_exam_module.sql - this
 * backfills schemas created before that column was added.
 *
 * Existing rows are backfilled to 'periodic_test' (the least disruptive
 * default) since the column has no prior value to infer from; operators
 * should review and correct classification for existing exams after
 * running this.
 *
 * Usage:
 *   php scripts/migrate_report_card_exams_exam_type.php <schema_name>   # one tenant
 *   php scripts/migrate_report_card_exams_exam_type.php --all           # every tenant in ubk_admin_db.schools
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', true);
}
if (!defined('ENVIRONMENT')) {
    define('ENVIRONMENT', getenv('CI_ENV') ?: 'development');
}
require __DIR__ . '/../application/config/database.php';

$hostname = $db_hostname;
$username = $db_username;
$password = $db_password;
$port     = $db_port;

function migrateSchema(mysqli $conn, string $schema): array
{
    if (!$conn->select_db($schema)) {
        return ['schema' => $schema, 'status' => 'skipped', 'reason' => 'cannot select schema: ' . $conn->error];
    }

    $tableCheck = $conn->query("SHOW TABLES LIKE 'report_card_exams'");
    if (!$tableCheck || $tableCheck->num_rows === 0) {
        return ['schema' => $schema, 'status' => 'skipped', 'reason' => 'no report_card_exams table'];
    }

    $columnCheck = $conn->query("SHOW COLUMNS FROM report_card_exams LIKE 'exam_type'");
    if ($columnCheck && $columnCheck->num_rows > 0) {
        return ['schema' => $schema, 'status' => 'skipped', 'reason' => 'exam_type already exists'];
    }

    if (!$conn->query(
        "ALTER TABLE report_card_exams "
        . "ADD COLUMN exam_type ENUM('periodic_test','half_yearly','annual') NOT NULL DEFAULT 'periodic_test' AFTER exam_code"
    )) {
        return ['schema' => $schema, 'status' => 'error', 'reason' => 'ALTER failed: ' . $conn->error];
    }

    // DEFAULT above only covers new rows during the ALTER; make it explicit for
    // the ones just backfilled so their value doesn't silently rely on the
    // column default (which a later schema change could alter).
    $conn->query("UPDATE report_card_exams SET exam_type = 'periodic_test' WHERE exam_type = ''");
    $affected = $conn->affected_rows;

    return ['schema' => $schema, 'status' => 'ok', 'reason' => "column added, {$affected} existing row(s) backfilled as periodic_test"];
}

$arg = $argv[1] ?? null;
if (!$arg) {
    fwrite(STDERR, "Usage: php " . basename(__FILE__) . " <schema_name>|--all\n");
    exit(1);
}

$conn = mysqli_connect($hostname, $username, $password, '', (int) $port);
if (!$conn) {
    fwrite(STDERR, "Connection failed: " . mysqli_connect_error() . "\n");
    exit(1);
}

$schemas = [];
if ($arg === '--all') {
    if (!$conn->select_db('ubk_admin_db')) {
        fwrite(STDERR, "Cannot select ubk_admin_db: " . $conn->error . "\n");
        exit(1);
    }
    $result = $conn->query("SELECT DISTINCT schema_name FROM schools WHERE schema_name IS NOT NULL AND schema_name != ''");
    while ($row = $result->fetch_assoc()) {
        $schemas[] = $row['schema_name'];
    }
} else {
    $schemas[] = $arg;
}

$results = [];
foreach ($schemas as $schema) {
    $results[] = migrateSchema($conn, $schema);
}

$conn->close();

foreach ($results as $r) {
    printf("[%s] %s - %s\n", strtoupper($r['status']), $r['schema'], $r['reason']);
}

$errors = array_filter($results, fn($r) => $r['status'] === 'error');
if (!empty($errors)) {
    exit(1);
}
