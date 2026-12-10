<?php
defined('BASEPATH') || exit('No direct script access allowed');

require_once APPPATH . 'libraries/university/UniversityFeeDemandService.php';
require_once APPPATH . 'libraries/university/UniversityFeeCollectionService.php';
require_once APPPATH . 'libraries/university/UniversityApiTrait.php';
require_once APPPATH . 'services/PaymentService.php';

/**
 * U7 student self-service (U7-Q9): the student's own fee account, what is payable now, and online payment with UFE orders.
 * Student login only (api_access: api/university/studentfees => student); the record is always the one of the token's student.
 * Routes: api/university/student-fees*. Docs: docs/api/university-module/student-finance.md. Needs tenant migration 20261210_021.
 */
class StudentFees extends MY_Controller
{
    use UniversityApiTrait;

    private const CONTEXT = 'university_student_fees';

    public function __construct()
    {
        parent::__construct();
        $this->load->model('UniversityFeeModel');
        $this->load->library('ActivityLog');
    }

    /** GET api/university/student-fees/account */
    public function account()
    {
        $this->handle('GET', function () {
            [$branchId, $academic] = $this->student();

            return (new UniversityFeeDemandService($this->UniversityFeeModel, null))->accountOf($branchId, $academic);
        }, 'My fee account.', self::CONTEXT);
    }

    /** GET api/university/student-fees/quote */
    public function quote()
    {
        $this->handle('GET', function () {
            [$branchId, $academic] = $this->student();

            return $this->collection()->quoteOf(['id' => (int) $academic['student_id'], 'branch_id' => $branchId, 'is_admin' => false, 'role' => 'student'], $academic, []);
        }, 'Payable now.', self::CONTEXT);
    }

    /** POST api/university/student-fees/pay {line_ids?, gateway, return_url, client?} */
    public function pay()
    {
        $this->handle('POST', function () {
            [$branchId, $academic] = $this->student();
            $payments = new PaymentService();

            return $this->collection()->startOnline($branchId, $academic, $this->body(), static function (string $orderId, string $amount, int $studentId, string $gateway, string $returnUrl, string $client) use ($payments, $branchId) {
                if ($gateway === 'sabpaisa') {
                    $fields = $payments->getGateway($branchId, 'sabpaisa')->checkoutFields($orderId, (int) round(((float) $amount) * 100));

                    return ['checkout_url' => null, 'sabpaisa' => $fields + ['callbackUrl' => $returnUrl]];
                }

                return $payments->createPayment($branchId, $gateway, ['order_id' => $orderId, 'amount' => $amount, 'customer_id' => 'ufe' . $branchId . 'x' . $studentId,
                    'return_url' => $returnUrl, 'app_client' => $client === 'app', 'udf3' => (string) $studentId]);
            });
        }, 'Payment started.', self::CONTEXT);
    }

    /** GET api/university/student-fees/orders/{order_id} */
    public function order(string $orderId)
    {
        $this->handle('GET', function () use ($orderId) {
            [$branchId, $academic] = $this->student();

            return $this->collection()->orderOf($branchId, (int) $academic['student_id'], $orderId);
        }, 'Payment order.', self::CONTEXT);
    }

    /** POST api/university/student-fees/orders/{order_id}/verify — asks the gateway and finalizes (same as the webhook). */
    public function verify(string $orderId)
    {
        $this->handle('POST', function () use ($orderId) {
            [$branchId, $academic] = $this->student();
            $order = $this->collection()->orderOf($branchId, (int) $academic['student_id'], $orderId);
            if ($order['status'] !== 'paid') {
                try {
                    (new PaymentService())->verifyAndFinalize($branchId, (int) $academic['student_id'], 'Student', $order['gateway'], $orderId);
                } catch (PaymentGatewayException $e) {
                    throw new UniversityException(409, $e->getMessage(), 'PAYMENT_NOT_VERIFIED');
                }
            }

            return $this->collection()->orderOf($branchId, (int) $academic['student_id'], $orderId);
        }, 'Payment order.', self::CONTEXT);
    }

    /** [branch id, the token student's university record]; students only. */
    private function student(): array
    {
        try {
            $jwt = (array) $this->getJwtData();
        } catch (Throwable $e) {
            throw new UniversityException(401, 'Unauthorized', 'UNAUTHORIZED');
        }
        $branchId = (int) ($jwt['branchID'] ?? 0);
        $studentId = (int) ($jwt['ID'] ?? 0);
        if (($jwt['role'] ?? '') !== 'student' || $branchId <= 0 || $studentId <= 0) {
            throw new UniversityException(403, 'Only a student login can use this.', 'FORBIDDEN');
        }
        if (!$this->UniversityFeeModel->isAvailable()) {
            throw new UniversityException(503, 'University fees are not available for this institution yet.', 'MODULE_NOT_INSTALLED');
        }
        $academic = $this->UniversityFeeModel->academicOfStudent($branchId, $studentId);
        if ($academic === null) {
            throw UniversityException::notFound('No university record for this student.');
        }

        return [$branchId, $academic];
    }

    private function collection(): UniversityFeeCollectionService
    {
        $this->load->library('AccountingService');

        return new UniversityFeeCollectionService($this->UniversityFeeModel, null, $this->auditCallback(), $this->voucherPoster());
    }
}
