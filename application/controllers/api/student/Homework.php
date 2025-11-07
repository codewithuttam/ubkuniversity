<?php 
//application/controllers/JwtToken.php
    require APPPATH . '/libraries/CreatorJwt.php';
 
    class Homework extends CI_Controller
    {
        public function __construct()
        {
            parent::__construct();
            $this->objOfJwt = new CreatorJwt();
           // header('Content-Type: application/json'); 
            //date_default_timezone_set("Asia/Kolkata");
			$this->load->model('Homework_model');
			$this->load->model('Common_model');
            //header('Access-Control-Allow-Origin: *');
            //header('Access-Control-Allow-Methods: GET, PUT, POST, DELETE, OPTIONS');
            //header('Access-Control-Max-Age: 1000');
            //header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');

        }

		public function homeworklist()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$page = $this->input->get('page');
				$perPage = $this->input->get('per_page');
				$header= $this->input->request_headers();
				$table = 'homework';
				try{
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$studentID = $jwtData['ID'];
					$branchID = $jwtData['branchID'];
					$totalRows = $this->Homework_model->getTotalRows($table,$branchID,$studentID); 
					$totalPages = ceil($totalRows / $perPage);
					$header= $this->input->request_headers();
					if ($page <= 0 || $page > $totalPages) {
						$arr = array(
							'Status' => "Failed",
							'data' => [],
							'msg' => "Invalid page number."
						);
					} else {
						$offset = ($page - 1) * $perPage;
						if($data = $this->Homework_model->fetchhomeworklist($studentID,$offset,$perPage))
						{	
							http_response_code('200');
							$arr = array(
								'Status' => "Success",
								'data' => $data,
								'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
							);
						} else {
							$arr = array(
								'Status' => "Failed",
								'data' => [],
								'msg' => "No data found."
							);
						}
					}
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
				echo json_encode($arr);
			}
		}
		public function gethomeworklistByClassSection()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$page = $this->input->get('page');
				$perPage = $this->input->get('per_page');
				$header= $this->input->request_headers();
				try{
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					
					if($jwtData['role'] == 'school')
					{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$class_id=$this->input->get('class_id');
					$section_id=$this->input->get('section_id');
					$subject_id=$this->input->get('subject_id');
					$totalRows = $this->Common_model->fetch_all_table_RowCount('homework',array('class_id'=>$class_id,'section_id'=>$section_id,'subject_id'=>$subject_id)); 
					
				   if($totalRows > $perPage ){
						$totalPages = ceil($totalRows / $perPage);
					}else{
						$totalPages =1;
					}
					if ($totalRows == 0) {
						$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
					} else {
						if ($page <= 0 || $page > $totalPages) {
							$arr = array(
								'Status' => "Failed",
								'data' => [],
								'msg' => "Invalid page number."
							);
						} else{ 
							    $offset = ($page - 1) * $perPage; 
						    if($data = $this->Common_model->fetch_all_table_Pagination('homework',array('class_id'=>$class_id,'section_id'=>$section_id,'subject_id'=>$subject_id),$perPage,$offset,))
								{	
									http_response_code('200');
									$arr = array(
										'Status' => "Success",
										'data' => $data,
										'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
									);
									} else {
										http_response_code('400');
										$arr = array(
											'Status' => "Failed",
											'data' => [],
											'msg' => "No data found."
										);
									} 
							}
					    }
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
				echo json_encode($arr);
			}
		}

		public function uploadhomework()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				if($_FILES['file']['name']!=''){
					if(!is_dir('uploads/student/homework/')) {
						umask(0);
						mkdir('uploads/student/homework/',0777);
					}
					$time=time();
					$config['upload_path'] = 'uploads/student/homework/';
					$config['file_name'] = $time.$_FILES['file']['name'];
					$UploadFile=$config['file_name'];
					$config['allowed_types'] = 'gif|jpg|png|bmp|jpeg|pdf|DOC';
					$config['image_library'] = 'gd2';
					$config['overwrite'] = TRUE;
					$config['encrypt_name'] = FALSE;
					$config['remove_spaces'] = FALSE;
					$this->load->library('upload',$config);
					if ( ! is_dir($config['upload_path']) ) die("THE UPLOAD DIRECTORY DOES NOT EXIST"); 
					if ( ! $this->upload->do_upload('file'))
					{
			
					} else {
						$this->upload->initialize($config);
						$source_image=realpath('uploads/student/homework/'.$UploadFile);
						$config['image_library']   = 'gd2';
						$config['source_image']    = $source_image;
						$config['create_thumb']    = TRUE;
						$config['maintain_ratio']  = FALSE;
						$config['new_image']       =    'uploads/student/homework/'.$time.$_FILES['file']['name'];
						$config['thumb_marker']    = '';
						//$product_small_image=thumb_'.$time."_".$_FILES['small_image']['name'];
						}
						$arr = array(
							'Status' => "Success",
							'data' => $UploadFile,
							"msg" => "photo added successfully"
						);
				}else{
					$arr = array(
						'Status' => "Success",
						'data' => [],
						"msg" => "something is wrong"
					);
				}
				echo json_encode($arr);
			}
		}
		
		public function submithomework()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$params   = json_decode(file_get_contents('php://input'), true);
				//$params = $_POST;
				$header= $this->input->request_headers();
				if (!empty($params)){
					try{
						$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
						$studentID = $jwtData['ID'];
						$date = date("Y-m-d");
						$homeworkID = $params['id'];
						$data = array(
							'homework_id' => $homeworkID,
							'student_id' =>$studentID,
							'date' => $date,
							'status' => 'submitted'
						);
						if ($homework_evaluation_id = $this->SuperAdmin_model->common_insert('homework_evaluation', $data))
						{
							foreach ($params['files'] as $value) {
								$data1 = array(
									'homework_evaluation_id' => $homework_evaluation_id,
									'file	' =>$value,
								);
								$data = $this->SuperAdmin_model->common_insert('submitted_homework', $data1);
							}
							$arr = array('Status' => "success",'data' => $data,'msg' => "Homework submitted successfully");
						} else {
							$arr = array('Status' => "Failed",'data' => [],"msg" => "Sorry, please try again");
						}
					}
					catch (Exception $e)
					{
					http_response_code('401');
					echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
					}
				}else{
					$arr = array(
						'Status' => "Failed",
						'data' => [],
						'msg' => "please add a file"
					);
				}
				echo json_encode($arr);
			}
		}

		public function addHomework()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
			$params   = $this->input->post();
			$header= $this->input->request_headers();
			if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['description'])) {
				$arr = array('Status' => "Success",'data' => [],"msg" => "please entered all required field");
			}else{
				try{
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$staffID = $jwtData['ID'];
					if($jwtData['role'] == 'school')
					{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$data = array(
						'class_id' => $params['class_id'],
						'section_id' => $params['section_id'],
						'subject_id' => $params['sub_id'],
						'submit_date' => $params['submission_date'],
						'homework_date' => $params['homew_date'],
						'staff_id' => $staffID,
						'description' => $params['description'],
						'created_by' =>$branchID,
						'document' =>$params['file'],
						'batch_id' =>$params['batch_id'],	
					);
					if ($result = $this->Common_model->data_insert('homework', $data)) {
						http_response_code('200');
						$arr = array('Status' => "Success",'data' => $result,"msg" => "Homework added Successfully");
					} else {
						$arr = array('Status' => "Failed",'data' => [],"msg" => "Sorry, please try again");
					}
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			}
			echo json_encode($arr);
		  }
		}
		public function updateHomework()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'POST') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
			$params   = $this->input->post();
			$header= $this->input->request_headers();
			if (empty($params['class_id']) || empty($params['section_id']) || empty($params['sub_id']) || empty($params['description'])) {
				$arr = array('Status' => "Success",'data' => [],"msg" => "please entered all required field");
			}else{
				try{
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$staffID = $jwtData['ID'];
					if($jwtData['role'] == 'school')
					{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['ID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$data = array(
						'class_id' => $params['class_id'],
						'section_id' => $params['section_id'],
						'subject_id' => $params['sub_id'],
						'submit_date' => $params['submission_date'],
						'homework_date' => $params['homew_date'],
						'staff_id' => $staffID,
						'description' => $params['description'],
						'created_by' =>$branchID,
						'document' =>$params['file'],
						'batch_id' =>$params['batch_id'],	
					);
					if($image = $this->Common_model->getimagebyID('document','homework',array('id'=>$params['id']))){
						if($image[0]['document'] != " " || $image[0]['document'] != NULL){
							if($params['file'] != $image[0]['document']){
								$fileToDelete = 'uploads/student/homework/' . $image[0]['document'];
								if (file_exists($fileToDelete)) {
									unlink($fileToDelete);
								} 
							}
						}
					}
					if ($result = $this->Common_model->data_update('homework',$data,array('id'=>$params['id']))) {
						http_response_code('200');
						$arr = array('Status' => "Success",'data' => $result,"msg" => "Homework added Successfully");
					} else {
						$arr = array('Status' => "Failed",'data' => [],"msg" => "Sorry, please try again");
					}
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			}
			echo json_encode($arr);
		  }
		}
		public function showHomeWork()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
			     $header= $this->input->request_headers();
				try{
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$staffID = $jwtData['ID'];
					if($jwtData['role'] == 'school')
					{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
				      $id= $this->input->get('id');  
					if ($result = $this->Common_model->fetch_all_table_new('homework',array('id'=>$id))) {
						http_response_code('200');
						$arr = array('Status' => "Success",'data' => $result,"msg" => "Homework added Successfully");
					} else {
						$arr = array('Status' => "Failed",'data' => [],"msg" => "Sorry, please try again");
					}
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			
			echo json_encode($arr);
		  }
		}
		public function deleteHomework($id)
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'DELETE') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
			     $header= $this->input->request_headers();
				try{
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					$staffID = $jwtData['ID'];
					if($jwtData['role'] == 'school')
					{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					if($image = $this->Common_model->getimagebyID('document','homework',array('id'=>$id))){
						if($image[0]['document'] != " " || $image[0]['document'] != NULL){
							$fileToDelete = 'uploads/student/homework/' . $image[0]['document'];
							if (file_exists($fileToDelete)) {
								unlink($fileToDelete);
							} 
						}
					}
					if ($result = $this->Common_model->data_remove('homework',array('id'=>$id))) {
						http_response_code('200');
						$arr = array('Status' => "Success",'data' => $result,"msg" => "Homework Deleted Successfully");
					} else {
						$arr = array('Status' => "Failed",'data' => [],"msg" => "Sorry, please try again");
					}
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
			
			echo json_encode($arr);
		  }
		}

		public function submissionDetails()
		{
			$method = $this->input->server('REQUEST_METHOD');
			if ($method != 'GET') {
				echo json_encode(array('status' => 400, 'message' => 'Bad request.'));
			} else {
				$page = $this->input->get('page');
				$perPage = $this->input->get('per_page');
				$classID = $this->input->get('class_id');
				$sectionID = $this->input->get('section_id');
				$subjectID = $this->input->get('subject_id');
				$header= $this->input->request_headers();
				try{
					$jwtData = $this->objOfJwt->DecodeToken($header['Authorization']);
					
					if($jwtData['role'] == 'school')
					{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}else{
						$staffID = $jwtData['ID'];
						$branchID = $jwtData['branchID'];
					}
					$class_id=$this->input->get('class_id');
					$section_id=$this->input->get('section_id');
					$subject_id=$this->input->get('subject_id');
					$totalRows = $this->Common_model->fetch_all_table_RowCount('homework',array('class_id'=>$class_id,'section_id'=>$section_id,'subject_id'=>$subject_id)); 
					
				   if($totalRows > $perPage ){
						$totalPages = ceil($totalRows / $perPage);
					}else{
						$totalPages =1;
					}
					if ($totalRows == 0) {
						$arr = array('Status' => "Failed",'data' => [],'msg' => "No data found.");
					} else {
						if ($page <= 0 || $page > $totalPages) {
							$arr = array(
								'Status' => "Failed",
								'data' => [],
								'msg' => "Invalid page number."
							);
						} else{ 
							    $offset = ($page - 1) * $perPage; 
						    if($data = $this->Common_model->fetch_all_table_Pagination('homework',array('class_id'=>$class_id,'section_id'=>$section_id,'subject_id'=>$subject_id),$perPage,$offset,))
								{	
									http_response_code('200');
									$arr = array(
										'Status' => "Success",
										'data' => $data,
										'pagination' => array('current_page' => $page,'total_pages' => $totalPages,'total_rows' => $totalRows)
									);
									} else {
										http_response_code('400');
										$arr = array(
											'Status' => "Failed",
											'data' => [],
											'msg' => "No data found."
										);
									} 
							}
					    }
				}
				catch (Exception $e)
				{
				http_response_code('401');
				echo json_encode(array( "status" => false, "message" => $e->getMessage()));exit;
				}
				echo json_encode($arr);
			}
		}
	}
?>




