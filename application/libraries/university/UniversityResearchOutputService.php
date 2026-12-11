<?php
declare(strict_types=1);

defined('BASEPATH') || exit('No direct script access allowed');

require_once __DIR__ . '/UniversityResearchSupport.php';

/**
 * Publications on top of the U11a output register (M13-Q10). U11a's tables
 * are not altered; M13 adds side tables.
 *
 * - IDs: Scopus EID, WoS accession, PubMed ID, UGC-CARE group, quartile,
 *   citations with their date (research cell, or an author of the output).
 * - Student authors: an external author row (by author order) is a student.
 * - Links from an output to the projects, IPR and consultancy it acknowledges.
 * - Research-cell verification of submitted outputs (as the IQAC does in U11a).
 * - CSV import (Scopus / WoS export): rows matched by DOI update IDs and
 *   citations; new rows become draft journal papers for the staff authors
 *   found by name, to confirm in U11a; rows without a DOI, year or a staff
 *   author are skipped. Nothing counts until verified.
 */
class UniversityResearchOutputService
{
    use UniversityFacultySupport;
    use UniversityResearchSupport;

    private const MAX_ROWS = 2000;

    private $model;
    private ?UniversityScopeService $scopes;
    private $audit;
    private $today;
    private $now;

    public function __construct($model, ?UniversityScopeService $scopes, ?callable $audit = null, ?callable $today = null, ?callable $now = null)
    {
        $this->model = $model;
        $this->scopes = $scopes;
        $this->audit = $audit;
        $this->today = $today ?? static fn (): string => date('Y-m-d');
        $this->now = $now ?? static fn (): string => date('Y-m-d H:i:s');
        $this->auditModule = 'UniversityResearch';
    }

    /** Filters: status, output_kind, staff_id, from, to. Research cell sees all; others the outputs they author. */
    public function outputs(array $actor, array $filters = []): array
    {
        $this->assertRshReady($actor);
        $f = [];
        foreach (['status', 'output_kind'] as $k) {
            if (is_string($filters[$k] ?? null) && $filters[$k] !== '') {
                $f[$k] = $filters[$k];
            }
        }
        foreach (['from', 'to'] as $k) {
            if (is_string($filters[$k] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $filters[$k])) {
                $f[$k] = $filters[$k];
            }
        }
        if (!$this->isCell($actor)) {
            if (!empty($actor['is_admin'])) {
                return [];
            }
            $f['staff_id'] = (int) $actor['id'];
        } elseif (($s = self::id($filters['staff_id'] ?? null)) !== null) {
            $f['staff_id'] = $s;
        }
        $rows = $this->model->outputs($actor['branch_id'], $f);

        return $this->present($rows);
    }

    public function output(array $actor, int $id): array
    {
        $this->assertRshReady($actor);

        return $this->present([$this->requireOutput($actor, $id)])[0];
    }

