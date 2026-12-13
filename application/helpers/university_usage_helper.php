<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * "Is this legacy row used by the university module?" checks for the
 * existing delete endpoints (subject, class, academic year, section,
 * student, staff designation, academic term, vendor, ledger) and the manual voucher
 * screen. The university tables link to
 * these rows with RESTRICT foreign keys (tenant migrations 20261206_005 /
 * 006 / 007 / 008 / 009 / 010 / 20261209_012 / 013), so the delete must be refused with a clear message
 * before anything is removed. Each check is false when the university
 * tables do not exist (schools and colleges).
 */

if (!function_exists('university_uses_subject')) {
    function university_uses_subject($db, int $subjectId): bool
    {
        return $db->table_exists('uni_courses') && $db->where('subject_id', $subjectId)->count_all_results('uni_courses') > 0;
    }
}

if (!function_exists('university_uses_class')) {
    function university_uses_class($db, int $classId): bool
    {
        if ($db->table_exists('uni_structure_map') && $db->where('class_id', $classId)->count_all_results('uni_structure_map') > 0) {
            return true;
        }

        if ($db->table_exists('univexam_internal_sheets') && $db->where('class_id', $classId)->count_all_results('univexam_internal_sheets') > 0) {
            return true;
        }

        return $db->table_exists('uni_semester_registrations')
            && $db->group_start()->where('class_id', $classId)->or_where('prev_class_id', $classId)->group_end()->count_all_results('uni_semester_registrations') > 0;
    }
}

if (!function_exists('university_uses_academy_year')) {
    function university_uses_academy_year($db, int $yearId): bool
    {
        foreach (['uni_regulations', 'uni_schemes'] as $table) {
            if ($db->table_exists($table)
                && $db->group_start()->where('from_academy_year_id', $yearId)->or_where('to_academy_year_id', $yearId)->group_end()->count_all_results($table) > 0) {
                return true;
            }
        }
        foreach (['uni_student_academic' => 'batch_academy_year_id', 'uni_semester_registrations' => 'academy_year_id', 'uni_abc_transactions' => 'academy_year_id',
            'uni_term_calendars' => 'academy_year_id', 'uni_calendar_events' => 'academy_year_id', 'uni_attendance_freezes' => 'academy_year_id',
            'univexam_sessions' => 'academy_year_id', 'univexam_internal_sheets' => 'academy_year_id'] as $table => $column) {
            if ($db->table_exists($table) && $db->where($column, $yearId)->count_all_results($table) > 0) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('university_uses_section')) {
    function university_uses_section($db, int $sectionId): bool
    {
        if ($db->table_exists('univexam_internal_sheets') && $db->where('section_id', $sectionId)->count_all_results('univexam_internal_sheets') > 0) {
            return true;
        }

        return $db->table_exists('uni_semester_registrations')
            && $db->group_start()->where('section_id', $sectionId)->or_where('prev_section_id', $sectionId)->group_end()->count_all_results('uni_semester_registrations') > 0;
    }
}

if (!function_exists('university_uses_student')) {
    /** The student has a university record (enrolment no, registrations ...). */
    function university_uses_student($db, int $studentId): bool
    {
        return $db->table_exists('uni_student_academic') && $db->where('student_id', $studentId)->count_all_results('uni_student_academic') > 0;
    }
}

if (!function_exists('university_enrolled_students')) {
    /**
     * Ids among $studentIds that have a university record. The legacy Promote
     * screen refuses them: university students move through semester
     * registration (E3-Q3).
     *
     * @return list<int>
     */
    function university_enrolled_students($db, array $studentIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $studentIds), static fn (int $id) => $id > 0)));
        if ($ids === [] || !$db->table_exists('uni_student_academic')) {
            return [];
        }

        return array_map('intval', array_column($db->select('student_id')->where_in('student_id', $ids)->get('uni_student_academic')->result_array(), 'student_id'));
    }
}

