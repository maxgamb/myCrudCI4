# Domain Analyzer

`Tools > Domain Analyzer` is a read-only structural analyzer for the current database schema.

Its purpose is to build a **resource map** that can support architectural reasoning and later AI-assisted business-logic analysis. It does not generate CRUDs, modify configuration, or invent application use-cases.

## V2: two-stage reasoning

V2 separates two different questions:

1. **What structural shape does this database object have?**
2. **What domain role is that shape compatible with?**

This avoids the simplistic rule `many foreign keys = transactional resource`.

The analyzer now considers:

- primary keys and composite primary keys;
- generated versus non-generated primary keys;
- outgoing and incoming foreign keys;
- FK delete/update rules;
- relation direction;
- table/view type;
- compact table shape;
- autonomous/non-structural columns;
- true lifecycle/event fields;
- dependency strength;
- structural autonomy;
- structural root candidacy.

## Lifecycle fields

A lifecycle field must describe state or event timing.

Examples that count:

```text
rental_date
return_date
payment_date
closed_at
cancelled_at
status
state
```

Columns such as these do **not** count merely because they contain a domain word:

```text
rental_rate
rental_duration
replacement_cost
```

This distinction is important for catalog/master tables such as `film`.

## Classifications

Each database object is proposed as one of:

- **Master resource** — autonomous descriptive/business resource referenced elsewhere;
- **Transactional resource** — event/process resource combining parent relations with lifecycle/event state;
- **Dependent resource** — resource whose meaning is structurally dominated by one or more parents;
- **Lookup / reference** — compact dictionary/reference data, normally with no more than one parent dependency;
- **Pivot / relation** — key-dominated relation table between multiple parents;
- **SQL view** — read-oriented SQL view, kept separate from writable resources.

These are structural hypotheses, not domain truth. Every result exposes evidence and a confidence level.

## Structural autonomy and root candidates

V2 explicitly separates:

```text
graph centrality
!=
domain root candidacy
```

A table may be heavily referenced without being a good domain root.

Root candidacy now rewards:

- autonomous payload;
- own generated identity;
- children;
- lifecycle state;
- master/transactional role.

It penalizes excessive parent dependency.

Lookup, pivot, dependent and view objects are never promoted as structural roots.

A structural root is still **not** automatically the primary resource of a business operation.

## Important limitations

The analyzer intentionally avoids table-specific exceptions such as:

```php
if ($table === 'film') { ... }
```

All classifications must come from reusable structural rules.

Some schemas may omit useful foreign keys. In those cases the analyzer can only report a lower-confidence structural hypothesis. A small table with a non-generated primary key, no declared graph relations and a small payload may be treated as a satellite/dependent candidate.

## Business-logic boundary

The Domain Analyzer follows this rule:

> Never invent a business operation from the database schema alone.

A later AI-assisted step may combine:

```text
user requirement
+ Domain Analyzer resource map
+ generated Model / Service / Entity context
→ proposed business operation
→ developer confirmation
→ implementation
```

The database supplies the resource map; the application requirement supplies the use-case meaning.

## Development Guidance and generated comments

The resource cards also translate the structural analysis into development guidance for a programmer working without AI.
The guidance combines **Structural Role + Structural Root + relations + lifecycle fields** and suggests the responsibility of Entity, Service, Model and Controller.

The nested **Commented code examples** preview and the generated PHP comments use the same `DomainGuidanceBuilder`. Examples are schema-aware but business-neutral and are adapted to `master`, `transactional`, `dependent`, `lookup`, `pivot` and `view` resources. For root-capable roles, the preview also branches on **Potential structural root YES/NO**: a root candidate may be shown as a possible use-case entry point and coordinator of related Services, while a non-root example is deliberately kept local. When available, examples use real table names, FK columns, parent/child relations, related Service names, meaningful fields and lifecycle fields. They remain fully commented guidance and do not define required MyCrud APIs or infer business semantics from those names.

The generator now writes these examples into generated PHP as **comments only**. It still does not insert markers, placeholders or executable business methods. Domain Analyzer continues to describe *how* a programmer could extend the generated architecture without claiming to know *which* business operation the application needs.

A Structural Root remains a structural candidate, not a DDD Aggregate Root and not an automatic business-use-case owner. `rootScore` is evidence for the preview, not authorization to invent orchestration.

## State fields vs lifecycle/event signals

Domain Analyzer distinguishes structural lifecycle/event signals from explicit state fields.
Temporal columns such as `payment_date`, `rental_date`, `return_date`, `closed_at` or similar
may support transactional classification, but they do not by themselves define a state machine.

Only explicit state-shaped columns (for example `status`, `state`, `stato`, `stage`, `phase`
and names containing those tokens) may drive the commented `transition()` example.
If no explicit state field exists, generated guidance states that lifecycle semantics must come
from an application requirement and does not invent a transition API.

## API boundary guidance

Full-architecture resource API controllers receive a compact schema-aware Domain guidance block.
It is intentionally smaller than the web Controller/Service guidance:

