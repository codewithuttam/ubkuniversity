<?php
declare(strict_types=1);

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Reusable library book-return and fine service.
 *
 * Handles the three book-return collection conditions (no fine, fine paid
 * immediately, fine to be paid later) plus settling a previously deferred
 * fine. Contains no HTTP concerns - callers pass plain business data and
 * receive a plain result array back.
 */
final class LibraryFineService
{
    public const COLLECTION_NO_FINE = 'NO_FINE';
    public const COLLECTION_FINE_PAID = 'FINE_PAID';
    public const COLLECTION_FINE_PAY_LATER = 'FINE_PAY_LATER';

    public const STATUS_UNPAID = 'unpaid';
    public const STATUS_PARTIAL = 'partial';
    public const STATUS_PAID = 'paid';

    /** @var CI_Controller|null lazily resolved - untouched when every dependency is injected (e.g. in tests) */
    private $ci;
    /** @var CI_DB_query_builder|CI_DB_driver */
    private $db;
    private $commonModel;
    private $libraryModel;
    private $feesCollectionModel;
    private $accountModel;
    /** @var AccountingService|object has a createVoucher(array): int method */
    private $accountingService;
    private string $lastReceiptNo = '';

    public function __construct(array $params = [])
    {
        $this->db = $params['db'] ?? $this->ci()->db;

        $this->commonModel = $params['commonModel'] ?? $this->loadModel('CommonModel');
        $this->libraryModel = $params['libraryModel'] ?? $this->loadModel('LibraryModel');
        $this->feesCollectionModel = $params['feesCollectionModel'] ?? $this->loadModel('FeesCollectionModel');
        $this->accountModel = $params['accountModel'] ?? $this->loadModel('Account_model');

        $accountingService = $params['accountingService'] ?? null;
        if ($accountingService !== null) {
            $this->accountingService = $accountingService;
        } else {
            $this->ci()->load->library('AccountingService');
            $this->accountingService = $this->ci()->accountingservice;
        }
    }

    private function ci(): CI_Controller
    {
        if ($this->ci === null) {
            $this->ci = get_instance();
        }

        return $this->ci;
    }

    private function loadModel(string $name)
    {
        $this->ci()->load->model($name);
        return $this->ci()->$name;
    }

