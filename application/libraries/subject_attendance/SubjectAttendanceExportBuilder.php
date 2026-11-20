<?php

defined('BASEPATH') || exit('No direct script access allowed');

/**
 * Turns a subject-wise attendance report (the same data the JSON endpoint
 * returns) into one printable table for SubjectAttendanceExportWriter.
 *
 * Output: {title, subtitle, columns, rows, highlight, legend, file_name}
 *   rows       list of cell lists, already in column order
 *   highlight  row indexes to shade (attendance shortage)
 */
class SubjectAttendanceExportBuilder
{
    public const REPORTS = [
        'summary', 'shortage', 'register', 'day', 'pending', 'semester', 'student', 'history', 'substitutes',
    ];

    /**
     * @param array<string,mixed> $data report data
     * @return array<string,mixed>
     */
    public function build(string $report, array $data): array
    {
        $method = 'build' . ucfirst($report);
        if (!in_array($report, self::REPORTS, true) || !method_exists($this, $method)) {
            throw new InvalidArgumentException('Unknown report ' . $report);
        }
        $table = $this->{$method}($data);
        $table['legend'] = $this->legend($data['statuses'] ?? []);
        $table['file_name'] = 'subject-attendance-' . $report . '-' . date('Ymd-His');

        return $table;
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function buildSummary(array $data): array
    {
        $columns = ['Sl', 'Roll No', 'Name', 'Adm No'];
        foreach ($data['subjects'] as $subject) {
            $columns[] = $subject['subject_name'] ?? ('Subject ' . $subject['subject_id']);
        }
        $columns[] = 'Overall';

        $rows = [];
        $highlight = [];
        foreach ($data['students'] as $index => $student) {
            $row = [$index + 1, $student['roll_no'], $student['full_name'], $student['admission_no']];
            foreach ($student['subjects'] as $subject) {
                $row[] = $this->fraction($subject);
            }
            $row[] = $this->fraction($student['overall']);
            if ($student['short_subjects'] > 0 || $student['overall']['is_short']) {
                $highlight[] = $index;
            }
            $rows[] = $row;
        }

        return [
            'title'     => 'Subject-wise Attendance Summary',
            'subtitle'  => $this->rangeText($data) . ' | Minimum ' . $this->number($data['min_percent']) . '%'
                . ' | attended/held (percent)',
            'columns'   => $columns,
            'rows'      => $rows,
            'highlight' => $highlight,
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function buildShortage(array $data): array
    {
        $rows = [];
        foreach ($data['rows'] as $index => $row) {
            $rows[] = [
                $index + 1, $row['roll_no'], $row['full_name'], $row['admission_no'], $row['subject_name'],
                $row['held'], $row['attended'], $this->percentText($row['percent']), $row['lectures_needed'],
            ];
        }

        return [
            'title'     => 'Attendance Shortage List (below ' . $this->number($data['min_percent']) . '%)',
            'subtitle'  => $this->rangeText($data) . ' | ' . $data['total_students'] . ' student(s)',
            'columns'   => ['Sl', 'Roll No', 'Name', 'Adm No', 'Subject', 'Held', 'Attended', '%', 'Lectures needed'],
            'rows'      => $rows,
            'highlight' => [],
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function buildRegister(array $data): array
    {
        $columns = ['Sl', 'Roll No', 'Name'];
        foreach ($data['lectures'] as $lecture) {
            $columns[] = date('d/m', strtotime($lecture['attendance_date']))
                . ' ' . substr((string) $lecture['time_from'], 0, 5)
                . ($lecture['lecture_type'] === 'extra' ? ' (X)' : '');
        }
        array_push($columns, 'Held', 'Attended', '%');

        $rows = [];
        foreach ($data['students'] as $index => $student) {
            $row = [$index + 1, $student['roll_no'], $student['full_name']];
            foreach ($student['statuses'] as $status) {
                $row[] = $status ?? '-';
            }
            array_push($row, $student['held'], $student['attended'], $this->percentText($student['percent']));
            $rows[] = $row;
        }

        return [
            'title'     => 'Subject Attendance Register',
            'subtitle'  => $this->rangeText($data) . ' | ' . count($data['lectures'])
                . ' lecture(s) | (X) = extra lecture',
            'columns'   => $columns,
            'rows'      => $rows,
            'highlight' => [],
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function buildDay(array $data): array
    {
        $columns = ['Sl', 'Roll No', 'Name'];
        foreach ($data['lectures'] as $lecture) {
            $columns[] = substr((string) $lecture['time_from'], 0, 5) . ' ' . ($lecture['subject_name'] ?? '')
                . ($lecture['is_marked'] ? '' : ' (not marked)');
        }
        array_push($columns, 'Held', 'Attended');

        $rows = [];
        foreach ($data['students'] as $index => $student) {
            $row = [$index + 1, $student['roll_no'], $student['full_name']];
            foreach ($student['statuses'] as $status) {
                $row[] = $status ?? '-';
            }
            array_push($row, $student['held'], $student['attended']);
            $rows[] = $row;
        }

        return [
            'title'     => 'Day-wise Lecture Attendance',
            'subtitle'  => date('d-m-Y (l)', strtotime($data['date']))
                . ($data['holiday'] !== null ? ' | Holiday: ' . $data['holiday']['title'] : ''),
            'columns'   => $columns,
            'rows'      => $rows,
            'highlight' => [],
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function buildPending(array $data): array
    {
        $rows = [];
        foreach ($data['lectures'] as $index => $lecture) {
            $substitute = $lecture['substitute']['teacher_name'] ?? '';
            $rows[] = [
                $index + 1,
                date('d-m-Y', strtotime($lecture['attendance_date'])),
                ucfirst((string) $lecture['day_name']),
                substr((string) $lecture['time_from'], 0, 5) . '-' . substr((string) $lecture['time_to'], 0, 5),
                $lecture['class_name'], $lecture['section_name'], $lecture['subject_name'],
                $lecture['teacher_name'], $substitute,
            ];
        }

        return [
            'title'     => 'Lectures Not Marked',
            'subtitle'  => date('d-m-Y', strtotime($data['from'])) . ' to ' . date('d-m-Y', strtotime($data['to']))
                . ' | ' . $data['total_pending'] . ' lecture(s)',
            'columns'   => ['Sl', 'Date', 'Day', 'Time', 'Class', 'Section', 'Subject', 'Teacher', 'Substitute'],
            'rows'      => $rows,
            'highlight' => [],
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function buildSemester(array $data): array
    {
        $columns = ['Sl', 'Roll No', 'Name'];
        foreach ($data['terms'] as $term) {
            foreach ($data['subjects'] as $subject) {
                $columns[] = $term['name'] . ' - ' . ($subject['subject_name'] ?? $subject['subject_id']);
            }
            $columns[] = $term['name'] . ' - Overall';
        }

        $rows = [];
        $highlight = [];
        foreach ($data['students'] as $index => $student) {
            $row = [$index + 1, $student['roll_no'], $student['full_name']];
            $short = false;
            foreach ($student['terms'] as $term) {
                foreach ($term['subjects'] as $subject) {
                    $row[] = $this->fraction($subject);
                }
                $row[] = $this->fraction($term['overall']);
                $short = $short || $term['short_subjects'] > 0;
            }
            if ($short) {
                $highlight[] = $index;
            }
            $rows[] = $row;
        }

        return [
            'title'     => 'Semester-wise Subject Attendance',
            'subtitle'  => 'Minimum ' . $this->number($data['min_percent']) . '% | attended/held (percent)',
            'columns'   => $columns,
            'rows'      => $rows,
            'highlight' => $highlight,
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function buildStudent(array $data): array
    {
        $rows = [];
        $highlight = [];
        foreach ($data['subjects'] as $index => $subject) {
            $rows[] = [
                $index + 1, $subject['subject_name'], $subject['held'], $subject['attended'], $subject['absent'],
                $this->percentText($subject['percent']), $this->statusText($subject),
            ];
            if ($subject['is_short']) {
                $highlight[] = $index;
            }
        }
        $overall = $data['overall'];
        $rows[] = [
            '', 'Overall', $overall['held'], $overall['attended'], $overall['absent'],
            $this->percentText($overall['percent']), $this->statusText($overall),
        ];
        $student = $data['student'];

        return [
            'title'     => 'Subject-wise Attendance - ' . $student['full_name'],
            'subtitle'  => trim(($student['class_name'] ?? '') . ' ' . ($student['section_name'] ?? ''))
                . ' | Roll ' . ($student['roll_no'] ?? '-') . ' | Adm ' . ($student['admission_no'] ?? '-')
                . ' | ' . $this->rangeText($data) . ' | Minimum ' . $this->number($data['min_percent']) . '%',
            'columns'   => ['Sl', 'Subject', 'Held', 'Attended', 'Absent', '%', 'Status'],
            'rows'      => $rows,
            'highlight' => $highlight,
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function buildHistory(array $data): array
    {
        $rows = [];
        foreach ($data['items'] as $index => $lecture) {
            $rows[] = [
                $index + 1, date('d-m-Y', strtotime($lecture['attendance_date'])),
                substr((string) $lecture['time_from'], 0, 5) . '-' . substr((string) $lecture['time_to'], 0, 5),
                $lecture['class_name'], $lecture['section_name'], $lecture['subject_name'],
                ucfirst((string) $lecture['lecture_type']), $lecture['teacher_name'],
                $lecture['present_count'] . '/' . $lecture['total_students'], $lecture['topic'],
            ];
        }

        return [
            'title'     => 'Marked Lectures',
            'subtitle'  => $this->rangeText($data) . ' | ' . count($rows) . ' lecture(s)',
            'columns'   => ['Sl', 'Date', 'Time', 'Class', 'Section', 'Subject', 'Type', 'Teacher', 'Present', 'Topic'],
            'rows'      => $rows,
            'highlight' => [],
        ];
    }

    /**
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    private function buildSubstitutes(array $data): array
    {
        $rows = [];
        foreach ($data['items'] as $index => $item) {
            $rows[] = [
                $index + 1, date('d-m-Y', strtotime($item['attendance_date'])),
                substr((string) $item['time_from'], 0, 5) . '-' . substr((string) $item['time_to'], 0, 5),
                $item['class_name'], $item['section_name'], $item['subject_name'],
                $item['original_teacher_name'], $item['substitute_teacher_name'], $item['reason'],
            ];
        }

        return [
            'title'     => 'Substitute Teachers',
            'subtitle'  => count($rows) . ' assignment(s)',
            'columns'   => ['Sl', 'Date', 'Time', 'Class', 'Section', 'Subject', 'Teacher', 'Substitute', 'Reason'],
            'rows'      => $rows,
            'highlight' => [],
        ];
    }

    // ------------------------------------------------------------------

    /**
     * @param array<string,mixed> $block held / attended / percent
     */
    private function fraction(array $block): string
    {
        if ((int) $block['held'] === 0) {
            return '-';
        }

        return $block['attended'] . '/' . $block['held'] . ' (' . $this->percentText($block['percent']) . ')';
    }

    /**
     * @param array<string,mixed> $block held / is_short
     */
    private function statusText(array $block): string
    {
        if ((int) $block['held'] === 0) {
            return '-';
        }

        return $block['is_short'] ? 'Short' : 'OK';
    }

    /**
     * @param mixed $percent
     */
    private function percentText($percent): string
    {
        return $percent === null ? '-' : $this->number((float) $percent) . '%';
    }

    /**
     * @param mixed $value
     */
    private function number($value): string
    {
        $text = number_format((float) $value, 2, '.', '');

        return rtrim(rtrim($text, '0'), '.');
    }

    /**
     * @param array<string,mixed> $data from / to / term
     */
    private function rangeText(array $data): string
    {
        if (!empty($data['term'])) {
            return $data['term']['name'] . ' (' . date('d-m-Y', strtotime($data['term']['start_date'])) . ' to '
                . date('d-m-Y', strtotime($data['term']['end_date'])) . ')';
        }
        if (empty($data['from']) || $data['from'] <= '2000-01-01') {
            return 'Whole session up to ' . date('d-m-Y', strtotime($data['to'] ?? 'today'));
        }

        return date('d-m-Y', strtotime($data['from'])) . ' to ' . date('d-m-Y', strtotime($data['to']));
    }

    /**
     * @param list<array{code:string,label:string}> $statuses
     */
    private function legend(array $statuses): string
    {
        $parts = [];
        foreach ($statuses as $status) {
            $parts[] = $status['code'] . ' = ' . $status['label'];
        }

        return $parts !== [] ? implode(', ', $parts) . ', - = not in lecture' : '';
    }
}
