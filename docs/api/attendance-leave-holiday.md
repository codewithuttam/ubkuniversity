# Attendance + Leave + Holiday + Penalty API

All endpoints live under `application/controllers/api/staff_attendance/` and are
reachable at `/{base_url}/index.php/api/staff_attendance/...`.

## Authentication

Every endpoint requires a JWT bearer token:

```
Authorization: Bearer <token>
```

The token's `branchID` claim determines both the tenant database (resolved via
the existing `Db_switcher` hook) and the `fk_branchID` every query is scoped
to — **`branch_id` is never read from the request body**. Two token shapes are
supported (matching the existing `checkAuthBranchStaff()` helper):

- **Branch/admin token** (`role: "school"`): `ID` and `branchID` both equal the
  branch id. Can act on any staff within the branch.
- **Staff token** (`role: "staff"` or similar): `ID` is the staff id,
  `branchID` is a separate claim. Can only act on their own records — write
  attempts against another staff id return `403`.

## Response envelope

```json
{
  "status": true,
  "message": "Attendance processed successfully.",
  "data": { },
  "errors": []
}
```

`status` is `true` for 2xx, `false` otherwise. `errors` is a list of
`{"field": "...", "message": "..."}` objects (empty on success). This is a
**new** envelope, opt-in via a 4th parameter on `MY_Controller::response()`.
Every other controller in this codebase still returns the legacy
`{"Status": "Success"|"Failed", "data": ..., "msg": ...}` shape — unaffected.

## Pagination

List endpoints that support it return:

```json
{
  "items": [ ],
  "pagination": { "page": 1, "limit": 25, "total": 100, "total_pages": 4 }
}
```

via `page`/`limit` query params (default `page=1`, `limit=25`).

## Concepts you need before reading the endpoint list

- **`staff_attendance` is the source of truth.** `attendance_summary` and
  `attendance_penalties` are always fully derivable from it — never edit them
  directly, use `rebuild-summary`.
- **Attendance type IDs** come from the existing live `attendence_type` table
  (note the spelling): `1=Present, 3=Late, 4=Absent, 5=Holiday, 6=Half Day`.
  The empty/dead `staff_attendance_type` table is not used.
- **Penalties are non-additive.** The highest configured threshold at or below
  the actual occurrence count applies — e.g. with rules `3 late => 0.5` and
  `4 late => 1.0`, a staff member with 4 late marks is deducted `1.0`, never
  `1.5`.
- **Holidays** reuse the existing `holidays` table unmodified (`created_by`
  is the branch id, `session` is the academic session id — existing
  convention). `holiday_roles` is additive: a holiday with no rows there
  applies to everyone; add rows to restrict it to specific `roles.id`s.
- **Leave types** reuse `leave_types` unmodified. Quota/carry-forward/paid
  config lives in the new `leave_type_rules` table, one row per
  `(branch, leave_type)`. No `leave_type_rules` row = no quota enforced.

---

## Attendance — `/api/staff_attendance/attendance/`

### `GET /attendance`
List attendance records for the branch.

Query params: `page`, `limit`, `staff_id`, `date`, `from_date`, `to_date`,
`attendance_type` (id), `shift_id`.

```json
{"status":true,"message":"Attendance fetched successfully.","data":{"items":[{"id":"82744","date":"2026-08-01","staff_id":"704","staff_attendance_type_id":"3","attendance_type_label":"Late","intime":"10:15:00 am","outtime":"06:00:00 pm"}],"pagination":{"page":1,"limit":25,"total":1,"total_pages":1}},"errors":[]}
```

### `GET /attendance/{id}` / `PUT /attendance/{id}`
Fetch or manually correct one record (branch-scoped). `PUT` body accepts
`intime`, `outtime`, `remark`; after updating it re-runs
`AttendanceService::processAttendance()` so type/summary/penalties stay
consistent.

```json
// PUT body
{"intime": "10:05:00 am", "outtime": "06:00:00 pm", "remark": "corrected"}
```

### `GET /attendance/date/{date}`
All staff's attendance for one date (`date` = `YYYY-MM-DD`).

### `GET /attendance/staff/{staffId}`
One staff's attendance history. Query: `from_date`, `to_date`. Staff tokens
can only request their own `staffId` (403 otherwise).