    /** {scopus_eid?, wos_id?, pubmed_id?, care_group?, quartile?, citations?, citations_as_of?} Research cell or an author. */
    public function saveIds(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $o = $this->requireOutput($actor, $id);
        $this->assertAuthorOrCell($actor, $id);
        $old = $this->model->row(UniversityResearchModel::OUTPUT_IDS, ['output_id' => $id]);
        $errors = [];
        $pick = static fn (string $k) => array_key_exists($k, $input) ? $input[$k] : ($old[$k] ?? null);
        $row = ['scopus_eid' => $this->text($pick('scopus_eid'), 40, 'scopus_eid', $errors, false, 'Scopus EID'), 'wos_id' => $this->text($pick('wos_id'), 40, 'wos_id', $errors, false, 'WoS ID'),
            'pubmed_id' => $this->text($pick('pubmed_id'), 20, 'pubmed_id', $errors, false, 'PubMed ID'),
            'care_group' => $pick('care_group') === null ? null : $this->choice($pick('care_group'), ['I', 'II'], 'care_group', $errors, null, 'UGC-CARE group'),
            'quartile' => $pick('quartile') === null ? null : $this->choice($pick('quartile'), ['Q1', 'Q2', 'Q3', 'Q4'], 'quartile', $errors, null, 'Quartile'),
            'citations' => $pick('citations') === null || $pick('citations') === '' ? null : $this->intIn($pick('citations'), 0, 1000000, 'citations', $errors, 'Citations'),
            'citations_as_of' => $this->date($pick('citations_as_of') ?? ($pick('citations') !== null && $pick('citations') !== '' ? ($this->today)() : null), 'citations_as_of', $errors, false, 'Citations as of')];
        if ($row['scopus_eid'] !== null && !preg_match('/^2-s2\.0-\d{6,15}$/', $row['scopus_eid'])) {
            $errors['scopus_eid'] = 'Scopus EID: 2-s2.0-<digits>.';
        }
        if ($row['pubmed_id'] !== null && !ctype_digit($row['pubmed_id'])) {
            $errors['pubmed_id'] = 'PubMed ID: digits.';
        }
        foreach (['scopus_eid', 'wos_id'] as $k) {
            if ($row[$k] !== null && ($dup = $this->model->row(UniversityResearchModel::OUTPUT_IDS, [$k => $row[$k]])) !== null && (int) $dup['output_id'] !== $id) {
                $errors[$k] = 'Another output has this ID (output ' . $dup['output_id'] . ').';
            }
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $this->model->transaction(function () use ($actor, $id, $row, $old, $o) {
            $this->model->lockRshSettings($actor['branch_id']);
            if ($old === null) {
                $this->model->insert(UniversityResearchModel::OUTPUT_IDS, $row + ['output_id' => $id, 'updated_by' => (int) $actor['id']]);
            } else {
                $this->model->update(UniversityResearchModel::OUTPUT_IDS, ['output_id' => $id], $row + ['updated_by' => (int) $actor['id']]);
            }
            if (in_array($o['status'], ['draft', 'rejected'], true)) {
                $flags = [];
                if ($row['scopus_eid'] !== null) {
                    $flags['is_scopus'] = 1;
                }
                if ($row['wos_id'] !== null) {
                    $flags['is_wos'] = 1;
                }
                if ($row['care_group'] !== null) {
                    $flags['is_ugc_care'] = 1;
                }
                if ($flags !== []) {
                    $this->model->update(UniversityResearchModel::OUTPUTS, ['id' => $id], $flags);
                }
            }
        });
        $this->log($actor, $old === null ? 'CREATE' : 'UPDATE', $id, $old ?? [], $row, 'Output IDs saved');

        return $this->output($actor, $id);
    }

    /** {author_order, student_id} marks an external author as a student; {author_order, remove: true} clears it. Research cell or an author. */
    public function studentAuthor(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $this->requireOutput($actor, $id);
        $this->assertAuthorOrCell($actor, $id);
        $errors = [];
        $order = $this->intIn($input['author_order'] ?? null, 1, 255, 'author_order', $errors, 'Author order');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $author = null;
        foreach ($this->model->authorsOf([$id])[$id] ?? [] as $a) {
            if ((int) $a['author_order'] === $order) {
                $author = $a;
            }
        }
        if ($author === null || $author['staff_id'] !== null) {
            throw UniversityException::validation(['author_order' => 'Choose an external author of this output (a student is entered by name in U11a first).']);
        }
        if (!empty($input['remove'])) {
            $this->model->delete(UniversityResearchModel::AUTHOR_STUDENTS, ['output_id' => $id, 'author_order' => $order]);
        } else {
            $sid = self::id($input['student_id'] ?? null);
            if ($sid === null || $this->model->student($sid) === null) {
                throw UniversityException::validation(['student_id' => 'Choose a student.']);
            }
            if (($dup = $this->model->row(UniversityResearchModel::AUTHOR_STUDENTS, ['output_id' => $id, 'student_id' => $sid])) !== null && (int) $dup['author_order'] !== $order) {
                throw UniversityException::validation(['student_id' => 'This student is author ' . $dup['author_order'] . ' already.']);
            }
            $this->model->db->query('INSERT INTO ' . UniversityResearchModel::AUTHOR_STUDENTS . ' (output_id, author_order, student_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE student_id = VALUES(student_id)',
                [$id, $order, $sid]);
        }
        $this->log($actor, 'UPDATE', $id, [], ['author_order' => $order, 'student_id' => $input['student_id'] ?? null, 'remove' => !empty($input['remove'])], 'Student author saved');

        return $this->output($actor, $id);
    }

    /** {project_id | ipr_id | consultancy_id, remove?} Research cell or an author. Links M13 keeps itself cannot be removed. */
    public function link(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $this->requireOutput($actor, $id);
        $this->assertAuthorOrCell($actor, $id);
        $b = $actor['branch_id'];
        $col = null;
        $target = null;
        foreach (['project_id' => fn ($v) => $this->model->finProject($b, $v), 'ipr_id' => fn ($v) => $this->model->row(UniversityResearchModel::IPRS, ['id' => $v, 'fk_branchID' => $b]),
            'consultancy_id' => fn ($v) => $this->model->row(UniversityResearchModel::CONSULTANCIES, ['id' => $v, 'fk_branchID' => $b])] as $k => $find) {
            if (($input[$k] ?? null) !== null && $input[$k] !== '') {
                $col = $k;
                $target = ($v = self::id($input[$k])) === null ? null : $find($v);
                $value = $v;
            }
        }
        if ($col === null || $target === null) {
            throw UniversityException::validation(['project_id' => 'Name one project, IPR or consultancy that exists.']);
        }
        $existing = $this->model->row(UniversityResearchModel::OUTPUT_LINKS, ['output_id' => $id, $col => $value]);
        if (!empty($input['remove'])) {
            if ($existing !== null && (int) $existing['is_generated'] === 1) {
                throw UniversityException::conflict('M13 keeps this link itself.', 'GENERATED_LINK');
            }
            $this->model->delete(UniversityResearchModel::OUTPUT_LINKS, ['output_id' => $id, $col => $value, 'is_generated' => 0]);
        } elseif ($existing === null) {
            $this->model->insert(UniversityResearchModel::OUTPUT_LINKS, ['output_id' => $id, $col => $value, 'is_generated' => 0, 'created_by' => (int) $actor['id']]);
        }
        $this->log($actor, 'UPDATE', $id, [], [$col => $value, 'remove' => !empty($input['remove'])], 'Output link saved');

        return $this->output($actor, $id);
    }

    /** Research cell. {decision: verified | rejected, remarks?} on a submitted output; never one's own. */
    public function verify(array $actor, int $id, array $input): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $o = $this->requireOutput($actor, $id);
        $errors = [];
        $decision = $this->choice($input['decision'] ?? null, ['verified', 'rejected'], 'decision', $errors, null, 'Decision');
        $remarks = $this->text($input['remarks'] ?? null, 500, 'remarks', $errors, $decision === 'rejected', 'Remarks');
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        if ($o['status'] !== 'submitted') {
            throw UniversityException::conflict('Only a submitted output can be verified or rejected.', 'INVALID_STATUS');
        }
        if (empty($actor['is_admin']) && $this->model->count(UniversityResearchModel::AUTHORS, ['output_id' => $id, 'staff_id' => (int) $actor['id']]) > 0) {
            throw new UniversityException(403, 'You cannot verify your own research output.', 'OWN_OUTPUT');
        }
        $now = ($this->now)();
        $this->model->transaction(function () use ($actor, $id, $decision, $remarks, $now) {
            $this->model->update(UniversityResearchModel::OUTPUTS, ['id' => $id], ['status' => $decision, 'verified_by' => (int) $actor['id'], 'verified_at' => $now, 'verify_remarks' => $remarks]);
            if ($decision === 'verified') {
                $this->model->db->query('INSERT INTO ' . UniversityResearchModel::OUTPUT_IDS . ' (output_id, research_verified_by, research_verified_at, updated_by) VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE research_verified_by = VALUES(research_verified_by), research_verified_at = VALUES(research_verified_at)', [$id, (int) $actor['id'], $now, (int) $actor['id']]);
            }
        });
        $this->log($actor, 'UPDATE', $id, ['status' => 'submitted'], ['status' => $decision, 'remarks' => $remarks], 'Research output ' . $decision . ' by the research cell');

        return $this->output($actor, $id);
    }

