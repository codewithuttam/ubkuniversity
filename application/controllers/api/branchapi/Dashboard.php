<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}
require_once APPPATH . '/libraries/CreatorJwt.php';

class Dashboard extends MY_Controller
{
    private const DASHBOARD_CACHE_TTL = 300;

    public function __construct()
    {
        parent::__construct();
        $this->objOfJwt = new CreatorJwt();
        $this->load->model('DashboardModel');
        $this->load->helper('Main_helper');
        $this->load->model('CommonModel');
        $this->load->library('RedisLib');
    }

    public function index()
    {
        try {
            $data = array();
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $active_session_raw = isset($jwtData['active_session']) ? $jwtData['active_session'] : null;
            $active_session = is_numeric($active_session_raw) ? intval($active_session_raw) : 0;
            $data['student'] = $this->DashboardModel->gettotalstudent($branchID, $active_session);
            $data['staff'] = $this->DashboardModel->gettotalstaff($branchID);
            $data['teacher'] = $this->DashboardModel->gettotalteacher($branchID);
            $data['student_present'] = $this->DashboardModel->todayattendenceCount($branchID,);
            $data['teacher_present'] = $this->DashboardModel->teacherAttendanceCount($branchID, 3);
            $data['student_absent'] = $this->DashboardModel->todayabsentCount($branchID);
            $teacher_absent = $data['teacher'] - $data['teacher_present'];
            $data['teacher_absent'] = $teacher_absent;
            $data['perday_income'] = $this->DashboardModel->gettodayincome($branchID);
            $data['perday_expense'] = $this->DashboardModel->gettodayexpense();
            $data['monthly_income'] = $this->DashboardModel->getmonthlyincome($branchID);
            $data['monthly_expense'] = $this->DashboardModel->getmonthlyexpense();
            $data['staff_present'] = $this->DashboardModel->teacherAttendanceCount($branchID);
            $data['branch_notification'] = $this->DashboardModel->branchNotificationCount($branchID);
            $staff_absent = $data['staff'] - $data['staff_present'];
            $data['staff_absent'] = $staff_absent;
            http_response_code('200');
            echo json_encode($data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    /**
     * Complete branch dashboard in one call: a quick overview of every module
     * (students, staff, attendance, finance, fees, academics, library,
     * communication, front office, leaves, transport, hostel, certificates,
     * birthdays) plus action alerts.
     *
     * The snapshot is cached in Redis for DASHBOARD_CACHE_TTL seconds per
     * tenant + branch + session + day. Pass ?refresh=1 to rebuild it now, and
     * ?session_id=<id> to look at a session other than the JWT's active one.
     * When Redis is unreachable the snapshot is simply built from the DB.
     *
     * GET api/branchapi/Dashboard/overview
     */
    public function overview()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = (int) $jwtData['branchID'];
            $sessionRaw = $this->input->get('session_id');
            if (!is_numeric($sessionRaw)) {
                $sessionRaw = isset($jwtData['active_session']) ? $jwtData['active_session'] : null;
            }
            $sessionId = is_numeric($sessionRaw) ? (int) $sessionRaw : 0;
            $schemaName = !empty($jwtData['schema_name']) ? (string) $jwtData['schema_name'] : 'default';
            $forceRefresh = in_array($this->input->get('refresh'), array('1', 'true'), true);
            $ttl = (int) (config_item('dashboard_cache_ttl') ?: self::DASHBOARD_CACHE_TTL);

            $this->load->library('RedisKeyBuilder');
            $cacheKey = $this->rediskeybuilder->dashboardOverview($schemaName, $branchID, $sessionId, date('Y-m-d'));

            $data = null;
            if (!$forceRefresh) {
                $cached = $this->redislib->get($cacheKey);
                $data = $cached !== null ? json_decode($cached, true) : null;
            }

            $fromCache = is_array($data);
            if (!$fromCache) {
                $data = $this->buildOverview($branchID, $sessionId);
                $this->redislib->set($cacheKey, json_encode($data), $ttl);
            }

            $data['meta']['cached'] = $fromCache;
            $data['meta']['cache_ttl'] = $ttl;
            $this->response(200, 'SUCCESS', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    private function buildOverview(int $branchID, int $sessionId): array
    {
        $this->load->model('DashboardOverviewModel');
        $model = $this->DashboardOverviewModel;

        $students = $model->students($branchID, $sessionId);
        $staff = $model->staff($branchID);

        $data = array(
            'meta' => array(
                'branch_id'    => $branchID,
                'session_id'   => $sessionId,
                'date'         => date('Y-m-d'),
                'generated_at' => date('c'),
            ),
            'students'      => $students,
            'staff'         => $staff,
            'attendance'    => array(
                'students' => $model->studentAttendanceToday($branchID, $sessionId, $students['total']),
                'staff'    => $model->staffAttendanceToday($branchID, $staff['total'], $staff['teachers']),
            ),
            'finance'       => $model->finance($branchID),
            'fees'          => $model->fees($branchID, $sessionId),
            'academics'     => $model->academics($branchID, $sessionId),
            'library'       => $model->library($branchID),
            'communication' => $model->communication($branchID, $sessionId),
            'front_office'  => $model->frontOffice($branchID),
            'leaves'        => $model->leaves($branchID),
            'transport'     => $model->transport($branchID, $sessionId),
            'hostel'        => $model->hostel($branchID),
            'certificates'  => $model->certificates($branchID),
            'birthdays'     => $model->birthdaysToday($branchID, $sessionId),
        );
        $data['alerts'] = $this->overviewAlerts($data);

        return $data;
    }

    /**
     * Turns the snapshot into a short "needs attention" list for the UI.
     */
    private function overviewAlerts(array $data): array
    {
        $alerts = array();
        $add = function ($condition, $level, $module, $message) use (&$alerts) {
            if ($condition) {
                $alerts[] = array('level' => $level, 'module' => $module, 'message' => $message);
            }
        };

        $isHoliday = $data['communication']['is_holiday_today'];
        $studentAtt = $data['attendance']['students'];
        $staffAtt = $data['attendance']['staff'];
        $dues = $data['fees']['dues'];

        $add(!$isHoliday && $studentAtt['total'] > 0 && $studentAtt['marked'] === 0, 'warning', 'attendance', 'Student attendance has not been marked today.');
        $add(!$isHoliday && $studentAtt['marked'] > 0 && $studentAtt['not_marked'] > 0, 'info', 'attendance', $studentAtt['not_marked'] . ' student(s) are not marked in today\'s attendance.');
        $add(!$isHoliday && $staffAtt['total'] > 0 && $staffAtt['marked'] === 0, 'warning', 'attendance', 'Staff attendance has not been marked today.');
        $add($dues['overdue_installments'] > 0, 'danger', 'fees', $dues['overdue_installments'] . ' fee installment(s) are overdue (' . number_format($dues['overdue_amount'], 2) . ').');
        $add($dues['due_this_week'] > 0, 'info', 'fees', $dues['due_this_week'] . ' fee installment(s) fall due in the next 7 days.');
        $add($data['leaves']['pending'] > 0, 'warning', 'leaves', $data['leaves']['pending'] . ' staff leave request(s) are awaiting approval.');
        $add($data['library']['overdue'] > 0, 'warning', 'library', $data['library']['overdue'] . ' library book(s) are overdue for return.');
        $add($data['front_office']['enquiries']['follow_up_today'] > 0, 'info', 'front_office', $data['front_office']['enquiries']['follow_up_today'] . ' enquiry follow-up(s) are scheduled for today.');
        $add(!empty($data['certificates']['pending_approval']), 'info', 'certificates', ($data['certificates']['pending_approval'] ?? 0) . ' certificate request(s) are awaiting approval.');
        $add(!empty($data['hostel']['pending_leaves']), 'info', 'hostel', ($data['hostel']['pending_leaves'] ?? 0) . ' hostel leave request(s) are pending.');
        $add(!empty($data['hostel']['open_complaints']), 'warning', 'hostel', ($data['hostel']['open_complaints'] ?? 0) . ' hostel complaint(s) are open.');

        $rank = array('danger' => 0, 'warning' => 1, 'info' => 2);
        usort($alerts, static function ($a, $b) use ($rank) {
            return $rank[$a['level']] <=> $rank[$b['level']];
        });

        return $alerts;
    }

    public function branchStatus()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            if ($jwtData['role'] == 'school') {
                $branchID = $jwtData['ID'];
            } else {
                $branchID = $jwtData['branchID'];
            }
            $data = $this->DashboardModel->branchStatus($branchID);
            $this->response(200, "SUCCESS", $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function incomeVSexpenseBarChartforBranch()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branch_id = $jwtData['branchID'];
            $totalIncome = $this->DashboardModel->getIncomeAndFeeCollectionForBranch($branch_id);
            $totalExpense = $this->DashboardModel->getExpenseForBranch();
            $mergedData = [];
            foreach ($totalIncome as $item) {
                $month = $item['month'];
                $mergedData[$month] = ['month' => $month, 'issue_books' => $item['issue_books'], 'return_books' => "0"];
            }

            foreach ($totalExpense as $item) {
                $month = $item['month'];
                if (isset($mergedData[$month])) {
                    $mergedData[$month]['return_books'] = $item['return_books'];
                } else {
                    $mergedData[$month] = ['month' => $month, 'issue_books' => "0", 'return_books' => $item['return_books']];
                }
            }
            $mergedData = array_values($mergedData);
            if ($mergedData) {
                $cacheKey = 'branch:income_vs_expense_graph:' . $branch_id;
                $cachedGraph = $this->redislib->get($cacheKey);
                if ($cachedGraph !== null) {
                    $graphData = json_decode($cachedGraph, true);
                } else {
                    $graphData = genratevsgraph($mergedData, 'Income', 'Expense');
                    if ($graphData) {
                        $this->redislib->set($cacheKey, json_encode($graphData), 600);
                    }
                }
                echo json_encode($graphData);
                return;
            } else {
                $arr = array("labels" => [], "datasets" => []);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
    public function  paymentreceivePiechart()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branch_id = $jwtData['branchID'];
            $active_session_raw = $this->input->get('session_id');
            $active_session = is_numeric($active_session_raw) ? intval($active_session_raw) : 0;
            if ($admission_report = $this->DashboardModel->getpaymentreceivePiechartforAdmin($branch_id, $active_session)) {
                if (count($admission_report) > 0) {
                    $labels = array_column($admission_report, 'payment_mode');
                    $values = array_column($admission_report, 'total_amount');
                    $data = array_combine($labels, $values);
                    $colors = ['#8704E4', '#FF7F50', '#36C7BB', '#88FF00', '#7a5a2f', '#2bdeec'];

                    $cacheKey = 'branch:payment_receive_pie:' . $branch_id . ':' . $active_session;
                    $cachedDonut = $this->redislib->get($cacheKey);
                    if ($cachedDonut !== null) {
                        $donutChart = json_decode($cachedDonut, true);
                    } else {
                        $donutChart = genratePieChartforadmin($data, $colors);
                        if ($donutChart) {
                            $this->redislib->set($cacheKey, json_encode($donutChart), 600);
                        }
                    }
                    echo json_encode($donutChart);
                    return;
                } else {
                    http_response_code('200');
                    $arr = array("labels" => [], "datasets" => []);
                }
            } else {
                http_response_code('200');
                $arr = array("labels" => [], "datasets" => []);
            }
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function getBranchNotifications()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->getJwtData();
            $branchID = $jwtData['branchID'];
            $data['notifications'] = $this->DashboardModel->getDetailsBranchNotification($branchID);
            $data['noti_count'] = $this->DashboardModel->branchNotificationCount($branchID);
            http_response_code('200');
            $arr = array(
                'Status' => "Success",
                'data' => $data,
            );
            echo json_encode($arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }

    public function getStudentBirthday()
    {
        $this->validateRequest('GET');
        try {
            $this->getJwtData();
            $arr = $this->DashboardModel->getStudentBirthday();
            $this->response(200, 'SUCCESS', $arr);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
