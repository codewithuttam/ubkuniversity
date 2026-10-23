<?php
/*
Copyright (c) 2008 - 2030 ,UBK INFOTCH PVT LTD. (https://ubkinfotech.com/)
© CODE COPY RIGHT: UBK INFOTCH PVT LTD
® ALL RIGHT RESERVED
*/
class LibraryModel extends CI_Model
{
    public function __construct()
    {
        $this->load->database();
        parent::__construct();
    }

    public function fetchbooktable($branchID, $offset, $perPage)
    {
        $this->db->select('books.*,book_category.name as cat_name,subjects.id as subject_id,subjects.name as subject_name,classes.class as class_name');
        $this->db->where('books.fk_branchID', $branchID);
        $this->db->from('books');
        $this->db->join('book_category', 'book_category.id = books.fk_category_id', 'left');
        $this->db->join('classes', 'classes.id = books.class', 'left');
        $this->db->join('subjects', 'subjects.id = books.subject', 'left');
        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getstudentTotalRowsforLibrary($branchID, $keyword = null)
    {
        $this->db->where('created_by', $branchID);
        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->or_like('students.firstname', $keyword, false);
            $this->db->or_like('students.lastname', $keyword, false);
            $this->db->or_like('libarary_members.library_card_no', $keyword, false);
            $this->db->group_end();
        }
        $this->db->from('libarary_members');
        $this->db->join('students', 'students.id = libarary_members.member_id', 'left');

        $query = $this->db->get();
        $result = $query->num_rows();
        return $result;
    }

