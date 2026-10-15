<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Request status machine.
 *
 *   draft ──submit──> pending_approval ──approve (last level)──> approved ──issue──> issued ──revoke──> revoked
 *     ^                 │   │  └─approve (more levels)─> pending_approval (current_level + 1)
 *     │                 │   └─reject──> rejected
 *   returned <─return───┘
 *
 *   submit when the type needs no approval (or no levels are configured) -> approved
 *   cancel: draft | returned | approved -> cancelled
 *   update (edit data / refresh snapshot): draft | returned
 */
class CertificateWorkflow
{
    public const STATUSES = ['draft', 'pending_approval', 'returned', 'approved', 'rejected', 'issued', 'cancelled', 'revoked'];

    private const ALLOWED = [
        'update'  => ['draft', 'returned'],
        'submit'  => ['draft', 'returned'],
        'approve' => ['pending_approval'],
        'reject'  => ['pending_approval'],
        'return'  => ['pending_approval'],
        'issue'   => ['approved'],
        'cancel'  => ['draft', 'returned', 'approved'],
        'revoke'  => ['issued'],
    ];

    public static function can(string $status, string $action): bool
    {
        return in_array($status, self::ALLOWED[$action] ?? [], true);
    }

    public static function assert(string $status, string $action): void
    {
        if (!self::can($status, $action)) {
            throw new CertificateException(
                409,
                sprintf('Cannot %s a request in status "%s". Allowed from: %s.', $action, $status, implode(', ', self::ALLOWED[$action] ?? [])),
                'INVALID_STATUS_TRANSITION'
            );
        }
    }

    /**
     * Status after a successful submit.
     *
     * @return array{status:string,current_level:int,required_levels:int}
     */
    public static function afterSubmit(bool $requiresApproval, int $levelCount): array
    {
        if (!$requiresApproval || $levelCount === 0) {
            return ['status' => 'approved', 'current_level' => 0, 'required_levels' => 0];
        }

        return ['status' => 'pending_approval', 'current_level' => 1, 'required_levels' => $levelCount];
    }

    /**
     * Status after an approval at $level.
     *
     * @return array{status:string,current_level:int}
     */
    public static function afterApprove(int $level, int $requiredLevels): array
    {
        return $level >= $requiredLevels
            ? ['status' => 'approved', 'current_level' => $level]
            : ['status' => 'pending_approval', 'current_level' => $level + 1];
    }

    /**
     * Actions the UI may offer for a status (permission checks still apply).
     *
     * @return list<string>
     */
    public static function availableActions(string $status): array
    {
        $actions = [];
        foreach (self::ALLOWED as $action => $from) {
            if (in_array($status, $from, true)) {
                $actions[] = $action;
            }
        }

        return $actions;
    }
}