    /**
     * Return one or more books, optionally collecting or deferring a late fine.
     */
    public function processBookReturn(array $data): array
    {
        $collectionType = strtoupper((string) ($data['collection_type'] ?? ''));
        $books = is_array($data['books'] ?? null) ? $data['books'] : [];
        $branchId = (int) ($data['branch_id'] ?? 0);
        $staffId = (int) ($data['staff_id'] ?? 0);
        $sessionId = (int) ($data['session_id'] ?? 0);
        $memberId = (int) ($data['member_id'] ?? 0);
        $roleType = (string) ($data['role_type'] ?? 'Employee');
        $paymentType = (string) ($data['payment_type'] ?? 'Cash');
        $amount = round((float) ($data['amount'] ?? 0), 2);

        if (!in_array($collectionType, [self::COLLECTION_NO_FINE, self::COLLECTION_FINE_PAID, self::COLLECTION_FINE_PAY_LATER], true)) {
            return $this->failure('Invalid collection type');
        }

        if (empty($books)) {
            return $this->failure('No books provided');
        }

        $totalFine = 0.0;
        foreach ($books as $book) {
            $totalFine += round((float) ($book['totalfine'] ?? 0), 2);
        }
        $totalFine = round($totalFine, 2);

        $validationError = $this->validateCollection($collectionType, $totalFine, $amount);
        if ($validationError !== null) {
            return $this->failure($validationError);
        }

        $this->db->trans_start();

        try {
            $receiptId = null;
            $voucherId = null;
            $fineIds = [];
            $status = null;
            $paidAmount = 0.0;
            $dueAmount = 0.0;
            $receiptDate = date('Y-m-d');

            if ($collectionType === self::COLLECTION_FINE_PAID && $totalFine > 0) {
                $receiptId = $this->createReceipt(
                    $branchId,
                    $staffId,
                    $sessionId,
                    $memberId,
                    $roleType,
                    $amount,
                    $receiptDate,
                    'Libary Book late Fine'
                );
                if (!$receiptId) {
                    throw new Exception('Unable to create fine receipt');
                }

                $voucherId = $this->createFineAccountingVoucher(
                    $branchId,
                    $staffId,
                    $receiptDate,
                    $paymentType,
                    $amount,
                    $this->lastReceiptNo,
                    $memberId,
                    $receiptId
                );

                $paidAmount = $amount;
                $dueAmount = 0.0;
                $status = self::STATUS_PAID;
            } elseif ($collectionType === self::COLLECTION_FINE_PAY_LATER && $totalFine > 0) {
                $paidAmount = 0.0;
                $dueAmount = $totalFine;
                $status = self::STATUS_UNPAID;
            }

            foreach ($books as $book) {
                $bookId = (int) ($book['id'] ?? 0);
                $bookIssueId = (int) ($book['book_issues_id'] ?? 0);
                $bookFine = round((float) ($book['totalfine'] ?? 0), 2);

                if ($collectionType !== self::COLLECTION_NO_FINE && $bookFine > 0) {
                    $existing = $this->findExistingFine($bookIssueId, $branchId);
                    if ($existing === null) {
                        $fineIds[] = $this->insertFineRecord(
                            $branchId,
                            $bookIssueId,
                            $bookFine,
                            $collectionType === self::COLLECTION_FINE_PAID ? $bookFine : 0.0,
                            $collectionType === self::COLLECTION_FINE_PAID ? 0.0 : $bookFine,
                            $collectionType === self::COLLECTION_FINE_PAID ? self::STATUS_PAID : self::STATUS_UNPAID,
                            $receiptId
                        );
                    } else {
                        $fineIds[] = (int) $existing['id'];
                    }
                }

                if (!$this->returnBookAndUpdateStock($branchId, $bookId, $bookIssueId)) {
                    throw new Exception('Unable to return book id ' . $bookId);
                }
            }

            $this->db->trans_complete();

            if ($this->db->trans_status() === false) {
                throw new Exception('Book return transaction failed');
            }

            return [
                'success' => true,
                'message' => 'Book returned successfully',
                'data' => [
                    'collection_type' => $collectionType,
                    'fine_amount' => $totalFine,
                    'paid_amount' => $paidAmount,
                    'due_amount' => $dueAmount,
                    'status' => $status,
                    'receipt_id' => $receiptId,
                    'receipt_no' => $receiptId ? $this->lastReceiptNo : null,
                    'voucher_id' => $voucherId,
                    'fine_ids' => $fineIds,
                    'books_returned' => count($books),
                ],
            ];
        } catch (Throwable $throwable) {
            $this->db->trans_rollback();
            log_message('error', 'LibraryFineService::processBookReturn error: ' . $throwable->getMessage());

            return $this->failure($throwable->getMessage());
        }
    }

