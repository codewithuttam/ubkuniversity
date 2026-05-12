<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Timetable persistence layer.
 */
class Timetable_model extends CI_Model
{
    private const TABLE_MASTER = 'timetable_master';
    private const TABLE_DETAILS = 'timetable_details';
    private const INDEX_CLASS_DAY = 'idx_class_day';
    private const INDEX_TEACHER_DAY = 'idx_teacher_day';
    private const INDEX_ORDER_NO = 'idx_order_no';
    private const INDEX_TIME_CHECK = 'idx_time_check';
    private const UNIQUE_CLASS_SECTION = 'uq_class_section';

    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->dbforge();
    }

    /**
     * @return void
     */
    public function ensureTablesExist(): void
    {
        if (!$this->db->table_exists(self::TABLE_MASTER)) {
            $this->createMasterTable();
        }

        if (!$this->db->table_exists(self::TABLE_DETAILS)) {
            $this->createDetailsTable();
        }

        $this->ensureMasterIndexes();
        $this->ensureDetailsIndexes();
    }

    /**
     * @param int $classId
     * @param int $sectionId
     * @return array<string, mixed>|null
     */
    public function getMaster(int $classId, int $sectionId): ?array
    {
     $this->ensureTablesExist();

        $query = $this->db
            ->select('id, class_id, section_id, session_id, created_at')
            ->from(self::TABLE_MASTER)
            ->where('class_id', $classId)
            ->where('section_id', $sectionId)
            ->limit(1)
            ->get();

        if ($query === false) {
            $error = $this->db->error();
            throw new RuntimeException((string) ($error['message'] ?? 'Failed to fetch timetable master'));
        }

        if ($query->num_rows() === 0) {
            return null;
        }

        return (array) $query->row_array();
    }

    /**
     * @param int $classId
     * @param int $sectionId
     * @param string $academicYear
     * @return int
     */
    public function getOrCreateMaster(int $classId, int $sectionId, string $academicYear): int
    {
        $this->ensureTablesExist();

        $existing = $this->getMaster($classId, $sectionId);
        if ($existing !== null) {
            $updated = $this->db
                ->set('session_id', $academicYear)
                ->where('id', (int) $existing['id'])
                ->update(self::TABLE_MASTER);

            if ($updated === false) {
                $error = $this->db->error();
                throw new RuntimeException((string) ($error['message'] ?? 'Failed to update timetable master'));
            }

            return (int) $existing['id'];
        }

        $inserted = $this->db->insert(
            self::TABLE_MASTER,
            array(
                'class_id' => $classId,
                'section_id' => $sectionId,
                'session_id' => $academicYear,
                'created_at' => date('Y-m-d H:i:s'),
            )
        );

        if ($inserted === false) {
            $error = $this->db->error();
            throw new RuntimeException((string) ($error['message'] ?? 'Failed to insert timetable master'));
        }

        $id = (int) $this->db->insert_id();
        if ($id <= 0) {
            throw new RuntimeException('Failed to get inserted timetable master id');
        }

        return $id;
    }

    /**
     * @param int $masterId
     * @return void
     */
    public function deleteTimetableRows(int $masterId): void
    {
        $this->ensureTablesExist();

        $deleted = $this->db->where('timetable_master_id', $masterId)->delete(self::TABLE_DETAILS);
        if ($deleted === false) {
            $error = $this->db->error();
            throw new RuntimeException((string) ($error['message'] ?? 'Failed to delete timetable rows'));
        }
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @param int $batchSize
     * @return void
     */
    public function bulkInsertRows(array $rows, int $batchSize = 500): void
    {
       $this->ensureTablesExist();

        if ($rows === array()) {
            return;
        }

        $chunks = array_chunk($rows, $batchSize);
        foreach ($chunks as $chunk) {
            $inserted = $this->db->insert_batch(self::TABLE_DETAILS, $chunk);
            if ($inserted === false) {
                $error = $this->db->error();
                throw new RuntimeException((string) ($error['message'] ?? 'Failed to insert timetable rows'));
            }
        }
    }

    /**
     * @param int $masterId
     * @return array<int, array<string, mixed>>
     */
    public function getClassTimetable(int $masterId): array
    {
       $this->ensureTablesExist();

        $query = $this->db
            ->select(
                'timetable_details.id,
                timetable_details.day_name,
                timetable_details.order_no,
                timetable_details.subject_id,
                timetable_details.teacher_id,
                timetable_details.room_no,
                timetable_details.time_from,
                timetable_details.time_to,
                timetable_details.is_break,
                subjects.name as subject_name,
                CONCAT(staff.name, " ", staff.surname) as teacher_full_name'
            )
            ->from(self::TABLE_DETAILS)
            ->join('subjects', 'subjects.id = timetable_details.subject_id', 'left')
            ->join('staff', 'staff.id = timetable_details.teacher_id', 'left')
            ->where('timetable_details.timetable_master_id', $masterId)
            ->order_by('timetable_details.day_name', 'ASC')
            ->order_by('timetable_details.order_no', 'ASC')
            ->get();

        return $query ? (array) $query->result_array() : array();
    }

    /**
     * @param int $teacherId
     * @return array<int, array<string, mixed>>
     */
    public function getTeacherTimetable(int $teacherId): array
    {
        $this->ensureTablesExist();

        $query = $this->db
            ->select(
                'timetable_details.id,
                timetable_details.day_name,
                timetable_details.order_no,
                timetable_details.subject_id,
                timetable_details.teacher_id,
                timetable_details.room_no,
                timetable_details.time_from,
                timetable_details.time_to,
                timetable_details.is_break,
                timetable_master.class_id,
                timetable_master.section_id,
                timetable_master.session_id,
                classes.class as class_name,
                sections.section as section_name,
                subjects.name as subject_name'
            )
            ->from(self::TABLE_DETAILS)
            ->join(self::TABLE_MASTER, 'timetable_master.id = timetable_details.timetable_master_id', 'inner')
            ->join('classes', 'classes.id = timetable_master.class_id', 'left')
            ->join('sections', 'sections.id = timetable_master.section_id', 'left')
            ->join('subjects', 'subjects.id = timetable_details.subject_id', 'left')
            ->where('timetable_details.teacher_id', $teacherId)
            ->order_by('timetable_details.day_name', 'ASC')
            ->order_by('timetable_details.time_from', 'ASC')
            ->get();

        return $query ? (array) $query->result_array() : array();
    }

    /**
     * @param int $teacherId
     * @param string $dayName
     * @param string $timeFrom
     * @param string $timeTo
     * @param int|null $excludeMasterId
     * @return bool
     */
    public function checkTeacherConflict(
        int $teacherId,
        string $dayName,
        string $timeFrom,
        string $timeTo,
        ?int $excludeMasterId = null
    ): bool {
        $this->ensureTablesExist();

        $this->db
            ->select('id')
            ->from(self::TABLE_DETAILS)
            ->where('teacher_id', $teacherId)
            ->where('day_name', $dayName)
            ->where('is_break', 0)
            ->where('time_from <', $timeTo)
            ->where('time_to >', $timeFrom);

        if ($excludeMasterId !== null) {
            $this->db->where('timetable_master_id !=', $excludeMasterId);
        }

        $query = $this->db->limit(1)->get();
        return $query ? $query->num_rows() > 0 : false;
    }

    /**
     * @param int $masterId
     * @param string $dayName
     * @param string $timeFrom
     * @param string $timeTo
     * @return bool
     */
    public function checkClassConflict(int $masterId, string $dayName, string $timeFrom, string $timeTo): bool
    {
        $this->ensureTablesExist();

        $query = $this->db
            ->select('id')
            ->from(self::TABLE_DETAILS)
            ->where('timetable_master_id', $masterId)
            ->where('day_name', $dayName)
            ->where('is_break', 0)
            ->where('time_from <', $timeTo)
            ->where('time_to >', $timeFrom)
            ->limit(1)
            ->get();

        return $query ? $query->num_rows() > 0 : false;
    }

    /**
     * @param int $masterId
     * @return void
     */
    public function deleteMaster(int $masterId): void
    {
        $this->ensureTablesExist();

        $this->deleteTimetableRows($masterId);
        $deleted = $this->db->where('id', $masterId)->delete(self::TABLE_MASTER);
        if ($deleted === false) {
            $error = $this->db->error();
            throw new RuntimeException((string) ($error['message'] ?? 'Failed to delete timetable master'));
        }
    }

    /**
     * @return void
     */
    private function createMasterTable(): void
    {
        $this->dbforge->add_field(array(
            'id' => array(
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
                'auto_increment' => true,
            ),
            'class_id' => array(
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
            ),
            'section_id' => array(
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
            ),
            'session_id' => array(
                'type' => 'INT',
                 'constraint' => 11,
                 'unsigned' => true,
            ),
            'created_at' => array(
                'type' => 'DATETIME',
                'null' => true,
            ),
        ));

        $this->dbforge->add_key('id', true);
        $created = $this->dbforge->create_table(self::TABLE_MASTER, true);
        if ($created === false) {
            throw new RuntimeException('Failed to create timetable_master table');
        }
    }

    /**
     * @return void
     */
    private function createDetailsTable(): void
    {
        $this->dbforge->add_field(array(
            'id' => array(
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
                'auto_increment' => true,
            ),
            'timetable_master_id' => array(
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
            ),
            'day_name' => array(
                'type' => 'VARCHAR',
                'constraint' => 12,
            ),
            'order_no' => array(
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
            ),
            'subject_id' => array(
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
                'null' => true,
            ),
            'teacher_id' => array(
                'type' => 'INT',
                'constraint' => 11,
                'unsigned' => true,
                'null' => true,
            ),
            'room_no' => array(
                'type' => 'VARCHAR',
                'constraint' => 50,
                'null' => true,
            ),
            'time_from' => array(
                'type' => 'TIME',
            ),
            'time_to' => array(
                'type' => 'TIME',
            ),
            'is_break' => array(
                'type' => 'TINYINT',
                'constraint' => 1,
                'default' => 0,
            ),
            'created_at' => array(
                'type' => 'DATETIME',
                'null' => true,
            ),
            'updated_at' => array(
                'type' => 'DATETIME',
                'null' => true,
            ),
        ));

        $this->dbforge->add_key('id', true);
        $created = $this->dbforge->create_table(self::TABLE_DETAILS, true);
        if ($created === false) {
            throw new RuntimeException('Failed to create timetable_details table');
        }
    }

    /**
     * @return void
     */
    private function ensureMasterIndexes(): void
    {
        $this->ensureUniqueKey(self::TABLE_MASTER, self::UNIQUE_CLASS_SECTION, array('class_id', 'section_id'));
    }

    /**
     * @return void
     */
    private function ensureDetailsIndexes(): void
    {
        $this->ensureIndex(self::TABLE_DETAILS, self::INDEX_CLASS_DAY, array('timetable_master_id', 'day_name'));
        $this->ensureIndex(self::TABLE_DETAILS, self::INDEX_TEACHER_DAY, array('teacher_id', 'day_name'));
        $this->ensureIndex(self::TABLE_DETAILS, self::INDEX_ORDER_NO, array('timetable_master_id', 'day_name', 'order_no'));
        $this->ensureIndex(self::TABLE_DETAILS, self::INDEX_TIME_CHECK, array('day_name', 'time_from', 'time_to'));
    }

    /**
     * @param string $table
     * @param string $indexName
     * @param array<int, string> $columns
     * @return void
     */
    private function ensureIndex(string $table, string $indexName, array $columns): void
    {
        if ($this->indexExists($table, $indexName)) {
            return;
        }

        $sql = 'CREATE INDEX `' . $indexName . '` ON `' . $table . '` (' . $this->buildColumnList($columns) . ')';
        $created = $this->db->query($sql);
        if ($created === false) {
            $error = $this->db->error();
            throw new RuntimeException((string) ($error['message'] ?? 'Failed to create index ' . $indexName));
        }
    }

    /**
     * @param string $table
     * @param string $indexName
     * @param array<int, string> $columns
     * @return void
     */
    private function ensureUniqueKey(string $table, string $indexName, array $columns): void
    {
        if ($this->indexExists($table, $indexName)) {
            return;
        }

        $sql = 'ALTER TABLE `' . $table . '` ADD UNIQUE KEY `' . $indexName . '` (' . $this->buildColumnList($columns) . ')';
        $created = $this->db->query($sql);
        if ($created === false) {
            $error = $this->db->error();
            throw new RuntimeException((string) ($error['message'] ?? 'Failed to create unique key ' . $indexName));
        }
    }

    /**
     * @param string $table
     * @param string $indexName
     * @return bool
     */
    private function indexExists(string $table, string $indexName): bool
    {
        $query = $this->db->query('SHOW INDEX FROM `' . $table . '` WHERE Key_name = ' . $this->db->escape($indexName));
        if ($query === false) {
            return false;
        }

        return $query->num_rows() > 0;
    }

    /**
     * @param array<int, string> $columns
     * @return string
     */
    private function buildColumnList(array $columns): string
    {
        $escaped = array();
        foreach ($columns as $column) {
            $escaped[] = '`' . $column . '`';
        }

        return implode(', ', $escaped);
    }
}