    public function studentlistforlibrary($branchID, $keyword)
    {
        $this->db->distinct();
        $this->db->select('students.admission_no, CONCAT(students.firstname, " ", students.lastname) as value,students.id as student_id,libarary_members.library_card_no,libarary_members.member_id,libarary_members.member_type,students.mobileno');
        $this->db->where('created_by', $branchID);

        if ($keyword !== null) {
            $this->db->group_start();
            $this->db->or_like('students.firstname', $keyword, false);
            $this->db->or_like('students.lastname', $keyword, false);
            $this->db->or_like('libarary_members.library_card_no', $keyword, false);
            $this->db->group_end();
        }
        $this->db->from('libarary_members');
        $this->db->join('students', 'students.id = libarary_members.member_id');
        $this->db->where('students.Profile_status', 'Completed');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function fetchstudenttablefoLibrary($branchID, $offset, $perPage, $classID, $sectionID)
    {
        $this->db->distinct();
        $this->db->select('students.admission_no,students.roll_no,students.firstname,students.lastname,students.id as id,classes.class,sections.section,students.father_name,students.dob,students.gender,students.mobileno,categories.category,libarary_members.library_card_no,libarary_members.id as libarary_members_id');
        $this->db->from('students');

        $this->db->where('students.created_by', $branchID);
        $this->db->where('students.Profile_status', 'Completed');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('libarary_members', 'libarary_members.member_id = students.id', 'left');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('categories', 'categories.id = students.category_id', 'left');
        if ($classID !== null) {
            $this->db->where('student_session.class_id', $classID);
        }
        if ($sectionID !== null) {
            $this->db->where('student_session.section_id', $sectionID);
        }
        $this->db->limit($perPage, $offset);
        $this->db->group_by(array('students.id', 'students.admission_no', 'students.roll_no', 'students.firstname', 'students.lastname', 'classes.class', 'sections.section', 'students.father_name', 'students.dob', 'students.gender', 'students.mobileno', 'categories.category', 'libarary_members.library_card_no', 'libarary_members.id'));
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function getAssignedBook($member_id, $branchID)
    {
        $this->db->select('book_id as id');
        $this->db->from('book_issues');
        $this->db->where('member_id', $member_id);
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('is_returned', 0);
        $query = $this->db->get();
        return array_column($query->result_array(), "id");
    }
    public function libraryBooklist($branchID, $book, $catID, $subID, $classID, $assignedBookIds)
    {
        $this->db->select('*,books.book_title as value');
        $this->db->from('books');
        $this->db->where('fk_branchID', $branchID);

        if ($book !== null) {
            $this->db->group_start();
            $this->db->or_like('books.book_title', $book, false);
            $this->db->or_like('books.barcode', $book, false);
            $this->db->group_end();
        }

        if ($catID !== null) {
            $this->db->where('fk_category_id', $catID);
        }

        if ($subID !== null) {
            $this->db->where('subject', $subID);
        }

        if ($classID !== null) {
            $this->db->where('class', $classID);
        }
        $this->db->where('books.available_qty >', 0);
        if (is_array($assignedBookIds)) {
            if (count($assignedBookIds) > 0) {
                $this->db->where_not_in('id', $assignedBookIds);
            }
        }
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function bookissue($data, $member_id, $branchID)
    {
        $bookID = $data['book_id'];
        $this->db->select('*');
        $this->db->from('book_issues');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('is_returned', 0);
        $this->db->where('member_id', $member_id);
        $this->db->where('book_id', $bookID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return false;
        } else {
            $this->db->select('books.id,books.available_qty');
            $this->db->from('books');
            $this->db->where('books.id', $bookID);
            $this->db->where('books.available_qty >', 0);
            $query = $this->db->get();
            $available_qty = $query->num_rows();
            if ($available_qty > 0) {
                $this->db->insert('book_issues', $data);
                return $this->db->insert_id();
            } else {
                return false;
            }
        }
    }

    public function bookreturn($data, $branchID, $bookID)
    {
        $this->db->select('*');
        $this->db->from('book_issues');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('id', $bookID);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            $row = $query->row();
            $this->db->where('id', $row->id);
            $this->db->update('book_issues', $data);

            return true;
        } else {
            return false;
        }
    }

    public function issuedbooklist($studentID, $branchID)
    {
        $this->db->select('books.id as id,books.fine_amount,book_issues.return_date,book_issues.issue_date,book_issues.id as book_issues_id,books.book_title,books.author,books.publish');
        $this->db->from('book_issues');
        $this->db->join('books', 'books.id = book_issues.book_id', 'left');
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where('book_issues.is_returned', 0);
        $this->db->where('book_issues.member_id', $studentID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function issuedbooklistID($studentID, $branchID)
    {
        $this->db->select('book_id');
        $this->db->from('book_issues');
        ///$this->db->join('books', 'books.id = book_issues.book_id','left');
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where('book_issues.is_returned', 0);
        $this->db->where('book_issues.member_id', $studentID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function notissuedbooklist($issued_Book, $branchID)
    {
        $this->db->select('fine_amount,id,book_title,author,publish');
        $this->db->from('books');
        $this->db->where('fk_branchID', $branchID);
        if (is_array($issued_Book)) {
            if (count($issued_Book) > 0) {
                $this->db->where_not_in('id', $issued_Book);
            }
        }
        $query = $this->db->get();
        $result = $query->result_array();

        if (!empty($result)) {
            return $result;
        } else {
            return false;
        }
    }


    public function allbooklist($studentID, $branchID)
    {
        $this->db->select('books.fine_amount, books.id, books.book_title, books.author, books.publish');
        $this->db->from('books');
        $this->db->where('books.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }





    public function getTotalRowsofStudentwithBook($branchID, $classID, $sectionID, $start_date, $end_date)
    {
        $this->db->select('*');
        $this->db->from('book_issues');
        $this->db->join('student_session', 'student_session.student_id = book_issues.member_id');
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where('book_issues.is_returned', 0);
        $this->db->where('student_session.class_id', $classID);
        $this->db->where('student_session.section_id', $sectionID);
        $this->db->where('book_issues.issue_date >=', $start_date);
        $this->db->where('book_issues.issue_date <=', $end_date);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $result;
        } else {
            return false;
        }
    }

    public function libraryBooklistofStudent($branchID, $offset, $perPage, $classID, $sectionID, $start_date, $end_date)
    {
        $this->db->select("AT(students.firstname, ' ', students.lastname) AS name,students.id as student_id, books.fine_amount, book_issues.return_date, book_issues.id AS book_issues_id, books.book_title, books.author, books.publish,book_issues.issue_date");
        $this->db->from('book_issues');
        $this->db->join('student_session', 'student_session.student_id = book_issues.member_id', 'left');
        $this->db->join('students', 'students.id = student_session.student_id', 'left');
        $this->db->join('books', 'books.id = book_issues.book_id', 'left');
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where('book_issues.is_returned', 0);
        $this->db->where('student_session.class_id', $classID);
        $this->db->where('student_session.section_id', $sectionID);
        $this->db->where('book_issues.issue_date >=', $start_date);
        $this->db->where('book_issues.issue_date <=', $end_date);
        $this->db->order_by('students.id', 'asc');

        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function fetchyeardropdown($branchID)
    {
        $this->db->select("YEAR(issue_date) as year");
        $this->db->where('fk_branchID', $branchID);
        $this->db->from('book_issues');
        $this->db->group_by("YEAR(issue_date)");

        $query = $this->db->get();
        $result = $query->result_array();

        return $result;
    }

    public function fetchmonthdropdown($year, $branchID)
    {
        $this->db->distinct();
        $this->db->select("MONTH(issue_date) as month_number");
        $this->db->where('fk_branchID', $branchID);
        $this->db->where("YEAR(issue_date)", $year);
        $this->db->from('book_issues');
        $this->db->order_by('month_number', 'asc');

        $query = $this->db->get();
        $result = $query->result_array();

        $months = [];
        foreach ($result as $row) {
            $monthNumber = $row['month_number'];
            $monthName = date("F", mktime(0, 0, 0, $monthNumber, 1));
            $months[] = array(
                'value' => $monthNumber,
                'label' => $monthName
            );
        }

        return $months;
    }

    public function isLibraryCardNoTaken($cardNo)
    {
        return $this->db->where('library_card_no', $cardNo)
            ->count_all_results('libarary_members') > 0;
    }

    public function libraryIDbyBarcode($barcode, $branchID)
    {
        $this->db->select('students.admission_no,students.firstname,students.lastname,students.id as student_id,libarary_members.library_card_no,libarary_members.member_id,libarary_members.member_type,students.mobileno');
        $this->db->where('students.created_by', $branchID);
        $this->db->from('libarary_members');
        $this->db->join('students', 'students.id = libarary_members.member_id', 'left');
        $this->db->where('libarary_members.library_card_no', $barcode);
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function bookbyBarcode($barcode, $branchID)
    {
        $this->db->select('*');
        $this->db->where('fk_branchID', $branchID);
        $this->db->where('barcode', $barcode);
        $this->db->from('books');
        $query = $this->db->get();
        $result = $query->num_rows();
        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function gettotalrowsoflibrary($studentID, $date, $branchID, $issue = null, $return = null)
    {
        $this->db->select('book_issues.*,');
        $this->db->from('book_issues');
        $this->db->join('students', 'students.id = book_issues.member_id', 'left');
        $this->db->join('books', 'books.id = book_issues.book_id', 'left');
        if ($issue != null) {
            $this->db->where('book_issues.is_returned', 0);
        }
        if ($return != null) {
            $this->db->where('book_issues.is_returned', 1);
        }
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where('(book_issues.issue_date = ' . $this->db->escape($date) . ' OR book_issues.return_date = ' . $this->db->escape($date) . ')');
        if (is_array($studentID)) {
            if (count($studentID) > 0) {
                $this->db->where_in('book_issues.member_id', $studentID);
            }
        }


        $query = $this->db->get();
        $result = $query->num_rows();

        if (!empty($result)) {
            return $result;
        } else {
            return false;
        }
    }
    public function libraryReport($branchID, $academy_session_id, $student_id, $duration, $class, $section)
    {
        $start_date = $duration[0];
        $end_date = $duration[1];
        $this->db->select('
        book_issues.*,
        books.book_title,
        CONCAT(students.firstname, " ", students.lastname) as full_name,
        books.fine_amount as perday_fine,
        students.roll_no,
        students.father_name,
        students.guardian_phone,
        classes.class,
        sections.section,
        libary_fine.fine_amount as late_fine,
        libary_fine.payment_status as fine_payment_status,
        libary_fine.fk_receipt_id as fine_receipt_id,
        book_issues.retured_by_user
    ');
        $this->db->from('book_issues');
        $this->db->join('students', 'students.id = book_issues.member_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('libarary_members', ' libarary_members.member_id = students.id');
        $this->db->join('books', 'books.id = book_issues.book_id');
        $this->db->join('libary_fine', 'libary_fine.fk_bookIssed_id = book_issues.id', 'left');
        if ($class != '') {
            $this->db->where('student_session.class_id', $class);
        }
        if ($section != '') {
            $this->db->where('student_session.section_id', $section);
        }
        if ($student_id != '') {
            $this->db->where('students.id', $student_id);
        }
        $this->db->where('book_issues.fk_branchID', $branchID);
        $start_date_esc = $this->db->escape($start_date);
        $end_date_esc = $this->db->escape($end_date);
        $this->db->where("(
            (book_issues.is_returned = 0 AND DATE(book_issues.issue_date) BETWEEN $start_date_esc AND $end_date_esc)
            OR
            (book_issues.is_returned = 1 AND DATE(book_issues.return_date) BETWEEN $start_date_esc AND $end_date_esc)
        )");
        $query = $this->db->get();
        $num_row = $query->num_rows();
        if ($num_row > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }
    public function libraryDailyReport($date, $branchID, $class, $section, $issue, $return, $pagination)
    {
        $this->db->select('book_issues.*, books.book_title, CONCAT(students.firstname, " ", students.lastname) as full_name, students.roll_no,students.father_name,students.guardian_phone,');
        $this->db->from('book_issues');
        $this->db->join('students', 'students.id = book_issues.member_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id');
        $this->db->join('libarary_members', ' libarary_members.member_id = students.id');
        $this->db->join('books', 'books.id = book_issues.book_id');
        if ($class != '') {
            $this->db->where('student_session.class_id', $class);
        }
        if ($section != '') {
            $this->db->where('student_session.section_id', $section);
        }
        $this->db->where('book_issues.fk_branchID', $branchID);
        if ($issue == 'YES' && $return == 'YES') {
            $this->db->or_where('book_issues.is_returned', 0);
            $this->db->or_where('book_issues.is_returned', 1);
        }
        if ($issue == 'NO' && $return == 'NO') {
            $this->db->or_where('book_issues.is_returned', 0);
            $this->db->or_where('book_issues.is_returned', 1);
        } else {
            $issue_type = 1;
            if ($issue == 'YES') {
                $issue_type = 0;
            }
            $this->db->or_where('book_issues.is_returned', $issue_type);
        }

        $this->db->where('(book_issues.issue_date = ' . $this->db->escape($date) . ' OR book_issues.return_date = ' . $this->db->escape($date) . ')');
        if (is_array($pagination)) {
            $this->db->limit($pagination['perPage'], $pagination['offset']);
        }
        $query = $this->db->get();
        //echo $this->db->last_query(); exit;
        $num_row = $query->num_rows();

        if ($num_row > 0) {
            return array('num_rows' => $num_row, 'data' => $query->result_array());
        } else {
            return false;
        }
    }

    public function getrowsoflibrary($studentID, $date, $branchID, $issue, $return, $offset, $perPage)
    {
        $this->db->select('book_issues.*, books.book_title, CONCAT(students.firstname, " ", students.lastname) as full_name, students.roll_no');
        $this->db->from('book_issues');
        $this->db->join('students', 'students.id = book_issues.member_id', 'left');
        $this->db->join('libarary_members', 'libarary_members.member_id = students.id', 'left');
        $this->db->join('books', 'books.id = book_issues.book_id', 'left');

        if ($issue != null) {
            $this->db->where('book_issues.is_returned', 0);
        }
        if ($return != null) {
            $this->db->where('book_issues.is_returned', 1);
        }
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where('(book_issues.issue_date = ' . $this->db->escape($date) . ' OR book_issues.return_date = ' . $this->db->escape($date) . ')');

        if (is_array($studentID)) {
            if (count($studentID) > 0) {
                $this->db->where_in('book_issues.member_id', $studentID);
            }
        }


        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getrowsoflibraryfoMonth($studentID, $year, $month, $branchID, $offset, $perPage)
    {
        $this->db->select('book_issues.*, books.book_title, CONCAT(students.firstname, " ", students.lastname) as full_name, students.roll_no');
        $this->db->from('book_issues');
        $this->db->join('students', 'students.id = book_issues.member_id', 'left');
        $this->db->join('libarary_members', 'libarary_members.member_id = students.id', 'left');
        $this->db->join('books', 'books.id = book_issues.book_id', 'left');
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where("(YEAR(book_issues.issue_date) = $year AND MONTH(book_issues.issue_date) = $month) OR (YEAR(book_issues.return_date) = $year AND MONTH(book_issues.return_date) = $month)");
        if (is_array($studentID)) {
            if (count($studentID) > 0) {
                $this->db->where_in('book_issues.member_id', $studentID);
            }
        }


        $this->db->limit($perPage, $offset);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }


    public function getstudent($section, $class, $branchID)
    {
        $this->db->select('students.id');
        $this->db->from('students');
        $this->db->join('student_session', 'student_session.student_id = students.id', 'left');
        $this->db->where('students.created_by', $branchID);
        $this->db->where('student_session.class_id', $class);
        $this->db->where('student_session.section_id', $section);

        $query = $this->db->get();
        $result = $query->result_array();

        if (!empty($result)) {
            return $result;
        } else {
            return false;
        }
    }

    public function gettotalissue($date, $branchID)
    {
        $this->db->select('COUNT(book_issues.id) as total_issues');
        $this->db->from('book_issues');
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where('book_issues.issue_date', $date);

        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $result['total_issues'];
        } else {
            return 0;
        }
    }

    public function gettotalreturn($date, $branchID)
    {
        $this->db->select('COUNT(book_issues.id) as total_issues');
        $this->db->from('book_issues');
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where('book_issues.return_date', $date);
        $this->db->where('book_issues.is_returned', 1);

        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $result['total_issues'];
        } else {
            return 0;
        }
    }

    public function gettotalfine($date, $branchID)
    {
        $this->db->select('COUNT(book_issues.id) as total_fine');
        $this->db->from('book_issues');
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where('book_issues.return_date <=', $date);
        $this->db->where('book_issues.is_returned', 0);
        $query = $this->db->get();
        $result = $query->row_array();
        if (!empty($result)) {
            return $result['total_fine'];
        } else {
            return 0;
        }
    }
    public function returnDate($branchID)
    {
        $this->db->select('book_return_days');
        $this->db->from('settings');
        $this->db->where('settings.fk_branchId', $branchID);
        $query = $this->db->get();
        $result = $query->row_array();

        if (!empty($result['book_return_days'])) {
            $no_days_allow = $result['book_return_days'];
            return date('Y-m-d', strtotime("+$no_days_allow day"));
        } else {
            return date('Y-m-d', strtotime("+30 day"));
        }
    }

    public function memberDropdown($branchID, $class_id, $section_id)
    {
        $this->db->distinct();
        $this->db->select('students.id as value, CONCAT(students.firstname, " ", students.lastname) as label ');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');
        $this->db->join('libarary_members', 'libarary_members.member_id = students.id');
        $this->db->where('student_session.class_id', $class_id);
        $this->db->where('students.Profile_status', 'Completed');
        if ($section_id != '') {
            $this->db->where('student_session.section_id', $section_id);
        }
        $this->db->from('students');
        $query = $this->db->get();
        return $query->result_array();
    }

    public function getLibraryreturndates($branchID)
    {
        $this->db->select('book_issues.return_date,book_issues.member_id,book_issues.book_id,books.book_title,books.fine_amount');
        $this->db->from('book_issues');
        $this->db->join('books', 'books.id = book_issues.book_id');
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where('book_issues.is_active', 'yes');
        $this->db->where('book_issues.is_returned', 0);
        $query = $this->db->get();
        $result = $query->num_rows();

        if ($result > 0) {
            return $query->result_array();
        } else {
            return false;
        }
    }

    public function getalertSetting($branchID)
    {
        $this->db->select('library_alert');
        $this->db->from('sms_alert_setting');
        $this->db->where('sms_alert_setting.fk_branchID', $branchID);
        $query = $this->db->get();
        $result = $query->row_array();

        if (!empty($result['library_alert'])) {
            return $no_days_allow = $result['library_alert'];
        } else {
            return false;
        }
    }

    public function countUnpaidFineStudents($branchID, $activeSession, array $filters)
    {
        $this->applyUnpaidFineFilters($branchID, $activeSession, $filters);
        $this->db->select('COUNT(DISTINCT students.id) as total', false);
        $row = $this->db->get()->row_array();

        return (int) ($row['total'] ?? 0);
    }

    public function getUnpaidFineStudents($branchID, $activeSession, array $filters, $limit, $offset)
    {
        $this->applyUnpaidFineFilters($branchID, $activeSession, $filters);
        $this->db->select(
            "students.id as student_id, students.admission_no, " .
            "CONCAT(students.firstname, ' ', students.lastname) as student_name, " .
            "classes.id as class_id, classes.class as class_name, " .
            "sections.id as section_id, sections.section as section_name, " .
            "COUNT(libary_fine.id) as fine_count, " .
            "SUM(libary_fine.fine_amount) as total_fine_amount, " .
            "SUM(libary_fine.paid_amount) as total_paid_amount, " .
            "SUM(libary_fine.due_amount) as total_due_amount",
            false
        );
        $this->db->group_by([
            'students.id', 'students.admission_no', 'students.firstname', 'students.lastname',
            'classes.id', 'classes.class', 'sections.id', 'sections.section',
        ]);
        $this->db->order_by('students.id', 'asc');
        $this->db->limit($limit, $offset);

        return $this->db->get()->result_array();
    }

    public function getUnpaidFineDetailsForStudent($branchID, $studentID)
    {
        $this->db->select(
            "libary_fine.id as fine_id,book_issues.id as book_issue_id, books.book_title, book_issues.issue_date, " .
            "book_issues.return_date, libary_fine.fine_amount, libary_fine.paid_amount, " .
            "libary_fine.due_amount, libary_fine.payment_status",
            false
        );
        $this->db->from('libary_fine');
        $this->db->join('book_issues', 'book_issues.id = libary_fine.fk_bookIssed_id');
        $this->db->join('books', 'books.id = book_issues.book_id', 'left');
        $this->db->where('libary_fine.fk_branch_id', $branchID);
        $this->db->where('book_issues.member_id', $studentID);
        $this->db->where('libary_fine.due_amount >', 0);
        $this->db->order_by('libary_fine.id', 'asc');

        return $this->db->get()->result_array();
    }

    private function applyUnpaidFineFilters($branchID, $activeSession, array $filters)
    {
        $this->db->from('libary_fine');
        $this->db->join('book_issues', 'book_issues.id = libary_fine.fk_bookIssed_id');
        $this->db->join('students', 'students.id = book_issues.member_id');
        $this->db->join('student_session', 'student_session.student_id = students.id');
        $this->db->join('classes', 'classes.id = student_session.class_id', 'left');
        $this->db->join('sections', 'sections.id = student_session.section_id', 'left');

        $this->db->where('libary_fine.fk_branch_id', $branchID);
        $this->db->where('book_issues.fk_branchID', $branchID);
        $this->db->where('student_session.session_id', $activeSession);
        $this->db->where('libary_fine.due_amount >', 0);

        if (!empty($filters['class_id'])) {
            $this->db->where('student_session.class_id', (int) $filters['class_id']);
        }
        if (!empty($filters['section_id'])) {
            $this->db->where('student_session.section_id', (int) $filters['section_id']);
        }
        if (!empty($filters['student_id'])) {
            $this->db->where('students.id', (int) $filters['student_id']);
        }
        if (!empty($filters['fine_id'])) {
            $this->db->where('libary_fine.id', (int) $filters['fine_id']);
        }
        if (!empty($filters['student_name'])) {
            $name = $filters['student_name'];
            $this->db->group_start();
            $this->db->like('students.firstname', $name, 'both');
            $this->db->or_like('students.lastname', $name, 'both');
            $this->db->group_end();
        }
    }
}