if (!function_exists('university_uses_designation')) {
    /** A workload norm is set for the staff designation (U4), or it is mapped to a travel grade (M9). */
    function university_uses_designation($db, int $designationId): bool
    {
        foreach (['uni_workload_norms', 'uni_exp_grade_designations', 'uni_fac_designation_map'] as $table) {
            if ($db->table_exists($table) && $db->where('designation_id', $designationId)->count_all_results($table) > 0) {
                return true;
            }
        }
        // U11a: CAS rules, pay changes and service book entries keep designation history (RESTRICT foreign keys).
        // U11b: sanctioned posts, rosters, requisitions and advertisement lines are per designation (RESTRICT foreign keys).
        foreach ([['uni_fac_cas_rules', 'to_designation_id'], ['uni_fac_pay_changes', 'to_designation_id'], ['uni_fac_service_events', 'from_designation_id'], ['uni_fac_service_events', 'to_designation_id'],
            ['uni_rec_sanctioned_posts', 'designation_id'], ['uni_rec_rosters', 'designation_id'], ['uni_rec_requisitions', 'designation_id'], ['uni_rec_advert_lines', 'designation_id']] as [$table, $column]) {
            if ($db->table_exists($table) && $db->where($column, $designationId)->count_all_results($table) > 0) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('university_uses_academic_term')) {
    /** The academic term is kept in step with a university term calendar (U4, E4-Q1). */
    function university_uses_academic_term($db, int $termId): bool
    {
        return $db->table_exists('uni_term_calendars') && $db->where('academic_term_id', $termId)->count_all_results('uni_term_calendars') > 0;
    }
}

if (!function_exists('university_uses_vendor')) {
    /**
     * Vendor rows with university records (tenant migration 20261209_012) cannot be deleted (RESTRICT).
     * Contacts and addresses alone do not count: they are removed with the vendor.
     */
    function university_uses_vendor($db, int $vendorId): bool
    {
        foreach (['uni_vendor_profiles', 'uni_vendor_bank_accounts', 'uni_vendor_documents', 'uni_vendor_verifications', 'uni_vendor_blacklist', 'uni_vendor_ratings', 'uni_vendor_complaints',
            'proc_orders', 'proc_quotations', 'proc_invoices', 'proc_payments', 'proc_tender_invitees', 'proc_bids', 'proc_tender_awards', 'uni_exp_bills', 'uni_exp_schedules',
            'uni_ast_contracts', 'uni_ast_auction_bidders', 'uni_legal_advocates'] as $table) {
            if ($db->table_exists($table) && $db->where('vendor_id', $vendorId)->count_all_results($table) > 0) {
                return true;
            }
        }

        return $db->table_exists('uni_ast_disposals') && $db->where('buyer_vendor_id', $vendorId)->count_all_results('uni_ast_disposals') > 0;
    }
}

if (!function_exists('university_uses_product')) {
    /** Catalogue items on university requisitions, purchase orders (tenant migration 20261209_015), tenders (017) or in the university stores (019) cannot be deleted (RESTRICT). */
    function university_uses_product($db, int $productId): bool
    {
        foreach (['proc_requisition_lines', 'proc_order_lines', 'proc_tender_lines', 'uni_inv_items', 'uni_inv_document_lines'] as $table) {
            if ($db->table_exists($table) && $db->where('product_id', $productId)->count_all_results($table) > 0) {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('university_stores_live')) {
    /**
     * University stores (M10, tenant migration 20261209_019) are switched on for the branch: stock then comes in only through goods
     * receipts, and the existing screens are checked by the guards below. Always false for schools and colleges.
     */
    function university_stores_live($db, int $branchId): bool
    {
        return $branchId > 0 && $db->table_exists('uni_inv_settings') && $db->where('fk_branchID', $branchId)->where('stores_live', 1)->count_all_results('uni_inv_settings') > 0;
    }
}

if (!function_exists('university_assets_live')) {
    /**
     * University fixed assets (M11, tenant migration 20261209_020) are switched on for the branch: the existing asset purchase,
     * depreciation and disposal endpoints are then refused (M11-Q1), because they post outside M5 and would break the register.
     * Always false for schools and colleges.
     */
    function university_assets_live($db, int $branchId): bool
    {
        return $branchId > 0 && $db->table_exists('uni_ast_settings') && $db->where('fk_branchID', $branchId)->where('is_live', 1)->count_all_results('uni_ast_settings') > 0;
    }
}

if (!function_exists('university_tracked_products')) {
    /**
     * Names of the products the university stores track by batch or serial number (M10-Q1): the existing Student Sale and Stock Issue cannot say
     * which batch or serial leaves, so they are refused for these. Empty when stores are not live.
     *
     * @param list<int> $productIds
     * @return list<string>
     */
    function university_tracked_products($db, int $branchId, array $productIds): array
    {
        $productIds = array_values(array_filter(array_map('intval', $productIds)));
        if ($productIds === [] || !university_stores_live($db, $branchId)) {
            return [];
        }

        return array_column($db->select('p.name')->from('uni_inv_items i')->join('product p', 'p.id = i.product_id')->where_in('i.product_id', $productIds)
            ->where('i.tracking <>', 'none')->get()->result_array(), 'name');
    }
}

if (!function_exists('university_uses_warehouse')) {
    /** A warehouse row made for a university store (tenant migration 20261209_019) cannot be deleted (RESTRICT). */
    function university_uses_warehouse($db, int $warehouseId): bool
    {
        return $db->table_exists('uni_inv_stores') && $db->where('warehouse_id', $warehouseId)->count_all_results('uni_inv_stores') > 0;
    }
}

if (!function_exists('university_uses_payment_mode')) {
    /** Payment modes on university vendor payments (tenant migration 20261209_016) cannot be deleted (RESTRICT). */
    function university_uses_payment_mode($db, int $modeId): bool
    {
        return $db->table_exists('proc_payments') && $db->where('payment_mode_id', $modeId)->count_all_results('proc_payments') > 0;
    }
}

if (!function_exists('university_uses_ledger')) {
    /** Ledgers named in university finance (tenant migration 20261209_013: defaults, posting rules, budget heads, close snapshots) cannot be deleted (RESTRICT). */
    function university_uses_ledger($db, int $ledgerId): bool
    {
        foreach (['uni_fin_ledger_defaults', 'uni_fin_posting_rules', 'uni_fin_budget_head_ledgers', 'uni_fin_period_snapshots'] as $table) {
            if ($db->table_exists($table) && $db->where('ledger_id', $ledgerId)->count_all_results($table) > 0) {
                return true;
            }
        }

        return false;
    }
}

if (!class_exists('UniversityVoucherLockedException')) {
    /** A manual voucher change refused by university finance (M5-Q6 / M5-Q7); the voucher screen answers 409. */
    class UniversityVoucherLockedException extends InvalidArgumentException
    {
    }
}

if (!function_exists('university_voucher_lock')) {
    /**
     * Why the manual voucher screen may not create / change / delete this voucher, or null.
     * A voucher made by a university posting (uni_fin_postings) is never edited or deleted there,
     * and no voucher dated in a closed university month may be added, changed or removed.
     * Always null where the M5 tables do not exist (schools and colleges).
     *
     * @param list<string> $dates voucher dates involved (old and new)
     */
    function university_voucher_lock($db, ?int $voucherId, array $dates): ?string
    {
        if ($voucherId !== null && $voucherId > 0 && $db->table_exists('uni_fin_postings')
            && ($posting = $db->select('source_module, document_id, event')->where('voucher_id', $voucherId)->limit(1)->get('uni_fin_postings')->row_array())) {
            return 'This voucher was posted by university ' . $posting['source_module'] . ' ' . $posting['document_id'] . ' (' . $posting['event'] . ') and cannot be edited or deleted here. Cancel or correct the source document instead.';
        }
        if ($db->table_exists('uni_fin_periods')) {
            foreach (array_unique(array_filter($dates)) as $date) {
                if ($db->where('status', 'closed')->where('start_date <=', $date)->where('end_date >=', $date)->count_all_results('uni_fin_periods') > 0) {
                    return 'The month of ' . $date . ' is closed in university finance. Ask the finance office to reopen it first.';
                }
            }
        }

        return null;
    }
}

if (!function_exists('university_faculty_profile')) {
    /**
     * The U11a profile (basic_pay, status) of a staff member when faculty career is live for the branch, else null. Once live, U11 is the only
     * writer of basic pay, designation and date of joining for staff with an active profile (U11-Q3); the old staff screens refuse those changes.
     */
    function university_faculty_profile($db, int $branchId, int $staffId): ?array
    {
        if ($branchId <= 0 || $staffId <= 0 || !$db->table_exists('uni_fac_settings')
            || $db->where('fk_branchID', $branchId)->where('is_live', 1)->count_all_results('uni_fac_settings') === 0) {
            return null;
        }
        $row = $db->select('staff_id, basic_pay, status')->where('staff_id', $staffId)->where('fk_branchID', $branchId)->where('status', 'active')->get('uni_fac_profiles')->row_array();

        return $row ?: null;
    }
}

if (!function_exists('university_faculty_separation')) {
    /**
     * Keeps the U11a profile in step with a staff separation (StaffSeparationModel::setStaffDateOfLeaving): a leaving date marks the profile separated,
     * adds a service book entry and cancels pay changes dated after the last working day; clearing the date (separation undone) reactivates it.
     */
    function university_faculty_separation($db, int $branchId, int $staffId, ?string $date): void
    {
        if (!$db->table_exists('uni_fac_profiles')) {
            return;
        }
        $p = $db->select('staff_id, status')->where('staff_id', $staffId)->where('fk_branchID', $branchId)->get('uni_fac_profiles')->row_array();
        if (!$p) {
            return;
        }
        $date = $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}/', $date) && strpos($date, '0000') !== 0 ? substr($date, 0, 10) : null;
        if ($date !== null && $p['status'] === 'active') {
            $db->where('staff_id', $staffId)->update('uni_fac_profiles', ['status' => 'separated', 'separated_on' => $date]);
            $db->where('staff_id', $staffId)->where_in('status', ['draft', 'approved'])->where('effective_date >', $date)->update('uni_fac_pay_changes', ['status' => 'cancelled']);
            $db->insert('uni_fac_service_events', ['fk_branchID' => $branchId, 'staff_id' => $staffId, 'event_kind' => 'separation', 'effective_date' => $date,
                'detail' => 'Separation recorded in staff separation; last working day.', 'created_by' => 0]);
        } elseif ($date === null && $p['status'] === 'separated') {
            $db->where('staff_id', $staffId)->update('uni_fac_profiles', ['status' => 'active', 'separated_on' => null]);
            $db->insert('uni_fac_service_events', ['fk_branchID' => $branchId, 'staff_id' => $staffId, 'event_kind' => 'rejoined', 'effective_date' => date('Y-m-d'),
                'detail' => 'Separation undone in staff separation.', 'created_by' => 0]);
        }
    }
}

if (!function_exists('university_fees_live')) {
    /** True when university student finance (U7, uni_fee_settings.is_live) is switched on for the branch. Always false for schools and colleges. */
    function university_fees_live($db, int $branchId): bool
    {
        return $branchId > 0 && $db->table_exists('uni_fee_settings') && $db->where('fk_branchID', $branchId)->where('is_live', 1)->count_all_results('uni_fee_settings') > 0;
    }
}

if (!function_exists('university_fee_student')) {
    /**
     * True when U7 is live and the student has a university academic record: the legacy fee-master collection, partial payment and
     * online order creation are then refused for that student (U7-Q2), because U7 keeps the student's dues. School students are not affected.
     */
    function university_fee_student($db, int $branchId, int $studentId): bool
    {
        return $studentId > 0 && university_fees_live($db, $branchId) && $db->table_exists('uni_student_academic')
            && $db->where('fk_branchID', $branchId)->where('student_id', $studentId)->count_all_results('uni_student_academic') > 0;
    }
}

if (!function_exists('university_fee_receipt')) {
    /** True when a legacy fee_receipt row belongs to a U7 receipt: it is then edited or cancelled only through the university fee screens. */
    function university_fee_receipt($db, int $legacyReceiptId): bool
    {
        return $legacyReceiptId > 0 && $db->table_exists('uni_fee_receipts') && $db->where('legacy_receipt_id', $legacyReceiptId)->count_all_results('uni_fee_receipts') > 0;
    }
}

if (!function_exists('university_fee_row_used')) {
    /** True when a fee type (feetype id) or a fee master row (fee_groups_feetype id) is used by a U7 demand or scheme: it cannot be deleted then. */
    function university_fee_row_used($db, ?int $feetypeId, ?int $feeRowId): bool
    {
        if (!$db->table_exists('uni_fee_demand_lines')) {
            return false;
        }
        if ($feeRowId !== null && $feeRowId > 0 && $db->where('fee_group_feetype_id', $feeRowId)->count_all_results('uni_fee_demand_lines') > 0) {
            return true;
        }

        return $feetypeId !== null && $feetypeId > 0 && ($db->where('feetype_id', $feetypeId)->count_all_results('uni_fee_demand_lines') > 0
            || $db->where('feetype_id', $feetypeId)->count_all_results('uni_fee_concession_scheme_types') > 0
            || $db->where('feetype_id', $feetypeId)->count_all_results('uni_fee_scholarship_scheme_types') > 0);
    }
}
