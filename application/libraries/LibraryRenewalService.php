<?php
declare(strict_types=1);

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Reusable library book-renewal service.
 *
 * Validates and applies a single renewal against a book_issues row and
 * records it in library_book_renewals. Contains no HTTP concerns - callers
 * pass plain business data and receive a plain result array back.
 */
final class LibraryRenewalService
{
    public const STATUS_RENEWED = 'renewed';

    private const DEFAULT_MAXIMUM_RENEWAL = 2;
    private const DEFAULT_RENEWAL_DURATION = 7;
    private const DEFAULT_ALLOW_RENEWAL_WITH_FINE = false;
    private const DEFAULT_ALLOW_RENEWAL_IF_RESERVED = false;
    private const DEFAULT_ALLOW_RENEWAL_IF_OVERDUE = false;

    /** @var CI_Controller|null lazily resolved - untouched when every dependency is injected (e.g. in tests) */
    private $ci;
    /** @var CI_DB_query_builder|CI_DB_driver transaction control only - all reads/writes go through $renewalModel */
    private $db;
    private $renewalModel;

    public function __construct(array $params = [])
    {
        $this->db = $params['db'] ?? $this->ci()->db;
        $this->renewalModel = $params['renewalModel'] ?? $this->loadModel('LibraryRenewalModel');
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
     * Read-only eligibility check. Never mutates anything - safe to call to
     * decide whether to show a "renew" action in a client UI.
     */
    public function getRenewalInfo(int $bookIssueId, int $memberId, int $branchId): array
    {
        try {
            $issue = $this->loadIssueOrFail($bookIssueId, $memberId, $branchId);
            $settings = $this->resolveSettings($branchId);
            $failures = $this->collectValidationFailures($issue, $settings);
            $newDueDate = $this->calculateNewDueDate($issue, $settings);

            return [
                'success' => true,
                'message' => 'Renewal info',
                'data' => [
                    'can_renew' => empty($failures),
                    'reasons' => $failures,
                    'renewal_count' => (int) $issue['renewal_count'],
                    'maximum_renewal' => $settings['maximum_renewal'],
                    'old_due_date' => $issue['return_date'],
                    'prospective_new_due_date' => $newDueDate,
                    'renewal_duration' => $settings['renewal_duration'],
                ],
            ];
        } catch (Throwable $throwable) {
            $this->logUnexpected('getRenewalInfo', $throwable);

            return $this->failure($throwable->getMessage());
        }
    }

    /**
     * Renew one book issue: validate policy, push the due date out, and
     * record the renewal, all inside a single transaction.
     */
    public function renewBook(int $bookIssueId, int $memberId, int $branchId, int $staffId, string $newDate): array
    {
        $this->db->trans_start();

        try {
            $issue = $this->loadIssueOrFail($bookIssueId, $memberId, $branchId);
            $settings = $this->resolveSettings($branchId);
            $this->assertRenewalAllowed($issue, $settings);
            if (empty($newDate)) {
                $newDueDate = $this->calculateNewDueDate($issue, $settings);
            }else{
                $newDueDate = $newDate;
            }
               
            
            $newRenewalCount = (int) $issue['renewal_count'] + 1;

            if (!$this->renewalModel->updateIssueAfterRenewal($bookIssueId, $newDueDate, $newRenewalCount)) {
                throw new LibraryRenewalException('Unable to update book issue');
            }

            $historyId = $this->createRenewalHistory($issue, $settings, $newDueDate, $staffId);

            $this->db->trans_complete();

            if ($this->db->trans_status() === false) {
                throw new LibraryRenewalException('Renewal transaction failed');
            }

            return [
                'success' => true,
                'message' => 'Book renewed successfully',
                'data' => [
                    'book_issue_id' => $bookIssueId,
                    'renewal_no' => $newRenewalCount,
                    'renewal_count' => $newRenewalCount,
                    'old_due_date' => $issue['return_date'],
                    'new_due_date' => $newDueDate,
                    'renewal_history_id' => $historyId,
                ],
            ];
        } catch (Throwable $throwable) {
            $this->db->trans_rollback();
            $this->logUnexpected('renewBook', $throwable);

            return $this->failure($throwable->getMessage());
        }
    }

    private function loadIssueOrFail(int $bookIssueId, int $memberId, int $branchId): array
    {
        $issue = $this->renewalModel->findActiveIssueForMember($bookIssueId, $memberId, $branchId);

        if ($issue === null) {
            throw new LibraryRenewalException('Book issue not found or already returned');
        }

        return $issue;
    }

    /**
     * Public so report code can resolve a branch's renewal policy once per
     * request instead of re-deriving it from raw settings rows.
     */
    public function resolveSettings(int $branchId): array
    {
        $row = $this->renewalModel->getSettings($branchId) ?? $this->renewalModel->getGlobalSettings();

        return [
            'maximum_renewal' => (int) ($row['maximum_renewal'] ?? self::DEFAULT_MAXIMUM_RENEWAL),
            'renewal_duration' => (int) ($row['renewal_duration'] ?? self::DEFAULT_RENEWAL_DURATION),
            'allow_renewal_with_fine' => (bool) ($row['allow_renewal_with_fine'] ?? self::DEFAULT_ALLOW_RENEWAL_WITH_FINE),
            'allow_renewal_if_reserved' => (bool) ($row['allow_renewal_if_reserved'] ?? self::DEFAULT_ALLOW_RENEWAL_IF_RESERVED),
            'allow_renewal_if_overdue' => (bool) ($row['allow_renewal_if_overdue'] ?? self::DEFAULT_ALLOW_RENEWAL_IF_OVERDUE),
        ];
    }

    /**
     * Every policy rule, in check order. Both the aggregating (info) and
     * fail-fast (renew) paths run this exact same list, so a rule only
     * ever needs to be written once.
     *
     * @return callable[] each shaped as (array $issue, array $settings): ?string
     */
    private function validators(): array
    {
        return [
            [$this, 'validateRenewalLimit'],
            [$this, 'validateFinePolicy'],
            [$this, 'validateOverduePolicy'],
            [$this, 'validateReservationPolicy'],
        ];
    }

    /**
     * Public so report code can reuse the exact same eligibility rules
     * (e.g. per-row "why can't this be renewed" columns) without
     * re-implementing them.
     *
     * @return string[] every failing validation message, for display.
     */
    public function collectValidationFailures(array $issue, array $settings): array
    {
        $failures = [];

        foreach ($this->validators() as $validator) {
            $message = $validator($issue, $settings);
            if ($message !== null) {
                $failures[] = $message;
            }
        }

        return $failures;
    }

    private function assertRenewalAllowed(array $issue, array $settings): void
    {
        foreach ($this->validators() as $validator) {
            $message = $validator($issue, $settings);
            if ($message !== null) {
                throw new LibraryRenewalException($message);
            }
        }
    }

    private function validateRenewalLimit(array $issue, array $settings): ?string
    {
        if ((int) $issue['renewal_count'] >= $settings['maximum_renewal']) {
            return 'Maximum renewal limit reached';
        }

        return null;
    }

    private function validateFinePolicy(array $issue, array $settings): ?string
    {
        $hasUnpaidFine = $this->renewalModel->hasUnpaidFine((int) $issue['id'], (int) $issue['fk_branchID']);

        if ($hasUnpaidFine && !$settings['allow_renewal_with_fine']) {
            return 'Renewal not allowed while a fine is outstanding';
        }

        return null;
    }

    private function validateOverduePolicy(array $issue, array $settings): ?string
    {
        if ($this->isOverdue($issue) && !$settings['allow_renewal_if_overdue']) {
            return 'Renewal not allowed for an overdue book';
        }

        return null;
    }

    private function validateReservationPolicy(array $issue, array $settings): ?string
    {
        $isReserved = $this->renewalModel->isBookReserved((int) $issue['book_id'], (int) $issue['fk_branchID']);

        if ($isReserved && !$settings['allow_renewal_if_reserved']) {
            return 'Renewal not allowed - book is reserved by another member';
        }

        return null;
    }

    private function isOverdue(array $issue): bool
    {
        return strtotime((string) $issue['return_date']) < strtotime(date('Y-m-d'));
    }

    /**
     * Normal book: current due date + renewal duration.
     * Overdue book: today + renewal duration (never extends further into the past).
     */
    private function calculateNewDueDate(array $issue, array $settings): string
    {
        $dueTimestamp = strtotime((string) $issue['return_date']);
        $todayTimestamp = strtotime(date('Y-m-d'));
        $baseTimestamp = max($dueTimestamp, $todayTimestamp);

        return date('Y-m-d', strtotime('+' . $settings['renewal_duration'] . ' day', $baseTimestamp));
    }

    private function createRenewalHistory(array $issue, array $settings, string $newDueDate, int $staffId): int
    {
        return $this->renewalModel->insertRenewalHistory([
            'book_issue_id' => (int) $issue['id'],
            'book_id' => (int) $issue['book_id'],
            'member_id' => (int) $issue['member_id'],
            'renewal_no' => (int) $issue['renewal_count'] + 1,
            'old_due_date' => $issue['return_date'],
            'new_due_date' => $newDueDate,
            'renewal_duration' => $settings['renewal_duration'],
            'renewed_by' => $staffId,
            'status' => self::STATUS_RENEWED,
        ]);
    }

    private function logUnexpected(string $method, Throwable $throwable): void
    {
        if ($throwable instanceof LibraryRenewalException) {
            return;
        }

        log_message('error', 'LibraryRenewalService::' . $method . ' error: ' . $throwable->getMessage());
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

class LibraryRenewalException extends RuntimeException
{
}