    /**
     * Settle (fully or partially) a previously created due fine.
     */
    public function payFine(array $data): array
    {
        $bookIssueId = (int) ($data['book_issue_id'] ?? 0);
        $branchId = (int) ($data['branch_id'] ?? 0);
        $staffId = (int) ($data['staff_id'] ?? 0);
        $sessionId = (int) ($data['session_id'] ?? 0);
        $memberId = (int) ($data['member_id'] ?? 0);
        $roleType = (string) ($data['role_type'] ?? 'Employee');
        $paymentType = (string) ($data['payment_type'] ?? 'Cash');
        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($bookIssueId <= 0) {
            return $this->failure('Invalid fine ID');
        }

        if ($amount <= 0) {
            return $this->failure('Payment amount must be greater than zero');
        }

        $this->db->trans_start();

        try {
            $fine = $this->lockFineForUpdate($bookIssueId, $branchId);
            if ($fine === null) {
                throw new FineNotFoundException('Invalid fine ID');
            }

            $fineAmount = round((float) $fine['fine_amount'], 2);
            $currentPaid = round((float) ($fine['paid_amount'] ?? 0), 2);
            $due = round($fineAmount - $currentPaid, 2);

            if ($due <= 0) {
                throw new FineAlreadyPaidException('Fine is already paid');
            }

            if ($amount > $due) {
                throw new OverpaymentException('Payment exceeds due amount');
            }

            $receiptDate = date('Y-m-d');
            $receiptId = $this->createReceipt(
                $branchId,
                $staffId,
                $sessionId,
                $memberId,
                $roleType,
                $amount,
                $receiptDate,
                'Libary Book late Fine (Payment)'
            );
            if (!$receiptId) {
                throw new Exception('Unable to create fine receipt');
            }

            $voucherId = $this->createFineAccountingVoucher(
                $branchId,
                $staffId,
                $receiptDate,
                $paymentType,
                $amount,
                $this->lastReceiptNo,
                $memberId,
                $receiptId
            );

            $newPaid = round($currentPaid + $amount, 2);
            $newDue = round($fineAmount - $newPaid, 2);
            if ($newDue < 0) {
                $newDue = 0.0;
            }
            $newStatus = $newDue <= 0 ? self::STATUS_PAID : self::STATUS_PARTIAL;

            $this->commonModel->data_update('libary_fine', [
                'paid_amount' => $newPaid,
                'due_amount' => $newDue,
                'payment_status' => $newStatus,
                'fk_receipt_id' => $receiptId,
            ], ['fk_bookIssed_id' => $bookIssueId]);

            $this->db->trans_complete();

            if ($this->db->trans_status() === false) {
                throw new Exception('Fine payment transaction failed');
            }

            return [
                'success' => true,
                'message' => 'Fine payment recorded successfully',
                'data' => [
                    'fk_bookIssed_id' => $bookIssueId,
                    'fine_amount' => $fineAmount,
                    'paid_amount' => $newPaid,
                    'due_amount' => $newDue,
                    'status' => $newStatus,
                    'receipt_id' => $receiptId,
                    'receipt_no' => $this->lastReceiptNo,
                    'voucher_id' => $voucherId,
                ],
            ];
        } catch (Throwable $throwable) {
            $this->db->trans_rollback();

            if (!($throwable instanceof FineNotFoundException
                || $throwable instanceof FineAlreadyPaidException
                || $throwable instanceof OverpaymentException)) {
                log_message('error', 'LibraryFineService::payFine error: ' . $throwable->getMessage());
            }

            return $this->failure($throwable->getMessage());
        }
    }

    /**
     * Student-wise, paginated list of outstanding (unpaid or partially paid)
     * library fines. due_amount is read straight off libary_fine, which is
     * the same column payFine() maintains, so this list always agrees with
     * what payFine() would accept.
     */
    public function getUnpaidFines(array $filters): array
    {
        $branchId = (int) ($filters['branch_id'] ?? 0);
        $activeSession = (int) ($filters['session_id'] ?? 0);
        $page = max(1, (int) ($filters['page'] ?? 1));
        $limit = (int) ($filters['limit'] ?? 20);
        $limit = $limit > 0 ? $limit : 20;
        $offset = ($page - 1) * $limit;

        $queryFilters = [
            'class_id' => (int) ($filters['class_id'] ?? 0),
            'section_id' => (int) ($filters['section_id'] ?? 0),
            'student_id' => (int) ($filters['student_id'] ?? 0),
            'fine_id' => (int) ($filters['fine_id'] ?? 0),
            'student_name' => trim((string) ($filters['student_name'] ?? '')),
        ];

        $total = $this->libraryModel->countUnpaidFineStudents($branchId, $activeSession, $queryFilters);
        $records = $total > 0
            ? $this->libraryModel->getUnpaidFineStudents($branchId, $activeSession, $queryFilters, $limit, $offset)
            : [];

        return [
            'success' => true,
            'message' => $total > 0 ? 'Unpaid library fines fetched successfully.' : 'No unpaid library fines found.',
            'data' => [
                'total' => $total,
                'page' => $page,
                'limit' => $limit,
                'records' => array_map([$this, 'formatUnpaidFineStudentRow'], $records),
            ],
        ];
    }

    /**
     * Per-fine breakdown for a single student, used to decide which fine(s)
     * to settle via payFine().
     */
    public function getUnpaidFineDetails(int $studentId, int $branchId): array
    {
        if ($studentId <= 0) {
            return $this->failure('Invalid student ID');
        }

        $rows = $this->libraryModel->getUnpaidFineDetailsForStudent($branchId, $studentId);

        return [
            'success' => true,
            'message' => count($rows) > 0
                ? 'Unpaid fine details fetched successfully.'
                : 'No unpaid fines found for this student.',
            'data' => array_map([$this, 'formatUnpaidFineDetailRow'], $rows),
        ];
    }

