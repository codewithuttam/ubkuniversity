<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityExamSupport.php';
require_once __DIR__ . '/UniversityExamMarksBuilder.php';

/**
 * Shared checks of the U5b exam services (on top of UniversityExamSupport).
 * Expects $this->model (UniversityExamMarksModel), $this->scopes,
 * $this->audit, $this->today and $this->now.
 */
trait UniversityExamMarksSupport
{
    use UniversityExamSupport;

    /** Paper of the session; 404 otherwise. */
    private function requirePaper(array $session, int $paperId): array
    {
        $paper = $paperId > 0 ? $this->model->paper((int) $session['id'], $paperId) : null;
        if ($paper === null) {
            throw UniversityException::notFound('Exam paper not found.');
        }

        return $paper;
    }

    private function reason(array $input, string $field = 'reason'): string
    {
        $errors = [];
        $reason = $this->text($input[$field] ?? null, 500, $field, $errors, true, 'Reason');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }

        return (string) $reason;
    }

    private function actorType(array $actor): string
    {
        return !empty($actor['is_admin']) ? 'admin' : 'staff';
    }

    /** Marks with up to 2 decimals, 0 to $max (a DECIMAL string). */
    private function marksValue($value, string $max, string $field, array &$errors, string $label = 'Marks'): ?string
    {
        $text = is_string($value) ? trim($value) : (is_int($value) || is_float($value) ? (string) $value : '');
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $text)) {
            $errors[$field] = $label . ' must be a number with up to 2 decimals.';

            return null;
        }
        $hundredths = UniversityExamMarksBuilder::toHundredths($text);
        if ($hundredths > UniversityExamMarksBuilder::toHundredths($max)) {
            $errors[$field] = $label . ' cannot be more than ' . $max . '.';

            return null;
        }

        return UniversityExamMarksBuilder::fromHundredths($hundredths);
    }

    /** One row of the insert-only change log (after a lock). */
    private function logChange(array $actor, int $sessionId, string $entity, int $entityId, ?int $formCourseId, string $field, $old, $new, string $reason): void
    {
        if ((string) $old === (string) $new) {
            return;
        }
        $this->model->logChange([
            'session_id' => $sessionId, 'entity' => $entity, 'entity_id' => $entityId, 'form_course_id' => $formCourseId, 'field' => $field,
            'old_value' => $old === null ? null : mb_substr((string) $old, 0, 60), 'new_value' => $new === null ? null : mb_substr((string) $new, 0, 60),
            'reason' => $reason, 'changed_by' => $actor['id'], 'changed_at' => ($this->now)(),
        ]);
    }

    /** Rebuilds marks rows and logs external / internal changes of rows that existed. */
    /** Marks behind published results change only through a result revision (U5c). */
    private function assertResultsOpen(array $formCourseIds, array $courseRegIds = []): void
    {
        $statuses = $this->model->resultBatchStatuses($formCourseIds, $courseRegIds);
        if (in_array('published', $statuses, true)) {
            throw UniversityException::conflict('The results of these marks are published; correct them through a result revision.', 'RESULTS_PUBLISHED');
        }
        if (in_array('in_approval', $statuses, true)) {
            throw UniversityException::conflict('The results of these marks are in approval for publication; have them returned first.', 'RESULTS_IN_APPROVAL');
        }
    }

    private function rebuildMarks(array $actor, array $formCourseIds, ?string $reason): void
    {
        foreach (UniversityExamMarksBuilder::rebuild($this->model, $formCourseIds) as $fc => $change) {
            if ($reason === null || $change['old'] === null) {
                continue;
            }
            foreach (['external_final', 'internal_marks', 'status'] as $field) {
                $this->logChange($actor, (int) $change['old']['session_id'], 'marks', (int) $change['old']['id'], $fc, $field, $change['old'][$field], $change['new'][$field], $reason);
            }
        }
    }

    /**
     * Uploaded file from the controller: {path, name, size}. Checks the size
     * and the leading bytes (PDF, JPEG, PNG) instead of trusting the browser.
     *
     * @param list<string> $types pdf | jpeg | png
     * @return array{content:string, name:string, mime:string}
     */
    private function uploadedFile(?array $file, array $types, int $maxBytes): array
    {
        $path = is_array($file) ? (string) ($file['path'] ?? '') : '';
        if ($path === '' || !is_file($path)) {
            throw UniversityException::validation(['file' => 'Attach the file.']);
        }
        $size = (int) filesize($path);
        if ($size <= 0 || $size > $maxBytes) {
            throw UniversityException::validation(['file' => 'The file must be between 1 byte and ' . intdiv($maxBytes, 1048576) . ' MB.']);
        }
        $content = (string) file_get_contents($path);
        $magic = ['pdf' => ['%PDF-', 'application/pdf'], 'jpeg' => ["\xFF\xD8\xFF", 'image/jpeg'], 'png' => ["\x89PNG\r\n\x1A\n", 'image/png']];
        foreach ($types as $type) {
            if (str_starts_with($content, $magic[$type][0])) {
                $name = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) ($file['name'] ?? 'file')));

                return ['content' => $content, 'name' => mb_substr($name !== '' ? $name : 'file', 0, 150), 'mime' => $magic[$type][1]];
            }
        }
        throw UniversityException::validation(['file' => 'The file must be ' . implode(' or ', array_map('strtoupper', $types)) . '.']);
    }

    private function vault(): UniversityExamVault
    {
        if ($this->vault === null) {
            throw UniversityException::conflict('The exam file store is not configured. Please contact support.', 'NOT_CONFIGURED');
        }

        return $this->vault;
    }

    /** Positive id from a JSON number or digit string. */
    private function idOf($value): ?int
    {
        return $this->positiveInt(is_int($value) ? $value : (is_string($value) ? $value : ''));
    }

    private static function csvLines(array $lines): string
    {
        return implode("\r\n", array_map(static fn (array $line) => implode(',', array_map(static function ($cell): string {
            $text = (string) $cell;
            if ($text !== '' && in_array($text[0], ['=', '+', '-', '@'], true) && !is_numeric($text)) {
                $text = "'" . $text;
            }

            return '"' . str_replace('"', '""', $text) . '"';
        }, $line)), $lines)) . "\r\n";
    }
}
