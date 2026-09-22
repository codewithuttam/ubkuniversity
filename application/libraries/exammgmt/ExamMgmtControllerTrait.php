<?php
defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Shared plumbing for the api/exammgmt controllers: tenant identity from
 * the JWT (never from the request) and one consistent error mapping -
 * InvalidArgumentException from a service becomes 422 (404 when the
 * message says something was not found), anything else is logged and
 * becomes a generic 500.
 */
trait ExamMgmtControllerTrait
{
    /**
     * @return array{branch_id:int,user_id:string,active_session:int}
     */
    protected function tenant(): array
    {
        $jwtData = $this->requireJwtData();

        return [
            'branch_id' => (int) ($jwtData['role'] === 'school' ? $jwtData['ID'] : $jwtData['branchID']),
            'user_id' => (string) $jwtData['ID'],
            'active_session' => (int) ($jwtData['active_session'] ?? 0)
        ];
    }

    /**
     * @param callable():mixed $work
     */
    protected function respond(string $context, string $successMessage, callable $work): void
    {
        try {
            $data = $work();
        } catch (InvalidArgumentException $exception) {
            $status = str_ends_with($exception->getMessage(), 'not found.') ? 404 : 422;
            $this->response($status, $exception->getMessage(), null, [['field' => null, 'message' => $exception->getMessage()]]);
            return;
        } catch (Throwable $throwable) {
            $this->logApiError($context, uniqid('exm_', true), $throwable);
            $this->response(500, 'Internal error.', null, [['field' => null, 'message' => 'Internal error.']]);
            return;
        }

        $this->response(200, $successMessage, $data, []);
    }

    /**
     * @param array<int,array{field:string,message:string}> $errors
     */
    protected function rejectIfInvalid(array $errors): bool
    {
        if ($errors === []) {
            return false;
        }

        $this->response(422, 'Validation failed.', null, $errors);

        return true;
    }
}
