<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class AccountsModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }
    public function data_insert($table, $insert_array)
    {
        $this->db->insert($table, $insert_array);
        return $this->db->insert_id();
    }

    public function data_update($table, $set_array, $condition)
    {
        $this->db->update($table, $set_array, $condition);
        return $this->db->affected_rows();
    }
    public function ledgerdropdownNew($company_id)
    {
        $this->db->select('ledger.name as label,ledger.id as value');
        $this->db->from('ledger');
        $this->db->where('fk_companyID', $company_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getdropdownbyledger($ledger_id, $branch_id)
    {
        $this->db->select('sub_ledger_accounts.sub_name as label,sub_ledger_accounts.id as value');
        $this->db->from('sub_ledger_accounts');
        $this->db->where('sub_ledger_accounts.fk_ledgerID', $ledger_id);
        $this->db->join('ledger_accounts', 'ledger_accounts.id = sub_ledger_accounts.fk_ledgerID');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getledgerdatabyidNew($ledger_id)
    {
        $this->db->select('ledger.*,accounts_category.cat_name as ledger_category');
        $this->db->from('ledger');
        $this->db->where('ledger.id', $ledger_id);
        $this->db->join('accounts_category', 'accounts_category.id = ledger.ledger_under');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function fetchsubledgertable($branchID, $offset, $perPage)
    {
        $this->db->select('sub_ledger_accounts.*,ledger_accounts.ac_name as ledger_ac_name');
        $this->db->from('sub_ledger_accounts');
        $this->db->join('ledger_accounts', 'ledger_accounts.id = sub_ledger_accounts.fk_ledgerID');
        $this->db->where('sub_ledger_accounts.fk_companyID', $branchID);
        $this->db->limit($perPage, $offset);
        $this->db->order_by("id", "desc");
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function fetchfrontofficetable($table, $branchID, $offset, $perPage, $where = null)
    {
        $this->db->select('*');
        $this->db->from($table);
        $this->db->where('fk_companyID', $branchID);
        if ($where != null) {
            $this->db->where($where);
        }
        $this->db->limit($perPage, $offset);
        $this->db->order_by("id", "desc");
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function ledgertable($company_id, $offset, $perPage)
    {
        $this->db->select('ledger_accounts.*,accounts_group.group_name,accounts_group.type as group_type,accounts_group.sub_type');
        $this->db->from('ledger_accounts');
        $this->db->join('accounts_group', 'accounts_group.id = ledger_accounts.group_id');
        $this->db->where('ledger_accounts.fk_companyID', $company_id);
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function fetchfrontofficetablecommon($table, $branchID, $offset, $perPage, $field)
    {
        $this->db->select('*');
        $this->db->from($table);
        $this->db->where($field, $branchID);
        $this->db->limit($perPage, $offset);
        $this->db->order_by("id", "desc");
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getdatabyID($table, $condition)
    {
        $this->db->select('*');
        $this->db->where($condition);
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function commonChecks($table, $condition)
    {
        $this->db->select('*');
        $this->db->where($condition);
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return true;
        } else {
            return false;
        }
    }

    public function fetchopeningledgertable($branchID, $offset, $perPage)
    {
        $this->db->select('opening_ledgers.*,ledger_accounts.ac_name as ledger_ac_name');
        $this->db->from('opening_ledgers');
        $this->db->join('ledger_accounts', 'ledger_accounts.id = opening_ledgers.fk_ledgerID');
        $this->db->where('opening_ledgers.fk_companyID', $branchID);
        $this->db->limit($perPage, $offset);
        $this->db->order_by("id", "desc");
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getdropdown($table, $admin_id, $column_1, $column_2)
    {
        $this->db->select($column_1 . ' as value,' . $column_2 . ' as label');
        $this->db->from($table);
        $this->db->where('fk_companyID', $admin_id);
        $this->db->order_by($column_1, 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getdropdownbyclause($table, $admin_id, $column_1, $column_2, $field, $value)
    {
        $this->db->select($column_1 . ' as value,' . $column_2 . ' as label');
        $this->db->from($table);
        $this->db->where('fk_companyID', $admin_id);
        $this->db->where_in($field, $value);
        $this->db->order_by($column_1, 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getcountrydropdown($table, $column_1, $column_2, $where = null)
    {
        $this->db->select($column_1 . ' as value,' . $column_2 . ' as label');
        $this->db->from($table);
        if ($where != null) {
            $this->db->where($where);
        }
        $this->db->order_by($column_1, 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getdataIDbyID($id, $table, $getID)
    {
        $this->db->select($getID);
        $this->db->from($table);
        $this->db->where('id', $id);
        $this->db->order_by('id', 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getTotalRows($table, $fk_companyID, $where = null)
    {
        $this->db->select('*');
        $this->db->where('fk_companyID', $fk_companyID);
        if ($where != null) {
            $this->db->where($where);
        }
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }

    public function getTotalRowscommon($table, $fk_companyID, $field)
    {
        $this->db->select('*');
        $this->db->where($field, $fk_companyID);
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }

    public function getTransactionReports($table, $company_id, $ledger_id = null, $start_date = null, $end_date = null, $keyword = null)
    {
        $this->db->select('SUM(pe.total_amount) as total_amount ,pe.date,pe.fk_ledgerID,pe.id as entry_id,la.ac_name,ol.type as opening_ledger_type,ol.amount as opening_amount');
        $this->db->join('ledger_accounts la', 'la.id=pe.fk_ledgerID');
        $this->db->join('opening_ledgers ol', 'ol.fk_ledgerID=pe.fk_ledgerID', 'left');
        $this->db->where('pe.fk_companyID', $company_id);
        if ($ledger_id != null) {
            $this->db->where_in('la.id', $ledger_id);
        }
        if ($start_date != null || $end_date != null) {
            $this->db->where("pe.date BETWEEN '" . $start_date . "' AND '" . $end_date . "'");
        }
        if ($keyword != null) {
            $this->db->like('la.ac_name', $keyword);
        }
        $this->db->from($table);
        $this->db->group_by('pe.fk_ledgerID');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getOpenedLedgersByIDs($ids)
    {
        $this->db->select('fk_ledgerID,type,amount');
        $this->db->where_not_in('fk_ledgerID', $ids);
        $this->db->from('opening_ledgers');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function gettaxdata($companyID, $type, $tax_type = null)
    {
        $this->db->select('*');
        $this->db->where('fk_companyID', $companyID);
        $this->db->where('type', $type);
        if ($tax_type == 'yes') {
            $this->db->where('name !=', 'IGST');
        } else {
            $this->db->where_not_in('name', ['CGST', 'SGST']);
        }
        $this->db->from('transaction_terms');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function checkTaxType($company_id, $ledger_id)
    {

        $this->db->select('la.pan_no,ol.type,ol.amount,ca.state_id as company_state,la.state_id as ledger_state');
        $this->db->join('company_accounts ca', 'la.fk_companyID = ca.id');
        $this->db->join('opening_ledgers ol', 'la.id = ol.fk_ledgerID', 'left');
        $this->db->where('ca.id', $company_id);
        $this->db->where('la.id', $ledger_id);
        $this->db->from('ledger_accounts la');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getproductsdetailsbytransactionID($table, $where)
    {

        $this->db->select('pi.id,pi.qty,pi.rate,pi.total,pi.unitID,(SELECT name FROM unit WHERE unit.id = pi.unitID)as unit_name,pi.fk_productID,(SELECT name FROM product WHERE product.id = pi.fk_productID)as product_name, (SELECT hsn_code FROM product WHERE product.id = pi.fk_productID)as product_hsn');
        $this->db->where($where);
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getledgerdetailsbytransactionID($table, $where)
    {

        $this->db->select('pe.fk_ledgerID,la.*,(SELECT name FROM states where states.id=la.state_id) as state_name,(SELECT name FROM country_code where country_code.id=la.country_id) as country_name');
        $this->db->join('ledger_accounts la', 'la.id=pe.fk_ledgerID');
        $this->db->where($where);
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getcompanydetailsbyledgerID($table, $where)
    {

        $this->db->select('la.fk_companyID,ca.*,(SELECT name FROM states where states.id=ca.state_id) as state_name,(SELECT name FROM country_code where country_code.id=ca.country_id) as country_name');
        $this->db->join('ledger_accounts la', 'ca.id=la.fk_companyID', 'left');
        $this->db->where($where);
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function productqtyupdate($table, $field, $variable, $where)
    {
        $this->db->set($field, $field . $variable, FALSE);
        $this->db->where($where);
        $this->db->update($table);
        return $this->db->affected_rows();
    }

    public function getcompanyInitial($company_id)
    {
        $this->db->select('initial_name');
        $this->db->where('id', $company_id);
        $this->db->from('company_accounts');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getlastinvoiceNumber($branch_id, $type)
    {
        $this->db->select('invoice_no');
        if ($type == 'purchase') {
            $this->db->from('purchase_voucher');
        } else if ($type == 'sell') {
            $this->db->from('sale_voucher');
        }
        $this->db->where('fk_companyID', $branch_id);
        $this->db->limit(1);
        $query = $this->db->get();
        $result = $query->row();

        if ($result) {
            return $result->invoice_no;
        } else {
            return false;
        }
    }
    public function getproductdropdownwithdataAccounts($table, $admin_id, $column_1, $column_2, $type)
    {
        $this->db->select($column_1 . ' as value,' . $column_2 . ' as label, (SELECT name FROM unit where id = ' . $table . '.unitID) as unit,price,unitID,quantity as available_qty');
        $this->db->from($table);
        $this->db->where('fk_branchID', $admin_id);
        if ($type == 'sell') {
            $this->db->where('quantity >', 0);
        }
        $this->db->order_by($column_1, 'ASC');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getTransactionEntryDetails($table, $condition, $search = null, $start_date = null, $end_date = null)
    {
        $this->db->select('*');
        $this->db->where($condition);
        if ($search != null) {
            $this->db->group_start();
            $this->db->like('bill_no', $search);
            $this->db->or_like('invoice_no', $search);
            $this->db->group_end();
        }
        if ($start_date != null && $end_date != null) {
            $this->db->where('date <=', $end_date);
            $this->db->where('date >=', $start_date);
        }
        $this->db->from($table);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function commonDropdown($table, $condition, $select, $where_or = null)
    {
        $this->db->select($select);
        $this->db->from($table);
        $this->db->where($condition);
        if ($where_or != null) {
            $this->db->or_where($where_or);
        }
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function transactionAccountsDropdown($table, $condition, $select, $company_id)
    {
        $this->db->select($select);
        $this->db->from($table);
        if (is_array($condition)) {
            foreach ($condition as $k => $dt) {
                $this->db->or_where('ledger_under', $dt);
            }
        } else {
            $this->db->where($condition);
        }
        $this->db->where('fk_companyID', $company_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getTransactionAccountData($company_id, $condition)
    {
        $this->db->select('id');
        $this->db->from('accounts_category');
        $this->db->group_start();
        if (is_array($condition)) {
            foreach ($condition as $k => $dt) {
                $this->db->or_where('type', $dt);
            }
        } else {
            $this->db->where('type', $condition);
        }
        $this->db->group_end();
        $this->db->group_start();
        $this->db->where('fk_companyID', $company_id);
        $this->db->or_where('fk_companyID', 0);
        $this->db->group_end();
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getDropdownBycondition($company_id, $condition, $table, $select)
    {
        $this->db->select($select);
        $this->db->from($table);
        $this->db->where($condition);
        $this->db->where('fk_companyID', $company_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getTransactionRecordMonthly($table, $condition, $select)
    {
        $this->db->select($select);
        $this->db->from($table);
        $this->db->where($condition);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getTransactionDetailsByMonth($table, $condition, $select)
    {
        $this->db->select($select);
        $this->db->from($table);
        $this->db->join('ledger l', $table . '.fk_partyAC_id=l.id', 'left');
        $this->db->where($condition);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function getProductDetailsByTransactionId($table, $select, $condition)
    {
        $this->db->select($select);
        $this->db->from($table);
        $this->db->join('product', $table . '.fk_product_id=product.id', 'left');
        $this->db->where($condition);
        $query = $this->db->get();
        return  $query->result_array();
    }
    public function getLedgerDetailsByLedgerId($table, $condition)
    {
        $this->db->select($table . '.*,country_code.name as country_name,states.name as state_name');
        $this->db->from($table);
        $this->db->join('states', $table . '.state_id=states.id', 'left');
        $this->db->join('country_code', $table . '.country_id=country_code.id', 'left');
        $this->db->where($condition);
        $query = $this->db->get();
        return  $query->result_array();
    }
    public function getCourse($id, $branchID)
    {
        $this->db->select('id,courses_name,Courses_fees');
        $this->db->from('courses');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getBatch($id, $branchID)
    {
        $this->db->select('id,batch_name,academic_year');
        $this->db->from('batch');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getBatchClass($id, $branchID)
    {
        $this->db->distinct();
        $this->db->select('classes.id classID,classes.class');
        $this->db->from('batch_subjects');
        $this->db->join('classes', 'classes.id = batch_subjects.class_id');
        $this->db->where('batch_subjects.fk_batch_id', $id);
        $this->db->group_by('batch_subjects.class_id');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getBatchSubject($id, $branchID, $classid)
    {
        $this->db->select('subjects.name as subject_name,subjects.id as subjectID');
        $this->db->from('batch_subjects');
        $this->db->join('subjects', 'subjects.id = batch_subjects.subject_id');
        $this->db->where('batch_subjects.fk_batch_id', $id);
        $this->db->where('batch_subjects.class_id', $classid);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getCourseClass($id, $branchID)
    {
        $this->db->distinct();
        $this->db->select('classes.id classID,classes.class');
        $this->db->from('courses_subjects');
        $this->db->join('classes', 'classes.id = courses_subjects.class_id');
        $this->db->where('courses_subjects.fk_branch_id', $branchID);
        $this->db->where('courses_subjects.fk_coursesid', $id);
        $this->db->group_by('courses_subjects.class_id, classes.class');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getCourseSubject($id, $branchID, $classid)
    {
        $this->db->select('subjects.name as subject_name,subjects.id as subjectID');
        $this->db->from('courses_subjects');
        $this->db->join('subjects', 'subjects.id = courses_subjects.subject_id');
        $this->db->where('courses_subjects.fk_branch_id', $branchID);
        $this->db->where('courses_subjects.fk_coursesid', $id);
        $this->db->where('courses_subjects.class_id', $classid);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getCourseFees($id)
    {
        $this->db->select('course_fee_structure.title,course_fee_structure.amount');
        $this->db->from('course_fee_structure');
        $this->db->where('course_fee_structure.fk_courseID', $id);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function addcourse($branchID, $insert_array)
    {
        if ($this->db->insert('courses', $insert_array)) {
            return $insertedID = $this->db->insert_id();
        }
    }
    public function editcourse($branchID, $insert_array, $id)
    {
        $this->db->select('*');
        $this->db->from('courses');
        $this->db->where('id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            $this->db->where('id', $id);
            $this->db->update('courses', $insert_array);

            $this->db->select('*');
            $this->db->from('courses_subjects');
            $this->db->where('fk_coursesid', $id);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                $this->db->where('fk_coursesid', $id);
                $this->db->delete('courses_subjects');
            }

            $this->db->select('*');
            $this->db->from('course_fee_structure');
            $this->db->where('fk_courseID', $id);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                $this->db->where('fk_courseID', $id);
                $this->db->delete('course_fee_structure');
            }
            return $id;
        } else {
            return false;
        }
    }

    public function editbatch($branchID, $insert_array, $id)
    {
        $this->db->select('*');
        $this->db->from('batch');
        $this->db->where('id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            $this->db->where('id', $id);
            $this->db->update('batch', $insert_array);

            $this->db->select('*');
            $this->db->from('batch_subjects');
            $this->db->where('fk_batch_id', $id);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                $this->db->where('fk_batch_id', $id);
                $this->db->delete('batch_subjects');
            }
            return $id;
        } else {
            return false;
        }
    }
    public function courseDelete($id, $branchID)
    {
        $this->db->select('*');
        $this->db->from('courses');
        $this->db->where('id', $id);
        $this->db->where('fk_branchId', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            $this->db->where('id', $id);
            $this->db->delete('courses');

            $this->db->select('*');
            $this->db->from('courses_subjects');
            $this->db->where('fk_coursesid', $id);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                $this->db->where('fk_coursesid', $id);
                $this->db->delete('courses_subjects');
            }

            $this->db->select('*');
            $this->db->from('course_fee_structure');
            $this->db->where('fk_courseID', $id);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                $this->db->where('fk_courseID', $id);
                $this->db->delete('course_fee_structure');
            }
            return true;
        } else {
            return false;
        }
    }

    public function deleteclass($id)
    {
        $this->db->select('*');
        $this->db->from('classes');
        $this->db->where('id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $this->db->where('class_id', $id);
            $this->db->delete('class_sections');


            $this->db->where('id', $id);
            $this->db->delete('classes');

            return true;
        } else {
            return false;
        }
    }
    public function showclassdata($id, $branchID)
    {
        $this->db->select('classes.id,classes.class,sections.section,sections.id as section_id');
        $this->db->from('classes');
        $this->db->where('classes.fk_branchID', $branchID);
        $this->db->where('classes.id', $id);
        $this->db->join('class_sections', 'class_sections.class_id = classes.id', 'left');
        $this->db->join('sections', 'class_sections.section_id = sections.id', 'left');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function updateclassSection($classsectiondata, $id)
    {
        $this->db->select('*');
        $this->db->from('class_sections');
        $this->db->where('class_id', $id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            $this->db->where('class_id', $id);
            $this->db->delete('class_sections');
            foreach ($classsectiondata as $key => $val) {
                $this->db->insert('class_sections', $val);
            }
            return $this->db->insert_id();
        } else {
            return false;
        }
    }

    public function fetchholidayList($branchID, $session)
    {
        $this->db->select('*');
        $this->db->from('holidays');
        $this->db->where('created_by', $branchID);
        $this->db->where('session', $session);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getSubjectsbyclass($branchID, $class_id)
    {
        $this->db->select('subjects.id as value,subjects.name as label');
        $this->db->from('class_subjects');
        $this->db->where('class_subjects.class_id', $class_id);
        $this->db->where('class_subjects.branchID', $branchID);
        $this->db->join('subjects', 'class_subjects.subject_id = subjects.id', 'left');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getteacher($branchID)
    {
        $this->db->select('id as value,CONCAT(name," ",surname) AS label');
        $this->db->from('staff');
        $this->db->where('fk_roleid', 3);
        $this->db->where('fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function addholiday($holidaysData)
    {
        $this->db->select('*');
        $this->db->from('holidays');
        $this->db->where('session', $holidaysData['session']);
        $this->db->where('created_by', $holidaysData['created_by']);
        $this->db->where('start_date', $holidaysData['start_date']);
        $this->db->where('end_date', $holidaysData['end_date']);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return false;
        } else {
            $this->db->insert('holidays', $holidaysData);
            return $this->db->insert_id();
        }
    }

    public function getdaysDropdown()
    {
        $this->db->select('id as value,name as label');
        $this->db->from('week_days');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getClassforAssignMarksSheetType($branchID)
    {
        $this->db->select('fk_class_id');
        $this->db->from('assign_marksheet_class');
        $this->db->where('fk_branch_id', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        return array_column($query->result_array(), "fk_class_id");
    }
    public function getClassExceptAssign($branchID, $class_ids)
    {
        $this->db->select('classes.id as value, classes.class as label');
        $this->db->from('classes');
        $this->db->where('fk_branchID', $branchID);
        if (is_array($class_ids)) {
            if (count($class_ids) > 0) {
                $this->db->where_not_in('classes.id', $class_ids);
            }
        }

        $query = $this->db->get();
        return $query->result_array();
    }

    public function classDropdownaccordingTeacher($branchID, $staffID)
    {
        $this->db->distinct();
        $this->db->select('classes.id as value,classes.class as label');
        $this->db->from('teacher_subjects');
        $this->db->where('teacher_subjects.fk_staff_id', $staffID);
        $this->db->where('teacher_subjects.is_active', 'Yes');
        $this->db->join('classes', 'classes.id = teacher_subjects.class_id', 'left');
        $this->db->group_by('teacher_subjects.class_id');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function classDropdownaccordingclassTeacher($branchID, $staffID)
    {
        $this->db->distinct();
        $this->db->select('classes.id as value,classes.class as label');
        $this->db->from('class_teacher');
        $this->db->where('class_teacher.staff_id', $staffID);
        $this->db->where('class_teacher.fk_branchID', $branchID);
        $this->db->join('classes', 'classes.id = class_teacher.class_id');
        $this->db->group_by('class_teacher.class_id');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getteacherID($id, $branchID)
    {
        $this->db->select('id');
        $this->db->from('staff');
        $this->db->where('staff.id', $id);
        $this->db->where('staff.fk_branchID', $branchID);

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getteacherClass($id)
    {
        $this->db->distinct();
        $this->db->select('classes.id as value,classes.class as label');
        $this->db->from('teacher_subjects');
        $this->db->where('teacher_subjects.fk_staff_id', $id);
        $this->db->where('teacher_subjects.is_active', 'Yes');
        $this->db->join('classes', 'classes.id = teacher_subjects.class_id');
        $this->db->group_by('teacher_subjects.class_id');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getteacherClasssubject($teacher_id, $class)
    {
        $this->db->distinct();
        $this->db->select('subjects.id as value,subjects.name as label');
        $this->db->from('teacher_subjects');
        $this->db->where('teacher_subjects.fk_staff_id', $teacher_id);
        $this->db->where('teacher_subjects.class_id', $class);
        $this->db->where('teacher_subjects.is_active', 'Yes');
        $this->db->join('subjects', 'subjects.id = teacher_subjects.subject_id');
        $this->db->group_by('teacher_subjects.subject_id');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getTeacherDetailsbyClassID($branchID, $class, $section_id)
    {
        $this->db->distinct();
        $this->db->select('staff.id,CONCAT(name," ",surname) as teacher_name');
        $this->db->from('teacher_subjects');
        $this->db->where('teacher_subjects.class_id', $class);
        $this->db->where('teacher_subjects.section_id', $section_id);
        $this->db->where('teacher_subjects.is_active', 'Yes');
        $this->db->join('staff', 'staff.id = teacher_subjects.fk_staff_id');
        $this->db->group_by('teacher_subjects.fk_staff_id');
        $this->db->where('staff.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getTeacherDetailssubjectbyClassID($branchID, $id, $class, $section_id)
    {
        $this->db->distinct();
        $this->db->select('teacher_subjects.id as id,subjects.id as subject_id,subjects.name as subject,subjects.code');
        $this->db->from('teacher_subjects');
        $this->db->where('teacher_subjects.fk_staff_id', $id);
        $this->db->where('teacher_subjects.class_id', $class);
        $this->db->where('teacher_subjects.section_id', $section_id);
        $this->db->where('teacher_subjects.is_active', 'Yes');
        $this->db->join('subjects', 'subjects.id = teacher_subjects.subject_id');
        $this->db->join('staff', 'staff.id = teacher_subjects.fk_staff_id');
        $this->db->group_by('teacher_subjects.subject_id');
        $this->db->where('staff.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function gettransferCertificatebyStudentID($studentID)
    {
        $this->db->select('fee_receipt_info.school_Code,fee_receipt_info.affliated_number,fee_receipt_info.email_id as school_email,fee_receipt_info.address as school_full_address,fee_receipt_info.principal_signature,fee_receipt_info.stamp,classes.id as class_id,transfer_certificate.*,transfer_certificate.id as transfer_certificate_id,classes.class,settings.name as school_name,settings.address as school_address,settings.logo,classes.class as last_class,CONCAT(students.firstname," ",students.lastname) as student_name,students.dob,students.mother_name,students.father_name,students.religion,students.admission_date,students.admission_no,students.image');
        $this->db->from('transfer_certificate');
        $this->db->where('transfer_certificate.student_id', $studentID);
        $this->db->join('students', 'students.id = transfer_certificate.student_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('settings', 'settings.fk_branchId = students.created_by');
        $this->db->join('fee_receipt_info', 'fee_receipt_info.fk_branchID = students.created_by');
        $this->db->where('student_session.current_status', 'Active');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }

    public function getclasswithSectionValue($branchID)
    {
        $this->db->select('sections.id as section_id,classes.id as class_id,CONCAT(classes.class,"(",sections.section,")") as label');
        $this->db->from('classes');
        $this->db->where('classes.fk_branchID', $branchID);
        $this->db->where('classes.is_active', 'Yes');
        $this->db->join('class_sections', 'class_sections.class_id = classes.id');
        $this->db->join('sections', 'sections.id = class_sections.section_id');
        $this->db->order_by('classes.id', 'ASC');
        $this->db->order_by('sections.id', 'ASC');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function insertTeacherSubjects($data)
    {
        $this->db->select('*');
        $this->db->from('teacher_subjects');
        $this->db->where('class_id', $data['class_id']);
        $this->db->where('section_id', $data['section_id']);
        $this->db->where('fk_staff_id', $data['fk_staff_id']);
        $this->db->where('session_id', $data['session_id']);
        $this->db->where('subject_id', $data['subject_id']);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return true;
        } else {
            $this->db->insert('teacher_subjects', $data);
            return $this->db->insert_id();
        }
    }


    public function getlastclassofStudent($student_id)
    {
        $this->db->select('classes.class as last_class,CONCAT(students.firstname," ",students.lastname) as student_name,students.dob,students.mother_name,students.father_name,students.religion,students.admission_date');
        $this->db->from('student_session');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('students', 'students.id = student_session.student_id');

        $this->db->where('student_session.student_id', $student_id);
        $this->db->where('student_session.is_active', 'no');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }
    public function getfirstclassofStudent($student_id)
    {
        $this->db->select('classes.class as first_class');
        $this->db->from('student_history');
        $this->db->where('student_history.student_id', $student_id);
        $this->db->join('classes', 'classes.id = student_history.class_id');

        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }

    public function getlastpaidmonthofStudent($student_id, $branchID)
    {
        $this->db->select('fee_collect_for');
        $this->db->from('student_fees_master');
        $this->db->join('students', 'students.id = student_fees_master.student_id');
        $this->db->where('student_fees_master.student_id', $student_id);
        $this->db->where('students.created_by', $branchID);
        $this->db->order_by('student_fees_master.id', 'DESC');
        $this->db->limit(1);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }

    public function getschoolconsetionofStudent($student_id, $branch_id)
    {
        $this->db->select('discount');
        $this->db->from('admission_details');
        $this->db->where('admission_details.student_id', $student_id);
        $this->db->where('admission_details.fk_branchID', $branch_id);
        $this->db->order_by('admission_details.id', 'DESC');
        $this->db->limit(1);
        // echo $this->db->last_query();exit;
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }

    public function insertClassTeacher($sections, $class_id, $teacher_id, $branchID, $status)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        if ($status == 'Yes') {
            $classteacherData = array(
                'class_id' => $class_id,
                'section_id' => $sections,
                'staff_id' => $teacher_id,
                'fk_branchID' => $branchID
            );
            $this->db->select('*');
            $this->db->from('class_teacher');
            $this->db->where('class_id', $class_id);
            $this->db->where('section_id', $sections);
            $this->db->where('fk_branchID', $branchID);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                $this->db->select('*');
                $this->db->from('class_teacher');
                $this->db->where('class_id', $class_id);
                $this->db->where('section_id', $sections);
                $this->db->where('fk_branchID', $branchID);
                $this->db->where('staff_id', $teacher_id);
                $query = $this->db->get();
                $result = $query->num_rows();
                if ($result > 0) {
                    $this->db->where('class_id', $class_id);
                    $this->db->where('fk_branchID', $branchID);
                    $this->db->where('staff_id', $teacher_id);
                    $this->db->delete('class_teacher');
                    $this->db->insert('class_teacher', $classteacherData);
                } else {
                    return false;
                }
            } else {
                $this->db->insert('class_teacher', $classteacherData);
            }
            if ($this->db->trans_status() === FALSE) {
                $this->db->trans_rollback();
                return false;
            } else {
                $this->db->trans_commit();
                return true;
            }
        } else {
            $this->db->select('*');
            $this->db->from('class_teacher');
            $this->db->where('class_id', $class_id);
            $this->db->where('section_id', $sections);
            $this->db->where('fk_branchID', $branchID);
            $this->db->where('staff_id', $teacher_id);
            $query = $this->db->get();
            $result = $query->num_rows();
            if ($result > 0) {
                $this->db->where('class_id', $class_id);
                $this->db->where('section_id', $sections);
                $this->db->where('fk_branchID', $branchID);
                $this->db->where('staff_id', $teacher_id);
                $this->db->delete('class_teacher');
            }
            if ($this->db->trans_status() === FALSE) {
                $this->db->trans_rollback();
                return false;
            } else {
                $this->db->trans_commit();
                return true;
            }
        }
    }
    public function getclassteacherdata($branchID, $teacher_id, $class_id, $section)
    {
        $this->db->select('*');
        $this->db->from('class_teacher');
        $this->db->where('class_id', $class_id);
        $this->db->where('section_id', $section);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('staff_id', $teacher_id);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return true;
        } else {
            return false;
        }
    }
    public function getSubjectDetailsbyClassIDandTeacherID($branchID, $teacher, $class, $section, $session)
    {
        $this->db->select('teacher_subjects.subject_id as id');
        $this->db->from('teacher_subjects');
        $this->db->join('staff', 'staff.id = teacher_subjects.fk_staff_id');
        $this->db->where('teacher_subjects.fk_staff_id', $teacher);
        $this->db->where('teacher_subjects.class_id', $class);
        $this->db->where('teacher_subjects.section_id', $section);
        $this->db->where('teacher_subjects.session_id', $session);
        $this->db->where('teacher_subjects.is_active', 'Yes');
        $this->db->where('staff.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->result_array();

        $subjectIDs = array_column($result, 'id');

        if (!empty($subjectIDs)) {
            return $subjectIDs;
        } else {
            return false;
        }
    }
    public function deleteassignedSubject($deletesubject, $session_id, $class_id, $section_id, $teacher_id)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);

        foreach ($deletesubject as $subjectID) {
            $this->db->select('*');
            $this->db->from('teacher_subjects');
            $this->db->where('fk_staff_id', $teacher_id);
            $this->db->where('class_id', $class_id);
            $this->db->where('section_id', $section_id);
            $this->db->where('session_id', $session_id);
            $this->db->where('subject_id', $subjectID);
            $query = $this->db->get();
            $result = $query->num_rows();

            if ($result > 0) {
                $this->db->where('fk_staff_id', $teacher_id);
                $this->db->where('class_id', $class_id);
                $this->db->where('section_id', $section_id);
                $this->db->where('session_id', $session_id);
                $this->db->where('subject_id', $subjectID);
                $this->db->delete('teacher_subjects');
            }
        }

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            return false;
        } else {
            $this->db->trans_commit();
            return true;
        }
    }
    public function getTotalWorkingdays($branchID)
    {
        $this->db->select('start_date,end_date,id as session_id');
        $this->db->from('academy_years');
        $this->db->where('status', 'Active');
        $this->db->where('fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }
    public function gettotalNumberofholidays($branchID, $sessionID)
    {
        $this->db->select('start_date,end_date');
        $this->db->from('holidays');
        $this->db->where('session', $sessionID);
        $this->db->where('created_by', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getweekendofBranch($branchID, $sessionID)
    {
        $this->db->select('weekly_off');
        $this->db->from('settings');
        $this->db->where('session_id', $sessionID);
        $this->db->where('fk_branchId', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getTotalPresent($studentID, $branchID, $start_date, $end_date)
    {
        $this->db->select('COUNT(student_attendences.id) as total_present');
        $this->db->from('student_attendences');
        $this->db->join('student_session', 'student_session.id = student_attendences.student_session_id');
        $this->db->where('student_attendences.attendence_type_id', '1');
        $this->db->where("student_attendences.date BETWEEN '$start_date' AND '$end_date'");
        $this->db->where('student_session.student_id', $studentID);
        $this->db->where('student_attendences.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->row_array();
        } else {
            return false;
        }
    }
    public function getclasssubjects($last_class)
    {
        $this->db->select('subjects.name');
        $this->db->from('class_subjects');
        $this->db->join('subjects', 'subjects.id = class_subjects.subject_id');
        $this->db->where('class_subjects.class_id', $last_class);
        $query = $this->db->get();

        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function get_active_fiscal_year()
    {
        $this->db->where('status', 'Active');
        $this->db->order_by('id', 'DESC');
        $query = $this->db->get('academy_years');
        return $query->row_array();
    }

    /**
     * Generate next voucher number
     */
    public function generate_voucher_no($type, $branch_id)
    {
        $prefix = strtoupper(substr($type, 0, 3));
        $this->db->select('MAX(id) as last_id');
        $this->db->where('voucher_type', $type);
        $this->db->where('branch_id', $branch_id);
        $query = $this->db->get('account_vouchers');
        $row = $query->row_array();
        $next_id = ($row['last_id'] ?? 0) + 1;
        return $prefix . '-' . date('Ymd') . '-' . str_pad($next_id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Insert voucher master
     */
    public function insert_voucher($data)
    {
        $this->db->insert('account_vouchers', $data);
        return $this->db->insert_id();
    }

    /**
     * Insert voucher entries
     */
    public function insert_entries($entries)
    {
        return $this->db->insert_batch('voucher_entries', $entries);
    }

    /**
     * Log transaction
     */
    public function log_transaction($data)
    {
        return $this->db->insert('account_transaction_logs', $data);
    }
}