    private function formatUnpaidFineStudentRow(array $row): array
    {
        return [
            'student_id' => (int) $row['student_id'],
            'admission_no' => $row['admission_no'],
            'student_name' => $row['student_name'],
            'class_id' => $row['class_id'] !== null ? (int) $row['class_id'] : null,
            'class_name' => $row['class_name'],
            'section_id' => $row['section_id'] !== null ? (int) $row['section_id'] : null,
            'section_name' => $row['section_name'],
            'fine_count' => (int) $row['fine_count'],
            'total_fine_amount' => round((float) $row['total_fine_amount'], 2),
            'total_paid_amount' => round((float) $row['total_paid_amount'], 2),
            'total_due_amount' => round((float) $row['total_due_amount'], 2),
        ];
    }

    private function formatUnpaidFineDetailRow(array $row): array
    {
        return [
            'book_issue_id' => (int) $row['book_issue_id'],
            'fine_id' => (int) $row['fine_id'],
            'book_title' => $row['book_title'],
            'issue_date' => $row['issue_date'],
            'return_date' => $row['return_date'],
            'fine_amount' => round((float) $row['fine_amount'], 2),
            'paid_amount' => round((float) $row['paid_amount'], 2),
            'due_amount' => round((float) $row['due_amount'], 2),
            'status' => $row['payment_status'],
        ];
    }

    private function validateCollection(string $collectionType, float $totalFine, float $amount): ?string
    {
        if ($collectionType === self::COLLECTION_NO_FINE) {
            if ($totalFine > 0 || $amount > 0) {
                return 'NO_FINE must not carry a fine or payment amount';
            }
        } elseif ($collectionType === self::COLLECTION_FINE_PAID) {
            if ($totalFine <= 0) {
                return 'FINE_PAID requires a fine amount greater than zero';
            }
            if (abs($amount - $totalFine) > 0.01) {
                return 'FINE_PAID requires the full fine amount to be paid';
            }
        } elseif ($collectionType === self::COLLECTION_FINE_PAY_LATER) {
            if ($totalFine <= 0) {
                return 'FINE_PAY_LATER requires a fine amount greater than zero';
            }
            if ($amount > 0) {
                return 'FINE_PAY_LATER must not collect payment at return time';
            }
        }

        return null;
    }

    private function findExistingFine(int $bookIssueId, int $branchId): ?array
    {
        if ($bookIssueId <= 0) {
            return null;
        }

        $row = $this->db->get_where('libary_fine', [
            'fk_bookIssed_id' => $bookIssueId,
            'fk_branch_id' => $branchId,
        ])->row_array();

        return $row ?: null;
    }

    private function insertFineRecord(
        int $branchId,
        int $bookIssueId,
        float $fineAmount,
        float $paidAmount,
        float $dueAmount,
        string $status,
        ?int $receiptId
    ): int {
        return (int) $this->commonModel->data_insert('libary_fine', [
            'fine_amount' => $fineAmount,
            'paid_amount' => $paidAmount,
            'due_amount' => $dueAmount,
            'fk_receipt_id' => $receiptId,
            'fk_bookIssed_id' => $bookIssueId,
            'payment_status' => $status,
            'fk_branch_id' => $branchId,
        ]);
    }

    private function returnBookAndUpdateStock(int $branchId, int $bookId, int $bookIssueId): bool
    {
        $returnData = [
            'is_returned' => '1',
            'is_active' => 'no',
            'retured_by_user' => date('Y-m-d'),
        ];

        if (!$this->libraryModel->bookreturn($returnData, $branchId, $bookIssueId)) {
            return false;
        }

        $bookData = $this->commonModel->showalldata('books', $bookId, $branchId);
        if (!$bookData) {
            return false;
        }

        $availableQty = (int) $bookData[0]['available_qty'];
        $this->commonModel->data_update('books', ['available_qty' => $availableQty + 1], ['id' => $bookId]);

        return true;
    }

