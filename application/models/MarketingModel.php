<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class MarketingModel extends CI_Model
{
   public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function fetchtasklist($branchID,$staffID)
    {
        $this->db->select('*');
        $this->db->from('task');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fk_staffID', $staffID);
        $this->db->order_by('created_at', 'DESC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
           return false;
        }
    }
    public function updatetaskStatus($task,$taskid)
    {
        $this->db->select('*');
        $this->db->from('task_status');
        $this->db->where('fk_taskID', $taskid);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            $id = $query->row()->id;
            $this->db->where('id', $id);
            $this->db->update('task_status', $task);
            return true;
        }else
        {
           return false;
        }
    }

    public function fetchtaskstatuslist($branchID, $staffID)
    {
        $this->db->select('*');
        $this->db->from('task');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fk_staffID', $staffID);
        $query = $this->db->get();
        $tasks = $query->result_array();

        $totalTasks = count($tasks);
        $completedTasks = 0;
        $pendingTasks = 0;

        foreach ($tasks as $task) {
            if ($task['status'] == 'completed') {
                $completedTasks++;
            } else {
                $pendingTasks++;
            }
        }
        $taskStatusSummary = array(
            'total_tasks' => $totalTasks,
            'completed_tasks' => $completedTasks,
            'pending_tasks' => $pendingTasks
        );

        return $taskStatusSummary;
    }

    public function taskallstatusForstaff($taskID)
    {
        $this->db->select('*');
        $this->db->from('task_status');
        $this->db->where('fk_taskID', $taskID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
           return false;
        }
    }
    // public function fetchtaskcountforOneweek($branchID, $staffID)
    // {
    //     $this->db->select('DATE(task.created_at) as task_date, COUNT(*) as total_tasks');
    //     $this->db->select("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_tasks", false);
    //     $this->db->select("SUM(CASE WHEN status != 'completed' THEN 1 ELSE 0 END) as pending_tasks", false);
    //     $this->db->from('task');
    //     $this->db->where("created_at >= DATE_SUB(NOW(),INTERVAL 7 DAY)", null, FALSE);
    //     $this->db->where('fk_branchID', $branchID);
    //     $this->db->where('fk_staffID', $staffID);
    //     $this->db->group_by('task_date');
    //     $query = $this->db->get();
    //     $result=$query->num_rows();
    //     if($result > 0){  
    //         return $query->result_array();
    //     }else
    //     {
    //         return false;
    //     }
    // }
    public function fetchtaskcountforOneweek($branchID, $staffID)
    {
        $this->db->select('DATE(task.created_at) as task_date, COUNT(*) as total_tasks');
        $this->db->select("SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_tasks", false);
        $this->db->select("SUM(CASE WHEN status != 'completed' THEN 1 ELSE 0 END) as pending_tasks", false);
        $this->db->from('task');
        $this->db->where("created_at >= DATE_SUB(NOW(),INTERVAL 8 DAY)", null, FALSE);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fk_staffID', $staffID);
        $this->db->group_by('task_date');
        $query = $this->db->get();
        $taskStatusList = $query->result_array();
        $formattedTaskStatusList = array();

        foreach ($taskStatusList as $taskStatus) {
            $taskStatus['day_name'] = date('D', strtotime($taskStatus['task_date']));
            $formattedTaskStatusList[] = $taskStatus;
        }
        return $formattedTaskStatusList;
    }
    public function targetExamdropdown($branchID)
    {
        $this->db->select('exam_name,id');
        $this->db->from('traget_exam');
        $this->db->where('branch_id', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if($result > 0){
            return $query->result_array();
        }else
        {
           return false;
        }
    }
}
?>