### `POST /attendance/process`
The biometric-integration entrypoint. Classifies whatever `staff_attendance`
row already exists for `staff_id`/`date` (approved leave > holiday > weekly
off > punch > absent), writes back `staff_attendance_type_id`, rebuilds that
staff's monthly summary, and recalculates penalties. **Never** creates or
overwrites `intime`/`outtime` — those come from whatever inserted the raw
punch row.

```json
// Request
{"staff_id": 704, "date": "2026-08-01"}
// Response
{"status":true,"message":"Attendance processed successfully.","data":{"staff_id":704,"branch_id":66,"date":"2026-08-01","source":"attendance","status":"Late","punched":true,"penalties":[{"rule_type":"late","occurrence_count":3,"deduction_days":0.5}]},"errors":[]}
```

`source` is one of `attendance`, `holiday`, `holiday_worked`, `weekoff`,
`weekoff_worked`, `leave`, `absent`, `future` — `*_worked` means a biometric
punch exists on a holiday/week-off day, so it counts toward present/late/etc.
rather than being discarded.

### `POST /attendance/rebuild-summary`
Full recompute of one staff/month from raw `staff_attendance` +
`staff_leave_request` + `holidays`. Use for corrections, migrations, or rule
changes. Never runs for more than one staff/month per call — the caller is
responsible for targeting.

```json
{"staff_id": 704, "month": 8, "year": 2026}
```

Also refreshes the day-level details used by the
[attendance penalty details](attendance-Penalty-details.md)
endpoints (absent dates and penalty breakdown).

---

## Attendance Reports — `/api/staff_attendance/attendance/report`

All read-only, `GET`.

| Endpoint | Query params | Notes |
|---|---|---|
| `/report/daily` | `date` (default today) | Every active staff member for the branch, one resolved status each — never dropped just because `staff_attendance` has no row |
| `/report/monthly` | `month`, `year` | All staff's `attendance_summary` rows |
| `/report/staff/{staffId}` | `month`, `year` | One staff's summary + penalty rows |
| `/report/payroll` | `staff_id`, `session_id`, `month`, `year` | Wraps the existing, **untouched** `AttendaceModel::getAttendenceReporforPayroll()` and layers `attendance_penalties` + `staff_leave_balance` on top |

### `GET /report/daily` resolution order

Each staff member is resolved through exactly one of, in priority order:
**Attendance → Leave → Week Off → Holiday → Absent** — reusing the same
`AttendanceService::calculateAttendanceStatus()` resolver as `POST
/attendance/process` and the date-filtered `GET /attendance`, so all three
stay consistent. A staff member with a `staff_attendance` row for the date
always wins, even if the date is also a holiday or week-off (a punch is
never discarded). Only **approved** leave counts. `attendance_status` is
always exactly one of `Present`, `Late`, `Half Day`, `Early Leave`, `Leave`,
`Week Off`, `Holiday`, `Absent` — there is no "no record yet" state for
today's still-in-progress date, since this is a read-only report, not the
biometric-processing endpoint.

```json
// GET /attendance/report/daily?date=2026-08-14
{"status":true,"message":"Daily attendance report fetched successfully.","data":{"date":"2026-08-14","items":[
  {"staff_id":101,"staff_name":"John Doe","department":"Teaching","designation":"Teacher","date":"2026-08-14","attendance_id":null,"check_in":null,"check_out":null,"attendance_status":"Absent","leave_type":null,"holiday_name":null,"is_week_off":false},
  {"staff_id":102,"staff_name":"Jane Roe","department":"Admin","designation":"Clerk","date":"2026-08-14","attendance_id":8842,"check_in":"10:05:00","check_out":"18:00:00","attendance_status":"Late","leave_type":null,"holiday_name":null,"is_week_off":false}
]},"errors":[]}
```

```json
// GET /attendance/report/payroll?staff_id=704&session_id=2&month=8&year=2026
{"status":true,"message":"Payroll attendance report fetched successfully.","data":{"attendance":{"presents":3,"absents":0,"holidays":0,"leaves":0,"weekoffs":0},"penalties":[{"rule_type":"late","occurrence_count":4,"deduction_days":1.0}],"total_penalty_days":1.0,"leave_balances":[]},"errors":[]}
```

---

## Attendance Summary — `/api/staff_attendance/attendance-summary`

Read-only. `GET /attendance-summary`, `GET /attendance-summary/staff/{staffId}?year=`,
`GET /attendance-summary/monthly?month=&year=`. Same row shape as the
`attendance_summary` table (`present_days`, `absent_days`, `paid_leave_days`,
`unpaid_leave_days`, `late_count`, `halfday_count`, `early_leave_count`,
`penalty_days`).