    /** Research cell. multipart {source: scopus | wos | generic} + CSV file (Scopus / WoS export with a DOI column). */
    public function import(array $actor, array $input, ?array $file): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);
        $b = $actor['branch_id'];
        $errors = [];
        $source = $this->choice($input['source'] ?? null, ['scopus', 'wos', 'generic'], 'source', $errors, 'generic', 'Source');
        $path = is_array($file) ? (string) ($file['path'] ?? '') : '';
        if ($path === '' || !is_file($path) || filesize($path) > 20971520) {
            $errors['file'] = 'Attach the CSV export (up to 20 MB).';
        }
        if ($errors !== []) {
            throw UniversityException::validation($errors);
        }
        $rows = $this->readCsv($path);
        if ($rows === null) {
            throw UniversityException::validation(['file' => 'The file is not a CSV with a header row and a DOI column.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            throw UniversityException::validation(['file' => 'Import up to ' . self::MAX_ROWS . ' rows at a time.']);
        }
        $staff = $this->model->db->select('id, name, surname')->where('fk_branchID', $b)->get('staff')->result_array();
        $today = ($this->today)();
        $result = $this->model->transaction(function () use ($actor, $b, $source, $file, $rows, $staff, $today) {
            $this->model->lockRshSettings($b);
            $importId = $this->model->insert(UniversityResearchModel::IMPORTS, ['fk_branchID' => $b, 'source' => $source, 'file_name' => mb_substr(basename((string) ($file['name'] ?? 'import.csv')), 0, 200),
                'rows_total' => count($rows), 'created_by' => (int) $actor['id']]);
            $counts = ['updated' => 0, 'created' => 0, 'skipped' => 0, 'error' => 0];
            foreach ($rows as $n => $r) {
                [$outcome, $outputId, $message, $doi, $title] = $this->importRow($actor, $r, $staff, $today);
                $counts[$outcome]++;
                $this->model->insert(UniversityResearchModel::IMPORT_ROWS, ['import_id' => $importId, 'row_no' => $n + 2, 'doi' => $doi === null ? null : mb_substr($doi, 0, 150),
                    'title' => $title === null ? null : mb_substr($title, 0, 500), 'outcome' => $outcome, 'output_id' => $outputId, 'message' => $message === null ? null : mb_substr($message, 0, 300)]);
            }
            $this->model->update(UniversityResearchModel::IMPORTS, ['id' => $importId], ['updated_rows' => $counts['updated'], 'created_rows' => $counts['created'],
                'skipped_rows' => $counts['skipped'] + $counts['error']]);

            return ['import_id' => $importId] + $counts;
        });
        $this->log($actor, 'CREATE', $result['import_id'], [], $result, 'Publications imported');

        return $result + ['rows' => array_map(static fn ($x) => ['row_no' => (int) $x['row_no'], 'doi' => $x['doi'], 'title' => $x['title'], 'outcome' => $x['outcome'],
            'output_id' => $x['output_id'] === null ? null : (int) $x['output_id'], 'message' => $x['message']],
            $this->model->rows(UniversityResearchModel::IMPORT_ROWS, ['import_id' => $result['import_id']], 'row_no ASC'))];
    }

    public function imports(array $actor): array
    {
        $this->assertRshReady($actor);
        $this->assertCell($actor);

        return array_map(static fn ($i) => ['id' => (int) $i['id'], 'source' => $i['source'], 'file_name' => $i['file_name'], 'rows_total' => (int) $i['rows_total'],
            'updated_rows' => (int) $i['updated_rows'], 'created_rows' => (int) $i['created_rows'], 'skipped_rows' => (int) $i['skipped_rows'], 'created_at' => $i['created_at']],
            $this->model->rows(UniversityResearchModel::IMPORTS, ['fk_branchID' => $actor['branch_id']], 'id DESC'));
    }

    /** @return array{0:string, 1:?int, 2:?string, 3:?string, 4:?string} outcome, output id, message, doi, title */
    private function importRow(array $actor, array $r, array $staff, string $today): array
    {
        $doi = self::cell($r, ['doi', 'di']);
        $title = self::cell($r, ['title', 'article title', 'ti', 'document title']);
        if ($doi === null) {
            return ['skipped', null, 'No DOI.', null, $title];
        }
        $doi = strtolower(preg_replace('#^https?://(dx\.)?doi\.org/#i', '', $doi));
        if (!preg_match('#^10\.\d{4,9}/\S+$#', $doi)) {
            return ['error', null, 'The DOI is not valid.', $doi, $title];
        }
        $ids = ['scopus_eid' => self::cell($r, ['eid']), 'wos_id' => self::cell($r, ['ut (unique wos id)', 'ut', 'accession number']), 'pubmed_id' => self::cell($r, ['pubmed id', 'pm', 'pmid'])];
        $cites = self::cell($r, ['cited by', 'times cited, all databases', 'times cited, wos core', 'tc', 'z9', 'citations']);
        $ids = array_filter($ids, static fn ($v) => $v !== null && $v !== '');
        if (isset($ids['scopus_eid']) && !preg_match('/^2-s2\.0-\d{6,15}$/', $ids['scopus_eid'])) {
            unset($ids['scopus_eid']);
        }
        if (isset($ids['pubmed_id']) && !ctype_digit($ids['pubmed_id'])) {
            unset($ids['pubmed_id']);
        }
        if ($cites !== null && ctype_digit($cites)) {
            $ids['citations'] = (int) $cites;
            $ids['citations_as_of'] = $today;
        }
        $existing = $this->model->outputByDoi($actor['branch_id'], $doi);
        if ($existing !== null) {
            $this->upsertIds($actor, (int) $existing['id'], $ids);

            return ['updated', (int) $existing['id'], null, $doi, $title];
        }
        $year = self::cell($r, ['year', 'py', 'publication year']);
        if ($title === null || $year === null || !preg_match('/^(19|20)\d{2}$/', $year)) {
            return ['skipped', null, 'Title or year missing.', $doi, $title];
        }
        $date = min($year . '-01-01', $today);
        $authorsText = self::cell($r, ['authors', 'au', 'author full names', 'af']) ?? '';
        $names = array_values(array_filter(array_map('trim', preg_split(str_contains($authorsText, ';') ? '/;/' : '/,/', $authorsText))));
        $authors = [];
        $found = [];
        foreach (array_slice($names, 0, 50) as $n => $name) {
            $sid = self::matchStaff($name, $staff);
            if ($sid !== null && !isset($found[$sid])) {
                $found[$sid] = true;
                $authors[] = ['staff_id' => $sid, 'external_name' => null, 'author_order' => $n + 1, 'author_role' => $n === 0 ? 'first' : 'co'];
            } else {
                $authors[] = ['staff_id' => null, 'external_name' => mb_substr($name, 0, 200), 'author_order' => $n + 1, 'author_role' => $n === 0 ? 'first' : 'co'];
            }
        }
        if ($found === []) {
            return ['skipped', null, 'No staff author matched by name.', $doi, $title];
        }
        $venue = self::cell($r, ['source title', 'so', 'journal', 'publication name']);
        $issn = self::cell($r, ['issn', 'sn']);
        $outputId = $this->model->insert(UniversityResearchModel::OUTPUTS, ['fk_branchID' => $actor['branch_id'], 'output_kind' => 'journal_paper', 'title' => mb_substr($title, 0, 500),
            'venue' => $venue === null ? null : mb_substr($venue, 0, 300), 'published_on' => $date, 'doi' => mb_substr($doi, 0, 150), 'issn' => $issn === null ? null : mb_substr($issn, 0, 20),
            'is_scopus' => isset($ids['scopus_eid']) ? 1 : 0, 'is_wos' => isset($ids['wos_id']) ? 1 : 0, 'status' => 'draft', 'created_by' => (int) $actor['id']]);
        $this->model->replaceAuthors($outputId, $authors);
        $this->upsertIds($actor, $outputId, $ids);

        return ['created', $outputId, count($found) . ' staff author(s) to confirm.', $doi, $title];
    }

    private function upsertIds(array $actor, int $outputId, array $ids): void
    {
        foreach (['scopus_eid', 'wos_id'] as $k) {
            if (isset($ids[$k]) && ($dup = $this->model->row(UniversityResearchModel::OUTPUT_IDS, [$k => $ids[$k]])) !== null && (int) $dup['output_id'] !== $outputId) {
                unset($ids[$k]);
            }
        }
        if ($ids === []) {
            return;
        }
        if ($this->model->row(UniversityResearchModel::OUTPUT_IDS, ['output_id' => $outputId]) === null) {
            $this->model->insert(UniversityResearchModel::OUTPUT_IDS, $ids + ['output_id' => $outputId, 'updated_by' => (int) $actor['id']]);
        } else {
            $this->model->update(UniversityResearchModel::OUTPUT_IDS, ['output_id' => $outputId], $ids + ['updated_by' => (int) $actor['id']]);
        }
    }

    /** "Rao M.", "Rao, Meera", "Meera Rao", "Rao, M" -> a staff member whose surname is a word of the name and whose first name starts with one of the other words' initials. */
    private static function matchStaff(string $name, array $staff): ?int
    {
        $words = array_values(array_filter(preg_split('/[\s,.]+/', mb_strtolower($name))));
        if (count($words) < 2) {
            return null;
        }
        $hits = [];
        foreach ($staff as $s) {
            $surname = mb_strtolower(trim((string) $s['surname']));
            $first = mb_strtolower(trim((string) $s['name']));
            if ($surname === '' || $first === '' || !in_array($surname, $words, true)) {
                continue;
            }
            foreach ($words as $w) {
                if ($w !== $surname && mb_substr($w, 0, 1) === mb_substr($first, 0, 1) && (mb_strlen($w) === 1 || $w === $first)) {
                    $hits[(int) $s['id']] = true;
                }
            }
        }

        return count($hits) === 1 ? (int) array_key_first($hits) : null;
    }

    /** @return ?list<array<string,string>> rows keyed by lower-case header */
    private function readCsv(string $path): ?array
    {
        $fh = fopen($path, 'rb');
        if ($fh === false) {
            return null;
        }
        $first = fgets($fh);
        if ($first === false) {
            fclose($fh);

            return null;
        }
        $first = preg_replace('/^\xEF\xBB\xBF/', '', $first);
        $delimiter = substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',';
        $header = array_map(static fn ($h) => mb_strtolower(trim((string) $h)), str_getcsv(rtrim($first, "\r\n"), $delimiter));
        if (!in_array('doi', $header, true) && !in_array('di', $header, true)) {
            fclose($fh);

            return null;
        }
        $rows = [];
        while (($cells = fgetcsv($fh, 0, $delimiter)) !== false) {
            if ($cells === [null] || count(array_filter($cells, static fn ($c) => trim((string) $c) !== '')) === 0) {
                continue;
            }
            $row = [];
            foreach ($header as $i => $h) {
                $row[$h] = trim((string) ($cells[$i] ?? ''));
            }
            $rows[] = $row;
            if (count($rows) > self::MAX_ROWS) {
                break;
            }
        }
        fclose($fh);

        return $rows;
    }

    private static function cell(array $row, array $names): ?string
    {
        foreach ($names as $n) {
            if (isset($row[$n]) && $row[$n] !== '') {
                return $row[$n];
            }
        }

        return null;
    }

    private function requireOutput(array $actor, int $id): array
    {
        $o = $this->model->row(UniversityResearchModel::OUTPUTS, ['id' => $id, 'fk_branchID' => $actor['branch_id']]);
        if ($o === null || (!$this->isCell($actor) && (!empty($actor['is_admin']) || $this->model->count(UniversityResearchModel::AUTHORS, ['output_id' => $id, 'staff_id' => (int) $actor['id']]) === 0
            && (int) $o['created_by'] !== (int) $actor['id']))) {
            throw UniversityException::notFound('Research output not found.');
        }

        return $o;
    }

    private function assertAuthorOrCell(array $actor, int $id): void
    {
        if (!$this->isCell($actor) && (!empty($actor['is_admin']) || $this->model->count(UniversityResearchModel::AUTHORS, ['output_id' => $id, 'staff_id' => (int) $actor['id']]) === 0)) {
            throw new UniversityException(403, 'Only an author or the research cell can do this.', 'FORBIDDEN');
        }
    }

    private function present(array $rows): array
    {
        $ids = array_map(static fn ($o) => (int) $o['id'], $rows);
        $authors = $this->model->authorsOf($ids);
        $extra = array_column($this->model->rowsIn(UniversityResearchModel::OUTPUT_IDS, 'output_id', $ids, 'output_id ASC'), null, 'output_id');
        $links = $this->model->linksOf($ids);
        $students = [];
        foreach ($this->model->rowsIn(UniversityResearchModel::AUTHOR_STUDENTS, 'output_id', $ids, 'output_id ASC') as $s) {
            $students[(int) $s['output_id']][(int) $s['author_order']] = (int) $s['student_id'];
        }
        $studentNames = $this->model->studentNames(array_merge([], ...array_map('array_values', $students ?: [[]])));

        return array_map(static function ($o) use ($authors, $extra, $links, $students, $studentNames) {
            $id = (int) $o['id'];
            $x = $extra[$id] ?? null;

            return ['id' => $id, 'output_kind' => $o['output_kind'], 'title' => $o['title'], 'venue' => $o['venue'], 'published_on' => $o['published_on'], 'doi' => $o['doi'],
                'is_ugc_care' => (int) $o['is_ugc_care'] === 1, 'is_scopus' => (int) $o['is_scopus'] === 1, 'is_wos' => (int) $o['is_wos'] === 1, 'status' => $o['status'],
                'scopus_eid' => $x['scopus_eid'] ?? null, 'wos_id' => $x['wos_id'] ?? null, 'pubmed_id' => $x['pubmed_id'] ?? null, 'care_group' => $x['care_group'] ?? null,
                'quartile' => $x['quartile'] ?? null, 'citations' => isset($x['citations']) ? (int) $x['citations'] : null, 'citations_as_of' => $x['citations_as_of'] ?? null,
                'research_verified_at' => $x['research_verified_at'] ?? null,
                'authors' => array_map(static fn ($a) => ['author_order' => (int) $a['author_order'], 'staff_id' => $a['staff_id'] === null ? null : (int) $a['staff_id'],
                    'name' => $a['staff_id'] === null ? $a['external_name'] : trim((string) $a['staff_name']), 'author_role' => $a['author_role'],
                    'student_id' => $students[$id][(int) $a['author_order']] ?? null, 'student_name' => $studentNames[$students[$id][(int) $a['author_order']] ?? 0] ?? null], $authors[$id] ?? []),
                'links' => array_map(static fn ($l) => ['project_id' => $l['project_id'] === null ? null : (int) $l['project_id'], 'ipr_id' => $l['ipr_id'] === null ? null : (int) $l['ipr_id'],
                    'consultancy_id' => $l['consultancy_id'] === null ? null : (int) $l['consultancy_id'], 'kept_by_m13' => (int) $l['is_generated'] === 1], $links[$id] ?? [])];
        }, $rows);
    }
}