- reads point to the concrete generated Model;
- writes point to the concrete generated Service only when the resource is writable;
- SQL VIEW API controllers are explicitly read-only;
- `BaseApiController` remains generic and receives no resource-specific Domain block;
- business rules, SQL and cross-resource persistence remain outside the API Controller.

## Sparse resources and cycles

Sparse payload alone is not strong dependency evidence when a non-pivot resource
has a generated identity independent of its FKs, no outgoing ON DELETE CASCADE,
and references from at least two distinct tables outside its strongly connected
component. In that case the analyzer suppresses the sparse-multiple-parent
Dependent bonus and Master penalty. Other role scores remain applicable.

Cycle membership alone never promotes a resource. For example, in Sakila,
`store` has independent references from `customer` and `inventory` outside its
cycle with `staff`; `inventory` still has only one referencing table and remains
dependent. This is a structural hypothesis, not proof of business ownership.

FK counts and cascade counts count constraints, not individual columns of a
composite FK. Column rows remain available to identify structural columns and
render the graph. A composite PK supports Pivot classification only when all
its columns are foreign-key columns.

## Naming conventions, temporal evidence and attributed relations

Column recognition normalizes camelCase, PascalCase and snake_case internally;
reported lifecycle/state fields retain their exact database spelling. Audit fields
such as `createdAt`, `updatedAt` and `createDate` remain technical fields.

Temporal suffixes (for example `paymentDate` or `closed_at`) supply event hints.
A bare state field does not establish an event or state machine. A bare `state`
with at least two geographic companions (`city`, `country`, `postalCode` /
`postal_code`, `zipCode` / `zip_code`) is excluded from both lifecycle and state
fields. Explicit fields such as `workflowState` are retained. This context rule
is heuristic; temporal names and state names do not prove business semantics.

A single parent can support Transactional classification when a temporal field
and additional non-lifecycle payload are present. Multiple temporal fields, or
a temporal field accompanied by a state field, provide further evidence.
State-only transactional results cannot receive high confidence.

A key formed by foreign keys strongly supports a simple Pivot only with at most
one non-technical payload column. With multiple payload columns it instead adds
Dependent evidence while leaving Transactional eligible. The payload threshold
is a structural approximation, not an inference about quantities or prices.

Metadata-only regression fixtures cover all eight ClassicModels objects and all
23 Sakila objects, including renamed tables and snake_case variants. Expected
ClassicModels roles include Transactional orders/payments and Dependent
orderdetails; geographic state fields do not contribute to root scores.

## Paired validity bounds

Paired `valid_from`/`valid_to` and `effective_from`/`effective_to` columns are
recognized as temporal hints, including camelCase and PascalCase spellings.
Both bounds must exist as schema columns (values may be null); a lone bound,
a mixed pair or arbitrary `from`/`to` suffixes do not qualify. Recognition does
not add state fields or change scoring weights. Existing parent, payload and
cascade evidence continues to compete with temporal evidence.

The synthetic dbdeployer fixture now classifies salaries as Transactional (12)
versus Dependent (8), retaining the cascade evidence. Its other 14 roles remain
unchanged. Catalog ambiguities are deliberately not retuned.

An offline check of dalers/mywind northwind.sql (20 tables, 21 FK column rows)
reveals unresolved cases: orders is Master with low confidence, purchase_order_details is
Master with low confidence. The Northwind test records known behavior rather
than endorsing those roles. See domain-analyzer-validation.md for provenance
and results. No Northwind SQL was executed or imported.

## Persistent role confirmation

Each resource card shows the automatic proposal, its confidence, and alternative
roles within two score points of the winner. Select a role and Save choice to
confirm it (including the same role as the proposal). Select Automatic to remove
the confirmation. SQL views cannot be reclassified as writable resources.

Choices are stored as atomic JSON files under app/MyCrudConfig/Domain, isolated
by driver, host, port, database and table prefix, then by table. Changing the
active database does not transfer choices. A form from a different database is
rejected; unknown tables and invalid roles are rejected server-side. The POST
uses the existing CSRF protection. Read-only analyses do not create files.

The effective role drives summary, graph, root eligibility and development/AI
guidance. Root scores are recalculated for that role, not manually confirmed.
Scores, confidence and close alternatives always describe the automatic proposal;
confirmation does not increase algorithmic confidence. Automatic provenance is
retained in the analysis and AI context. Existing generated code is not rewritten.

A confirmation persists until reset; schema changes do not automatically expire
it. Review saved choices after migrations or reusing a database/table name.
Configuration storage failures are reported rather than silently claiming success.

## Explicit geographic state/province fields

`state_province` and prefixed variants such as `ship_state_province` and
`billing_state_province` are excluded from state/lifecycle hints, including
camelCase, PascalCase and uppercase spellings. This narrowly matches the entire
geographic suffix; `workflow_state`, `shipping_status` and operational dates
remain eligible. A bare `state` still uses the existing geographic-context rule.
No scoring weights or persisted role confirmations are changed.