---

## Attendance Summary Details — drill-down behind Absent / Penalty Days

Read-only `GET` endpoints that list the dates behind the **Absent** and
**Penalty Days** counts on the monthly report:

- `GET /attendance-summary/staff/{staffId}/absent-details?month=&year=`
- `GET /attendance-summary/staff/{staffId}/penalty-details?month=&year=`

Full documentation: [attendance-Penalty-details.md](attendance-Penalty-details.md).

---

## Attendance Rules — configured on `office_shifts`, not a standalone API

There is **no** `/attendance-rules` endpoint. Earlier this module had a
standalone `attendance_rules` table (one row per branch), but every staff
member already carries a specific assigned shift (`staff.shift_id` →
`office_shifts.office_shift_id`, set at staff creation), so a single
branch-wide rule couldn't represent staff on different shifts. The
late/half-day/early-leave windows now live directly on `office_shifts`
instead, and `attendance_rules` has been dropped.

`office_shifts` gained four new nullable columns (existing columns —
`office_shift_id`, `fk_branchID`, `shift_name`, `start_time`, `end_time`,
`shift_start_from`, `shift_start_to`, `shift_end_from`, `shift_end_to`,
`created_at` — are untouched):

- `late_from_time`
- `late_to_time`
- `half_day_from_time`
- `early_leave_before_time`

`office_start_time` isn't a separate column — the existing `start_time`
column already serves that purpose.

Manage them through the existing shift CRUD under
`api/branchapi/GeneralSettings` (`addshift`, `editshift`, `shiftShowdata`,
`deleteshift`, `shiftDropdown`, `shiftTable`) — `addshift`/`editshift` now
also accept the four fields above alongside the pre-existing shift fields.

**Resolution order**, done in `AttendanceService::resolveRule()` for every
staff/date classification:

1. Look up the staff's `shift_id` and load that `office_shifts` row.
2. If the staff has no shift assigned (or the shift has no `start_time`),
   fall back to the global default: office start `10:00:00`, late window
   `10:01:00`–`10:30:00`, half-day from `13:00:00`, early leave before
   `15:00:00` (identical to the old `attendance_rules` defaults).
3. If a shift is found but one of the four new columns is `NULL` (not yet
   configured for that shift), that column falls back to an offset from
   **that shift's own** `start_time`: `late_from_time` = start+1min,
   `late_to_time` = start+30min, `half_day_from_time` = start+3h,
   `early_leave_before_time` = start+5h.

```json
// PUT/POST body for api/branchapi/GeneralSettings/editshift (or addshift)
{"name":"Morning","start_time":"07:00:00","end_time":"13:00:00","shift_start_from":null,"shift_start_to":null,"shift_end_from":null,"shift_end_to":null,"late_from_time":"07:01:00","late_to_time":"07:30:00","half_day_from_time":"10:00:00","early_leave_before_time":"12:00:00"}
```

---

## Attendance Penalty Rules — `/api/staff_attendance/attendance-penalties/rules`

| Method | URL | Body |
|---|---|---|
| GET | `/attendance-penalties/rules?rule_type=` | — |
| POST | `/attendance-penalties/rules` | `rule_type` (`late`\|`half_day`\|`early_leave`), `occurrence_count` (int ≥1), `deduction_days` (≥0), `period_type` (`monthly`\|`yearly`, default `monthly`) |
| GET/PUT/DELETE | `/attendance-penalties/rules/{id}` | — |

```json
// POST (the "3 late = 0.5 day" rule)
{"rule_type":"late","occurrence_count":3,"deduction_days":0.5}
```

---

## Leave Types — `/api/staff_attendance/leave-types`

Wraps the existing `leave_types` table (unmodified) plus the new
`leave_type_rules` config, in one request body under a `rule` key.

| Method | URL | Body |
|---|---|---|
| GET | `/leave-types` | — (open to staff + admin) |
| POST | `/leave-types` | `type`, `is_active`, `rule: {yearly_limit, monthly_credit, carry_forward, max_carry_forward, approval_required, is_paid, is_active}` (admin only) |
| GET/PUT/DELETE | `/leave-types/{id}` | PUT accepts `type`/`is_active` + `rule` partials. **DELETE is a soft delete** (`is_active='no'`) — `leave_types.id` is FK-referenced by `staff_leave_request`, so a hard delete would violate that constraint for any type ever used. |

