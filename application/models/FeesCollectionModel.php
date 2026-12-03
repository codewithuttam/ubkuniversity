<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class FeesCollectionModel extends CI_Model
{
     public function __construct()
     {
          $this->load->database();
          parent::__construct();
          $this->load->helper('main_helper');
     }
     public function get_courceFeesDue_months($branchID, $years_months, $class)
     {
          $this->db->distinct();
          $this->db->select('students.id , students.admission_no,students.roll_no,CONCAT(students.firstname," ",students.lastname) AS full_name ,students.father_name,students.guardian_phone,classes.class,sections.section,admission_details.payment_status,count(`students`.`id`) as `NoPaymentDue`,admission_details.due_amount_payment_date as emi_date,admission_details.due_amount as amount,classes.id as class_id,sections.id as section_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id  = students.id');
          $this->db->where('admission_details.payment_status', 'partially_paid');
          $this->db->where('students.created_by', $branchID);
          $this->db->where('students.Profile_status', 'Completed');
          $this->db->from('students');
          $this->db->group_by(array(
               'students.id',
               'students.admission_no',
               'students.roll_no',
               'students.firstname',
               'students.lastname',
               'students.father_name',
               'students.guardian_phone',
               'classes.class',
               'sections.section',
               'admission_details.payment_status',
               'admission_details.due_amount_payment_date',
               'admission_details.due_amount',
               'classes.id',
               'sections.id'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function get_courceFeesDue_months_rows($branchID, $years_months, $class)
     {
          $this->db->distinct();
          $this->db->select('students.id ');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id  = students.id');
          $this->db->or_where('admission_details.payment_status', 'partially_paid');
          $this->db->where('students.Profile_status', 'Completed');
          $this->db->where('students.created_by', $branchID);
          $this->db->from('students');
          $query = $this->db->get();
          return array('num_row' => $query->num_rows(), 'data' => array_column($query->result_array(), "id"));
     }
     public function searchfeesByClassBatchDueDate($branchID, $years_months_days, $class, $section_id, $fk_batch_id, $academy_session_id)
     {
          $this->db->distinct();
          $this->db->select('students.id,students.admission_no,students.roll_no,CONCAT(students.firstname," ",students.lastname) AS full_name ,students.father_name,students.guardian_phone,classes.class as class,sections.section as section,admission_details.payment_status as payment_status,admission_details.due_amount_payment_date as emi_date,admission_details.due_amount as amount,classes.id as class_id,sections.id as section_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id  = students.id');
          $this->db->where('admission_details.payment_status', 'partially_paid');
          if ($class != '') {
               $this->db->where('student_session.class_id', $class);
          }
          if ($section_id != "") {
               $this->db->where('student_session.section_id', $section_id);
          }
          $this->db->where('students.created_by', $branchID);
          $this->db->where('student_session.session_id', $academy_session_id);
          $this->db->from('students');
          $query = $this->db->get();
          return $query->result_array();
     }

     public function searchfeesByClassBatchDueDate_rows($branchID, $years_months_days, $class, $section_id, $fk_batch_id, $academy_session_id)
     {
          $this->db->distinct();
          $this->db->select('students.id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id  = students.id');
          $this->db->where('admission_details.payment_status', 'partially_paid');
          if ($class != '') {
               $this->db->where('student_session.class_id', $class);
          }
          if ($section_id != "") {
               $this->db->where('student_session.section_id', $section_id);
          }
          $this->db->where("student_session.session_id", $academy_session_id);
          $this->db->where('students.created_by', $branchID);
          $this->db->from('students');
          $query = $this->db->get();
          return array('num_row' => $query->num_rows(), 'data' => array_column($query->result_array(), "id"));
     }
     public function searchfeesByDueDateStatus_rows($branchID, $years_months_days, $paymentStatus)
     {
          $this->db->distinct();
          $this->db->select('students.id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('emi', 'emi.fk_student_id = students.id');
          $this->db->where("DATE_FORMAT(emi_date,'%Y-%m-%d')<=", $years_months_days);
          $this->db->where("emi.status", $paymentStatus);
          $this->db->where('students.created_by', $branchID);
          $this->db->from('students');
          $query = $this->db->get();
          return $query->num_rows();
     }
     public function searchfeesByDueDateStatus($branchID, $years_months_days, $paymentStatus)
     {
          $this->db->distinct();
          $this->db->select('students.id as id,students.firstname,students.lastname,students.father_name,students.guardian_phone,classes.class,sections.section,emi.status as payment_status,count(`students`.`id`) as `NoPaymentDue`,emi.emi_date');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('emi', 'emi.fk_student_id = students.id');
          $this->db->where("DATE_FORMAT(emi_date,'%Y-%m-%d')<=", $years_months_days);
          $this->db->where("emi.status", $paymentStatus);
          $this->db->where('students.created_by', $branchID);
          $this->db->from('students');
          $this->db->group_by(array(
               'students.id',
               'students.firstname',
               'students.lastname',
               'students.father_name',
               'students.guardian_phone',
               'classes.class',
               'sections.section',
               'emi.status',
               'emi.emi_date'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getStudentFeesDetails($branchID, $studentId)
     {
          $this->db->distinct();
          $this->db->select('emi.status,emi.emi_date,emi.id as emi_id,emi.amount as emi_amount,emi.name as emi_title,emi.fk_admission_id ');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id = students.id');
          $this->db->join('emi', 'emi.fk_admission_id = admission_details.id');
          $this->db->from('students');
          $this->db->where('students.id', $studentId);
          $this->db->where('students.created_by', $branchID);
          $this->db->group_by(array(
               'emi.id',
               'emi.status',
               'emi.emi_date',
               'emi.amount',
               'emi.name',
               'emi.fk_admission_id'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getEmiReportData($branchID, $studentId, $duration)
     {
          $this->db->distinct();
          $start_date = $duration[0];
          $end_date = $duration[1];
          $this->db->select('emi.status,emi.emi_date,emi.id as emi_id,emi.amount as emi_amount,emi.name as emi_name ');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id = students.id');
          $this->db->join('emi', 'emi.fk_admission_id = admission_details.id');
          $this->db->from('students');
          $this->db->where('students.id', $studentId);
          $this->db->where('students.created_by', $branchID);
          $this->db->where("DATE(emi.emi_date) BETWEEN '$start_date' AND '$end_date'");
          $this->db->group_by(array(
               'emi.id',
               'emi.status',
               'emi.emi_date',
               'emi.amount',
               'emi.name'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getStudentinformation($branchID, $studentId)
     {
          $this->db->distinct();
          $this->db->select('students.id as student_id,students.firstname,students.lastname,students.father_name,students.guardian_phone,ANY_VALUE(classes.class) as class,ANY_VALUE(classes.id) as class_id,ANY_VALUE(sections.section) as section,ANY_VALUE(admission_details.course_fees) as course_fees,ANY_VALUE(admission_details.net_fees) as net_fees,ANY_VALUE(admission_details.no_emi) as no_emi,ANY_VALUE(admission_details.discount) as discount,students.admission_no,students.roll_no', false);
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id = students.id', 'left');
          $this->db->from('students');
          $this->db->where('students.id', $studentId);
          $this->db->where('student_session.current_status', 'Active');
          $this->db->where('students.created_by', $branchID);
          $this->db->group_by(array(
               'students.id',
               'students.firstname',
               'students.lastname',
               'students.father_name',
               'students.guardian_phone',
               'students.admission_no',
               'students.roll_no'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function fetchFeesMastertable($branchID, $offset, $perPage)
     {
          $this->db->select('fee_groups_feetype.*,academy_years.name as session,classes.class,feetype.type as feetype_type,feetype.code as feetype_code');
          $this->db->from('fee_groups_feetype');
          $this->db->where('fee_groups_feetype.fk_branchID', $branchID);
          $this->db->join('feetype', 'feetype.id = fee_groups_feetype.feetype_id');
          $this->db->join('classes', 'classes.id = fee_groups_feetype.class_id');
          $this->db->join('academy_years', 'academy_years.id = fee_groups_feetype.session_id');
          $this->db->limit($perPage, $offset);
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return $query->result_array();
          } else {
               return false;
          }
     }
     public function fetchFeesmasterAllDdata($branchID, $student_cat_id, $class, $active_session)
     {
          $this->db->select('fee_groups_feetype.*,academy_years.name as session,classes.class,feetype.type as feetype_type,feetype.code as feetype_code');
          $this->db->from('fee_groups_feetype');
          $this->db->where('fee_groups_feetype.fk_branchID', $branchID);
          $this->db->where('fee_groups_feetype.caragory_id', $student_cat_id);
          $this->db->where('fee_groups_feetype.class_id', $class);
          $this->db->where('fee_groups_feetype.session_id', $active_session);
          $this->db->join('feetype', 'feetype.id = fee_groups_feetype.feetype_id');
          $this->db->join('classes', 'classes.id = fee_groups_feetype.class_id');
          $this->db->join('academy_years', 'academy_years.id = fee_groups_feetype.session_id');
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return $query->result_array();
          } else {
               return false;
          }
     }
     public function extraCurricularActivitiesFess($branchID, $class, $active_session, $student_cat_id)
     {

          $this->db->select('fee_groups_feetype.id as value, CONCAT(feetype.type, " - ", fee_groups_feetype.amount) AS label');
          $this->db->from('fee_groups_feetype');
          $this->db->where('fee_groups_feetype.fk_branchID', $branchID);
          $this->db->where('fee_groups_feetype.caragory_id', $student_cat_id);
          $this->db->where('fee_groups_feetype.class_id', $class);
          $this->db->where('fee_groups_feetype.session_id', $active_session);
          $this->db->where('fee_groups_feetype.extra_curricular_activity', "Yes");
          $this->db->join('feetype', 'feetype.id = fee_groups_feetype.feetype_id');
          $this->db->join('classes', 'classes.id = fee_groups_feetype.class_id');
          $this->db->join('academy_years', 'academy_years.id = fee_groups_feetype.session_id');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function durationdata($id)
     {
          $this->db->select('fees_duration,extra_curricular_activity');
          $this->db->from('feetype');
          $this->db->where('id', $id);
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return $query->result_array();
          } else {
               return false;
          }
     }
     public function collect_payment($emi_id, $student_id, $collect_fess)
     {
          $this->db->trans_start();
          $this->db->trans_strict(false);
          $this->db->where('fk_student_id', $student_id);
          $this->db->where('id', $emi_id);
          if ($this->db->update('emi', $collect_fess)) {
               if ($this->db->trans_status() === false) {
                    $this->db->trans_rollback();
                    return false;
               } else {
                    $this->db->trans_commit();
                    return true;
               }
          }
          $this->db->trans_rollback();
          return false;
     }
     public function collectFessmasterPayment($student_id, $payment_reciept, $fees_data)
     {
          $this->db->trans_start();
          $fees_recipt_id = '';
          if ($this->db->insert('fee_receipt', $payment_reciept)) {
               $fees_recipt_id = $this->db->insert_id();
               if ($this->db->trans_status() === false) {
                    $this->db->trans_rollback();
                    return false;
               } else {
                    $all_collect = false;
                    foreach ($fees_data as  $fees_masterData) {
                         if ($fees_masterData['fess_type'] == 'fess') {
                              $collect_fess = array(
                                   'student_id' => $student_id,
                                   'fee_session_group_id ' => $fees_masterData['id'],
                                   'academy_session_id ' => $fees_masterData['session_id'],
                                   'fee_collect_for ' => $fees_masterData['next_due_date'],
                                   'late_fine' => $fees_masterData['late_fine'] ?? 0,
                                   'amount ' => $fees_masterData['due_amount'],
                                   'fess_collect_date' => $payment_reciept['receipt_date'],
                                   'fk_receipt_id' => $fees_recipt_id,
                              );
                              if ($this->db->insert('student_fees_master', $collect_fess)) {
                                   $all_collect = true;
                              }
                         } else {
                              $collect_trasfort_fess = array(
                                   'fk_student_id ' => $student_id,
                                   'academy_session_id ' => $fees_masterData['session_id'],
                                   'fee_collect_for ' => $fees_masterData['next_due_date'],
                                   'amount ' => $fees_masterData['due_amount'],
                                   'late_fine' => $fees_masterData['late_fine'] ?? 0,
                                   'fess_collect_date' => $payment_reciept['receipt_date'],
                                   'fk_receipt_id' => $fees_recipt_id,
                                   'payment_status' => 'Paid',
                              );
                              if ($this->db->insert('student_trasport_fees_master', $collect_trasfort_fess)) {
                                   $all_collect = true;
                              }
                         }
                    }
                    if ($all_collect) {

                         $trans_data = array(
                              'transaction_id' => transactionreceiptNumber($payment_reciept['fk_branchID']),
                              'transaction_amount' => $payment_reciept['receipt_amount'],
                              'transaction_date' => $payment_reciept['receipt_date'],
                              'trans_type' => 'Credit',
                              'type' => $payment_reciept['role_type'],
                              'session_id' => $payment_reciept['academy_session_id'],
                              'fk_branchID' => $payment_reciept['fk_branchID']
                         );
                         if ($this->db->insert('transactions', $trans_data)) {
                              $fk_transaction_id = $this->db->insert_id();
                              $fees_transction = array(
                                   'fk_transaction_id' => $fk_transaction_id,
                                   'receipt_id' => $fees_recipt_id,
                                   'student_id' => $student_id,
                                   'employee_id' => $payment_reciept['recived_by']
                              );
                              if ($this->db->insert('transaction_fee_collection', $fees_transction)) {
                                   $this->db->trans_commit();
                                   return $fees_recipt_id;
                              }
                         }
                    } else {
                         $this->db->trans_rollback();
                         return false;
                    }
               }
          }
     }
     /**
      * Finds a Fees Master receipt saved a moment ago with the same amount and
      * the same fee lines, i.e. the same request sent twice (slow network,
      * double click, client retry). Returns its id, or null if none.
      */
     public function findRecentDuplicateFeesMasterPayment(
          $branchID,
          $student_id,
          $payment_reciept,
          $fees_data,
          $windowSeconds = 120
     ) {
          $wanted = [];
          foreach ((array) $fees_data as $line) {
               if (!is_array($line)) {
                    continue;
               }
               $collectFor = strtotime((string) ($line['next_due_date'] ?? ''));
               $collectFor = $collectFor ? date('Y-m-d', $collectFor) : '';
               $amount = number_format((float) ($line['due_amount'] ?? 0), 2, '.', '');
               if (($line['fess_type'] ?? '') == 'fess') {
                    $wanted[] = 'F:' . (int) ($line['id'] ?? 0) . ':' . $collectFor . ':' . $amount;
               } else {
                    $wanted[] = 'T:' . $collectFor . ':' . $amount;
               }
          }
          if (empty($wanted)) {
               return null;
          }
          sort($wanted);

          $candidates = $this->db->select('id')
               ->from('fee_receipt')
               ->where('fk_branchID', $branchID)
               ->where('fk_student_id', $student_id)
               ->where('receipt_type', 'Fees_master')
               ->where('academy_session_id', $payment_reciept['academy_session_id'])
               ->where('receipt_amount', round((float) $payment_reciept['receipt_amount'], 2))
               ->where('created_at >=', 'NOW() - INTERVAL ' . (int) $windowSeconds . ' SECOND', false)
               ->order_by('id', 'DESC')
               ->get()->result_array();

          foreach ($candidates as $candidate) {
               $existing = [];
               $feeLines = $this->db->select('fee_session_group_id, fee_collect_for, amount')
                    ->from('student_fees_master')
                    ->where('fk_receipt_id', $candidate['id'])
                    ->where('student_id', $student_id)
                    ->get()->result_array();
               foreach ($feeLines as $row) {
                    $existing[] = 'F:' . (int) $row['fee_session_group_id'] . ':' . $row['fee_collect_for'] . ':'
                         . number_format((float) $row['amount'], 2, '.', '');
               }
               $transportLines = $this->db->select('fee_collect_for, amount')
                    ->from('student_trasport_fees_master')
                    ->where('fk_receipt_id', $candidate['id'])
                    ->where('fk_student_id', $student_id)
                    ->get()->result_array();
               foreach ($transportLines as $row) {
                    $existing[] = 'T:' . $row['fee_collect_for'] . ':'
                         . number_format((float) $row['amount'], 2, '.', '');
               }
               sort($existing);
               if ($existing === $wanted) {
                    return (int) $candidate['id'];
               }
          }
          return null;
     }
     public function collectFessmasterPaymentOnline($student_id, $payment_reciept, $clientTxnId)
     {
          $result = $this->collectFessmasterPaymentOnlineDetails($student_id, $payment_reciept, $clientTxnId);
          if (!is_array($result)) {
               return false;
          }

          return $result['receipt_id'] ?? false;
     }

     public function collectFessmasterPaymentOnlineDetails($student_id, $payment_reciept, $clientTxnId, $paidAt = null)
     {
          // $paidAt (Y-m-d H:i:s) back-dates the collect/transaction rows to
          // the original payment, e.g. when a missed order is reconciled later.
          $paidTimestamp = $paidAt !== null ? strtotime((string) $paidAt) : false;
          if ($paidTimestamp === false) {
               $paidTimestamp = time();
          }

          $this->db->trans_begin();

          try {
               // Claim the staged order before writing anything. The UPDATE
               // row-locks it until commit/rollback, so concurrent finalizers
               // (return URL, app verify, webhook, double-click) serialize here
               // and only the first one matches recipt_genrated = 'NO'; the
               // rest get 0 affected rows and back out without a receipt.
               // A rollback below releases the claim again.
               $this->db->where('order_id', $clientTxnId);
               $this->db->where('recipt_genrated', 'NO');
               $this->db->where('branch_id', $payment_reciept['fk_branchID'] ?? null);
               $this->db->update('before_paymentgateway', array('recipt_genrated' => 'YES'));
               if ($this->db->affected_rows() !== 1) {
                    $this->db->trans_rollback();
                    return false;
               }

               $this->db->select('*');
               $this->db->from('before_paymentgateway');
               $this->db->where('order_id', $clientTxnId);
               $this->db->where('branch_id', $payment_reciept['fk_branchID'] ?? null);
               $query = $this->db->get();
               $before_paymentgateway = $query->result_array();

               if (!is_array($before_paymentgateway) || count($before_paymentgateway) !== 1) {
                    $this->db->trans_rollback();
                    return false;
               }

               if (($before_paymentgateway[0]['order_amount'] ?? null) != ($payment_reciept['receipt_amount'] ?? null)) {
                    $this->db->trans_rollback();
                    return false;
               }

               $payment_reciept['total_fine'] = $before_paymentgateway[0]['total_fine'] ?? 0;
               $payment_reciept['fine_details'] = $before_paymentgateway[0]['fine_details'] ?? '';
               if ($before_paymentgateway[0]['due_amount']==0) {
                    $payment_reciept['payment_status'] = 'paid';
               }else{
                     $payment_reciept['payment_status'] = 'partially_paid';
                     $payment_reciept['due_amount'] = $before_paymentgateway[0]['due_amount'] ?? 0;
               }
               if ($before_paymentgateway[0]['discount_amount']>0) {
                    $payment_reciept['fees_discount'] = $before_paymentgateway[0]['discount_amount'] ?? 0;
               }


               $fees_data = json_decode($before_paymentgateway[0]['order_data'] ?? '[]', true);
               if (!is_array($fees_data)) {
                    $fees_data = [];
               }

               if (!$this->db->insert('fee_receipt', $payment_reciept)) {
                    $this->db->trans_rollback();
                    return false;
               }

               $fees_recipt_id = (int) $this->db->insert_id();

               $all_collect = false;
               foreach ($fees_data as $fees_masterData) {
                    if (!is_array($fees_masterData)) {
                         continue;
                    }

                    if (($fees_masterData['fess_type'] ?? '') == 'fess') {
                         $collect_fess = array(
                              'student_id ' => $student_id,
                              'fee_session_group_id ' => $fees_masterData['id'],
                              'academy_session_id ' => $fees_masterData['session_id'],
                              'fee_collect_for ' => $fees_masterData['next_due_date'],
                              'late_fine' => ($fees_masterData['late_fine'] ?? 0),
                              'amount ' => $fees_masterData['due_amount'],
                              'fess_collect_date' => date('Y-m-d', $paidTimestamp),
                              'fk_receipt_id' => $fees_recipt_id,
                         );
                         if ($this->db->insert('student_fees_master', $collect_fess)) {
                              $all_collect = true;
                         }
                    } else {
                         $collect_trasfort_fess = array(
                              'fk_student_id ' => $student_id,
                              'academy_session_id ' => $fees_masterData['session_id'],
                              'fee_collect_for ' => $fees_masterData['next_due_date'],
                              'amount ' => $fees_masterData['due_amount'],
                              'late_fine' => ($fees_masterData['late_fine'] ?? 0),
                              'fess_collect_date' => date('Y-m-d', $paidTimestamp),
                              'fk_receipt_id' => $fees_recipt_id,
                              'payment_status' => 'Paid',
                         );
                         if ($this->db->insert('student_trasport_fees_master', $collect_trasfort_fess)) {
                              $all_collect = true;
                         }
                    }
               }

               if (!$all_collect) {
                    $this->db->trans_rollback();
                    return false;
               }

               $trans_data = array(
                    'transaction_id' => transactionreceiptNumber($payment_reciept['fk_branchID']),
                    'transaction_amount' => $payment_reciept['receipt_amount'],
                    'transaction_date' => date('Y-m-d H:i:s', $paidTimestamp),
                    'trans_type' => 'Credit',
                    'session_id' => $payment_reciept['academy_session_id'],
                    'type' => $payment_reciept['role_type'],
                    'fk_branchID' => $payment_reciept['fk_branchID']
               );

               if (!$this->db->insert('transactions', $trans_data)) {
                    $this->db->trans_rollback();
                    return false;
               }

               $fk_transaction_id = (int) $this->db->insert_id();
               $fees_transction = array(
                    'fk_transaction_id' => $fk_transaction_id,
                    'receipt_id' => $fees_recipt_id,
                    'student_id' => $student_id,
                    'employee_id' => $payment_reciept['recived_by']
               );

               if (!$this->db->insert('transaction_fee_collection', $fees_transction)) {
                    $this->db->trans_rollback();
                    return false;
               }

               if ($this->db->trans_status() === false) {
                    $this->db->trans_rollback();
                    return false;
               }

               $this->db->trans_commit();

               return [
                    'receipt_id' => $fees_recipt_id,
                    'fees_data' => $fees_data,
                    'payment_receipt' => $payment_reciept,
               ];
          } catch (Throwable $throwable) {
               $this->db->trans_rollback();
               return false;
          }
     }
     /**
      * Finds a partial (course fee) payment saved a moment ago for the same
      * admission with the same amount and resulting due, i.e. the same request
      * sent twice. Returns its id, or null if none.
      */
     public function findRecentDuplicatePartialPayment($student_id, $payment_reciept, $windowSeconds = 120)
     {
          $row = $this->db->select('id')
               ->from('fee_receipt')
               ->where('fk_student_id', $student_id)
               ->where('fk_branchID', $payment_reciept['fk_branchID'])
               ->where('receipt_type', 'Course_fees')
               ->where('addmission_id', $payment_reciept['addmission_id'])
               ->where('academy_session_id', $payment_reciept['academy_session_id'])
               ->where('receipt_amount', round((float) $payment_reciept['receipt_amount'], 2))
               ->where('due_amount', round((float) $payment_reciept['due_amount'], 2))
               ->where('created_at >=', 'NOW() - INTERVAL ' . (int) $windowSeconds . ' SECOND', false)
               ->order_by('id', 'DESC')
               ->limit(1)
               ->get()->row_array();

          return $row ? (int) $row['id'] : null;
     }
     public function PartiallyPaid($student_id, $payment_reciept, $recipt_id)
     {
          $this->db->trans_start();
          $this->db->trans_strict(false);
          $receipt_update = array(
               'due_amount' => $payment_reciept['due_amount'],
               'payment_status' => $payment_reciept['payment_status']
          );
          $admissionDetails_update = $this->db->update('admission_details', $receipt_update, array('id' => $payment_reciept['addmission_id']));
          $admissionDetails_update = $this->db->affected_rows();

          if ($admissionDetails_update) {
               if ($this->db->insert('fee_receipt', $payment_reciept)) {
                    $fees_recipt_id = $this->db->insert_id();
                    $trans_data = array(
                         'transaction_id' => transactionreceiptNumber($payment_reciept['fk_branchID']),
                         'transaction_amount' => $payment_reciept['receipt_amount'],
                         'transaction_date' => date('Y-m-d H:i:s'),
                         'trans_type' => 'Credit',
                         'type' => $payment_reciept['role_type'],
                         'session_id' => $payment_reciept['academy_session_id'],
                         'fk_branchID' => $payment_reciept['fk_branchID']
                    );
                    if ($this->db->insert('transactions', $trans_data)) {
                         $fk_transaction_id = $this->db->insert_id();
                         $fees_transction = array(
                              'fk_transaction_id' => $fk_transaction_id,
                              'receipt_id' => $fees_recipt_id,
                              'student_id' => $student_id,
                              'employee_id' => $payment_reciept['recived_by']
                         );
                         if ($this->db->insert('transaction_fee_collection', $fees_transction)) {
                              $this->db->trans_commit();
                              return $fees_recipt_id;
                         }
                    }
                    if ($this->db->trans_status() === false) {
                         $this->db->trans_rollback();
                         return false;
                    } else {
                         $this->db->trans_commit();
                         return  $fees_recipt_id;
                    }
               }
          } else {
               $this->db->trans_rollback();
               return false;
          }
     }
     /**
      * Finds a Fees Master due payment saved a moment ago against the same
      * parent receipt with the same amount and discount, i.e. the same request
      * sent twice. The due is recalculated on save, so it is not compared.
      * Returns its id, or null if none.
      */
     public function findRecentDuplicateFeesMasterDuePayment($student_id, $payment_reciept, $windowSeconds = 120)
     {
          $row = $this->db->select('id')
               ->from('fee_receipt')
               ->where('fk_student_id', $student_id)
               ->where('fk_branchID', $payment_reciept['fk_branchID'])
               ->where('receipt_type', 'partially_paid')
               ->where('parent_recipt_id', $payment_reciept['parent_recipt_id'])
               ->where('academy_session_id', $payment_reciept['academy_session_id'])
               ->where('receipt_amount', round((float) $payment_reciept['receipt_amount'], 2))
               ->where('fees_discount', round((float) $payment_reciept['fees_discount'], 2))
               ->where('created_at >=', 'NOW() - INTERVAL ' . (int) $windowSeconds . ' SECOND', false)
               ->order_by('id', 'DESC')
               ->limit(1)
               ->get()->row_array();

          return $row ? (int) $row['id'] : null;
     }
     public function PartiallyPaidFeesMaster($student_id, $payment_reciept, $parent_recipt_id)
     {
          $this->db->trans_start();
          $this->db->trans_strict(false);

          $this->db->select('id, total_payable_amount');
          $this->db->where('id', $parent_recipt_id);
          $this->db->where('fk_branchID', $payment_reciept['fk_branchID']);
          $this->db->from('fee_receipt');
          $parent_query = $this->db->get();
          $parent_data = $parent_query->result_array();
          if (empty($parent_data)) {
               $this->db->trans_rollback();
               return false;
          }
          $total_payable_amount_main_payment = (float) $parent_data[0]['total_payable_amount'];

          $this->db->select_sum('receipt_amount');
          $this->db->select_sum('fees_discount');
          $this->db->where('fk_branchID', $payment_reciept['fk_branchID']);
          $this->db->group_start()
               ->where('id', $parent_recipt_id)
               ->or_where('parent_recipt_id', $parent_recipt_id)
               ->group_end();
          $this->db->from('fee_receipt');
          $chain_query = $this->db->get();
          $chain_data = $chain_query->row_array();
          $previous_paid_amount = ($chain_data && $chain_data['receipt_amount'] !== null) ? (float) $chain_data['receipt_amount'] : 0.0;
          $previous_discount_amount = ($chain_data && $chain_data['fees_discount'] !== null) ? (float) $chain_data['fees_discount'] : 0.0;
          $total_discount_amount = $previous_discount_amount + (float) ($payment_reciept['fees_discount'] ?? 0);

          // Discount settles part of the payable amount, so it counts toward what has been received.
          $updated_recived_amount = $previous_paid_amount + (float) $payment_reciept['receipt_amount'] + $total_discount_amount;
          if ($total_payable_amount_main_payment < $updated_recived_amount) {
               $this->db->trans_rollback();
               return false;
          }

          $new_due_amount = round($total_payable_amount_main_payment - $updated_recived_amount, 2);
          if ($new_due_amount < 0) {
               $new_due_amount = 0.0;
          }
          $payment_reciept['due_amount'] = $new_due_amount;
          $payment_reciept['payment_status'] = ($new_due_amount > 0) ? 'partially_paid' : 'paid';

          if (!$this->db->insert('fee_receipt', $payment_reciept)) {
               $this->db->trans_rollback();
               return false;
          }
          $fees_recipt_id = $this->db->insert_id();

          $this->db->where('fk_branchID', $payment_reciept['fk_branchID']);
          $this->db->where('id !=', $fees_recipt_id);
          $this->db->group_start()
               ->where('id', $parent_recipt_id)
               ->or_where('parent_recipt_id', $parent_recipt_id)
               ->group_end();
          $this->db->update('fee_receipt', array(
               'payment_status' => 'paid',
               'due_amount' => 0.00,
          ));

          $trans_data = array(
               'transaction_id' => transactionreceiptNumber($payment_reciept['fk_branchID']),
               'transaction_amount' => $payment_reciept['receipt_amount'],
               'transaction_date' => $payment_reciept['receipt_date'],
               'trans_type' => 'Credit',
               'type' => $payment_reciept['role_type'],
               'session_id' => $payment_reciept['academy_session_id'],
               'fk_branchID' => $payment_reciept['fk_branchID']
          );
          if (!$this->db->insert('transactions', $trans_data)) {
               $this->db->trans_rollback();
               return false;
          }
          $fk_transaction_id = $this->db->insert_id();

          $fees_transction = array(
               'fk_transaction_id' => $fk_transaction_id,
               'receipt_id' => $fees_recipt_id,
               'student_id' => $student_id,
               'employee_id' => $payment_reciept['recived_by']
          );
          if (!$this->db->insert('transaction_fee_collection', $fees_transction)) {
               $this->db->trans_rollback();
               return false;
          }

          if ($this->db->trans_status() === false) {
               $this->db->trans_rollback();
               return false;
          }
          $this->db->trans_commit();
          return $fees_recipt_id;
     }
     public function add_receipt_transction($payment_reciept)
     {
          $this->db->trans_start();
          $this->db->trans_strict(false);
          $fees_recipt_id = '';
          if ($this->db->insert('fee_receipt', $payment_reciept)) {
               $fees_recipt_id = $this->db->insert_id();
               if ($this->db->trans_status() === false) {
                    $this->db->trans_rollback();
                    return false;
               } else {
                    $trans_data = array(
                         'transaction_id' => transactionreceiptNumber($payment_reciept['fk_branchID']),
                         'transaction_amount' => $payment_reciept['receipt_amount'],
                         'transaction_date' => $payment_reciept['receipt_date'],
                         'trans_type' => 'Credit',
                         'type' => $payment_reciept['role_type'],
                         'session_id' => $payment_reciept['academy_session_id'],
                         'fk_branchID' => $payment_reciept['fk_branchID']
                    );
                    if ($this->db->insert('transactions', $trans_data)) {
                         $fk_transaction_id = $this->db->insert_id();
                         $fees_transction = array(
                              'fk_transaction_id' => $fk_transaction_id,
                              'receipt_id' => $fees_recipt_id,
                              'student_id' => $payment_reciept['fk_student_id'],
                              'employee_id' => $payment_reciept['recived_by']
                         );
                         if ($this->db->insert('transaction_fee_collection', $fees_transction)) {
                              $this->db->trans_commit();
                              return $fees_recipt_id;
                         }
                    } else {
                         $this->db->trans_rollback();
                         return false;
                    }
               }
          }
     }
     public function getfeestype($branchID)
     {
          $this->db->select('id as value,type as label');
          $this->db->from('feetype');
          $this->db->where('fk_branchID', $branchID);
          $query = $this->db->get();
          $result = $query->num_rows();

          if ($result > 0) {
               return $query->result_array();
          } else {
               return false;
          }
     }
     public function fetchfeestotalRows($branchID)
     {
          $this->db->select('fees_discounts.*,academy_years.name as session');
          $this->db->from('fees_discounts');
          $this->db->where('fees_discounts.fk_branchID', $branchID);
          $this->db->join('academy_years', 'academy_years.id = fees_discounts.session_id');
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return $result;
          } else {
               return false;
          }
     }
     public function fetchfeesdiscountdata($branchID, $offset, $perPage)
     {
          $this->db->select('fees_discounts.*,academy_years.name as session');
          $this->db->from('fees_discounts');
          $this->db->where('fees_discounts.fk_branchID', $branchID);
          $this->db->join('academy_years', 'academy_years.id = fees_discounts.session_id');
          $this->db->limit($perPage, $offset);
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return $query->result_array();
          } else {
               return false;
          }
     }
     public function searchByfeesMaster($fees_master, $branchID, $search_date, $student_id)
     {

          $time  = strtotime($search_date);
          $day   = date('d', $time);
          $month = date('m', $time);
          $year  = date('Y', $time);
          $years_months = $year . '-' . $month;
          $this->db->distinct();
          $this->db->select('students.id as student_id,fee_groups_feetype.duration,fee_groups_feetype.id as fess_master_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('student_fees_master', 'student_fees_master.student_id   = students.id');
          $this->db->join('fee_groups_feetype', 'fee_groups_feetype.id   = student_fees_master.fee_session_group_id ');
          $this->db->where("student_fees_master.academy_session_id", $fees_master['session_id']);
          if ($fees_master['duration'] == 'yearly') {
               $this->db->where('fee_groups_feetype.duration', 'yearly');
          }
          if ($fees_master['duration'] == 'monthly') {
               $this->db->where('fee_groups_feetype.duration', 'monthly');
               $this->db->where("DATE_FORMAT(student_fees_master.fee_collect_for,'%Y-%m')", $years_months);
          }
          if ($fees_master['duration'] == 'one_time') {
               $this->db->where('fee_groups_feetype.duration', 'one_time');
          }
          if ($fees_master['duration'] == 'quarterly') {
               $this->db->where("DATE_FORMAT(student_fees_master.fee_collect_for,'%Y-%m')", $years_months);
          }
          if ($fees_master['duration'] == 'half_yearly') {
               $this->db->where("DATE_FORMAT(student_fees_master.fee_collect_for,'%Y-%m')", $years_months);
          }
          $this->db->where('students.id', $student_id);
          $this->db->where('student_fees_master.fee_session_group_id', $fees_master['id']);
          $this->db->from('students');
          $this->db->group_by(array(
               'students.id',
               'fee_groups_feetype.duration',
               'fee_groups_feetype.id'
          ));
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return false;
          } else {
               return true;
          }
     }
     public function searchTrasportFess($branchID, $search_date, $student_id)
     {
          $this->db->distinct();
          $time  = strtotime($search_date);
          $day   = date('d', $time);
          $month = date('m', $time);
          $year  = date('Y', $time);
          $years_months = $year . '-' . $month;
          $this->db->select('students.id as student_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('student_trasport_fees_master', 'student_trasport_fees_master.fk_student_id   = students.id');
          $this->db->where("DATE_FORMAT(student_trasport_fees_master.fee_collect_for,'%Y-%m')", $years_months);
          $this->db->where('students.id', $student_id);
          $this->db->from('students');
          $this->db->group_by('students.id');
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return false;
          } else {
               return true;
          }
     }
     public function searchByfeesMasterReport($fees_master, $branchID, $search_date, $student_id)
     {;
          $time  = strtotime($search_date);
          $day   = date('d', $time);
          $month = date('m', $time);
          $year  = date('Y', $time);
          $years_months = $year . '-' . $month;
          $this->db->distinct();
          $this->db->select('students.id as student_id,fee_groups_feetype.duration,fee_groups_feetype.id as fess_master_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('student_fees_master', 'student_fees_master.student_id   = students.id');
          $this->db->join('fee_groups_feetype', 'fee_groups_feetype.id   = student_fees_master.fee_session_group_id ');
          $this->db->where("student_fees_master.academy_session_id", $fees_master['session_id']);
          if ($fees_master['duration'] == 'yearly') {
               $this->db->where('fee_groups_feetype.duration', 'yearly');
          }
          if ($fees_master['duration'] == 'monthly') {
               $this->db->where('fee_groups_feetype.duration', 'monthly');
               $this->db->where("DATE_FORMAT(student_fees_master.fee_collect_for,'%Y-%m')", $years_months);
          }
          if ($fees_master['duration'] == 'one_time') {
               $this->db->where('fee_groups_feetype.duration', 'one_time');
          }
          if ($fees_master['duration'] == 'quarterly') {
               $this->db->where('DATE(student_fees_master.fee_collect_for) >= DATE("' . $search_date . '" - INTERVAL 3 MONTH)');
          }
          if ($fees_master['duration'] == 'half_yearly') {
               $this->db->where('DATE(student_fees_master.fee_collect_for) >= DATE("' . $search_date . '" - INTERVAL 6 MONTH)');
          }
          $this->db->where('students.id', $student_id);
          $this->db->where('student_fees_master.fee_session_group_id', $fees_master['id']);
          $this->db->from('students');
          $this->db->group_by(array(
               'students.id',
               'fee_groups_feetype.duration',
               'fee_groups_feetype.id'
          ));
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return false;
          } else {
               return true;
          }
     }
     public function searchByfeesMasterGroupWise($fees_master, $branchID, $search_date, $student_id)
     {
          $this->db->distinct();
          $time  = strtotime($search_date);
          $day   = date('d', $time);
          $month = date('m', $time);
          $year  = date('Y', $time);
          $years_months = $year . '-' . $month;
          $this->db->select('students.id as student_id,fee_groups_feetype.duration,fee_groups_feetype.id as fess_master_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('student_fees_master', 'student_fees_master.student_id   = students.id');
          $this->db->join('fee_groups_feetype', 'fee_groups_feetype.id   = student_fees_master.fee_session_group_id ');
          $this->db->where('students.created_by', $branchID);
          $this->db->where("student_fees_master.academy_session_id", $fees_master['session_id']);
          if ($fees_master['duration'] == 'yearly') {
               $this->db->where('fee_groups_feetype.duration', 'yearly');
          }
          if ($fees_master['duration'] == 'monthly') {
               $this->db->where('fee_groups_feetype.duration', 'monthly');
               $this->db->where("DATE_FORMAT(student_fees_master.fess_collect_date,'%Y-%m')", $years_months);
          }
          if ($fees_master['duration'] == 'one_time') {
               $this->db->where('fee_groups_feetype.duration', 'one_time');
          }
          if ($fees_master['duration'] == 'quarterly') {
               $this->db->where('DATE(student_fees_master.fee_collect_for) >= DATE("' . $search_date . '" - INTERVAL 3 MONTH)');
          }
          if ($fees_master['duration'] == 'half_yearly') {
               $this->db->where('DATE(student_fees_master.fee_collect_for) >= DATE("' . $search_date . '" - INTERVAL 6 MONTH)');
          }
          $this->db->where('students.id', $student_id);
          $this->db->where('student_fees_master.fee_session_group_id', $fees_master['id']);
          $this->db->from('students');
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return $query->result_array();
          } else {
               return false;
          }
     }

     public function getEmiDetails($emi_id, $branchID, $fk_student_id)
     {
          $this->db->distinct();
          $this->db->select('students.id as student_id,students.firstname,students.lastname,students.father_name,students.guardian_phone,classes.class,sections.section,emi.emi_date,emi.amount as emi_amount,emi.name as Fees_info,emi.emi_discount');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('emi', 'emi.fk_student_id = students.id');
          $this->db->where("emi.id", $emi_id);
          $this->db->where("emi.fk_student_id", $fk_student_id);
          $this->db->where("students.created_by", $branchID);
          $this->db->from('students');
          $this->db->group_by(array(
               'students.id',
               'students.firstname',
               'students.lastname',
               'students.father_name',
               'students.guardian_phone',
               'classes.class',
               'sections.section',
               'emi.emi_date',
               'emi.amount',
               'emi.name',
               'emi.emi_discount'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getReciptDetails($admission_id, $active_session)
     {
          $this->db->distinct();
          $this->db->select("students.id as student_id, students.firstname,students.lastname,students.roll_no,fee_receipt.receipt_no,fee_receipt.payment_mode,fee_receipt.receipt_date,students.father_name,students.guardian_phone,classes.class,sections.section,admission_fees_details.amount as emi_amount, admission_fees_details.fees_info as Fees_info,admission_details.due_amount,admission_details.discount as emi_discount,admission_details.course_fees as total_payable_amount,admission_details.due_amount_payment_date,students.admission_no ,admission_details.id as admission_id", false,);
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id  = students.id');
          // join only the admission's first receipt; joining all receipts multiplies the fee rows
          $this->db->join('fee_receipt', 'fee_receipt.id = (SELECT MIN(fr.id) FROM fee_receipt fr WHERE fr.addmission_id = admission_details.id)', '', false);
          $this->db->join('admission_fees_details', 'admission_fees_details.fk_admission_details_id  = admission_details.id');
          $this->db->where("admission_details.id", $admission_id);
          $this->db->where("student_session.session_id", $active_session);
          $this->db->from('students');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function paymentHistory($admission_id, $branchID)
     {
          $this->db->select('fee_receipt.id as recipt_id,fee_receipt.payment_status,fee_receipt.receipt_amount,fee_receipt.fees_discount,fee_receipt.due_amount,fee_receipt.receipt_date,fee_receipt.payment_mode,fee_receipt.receipt_no');
          $this->db->where("fee_receipt.addmission_id", $admission_id);
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $this->db->from('fee_receipt');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function paymentHistoryFeesMaster($receipt_id, $branchID)
     {
          $this->db->select('fee_receipt.id as recipt_id,fee_receipt.payment_status,fee_receipt.receipt_amount,fee_receipt.fees_discount,fee_receipt.due_amount,fee_receipt.receipt_date,fee_receipt.payment_mode,fee_receipt.receipt_no');
          $this->db->where("fee_receipt.id", $receipt_id);
          $this->db->or_where("fee_receipt.parent_recipt_id", $receipt_id);
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $this->db->from('fee_receipt');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function paymentHistoryFeesMasterSum($receipt_id, $branchID)
     {
          $this->db->select('SUM(fee_receipt.receipt_amount) as total_paid,SUM(fee_receipt.fees_discount) as total_discount');
          $this->db->where("fee_receipt.id", $receipt_id);
          $this->db->or_where("fee_receipt.parent_recipt_id", $receipt_id);
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $this->db->from('fee_receipt');
          $query = $this->db->get();
          return $query->row();
     }
     public function getReciptDetailsAdmissionDetails($student_id, $branchID, $academy_session_id)
     {
          $this->db->distinct();
          $this->db->select('fee_receipt.id as recipt_id,students.id as student_id,fee_receipt.payment_mode, students.firstname,students.lastname,students.father_name,students.guardian_phone,classes.class,sections.section, fee_receipt.receipt_amount,fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.receipt_amount as total_amount,fee_receipt.due_amount,fee_receipt.fees_discount as emi_discount,admission_details.course_fees as total_payable_amount,admission_details.due_amount_payment_date,students.admission_no,fee_receipt.payment_status,admission_details.id as admission_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id  = students.id');
          $this->db->join('fee_receipt', 'fee_receipt.addmission_id = admission_details.id', 'left');
          $this->db->where("admission_details.student_id ", $student_id);
          $this->db->where("student_session.session_id", $academy_session_id);
          $this->db->where("fee_receipt.academy_session_id", $academy_session_id);
          $this->db->from('students');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getstudentLeadgerAdmissionDetails($student_id, $academy_session_id)
     {
          $this->db->distinct();
          $this->db->select('fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.receipt_amount,fee_receipt.receipt_amount as amount,fee_receipt.receipt_amount as paid_amount,fee_receipt.due_amount, fee_receipt.fees_discount as admission_discount,admission_details.course_fees as total_payable_amount,admission_details.due_amount_payment_date,students.admission_no,fee_receipt.payment_status,admission_details.id as admission_id,fee_receipt.receipt_date as filiter_date,"paid" AS payment_type,"Admission Fees" AS fees_name,admission_details.due_amount_payment_date as next_due_date');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id  = students.id');
          $this->db->join('fee_receipt', 'fee_receipt.addmission_id = admission_details.id');
          $this->db->where("admission_details.student_id ", $student_id);
          $this->db->where("student_session.session_id", $academy_session_id);
          $this->db->from('students');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getReciptDetailsAdmissionDetailsReport($student_id, $academy_session_id)
     {
          $this->db->distinct();
          $this->db->select('students.id as student_id,fee_receipt.payment_mode,fee_receipt.receipt_amount,fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.receipt_amount as total_amount,fee_receipt.due_amount,fee_receipt.fees_discount as admission_discount,admission_details.course_fees as total_payable_amount,admission_details.due_amount_payment_date,admission_details.due_amount_payment_date as next_due_date,students.admission_no,fee_receipt.payment_status,admission_details.id as admission_id,fee_receipt.receipt_date as filiter_date,"paid" AS payment_type,"Admission Fees" AS fees_name');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id  = students.id');
          $this->db->join('fee_receipt', 'fee_receipt.addmission_id = admission_details.id');
          $this->db->join('settings', 'settings.fk_branchId = students.created_by', 'left');
          $this->db->where("admission_details.student_id ", $student_id);
          $this->db->where("student_session.session_id", $academy_session_id);
          $this->db->from('students');
          $this->db->group_by(array(
               'students.id',
               'fee_receipt.payment_mode',
               'fee_receipt.receipt_amount',
               'fee_receipt.receipt_no',
               'fee_receipt.receipt_date',
               'fee_receipt.due_amount',
               'fee_receipt.fees_discount',
               'admission_details.course_fees',
               'admission_details.due_amount_payment_date',
               'students.admission_no',
               'fee_receipt.payment_status',
               'admission_details.id'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function receipt_settings($branchID)
     {
          $this->db->select('fee_receipt_setting.*,settings.theme_primary,settings.theme_secondary,settings.theme_secondary,settings.logo,settings.time_zone,settings.currency,settings.currency_symbol,fee_receipt_setting.receipt_notes');
          $this->db->from('settings');
          $this->db->join('fee_receipt_setting', 'fee_receipt_setting.fk_branchID = settings.fk_branchID');
          $this->db->where('settings.fk_branchID', $branchID);
          $query = $this->db->get();
          return $query->result_array();
     }
     public function searchfeesByFeesMasterStudentIds($student_ids, $class, $section_id, $fk_batch_id, $branchID, $academy_session_id)
     {
          $this->db->distinct();
          $this->db->select('students.id,students.admission_no,students.roll_no,CONCAT(students.firstname," ",students.lastname) AS full_name,students.father_name,students.guardian_phone,classes.class,sections.section,IFnull(students.payment_status,"due") as payment_status ,classes.id as class_id,sections.section as section,sections.id as section_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->where('student_session.session_id', $academy_session_id);
          $this->db->where('student_session.class_id', $class);
          if ($section_id != "") {
               $this->db->where('student_session.section_id', $section_id);
          }
          $this->db->where('students.created_by', $branchID);
          if (is_array($student_ids) && count($student_ids) > 0) {
               $this->db->where_in('students.id', $student_ids);
          }
          $this->db->where('students.Profile_status', 'Completed');
          $this->db->from('students');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function searchfeesByFeesMasterStudentIdsPaidStudents($student_ids, $class, $section_id, $fk_batch_id, $branchID, $academy_session_id)
     {
          $this->db->distinct();
          $this->db->select('students.id,students.admission_no,students.roll_no,CONCAT(students.firstname," ",students.lastname) AS full_name,students.father_name,students.guardian_phone,classes.class,sections.section,IFnull(students.payment_status,"paid") as payment_status ,classes.id as class_id,sections.section as section,sections.id as section_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->where('student_session.class_id', $class);
          if ($section_id != "") {
               $this->db->where('student_session.section_id', $section_id);
          }
          $this->db->where('students.created_by', $branchID);
          if (is_array($student_ids) && count($student_ids) > 0) {
               $this->db->where_not_in('students.id', $student_ids);
          }
          $this->db->where('student_session.session_id', $academy_session_id);
          $this->db->where('students.Profile_status', 'Completed');
          $this->db->from('students');
          $query = $this->db->get();
          $data = $query->result_array();
          $ids = array_column($query->result_array(), 'id');
          return array('data' => $data, 'id' => $ids);
     }

     public function searchfeesByFeesMasterStudentIdsDueStudents($student_ids, $class, $section_id, $fk_batch_id, $branchID, $academy_session_id)
     {
          $this->db->distinct();
          $this->db->select("students.id,students.admission_no,students.roll_no,CONCAT(students.firstname,' ',students.lastname) AS full_name,students.father_name,students.guardian_phone,classes.class,sections.section,COALESCE(payment_status, 'due') as payment_status ,classes.id as class_id,sections.section as section,sections.id as section_id");
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->where('student_session.class_id', $class);
          if ($section_id != "") {
               $this->db->where('student_session.section_id', $section_id);
          }
          $this->db->where('students.created_by', $branchID);
          if (is_array($student_ids) && count($student_ids) > 0) {
               $this->db->where_in('students.id', $student_ids);
          }
          $this->db->where('student_session.session_id', $academy_session_id);
          $this->db->where('students.Profile_status', 'Completed');
          $this->db->from('students');
          $query = $this->db->get();
          return $query->result_array();
     }

     public function serachStudent($branchID, $academy_session_id, $keyword)
     {
          $this->db->distinct();
          $this->db->select('students.id,students.admission_no,students.roll_no,CONCAT(students.firstname," ",students.lastname) AS full_name,students.father_name,students.guardian_phone,classes.class,sections.section,IFnull(students.payment_status,"paid") as payment_status ,classes.id as class_id,sections.section as section,sections.id as section_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->where('students.created_by', $branchID);
          $this->db->where('student_session.session_id', $academy_session_id);
          $this->db->where('students.Profile_status', 'Completed');
          $this->db->where("(students.ec_no LIKE '%" . $keyword . "%' OR students.guardian_phone LIKE '%" . $keyword . "%' OR students.firstname LIKE '%" . $keyword . "%' OR students.lastname LIKE '%" . $keyword . "%' OR students.mobileno LIKE '%" . $keyword . "%' OR students.father_phone LIKE '%" . $keyword . "%' OR students.mother_phone LIKE '%" . $keyword . "%')", null, false);
          $this->db->from('students');
          $query = $this->db->get();
          return  array('data' => $query->result_array(), 'rows' => $query->num_rows());
     }

     public function getFeesMasterDetails($branchID, $class, $academy_session_id, $category_id)
     {
          $this->db->select('fee_groups_feetype.id,fee_groups_feetype.duration, fee_groups_feetype.session_id,fee_groups_feetype.amount as due_amount, feetype.type as fees_name,feetype.code as fees_code, fee_groups_feetype.due_date as fees_start_date,fee_groups.name as group_name,fee_groups_feetype.extra_curricular_activity');
          $this->db->join('feetype', 'feetype.id = fee_groups_feetype.feetype_id',);
          $this->db->join('fee_groups', 'fee_groups.id = fee_groups_feetype.fees_group_id');
          if ($class != '') {
               $this->db->where("fee_groups_feetype.class_id", $class);
          }
          if ($category_id != '' || $category_id != 0) {
               $this->db->where("fee_groups_feetype.caragory_id", $category_id);
          }
          $this->db->where("fee_groups_feetype.session_id", $academy_session_id);
          $this->db->where("fee_groups_feetype.extra_curricular_activity", "No");
          $this->db->where("fee_groups_feetype.fk_branchID", $branchID);
          $this->db->order_by("fee_groups.name", "ASC");
          $this->db->from('fee_groups_feetype');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function extraCurricularFeesMasterDetails($branchID, $academy_session_id, $student_id)
     {
          $this->db->distinct();
          $this->db->select('fee_groups_feetype.id,fee_groups_feetype.duration, fee_groups_feetype.session_id,fee_groups_feetype.amount as due_amount, feetype.type as fees_name,feetype.code as fees_code, fee_groups_feetype.due_date as fees_start_date,fee_groups.name as group_name,fee_groups_feetype.extra_curricular_activity');
          $this->db->join('feetype', 'feetype.id = fee_groups_feetype.feetype_id',);
          $this->db->join('fee_groups', 'fee_groups.id = fee_groups_feetype.fees_group_id');
          $this->db->join('assign_extracurricular', 'assign_extracurricular.fk_fee_groups_feetype_id =fee_groups_feetype.id');
          $this->db->where("assign_extracurricular.fk_student_id", $student_id);
          $this->db->where("fee_groups_feetype.session_id", $academy_session_id);
          $this->db->where("fee_groups_feetype.fk_branchID", $branchID);
          $this->db->order_by("fee_groups.name", "ASC");
          $this->db->from('fee_groups_feetype');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getFeesMasterPaid($branchID, $class, $student_id, $academy_session_id, $fk_receipt_id)
     {
          $this->db->select('student_fees_master.student_id,feetype.type,fee_groups_feetype.id,fee_groups_feetype.amount,fee_groups_feetype.duration, fee_groups_feetype.session_id,fee_groups_feetype.amount as paid_amount,feetype.type as fees_name,feetype.code as fees_code,student_fees_master.fess_collect_date,student_fees_master.fee_collect_for,student_fees_master.fee_collect_for as filiter_date,fee_receipt.receipt_no,fee_receipt.receipt_amount,fee_receipt.id as receipt_id,fee_receipt.payment_status,fee_receipt.due_amount,student_fees_master.late_fine,"paid" AS payment_type,fee_receipt.fees_discount');
          $this->db->join('feetype', 'feetype.id = fee_groups_feetype.feetype_id');
          $this->db->join('student_fees_master', 'student_fees_master.fee_session_group_id  = fee_groups_feetype.id');
          $this->db->join('fee_receipt', 'fee_receipt.id  = student_fees_master.fk_receipt_id');
          if ($student_id != '') {
               $this->db->where("student_fees_master.student_id ", $student_id);
          }
          if ($class != '') {
               $this->db->where("fee_groups_feetype.class_id", $class);
          }
          $this->db->where("student_fees_master.fk_receipt_id ", $fk_receipt_id);
          $this->db->where("fee_receipt.academy_session_id", $academy_session_id);
          $this->db->where("fee_groups_feetype.fk_branchID", $branchID);
          $this->db->from('fee_groups_feetype');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function geTransportPaid($fk_receipt_id, $payment_mode)
     {
          $this->db->select('student_trasport_fees_master.id,student_trasport_fees_master.fk_student_id as student_id,student_trasport_fees_master.fees_name as type,student_trasport_fees_master.fees_name,student_trasport_fees_master.amount as paid_amount,fee_receipt.receipt_no,fee_receipt.receipt_amount,fee_receipt.id as receipt_id,fee_receipt.payment_status,fee_receipt.due_amount,student_trasport_fees_master.late_fine,"paid" AS payment_type,"duration" AS monthly,student_trasport_fees_master.fess_collect_date,student_trasport_fees_master.fee_collect_for,student_trasport_fees_master.fee_collect_for as filiter_date');
          $this->db->from('student_trasport_fees_master');
          $this->db->join('fee_receipt', 'fee_receipt.id  = student_trasport_fees_master.fk_receipt_id');
          $this->db->where('student_trasport_fees_master.fk_receipt_id', $fk_receipt_id);
          if ($payment_mode != '') {
               $this->db->where("fee_receipt.payment_mode", $payment_mode);
          }
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getLibraryFinePaid($fk_receipt_id, $payment_mode)
     {
          $this->db->select('libary_fine.id,fee_receipt.fk_student_id as student_id,"Library Book Late Fine" AS type,CONCAT("Library Book Late Fine - ", COALESCE(books.book_title, "")) AS fees_name,libary_fine.paid_amount,fee_receipt.receipt_no,fee_receipt.receipt_amount,fee_receipt.id as receipt_id,fee_receipt.payment_status,libary_fine.due_amount,libary_fine.paid_amount as late_fine,"paid" AS payment_type,book_issues.issue_date,book_issues.return_date,fee_receipt.receipt_date as fess_collect_date,fee_receipt.receipt_date as fee_collect_for,fee_receipt.receipt_date as filiter_date', false);
          $this->db->from('libary_fine');
          $this->db->join('fee_receipt', 'fee_receipt.id = libary_fine.fk_receipt_id');
          $this->db->join('book_issues', 'book_issues.id = libary_fine.fk_bookIssed_id', 'left');
          $this->db->join('books', 'books.id = book_issues.book_id', 'left');
          $this->db->where('libary_fine.fk_receipt_id', $fk_receipt_id);
          $this->db->where('fee_receipt.receipt_type', 'book_late_fine');
          if ($payment_mode != '') {
               $this->db->where("fee_receipt.payment_mode", $payment_mode);
          }
          $query = $this->db->get();
          return $query->result_array();
     }

     public function get_total_paid_amount($fk_receipt_id)
     {
          $this->db->select('student_fees_master.student_id,feetype.type,fee_groups_feetype.id,fee_groups_feetype.duration, fee_groups_feetype.session_id,fee_groups_feetype.amount as paid_amount, feetype.type as fees_name,feetype.code as fees_code,student_fees_master.fess_collect_date,student_fees_master.fee_collect_for,fee_receipt.receipt_no,fee_receipt.receipt_amount,student_fees_master.late_fine');
          $this->db->join('feetype', 'feetype.id = fee_groups_feetype.feetype_id');
          $this->db->join('student_fees_master', 'student_fees_master.fee_session_group_id  = fee_groups_feetype.id');
          $this->db->join('fee_receipt', 'fee_receipt.id  = student_fees_master.fk_receipt_id');
          $this->db->where("student_fees_master.fk_receipt_id ", $fk_receipt_id);
          $this->db->from('fee_groups_feetype');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getFeesTrasportPaid($branchID, $student_id, $academy_session_id, $fk_receipt_id)
     {
          $this->db->distinct();
          $this->db->select('student_trasport_fees_master.id,student_trasport_fees_master.fk_student_id as student_id,student_trasport_fees_master.duration, student_trasport_fees_master.amount as paid_amount,student_trasport_fees_master.amount as receipt_amount,student_trasport_fees_master.amount , student_trasport_fees_master.fees_name,student_trasport_fees_master.fess_collect_date,student_trasport_fees_master.fee_collect_for,student_trasport_fees_master.fee_collect_for as filiter_date,fee_receipt.receipt_no,fee_receipt.id as receipt_id,fee_receipt.due_amount,student_trasport_fees_master.late_fine,fee_receipt.payment_status,fee_receipt.fees_discount');
          $this->db->join('fee_receipt', 'fee_receipt.id  = student_trasport_fees_master.fk_receipt_id', 'INNER');
          if ($student_id != '') {
               $this->db->where("student_trasport_fees_master.fk_student_id ", $student_id);
          }
          $this->db->where("fee_receipt.id ", $fk_receipt_id);
          $this->db->where("student_trasport_fees_master.academy_session_id", $academy_session_id);
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $this->db->from('student_trasport_fees_master');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getFeesTrasportPaidPrint($branchID, $fk_receipt_id, $active_session)
     {
          $this->db->distinct();
          $this->db->select('students.id as student_id,students.admission_no,students.firstname,students.roll_no,students.lastname,students.father_name,students.guardian_phone,classes.class,sections.section,student_trasport_fees_master.id,student_trasport_fees_master.fk_student_id as student_id,student_trasport_fees_master.duration, student_trasport_fees_master.amount as emi_amount, student_trasport_fees_master.fees_name as Fees_info,student_trasport_fees_master.fess_collect_date,student_trasport_fees_master.fee_collect_for,fee_receipt.receipt_no,student_trasport_fees_master.late_fine,fee_receipt.receipt_amount as total_amount,fee_receipt.notes as remarks,fee_receipt.fees_discount as emi_discount,fee_receipt.total_payable_amount,fee_receipt.due_amount,fee_receipt.payment_mode,fee_receipt.fine_details');
          $this->db->join('fee_receipt', 'fee_receipt.id  = student_trasport_fees_master.fk_receipt_id');
          $this->db->join('students', 'students.id = student_trasport_fees_master.fk_student_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->where("fee_receipt.id ", $fk_receipt_id);
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $this->db->from('student_trasport_fees_master');
          $query = $this->db->get();
          return $query->result_array();
     }

     public function getFeesMasterPaidReports($branchID, $student_id, $academy_session_id)
     {
          $this->db->distinct();
          $this->db->select('fee_receipt.id as fees_receipt_id, fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.receipt_amount as total_paid_amount,fee_receipt.fk_student_id, feetype.type as fees_name,feetype.code as fees_code,student_fees_master.fess_collect_date,student_fees_master.fee_collect_for,fee_receipt.receipt_no,fee_receipt.fees_discount');
          if ($student_id != '') {
               $this->db->where("fee_receipt.fk_student_id ", $student_id);
          }
          $this->db->join('student_fees_master', 'student_fees_master.fk_receipt_id  = fee_receipt.id');
          $this->db->join('fee_groups_feetype', 'fee_groups_feetype.id = student_fees_master.fee_session_group_id ');
          $this->db->join('feetype', 'feetype.id = fee_groups_feetype.feetype_id');
          $this->db->where("fee_receipt.academy_session_id", $academy_session_id);
          $this->db->where("fee_receipt.addmission_id", 0);
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $this->db->from('fee_receipt');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getFeesMasterPaidGroup($branchID, $student_id, $academy_session_id)
     {
          
          $bindings = [$academy_session_id, $branchID];
          $studentFilterSql = '';
          if ($student_id != '') {
               $studentFilterSql = ' AND chain_root.fk_student_id = ?';
               $bindings[] = $student_id;
          }

          // Each fee payment chain is rooted at a 'Fees_master' receipt; follow-up
          // partial payments are inserted as 'partially_paid' receipts pointing back
          // to the root via parent_recipt_id. The row identity (id, receipt_no, etc.)
          // must stay the root's, since student_fees_master/transport/store lookups
          // and follow-up payments are keyed off the root id - only the payment
          // status and due amount should reflect the latest receipt in the chain.
          $latestReceiptMapSql = "
               SELECT chain_root.id AS root_id, MAX(chain.id) AS latest_id
               FROM fee_receipt chain_root
               INNER JOIN fee_receipt chain
                    ON chain.id = chain_root.id OR chain.parent_recipt_id = chain_root.id
               WHERE chain_root.receipt_type = 'Fees_master'
                    AND chain_root.addmission_id = 0
                    AND chain_root.academy_session_id = ?
                    AND chain_root.fk_branchID = ?
                    {$studentFilterSql}
               GROUP BY chain_root.id
          ";

          $sql = "
               SELECT
                    fee_receipt.id AS fees_receipt_id,
                    fee_receipt.receipt_no,
                    fee_receipt.receipt_date,
                    fee_receipt.receipt_date AS filiter_date,
                    fee_receipt.fk_student_id,
                    fee_receipt.total_payable_amount,
                    fee_receipt.fees_discount,
                    latest_receipt.payment_status AS payment_status,
                    latest_receipt.due_amount AS due_amount,
                    fee_receipt.next_due_date,
                    fee_receipt.receipt_type,
                    fee_receipt.Fees_info,
                    fee_receipt.parent_recipt_id,
                    fee_receipt.receipt_amount AS total_paid_amount,
                    'paid' AS type
               FROM fee_receipt
               INNER JOIN ({$latestReceiptMapSql}) AS latest_map ON latest_map.root_id = fee_receipt.id
               INNER JOIN fee_receipt AS latest_receipt ON latest_receipt.id = latest_map.latest_id
               ORDER BY latest_receipt.receipt_date DESC, latest_receipt.id DESC
          ";

          $query = $this->db->query($sql, $bindings);
          return $query ? $query->result_array() : [];
     }

     public function getPaidFessMasterReportData($branchID, $student_id, $academy_session_id, $session_start, $session_end)
     {
          $this->db->select('fee_receipt.id as fees_receipt_id, fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.receipt_amount as total_paid_amount,fee_receipt.Fees_info as fees_name,fee_receipt.fees_discount');
          if ($student_id != '') {
               $this->db->where("fee_receipt.fk_student_id ", $student_id);
          }
          $this->db->where("fee_receipt.academy_session_id", $academy_session_id);
          $this->db->where("fee_receipt.receipt_type!=", 'store_payment');
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $this->db->from('fee_receipt');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getfeesMasterfees($branchID, $student_id, $academy_session_id, $report_type)
     {
          $this->db->select([
               'fee_receipt.id AS fees_receipt_id',
               'fee_receipt.receipt_no',
               'fee_receipt.receipt_date',
               'fee_receipt.receipt_amount AS total_paid_amount',
               'fee_receipt.Fees_info AS fees_name',
               'fee_receipt.fees_discount',
               'fee_receipt.payment_status',
               'fee_receipt.due_amount',
               'fee_receipt.next_due_date',
               'fee_receipt.receipt_amount as paid_amount',
               'fee_receipt.receipt_amount as amount',
               'fee_receipt.receipt_amount as receipt_amount',
               'fee_receipt.total_fine',
               'fee_receipt.receipt_date as filiter_date',
               'fee_receipt.receipt_type',
               'fee_receipt.payment_status'
          ]);

          $this->db->from('fee_receipt');

          if (!empty($student_id)) {
               $this->db->where('fee_receipt.fk_student_id', $student_id);
          }

          $this->db->where('fee_receipt.academy_session_id', $academy_session_id);
          $this->db->where('fee_receipt.fk_branchID', $branchID);
          $this->db->group_start()

               ->where('fee_receipt.receipt_type', 'Fees_master')

               ->or_group_start()
               ->where('fee_receipt.receipt_type', 'partially_paid')
               ->where('fee_receipt.addmission_id', 0)
               ->group_end();

          if ($report_type == 'ledger') {
               $this->db->or_where('fee_receipt.receipt_type', 'store_payment');
               $this->db->or_where('fee_receipt.receipt_type', 'book_late_fine');
          }

          $this->db->group_end();;

          $query = $this->db->get();
          return $query->result_array();
     }
     public function getFeesMasterPaidGroupReports($branchID = null, $student_id = null, $academy_session_id = null, $duration = [], $fees_type = null, $class = null, $section = null, $payment_mode = null)
     {
          $this->db->distinct();
          $start_date = $duration[0];
          $end_date = $duration[1];
          $this->db->select('students.id as student_id,students.firstname,students.lastname,students.father_name,students.guardian_phone,classes.class,sections.section,fee_receipt.id as fees_receipt_id, fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.receipt_amount as total_paid_amount,fee_receipt.receipt_type,fee_receipt.Fees_info,fee_receipt.payment_mode,fee_receipt.TxnId,students.ec_no');
          if ($student_id != '') {
               $this->db->where("students.id", $student_id);
          }
          $this->db->join('students', 'students.id  = fee_receipt.fk_student_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          if ($section != '') {
               $this->db->where("student_session.section_id", $section);
          }
          if ($class != '') {
               $this->db->where("student_session.class_id", $class);
          }
          if ($payment_mode != '') {
               $this->db->where("fee_receipt.payment_mode", $payment_mode);
          }
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $this->db->where("student_session.session_id", $academy_session_id);
          $this->db->where("fee_receipt.academy_session_id", $academy_session_id);
          $this->db->join('student_fees_master as sfm', 'sfm.fk_receipt_id = fee_receipt.id', 'left');
          $this->db->join('student_fees_master as sfm_parent', 'sfm_parent.fk_receipt_id = fee_receipt.parent_recipt_id', 'left');
          $this->db->join('student_trasport_fees_master as stfm', 'stfm.fk_receipt_id = fee_receipt.id', 'left');
          $this->db->join('student_trasport_fees_master as stfm_parent', 'stfm_parent.fk_receipt_id = fee_receipt.parent_recipt_id', 'left');
          $this->db->join('fee_groups_feetype as fgf', 'fgf.id = sfm.fee_session_group_id', 'left');
          $this->db->where("DATE(fee_receipt.receipt_date) BETWEEN '$start_date' AND '$end_date'");
          $this->db->where("fee_receipt.addmission_id", "0");
          $this->db->from('fee_receipt');
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getFeesMasterPaidGroupTransportReports($branchID = null, $student_id = null, $academy_session_id = null, $duration = [], $fees_type = null, $class = null, $section = null, $payment_mode = null)
     {
          $this->db->distinct();
          $start_date = $duration[0];
          $end_date = $duration[1];
          $this->db->select("students.id as student_id,students.firstname,students.lastname,students.father_name,students.guardian_phone,classes.class,sections.section,fee_receipt.id as fees_receipt_id, fee_receipt.receipt_no,fee_receipt.receipt_date,(COALESCE(SUM(stfm.amount),0) + COALESCE(SUM(stfm_parent.amount),0)) as total_paid_amount,fee_receipt.receipt_type,fee_receipt.Fees_info,fee_receipt.payment_mode,fee_receipt.TxnId,students.ec_no", false);
          if ($student_id != '') {
               $this->db->where("students.id", $student_id);
          }
          $this->db->join('students', 'students.id  = fee_receipt.fk_student_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          if ($section != '') {
               $this->db->where("student_session.section_id", $section);
          }
          if ($class != '') {
               $this->db->where("student_session.class_id", $class);
          }
          if ($payment_mode != '') {
               $this->db->where("fee_receipt.payment_mode", $payment_mode);
          }
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $this->db->join('student_trasport_fees_master as stfm', 'stfm.fk_receipt_id = fee_receipt.id');
          $this->db->join('student_trasport_fees_master as stfm_parent', 'stfm_parent.fk_receipt_id = fee_receipt.parent_recipt_id', 'left');
          $this->db->where("DATE(fee_receipt.receipt_date) BETWEEN '$start_date' AND '$end_date'");
          $this->db->where("student_session.current_status", "Active");
          $this->db->from('fee_receipt');
          $this->db->group_by(array(
               'fee_receipt.id',
               'students.id',
               'students.firstname',
               'students.lastname',
               'students.father_name',
               'students.guardian_phone',
               'classes.class',
               'sections.section',
               'fee_receipt.receipt_no',
               'fee_receipt.receipt_date',
               'fee_receipt.receipt_type',
               'fee_receipt.Fees_info',
               'fee_receipt.payment_mode',
               'fee_receipt.TxnId',
               'students.ec_no'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getFeesMasterPaidGroupReports_old($branchID = null, $student_id = null, $academy_session_id = null, $duration = [], $fees_type = null, $class = null, $section = null, $payment_mode = null)
     {
          $this->db->distinct();
          $start_date = $duration[0];
          $end_date = $duration[1];
          $this->db->select('students.id as student_id,students.firstname,students.lastname,students.father_name,students.guardian_phone,classes.class,sections.section,fee_receipt.id as fees_receipt_id, fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.receipt_amount as total_paid_amount,fee_receipt.receipt_type,fee_receipt.Fees_info,fee_receipt.payment_mode,fee_receipt.TxnId,students.ec_no');
          if ($student_id != '') {
               $this->db->where("students.id", $student_id);
          }
          $this->db->join('students', 'students.id  = fee_receipt.fk_student_id');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          if ($section != '') {
               $this->db->where("student_session.section_id", $section);
          }
          if ($class != '') {
               $this->db->where("student_session.class_id", $class);
          }
          if ($payment_mode != '') {
               $this->db->where("fee_receipt.payment_mode", $payment_mode);
          }
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $this->db->join('student_fees_master', 'student_fees_master.fk_receipt_id = fee_receipt.id', 'left');
          $this->db->join('student_trasport_fees_master', 'student_trasport_fees_master.fk_receipt_id = fee_receipt.id', 'left');
          $this->db->join('fee_groups_feetype', 'fee_groups_feetype.id = student_fees_master.fee_session_group_id');
          $this->db->where("DATE(fee_receipt.receipt_date) BETWEEN '$start_date' AND '$end_date'");
          $this->db->from('fee_receipt');
          $this->db->group_by(array(
               'fee_receipt.id',
               'students.id',
               'students.firstname',
               'students.lastname',
               'students.father_name',
               'students.guardian_phone',
               'classes.class',
               'sections.section',
               'fee_receipt.receipt_no',
               'fee_receipt.receipt_date',
               'fee_receipt.receipt_amount',
               'fee_receipt.receipt_type',
               'fee_receipt.Fees_info',
               'fee_receipt.payment_mode',
               'fee_receipt.TxnId',
               'students.ec_no'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function AdmissionFeesCollection($branchID, $student_id, $academy_session_id, $duration, $fees_type, $class, $section, $payment_mode)
     {
          //students.id as student_id,students.firstname,students.lastname,students.father_name,students.guardian_phone,classes.class,sections.section,fee_receipt.id as fees_receipt_id, fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.receipt_amount as total_paid_amount,fee_receipt.receipt_type,fee_receipt.Fees_info,fee_receipt.payment_mode,fee_receipt.TxnId,students.ec_no
          $this->db->distinct();
          $start_date = $duration[0];
          $end_date = $duration[1];
          $this->db->select('students.id as student_id,students.firstname,students.lastname,students.father_name,students.guardian_phone,classes.class,sections.section,fee_receipt.id as fees_receipt_id, fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.receipt_amount as total_paid_amount,fee_receipt.receipt_type,fee_receipt.Fees_info as fees_name,fee_receipt.payment_mode,fee_receipt.TxnId,students.ec_no');
          $this->db->select('(SELECT GROUP_CONCAT(CONCAT(fees_info, " : ", amount) SEPARATOR ", ") FROM admission_fees_details WHERE fk_admission_details_id = admission_details.id) as fees_name');
          if ($student_id != '') {
               $this->db->where("students.id", $student_id);
          }
          $this->db->from('students');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('admission_details', 'admission_details.student_id = students.id');
          $this->db->join('fee_receipt', 'fee_receipt.addmission_id = admission_details.id');
          $this->db->where("fee_receipt.academy_session_id", $academy_session_id);
          $this->db->where("student_session.session_id", $academy_session_id);
          if ($section != '') {
               $this->db->where("student_session.section_id", $section);
          }
          if ($class != '') {
               $this->db->where("student_session.class_id", $class);
          }
          if ($payment_mode != '') {
               $this->db->where("fee_receipt.payment_mode", $payment_mode);
          }
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $this->db->where("DATE(fee_receipt.receipt_date) BETWEEN '$start_date' AND '$end_date'");
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getReciptDetailsFeesMaster($receipt_id, $branchID, $active_session)
     {
          $this->db->distinct();
          $this->db->select('students.id as student_id,students.roll_no,students.address,students.admission_no,students.firstname,students.lastname,students.father_name,students.guardian_phone,classes.class,sections.section,student_fees_master.fess_collect_date as emi_date, student_fees_master.amount as emi_amount,student_fees_master.late_fine,fee_receipt.receipt_amount,fee_receipt.receipt_no,fee_receipt.receipt_date,feetype.type as Fees_info,feetype.fees_duration as duration,fee_receipt.payment_mode,fee_receipt.receipt_amount as total_amount,fee_receipt.receipt_amount as total_payable_amount,fee_receipt.notes as remarks,fee_receipt.fees_discount as emi_discount,fee_receipt.due_amount,fee_receipt.fine_details,student_fees_master.fee_collect_for,fee_receipt.total_payable_amount,fee_receipt.next_due_date as due_amount_payment_date,fee_receipt.total_fine,fee_receipt.fine_details');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('student_fees_master', 'student_fees_master.student_id  = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('fee_receipt', 'fee_receipt.id = student_fees_master.fk_receipt_id');
          $this->db->join('fee_groups_feetype', 'fee_groups_feetype.id = student_fees_master.fee_session_group_id');
          $this->db->join('feetype', 'feetype.id = fee_groups_feetype.feetype_id');
          $this->db->where("fee_receipt.id", $receipt_id);
          $this->db->where("students.created_by", $branchID);
          $this->db->from('students');
          $this->db->group_by(array(
               'student_fees_master.id',
               'students.id',
               'students.roll_no',
               'students.address',
               'students.admission_no',
               'students.firstname',
               'students.lastname',
               'students.father_name',
               'students.guardian_phone',
               'classes.class',
               'sections.section',
               'student_fees_master.fess_collect_date',
               'student_fees_master.amount',
               'student_fees_master.late_fine',
               'fee_receipt.receipt_amount',
               'fee_receipt.receipt_no',
               'fee_receipt.receipt_date',
               'feetype.type',
               'feetype.fees_duration',
               'fee_receipt.payment_mode',
               'fee_receipt.receipt_amount',
               'fee_receipt.notes',
               'fee_receipt.fees_discount',
               'fee_receipt.due_amount',
               'student_fees_master.fee_collect_for',
               'fee_receipt.total_payable_amount',
               'fee_receipt.next_due_date',
               'fee_receipt.total_fine',
               'fee_receipt.fine_details'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function PartiallyPaidRecipt(int $receipt_id, int $branchID)
     {
          $this->db->distinct();
          $this->db->select('students.id as student_id,students.admission_no,students.firstname,students.lastname,students.father_name,students.guardian_phone,classes.class,sections.section,fee_receipt.receipt_date as emi_date, fee_receipt.receipt_amount as emi_amount,fee_receipt.receipt_amount,fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.payment_mode,fee_receipt.receipt_amount as total_amount,fee_receipt.receipt_amount as total_payable_amount,fee_receipt.notes as remarks,fee_receipt.fees_discount as emi_discount,fee_receipt.due_amount,fee_receipt.total_payable_amount,fee_receipt.next_due_date as due_amount_payment_date,fee_receipt.Fees_info');
          $this->db->join('student_session', 'student_session.student_id = students.id');
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('fee_receipt', 'fee_receipt.fk_student_id = students.id');
          $this->db->where("fee_receipt.id", $receipt_id);
          $this->db->where("students.created_by", $branchID);
          $this->db->from('students');
          $this->db->group_by(array(
               'fee_receipt.id',
               'students.id',
               'students.admission_no',
               'students.firstname',
               'students.lastname',
               'students.father_name',
               'students.guardian_phone',
               'classes.class',
               'sections.section',
               'fee_receipt.receipt_date',
               'fee_receipt.receipt_amount',
               'fee_receipt.receipt_no',
               'fee_receipt.payment_mode',
               'fee_receipt.notes',
               'fee_receipt.fees_discount',
               'fee_receipt.due_amount',
               'fee_receipt.total_payable_amount',
               'fee_receipt.next_due_date',
               'fee_receipt.Fees_info'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getReciptDetailsStore($receipt_id, $branchID)
     {
          $this->db->distinct();
          $this->db->select('students.id as student_id,students.firstname,students.lastname,students.father_name,students.guardian_phone,students.admission_no,students.roll_no,classes.class,sections.section,fee_receipt.receipt_amount,fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.payment_mode,fee_receipt.receipt_amount as total_amount,fee_receipt.notes as remarks,fee_receipt.fees_discount as emi_discount,product.name as Fees_info,sell_product.quantity,sell_product.total_price as emi_amount,fee_receipt.total_payable_amount,fee_receipt.due_amount,fee_receipt.fine_details');
          $this->db->join('student_session', 'student_session.student_id = students.id');;
          $this->db->join('classes', 'classes.id = student_session.class_id');
          $this->db->join('sections', 'sections.id = student_session.section_id');
          $this->db->join('fee_receipt', 'fee_receipt.fk_student_id = students.id');
          $this->db->join('sell_product', 'sell_product.fk_receipt_id  = fee_receipt.id');
          $this->db->join('product', 'product.id  = sell_product.product_id');
          $this->db->where("fee_receipt.id", $receipt_id);
          $this->db->where("students.created_by", $branchID);
          $this->db->from('students');
          $this->db->group_by(array(
               'sell_product.id',
               'students.id',
               'students.firstname',
               'students.lastname',
               'students.father_name',
               'students.guardian_phone',
               'classes.class',
               'sections.section',
               'fee_receipt.receipt_amount',
               'fee_receipt.receipt_no',
               'fee_receipt.receipt_date',
               'fee_receipt.payment_mode',
               'fee_receipt.notes',
               'fee_receipt.fees_discount',
               'product.name',
               'sell_product.quantity',
               'sell_product.total_price',
               'fee_receipt.total_payable_amount',
               'fee_receipt.due_amount'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }

     /**
      * Library book late fine receipt, shaped like getReciptDetailsStore so the
      * same receipt template can print it. One row per receipt: when a receipt
      * covers several fines, book titles are comma-joined. libary_fine.fk_receipt_id
      * only points at the latest payment, so older partial-payment receipts fall
      * back to fee_receipt.Fees_info for the description.
      */
     public function getReciptDetailsLibraryFine($receipt_id, $branchID)
     {
          $this->db->select('students.id as student_id,students.firstname,students.lastname,students.father_name,students.guardian_phone,students.admission_no,students.roll_no,classes.class,sections.section,fee_receipt.id as receipt_id,fee_receipt.receipt_amount,fee_receipt.receipt_no,fee_receipt.receipt_date,fee_receipt.payment_mode,fee_receipt.receipt_amount as total_amount,fee_receipt.notes as remarks,fee_receipt.fees_discount as emi_discount,COALESCE(CONCAT("Library Book Late Fine - ", GROUP_CONCAT(DISTINCT books.book_title ORDER BY books.book_title SEPARATOR ", ")), fee_receipt.Fees_info) as Fees_info,"1" as quantity,fee_receipt.receipt_amount as emi_amount,fee_receipt.total_payable_amount,fee_receipt.due_amount,fee_receipt.fine_details,GROUP_CONCAT(DISTINCT books.book_title ORDER BY books.book_title SEPARATOR ", ") as book_title,MIN(book_issues.issue_date) as issue_date,MAX(book_issues.return_date) as return_date,MAX(book_issues.retured_by_user) as returned_on,SUM(libary_fine.fine_amount) as fine_amount,SUM(libary_fine.paid_amount) as fine_paid_amount,SUM(libary_fine.due_amount) as fine_due_amount', false);
          $this->db->from('fee_receipt');
          $this->db->join('students', 'students.id = fee_receipt.fk_student_id');
          $this->db->join('student_session', 'student_session.student_id = students.id AND student_session.session_id = fee_receipt.academy_session_id', 'left');
          $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
          $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
          $this->db->join('libary_fine', 'libary_fine.fk_receipt_id = fee_receipt.id', 'left');
          $this->db->join('book_issues', 'book_issues.id = libary_fine.fk_bookIssed_id', 'left');
          $this->db->join('books', 'books.id = book_issues.book_id', 'left');
          $this->db->where('fee_receipt.id', $receipt_id);
          $this->db->where('fee_receipt.fk_branchID', $branchID);
          $this->db->where('fee_receipt.receipt_type', 'book_late_fine');
          $this->db->group_by(array('fee_receipt.id', 'students.id', 'classes.class', 'sections.section'));
          $query = $this->db->get();
          return $query->result_array();
     }

     public function add_receipt_transctions($student_transport_routes)
     {
          $this->db->trans_start();
          $this->db->trans_strict(false);
          $this->db->select('id');
          $this->db->from('student_transport_routes');
          $this->db->where('student_transport_routes.fk_student_id', $student_transport_routes['fk_student_id']);
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result == 0) {
               if ($this->db->insert('student_transport_routes', $student_transport_routes)) {
                    $this->db->trans_commit();
                    return true;
               } else {
                    $this->db->trans_rollback();
                    return false;
               }
          } else {
               return false;
          }
     }
     public function student_category(int $branchID, int $class_id)
     {
          $this->db->distinct();
          $this->db->select('categories.category,categories.id as student_cat_id');
          $this->db->join('fee_groups_feetype', 'fee_groups_feetype.caragory_id = categories.id');
          $this->db->where("categories.fk_branchID", $branchID);
          $this->db->where("fee_groups_feetype.class_id", $class_id);
          $this->db->where("categories.is_active", 'yes');
          $this->db->from('categories');
          $this->db->group_by(array(
               'categories.id',
               'categories.category'
          ));
          $query = $this->db->get();
          return $query->result_array();
     }
     public function getaddmissionFees($branchID, $student_cat_id, $class, $active_session)
     {
          $this->db->select('fee_groups_feetype.id,fee_groups_feetype.duration,fee_groups_feetype.amount,classes.class,fee_groups_feetype.is_active,feetype.type as feetype_type,feetype.code as feetype_code');
          $this->db->from('fee_groups_feetype');
          $this->db->where('fee_groups_feetype.fk_branchID', $branchID);
          $this->db->where('fee_groups_feetype.caragory_id', $student_cat_id);
          $this->db->where('fee_groups_feetype.class_id', $class);
          $this->db->where('fee_groups_feetype.duration', 'one_time');
          $this->db->where('fee_groups_feetype.session_id', $active_session);
          $this->db->join('feetype', 'feetype.id = fee_groups_feetype.feetype_id');
          $this->db->join('classes', 'classes.id = fee_groups_feetype.class_id');
          $this->db->join('academy_years', 'academy_years.id = fee_groups_feetype.session_id');
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return $query->result_array();
          } else {
               return false;
          }
     }

     public function searchStudentTransportfees($branchID, $studentId)
     {
          $this->db->select('student_transport_routes.id as routes_assign_id,start_date as fees_start_date,rootCost as due_amount,student_transport_routes.service_push');
          $this->db->from('student_transport_routes');
          $this->db->where('student_transport_routes.fk_student_id', $studentId);
          $this->db->where('student_transport_routes.status', 'Active');
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return $query->result_array();
          } else {
               return false;
          }
     }
     public function student_history($student_id, $active_session)
     {
          $this->db->distinct();
          $this->db->select('ANY_VALUE(student_history.class_id) as class_id,ANY_VALUE(student_history.section_id) as section_id,student_history.session_id,academy_years.start_date,academy_years.end_date', false);
          $this->db->from('student_history');
          $this->db->join('academy_years', 'academy_years.id = student_history.session_id');
          $this->db->where('student_history.session_id!=', $active_session);
          $this->db->where('student_history.student_id', $student_id);
          $this->db->group_by('academy_years.id');
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return $query->result_array();
          } else {
               return false;
          }
     }
     public function student_history_fess_status($student_ids, $active_session)
     {
          $this->db->distinct();
          $this->db->select('student_history.class_id,student_history.section_id,student_history.session_id,academy_years.start_date,academy_years.end_date');
          $this->db->from('student_history');
          $this->db->join('academy_years', 'academy_years.id = student_history.session_id');
          $this->db->where('student_history.session_id!=', $active_session);
          $this->db->where_in('student_history.student_id', $student_ids);
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result > 0) {
               return $query->result_array();
          } else {
               return false;
          }
     }
     public function extracurricularFees($student_id, $fee_groups_feetype_id, $active_session)
     {
          $this->db->trans_start();
          $this->db->trans_strict(false);
          $this->db->where('fk_student_id', $student_id);
          $this->db->delete('assign_extracurricular');
          foreach ($fee_groups_feetype_id as $key => $fee_groups_fee) {
               $data = array(
                    'fk_student_id' => $student_id,
                    'fk_fee_groups_feetype_id' => $fee_groups_fee,
               );

               $this->db->insert('assign_extracurricular', $data);
          }
          if ($this->db->trans_status() === false) {
               $this->db->trans_rollback();
               return false;
          } else {
               $this->db->trans_commit();
               return true;
          }
     }
     public function storeHdfcbeforepaymentGateway($data)
     {
          // order_id is client-generated; a second row reusing it would make
          // settlement ambiguous (which student/amount the payment belongs to).
          $exists = $this->db->where('order_id', $data['order_id'] ?? '')->count_all_results('before_paymentgateway');
          if ($exists > 0) {
               return false;
          }

          if ($this->db->insert('before_paymentgateway', $data)) {
               return true;
          } else {
               return false;
          }
     }
     public function getStudenttranstionlog($student_id, $branchID)
     {
          $this->db->select('fee_receipt.*');
          $this->db->from('fee_receipt');
          $this->db->join('transaction_fee_collection', 'transaction_fee_collection.receipt_id  = fee_receipt.id', 'left');
          $this->db->join('transaction_store', 'transaction_store.receipt_id  = fee_receipt.id', 'left');
          $this->db->where("fee_receipt.fk_student_id ", $student_id);
          $this->db->where("fee_receipt.fk_branchID", $branchID);
          $query = $this->db->get();
          return $query->result_array();
     }

     public function calculateFine($fine_type, $due_date, $paid_date, $school_id)
     {
          // echo $due_date;exit;
          // echo $paid_date;exit;
          // Convert dates to DateTime objects for comparison
          $dueDateTime = new DateTime($due_date);
          $paidDateTime = new DateTime($paid_date);
          // If payment date is before or equal to due date, no fine
          if ($paidDateTime <= $dueDateTime) {
               return 0;
          }
          // Calculate days difference
          $interval = $paidDateTime->diff($dueDateTime);
          $days_difference = $interval->days;

          // Get fine settings from database
          $this->db->select('*');
          $this->db->from('manage_fine');
          $this->db->where('fk_branchID', $school_id);
          $this->db->where('fine_type', $fine_type);
          $query = $this->db->get();
          $fine_settings = $query->result_array();

          $total_fine = 0;

          // If no settings found, return 0
          if (empty($fine_settings)) {
               return 0;
          }

          // Apply fine based on days and fine type
          //print_r($fine_settings);exit;
          foreach ($fine_settings as $setting) {
               //  print_r($setting);
               // Check if days difference falls within the range
               if ($days_difference >= $setting['fine_start_after_nodays']) {
                    if ($fine_type == 'one_time') {
                         // One time fine - apply once
                         $total_fine = $setting['fine_amount'];
                         break; // Take only the highest applicable fine
                    } elseif ($fine_type == 'per_month') {
                         if ($setting['to_days'] != 0 || $setting['to_days'] != 'null') {
                              if ($setting['fine_start_after_nodays'] >= $days_difference && $days_difference <= $setting['to_days']) {
                                   $total_fine = $setting['fine_amount'];
                              } else {
                                   $start = new DateTime($due_date);
                                   $end   = new DateTime($paid_date);
                                   $diff = $start->diff($end);
                                   $months = ($diff->y * 12) + $diff->m;
                                   if ($diff->d > 0) {
                                        $months++;
                                   }
                                   $total_fine = $setting['fine_amount'] * $months;
                              }
                         }
                    } elseif ($fine_type == 'daily') {
                         $applicable_days = $days_difference - $setting['fine_start_after_nodays'] + 1;
                         if ($applicable_days > 0) {
                              $total_fine += $setting['fine_amount'] * $applicable_days;
                         }
                    }
               }
          }
          return $total_fine;
     }
     public function getTransRepoort($branchID, $duration, $type, $academy_session_id)
     {
          $start_date = $duration[0];
          $end_date = $duration[1];
          $this->db->select('*');
          $this->db->from('transactions');
          $this->db->where('fk_branchID', $branchID);
          if ($type != "") {
               $this->db->where('trans_type', $type);
          }
          $this->db->where("DATE(transactions.transaction_date) BETWEEN '$start_date' AND '$end_date'");
          $query = $this->db->get();
          return $query->result_array();
     }


     public function editEmiReceipt(array $payload)
     {
          $admission_id = $payload['admission_id'];
          $receipt_id = $payload['recipt_id'];
          $receipt_amount = $payload['receipt_amount'];
          $due_amount = $payload['due_amount'];
          $receipt_date = $payload['receipt_date'];
          $next_payment_date  = $payload['due_amount_payment_date'];
          $this->db->select('id');
          $this->db->from('admission_details');
          $this->db->where('id', $admission_id);
          $query = $this->db->get();
          $result = $query->num_rows();
          if ($result == 1) {
               $admissionData = array(
                    'net_fees' => $receipt_amount,
                    'due_amount_payment_date' => $next_payment_date,
               );
               $receiptData = array(
                    'receipt_amount' => $receipt_amount,
                    'receipt_date' => $receipt_date,
                    'next_due_date' => $next_payment_date,
               );
               if ($due_amount > 0) {
                    $admissionData['due_amount'] = $due_amount;
                    $admissionData['payment_status'] = 'partially_paid';
                    $receiptData['due_amount'] = $due_amount;
                    $receiptData['payment_status'] = 'partially_paid';


                    $previous_due_data = array(
                         'fees_info' => 'Previous Due',
                         'amount' => $due_amount,
                         'fk_fees_id' => 0,
                         'fk_admission_details_id' => $admission_id
                    );
                    $this->db->insert('admission_fees_details', $previous_due_data);
               }
               if ($this->db->update('admission_details', $admissionData, array('id' => $admission_id))) {
                    $this->db->update('fee_receipt', $receiptData, array('id' => $receipt_id));
                    $this->db->select('fk_transaction_id');
                    $this->db->from('transaction_fee_collection');
                    $this->db->where('receipt_id', $receipt_id);
                    $query = $this->db->get();
                    $result = $query->num_rows();
                    if ($result == 1) {
                         $transaction_id = $query->row_array()['fk_transaction_id'];
                         $this->db->update('transactions', array('transaction_amount' => $receipt_amount, 'transaction_date' => $receipt_date), array('id' => $transaction_id));
                    }
               } else {
                    return false;
               }
          } else {
               return false;
          }
     }

     public function editPreviousDue(array $payload,int $branchID,int $academy_session_id,string $receipt_number,string $role_type,int $staffID): bool
     {
          $student_id = (int) ($payload['student_id'] ?? 0);
          $previous_title = (string) ($payload['previous_title'] ?? '');
          $due_amount = (float) ($payload['previous_due'] ?? 0);
          $previous_due_date = (string) ($payload['previous_due_date'] ?? '');

          if ($student_id <= 0 || $due_amount <= 0 || trim($previous_due_date) === '') {
             
               return false;
          }
          $exists = $this->db
               ->select('id')
               ->from('admission_details')
               ->where('student_id', $student_id)
               ->limit(1)
               ->get()
               ->num_rows() > 0;

          if ($exists) {
                 
               return false;
          }
         $this->db->trans_begin();
         try {
               $admissionData = [
                    'student_id' => $student_id,
                    'due_amount' => $due_amount,
                    'due_amount_payment_date' => $previous_due_date,
                    'net_fees' => 0,
                    'payment_status' => 'due',
               ];
               $insertedAdmission = $this->db->insert('admission_details', $admissionData);
               $admissionDetailsId = (int) $this->db->insert_id();
               if (!$insertedAdmission || $admissionDetailsId <= 0) {
                    $this->db->trans_rollback();
                    return false;
               }

               $previewDueData = [
                    'fees_info' => $previous_title,
                    'amount' => $due_amount,
                    'fk_fees_id' => 0,
                    'fk_admission_details_id' => $admissionDetailsId,
               ];
               $insertedDetails = $this->db->insert('admission_fees_details', $previewDueData);
               if (!$insertedDetails || (int) $this->db->insert_id() <= 0) {
                    $this->db->trans_rollback();
                    return false;
               }
               $feeReciptData=[
                    'receipt_no'=>$receipt_number,
                    'Fees_info'=>$previous_title,
                    'receipt_amount' => 0,
                    'total_payable_amount' => 0,
                    'fees_discount'=>0,
                    'due_amount' => $due_amount,
                    'next_due_date' => $previous_due_date,
                    'fk_branchID' => $branchID,
                    'receipt_date' => date('Y-m-d'),
                    'fk_student_id'=>$student_id,
                    'payment_status'=>'due',
                    'receipt_type'=>'Course_fees',
                    'recived_by' => $staffID,
                    'role_type' => $role_type,
                    'payment_mode'=>'Cash',
                    'addmission_id'=>$admissionDetailsId,
                    'academy_session_id'=>$academy_session_id,
                    'fk_emi_id' => 0

               ];
              
               $insertedReceipt = $this->db->insert('fee_receipt', $feeReciptData);
               if (!$insertedReceipt || (int) $this->db->insert_id() <= 0) {
                    $this->db->trans_rollback();
                    return false;
               }

               $this->db->trans_commit();
               return true;
          } catch (Throwable $throwable) {
               $this->db->trans_rollback();
               return false;
          }
     }
     /**
      * Delete a fees master receipt and every row that hangs off it.
      *
      * - Deleting a root 'Fees_master' receipt removes the whole payment chain
      *   (root + its 'partially_paid' follow-ups), the fee/transport line items,
      *   cash transactions and accounting vouchers.
      * - Deleting a 'partially_paid' follow-up removes only that installment and
      *   recalculates due/status on the remaining receipts of the chain.
      *
      * @return array{deleted_receipt_ids: int[], vouchers_deleted: int}|string
      *         Result on success, error message on failure.
      */
     public function deleteFeesMasterReceipt(int $receipt_id, int $branchID, int $userId, string $ipAddress)
     {
          $receipt = $this->db
               ->from('fee_receipt')
               ->where('id', $receipt_id)
               ->where('fk_branchID', $branchID)
               ->limit(1)
               ->get()
               ->row_array();
          if (empty($receipt)) {
               return 'Receipt not found';
          }

          $parent_recipt_id = (int) ($receipt['parent_recipt_id'] ?? 0);
          if ($receipt['receipt_type'] === 'Fees_master' && (int) $receipt['addmission_id'] === 0) {
               $root_id = $receipt_id;
               $receipt_ids = array_map('intval', array_column(
                    $this->db->select('id')
                         ->from('fee_receipt')
                         ->where('fk_branchID', $branchID)
                         ->group_start()
                         ->where('id', $root_id)
                         ->or_where('parent_recipt_id', $root_id)
                         ->group_end()
                         ->get()
                         ->result_array(),
                    'id'
               ));
          } elseif ($receipt['receipt_type'] === 'partially_paid' && $parent_recipt_id > 0) {
               $root = $this->db->select('id, receipt_type')
                    ->from('fee_receipt')
                    ->where('id', $parent_recipt_id)
                    ->where('fk_branchID', $branchID)
                    ->get()
                    ->row_array();
               if (empty($root) || $root['receipt_type'] !== 'Fees_master') {
                    return 'Parent fees receipt not found';
               }
               $root_id = $parent_recipt_id;
               $receipt_ids = [$receipt_id];
          } else {
               return 'Only fees collection receipts can be deleted here';
          }

          $deleting_root = in_array($root_id, $receipt_ids, true);

          $this->db->trans_begin();
          try {
               // Accounting vouchers (voucher_entries cascade, but are removed explicitly as well).
               $vouchers = $this->db->from('account_vouchers')
                    ->where('branch_id', $branchID)
                    ->where_in('reference_module', ['fees_master', 'fees_master_due'])
                    ->where_in('reference_id', $receipt_ids)
                    ->get()
                    ->result_array();
               foreach ($vouchers as $voucher) {
                    $voucherId = (int) $voucher['id'];
                    $voucher['entries'] = $this->db->from('voucher_entries')
                         ->where('voucher_id', $voucherId)
                         ->get()
                         ->result_array();
                    $this->db->insert('account_transaction_logs', [
                         'voucher_id' => $voucherId,
                         'action' => 'DELETE',
                         'payload' => json_encode($voucher),
                         'user_id' => $userId,
                         'ip_address' => $ipAddress,
                    ]);
                    $this->db->delete('voucher_entries', ['voucher_id' => $voucherId]);
                    $this->db->delete('account_vouchers', ['id' => $voucherId]);
               }

               // Cash book transactions.
               $transaction_ids = array_map('intval', array_column(
                    $this->db->select('fk_transaction_id')
                         ->from('transaction_fee_collection')
                         ->where_in('receipt_id', $receipt_ids)
                         ->get()
                         ->result_array(),
                    'fk_transaction_id'
               ));
               $this->db->where_in('receipt_id', $receipt_ids)->delete('transaction_fee_collection');
               if (!empty($transaction_ids)) {
                    $this->db->where_in('id', $transaction_ids)
                         ->where('fk_branchID', $branchID)
                         ->delete('transactions');
               }

               // Fee line items only belong to the root receipt.
               if ($deleting_root) {
                    $this->db->delete('student_fees_master', ['fk_receipt_id' => $root_id]);
                    $this->db->delete('student_trasport_fees_master', ['fk_receipt_id' => $root_id]);
               }

               $this->db->where_in('id', $receipt_ids)
                    ->where('fk_branchID', $branchID)
                    ->delete('fee_receipt');

               // A follow-up installment was removed: the latest remaining receipt carries the due again.
               if (!$deleting_root) {
                    $this->recalculateFeesMasterChain($root_id, $branchID);
               }

               if ($this->db->trans_status() === false) {
                    $this->db->trans_rollback();
                    return 'Unable to delete the receipt, please try again';
               }
               $this->db->trans_commit();

               return [
                    'deleted_receipt_ids' => $receipt_ids,
                    'vouchers_deleted' => count($vouchers),
               ];
          } catch (Throwable $throwable) {
               $this->db->trans_rollback();
               log_message('error', 'deleteFeesMasterReceipt: ' . $throwable->getMessage());
               return 'Unable to delete the receipt, please try again';
          }
     }

     private function recalculateFeesMasterChain(int $root_id, int $branchID): void
     {
          $chain = $this->db->select('id, total_payable_amount, receipt_amount, fees_discount')
               ->from('fee_receipt')
               ->where('fk_branchID', $branchID)
               ->group_start()
               ->where('id', $root_id)
               ->or_where('parent_recipt_id', $root_id)
               ->group_end()
               ->order_by('id', 'ASC')
               ->get()
               ->result_array();
          if (empty($chain)) {
               return;
          }

          $total_payable = 0.0;
          $settled = 0.0;
          foreach ($chain as $row) {
               if ((int) $row['id'] === $root_id) {
                    $total_payable = (float) $row['total_payable_amount'];
               }
               $settled += (float) $row['receipt_amount'] + (float) $row['fees_discount'];
          }
          $due = max(0.0, round($total_payable - $settled, 2));
          $latest_id = (int) end($chain)['id'];

          $this->db->where('fk_branchID', $branchID)
               ->where('id !=', $latest_id)
               ->group_start()
               ->where('id', $root_id)
               ->or_where('parent_recipt_id', $root_id)
               ->group_end()
               ->update('fee_receipt', ['payment_status' => 'paid', 'due_amount' => 0.00]);

          $this->db->update('fee_receipt', [
               'due_amount' => $due,
               'payment_status' => $due > 0 ? 'partially_paid' : 'paid',
          ], ['id' => $latest_id]);
     }

    /**
     * Edit the amount, discount and date of a fees master receipt.
     *
     * Editing the root 'Fees_master' receipt edits the whole group that the
     * statement shows as one row (getFeesMasterPaidGroup): the amount and
     * discount sent are the group totals, so the 'partially_paid' follow-up
     * receipts are merged into the root - they are removed together with their
     * cash book transactions and vouchers (logged in account_transaction_logs).
     * Editing a follow-up receipt edits only that receipt.
     *
     * The due amount is never taken from the client: it is recalculated from
     * the root's total payable amount. The cash book transaction and the
     * accounting voucher follow the receipt.
     *
     * @return array{old: array, new: array, due_amount: float, voucher_synced: bool, merged_receipts: array}|string
     *         Result on success, error message on failure.
     */
    public function editFeesReceipt(array $payload, int $branchID, int $userId, string $ipAddress)
    {
        $receipt_id = (int) ($payload['receipt_id'] ?? 0);
        $receipt_amount = round((float) ($payload['receipt_amount'] ?? 0), 2);
        $fees_discount = round((float) ($payload['fees_discount'] ?? ($payload['discount'] ?? 0)), 2);
        $receipt_date = trim((string) ($payload['receipt_date'] ?? ''));
        // The screen sends a placeholder like 1899-11-30 when there is no next date.
        $next_due_date = null;
        foreach (['next_due_date', 'next_payment_date', 'due_amount_payment_date'] as $key) {
            $next_due_date = $next_due_date ?? $this->validDate((string) ($payload[$key] ?? ''));
        }

        if ($receipt_id <= 0) {
            return 'Receipt ID is required';
        }
        if ($this->validDate($receipt_date) === null) {
            return 'A valid receipt date is required';
        }
        if ($receipt_amount < 0 || $fees_discount < 0) {
            return 'Receipt amount and discount cannot be negative';
        }
        if ($receipt_amount + $fees_discount <= 0) {
            return 'Receipt amount or discount is required';
        }

        $receipt = $this->db
            ->from('fee_receipt')
            ->where('id', $receipt_id)
            ->where('fk_branchID', $branchID)
            ->limit(1)
            ->get()
            ->row_array();
        if (empty($receipt)) {
            return 'Receipt not found';
        }

        $parent_recipt_id = (int) ($receipt['parent_recipt_id'] ?? 0);
        if ($receipt['receipt_type'] === 'Fees_master' && (int) $receipt['addmission_id'] === 0) {
            $root_id = $receipt_id;
        } elseif ($receipt['receipt_type'] === 'partially_paid' && $parent_recipt_id > 0) {
            $root_id = $parent_recipt_id;
        } else {
            return 'Only fees collection receipts can be edited here';
        }
        $editing_group = ($root_id === $receipt_id);

        $root = $this->db->select('id, total_payable_amount')
            ->from('fee_receipt')
            ->where('id', $root_id)
            ->where('fk_branchID', $branchID)
            ->where('receipt_type', 'Fees_master')
            ->get()
            ->row_array();
        if (empty($root)) {
            return 'Parent fees receipt not found';
        }

        // The other receipts of the group.
        $others = $this->db->select('id, receipt_no, receipt_amount, fees_discount')
            ->from('fee_receipt')
            ->where('fk_branchID', $branchID)
            ->where('id !=', $receipt_id)
            ->group_start()
            ->where('id', $root_id)
            ->or_where('parent_recipt_id', $root_id)
            ->group_end()
            ->order_by('id', 'ASC')
            ->get()
            ->result_array();

        // A group edit replaces the follow-ups, so only a follow-up edit counts the others.
        $other_settled = 0.0;
        if (!$editing_group) {
            foreach ($others as $other) {
                $other_settled += (float) $other['receipt_amount'] + (float) $other['fees_discount'];
            }
        }
        $total_payable = (float) $root['total_payable_amount'];
        if (round($other_settled + $receipt_amount + $fees_discount - $total_payable, 2) > 0) {
            $allowed = max(0.0, round($total_payable - $other_settled, 2));
            $message = 'Receipt amount + discount cannot exceed ' . number_format($allowed, 2, '.', '')
                . ' (total payable ' . number_format($total_payable, 2, '.', '');
            if ($other_settled > 0) {
                $message .= ', already settled by receipt '
                    . implode(', ', array_column($others, 'receipt_no'))
                    . ': ' . number_format($other_settled, 2, '.', '');
            }

            return $message . ')';
        }

        $receiptData = [
            'receipt_amount' => $receipt_amount,
            'receipt_date' => $receipt_date,
            'fees_discount' => $fees_discount,
        ];
        if ($next_due_date !== null) {
            $receiptData['next_due_date'] = $next_due_date;
        }

        $this->db->trans_begin();
        try {
            $merged_receipts = [];
            if ($editing_group && !empty($others)) {
                $merged_receipts = $this->removeFollowUpReceipts($others, $branchID, $userId, $ipAddress);
            }

            $this->db->update('fee_receipt', $receiptData, ['id' => $receipt_id, 'fk_branchID' => $branchID]);

            // Due and payment status of the whole chain.
            $this->recalculateFeesMasterChain($root_id, $branchID);

            // Cash book transactions.
            $transaction_ids = array_map('intval', array_column(
                $this->db->select('fk_transaction_id')
                    ->from('transaction_fee_collection')
                    ->where('receipt_id', $receipt_id)
                    ->get()
                    ->result_array(),
                'fk_transaction_id'
            ));
            if (!empty($transaction_ids)) {
                $this->db->where_in('id', $transaction_ids)
                    ->where('fk_branchID', $branchID)
                    ->update('transactions', [
                        'transaction_amount' => $receipt_amount,
                        'transaction_date' => $receipt_date,
                    ]);
            }

            $voucher_synced = $this->syncFeesReceiptVouchers(
                $receipt_id,
                $branchID,
                $receipt_amount,
                $receipt_date,
                $userId,
                $ipAddress
            );

            if ($this->db->trans_status() === false) {
                $this->db->trans_rollback();
                return 'Unable to update the receipt, please try again';
            }
            $this->db->trans_commit();
        } catch (Throwable $throwable) {
            $this->db->trans_rollback();
            log_message('error', 'editFeesReceipt: ' . $throwable->getMessage());
            return 'Unable to update the receipt, please try again';
        }

        $updated = $this->db->from('fee_receipt')->where('id', $receipt_id)->get()->row_array();

        return [
            'old' => $receipt + ['merged_receipts' => $others],
            'new' => $updated,
            'due_amount' => (float) ($updated['due_amount'] ?? 0),
            'voucher_synced' => $voucher_synced,
            'merged_receipts' => $merged_receipts,
        ];
    }

    /**
     * Remove follow-up receipts merged into their root: vouchers (logged),
     * cash book transactions and the receipt rows. Fee line items belong to
     * the root only, so they are kept.
     *
     * @return string[] Receipt numbers removed.
     */
    private function removeFollowUpReceipts(array $receipts, int $branchID, int $userId, string $ipAddress): array
    {
        $receipt_ids = array_map('intval', array_column($receipts, 'id'));

        $vouchers = $this->db->from('account_vouchers')
            ->where('branch_id', $branchID)
            ->where_in('reference_module', ['fees_master', 'fees_master_due'])
            ->where_in('reference_id', $receipt_ids)
            ->get()
            ->result_array();
        foreach ($vouchers as $voucher) {
            $voucherId = (int) $voucher['id'];
            $voucher['entries'] = $this->db->from('voucher_entries')
                ->where('voucher_id', $voucherId)
                ->get()
                ->result_array();
            $this->db->insert('account_transaction_logs', [
                'voucher_id' => $voucherId,
                'action' => 'DELETE',
                'payload' => json_encode($voucher),
                'user_id' => $userId,
                'ip_address' => $ipAddress,
            ]);
            $this->db->delete('voucher_entries', ['voucher_id' => $voucherId]);
            $this->db->delete('account_vouchers', ['id' => $voucherId]);
        }

        $transaction_ids = array_map('intval', array_column(
            $this->db->select('fk_transaction_id')
                ->from('transaction_fee_collection')
                ->where_in('receipt_id', $receipt_ids)
                ->get()
                ->result_array(),
            'fk_transaction_id'
        ));
        $this->db->where_in('receipt_id', $receipt_ids)->delete('transaction_fee_collection');
        if (!empty($transaction_ids)) {
            $this->db->where_in('id', $transaction_ids)
                ->where('fk_branchID', $branchID)
                ->delete('transactions');
        }

        $this->db->where_in('id', $receipt_ids)
            ->where('fk_branchID', $branchID)
            ->where('receipt_type', 'partially_paid')
            ->delete('fee_receipt');

        return array_column($receipts, 'receipt_no');
    }

    /**
     * Bring the receipt's accounting vouchers to the new date and amount.
     *
     * Vouchers are kept on a cash basis, like FeesAccountingService: the
     * debit (payment) side and the credit (income) side are each scaled to the
     * amount received. A "Student Receivable" debit line left by older accrual
     * vouchers is dropped. A voucher whose amount becomes 0 is removed.
     *
     * @return bool False when a voucher amount could not be synced.
     */
    private function syncFeesReceiptVouchers(
        int $receipt_id,
        int $branchID,
        float $new_amount,
        string $receipt_date,
        int $userId,
        string $ipAddress
    ): bool {
        $vouchers = $this->db->from('account_vouchers')
            ->where('branch_id', $branchID)
            ->where_in('reference_module', ['fees_master', 'fees_master_due'])
            ->where('reference_id', $receipt_id)
            ->get()
            ->result_array();

        $synced = true;
        foreach ($vouchers as $voucher) {
            $voucherId = (int) $voucher['id'];
            $entries = $this->db->select('voucher_entries.*, account_ledgers.name AS ledger_name')
                ->from('voucher_entries')
                ->join('account_ledgers', 'account_ledgers.id = voucher_entries.ledger_id', 'left')
                ->where('voucher_entries.voucher_id', $voucherId)
                ->order_by('voucher_entries.id', 'ASC')
                ->get()
                ->result_array();

            $sides = ['Dr' => [], 'Cr' => []];
            $receivable_ids = [];
            foreach ($entries as $entry) {
                $isReceivable = $entry['entry_type'] === 'Dr'
                    && stripos((string) $entry['ledger_name'], 'receivable') !== false;
                if ($isReceivable) {
                    $receivable_ids[] = (int) $entry['id'];
                } elseif (isset($sides[$entry['entry_type']])) {
                    $sides[$entry['entry_type']][] = $entry;
                }
            }
            $debit = round(array_sum(array_column($sides['Dr'], 'amount')), 2);
            $credit = round(array_sum(array_column($sides['Cr'], 'amount')), 2);
            $inSync = empty($receivable_ids)
                && abs($debit - $new_amount) < 0.01
                && abs($credit - $new_amount) < 0.01;

            $this->db->insert('account_transaction_logs', [
                'voucher_id' => $voucherId,
                'action' => $new_amount > 0 ? 'UPDATE' : 'DELETE',
                'payload' => json_encode($voucher + ['entries' => $entries]),
                'user_id' => $userId,
                'ip_address' => $ipAddress,
            ]);

            if ($new_amount <= 0) {
                $this->db->delete('voucher_entries', ['voucher_id' => $voucherId]);
                $this->db->delete('account_vouchers', ['id' => $voucherId]);
                continue;
            }

            $this->db->update('account_vouchers', ['transaction_date' => $receipt_date], ['id' => $voucherId]);
            if ($inSync) {
                continue;
            }
            if ($debit <= 0 || $credit <= 0) {
                $synced = false;
                continue;
            }

            if (!empty($receivable_ids)) {
                $this->db->where_in('id', $receivable_ids)->delete('voucher_entries');
            }
            foreach (['Dr' => $debit, 'Cr' => $credit] as $type => $sideTotal) {
                $running = 0.0;
                $lastIndex = count($sides[$type]) - 1;
                foreach ($sides[$type] as $index => $entry) {
                    // The last line takes the rounding difference.
                    $amount = $index === $lastIndex
                        ? round($new_amount - $running, 2)
                        : round((float) $entry['amount'] * $new_amount / $sideTotal, 2);
                    $running += $amount;
                    $this->db->update('voucher_entries', ['amount' => $amount], ['id' => (int) $entry['id']]);
                }
            }
        }

        return $synced;
    }

    private function validDate(string $date): ?string
    {
        $date = trim($date);
        $parsed = DateTime::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date || (int) $parsed->format('Y') < 1990) {
            return null;
        }

        return $date;
    }

     /**
      * True when the receipt was issued to $studentId - directly
      * (fee_receipt.fk_student_id) or through the fee / transport fee rows it
      * paid (older receipts do not always carry fk_student_id).
      */
     public function receiptBelongsToStudent(int $receiptId, int $studentId): bool
     {
          if ($receiptId <= 0 || $studentId <= 0) {
               return false;
          }
          $sql = "SELECT 1 FROM fee_receipt WHERE id = ? AND fk_student_id = ?
                  UNION SELECT 1 FROM student_fees_master WHERE fk_receipt_id = ? AND student_id = ?
                  UNION SELECT 1 FROM student_trasport_fees_master WHERE fk_receipt_id = ? AND fk_student_id = ?
                  LIMIT 1";
          $query = $this->db->query($sql, array($receiptId, $studentId, $receiptId, $studentId, $receiptId, $studentId));

          return $query && $query->num_rows() > 0;
     }
}
