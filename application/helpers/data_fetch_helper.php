<?php
  /*
	Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
	© CODE COPY RIGHT: UBK INFOTCH PVT LTD
	® ALL RIGHT RESERVED  
*/
if (!function_exists('withpagination')) {

	function withpagination($table, $condition, $page, $perPage)
	{
		$CI = get_instance();
		$CI->load->model('Common_model');
		$totalRows = $CI->Common_model->fetch_all_table_RowCount($table, $condition);
		if ($totalRows > $perPage) {
			$totalPages = ceil($totalRows / $perPage);
		} else {
			$totalPages = 1;
		}
		if ($totalRows == 0) {
			$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
		} else {
			if ($page <= 0 || $page > $totalPages) {
				$arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
			} else {
				$offset = ($page - 1) * $perPage;
				if ($data = $CI->Common_model->fetch_all_table_Pagination($table,  $condition, $perPage, $offset)) {
					$arr = array(
						'Status' => "Success",
						'data' => $data,
						'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
					);
				} else {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
				return $arr;
			}
		}
	}
}
if (!function_exists('withpaginationJoin')) {

	function withpaginationJoin($table,$join_table,$join_condition, $condition, $page, $perPage)
	{
		$CI = get_instance();
		$CI->load->model('Common_model');
		$totalRows = $CI->Common_model->fetch_all_table_RowCount($table, $condition);
		if ($totalRows > $perPage) {
			$totalPages = ceil($totalRows / $perPage);
		} else {
			$totalPages = 1;
		}
		if ($totalRows == 0) {
			$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
		} else {
			if ($page <= 0 || $page > $totalPages) {
				$arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
			} else {
				$offset = ($page - 1) * $perPage;
				if ($data = $CI->Common_model->withpaginationJoin($table, $join_table, $join_condition, $condition,  $offset,$perPage,)) {
					$arr = array(
						'Status' => "Success",
						'data' => $data,
						'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
					);
				} else {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
				return $arr;
			}
		}
	}
}
if (!function_exists('withpaginationMultipleJoin')) {

	function withpaginationMultipleJoin($table, $joins, $condition, $page, $perPage, $select = '*')
	{
		$CI = get_instance();
		$CI->load->model('Common_model');
		$totalRows = $CI->Common_model->fetch_all_table_RowCount_MultipleJoin($table, $joins, $condition);
		if ($totalRows > $perPage) {
			$totalPages = ceil($totalRows / $perPage);
		} else {
			$totalPages = 1;
		}
		if ($totalRows == 0) {
			$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
		} else {
			if ($page <= 0 || $page > $totalPages) {
				$arr = array('Status' => "Failed", 'data' => [], 'msg' => "Invalid page number.");
			} else {
				$offset = ($page - 1) * $perPage;
				if ($data = $CI->Common_model->withpaginationMultipleJoin($table, $joins, $condition, $perPage, $offset, $select)) {
					$arr = array(
						'Status' => "Success",
						'data' => $data,
						'pagination' => array('current_page' => $page, 'total_pages' => $totalPages, 'total_rows' => $totalRows)
					);
				} else {
					$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
				}
			}
		}
		return $arr;
	}
}
if (!function_exists('withoutpagination')) {
	function withoutpagination($table, $condition)
	{
		$CI = get_instance();
		$CI->load->model('Common_model');

		if ($data = $CI->Common_model->fetch_all_table_new($table, $condition)) {
			$arr = array(
				'Status' => "Success",
				'data' => $data,
			);
		} else {
			$arr = array('Status' => "Failed", 'data' => [], 'msg' => "No data found.");
		}
		return $arr;
	}
}