```json
// POST
{"type":"Casual Leave","is_active":"yes","rule":{"yearly_limit":12,"monthly_credit":1,"is_paid":"yes","approval_required":"yes"}}
```

---

## Leave Requests — `/api/staff_attendance/leave-requests`

| Method | URL | Who | Notes |
|---|---|---|---|
| GET | `/leave-requests?page=&limit=` | any | Staff token: own history. Admin token: all branch requests, or one staff's via `?staff_id=` |
| GET/PUT | `/leave-requests/{id}` | GET: owner or admin. PUT: **admin only** | PUT allowed in any status; partial update, no overlap/balance checks (dates only). An approved request's balance + attendance move with the edit. Full details: [leave-request-update.md](leave-request-update.md) |
| POST | `/leave-requests` | any | `leave_type_id, leave_from, leave_to, employee_remark, document_file`. Staff token → `staff_id` forced to the caller. Admin token → `staff_id` from body. |
| POST | `/leave-requests/{id}/approve` | admin only | body: `admin_remark` (optional). Any status; re-approving never double-counts |
| POST | `/leave-requests/{id}/reject` | admin only | body: `admin_remark` (optional). Any status; rejecting an approved request gives the days back |
| POST | `/leave-requests/{id}/cancel` | owner or admin | Admin: any status. Staff: pending/approved only. Reverses balance + attendance effects only if it was `approved` |

```json
// POST /leave-requests
{"leave_type_id": 55, "leave_from": "2026-08-10", "leave_to": "2026-08-11", "employee_remark": "Personal work"}
// Response
{"status":true,"message":"Leave request submitted successfully.","data":{"id":44,"status":"pending","leave_days":2},"errors":[]}
```

Approval flow (all inside one DB transaction):
`status -> approved` → `staff_leave_balance.used_days += leave_days` (creating
the year's balance row if missing) → every date in the range is re-run
through `AttendanceService::processAttendance()` so `attendance_summary`
picks up the leave immediately. Cancelling an approved request runs the exact
reverse.

Only **approved** leave ever touches balance or attendance — pending and
declined never do.

---

## Leave Balances — `/api/staff_attendance/leave-balances`

| Method | URL | Who | Body |
|---|---|---|---|
| GET | `/leave-balances?year=` | any | Staff: own. Admin: needs `?staff_id=` |
| GET | `/leave-balances/staff/{staffId}?year=` | owner or admin | — |
| POST | `/leave-balances/initialize` | admin only | `staff_id, leave_type_id, year, opening_balance` (opening_balance optional, default 0) |
| POST | `/leave-balances/adjust` | admin only | `staff_id, leave_type_id, year, delta` (signed) |

`balance_days = opening_balance + credited_days + adjustment_days - used_days`,
always computed in the same SQL statement (never read-modify-write in PHP),
so concurrent approvals can't race each other.

---

## Holidays — `/api/staff_attendance/holidays`

| Method | URL | Who | Notes |
|---|---|---|---|
| GET | `/holidays?session_id=` | any | |
| POST | `/holidays` | admin | `session, holiday_title, holiday_description, start_date, end_date, role_ids[]` (optional — omit for "applies to everyone") |
| GET/PUT/DELETE | `/holidays/{id}` | any (GET) / admin (PUT, DELETE) | |
| GET/POST | `/holidays/{id}/roles` | any (GET) / admin (POST) | POST body: `role_id` |
| DELETE | `/holidays/{id}/roles/{roleId}` | admin | |

A holiday with zero `holiday_roles` rows applies to every staff member in the
branch — this is the default and matches current (pre-role-scoping) behavior
exactly. Adding rows restricts it to those roles only.

---

## Known pre-existing issues (not touched by this module)

These were found while researching the existing attendance/leave controllers
and are flagged here rather than silently patched, since fixing them wasn't
in scope:

- `api/branchapi/HumanResource.php::approveleaveRequest()` — no role check,
  and the `staff_leave_request` update has no branch filter (only `id`).
- `api/staff/principalAPP/Leave.php::approveleaveRequest()` — same missing
  branch filter on the update.
- `api/branchapi/HumanResource.php::applyLeave()` — inserts a hardcoded
  `'staff_id' => 100` into `staff_leave_details`.
