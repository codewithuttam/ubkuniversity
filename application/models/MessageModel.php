<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/

class MessageModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
        $this->load->model('NotificationModel');
        $this->load->model('StudentBasicInfo');
    }

    public function sendStudentMessage(array $data, int $branchID, int $staffID)
    {
        $message = [
            'fk_branchID' => $branchID,
            'fk_staffID' => $staffID,
            'message' => $data['message'],
            'title' => $data['title'],
            'is_class' => $data['is_class'],
            'is_individual' => $data['is_individual'],
        ];
        $this->db->insert('messages', $message);
        $messageID = $this->db->insert_id();
        if (!empty($data['student_ids']) && $data['is_individual'] == 1) {
            return $this->sendIndividualMessage($data['student_ids'], $staffID, $messageID);
        } else {
            return $this->sendClassMessage($data['classArr'], $messageID, $branchID);
        }
    }
    private function sendIndividualMessage(array $student_ids, int $staffID, int $messageID)
    {
        $this->db->trans_start();
        foreach ($student_ids as $studentId) {
            $individualMessage = [
                'staff_id' => $staffID,
                'message_id' => $messageID,
                'student_id' => $studentId,
            ];
            $this->db->insert('individual_message', $individualMessage);
        }

        $this->db->trans_complete();

        if ($this->db->trans_status() === false) {
            return [];
        }
        $this->db->select('device_token,students.guardian_phone');
        $this->db->from('students');
        $this->db->where_in('id', $student_ids);
        return $this->db->get()->result_array();
    }
    private function sendClassMessage(array $data, int $messageID, int $branchID)
    {
        foreach ($data['section_ids'] as $section_id) {
            $classMessageData = [
                'message_id' => $messageID,
                'class_id' => $data['class_id'],
                'section_id' => $section_id,
            ];

            $this->db->insert('class_message', $classMessageData);
        }
        return $this->NotificationModel->getpushNotificationBydeviceTokenByClassSection($branchID, $data['class_id'], $data['section_ids']);
    }
    public function getStudentMessage(int $studentID, int $activeSessionId, int $offset, int $perPage)
    {

        $studentBasicData = $this->StudentBasicInfo->getStudentBasicData($studentID, $activeSessionId);
        if (empty($studentBasicData)) {
            return [];
        }
        $classId   = $studentBasicData['class_id'];
        $sectionId = $studentBasicData['section_id'];
        $this->db->select('
                messages.*,
                individual_message.id AS individual_message_id,
                class_message.id AS class_message_id
            ');
        $this->db->from('messages');
        $this->db->join(
            'individual_message',
            'messages.id = individual_message.message_id',
            'left'
        );
        $this->db->join(
            'class_message',
                'messages.id = class_message.message_id
        AND class_message.class_id = ' . $this->db->escape($classId) . '
        AND class_message.section_id = ' . $this->db->escape($sectionId),
                'left'
        );
        $this->db->group_start();
        $this->db->where('individual_message.student_id', $studentID);
        $this->db->or_group_start();
        $this->db->where('class_message.class_id', $classId);
        $this->db->where('class_message.section_id', $sectionId);
        $this->db->group_end();
        $this->db->group_end();
        $this->db->order_by('messages.id', 'DESC');
        if ($perPage > 0) {
            $this->db->limit($perPage, $offset);
        }
        $query = $this->db->get();
        return $query->result_array();
    }
}
