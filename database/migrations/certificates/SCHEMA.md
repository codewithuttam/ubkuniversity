# Certificate Management – Schema

All tables live in **each tenant schema** (`school_XXXXXXXXXXXXXX`), next to the existing ERP tables.
Every row carries `fk_branchID`; every query in `CertificateModel` filters on it. Engine InnoDB,
charset `utf8mb4_unicode_ci`.

## ER diagram

```mermaid
erDiagram
    certificate_types ||--o{ certificate_templates : "has"
    certificate_templates ||--o{ certificate_template_versions : "published as"
    certificate_types ||--o{ certificate_requests : "type of"
    certificate_templates ||--o{ certificate_requests : "uses"
    certificate_template_versions ||--o{ certificate_requests : "pinned version"
    certificate_requests ||--o{ certificate_approvals : "decisions"
    certificate_requests ||--o| certificate_issued : "issued as"
    certificate_template_versions ||--o{ certificate_issued : "rendered with"
    certificate_issued ||--o{ certificate_verification_tokens : "verified by"
    certificate_number_sequences }o..o{ certificate_issued : "allocates certificate_no"
    certificate_assets }o..o{ certificate_template_versions : "referenced by asset_id in config"
    certificate_audit_logs }o..o{ certificate_requests : "request_id"

    certificate_types {
        int id PK
        int fk_branchID "0 = system type"
        varchar code UK "with fk_branchID"
        enum category "student|fee|academic|staff"
        enum entity_type "student|staff"
        json data_sources
        json field_definitions
        json validation_rules
        varchar number_prefix
        tinyint requires_approval
    }
    certificate_templates {
        int id PK
        int fk_branchID
        int certificate_type_id FK
        varchar name UK "per branch+type"
        json config "draft"
        enum status "draft|published|archived"
        int current_version_no
        tinyint is_default
        varchar default_scope UK "generated"
    }
    certificate_template_versions {
        int id PK
        int template_id FK
        int version_no UK "with template_id"
        json config "immutable"
        char checksum
    }
    certificate_requests {
        bigint id PK
        int fk_branchID
        int certificate_type_id FK
        int template_version_id FK
        enum entity_type
        int entity_id "students.id / staff.id"
        char batch_ref "bulk"
        json request_data
        json data_snapshot
        enum status
        smallint approval_cycle
        tinyint current_level
    }
    certificate_approvals {
        bigint id PK
        bigint request_id FK
        smallint cycle_no UK
        tinyint level_no UK
        enum action
        int actor_id
    }
    certificate_issued {
        bigint id PK
        bigint request_id FK,UK
        varchar certificate_no UK "with fk_branchID"
        json data_snapshot "final"
        char snapshot_hash
        varchar pdf_path
        char pdf_sha256
        enum status "issued|revoked"
        varchar single_scope UK "generated"
    }
    certificate_verification_tokens {
        bigint id PK
        bigint issued_id FK
        char token_hash UK "sha256"
        enum status
        datetime expires_at
    }
    certificate_number_sequences {
        int id PK
        int fk_branchID UK
        varchar scope_key UK "type code or ALL"
        int academic_session_id UK "0 = never resets"
        int last_number
    }
    certificate_audit_logs {
        bigint id PK
        enum object_type
        bigint object_id
        bigint request_id
        varchar action
        json details
    }
    certificate_settings {
        int id PK
        int fk_branchID UK
        json settings
    }
    certificate_assets {
        int id PK
        int fk_branchID
        enum kind
        varchar stored_path
        char sha256
    }
```

Links to existing ERP tables are **logical only** (no foreign keys, so ERP tables are never altered or
locked): `certificate_requests/issued.entity_id` → `students.id` (entity_type `student`, scoped by
`students.created_by`) or `staff.id` (scoped by `staff.fk_branchID`); `academic_session_id` →
`academy_years.id`; `actor_role_id` → `roles.id`.

## Tables

| Table | Purpose | Key constraints |
|---|---|---|
| `certificate_types` | Certificate kinds, input field definitions, data sources, rules | `uk_cert_type_branch_code (fk_branchID, code)` |
| `certificate_templates` | Editable (draft) template config + publishing state | `uk_cert_tpl_default_scope` (one default per branch+type), `uk_cert_tpl_branch_name` |
| `certificate_template_versions` | Immutable config copy per publish | `uk_cert_tplver_template_version (template_id, version_no)` |
| `certificate_requests` | One certificate to produce; data snapshot; workflow state | indexes on status, entity, batch |
| `certificate_approvals` | Submissions and approval decisions per level | `uk_cert_appr_request_cycle_level` – one decision per level per cycle |
| `certificate_issued` | Legal record: number, final snapshot, PDF reference, revocation | `uk_cert_issued_number (fk_branchID, certificate_no)`, `uk_cert_issued_request`, `uk_cert_issued_single` |
| `certificate_number_sequences` | Counters per branch + scope + session | `uk_cert_seq_scope` |
| `certificate_verification_tokens` | SHA-256 of QR tokens, expiry, revocation | `uk_cert_vtoken_hash` |
| `certificate_audit_logs` | Append-only audit trail | indexes on branch/date, object, request |
| `certificate_settings` | One JSON settings document per branch | `uk_cert_settings_branch` |
| `certificate_assets` | Uploaded template images (re-encoded, secure storage) | index on branch/kind/status |
| `certificate_migrations` | Package version tracking (created by the runner) | `uk_cert_migration_version` |

## Integrity rules enforced by the database

* **No duplicate numbers** – `uk_cert_issued_number`. Numbers come from
  `certificate_number_sequences`, incremented with `UPDATE … SET last_number = LAST_INSERT_ID(last_number + 1)`
  inside the issue transaction (row lock until commit). Verified locally: 15 concurrent issue calls produced
  15 consecutive, unique numbers.
* **A request is issued once** – `uk_cert_issued_request` plus `SELECT … FOR UPDATE` on the request.
  Verified locally: 6 concurrent issue calls for one request → 1 success, 5 × `409`.
* **One active TC per student** – `single_scope` is a stored generated column that is non-NULL only for
  `status = 'issued'` rows of single-instance types, so a revoked TC frees the slot.
* **One default template per branch + type** – generated `default_scope` + unique key.
* **One decision per approval level per cycle** – `uk_cert_appr_request_cycle_level`.
* **Snapshots, not live data** – `certificate_issued.data_snapshot` holds every value printed on the
  certificate; `snapshot_hash` = SHA-256(snapshot + template version checksum). The logo/photos printed
  are copied into secure storage at issue time (`_images` inside the snapshot).

## Status values

`certificate_requests.status`: `draft`, `pending_approval`, `returned`, `approved`, `rejected`, `issued`,
`cancelled`, `revoked`. `certificate_issued.status`: `issued`, `revoked`.
