<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

class NoticeBoardModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
        $this->load->model('NotificationModel');
        $this->load->model('StudentBasicInfo');
    }

    public function sendStudentNotice(array $data, int $branchID, int $staffID)
    {
        $message = [
            'message' => $data['message'],
            'title' => $data['title'],
            'is_class' => $data['is_class'],
            'visible_student' => 'yes',
            'is_active' => 'yes',
            'created_by' => $branchID,
            'created_id' => $branchID,
            'is_individual' => $data['is_individual'],
            'publish_date' => date('Y-m-d'),
            'session_id' => $data['session_id'],
            'date' => $data['date'],
            'file' => $data['file'],
        ];
        $this->db->insert('notices', $message);
        $messageID = $this->db->insert_id();
        if (!empty($data['student_ids']) && $data['is_individual'] == 1) {
            return $this->sendIndividualNotice($data['student_ids'], $messageID);
        }
        if (!empty($data['classArr'])) {
            return $this->sendClassNotice($data['classArr'], $messageID, $branchID);
        }
    }
    private function sendIndividualNotice(array $student_ids, int $messageID)
    {
        $this->db->trans_start();
        foreach ($student_ids as $studentId) {
            $individualMessage = [
                'fk_notice_id' => $messageID,
                'fk_student_id' => $studentId,
            ];
            $this->db->insert('individual_notice', $individualMessage);
        }

        $this->db->trans_complete();

        if ($this->db->trans_status() === false) {
            return [];
        }
        $this->db->select('students.device_token,students.guardian_phone');
        $this->db->from('students');
        $this->db->where_in('id', $student_ids);
        return $this->db->get()->result_array();
    }
    private function sendClassNotice(array $data, int $messageID, int $branchID)
    {
        $tokenList = [];
        foreach ($data as $classArr) {
            foreach ($classArr['section_ids'] as $section_id) {
                $classMessageData = [
                    'fk_notice_id' => $messageID,
                    'class_id' => $classArr['class_id'],
                    'section_id' => $section_id,
                ];

                $this->db->insert('class_notice', $classMessageData);
            }
            $token =  $this->NotificationModel->getpushNotificationBydeviceTokenByClassSection($branchID, $classArr['class_id'], $classArr['section_ids']);
            array_push($tokenList, $token[0]);
        }
        return $tokenList;
    }
    public function getNoticeBoardListSchool(int $studentID, int $classId, int $sectionId, int $activeSessionId, mixed $duration, int $offset, int $perPage)
    {
        if ($studentID != 0) {
           return  $this->getStudentNotice($studentID, $activeSessionId, $offset, $perPage);
        }
       else {
            return $this->getNoticeBoardListClass($classId, $sectionId, $activeSessionId, $duration, $offset, $perPage);
        }
    }
    public function getStudentNotice(int $studentID, int $activeSessionId, int $offset, int $perPage)
    {

        $studentBasicData = $this->StudentBasicInfo->getStudentBasicData($studentID, $activeSessionId);
        if (empty($studentBasicData)) {
            return [];
        }
        $classId   = $studentBasicData['class_id'];
        $sectionId = $studentBasicData['section_id'];
        $this->db->select('
                notices.*,
                individual_notice.id AS individual_notice_id,
                class_notice.id AS class_notice_id
            ');
        $this->db->from('notices');
        $this->db->where('notices.session_id', $activeSessionId);
        $this->db->join(
            'individual_notice',
            'notices.id = individual_notice.fk_notice_id',
            'left'
        );
        $this->db->join(
            'class_notice',
            'notices.id = class_notice.fk_notice_id
        AND class_notice.class_id = ' . $this->db->escape($classId) . '
        AND class_notice.section_id = ' . $this->db->escape($sectionId),
            'left'
        );
        $this->db->group_start();
        $this->db->where('individual_notice.fk_student_id', $studentID);
        $this->db->or_group_start();
        $this->db->where('class_notice.class_id', $classId);
        $this->db->where('class_notice.section_id', $sectionId);
        $this->db->group_end();
        $this->db->group_end();
        $this->db->order_by('notices.id', 'DESC');
        if ($perPage > 0) {
            $this->db->limit($perPage, $offset);
        }
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getNoticeBoardListClass(int $classId, int $sectionId, int $activeSessionId, mixed $duration, int $offset, int $perPage)
    {
        $this->db->distinct();
        $startDate = $duration[0];
        $endDate = $duration[1];
        $this->db->select('notices.*');
        $this->db->from('notices');
        $this->db->join('class_notice','notices.id = class_notice.fk_notice_id','left');
        $this->db->where('notices.session_id', $activeSessionId);
        if (!empty($startDate) && !empty($endDate)) {
            $this->db->where("DATE(notices.date) BETWEEN '$startDate' AND '$endDate'");
        }
        if($classId != 0) {
            $this->db->where('class_notice.class_id', $classId);
        }
        if($sectionId != 0) {
            $this->db->where('class_notice.section_id', $sectionId);
        }
        if ($perPage > 0) {
            $this->db->limit($perPage, $offset);
        }
        $this->db->order_by('notices.id', 'DESC');
        

        $query = $this->db->get();
        return $query->result_array();
    }
    public function deleteNotice(int $noticeId, int $activeSessionId)
    {
        $notice = $this->db->get_where('notices', ['id' => $noticeId, 'session_id' => $activeSessionId])->row_array();
        if (empty($notice)) {
            return false;
        }
        $this->db->trans_start();
        $this->db->delete('individual_notice', ['fk_notice_id' => $noticeId]);
        $this->db->delete('class_notice', ['fk_notice_id' => $noticeId]);
        $this->db->delete('notices', ['id' => $noticeId]);
        $this->db->trans_complete();
        return $this->db->trans_status();
    }
}
