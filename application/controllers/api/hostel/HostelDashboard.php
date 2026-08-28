<?php
if (!defined('BASEPATH')) {
    exit('No direct script access allowed');
}

class HostelDashboard extends MY_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->load->model('HostelDashboardModel');
        $this->load->helper('hostel_helper');
    }

    // GET /api/hostel/HostelDashboard/index?session_id=
    public function index()
    {
        $this->validateRequest('GET');
        try {
            $jwtData = $this->requireJwtData();
            $branchID = resolveHostelBranchID($jwtData);
            $sessionID = (int) $this->input->get('session_id');

            $beds = $this->HostelDashboardModel->bedStatusBreakdown($branchID);
            $totalBeds = array_sum($beds);
            $allocations = $this->HostelDashboardModel->allocationCounts($branchID, $sessionID);

            $data = array_merge($this->HostelDashboardModel->counts($branchID), [
                'occupied_beds' => $beds['occupied'],
                'available_beds' => $beds['available'],
                'maintenance_beds' => $beds['maintenance'],
                'blocked_beds' => $beds['blocked'],
                'reserved_beds' => $beds['reserved'],
                'occupancy_percent' => $totalBeds > 0 ? round($beds['occupied'] / $totalBeds * 100, 2) : 0,

                'total_hostel_students' => $allocations['active'],
                'new_students' => $this->HostelDashboardModel->newAllocationsSince($branchID, $sessionID, date('Y-m-01')),
                'exited_students' => $allocations['vacated'],
                'students_on_leave' => $this->HostelDashboardModel->studentsOnLeaveCount($branchID),
                'overdue_students' => $this->HostelDashboardModel->overdueStudentsCount($branchID),

                'pending_applications' => $this->HostelDashboardModel->pendingApplicationsCount($branchID),
                'pending_complaints' => $this->HostelDashboardModel->pendingComplaintsCount($branchID),
                'pending_fees' => $this->HostelDashboardModel->pendingFeesTotal($branchID, $sessionID),
            ]);

            $collection = $this->HostelDashboardModel->feeCollection($branchID, $sessionID);
            $data['admission_fee_collection'] = $collection['admission'];
            $data['hostel_fee_collection'] = $collection['recurring'];
            $data['mess_collection'] = $collection['mess'];

            $deposit = $this->HostelDashboardModel->depositTotals($branchID, $sessionID);
            $data['total_security_deposits'] = $deposit['total_received'];
            $data['pending_refunds'] = $deposit['pending_refunds'];

            $this->response(200, 'Hostel dashboard', $data);
        } catch (Exception $e) {
            $this->response(401, $e->getMessage());
        }
    }
}