    private function createReceipt(
        int $branchId,
        int $staffId,
        int $sessionId,
        int $memberId,
        string $roleType,
        float $amount,
        string $receiptDate,
        string $feesInfo
    ): ?int {
        $receiptNo = receiptNumber($branchId);
        $this->lastReceiptNo = $receiptNo;

        $paymentReceipt = [
            'receipt_no' => $receiptNo,
            'Fees_info' => $feesInfo,
            'fees_discount' => 0,
            'receipt_amount' => $amount,
            'receipt_date' => $receiptDate,
            'recived_by' => $staffId,
            'role_type' => $roleType,
            'fk_student_id' => $memberId,
            'academy_session_id' => $sessionId,
            'fk_branchID' => $branchId,
            'receipt_type' => 'book_late_fine',
            'payment_status' => 'paid',
        ];

        $receiptId = $this->feesCollectionModel->add_receipt_transction($paymentReceipt);

        return $receiptId ? (int) $receiptId : null;
    }

    private function lockFineForUpdate(int $bookIssueId, int $branchId): ?array
    {
        $row = $this->db
            ->query('SELECT * FROM libary_fine WHERE fk_bookIssed_id = ? AND fk_branch_id = ? FOR UPDATE', [$bookIssueId, $branchId])
            ->row_array();

        return $row ?: null;
    }

    /**
     * Shared accounting-voucher builder for every actual fine payment
     * (fine paid at return time, or a later payFine() settlement).
     * Dr Cash/Bank, Cr Fine Collection. Throws on failure so the caller's
     * transaction rolls back the receipt/fine that was already written -
     * money received must always have a matching accounting entry.
     */
    private function createFineAccountingVoucher(
        int $branchId,
        int $staffId,
        string $receiptDate,
        string $paymentType,
        float $amount,
        string $receiptNo,
        int $studentId,
        int $receiptId
    ): int {
        $paymentType = trim($paymentType) !== '' ? trim($paymentType) : 'Cash';

        $paymentModeId = $this->accountModel->get_payment_mode_id_by_name($paymentType);
        $cashLedger = $this->accountModel->get_ledger_by_name('Main Cash Account', 'asset');
        if (!$cashLedger) {
            $cashLedger = $this->accountModel->get_ledger_by_name('Cash Account', 'asset');
        }

        $bankLedger = $this->accountModel->get_ledger_by_name('Main Bank Account', 'asset');
        if (!$bankLedger) {
            $bankLedger = $this->accountModel->get_ledger_by_name('State Bank of India', 'asset');
        }

        $fineLedger = $this->accountModel->get_ledger_by_name('Fine Collection', 'income');

        $cashLedgerId = $cashLedger ? (int) $cashLedger['id'] : 1;
        $bankLedgerId = $bankLedger ? (int) $bankLedger['id'] : 2;
        $fineLedgerId = $fineLedger ? (int) $fineLedger['id'] : 12;

        $isCash = strtolower($paymentType) === 'cash';
        $paymentLedgerId = $isCash ? $cashLedgerId : $bankLedgerId;

        $amount = round(max(0.0, $amount), 2);
        if ($amount <= 0) {
            throw new Exception('Voucher amount must be greater than zero');
        }

        $narration = 'Library late fine';
        if ($receiptNo !== '') {
            $narration .= ': ' . $receiptNo;
        }
        if ($studentId > 0) {
            $narration .= ' - Student ID: ' . $studentId;
        }

        return (int) $this->accountingService->createVoucher([
            'voucher_type' => 'Receipt',
            'date' => $receiptDate,
            'branch_id' => $branchId,
            'created_by' => $staffId,
            'reference_module' => 'library_fine',
            'reference_id' => $receiptId,
            'narration' => $narration,
            'payment_mode_id' => $paymentModeId,
            'entries' => [
                [
                    'ledger_id' => $paymentLedgerId,
                    'amount' => $amount,
                    'entry_type' => 'Dr',
                    'line_narration' => 'Fine received',
                ],
                [
                    'ledger_id' => $fineLedgerId,
                    'amount' => $amount,
                    'entry_type' => 'Cr',
                    'line_narration' => 'Library fine income',
                ],
            ],
        ]);
    }

    private function failure(string $message): array
    {
        return [
            'success' => false,
            'message' => $message,
            'data' => [],
        ];
    }
}

class FineNotFoundException extends RuntimeException
{
}

class FineAlreadyPaidException extends RuntimeException
{
}

class OverpaymentException extends RuntimeException
{
}
