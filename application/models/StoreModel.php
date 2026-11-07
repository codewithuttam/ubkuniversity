<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class StoreModel extends CI_Model
{
   public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function productDetails($branchID, $productID)
    {
        $this->db->select('*');
        $this->db->from('product');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('id', $productID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getTotalRowsofproduct($branchID, $name = null, $barcode = null)
    {
        $this->db->select('*');
        $this->db->from('product');
        $this->db->where('fk_branchID', $branchID);
        if ($name != null) {
            $this->db->where('name', $name);
        }
        if ($barcode != null) {
            $this->db->where('barcode', $barcode);
        }
        // if ($book !== null) {
        //     $this->db->group_start();
        //     $this->db->or_like('books.book_title', $book, false);
        //     $this->db->or_like('books.barcode', $book, false);
        //     $this->db->group_end();
        // }
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $result;
        } else {
            return false;
        }
    }

    public function fetchproduct($branchID, $name, $barcode, $vendorID)
    {
        $this->db->select('*,name as value');
        $this->db->from('product');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('fk_vendor_id', $vendorID);
        // if($name != null){
        //     $this->db->where('name', $name);
        // }
        if ($barcode != null) {
            $this->db->where('barcode', $barcode);
        }
        if ($name !== null) {
            $this->db->group_start();
            $this->db->or_like('product.name', $name, false);
            $this->db->group_end();
        }
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function fetchProductTable($branchID, $offset, $perPage)
    {
        $this->db->select('product.*,storecategory.name as storecategory,storesubcategory.name as Storesubcategory, unit.name as unit_name,product.name as product_name,product.description,product.image,product.barcode');
        $this->db->from('product');
        $this->db->where('product.fk_branchId', $branchID);
        $this->db->join('storecategory', 'storecategory.id = product.fk_categoryID', 'left');
        $this->db->join('storesubcategory', 'storesubcategory.id = product.fk_sub_categoryID', 'left');
        $this->db->join('unit', 'unit.id = product.unitID', 'left');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getvendorbyNameBarcode($branchID, $keyword)
    {
        $this->db->select('*,name as value');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('vendor_status', 'active');
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->or_like('vendor.name', $keyword, false);
            // $this->db->or_like('students.lastname', $keyword, false);
            // $this->db->or_like('libarary_members.library_card_no', $keyword, false);
            $this->db->group_end();
        }
        $this->db->from('vendor');
        //$this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    /**
     * Finds a store sale for the same student/branch/amount with the exact same
     * product+qty lines created in the last $windowSeconds — i.e. a repeated
     * submit (double click, proxy/browser retry) of a sale already saved.
     * Returns the existing fee_receipt id, or null.
     */
    public function findRecentDuplicateStoreSale($branchID, $student_id, $receipt_amount, $product_data, $windowSeconds = 30)
    {
        $wanted = [];
        foreach ((array) $product_data as $product) {
            if (is_array($product) && isset($product['id'])) {
                $wanted[] = (int) $product['id'] . ':' . (float) ($product['min_quantity'] ?? 0);
            }
        }
        sort($wanted);

        $candidates = $this->db->select('id')
            ->from('fee_receipt')
            ->where('fk_branchID', $branchID)
            ->where('fk_student_id', $student_id)
            ->where('receipt_type', 'store_payment')
            ->where('receipt_amount', round((float) $receipt_amount, 2))
            ->where('created_at >=', 'NOW() - INTERVAL ' . (int) $windowSeconds . ' SECOND', false)
            ->order_by('id', 'DESC')
            ->get()->result_array();

        foreach ($candidates as $candidate) {
            $lines = $this->db->select('product_id, quantity')
                ->from('sell_product')
                ->where('fk_receipt_id', $candidate['id'])
                ->get()->result_array();
            $existing = [];
            foreach ($lines as $line) {
                $existing[] = (int) $line['product_id'] . ':' . (float) $line['quantity'];
            }
            sort($existing);
            if ($existing === $wanted) {
                return (int) $candidate['id'];
            }
        }
        return null;
    }

    public function sell_product($student_id, $payment_reciept, $product_data)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $fees_recipt_id = '';
        if ($this->db->insert('fee_receipt', $payment_reciept)) {
            $fees_recipt_id = $this->db->insert_id();
            if ($this->db->trans_status() === FALSE) {
                $this->db->trans_rollback();
                return false;
            } else {
                $all_collect = false;
                foreach ($product_data as $key => $product) {
                    $this->db->select('product.quantity');
                    $this->db->from('product');
                    $this->db->where('product.id', $product['id']);
                    $query = $this->db->get();
                    $product_existing_data = $query->result_array();
                    $remainQuantity = $product_existing_data[0]['quantity'] - $product['min_quantity'];
                    $updatedetails = array(
                        'quantity' => $remainQuantity
                    );

                    $product_details = array(
                        'student_id ' => $student_id,
                        'product_id ' => $product['id'],
                        'fk_branchID ' => $payment_reciept['fk_branchID'],
                        'quantity ' => $product['min_quantity'],
                        'total_price ' => $product['price'],
                        'sell_date' => date('Y-m-d'),
                        'fk_receipt_id' => $fees_recipt_id,
                    );
                    $stock_update = array(
                        'product_id ' => $product['id'],
                        'qty ' => $product['min_quantity'],
                        'type ' => 'OUT',
                        'tran_date' => date('Y-m-d'),
                    );

                    if ($this->db->insert('sell_product', $product_details)) {
                        if ($this->db->update('product', $updatedetails, array('id' => $product['id']))) {
                            $all_collect = true;
                        }
                        $this->db->insert('stock_transactions', $stock_update);
                    } else {
                        $this->db->trans_rollback();
                        return false;
                    }
                }
                if ($all_collect) {

                    $trans_data = array(
                        'transaction_id' => transactionreceiptNumber($payment_reciept['fk_branchID']),
                        'transaction_amount' => $payment_reciept['receipt_amount'],
                        'transaction_date' => date('Y-m-d H:i:s'),
                        'trans_type' => 'Credit',
                        'type' => $payment_reciept['role_type'],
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
                        if ($this->db->insert('transaction_store', $fees_transction)) {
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
    public function getstudentstoreRecipt($academy_session_id, $branchID, $class, $section, $student_id, $duration)
    {
        $start_date = $duration[0];
        $end_date = $duration[1];
        $this->db->select('fee_receipt.id as receipt_id, fee_receipt.receipt_no,fee_receipt.Fees_info,fee_receipt.receipt_amount,fee_receipt.fees_discount,fee_receipt.receipt_date,fee_receipt.receipt_date,fee_receipt.recived_by,fee_receipt.payment_status,fee_receipt.created_at');
        $this->db->from('fee_receipt');
        $this->db->join('student_session', 'student_session.student_id = fee_receipt.fk_student_id');;
        $this->db->where('fee_receipt.fk_branchID', $branchID);
        $this->db->where('fee_receipt.receipt_type', 'store_payment');
        $this->db->where('fee_receipt.academy_session_id', $academy_session_id);
        $this->db->where("DATE(fee_receipt.receipt_date) BETWEEN '$start_date' AND '$end_date'");
        if ($class != '') {
            $this->db->where('student_session.class_id', $class);
        }
        if ($section != '') {
            $this->db->where('student_session.section_id', $section);
        }
        if ($student_id != '') {
            $this->db->where('student_session.student_id', $student_id);
        }
        $this->db->group_by('fee_receipt.id, fee_receipt.receipt_no, fee_receipt.Fees_info, fee_receipt.receipt_amount, fee_receipt.fees_discount, fee_receipt.receipt_date, fee_receipt.recived_by, fee_receipt.payment_status, fee_receipt.created_at');
        $query = $this->db->get();
        $result = $query->num_rows();
        return $query->result_array();
    }
    public function getstudentSelling($academy_session_id, $branchID, $fees_recipt_id)
    {
        $this->db->select('product.name as product_name, product.price as product_pricem,product.image ');
        $this->db->from('product');
        $this->db->join('sell_product', 'sell_product.product_id = product.id');
        $this->db->join('fee_receipt', 'fee_receipt.id = sell_product.fk_receipt_id');
        $this->db->where('sell_product.fk_branchID', $branchID);
        $this->db->where('fee_receipt.receipt_type', 'store_payment');
        $this->db->where('sell_product.fk_receipt_id', $fees_recipt_id);
        $this->db->where('fee_receipt.academy_session_id', $academy_session_id);
        $query = $this->db->get();
        return $query->result_array();
    }
    public function addproduct($insert_array)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        if ($this->db->insert('product', $insert_array)) {
            $product_id = $this->db->insert_id();
            $stock_update = array(
                'product_id ' => $product_id,
                'qty ' => $insert_array['quantity'],
                'type ' => 'IN',
                'tran_date' => date('Y-m-d'),
            );
            $this->db->insert('stock_transactions', $stock_update);
            $this->db->trans_commit();
            return true;
        } else {
            $this->db->trans_rollback();
            return false;
        }
    }
    public function getStockLedgerReport($branchID, $product_id, $duration)
    {
        $start = new DateTime($duration[0]);
        $end = new DateTime($duration[1]);
        $from_date = $start->format('Y-m-d');
        $to_date = $end->format('Y-m-d');
        // 1. Determine which products to report on
        // If product_id is provided, report on that product only.
        // If not, fetch all products for the branch that have transactions or exist.
        $products = [];
        if (!empty($product_id)) {
            $this->db->select('id, name');
            $this->db->where('id', $product_id);
            $q = $this->db->get('product');
            $products = $q->result_array();
        } else {
            // Option A: Fetch all products for the branch OR products having transactions in this branch
            // We join product table because stock_transactions does not have fk_branchID.
            // We include products where fk_branchID is the current branch OR 0 (Global/Shared)
            $sql = "SELECT id, name FROM product WHERE fk_branchID = ? OR fk_branchID = 0
                    UNION 
                    SELECT p.id, p.name FROM stock_transactions st 
                    JOIN product p ON st.product_id = p.id 
                    WHERE p.fk_branchID = ? OR p.fk_branchID = 0";
            $q = $this->db->query($sql, array($branchID, $branchID));
            $products = $q->result_array();
        }

        $final_report = [];

        foreach ($products as $prod) {
            $p_id = $prod['id'];
            $p_name = $prod['name'];
            
            $product_ledger = []; // To store daily entries for this product

            // 2. Calculate Opening Balance for THIS product
            // JOIN product to filter by branch (since stock_transactions lacks branch ID)
            $this->db->select("SUM(CASE WHEN st.type = 'IN' THEN st.qty ELSE 0 END) as total_in");
            $this->db->select("SUM(CASE WHEN st.type = 'OUT' THEN st.qty ELSE 0 END) as total_out");
            $this->db->from('stock_transactions st');
            $this->db->join('product p', 'p.id = st.product_id');
            $this->db->group_start();
            $this->db->where('p.fk_branchID', $branchID);
            $this->db->or_where('p.fk_branchID', 0);
            $this->db->group_end();
            $this->db->where('st.product_id', $p_id);
            $this->db->where('st.tran_date <', $from_date);
            $opening_query = $this->db->get();
            $opening_result = $opening_query->row();
            $opening_balance = ($opening_result) ? ($opening_result->total_in - $opening_result->total_out) : 0;

            // 3. Get Transactions within range for THIS product
            $this->db->select('st.tran_date');
            $this->db->select("SUM(CASE WHEN st.type = 'IN' THEN st.qty ELSE 0 END) as inward");
            $this->db->select("SUM(CASE WHEN st.type = 'OUT' THEN st.qty ELSE 0 END) as outward");
            $this->db->from('stock_transactions st');
            $this->db->join('product p', 'p.id = st.product_id');
            $this->db->group_start();
            $this->db->where('p.fk_branchID', $branchID);
            $this->db->or_where('p.fk_branchID', 0);
            $this->db->group_end();
            $this->db->where('st.product_id', $p_id);
            $this->db->where('st.tran_date >=', $from_date);
            $this->db->where('st.tran_date <=', $to_date);
            $this->db->group_by('st.tran_date');
            $this->db->order_by('st.tran_date', 'ASC');
            $trans_query = $this->db->get();
            $transactions = $trans_query->result_array();

            $trans_by_date = [];
            foreach ($transactions as $t) {
                $trans_by_date[$t['tran_date']] = $t;
            }

            // 4. Build the daily report for THIS product
            $current_balance = (int)$opening_balance;
            $loop_start = clone $start; 
            
            while ($loop_start <= $end) {
                $date_str = $loop_start->format('Y-m-d');
                $display_date = $loop_start->format('d-M');

                $inward = 0;
                $outward = 0;

                if (isset($trans_by_date[$date_str])) {
                    $inward = (int)$trans_by_date[$date_str]['inward'];
                    $outward = (int)$trans_by_date[$date_str]['outward'];
                }

                $closing_balance = $current_balance + $inward - $outward;
                
                $product_ledger[] = [
                    'date' => $display_date,
                    'opening' => $current_balance,
                    'inward' => $inward,
                    'outward' => $outward,
                    'closing' => $closing_balance
                ];

                $current_balance = $closing_balance;
                $loop_start->modify('+1 day');
            }
            
            // Add to final report grouped by product
            if (!empty($product_ledger)) {
                $final_report[] = [
                    'product_id' => $p_id,
                    'product_name' => $p_name,
                    'ledger' => $product_ledger
                ];
            }
        }

        return $final_report;
    }
    public function addStock($stackData,$branchID)
    {
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $this->db->select('id,stock_approval');
        $this->db->from('settings');
        $this->db->where('fk_branchId', $branchID);
        $query = $this->db->get();
        $result = $query->row();
        $stock_approval = $result->stock_approval;
        $this->db->select('id,quantity');
        $this->db->from('product');
        $this->db->where('id', $stackData['product_id']);
        $query = $this->db->get();
        $product_result = $query->row();
        $stock_quantity = $product_result->quantity;
        if($stock_approval == 'No')
        {
            $new_stock_quantity = $stock_quantity + $stackData['qty'];
            $stackData['approval_status'] = 'Approved';
            if($this->db->insert('stock_transactions', $stackData))
            {
                $this->db->where('id', $stackData['product_id']);
                if($this->db->update('product', array('quantity' => $new_stock_quantity)))
                {
                    $this->db->trans_commit();
                    return true;
                }else{

                    $this->db->trans_rollback();
                    return false;
                }
            }
        }
        else{
            $stackData['approval_status'] = 'Pending';
            $this->db->insert('stock_transactions', $stackData);
            if($this->db->affected_rows() > 0)
            {
                $this->db->trans_commit();
                return true;
            }
            else{
                $this->db->trans_rollback();
                return false;
            }
        }
            
        
    }
    public function list_product($branchID)
    {
        $this->db->select('product.name,product.id as product_id,product.quantity as available_quantity,stock_transactions.qty as pending_quantity,stock_transactions.id as stock_transaction_id');
        $this->db->from('product');
        $this->db->join('stock_transactions', 'stock_transactions.product_id = product.id');
        $this->db->where('product.fk_branchID', $branchID);
        $this->db->where('stock_transactions.approval_status', 'Pending');
        $query = $this->db->get();
        return $query->result_array();
    }
    public function approve_product($params)
    {
        //return true;
        $this->db->trans_start();
        $this->db->trans_strict(FALSE);
        $this->db->where('id', $params['stock_transaction_id']);
        $status=$params['status'];
        if($this->db->update('stock_transactions', array('approval_status' => $status)))
        {
            //$this->db->trans_commit();
            //return true;
            if($status == 'Approved')
            {
                $new_stock_quantity=$params['available_quantity']+$params['pending_quantity'];
                $this->db->where('id', $params['product_id']);
                if($this->db->update('product', array('quantity' => $new_stock_quantity)))
                {
                    $this->db->trans_commit();
                    return true;
                }else{

                    $this->db->trans_rollback();
                    return false;
                }
            }else{
                $this->db->trans_commit();
                return true;
            }
            
            
        }
        else{
            $this->db->trans_rollback();
            return false;
        }
    }
}
