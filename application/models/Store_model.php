<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED  
*/
class Store_model extends CI_Model
{
	function __construct()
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

	public function getTotalRowsofproduct($branchID, $name = NULL, $barcode = NULL)
	{
		$this->db->select('*');
		$this->db->from('product');
		$this->db->where('fk_branchID', $branchID);
		if ($name != NULL) {
			$this->db->where('name', $name);
		}
		if ($barcode != NULL) {
			$this->db->where('barcode', $barcode);
		}
		// if ($book !== NULL) {
		// 	$this->db->group_start();
		// 	$this->db->or_like('books.book_title', $book, false);
		// 	$this->db->or_like('books.barcode', $book, false);
		// 	$this->db->group_end();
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
		// if($name != NULL){
		// 	$this->db->where('name', $name);
		// }
		if ($barcode != NULL) {
			$this->db->where('barcode', $barcode);
		}
		if ($name !== NULL) {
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
					$remainQuantity = $product_existing_data[0]['quantity'] - 1;
					$updatedetails = array(
						'quantity' => $remainQuantity
					);

					$product_details = array(
						'student_id ' => $student_id,
						'product_id ' => $product['id'],
						'fk_branchID ' => $payment_reciept['fk_branchID'],
						'quantity ' => 1,
						'total_price ' => $product['price'],
						'sell_date' => date('Y-m-d'),
						'fk_receipt_id' => $fees_recipt_id,
					);
					if ($this->db->insert('sell_product', $product_details)) {
						if ($this->db->update('product', $updatedetails, array('id' => $product['id']))) {
							$all_collect = true;
						}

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
		$this->db->join('student_session', 'student_session.student_id = fee_receipt.fk_student_id');
		;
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
		$this->db->group_by('fee_receipt.id');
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
}
?>