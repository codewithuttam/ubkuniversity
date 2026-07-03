<?php
declare(strict_types=1);

require_once __DIR__ . '/../../accounts/AccountsControllerTestBase.php';

if (!function_exists('pushnotificationCommunicationNew')) {
    function pushnotificationCommunicationNew(string $title, string $message, string $token, string $type, int $branchID): void
    {
        $GLOBALS['principal_notifications'][] = compact('title', 'message', 'token', 'type', 'branchID');
    }
}

if (!function_exists('genratevsgraphApp')) {
    function genratevsgraphApp(array $rows, string $leftLabel, string $rightLabel): array
    {
        $callback = $GLOBALS['principal_graph_callback'] ?? null;
        if (is_callable($callback)) {
            return $callback($rows, $leftLabel, $rightLabel);
        }

        $labels = [];
        $left = [];
        $right = [];
        foreach ($rows as $row) {
            $labels[] = $row['month'] ?? '';
            $left[] = $row['issue_books'] ?? '0';
            $right[] = $row['return_books'] ?? '0';
        }

        return [
            'labels' => $labels,
            'datasets' => [
                ['label' => $leftLabel, 'data' => $left],
                ['label' => $rightLabel, 'data' => $right],
            ],
        ];
    }
}

final class PrincipalAppFakeJwt
{
    public function __construct(private array $options) {}

    public function DecodeToken($token)
    {
        if (!empty($this->options['jwtExceptionMessage'])) {
            throw new Exception((string) $this->options['jwtExceptionMessage']);
        }

        $callback = $this->options['jwtDecodeCallback'] ?? null;
        if (is_callable($callback)) {
            return $callback($token);
        }

        return $this->options['jwtData'] ?? ['role' => 'principal', 'ID' => 1, 'branchID' => 1, 'active_session' => 1];
    }

    public function GenerateToken(array $payload): string
    {
        $callback = $this->options['jwtGenerateCallback'] ?? null;
        if (is_callable($callback)) {
            return (string) $callback($payload);
        }

        $GLOBALS['principal_generated_tokens'][] = $payload;

        return (string) ($this->options['generatedToken'] ?? 'principal-generated-token');
    }
}

final class PrincipalAppFakeModel
{
    public array $calls = [];

    public function __construct(private array $options, private string $name) {}

    public function __call(string $method, array $arguments)
    {
        $this->calls[] = [$method, $arguments];

        $throwMap = $this->options[$this->name . '_throws'] ?? [];
        if (!empty($throwMap[$method])) {
            throw new Exception((string) $throwMap[$method]);
        }

        $callbacks = $this->options[$this->name . '_callbacks'] ?? [];
        if (isset($callbacks[$method]) && is_callable($callbacks[$method])) {
            return $callbacks[$method](...$arguments);
        }

        $sequenceKey = $this->name . '_sequence_' . $method;
        if (isset($this->options[$sequenceKey]) && is_array($this->options[$sequenceKey]) && $this->options[$sequenceKey] !== []) {
            return array_shift($this->options[$sequenceKey]);
        }

        $returnMap = $this->options[$this->name] ?? [];
        if (array_key_exists($method, $returnMap)) {
            return $returnMap[$method];
        }

        return $this->options['default_return'] ?? [];
    }
}

final class PrincipalMockFactory
{
    public static function register(array $options, AccountsFakeFormValidation $formValidation, AccountsFakeUpload $upload): void
    {
        $GLOBALS['ci_test_model_factory'] = function (string $name) use ($options) {
            return new PrincipalAppFakeModel($options, $name);
        };

        $GLOBALS['ci_test_library_factory'] = function (string $name) use ($options, $formValidation, $upload) {
            $lower = strtolower($name);

            return match ($lower) {
                'form_validation' => $formValidation,
                'upload' => $upload,
                default => new AccountsFakeService($options, $lower),
            };
        };

        $GLOBALS['ci_test_database_factory'] = function () use ($options) {
            return new AccountsFakeDb($options);
        };
    }
}
