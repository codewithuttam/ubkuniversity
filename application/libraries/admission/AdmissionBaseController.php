<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/AdmissionException.php';

/**
 * Shared plumbing for the admin (JWT) admission controllers: branch/user
 * from the token, the admin-only check (D8: only the admin login - role
 * "school" - may change anything; staff are view-only), and one place that
 * turns exceptions into the standard {Status, data, msg} response.
 */
abstract class AdmissionBaseController extends MY_Controller
{
    /** @return array{branch_id:int, user_id:int, is_admin:bool} */
    protected function actor(): array
    {
        $jwtData = $this->requireJwtData();
        $branchID = (int) ($jwtData['branchID'] ?? 0);
        if ($branchID <= 0) {
            $this->response(401, 'Unauthorized');
        }
        return [
            'branch_id' => $branchID,
            'user_id' => (int) ($jwtData['ID'] ?? 0),
            'is_admin' => ($jwtData['role'] ?? '') === 'school',
        ];
    }

    /** Second check behind the api_access.php admin-only rule. */
    protected function adminActor(): array
    {
        $actor = $this->actor();
        if (!$actor['is_admin']) {
            $this->response(403, 'Only admin can make this change', []);
        }
        return $actor;
    }

    protected function run(callable $action): void
    {
        try {
            [$message, $data] = $action();
            $this->response(200, $message, $data);
        } catch (AdmissionValidationException $exception) {
            // Defined in AdmissionApplicationService.php (per-field errors).
            $this->response(400, $exception->getMessage(), ['errors' => $exception->getErrors()]);
        } catch (AdmissionException $exception) {
            $this->response($exception->getHttpCode(), $exception->getMessage(), []);
        } catch (Throwable $throwable) {
            log_message('error', static::class . ' Error: ' . $throwable->getMessage() . ' @ ' . $throwable->getFile() . ':' . $throwable->getLine());
            $this->response(500, PLEASE_TRY_AGAIN, []);
        }
    }
}
