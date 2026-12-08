# Filament Blueprint — Apptravaux (Laravel 13 / Filament 5)

Port of the legacy Symfony application `data/application` (module **Travaux** only — the
**Avaloir** and **Stock** domains are out of scope and must not be ported) to this Laravel
application, managed through the existing Filament `admin` panel.

## 0. Context and settled decisions

| Topic | Decision |
| --- | --- |
| Database | New Laravel schema (English table/column names, real foreign keys, `user_id` instead of username strings, planning dates in a child table). Legacy data import is **a later phase** (not in this plan). |
| UI language | French. Every field, column, filter, action, notification and navigation label is written in French with an explicit `->label()`. Set `APP_LOCALE=fr` in `.env` and `.env.example`. |
| Roles | `roles` JSON column on `users`, cast to an array of the backed enum `App\Enums\Role`. No permission package. |
| Authentication | Active Directory through **LdapRecord core** (`directorytree/ldaprecord`). A user must already exist locally (matched by `username` = AD `sAMAccountName`); AD bind first, local hashed password as fallback. |
| Refused interventions | Kept, with `workflow_state = refused` (never hard-deleted by the workflow). |
| PDF | `spatie/laravel-pdf` (Browsershot driver). |
| XLSX | `openspout/openspout` used directly for the planning matrix; Filament `Exporter` for the interventions list. |
| Planning | Legacy `horaire` lookup replaced by `starts_at`/`ends_at` times; overlapping tasks per employee per day are **blocked**; > 9 h per employee per day is a **warning**; village is required plus a specific location (generic values rejected); required yes/no eligibility per entry defaulted from the team. |

### Assumptions the implementing agent must follow (flagged for the product owner)

These are clarifications of buggy or contradictory legacy behaviour. They are settled for
this plan; do not change them.

1. **Admin accept publishes directly** from either checking state (legacy needed two clicks
   when an admin accepted an item still in `auteur_checking`).
2. **Auteur may accept/refuse only items in `auteur_checking`**; Admin may accept/refuse
   items in `auteur_checking` or `admin_checking` (legacy state machine only allowed reject
   from `admin_checking`, contradicting its own UI).
3. **Visibility** is a single rule (§4.2) replacing the legacy mix of voter + repository
   constraints.
4. Legacy features **not** in this plan (later phases): legacy data import command, monthly
   calendar view of the planning, "planning corrigé" XLS, IMAP import, smartphone login API,
   RGPD page, documentation page, `grh` export route, HEIC conversion, Meilisearch.

### Documentation verification

`search-docs` (Laravel Boost MCP) was not available in the planning session. Fallback used:
version-matched docs shipped in `vendor/filament/*/docs` (Filament **5.12.5**), resolved
installed source (`vendor/filament`, `vendor/laravel/framework` **13.45.0**), and Context7
for `spatie/laravel-pdf` and LdapRecord core. Verified: `Action::schema()` (`form()` is
deprecated on actions), filter `->form()`, `Repeater::relationship()`, closure rules with
`Get`, `Filament\Schemas\Components\Tabs\Tab::modifyQueryUsing()`, `Action::authorize()`,
`ToggleButtons::boolean()`, `getFilteredTableQuery()`, OpenSpout 4 `Writer::openToFile()/
addRow()/close()` + `Row::fromValues()`, `Pdf::fake()/assertViewIs()/assertSee()`, Filament
`Login::authenticate()` flow (`retrieveByCredentials` → `validateCredentials` →
`attemptWhen`, which calls `rehashPasswordIfRequired`). **Not verified**: LdapRecord-Laravel
package (deliberately not used), Browsershot runtime on the server.

---

## 1. Commands

Run in order, before writing code.

```bash
# Dependencies (approved)
composer require directorytree/ldaprecord spatie/laravel-pdf spatie/browsershot "openspout/openspout:^4.33"
npm install puppeteer

# Config files not present in this slim app
php artisan config:publish auth --no-interaction
php artisan vendor:publish --tag=pdf-config --no-interaction   # only if the tag exists; otherwise skip

# Filament exporter prerequisites (job batches + database notifications + exports tables)
php artisan make:queue-batches-table --no-interaction
php artisan make:notifications-table --no-interaction
php artisan vendor:publish --tag=filament-actions-migrations --no-interaction

# Enums
php artisan make:enum Enums/Role --string --no-interaction
php artisan make:enum Enums/WorkflowState --string --no-interaction

# Models (+ migration + factory + seeder where listed)
php artisan make:model Status -mfs --no-interaction
php artisan make:model Priority -mfs --no-interaction
php artisan make:model Category -mfs --no-interaction
php artisan make:model Domain -mfs --no-interaction
php artisan make:model Service -mfs --no-interaction
php artisan make:model Building -mfs --no-interaction
php artisan make:model Village -mfs --no-interaction
php artisan make:model Team -mfs --no-interaction
php artisan make:model Employee -mf --no-interaction
php artisan make:model Absence -mf --no-interaction
php artisan make:model Intervention -mf --no-interaction
php artisan make:model FollowUp -mf --no-interaction
php artisan make:model Document -mf --no-interaction
php artisan make:model PlanningEntry -mf --no-interaction
php artisan make:model PlanningEntryDate -mf --no-interaction
php artisan make:migration create_employee_team_table --no-interaction
php artisan make:migration create_employee_planning_entry_table --no-interaction
php artisan make:migration add_directory_fields_to_users_table --table=users --no-interaction

# Policies
php artisan make:policy InterventionPolicy --model=Intervention --no-interaction
php artisan make:policy FollowUpPolicy --model=FollowUp --no-interaction
php artisan make:policy DocumentPolicy --model=Document --no-interaction
php artisan make:policy PlanningEntryPolicy --model=PlanningEntry --no-interaction
php artisan make:policy EmployeePolicy --model=Employee --no-interaction
php artisan make:policy TeamPolicy --model=Team --no-interaction
php artisan make:policy UserPolicy --model=User --no-interaction
php artisan make:policy ReferenceDataPolicy --no-interaction
php artisan make:policy VillagePolicy --model=Village --no-interaction

# Filament resources
php artisan make:filament-resource Intervention --view --no-interaction
php artisan make:filament-resource PlanningEntry --view --no-interaction
php artisan make:filament-resource Employee --no-interaction
php artisan make:filament-resource Team --simple --no-interaction
php artisan make:filament-resource Village --simple --no-interaction
php artisan make:filament-resource Status --simple --no-interaction
php artisan make:filament-resource Priority --simple --no-interaction
php artisan make:filament-resource Category --simple --no-interaction
php artisan make:filament-resource Domain --simple --no-interaction
php artisan make:filament-resource Service --simple --no-interaction
php artisan make:filament-resource Building --simple --no-interaction
php artisan make:filament-relation-manager InterventionResource followUps content --no-interaction
php artisan make:filament-relation-manager InterventionResource documents original_name --no-interaction
php artisan make:filament-relation-manager EmployeeResource absences reason --no-interaction
php artisan make:filament-exporter Intervention --no-interaction

# Notifications (mail)
php artisan make:notification Interventions/InterventionCreated --markdown=mail.interventions.created --no-interaction
php artisan make:notification Interventions/InterventionValidationRequested --markdown=mail.interventions.validation-requested --no-interaction
php artisan make:notification Interventions/InterventionDecided --markdown=mail.interventions.decided --no-interaction
php artisan make:notification Interventions/InterventionInformationRequested --markdown=mail.interventions.information-requested --no-interaction
php artisan make:notification Interventions/InterventionArchived --markdown=mail.interventions.archived --no-interaction
php artisan make:notification Interventions/FollowUpAdded --markdown=mail.interventions.follow-up-added --no-interaction

# Services, rules, controllers, requests
php artisan make:class Services/InterventionWorkflow --no-interaction
php artisan make:class Services/InterventionRecipients --no-interaction
php artisan make:class Services/Planning/PlanningConflictFinder --no-interaction
php artisan make:class Services/Planning/PlanningWorkloadChecker --no-interaction
php artisan make:class Exports/PlanningMatrixXlsx --no-interaction
php artisan make:interface Auth/DirectoryAuthenticator --no-interaction
php artisan make:class Auth/LdapDirectoryAuthenticator --no-interaction
php artisan make:class Auth/DirectoryUserProvider --no-interaction
php artisan make:rule SpecificLocation --no-interaction
php artisan make:controller Exports/InterventionPdfController --invokable --no-interaction
php artisan make:controller Exports/PlanningPdfController --invokable --no-interaction
php artisan make:controller Exports/PlanningXlsxController --invokable --no-interaction
php artisan make:controller DocumentDownloadController --invokable --no-interaction
php artisan make:request Exports/PlanningExportRequest --no-interaction

php artisan migrate --no-interaction
```

After writing code: `vendor/bin/pint --dirty --format agent`, then the focused tests in §7.

---

## 2. Models

Conventions (match the existing `App\Models\User`): `declare(strict_types=1);`, `final class`,
casts in a `casts(): array` method, `/** @use HasFactory<XFactory> */ use HasFactory;`.
Models are globally unguarded (`nunomaduro/essentials` `Unguard`) and strict (lazy loading
prevented, automatic eager loading on) — do **not** add `$fillable`; always declare every
relationship return type with generics in PHPDoc.

### 2.1 Enums

```
Enum: App\Enums\Role (string backed)
  Implements: Filament\Support\Contracts\HasLabel, HasColor
  Cases:
    - Admin = 'admin': label "Administrateur", color "danger"
    - Redacteur = 'redacteur': label "Rédacteur (sous-chef travaux)", color "warning"
    - Auteur = 'auteur': label "Auteur (chef)", color "info"
    - Contributeur = 'contributeur': label "Contributeur", color "primary"
    - Lecteur = 'lecteur': label "Lecteur (lecture seule)", color "gray"
    - Planning = 'planning': label "Planning", color "success"
  Static helpers:
    - creatorRoles(): array => [Admin, Redacteur, Auteur, Contributeur]   (legacy ROLE_TRAVAUX_ADD)

Enum: App\Enums\WorkflowState (string backed)
  Implements: HasLabel, HasColor, HasIcon   (Imports: Filament\Support\Icons\Heroicon)
  Cases:
    - AuteurChecking = 'auteur_checking': label "En attente de validation par un auteur", color "warning", icon Heroicon::OutlinedClock
    - AdminChecking  = 'admin_checking':  label "En attente de validation par un administrateur", color "info", icon Heroicon::OutlinedShieldCheck
    - Published      = 'published':       label "Validé", color "success", icon Heroicon::OutlinedCheckCircle
    - Refused        = 'refused':         label "Refusé", color "danger", icon Heroicon::OutlinedXCircle
  Method: isPending(): bool => in [AuteurChecking, AdminChecking]
```

### 2.2 User (update existing)

```
Migration: add_directory_fields_to_users_table
  Table: users
  Add: username (string 180, unique, required — AD sAMAccountName; place after id)
  Add: roles (json, required — default value set in model, not DB, for MariaDB compatibility)
  Add: notify_by_email (boolean, default:true)
  Modify: password -> nullable (LDAP-only users have no local password)
  down(): drop the three columns; password back to not-null
```

Model `App\Models\User` changes:
- casts: add `'roles' => AsEnumCollection::of(Role::class)` (`Illuminate\Database\Eloquent\Casts\AsEnumCollection`), `'notify_by_email' => 'boolean'`.
- `protected $attributes = ['roles' => '[]', 'notify_by_email' => true];`
- Methods:
  - `hasRole(Role $role): bool` → `$this->roles->contains($role)`.
  - `hasAnyRole(Role ...$roles): bool`.
  - `isAdmin(): bool` → `hasRole(Role::Admin)`.
  - `workflowRole(): ?Role` → first match in precedence **Admin > Redacteur > Auteur > Contributeur > Lecteur**, else null. This is the canonical role for workflow decisions (§4.3) when a user has several roles.
  - `canCreateInterventions(): bool` → `hasAnyRole(...Role::creatorRoles())`.
  - `canUsePlanning(): bool` → `hasAnyRole(Role::Admin, Role::Planning)`.
  - Scope `scopeWithRole(Builder $q, Role $role)` → `$q->whereJsonContains('roles', $role->value)`.
  - Scope `scopeNotifiable(Builder $q)` → `$q->where('notify_by_email', true)`.
- `canAccessPanel()`: return `$this->roles->isNotEmpty()` (replace the TODO).
- `getAppAuthenticationHolderName()` unchanged.
- Relationships: `hasMany Intervention via user_id` (`interventions`), `hasMany PlanningEntry via user_id`.

`UserFactory`: add `'username' => fake()->unique()->userName()`, `'roles' => [Role::Contributeur]`,
`'notify_by_email' => true`; add states `admin()`, `redacteur()`, `auteur()`, `contributeur()`,
`lecteur()`, `planning()` each setting `roles` to that single role, and `withRoles(Role ...$roles)`.

`tests/TestCase.php`: the acting user created in `setUp()` must also get
`'username' => 'admin'` and `'roles' => [Role::Admin]`.

`DatabaseSeeder`: default user gets `'username' => 'admin'`, `'roles' => [Role::Admin]`; then
call all lookup seeders (§2.4). Set `DEFAULT_USER_PASSWORD` in `.env.example` to a 12+ character
placeholder (`change-me-please-12`).

### 2.3 Lookup models

All: `id: bigint primary`, `created_at`, `updated_at` timestamps, `name: string(255), required, unique`.
Default ordering applied in resource tables/selects via `->orderBy(...)` (no global scopes).

```
Model: Status            Table: statuses
  Extra: position: unsignedSmallInteger, default:0 ; is_initial: boolean, default:false
  Relationships: hasMany Intervention via status_id
  Seeder rows (position, is_initial): Nouveau(1,true), En cours(2,false), En attente(3,false), Clôturé(4,false)

Model: Priority          Table: priorities
  Extra: level: unsignedTinyInteger, required (higher = more urgent; used for sorting)
  Relationships: hasMany Intervention via priority_id
  Seeder rows: Basse(1), Normal(2), Haute(3)

Model: Category          Table: categories
  Relationships: hasMany Intervention via category_id
  Seeder rows: Intervention, Prévention

Model: Domain            Table: domains      (UI label "Type")
  Relationships: hasMany Intervention via domain_id
  Seeder rows: Bâtiment, Voirie, Cadre de vie, Parc et jardin, Maintenance, Festivités, Travaux Cimetières, Forêt, Divers, Electricien, Menuisier/ardoisier, chauffage/sanitaire, Marquages routiers, Mobilité/signalisation, peinture, Petites Réparations, aires de jeux, maçon

Model: Service           Table: services
  Relationships: hasMany Intervention via service_id
  Seeder rows: Enseignement, Espace Parents Enfants, Crèches, Coccinelles, Ecole des devoirs

Model: Building          Table: buildings
  Extra: color: string(7), nullable (hex)
  Relationships: hasMany Intervention via building_id ; hasMany PlanningEntry via building_id
  Seeder rows (name,color): Ecoles #ff8000, Administratif #ffff80, Crêches #ff80c0, Sports #800000, Eglises #00ff40, Divers null, Ecole de On #ff8000, Ecole de Hargimont #ff8000, Ecole de Waha #ff8000, Ecole de Hollogne #ff8000, Ecole de Aye #ff8000, Ecole de Humain #ff8000, Crèche des Zoulous #ff80c0, Crèche de Marloie #ff80c0, Crèche de Aye #ff80c0, Halte accueil #ff80c0, Complexe Saint-François #ffff00, Co-accueil de On #ff80c0, Crèche la marm'Aye #ff80c0, voiries #408080, cimetières #808080, sécurité routière #8000ff, Salles de village #3a1a74

Model: Village           Table: villages
  Relationships: hasMany PlanningEntry via village_id
  Seeder rows: Aye, Champlon, Grimbiémont, Hargimont, Hollogne, Humain, Lignières, Marche-en-Famenne, Marloie, On, Roy, Verdenne, Waha

Model: Team              Table: teams        (legacy category_planning; UI label "Équipe")
  Extra: default_eligible: boolean, default:false
  Relationships: belongsToMany Employee via employee_team ; hasMany PlanningEntry via team_id
  Seeder rows (default_eligible=false for all; the owner sets them): Cadre de vie / Parc et Jardin, Ouvriers, Bâtiment - Patrimoine, Voirie, Cimetières, Ateliers (dépôt)
```

Seeders use `Model::query()->updateOrCreate(['name' => ...], [...])` so they are idempotent.
Factories: `name => fake()->unique()->words(2, true)`; Priority `level => fake()->numberBetween(1, 3)`;
Status `position => 0, is_initial => false` plus state `initial()`.

### 2.4 Employees and absences

```
Model: Employee
  Table: employees
  Attributes:
    - id: bigint, primary
    - last_name: string(255), required
    - first_name: string(255), required
    - created_at, updated_at: timestamp
  Accessor: full_name => "{last_name} {first_name}"  (Attribute::get)
  Relationships:
    - belongsToMany: Team via employee_team
    - hasMany: Absence via employee_id
    - belongsToMany: PlanningEntry via employee_planning_entry
  Method: isAbsentOn(CarbonInterface $date): bool  (uses loaded/queried absences where starts_on <= date <= ends_on)

Pivot table: employee_team
  - employee_id: foreign(employees.id), cascadeOnDelete
  - team_id: foreign(teams.id), cascadeOnDelete
  - primary(employee_id, team_id)

Model: Absence
  Table: absences
  Attributes:
    - id: bigint, primary
    - employee_id: bigint, foreign(employees.id), cascadeOnDelete, required
    - reason: string(255), required
    - starts_on: date, required
    - ends_on: date, required
    - created_at, updated_at: timestamp
  Casts: starts_on, ends_on => 'date'
  Relationships: belongsTo Employee via employee_id
  Scope: scopeCovering(Builder $q, CarbonInterface $date) => where starts_on <= date AND ends_on >= date
```

### 2.5 Interventions

```
Model: Intervention
  Table: interventions
  Attributes:
    - id: bigint, primary
    - user_id: bigint, foreign(users.id), restrictOnDelete, required            (creator; legacy user_add)
    - category_id: bigint, foreign(categories.id), restrictOnDelete, required
    - status_id: bigint, foreign(statuses.id), restrictOnDelete, required       (legacy etat)
    - priority_id: bigint, foreign(priorities.id), restrictOnDelete, required
    - domain_id: bigint, foreign(domains.id), nullOnDelete, nullable
    - building_id: bigint, foreign(buildings.id), nullOnDelete, nullable
    - service_id: bigint, foreign(services.id), nullOnDelete, nullable
    - title: string(255), required                                              (intitule)
    - description: text, required                                              (descriptif)
    - assignment: text, nullable                                               (affectation)
    - solution: text, nullable
    - workflow_state: string(32), required, index                              (WorkflowState)
    - introduced_on: date, required                                            (date_introduction)
    - reminder_on: date, nullable                                              (date_rappel)
    - submitted_on: date, nullable                                             (soumis_le)
    - solved_on: date, nullable                                                (date_solution)
    - validated_on: date, nullable                                             (date_validation)
    - execution_on: date, nullable, index                                      (date_execution — "à réaliser à partir du")
    - labour_cost: decimal(9,2), nullable                                      (cout_main)
    - material_cost: decimal(9,2), nullable                                    (cout_materiel)
    - is_transmitted: boolean, default:false
    - is_assigned_to_private: boolean, default:false, index
    - needs_visit: boolean, default:false
    - is_archived: boolean, default:false, index
    - created_at, updated_at: timestamp
  Casts: workflow_state => WorkflowState::class ; *_on => 'date' ; labour_cost, material_cost => 'decimal:2' ; is_* , needs_visit => 'boolean'
  Relationships:
    - belongsTo: User via user_id (name: creator)
    - belongsTo: Category, Status, Priority, Domain, Building, Service
    - hasMany: FollowUp via intervention_id (ordered latest first in relation manager)
    - hasOne: FollowUp latestOfMany (name: latestFollowUp)
    - hasMany: Document via intervention_id
  Scopes:
    - scopeVisibleTo(Builder $q, User $user) — canonical visibility rule, §4.2
    - scopeActive(Builder $q) => is_archived = false AND is_assigned_to_private = false AND workflow_state != refused AND (execution_on IS NULL OR execution_on <= today)
    - scopePostponed(Builder $q) => is_archived = false AND execution_on > today
  Model event: `deleting` → iterate `$intervention->documents` (Eloquent) and delete each (Document's own `deleted` event removes the file), because DB cascades do not fire model events.

Model: FollowUp           (legacy suivis)
  Table: follow_ups
  Attributes:
    - id: bigint, primary
    - intervention_id: bigint, foreign(interventions.id), cascadeOnDelete, required
    - user_id: bigint, foreign(users.id), restrictOnDelete, required (author)
    - content: text, required
    - created_at, updated_at: timestamp
  Relationships: belongsTo Intervention ; belongsTo User via user_id (name: author)

Model: Document
  Table: documents
  Attributes:
    - id: bigint, primary
    - intervention_id: bigint, foreign(interventions.id), cascadeOnDelete, required
    - user_id: bigint, foreign(users.id), restrictOnDelete, required (uploader)
    - file_path: string(255), required        (path on the `local` disk)
    - original_name: string(255), required
    - mime_type: string(255), required
    - size: unsignedBigInteger, required       (bytes)
    - created_at, updated_at: timestamp
  Relationships: belongsTo Intervention ; belongsTo User via user_id (name: uploader)
  Model event: `deleted` → `Storage::disk('local')->delete($document->file_path)`
```

### 2.6 Planning

```
Model: PlanningEntry     (legacy intervention_planning)
  Table: planning_entries
  Attributes:
    - id: bigint, primary
    - team_id: bigint, foreign(teams.id), restrictOnDelete, required
    - user_id: bigint, foreign(users.id), restrictOnDelete, required   (creator)
    - village_id: bigint, foreign(villages.id), restrictOnDelete, required
    - building_id: bigint, foreign(buildings.id), nullOnDelete, nullable
    - location_detail: string(255), required      (street / place, normalized, see §3.2 rule)
    - description: text, required
    - starts_at: time, required
    - ends_at: time, required
    - is_eligible: boolean, required (no DB default)
    - created_at, updated_at: timestamp
  Casts: is_eligible => 'boolean'  (starts_at/ends_at stay strings "HH:MM:SS")
  Accessors:
    - duration_minutes: int => minutes between starts_at and ends_at
    - time_range: string => "HH:MM–HH:MM"
  Relationships:
    - belongsTo: Team, User (creator), Village, Building
    - hasMany: PlanningEntryDate via planning_entry_id (name: dates, ordered by date)
    - belongsToMany: Employee via employee_planning_entry

Model: PlanningEntryDate
  Table: planning_entry_dates
  Attributes:
    - id: bigint, primary
    - planning_entry_id: bigint, foreign(planning_entries.id), cascadeOnDelete, required
    - date: date, required, index
    - unique(planning_entry_id, date)
  Casts: date => 'date'
  Relationships: belongsTo PlanningEntry

Pivot table: employee_planning_entry
  - employee_id: foreign(employees.id), cascadeOnDelete
  - planning_entry_id: foreign(planning_entries.id), cascadeOnDelete
  - primary(employee_id, planning_entry_id)
```

### 2.7 Services

**`App\Services\InterventionWorkflow`** (constructor-injected `InterventionRecipients`). Every
public method: authorize with `Gate::forUser($actor)->authorize(<ability>, $intervention)` **first**
(throws `AuthorizationException`, no write, no mail), then `DB::transaction()` for the writes,
then send notifications (after commit). Spec in §4.3.

- `initialStateFor(User $creator): WorkflowState`
- `afterCreated(Intervention $intervention, User $creator): void` — notifications for a new intervention.
- `accept(Intervention $i, User $actor, ?string $message): void`
- `refuse(Intervention $i, User $actor, ?string $message): void`
- `requestInformation(Intervention $i, User $actor, string $message): void`
- `postpone(Intervention $i, User $actor, CarbonInterface $executionOn, ?string $message): void`
- `archive(Intervention $i, User $actor): void` / `unarchive(Intervention $i, User $actor): void`
- `addFollowUp(Intervention $i, User $actor, string $content): FollowUp`
- private `recordMessage(Intervention, User, ?string)` → creates a FollowUp only when the message is non-blank (trimmed).

**`App\Services\InterventionRecipients`** — returns `Collection<int, User>` (unique by id,
always `notifiable()`; the creator is included only if `notify_by_email` is true):
- `withRole(Role $role)` → `User::withRole($role)->notifiable()->get()`.
- Methods named after the cases in §4.3 table "Mail recipients".

**`App\Services\Planning\PlanningConflictFinder`**
- `find(array $dates, array $employeeIds, string $startsAt, string $endsAt, ?int $ignoreEntryId): Collection`
  - Normalizes `$dates` to `Y-m-d` strings (drop blanks, unique) and times to `H:i:s`.
  - Query: `PlanningEntry` with `dates` whereIn date, `employees` whereIn id, `starts_at < $endsAt` AND `ends_at > $startsAt` (strict: touching ranges like 12:00 end / 12:00 start do **not** conflict), excluding `$ignoreEntryId`.
  - Returns a collection of arrays `{employee: Employee, date: string Y-m-d, entry: PlanningEntry}` — one item per (employee, date, conflicting entry) with the employee actually in both entries and the date actually in both entries.

**`App\Services\Planning\PlanningWorkloadChecker`**
- `warningsFor(PlanningEntry $entry): array<int, string>` (call after save, relations fresh):
  - For each employee × date of the entry: sum `duration_minutes` of all entries on that date containing that employee; if > 540 → `"{full_name} : {total formatted H\hi} planifiées le {d/m/Y} (plus de 9 h)"`.
  - For each employee × date: if `Absence::covering($date)` exists for the employee → `"{full_name} est absent le {d/m/Y} ({reason})"`.

### 2.8 Rule

**`App\Rules\SpecificLocation`** (implements `Illuminate\Contracts\Validation\ValidationRule`).
Canonical normalization (shared with the field's `dehydrateStateUsing`, expose it as
`public static function normalize(?string $value): string` → `trim(preg_replace('/\s+/u', ' ', (string) $value))`):
- `$lower = mb_strtolower(self::normalize($value))`.
- Fail with `"Localisation trop générale : précisez une rue, un lieu ou un bâtiment."` when
  `preg_match('/^(marche|marche[- ]en[- ]famenne|villages?|entit[ée]|divers|tout|partout|commune)$/u', $lower)`
  OR `str_contains($lower, 'ensemble de la commune')` OR `str_contains($lower, 'commune de marche')`
  OR `str_contains($lower, 'villages')`.
- Values like "Rue du Parc 12", "Église de Marloie", "Cimetière de Hollogne" pass.

### 2.9 LDAP authentication

- `config/ldap.php` (new):
  ```php
  return [
      'hosts' => [env('LDAP_HOST', '127.0.0.1')],
      'port' => (int) env('LDAP_PORT', 389),
      'base_dn' => env('LDAP_BASE_DN'),
      'username' => env('LDAP_USERNAME'),
      'password' => env('LDAP_PASSWORD'),
      'use_tls' => (bool) env('LDAP_TLS', false),
      'timeout' => (int) env('LDAP_TIMEOUT', 5),
      'enabled' => (bool) env('LDAP_ENABLED', true),
  ];
  ```
  Add the keys (empty values) to `.env.example`; `phpunit.xml`: `<env name="LDAP_ENABLED" value="false"/>`.
- `App\Auth\DirectoryAuthenticator` — **interface**: `attempt(string $username, #[\SensitiveParameter] string $password): bool`.
- `App\Auth\LdapDirectoryAuthenticator implements DirectoryAuthenticator`:
  - Returns false immediately when `config('ldap.enabled')` is false or `$password === ''`.
  - `$connection = new \LdapRecord\Connection([...config('ldap') minus 'enabled']); $connection->connect();`
  - `$entry = $connection->query()->where('samaccountname', '=', $username)->where('objectclass', '=', 'person')->first();`
  - If no entry → false. Else `return $connection->auth()->attempt($entry['distinguishedname'][0], $password);`
  - Catch `\LdapRecord\LdapRecordException` (and `\Throwable` from connect) → `Log::warning('LDAP unavailable', ['message' => $e->getMessage()])`; return false.
  - Bind in `AppServiceProvider::register()`: `$this->app->bind(DirectoryAuthenticator::class, LdapDirectoryAuthenticator::class);`
- `App\Auth\DirectoryUserProvider extends Illuminate\Auth\EloquentUserProvider`:
  - Constructor: `(HasherContract $hasher, string $model, private DirectoryAuthenticator $directory)`.
  - `private bool $validatedByDirectory = false;`
  - `validateCredentials($user, $credentials)`: `$this->validatedByDirectory = false;` if `$this->directory->attempt($user->username, (string) $credentials['password'])` → set flag true, return true; else `return parent::validateCredentials($user, $credentials)` (parent returns false when the local password is null).
  - `rehashPasswordIfRequired($user, $credentials, $force = false)`: return early if `$this->validatedByDirectory` or `$user->getAuthPassword() === null`; else parent. (Prevents the AD password being written as the local hash by `SessionGuard::attemptWhen()`.)
  - Register in `AppServiceProvider::boot()`: `Auth::provider('directory', fn (Application $app, array $config) => new DirectoryUserProvider($app['hash'], $config['model'], $app->make(DirectoryAuthenticator::class)));`
  - `config/auth.php` → `'providers' => ['users' => ['driver' => 'directory', 'model' => App\Models\User::class]]`.
- Login page `App\Filament\Pages\Auth\Login` (existing) — override:
  - `getEmailFormComponent()` → `TextInput::make('username')->label("Nom d'utilisateur")->required()->autocomplete('username')->autofocus()`.
  - `getCredentialsFromFormData(array $data): array` → `['username' => $data['username'], 'password' => $data['password']]`.
  - `throwFailureValidationException(): never` → `ValidationException::withMessages(['data.username' => __('filament-panels::auth/pages/login.messages.failed')])`.
  - `mount()` local prefill: `'username' => 'admin'` instead of email.
  - Keep everything else (rate limit, timebox, MFA) from the parent.
- Profile page (`->profile()`): leave enabled; users may set a local fallback password (rule `Password::defaults()`).

---

## 3. Resources

Panel changes (`App\Providers\Filament\AdminPanelProvider`):
- `->databaseNotifications()` (export completion notifications).
- `->navigationGroups([NavigationGroup::make('Interventions'), NavigationGroup::make('Planning'), NavigationGroup::make('Paramètres')->collapsed(), NavigationGroup::make('Administration')->collapsed()])` (`Filament\Navigation\NavigationGroup`).
- Remove `FilamentInfoWidget::class` from `->widgets()`.

All resources follow the existing structure (`Resource` + `Schemas/{Model}Form` +
`Tables/{Models}Table` + `Pages/*`; `Schemas/{Model}Infolist` for `--view`). Imports for icons:
`Filament\Support\Icons\Heroicon`. Date display format: `->date('d/m/Y')`; datetime `->dateTime('d/m/Y H:i')`.

### 3.1 InterventionResource

```
Resource: InterventionResource
  Command: php artisan make:filament-resource Intervention --view --no-interaction
  Location: App\Filament\Resources\Interventions\InterventionResource
  Docs: https://filamentphp.com/docs/5.x/resources/overview
  Navigation: Group "Interventions", Icon Heroicon::OutlinedWrenchScrewdriver, Sort 1
  Labels: modelLabel "intervention", pluralModelLabel "interventions"
  RecordTitleAttribute: title
  GloballySearchableAttributes: [title, description, assignment]
  getEloquentQuery(): parent::getEloquentQuery()->visibleTo(auth()->user())
  getNavigationBadge(): count of interventions awaiting the current user (see tab "a_valider" rule), null when 0
  getNavigationBadgeColor(): 'warning'
  Relations: FollowUpsRelationManager, DocumentsRelationManager
  Pages: index '/', create '/create', view '/{record}', edit '/{record}/edit'
```

**Form** (`Schemas\InterventionForm`) — Columns: 1

```
Section: Demande
  Component: Filament\Schemas\Components\Section   Docs: https://filamentphp.com/docs/5.x/schemas/sections
  Columns: 2
  Fields:
    Field: title
      Component: Filament\Forms\Components\TextInput   Docs: https://filamentphp.com/docs/5.x/forms/text-input
      Validation: required, min:5, max:255
      Config: ->label('Intitulé'), ->columnSpanFull()
    Field: description
      Component: Filament\Forms\Components\Textarea    Docs: https://filamentphp.com/docs/5.x/forms/textarea
      Validation: required
      Config: ->label('Description'), ->rows(5), ->columnSpanFull()
    Field: category_id
      Component: Filament\Forms\Components\Select      Docs: https://filamentphp.com/docs/5.x/forms/select
      Validation: required
      Config: ->label('Catégorie'), ->relationship('category', 'name', fn (Builder $q) => $q->orderBy('name')), ->default(fn (): ?int => Category::where('name', 'Intervention')->value('id')), ->native(false)
    Field: priority_id
      Component: Filament\Forms\Components\Select
      Validation: required
      Config: ->label('Priorité'), ->relationship('priority', 'name', fn (Builder $q) => $q->orderBy('level')), ->default(fn (): ?int => Priority::where('name', 'Normal')->value('id'))
    Field: status_id
      Component: Filament\Forms\Components\Select
      Validation: required, plus rule below
      Config: ->label('État'),
              ->relationship('status', 'name', fn (Builder $q, ?Intervention $record) => $q->when(! auth()->user()->hasAnyRole(Role::Admin, Role::Redacteur), fn (Builder $q) => $q->where(fn (Builder $q) => $q->where('is_initial', true)->when($record, fn (Builder $q) => $q->orWhere('id', $record->status_id))))->orderBy('position')),
              ->default(fn (): ?int => Status::where('is_initial', true)->value('id')),
              ->rules([fn (?Intervention $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void { if (auth()->user()->hasAnyRole(Role::Admin, Role::Redacteur)) { return; } $allowed = Status::where('is_initial', true)->pluck('id')->push($record?->status_id)->filter(); if (! $allowed->contains((int) $value)) { $fail("Vous ne pouvez choisir que l'état initial."); } }])
      Rule: Admin/Redacteur may pick any status; other users may pick the initial status or keep the record's current status (unchanged save must pass).
    Field: domain_id
      Component: Filament\Forms\Components\Select
      Validation: nullable
      Config: ->label('Type'), ->relationship('domain', 'name', fn (Builder $q) => $q->orderBy('name')), ->searchable(), ->preload()
    Field: building_id
      Component: Filament\Forms\Components\Select
      Validation: nullable
      Config: ->label('Bâtiment'), ->relationship('building', 'name', fn (Builder $q) => $q->orderBy('name')), ->searchable(), ->preload()
    Field: service_id
      Component: Filament\Forms\Components\Select
      Validation: nullable
      Config: ->label('Service'), ->relationship('service', 'name', fn (Builder $q) => $q->orderBy('name'))
    Field: introduced_on
      Component: Filament\Forms\Components\DatePicker   Docs: https://filamentphp.com/docs/5.x/forms/date-time-picker
      Validation: required, date
      Config: ->label("Date d'introduction"), ->default(now()), ->native(false), ->displayFormat('d/m/Y')
    Field: reminder_on
      Component: Filament\Forms\Components\DatePicker
      Validation: nullable, date
      Config: ->label('Date de rappel'), ->native(false), ->displayFormat('d/m/Y')

Section: Affectation
  Component: Filament\Schemas\Components\Section
  Columns: 2
  Fields:
    Field: assignment
      Component: Filament\Forms\Components\Textarea
      Validation: nullable
      Config: ->label('Affectation'), ->rows(3), ->columnSpanFull()
    Field: execution_on
      Component: Filament\Forms\Components\DatePicker
      Validation: nullable, date
      Config: ->label('À réaliser à partir du'), ->native(false), ->displayFormat('d/m/Y')
    Field: submitted_on
      Component: Filament\Forms\Components\DatePicker
      Validation: nullable, date
      Config: ->label('Soumis le'), ->native(false), ->displayFormat('d/m/Y')
    Field: is_transmitted
      Component: Filament\Forms\Components\Toggle   Docs: https://filamentphp.com/docs/5.x/forms/toggle
      Validation: boolean
      Config: ->label('Transmis')
    Field: is_assigned_to_private
      Component: Filament\Forms\Components\Toggle
      Validation: boolean
      Config: ->label('Affecté à un privé')
    Field: needs_visit
      Component: Filament\Forms\Components\Toggle
      Validation: boolean
      Config: ->label("Besoin d'une visite"), ->helperText('Une visite sur place est nécessaire')

Section: Solution et coûts
  Component: Filament\Schemas\Components\Section
  Columns: 2
  Collapsible: yes ; ->collapsed(fn (string $operation): bool => $operation === 'create')
  Fields:
    Field: solution
      Component: Filament\Forms\Components\Textarea
      Validation: nullable
      Config: ->label('Solution'), ->rows(4), ->columnSpanFull()
    Field: solved_on
      Component: Filament\Forms\Components\DatePicker
      Validation: nullable, date
      Config: ->label('Date de solution'), ->native(false), ->displayFormat('d/m/Y')
    Field: labour_cost
      Component: Filament\Forms\Components\TextInput
      Validation: nullable, numeric, min:0, max:9999999.99
      Config: ->label("Coût main d'œuvre"), ->numeric(), ->step(0.01), ->prefix('€')
    Field: material_cost
      Component: Filament\Forms\Components\TextInput
      Validation: nullable, numeric, min:0, max:9999999.99
      Config: ->label('Coût matériel'), ->numeric(), ->step(0.01), ->prefix('€')
```

Pages:
- `CreateIntervention::mutateFormDataBeforeCreate(array $data)`: set `user_id = auth()->id()`,
  `workflow_state = app(InterventionWorkflow::class)->initialStateFor(auth()->user())`. Never read
  these from the form.
- `CreateIntervention::afterCreate()`: `app(InterventionWorkflow::class)->afterCreated($this->record, auth()->user())`.
- `CreateIntervention::getRedirectUrl()`: view page of the record.
- `EditIntervention`: header actions `ViewAction`, `DeleteAction` (default authorization via policy).
- `ViewIntervention`: header actions (in this order) `EditAction`, `ActionGroup` "Validation"
  (`Heroicon::OutlinedCheckBadge`, label 'Validation', button style `->button()`) containing
  Accept / Refuse / RequestInformation / Postpone, then Archive, Unarchive, Print PDF (§3.1 actions).

**Table** (`Tables\InterventionsTable`)

```
Default sort: ->defaultSort(fn (Builder $q) => $q->orderByDesc(Priority::select('level')->whereColumn('priorities.id', 'interventions.priority_id'))->orderBy('introduced_on'))
Record URL: view page
Columns:
  Column: id
    Component: Filament\Tables\Columns\TextColumn   Docs: https://filamentphp.com/docs/5.x/tables/columns/text
    Config: ->label('N°'), ->sortable(), ->searchable(isIndividual: false)
  Column: title
    Component: Filament\Tables\Columns\TextColumn
    Config: ->label('Intitulé'), ->searchable(['title', 'description', 'assignment']), ->sortable(), ->limit(60), ->description(fn (Intervention $record): ?string => $record->building?->name)
  Column: priority.name
    Component: Filament\Tables\Columns\TextColumn
    Config: ->label('Priorité'), ->badge(), ->color(fn (Intervention $record): string => match ($record->priority->level) { 3 => 'danger', 1 => 'gray', default => 'info' })
  Column: status.name
    Component: Filament\Tables\Columns\TextColumn
    Config: ->label('État'), ->badge(), ->color('gray')
  Column: workflow_state
    Component: Filament\Tables\Columns\TextColumn
    Config: ->label('Validation'), ->badge()   (enum supplies label/color/icon)
  Column: introduced_on
    Component: Filament\Tables\Columns\TextColumn
    Config: ->label('Introduite le'), ->date('d/m/Y'), ->sortable()
  Column: execution_on
    Component: Filament\Tables\Columns\TextColumn
    Config: ->label('À réaliser le'), ->date('d/m/Y'), ->sortable(), ->toggleable(isToggledHiddenByDefault: true)
  Column: domain.name
    Component: Filament\Tables\Columns\TextColumn
    Config: ->label('Type'), ->toggleable()
  Column: creator.name
    Component: Filament\Tables\Columns\TextColumn
    Config: ->label('Encodé par'), ->toggleable()
  Column: latestFollowUp.content
    Component: Filament\Tables\Columns\TextColumn
    Config: ->label('Dernier suivi'), ->limit(50), ->toggleable()
  Column: is_transmitted
    Component: Filament\Tables\Columns\IconColumn   Docs: https://filamentphp.com/docs/5.x/tables/columns/icon
    Config: ->label('Transmis'), ->boolean(), ->toggleable(isToggledHiddenByDefault: true)

Filters:
  Filter: status
    Component: Filament\Tables\Filters\SelectFilter   Docs: https://filamentphp.com/docs/5.x/tables/filters/select
    Config: ->label('État'), ->relationship('status', 'name'), ->multiple()
  Filter: priority
    Component: Filament\Tables\Filters\SelectFilter
    Config: ->label('Priorité'), ->relationship('priority', 'name')
  Filter: domain
    Component: Filament\Tables\Filters\SelectFilter
    Config: ->label('Type'), ->relationship('domain', 'name'), ->searchable(), ->preload()
  Filter: building
    Component: Filament\Tables\Filters\SelectFilter
    Config: ->label('Bâtiment'), ->relationship('building', 'name'), ->searchable(), ->preload()
  Filter: category
    Component: Filament\Tables\Filters\SelectFilter
    Config: ->label('Catégorie'), ->relationship('category', 'name')
  Filter: creator
    Component: Filament\Tables\Filters\SelectFilter
    Config: ->label('Encodé par'), ->relationship('creator', 'name'), ->searchable(), ->preload()
  Filter: workflow_state
    Component: Filament\Tables\Filters\SelectFilter
    Config: ->label('Validation'), ->options(WorkflowState::class)
  Filter: introduced_between
    Component: Filament\Tables\Filters\Filter   Docs: https://filamentphp.com/docs/5.x/tables/filters/custom
    Form: ->form([DatePicker::make('from')->label('Introduite entre le'), DatePicker::make('until')->label('et le')])
    Config: ->query(fn (Builder $query, array $data): Builder => $query
              ->when($data['from'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('introduced_on', '>=', $date))
              ->when($data['until'] ?? null, fn (Builder $q, string $date): Builder => $q->whereDate('introduced_on', '<=', $date)))
  Filter: needs_visit
    Component: Filament\Tables\Filters\TernaryFilter   Docs: https://filamentphp.com/docs/5.x/tables/filters/ternary
    Config: ->label("Besoin d'une visite")

Record actions: ViewAction, EditAction, ActionGroup [Accept, Refuse, RequestInformation, Postpone, Archive, Unarchive] (Icon Heroicon::EllipsisVertical)
Toolbar actions:
  - ExportAction (header) — Filament\Actions\ExportAction, ->exporter(InterventionExporter::class), ->label('Exporter (Excel)'), ->formats([ExportFormat::Xlsx, ExportFormat::Csv]) ; Docs https://filamentphp.com/docs/5.x/actions/export
  - BulkActionGroup [ PrintSelectedPdf bulk action (below), DeleteBulkAction (->authorizeIndividualRecords('delete')) ]
```

List page tabs (`ListInterventions::getTabs()`, `Filament\Schemas\Components\Tabs\Tab`):

| Key | Label | Query (`->modifyQueryUsing`) | Visible | Badge |
| --- | --- | --- | --- | --- |
| `actives` (default) | En cours | `->active()` | all | — |
| `a_valider` | À valider | Admin: `workflow_state = admin_checking OR auteur_checking`; Auteur (non-admin): `workflow_state = auteur_checking`; always `is_archived = false` | user is Admin or Auteur | count |
| `reportees` | Reportées | `->postponed()` | all | — |
| `prive` | Affectées à un privé | `is_assigned_to_private = true AND is_archived = false` | all | — |
| `archives` | Archives | `is_archived = true` | all | — |
| `refusees` | Refusées | `workflow_state = refused` | all | — |

Tabs apply on top of `getEloquentQuery()` (role visibility), so a Contributeur on "Refusées"
only sees their own refused items.

**Actions** (each extracted as `App\Filament\Resources\Interventions\Actions\{Name}::make(): Action`,
used both in the table row group and the View page header). Common: `Imports: Filament\Support\Icons\Heroicon`;
all call `InterventionWorkflow` which re-authorizes server-side; on success send a Filament
`Notification::make()->success()`; on `AuthorizationException` / `InvalidWorkflowTransition`
the action must not catch it silently — let Filament show the 403 / use `->halt()` with a danger
notification for `InvalidWorkflowTransition` (create `App\Exceptions\InvalidWorkflowTransition`).

```
Action: AcceptInterventionAction
  Component: Filament\Actions\Action   Docs: https://filamentphp.com/docs/5.x/actions/modals
  Location: table row (group) + view page header (group)
  Label: 'Accepter' ; Icon: Heroicon::Check ; Color: success
  Authorization: ->authorize('accept')   (hidden when unauthorized)
  Modal: Heading "Accepter l'intervention"
    Field: message — Filament\Forms\Components\Textarea, Validation: nullable, max:5000, Config: ->label('Message (facultatif)'), ->rows(4)
  Behavior: app(InterventionWorkflow::class)->accept($record, auth()->user(), $data['message'] ?? null)
  Notification: "L'intervention a été acceptée."

Action: RefuseInterventionAction
  Label 'Refuser' ; Icon Heroicon::XMark ; Color danger ; ->authorize('refuse')
  Modal: Heading "Refuser l'intervention" ; Field message (Textarea, nullable, max:5000)
  Behavior: workflow->refuse(...)
  Notification: "L'intervention a été refusée."

Action: RequestInformationAction
  Label "Plus d'infos" ; Icon Heroicon::QuestionMarkCircle ; Color warning ; ->authorize('requestInformation')
  Modal: Field message — Textarea, Validation: required, max:5000, Config: ->label('Informations demandées'), ->rows(4)
  Behavior: workflow->requestInformation($record, auth()->user(), $data['message'])
  Notification: "La demande d'informations a été envoyée."

Action: PostponeInterventionAction
  Label 'Reporter' ; Icon Heroicon::CalendarDays ; Color primary ; ->authorize('postpone')
  Modal:
    Field: execution_on — Filament\Forms\Components\DatePicker, Validation: required, date, after:today, Config: ->label('À réaliser à partir du'), ->native(false), ->minDate(now()->addDay())
    Field: message — Textarea, nullable, max:5000
  Behavior: workflow->postpone($record, auth()->user(), CarbonImmutable::parse($data['execution_on']), $data['message'] ?? null)
  Notification: "L'intervention a été reportée."

Action: ArchiveInterventionAction
  Label 'Archiver' ; Icon Heroicon::ArchiveBox ; Color gray ; ->authorize('archive')
  Confirmation: ->requiresConfirmation(), modalDescription "L'intervention sera archivée et un mail sera envoyé."
  Behavior: workflow->archive($record, auth()->user())
  Notification: "L'intervention a été archivée."

Action: UnarchiveInterventionAction
  Label 'Désarchiver' ; Icon Heroicon::ArrowUturnLeft ; Color gray ; ->authorize('unarchive') ; ->requiresConfirmation()
  Behavior: workflow->unarchive(...)
  Notification: "L'intervention a été désarchivée."

Action: PrintInterventionPdfAction (view page header only)
  Label 'PDF' ; Icon Heroicon::DocumentArrowDown ; Color gray ; ->authorize('view')
  Config: ->url(fn (Intervention $record): string => route('exports.interventions.pdf', ['ids' => $record->id])), ->openUrlInNewTab()

Action: PrintSelectedPdfBulkAction
  Component: Filament\Actions\BulkAction   Location: bulk (in BulkActionGroup)
  Label 'Imprimer en PDF' ; Icon Heroicon::DocumentArrowDown ; ->deselectRecordsAfterCompletion()
  Behavior: $livewire->redirect(route('exports.interventions.pdf', ['ids' => $records->pluck('id')->implode(',')]))
```

**Infolist** (`Schemas\InterventionInfolist`) — Columns: 3

```
Section: Demande (ColumnSpan: 2, Columns: 2) — Filament\Schemas\Components\Section
  Entry: title — Filament\Infolists\Components\TextEntry, ->label('Intitulé'), ->columnSpanFull(), ->weight(FontWeight::Bold)  (Filament\Support\Enums\FontWeight)
  Entry: description — TextEntry, ->label('Description'), ->columnSpanFull(), ->prose()
  Entry: assignment — TextEntry, ->label('Affectation'), ->columnSpanFull(), ->placeholder('—')
  Entry: solution — TextEntry, ->label('Solution'), ->columnSpanFull(), ->placeholder('—')
  Entry: labour_cost — TextEntry, ->label("Coût main d'œuvre"), ->money('EUR'), ->placeholder('—')
  Entry: material_cost — TextEntry, ->label('Coût matériel'), ->money('EUR'), ->placeholder('—')
Section: Statut (ColumnSpan: 1) — Section
  Entry: id — TextEntry ->label('Numéro')
  Entry: workflow_state — TextEntry ->label('Validation'), ->badge()
  Entry: status.name — TextEntry ->label('État'), ->badge()
  Entry: priority.name — TextEntry ->label('Priorité'), ->badge()
  Entry: category.name, domain.name ('Type'), building.name ('Bâtiment'), service.name ('Service') — TextEntry, ->placeholder('—')
  Entry: introduced_on, reminder_on, submitted_on, execution_on, solved_on, validated_on — TextEntry ->date('d/m/Y'), ->placeholder('—'), labels "Introduite le", "Rappel le", "Soumis le", "À réaliser à partir du", "Solution le", "Validée le"
  Entry: is_transmitted, is_assigned_to_private, needs_visit, is_archived — Filament\Infolists\Components\IconEntry ->boolean(), labels "Transmis", "Affecté à un privé", "Visite nécessaire", "Archivée"
  Entry: creator.name — TextEntry ->label('Encodé par')
  Entry: created_at — TextEntry ->label('Créée le'), ->dateTime('d/m/Y H:i')
```
Docs: https://filamentphp.com/docs/5.x/infolists/text-entry, https://filamentphp.com/docs/5.x/infolists/icon-entry

**RelationManagers**

```
RelationManager: FollowUpsRelationManager
  Command: php artisan make:filament-relation-manager InterventionResource followUps content --no-interaction
  Location: App\Filament\Resources\Interventions\RelationManagers\FollowUpsRelationManager
  Relationship: followUps (hasMany FollowUp) ; Title: 'Suivis' ; default sort created_at desc
  Policy: FollowUpPolicy (create receives the owner intervention, see §4)
  Form:
    Field: content — Filament\Forms\Components\Textarea, Validation: required, max:10000, Config: ->label('Suivi'), ->rows(5), ->columnSpanFull()
  Table:
    Column: content — TextColumn ->label('Suivi'), ->wrap()
    Column: author.name — TextColumn ->label('Auteur')
    Column: created_at — TextColumn ->label('Date'), ->dateTime('d/m/Y H:i'), ->sortable()
  Header action: CreateAction ->label('Ajouter un suivi')
    ->using(fn (array $data, FollowUpsRelationManager $livewire): FollowUp => app(InterventionWorkflow::class)->addFollowUp($livewire->getOwnerRecord(), auth()->user(), $data['content']))
  Record actions: EditAction, DeleteAction (policy: author or Admin)
  Read-only: isReadOnly() false; actions hidden by policy for Lecteur

RelationManager: DocumentsRelationManager
  Command: php artisan make:filament-relation-manager InterventionResource documents original_name --no-interaction
  Location: App\Filament\Resources\Interventions\RelationManagers\DocumentsRelationManager
  Relationship: documents (hasMany Document) ; Title 'Pièces jointes'
  Form (create only):
    Field: file_path
      Component: Filament\Forms\Components\FileUpload   Docs: https://filamentphp.com/docs/5.x/forms/file-upload
      Validation: required, max 7 MB
      Config: ->label('Fichier'), ->disk('local'), ->directory(fn (DocumentsRelationManager $livewire): string => 'interventions/'.$livewire->getOwnerRecord()->getKey()), ->visibility('private'), ->storeFileNamesIn('original_name'), ->maxSize(7168), ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
  CreateAction ->label('Ajouter un document'), ->mutateDataUsing(fn (array $data): array => [...$data, 'user_id' => auth()->id(), 'mime_type' => Storage::disk('local')->mimeType($data['file_path']), 'size' => Storage::disk('local')->size($data['file_path'])])
  Table:
    Column: original_name — TextColumn ->label('Nom'), ->searchable()
    Column: mime_type — TextColumn ->label('Type'), ->toggleable(isToggledHiddenByDefault: true)
    Column: size — TextColumn ->label('Taille'), ->formatStateUsing(fn (int $state): string => Number::fileSize($state))
    Column: uploader.name — TextColumn ->label('Ajouté par')
    Column: created_at — TextColumn ->label('Ajouté le'), ->dateTime('d/m/Y H:i'), ->sortable()
  Record actions:
    Action: download — Filament\Actions\Action, Label 'Télécharger', Icon Heroicon::ArrowDownTray, ->authorize('view'), ->url(fn (Document $record): string => route('documents.download', $record)), ->openUrlInNewTab()
    DeleteAction (policy)
  No EditAction.
```

`DocumentDownloadController` (route `GET /documents/{document}/download`, name `documents.download`,
middleware `web`, `auth`): `Gate::authorize('view', $document)`; `return Storage::disk('local')->download($document->file_path, $document->original_name);`

### 3.2 PlanningEntryResource

```
Resource: PlanningEntryResource
  Command: php artisan make:filament-resource PlanningEntry --view --no-interaction
  Location: App\Filament\Resources\PlanningEntries\PlanningEntryResource
  Navigation: Group "Planning", Icon Heroicon::OutlinedCalendarDays, Sort 1, label "Planning"
  Labels: modelLabel "tâche planifiée", pluralModelLabel "planning"
  RecordTitleAttribute: description (getRecordTitle: "Tâche n°{id}")
  Authorization: PlanningEntryPolicy (§4)
  Pages: index, create, view '/{record}', edit '/{record}/edit'
```

**Form** — Columns: 1. Imports: `Filament\Schemas\Components\Utilities\Get`, `Filament\Schemas\Components\Utilities\Set`.

```
Section: Tâche (Columns: 2)
  Field: team_id
    Component: Filament\Forms\Components\Select
    Validation: required
    Config: ->label('Équipe'), ->relationship('team', 'name', fn (Builder $q) => $q->orderBy('name')), ->live(),
            ->afterStateUpdated(function (?string $state, Set $set, string $operation): void { if ($operation === 'create' && $state) { $set('is_eligible', (bool) Team::find($state)?->default_eligible); } })
    Reactive: on create only, changing the team sets is_eligible to the team's default (user can still change it). On edit, team change never touches is_eligible.
  Field: description
    Component: Filament\Forms\Components\Textarea
    Validation: required, min:5
    Config: ->label('Description (une seule mission)'), ->rows(3), ->columnSpanFull(), ->helperText('Une entrée = une seule mission. Scindez les tâches mixtes.')
  Field: is_eligible
    Component: Filament\Forms\Components\ToggleButtons   Docs: https://filamentphp.com/docs/5.x/forms/toggle-buttons
    Validation: required, boolean
    Config: ->label('Éligible (travail en équipe)'), ->boolean('Oui', 'Non'), ->inline(), ->required()
    Note: on create the initial state is null (no default) so the user or the team default must set it.

Section: Lieu (Columns: 2)
  Field: village_id
    Component: Filament\Forms\Components\Select
    Validation: required
    Config: ->label('Village'), ->relationship('village', 'name', fn (Builder $q) => $q->orderBy('name')), ->searchable(), ->preload()
  Field: building_id
    Component: Filament\Forms\Components\Select
    Validation: nullable
    Config: ->label('Bâtiment'), ->relationship('building', 'name', fn (Builder $q) => $q->orderBy('name')), ->searchable(), ->preload()
  Field: location_detail
    Component: Filament\Forms\Components\TextInput
    Validation: required, max:255, new SpecificLocation()
    Config: ->label('Rue / lieu précis'), ->columnSpanFull(), ->rules([new SpecificLocation()]), ->dehydrateStateUsing(fn (?string $state): string => SpecificLocation::normalize($state))

Section: Horaire et dates (Columns: 2)
  Field: starts_at
    Component: Filament\Forms\Components\TimePicker   Docs: https://filamentphp.com/docs/5.x/forms/date-time-picker
    Validation: required
    Config: ->label('Début'), ->seconds(false), ->native(true)
  Field: ends_at
    Component: Filament\Forms\Components\TimePicker
    Validation: required, after:starts_at, + overlap rule
    Config: ->label('Fin'), ->seconds(false), ->native(true), ->after('starts_at'),
            ->rules([fn (Get $get, ?PlanningEntry $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                $dates = collect($get('dates') ?? [])->pluck('date')->filter()->all();
                $conflicts = app(PlanningConflictFinder::class)->find($dates, (array) ($get('employees') ?? []), (string) $get('starts_at'), (string) $value, $record?->getKey());
                if ($conflicts->isNotEmpty()) { $fail('Chevauchement : '.$conflicts->take(5)->map(fn (array $c): string => sprintf('%s le %s avec la tâche n°%d (%s)', $c['employee']->full_name, Carbon::parse($c['date'])->format('d/m/Y'), $c['entry']->id, $c['entry']->time_range))->implode(' ; ')); }
            }])
  Field: dates
    Component: Filament\Forms\Components\Repeater   Docs: https://filamentphp.com/docs/5.x/forms/repeater
    Validation: minItems(1)
    Config: ->label('Dates'), ->relationship('dates'), ->schema([DatePicker::make('date')->label('Date')->required()->native(false)->displayFormat('d/m/Y')->distinct()]), ->minItems(1), ->defaultItems(1), ->grid(4), ->addActionLabel('Ajouter une date'), ->reorderable(false), ->columnSpanFull()
  Field: employees
    Component: Filament\Forms\Components\Select
    Validation: required (at least one)
    Config: ->label('Ouvriers'), ->relationship('employees', 'last_name', fn (Builder $q) => $q->orderBy('last_name')), ->getOptionLabelFromRecordUsing(fn (Employee $record): string => $record->full_name), ->multiple(), ->searchable(['last_name', 'first_name']), ->preload(), ->required(), ->columnSpanFull(),
            ->suffixAction(Action::make('addTeam')->label("Toute l'équipe")->icon(Heroicon::UserGroup)->visible(fn (Get $get): bool => filled($get('team_id')))->action(fn (Get $get, Set $set) => $set('employees', collect($get('employees'))->merge(Team::find($get('team_id'))?->employees()->pluck('employees.id') ?? [])->unique()->values()->all())))
    Reactive: the suffix action merges the selected team's employees into the selection.
```

Lifecycle path — **planning entry save** (Consistency spec):
- **Rule**: an employee may not have two entries on the same date whose `[starts_at, ends_at)` intervals intersect (strict `<`/`>`; touching is allowed). Only `PlanningConflictFinder::find()` implements it.
- **Stages**: form fill/hydration (edit loads dates + employees from relationships) → user edits → Filament validation runs the `ends_at` closure rule with the *current form state* of `dates`, `employees`, `starts_at` and the record id to ignore → on failure nothing is written (validation precedes `create`/`save` and relationship saving) → on success record, `dates` (repeater relationship) and `employees` (pivot) are saved → after-save warnings.
- **Consistency check**: saving an unchanged existing entry must pass (own id ignored). Changing an entry's times so that it now touches (ends 12:00 vs other starts 12:00) passes; 12:01 fails. Removing the conflicting employee from the selection makes it pass. Moving the date back to a conflicting date fails again.
- After save (`CreatePlanningEntry::afterCreate()` and `EditPlanningEntry::afterSave()`): `$warnings = app(PlanningWorkloadChecker::class)->warningsFor($this->record->fresh(['dates', 'employees']))`; if not empty → `Notification::make()->warning()->title('Points d’attention')->body(implode("\n", $warnings))->persistent()->send()`. Never blocks.
- `CreatePlanningEntry::mutateFormDataBeforeCreate()`: `user_id = auth()->id()`.
- `CreatePlanningEntry`: add form action "Créer et ajouter une autre" = Filament's built-in `getCreateAnotherFormAction()` (enabled by default; keep it).

**Table**

```
Default sort: created_at desc
Columns:
  Column: dates.date — TextColumn ->label('Date(s)'), ->date('d/m/Y'), ->listWithLineBreaks(), ->limitList(3), ->expandableLimitedList()
  Column: team.name — TextColumn ->label('Équipe'), ->badge(), ->color('gray'), ->sortable()
  Column: time_range — TextColumn ->label('Horaire'), ->state(fn (PlanningEntry $record): string => $record->time_range)
  Column: duration — TextColumn ->label('Durée'), ->state(fn (PlanningEntry $record): string => sprintf('%dh%02d', intdiv($record->duration_minutes, 60), $record->duration_minutes % 60))
  Column: description — TextColumn ->label('Description'), ->limit(60), ->searchable()
  Column: village.name — TextColumn ->label('Village'), ->sortable()
  Column: location_detail — TextColumn ->label('Lieu'), ->searchable(), ->description(fn (PlanningEntry $record): ?string => $record->building?->name)
  Column: employees.last_name — TextColumn ->label('Ouvriers'), ->badge(), ->separator(',') , ->limitList(4)
  Column: is_eligible — IconColumn ->label('Éligible'), ->boolean()
  Column: creator.name — TextColumn ->label('Encodé par'), ->toggleable(isToggledHiddenByDefault: true)
Filters:
  Filter: team — SelectFilter ->label('Équipe'), ->relationship('team', 'name')
  Filter: month — Filter, Docs https://filamentphp.com/docs/5.x/tables/filters/custom
    Form: ->form([DatePicker::make('month')->label('Mois')->native(false)->displayFormat('m/Y')->default(now()->startOfMonth())])
    Config: ->query(fn (Builder $q, array $data): Builder => $q->when($data['month'] ?? null, fn (Builder $q, string $m): Builder => $q->whereHas('dates', fn (Builder $d) => $d->whereBetween('date', [Carbon::parse($m)->startOfMonth()->toDateString(), Carbon::parse($m)->endOfMonth()->toDateString()]))))
  Filter: day — Filter, Form: DatePicker 'day' ->label('Jour'); Config: whereHas('dates', whereDate('date', $day))
  Filter: employee — SelectFilter ->label('Ouvrier'), ->relationship('employees', 'last_name'), ->getOptionLabelFromRecordUsing(fn (Employee $r) => $r->full_name), ->searchable(), ->preload()
  Filter: village — SelectFilter ->label('Village'), ->relationship('village', 'name')
  Filter: is_eligible — TernaryFilter ->label('Éligible')
Record actions: ViewAction, EditAction, DeleteAction (policy)
Header actions (list page `getHeaderActions()`): CreateAction, ExportPlanningPdfAction, ExportPlanningXlsxAction (§5)
Toolbar: BulkActionGroup [DeleteBulkAction ->authorizeIndividualRecords('delete')]
```

**Infolist** — Columns 2: TextEntry `team.name` (Équipe), `time_range` (Horaire, `->state(...)`),
`dates.date` (Dates, `->date('d/m/Y')->listWithLineBreaks()`), `village.name`, `building.name`
(`->placeholder('—')`), `location_detail` (Lieu), IconEntry `is_eligible` (`->boolean()`),
TextEntry `employees` with `->state(fn (PlanningEntry $record): string => $record->employees->pluck('full_name')->implode(', '))`
label 'Ouvriers', TextEntry `description` (`->columnSpanFull()->prose()`), `creator.name`, `created_at` (`->dateTime('d/m/Y H:i')`).

### 3.3 EmployeeResource

```
Resource: EmployeeResource
  Command: php artisan make:filament-resource Employee --no-interaction
  Location: App\Filament\Resources\Employees\EmployeeResource
  Navigation: Group "Planning", Icon Heroicon::OutlinedUsers, Sort 2 ; labels "ouvrier"/"ouvriers"
  RecordTitleAttribute: last_name ; GloballySearchable: [last_name, first_name]
  Authorization: EmployeePolicy (§4)
  Relations: AbsencesRelationManager
Form (Columns: 2):
  Field: last_name — TextInput, required, max:255, ->label('Nom')
  Field: first_name — TextInput, required, max:255, ->label('Prénom')
  Field: teams — Filament\Forms\Components\CheckboxList (Docs https://filamentphp.com/docs/5.x/forms/checkbox-list), Validation: required (min 1), Config: ->label('Équipe(s)'), ->relationship('teams', 'name'), ->columns(2), ->columnSpanFull()
Table:
  Column: last_name — TextColumn ->label('Nom'), ->sortable(), ->searchable()
  Column: first_name — TextColumn ->label('Prénom'), ->searchable()
  Column: teams.name — TextColumn ->label('Équipes'), ->badge()
  Column: absences_count — TextColumn ->label('Absences'), ->counts('absences'), ->toggleable()
  Filter: teams — SelectFilter ->relationship('teams', 'name'), ->label('Équipe')
  Default sort: last_name asc
  Record actions: EditAction, DeleteAction

RelationManager: AbsencesRelationManager
  Command: php artisan make:filament-relation-manager EmployeeResource absences reason --no-interaction
  Location: App\Filament\Resources\Employees\RelationManagers\AbsencesRelationManager
  Title 'Absences' ; default sort starts_on desc ; can create/edit/delete
  Form:
    Field: reason — TextInput, required, max:255, ->label('Raison')
    Field: starts_on — DatePicker, required, date, ->label('Du'), ->native(false)
    Field: ends_on — DatePicker, required, date, after_or_equal starts_on, ->label('Au'), ->native(false), ->afterOrEqual('starts_on')
  Table: reason (Raison), starts_on (Du, ->date('d/m/Y'), sortable), ends_on (Au, ->date('d/m/Y'))
```

### 3.4 Reference-data resources (simple / modal)

Each is `--simple` (ManageX page with modal create/edit). Location
`App\Filament\Resources\{Plural}\{Model}Resource`. Every one has:

```
Form (Columns: 1):
  Field: name — Filament\Forms\Components\TextInput, Validation: required, max:255, Config: ->label('Nom'), ->unique(ignoreRecord: true)
Table:
  Column: name — TextColumn ->label('Nom'), ->searchable(), ->sortable()
  Record actions: EditAction, DeleteAction
  Toolbar: BulkActionGroup [DeleteBulkAction]
```
`DeleteAction`/`DeleteBulkAction` on models referenced with `restrictOnDelete` will throw
`QueryException`; add `->before(...)` that halts with a danger notification
"Impossible de supprimer : élément utilisé." when the related count > 0 (Status, Priority,
Category: `interventions()->exists()`; Village, Team: `planningEntries()->exists()`).

| Resource | Group / Sort | Icon | Extra fields | Extra columns | Default sort | Policy |
| --- | --- | --- | --- | --- | --- | --- |
| StatusResource ("état"/"états") | Paramètres / 1 | Heroicon::OutlinedFlag | `position` TextInput ->integer()->minValue(0)->default(0) label 'Ordre'; `is_initial` Toggle label 'État initial (nouvelle demande)' | position, is_initial (IconColumn boolean) | position | ReferenceDataPolicy |
| PriorityResource ("priorité") | Paramètres / 2 | Heroicon::OutlinedBolt | `level` TextInput ->integer()->minValue(1)->maxValue(9) required, label 'Niveau (plus haut = plus urgent)' | level | level desc | ReferenceDataPolicy |
| CategoryResource ("catégorie") | Paramètres / 3 | Heroicon::OutlinedTag | — | — | name | ReferenceDataPolicy |
| DomainResource ("type") | Paramètres / 4 | Heroicon::OutlinedSquares2x2 | — | — | name | ReferenceDataPolicy |
| ServiceResource ("service") | Paramètres / 5 | Heroicon::OutlinedBuildingLibrary | — | — | name | ReferenceDataPolicy |
| BuildingResource ("bâtiment") | Paramètres / 6 | Heroicon::OutlinedBuildingOffice2 | `color` Filament\Forms\Components\ColorPicker, nullable, label 'Couleur' | color (Filament\Tables\Columns\ColorColumn) | name | ReferenceDataPolicy |
| VillageResource ("village") | Planning / 4 | Heroicon::OutlinedMapPin | — | — | name | VillagePolicy |
| TeamResource ("équipe") | Planning / 3 | Heroicon::OutlinedUserGroup | `default_eligible` Toggle label 'Éligible par défaut' helperText 'Valeur proposée pour les nouvelles tâches de cette équipe' | default_eligible (IconColumn boolean), employees_count (`->counts('employees')`) | name | TeamPolicy |

Register `ReferenceDataPolicy` explicitly in `AppServiceProvider::boot()`:
`Gate::policy(Status::class, ReferenceDataPolicy::class)` for Status, Priority, Category, Domain, Service, Building (Village uses `VillagePolicy`, auto-discovered).

### 3.5 UserResource (update existing)

Location `App\Filament\Resources\Users\UserResource`. Navigation: Group "Administration", label
"utilisateur"/"utilisateurs". Add `UserPolicy`. Global search: `[name, email, username]`.

Form changes (`Schemas\UserForm`, keep existing fields):
- **Add** `username` — TextInput, Validation: required, max:180, alpha_dash; Config: `->label("Nom d'utilisateur (annuaire)")`, `->unique(ignoreRecord: true)`, `->helperText('Identifiant Active Directory (sAMAccountName)')`. Place first.
- **Modify** `name` label 'Nom complet'; `email` label 'E-mail'.
- **Modify** `password`: no longer required on create (`->required(false)`, remove the CreateUser closure); label 'Mot de passe local (secours)'; helperText 'Laisser vide pour une connexion via l’annuaire uniquement'; keep `->rule(Password::default())`, `dehydrated(fn ($state) => filled($state))`, hashing.
- **Add** `roles` — Filament\Forms\Components\CheckboxList, Validation: required, array, min:1; Config: `->label('Rôles')`, `->options(Role::class)`, `->columns(2)`.
- **Add** `notify_by_email` — Toggle, label 'Recevoir les e-mails', default true.

Table changes: add `username` (searchable, sortable), `roles` (TextColumn `->badge()`, enum labels),
`notify_by_email` (IconColumn boolean). Add filter `roles` SelectFilter `->options(Role::class)`
`->query(fn (Builder $q, array $data) => $q->when($data['value'] ?? null, fn (Builder $q, string $role) => $q->whereJsonContains('roles', $role)))`.

---

## 4. Authorization

All policies live in `App\Policies`. A user with empty `roles` cannot access the panel at all
(`canAccessPanel`). "Creator" = `$intervention->user_id === $user->id`.

### 4.1 Reference data, teams, employees, users

```
ReferenceDataPolicy (Status, Priority, Category, Domain, Service, Building)
  viewAny/view/create/update/delete/deleteAny: user isAdmin()

VillagePolicy
  viewAny, view: canUsePlanning()
  create, update, delete, deleteAny: isAdmin()

TeamPolicy
  viewAny, view: canUsePlanning()
  create, update, delete, deleteAny: isAdmin()

EmployeePolicy (and Absence through the relation manager, which uses the owner's update ability)
  viewAny, view, create, update, delete, deleteAny: canUsePlanning()

UserPolicy
  viewAny, view, create, update, delete, deleteAny: isAdmin()
  delete: additionally user is not deleting themselves
```

### 4.2 Interventions — canonical visibility rule

`Intervention::scopeVisibleTo(Builder $q, User $user)`:
- Admin → no constraint.
- Otherwise OR-combine the clauses granted by each role the user has (a user with several roles
  gets the union):
  - Redacteur: `workflow_state = published` OR `user_id = user.id`
  - Auteur: `workflow_state = published` OR `user_id = user.id` OR `workflow_state = auteur_checking`
  - Contributeur: `user_id = user.id`
  - Lecteur: `workflow_state = published`
  - Planning only (no other role): no rows (`whereRaw('1 = 0')`).

`InterventionPolicy`:
```
viewAny: user has any of Admin, Redacteur, Auteur, Contributeur, Lecteur
view: Intervention::query()->visibleTo($user)->whereKey($intervention->getKey())->exists()   (single source of truth)
create: canCreateInterventions()
update: view($user, $i) AND ( isAdmin() OR hasRole(Redacteur) OR creator ) AND NOT only-Lecteur
delete: same as update
deleteAny: canCreateInterventions()
accept, refuse: NOT is_archived AND ( (state = auteur_checking AND hasAnyRole(Admin, Auteur)) OR (state = admin_checking AND isAdmin()) )
requestInformation: isAdmin() AND state = admin_checking AND NOT is_archived
postpone: isAdmin() AND state is pending (auteur_checking|admin_checking) AND NOT is_archived
archive: hasAnyRole(Admin, Redacteur) AND NOT is_archived AND state != refused
unarchive: hasAnyRole(Admin, Redacteur) AND is_archived
```
`FollowUpPolicy`:
```
create(User $user, Intervention $intervention): can view the intervention AND canCreateInterventions()   (Lecteur cannot)
  — wire in FollowUpsRelationManager via `canCreate(): bool` → auth()->user()->can('create', [FollowUp::class, $this->getOwnerRecord()])
update, delete: isAdmin() OR follow-up author
view, viewAny: can view the owner intervention
```
`DocumentPolicy`:
```
view: can view the intervention
create(User, Intervention): can view the intervention AND canCreateInterventions()  (wire like FollowUps)
delete: isAdmin() OR uploader OR (can update the intervention)
```
`PlanningEntryPolicy`:
```
viewAny, view, create: canUsePlanning()
update, delete: isAdmin() OR (canUsePlanning() AND creator)
deleteAny: canUsePlanning()
```

Field visibility: none restricted beyond the `status_id` option rule in §3.1.

### 4.3 Workflow (InterventionWorkflow) — states, transitions, mails

**Initial state** (`initialStateFor`, uses `workflowRole()` precedence):
Admin → `published`; Redacteur or Auteur → `admin_checking`; Contributeur → `auteur_checking`.

**Transitions** (authorization happens first through the policy abilities above):

| Method | From | Actor | To | Other writes |
| --- | --- | --- | --- | --- |
| accept | auteur_checking | Auteur (not Admin) | admin_checking | follow-up from message |
| accept | auteur_checking or admin_checking | Admin | published | `validated_on = today`; follow-up |
| refuse | auteur_checking | Auteur or Admin | refused | follow-up |
| refuse | admin_checking | Admin | refused | follow-up |
| requestInformation | admin_checking | Admin | auteur_checking if creator's `workflowRole()` is Contributeur or Auteur; stays admin_checking if Redacteur | follow-up (message required) |
| postpone | auteur_checking or admin_checking | Admin | published | `validated_on = today`, `execution_on = given date`; follow-up |
| archive | any except refused, not archived | Admin or Redacteur | published (forced) | `is_archived = true` |
| unarchive | archived | Admin or Redacteur | unchanged | `is_archived = false` |
| addFollowUp | any visible | creatorRoles | unchanged | creates FollowUp; `$intervention->touch()` |

If the source state does not match a row → throw `App\Exceptions\InvalidWorkflowTransition`
(cannot normally happen because the policy denies first). "Today" = `today()` at operation time.

**Mail recipients** (all `->notifiable()` users; de-duplicated by id; the actor is **not**
excluded; notifications implement `ShouldQueue`, channel `mail`, French subject/body, link to
the View page via `InterventionResource::getUrl('view', ['record' => $i])`):

| Event | Notification | Recipients |
| --- | --- | --- |
| created by Admin | InterventionCreated — subject "{title} a été ajoutée" | Admins + Redacteurs |
| created by Redacteur / Auteur | InterventionValidationRequested — "Une demande d'intervention à valider" | Admins |
| created by Contributeur | InterventionValidationRequested | Auteurs |
| accept by Auteur | InterventionDecided(result "acceptée") | Auteurs + creator ; **and** InterventionValidationRequested to Admins |
| accept by Admin | InterventionDecided("acceptée") | Admins + Redacteurs + (Auteurs if creator is Contributeur) + creator |
| postpone | InterventionDecided("reportée", executionOn) | same as accept by Admin |
| refuse by Admin | InterventionDecided("refusée") | Admins + Auteurs + (Redacteurs unless creator is Contributeur) + creator |
| refuse by Auteur | InterventionDecided("refusée") | Auteurs + creator |
| requestInformation | InterventionInformationRequested — "Besoin d'informations pour une intervention" | creator + (Auteurs if creator is Contributeur or Auteur) |
| archive | InterventionArchived — "Archivage de : {title}" | Admins + Redacteurs |
| addFollowUp | FollowUpAdded — "Ajout d'un suivi pour : {title}" | Admins + Redacteurs |

`InterventionDecided` body: "Votre demande d'intervention {title} a été {result}[ au {d-m-Y}]",
then the message (if any), then the link (only when result ≠ refusée).
Mail `replyTo` = actor email; `from` = `config('mail.from')`.

---

## 5. Exports

### 5.1 Interventions — XLSX/CSV (Filament exporter)

```
Exporter: InterventionExporter
  Location: App\Filament\Exports\InterventionExporter
  Model: App\Models\Intervention
  Docs: https://filamentphp.com/docs/5.x/actions/export
  Columns:
    id (Label 'Numéro') ; introduced_on ('Date', formatStateUsing fn (?CarbonInterface $s) => $s?->format('d/m/Y')) ;
    title ('Intitulé') ; assignment ('Affectation') ; domain.name ('Type') ; building.name ('Bâtiment') ;
    description ('Description') ; status.name ('État') ; priority.name ('Priorité') ;
    workflow_state ('Validation', formatStateUsing fn (WorkflowState $s) => $s->getLabel()) ;
    execution_on ('À réaliser le', d/m/Y) ; labour_cost ("Coût main d'œuvre") ; material_cost ('Coût matériel') ;
    creator.name ('Encodé par')
  Formats: XLSX, CSV
  Query: modifyQuery → $query->with(['domain', 'building', 'status', 'priority', 'creator']) (the action already exports the filtered table query, which includes visibleTo())
  getCompletedNotificationBody: French — "L'export de {n} intervention(s) est terminé."
```
Requires the queue worker (`QUEUE_CONNECTION=database`, `php artisan queue:listen` is already in `composer dev`).

### 5.2 Interventions — PDF

- Route `GET /exports/interventions/pdf` name `exports.interventions.pdf`, middleware `web, auth` (in `routes/web.php`).
- `InterventionPdfController`: parse `ids` query (comma-separated ints, max 500; 422 if empty/invalid);
  `$interventions = Intervention::query()->visibleTo($request->user())->whereKey($ids)->with([...])->orderBy('id')->get()`
  (ids the user cannot view are silently dropped — the same visibility rule); 404 if none remain.
- Render with `Spatie\LaravelPdf\Facades\Pdf::view('pdf.interventions', ['interventions' => $interventions, 'title' => 'Interventions'])->format('a4')->name('interventions-'.now()->format('Y-m-d').'.pdf')->download()`.
- View `resources/views/pdf/interventions.blade.php`: one block per intervention (N°, intitulé, état, priorité, type, bâtiment, dates, description, affectation, solution, derniers suivis), inline CSS only.

### 5.3 Planning — PDF (daily / monthly) and XLSX (monthly / yearly)

`PlanningExportRequest` (authorize: `$this->user()->canUsePlanning()`), rules:
- `team_id`: required, integer, exists:teams,id
- `mode`: required, in:day,month,year
- `date`: required_if:mode,day, date_format:Y-m-d
- `month`: required_if:mode,month, date_format:Y-m
- `year`: required_if:mode,year, integer, between:2000,2100

Period → `[from, to]`: day → that date; month → first..last day; year → Jan 1..Dec 31.
Entries: `PlanningEntry::where('team_id', ...)->whereHas('dates', fn ($q) => $q->whereBetween('date', [from, to]))->with(['dates', 'employees', 'village', 'building'])`, ordered by their earliest date in range then `starts_at`.

- Route `GET /exports/planning/pdf` name `exports.planning.pdf` → `PlanningPdfController`; `mode` must be day or month (422 for year).
  `Pdf::view('pdf.planning', [...])->landscape()->format('a4')->name("planning-{team-slug}-{period}.pdf")->download()`.
  View lists each entry: dates (in range), horaire, durée, village + lieu + bâtiment, éligible, ouvriers (suffix "(abs)" when `isAbsentOn` that date — for month mode use each date), description.
- Route `GET /exports/planning/xlsx` name `exports.planning.xlsx` → `PlanningXlsxController`; `mode` must be month or year (422 for day).
  `App\Exports\PlanningMatrixXlsx::build(Team $team, CarbonInterface $from, CarbonInterface $to, string $title): string` writes a temp file (`storage_path('app/tmp/'.Str::uuid().'.xlsx')`) with OpenSpout:
  ```
  $writer = new \OpenSpout\Writer\XLSX\Writer(); $writer->openToFile($path);
  Row 1: ["Planning {team} — {title}"]
  Row 2: []
  Row 3 (header): Date(s) | Description | Village | Lieu | Bâtiment | Début | Fin | Durée (h) | Éligible | <one column per employee full_name, sorted by last_name>
  One row per entry: dates in range "d/m/Y" joined ", " | description (truncate 120) | village | location_detail | building or "" | HH:MM | HH:MM | decimal hours (round 2) | "Oui"/"Non" | 1 in each assigned employee column, "" otherwise
  Last row: "Total heures" in col A, and per employee column the sum of duration hours × number of dates-in-range of entries containing them
  $writer->close();
  ```
  Controller returns `response()->download($path, "planning-{team-slug}-{period}.xlsx")->deleteFileAfterSend()`.
  Employees set = union of employees across the exported entries.

Filament header actions on `ListPlanningEntries`:
```
Action: ExportPlanningPdfAction
  Component: Filament\Actions\Action   Location: list page header   Icon Heroicon::DocumentArrowDown   Label 'PDF'
  Authorization: ->authorize('viewAny', PlanningEntry::class)
  Modal schema:
    Field: team_id — Select, required, ->options(Team::orderBy('name')->pluck('name', 'id'))
    Field: mode — Filament\Forms\Components\Radio, required, ->options(['day' => 'Jour', 'month' => 'Mois']), ->default('month'), ->inline(), ->live()
    Field: date — DatePicker, required when mode=day, ->visible(fn (Get $get) => $get('mode') === 'day')
    Field: month — DatePicker ->displayFormat('m/Y'), required when mode=month, ->visible(fn (Get $get) => $get('mode') === 'month')
  Behavior: $livewire->redirect(route('exports.planning.pdf', ['team_id' => ..., 'mode' => ..., 'date' => Y-m-d or omitted, 'month' => Y-m or omitted]))

Action: ExportPlanningXlsxAction
  Same pattern, Label 'Excel', Icon Heroicon::TableCells, mode options ['month' => 'Mois', 'year' => 'Année'], year field TextInput ->integer() default now()->year
  Behavior: redirect to route('exports.planning.xlsx', [...])
```

---

## 6. Widgets

None in this phase (dashboard keeps `AccountWidget`).

---

## 7. Tests

Prerequisites (verified installed): Pest 5, `pestphp/pest-plugin-livewire` (`Pest\Livewire\livewire`),
`pestphp/pest-plugin-laravel`, in-memory SQLite + `RefreshDatabase` (tests/Pest.php). `TestCase`
logs in an Admin (after §2.2 change). For other roles call `actingAs(User::factory()->contributeur()->create())`.
Fakes: `Notification::fake()`, `Pdf::fake()` (`Spatie\LaravelPdf\Facades\Pdf`), and bind a fake
`DirectoryAuthenticator` (`$this->app->instance(DirectoryAuthenticator::class, new class implements DirectoryAuthenticator { ... })`).
Seed lookups in `beforeEach` where needed with factories (do not rely on seeders).
Create files with `php artisan make:test --pest {Name}`. Run focused: `php artisan test --compact tests/Feature/<File>.php`.
Update existing `UserResourceTest` (username + roles now required; password optional) and `LoginTest`
(username field). Expected values below are derived by hand — never by calling the implementation.

### 7.1 Authentication (`DirectoryLoginTest`)
- AD fake returns true for (`jdoe`, `ad-secret`); local user `jdoe` with local password `local-pass-12345`: login with `ad-secret` succeeds; user's stored password hash is **unchanged** afterwards (no rehash of the AD password).
- AD fake returns false: login with `local-pass-12345` succeeds (fallback); with `wrong` fails with error on `data.username`.
- User with `password = null` and AD false → login fails.
- Username not present locally but AD fake returns true for it → login fails (local user required).
- User with `roles = []` and valid credentials → login fails (canAccessPanel false).

### 7.2 Intervention visibility & policy (`InterventionVisibilityTest`)
Fixture (asymmetric): users A(Admin), R(Redacteur), Au(Auteur), C1, C2 (Contributeur), L(Lecteur), P(Planning only).
Interventions: i1 published by A; i2 auteur_checking by C1; i3 admin_checking by R; i4 admin_checking by Au; i5 refused by C2; i6 published by C2.
Expected `ListInterventions` (tab: refusées + all tabs combined, assert via `->assertCanSeeTableRecords` / `assertCanNotSeeTableRecords` on the right tab):
- A: all six.
- R: i1, i3, i6 (not i2, i4, i5).
- Au: i1, i2, i4, i6 (not i3, i5).
- C1: i2 only. C2: i5, i6.
- L: i1, i6. P: cannot access the resource (403 on index).
- View page direct access: C1 → i6 is 403; L → i3 is 403.
- Edit: C1 can edit i2, cannot edit i6 (403); R can edit i1; L cannot edit i1.

### 7.3 Intervention create (`InterventionCreateTest`)
- Contributeur creates → `workflow_state = auteur_checking`, `user_id = C`; Notification `InterventionValidationRequested` sent to notifiable Auteurs only (an Auteur with `notify_by_email=false` gets nothing).
- Auteur creates → `admin_checking`, mail to Admins. Redacteur → `admin_checking`. Admin → `published` and `InterventionCreated` to Admins + Redacteurs.
- User with roles [Contributeur, Admin] creates → `published` (precedence).
- Submitted form data containing `workflow_state` / `user_id` is ignored (fill those keys; assert stored values come from the rule).
- Status rule: Contributeur choosing "En cours" → error on `status_id`; choosing "Nouveau" passes; Contributeur editing own intervention whose status is "En cours" (set by Admin) and saving unchanged passes; Redacteur may choose "Clôturé".
- Validation dataset: `title` required, min:5, max:255; `description` required; `category_id`, `priority_id`, `status_id` required; `labour_cost` numeric, min:0; `introduced_on` required.

### 7.4 Workflow actions (`InterventionWorkflowTest`)
Use `callAction(TestAction::make('accept')->table($record), data: [...])` on the list and `callAction('accept')` on the View page.
- Auteur accepts i(auteur_checking by C1) with message "OK chef" → state `admin_checking`, `validated_on` null, one FollowUp by Auteur with "OK chef"; `InterventionDecided` to Auteurs + C1, `InterventionValidationRequested` to Admins.
- Admin accepts the same item from `auteur_checking` → `published`, `validated_on = today` (freeze time `2026-03-10`, assert `2026-03-10`).
- Accept with blank message creates no FollowUp.
- Auteur cannot accept an `admin_checking` item: action hidden **and** calling `InterventionWorkflow::accept()` directly throws `AuthorizationException`, state unchanged, `Notification::assertNothingSent()`.
- Refuse by Admin of an item created by Contributeur → `refused`; recipients Admins + Auteurs + creator, **no** Redacteurs; item still exists in DB.
- Refuse by Admin of an item created by Redacteur → recipients include Redacteurs.
- Request information (Admin) without message → form error `message` required; on item by Contributeur → `auteur_checking`; on item by Redacteur → stays `admin_checking`; recipients per §4.3.
- Postpone with `execution_on = today` → error (after:today); with tomorrow → `published`, `execution_on` = tomorrow; the item then appears in tab "Reportées" and not in "En cours"; day after tomorrow (travel) it appears in "En cours".
- Archive by Redacteur of an `admin_checking` item → `is_archived = true`, state forced `published`, `InterventionArchived` to Admins + Redacteurs; Contributeur creator: archive action hidden and direct service call throws.
- Unarchive restores `is_archived = false`, keeps state.
- Archived items: accept/refuse actions hidden.

### 7.5 Follow-ups & documents (`InterventionRelationsTest`)
- FollowUpsRelationManager renders for i (`ownerRecord`, `pageClass` ViewIntervention); creating sets `user_id` = actor, touches intervention `updated_at` (freeze time, compare), sends `FollowUpAdded` to Admins + Redacteurs.
- Lecteur: create action hidden; Contributeur can edit own follow-up, cannot edit another user's (action hidden).
- Documents: `Storage::fake('local')`; upload `UploadedFile::fake()->create('plan.pdf', 100, 'application/pdf')` → row with `original_name = plan.pdf`, mime `application/pdf`, size > 0, file exists under `interventions/{id}/`; 8 MB file → validation error; deleting the document removes the file; deleting the intervention removes all its files.
- `GET documents.download` as a user who cannot view the intervention → 403; as a viewer → 200 with `Content-Disposition` containing `plan.pdf`.

### 7.6 Planning (`PlanningEntryTest`)
Fixture: team T (default_eligible = true), employees E1, E2 in T, E3 not in T; village V.
- Overlap boundaries (existing entry X: E1, 2026-04-15, 07:00–12:00):
  - new entry E1 2026-04-15 12:00–16:00 → passes (touching).
  - new entry E1 2026-04-15 11:59–16:00 → error on `ends_at` mentioning "E1 … le 15/04/2026 avec la tâche n°{X.id}"; nothing written (`assertDatabaseCount('planning_entries', 1)`).
  - same times with E2 only → passes (different employee). Same times on 2026-04-16 → passes (different date).
  - new entry containing X entirely (06:00–16:00) → error; entry inside X (09:00–10:00) → error.
  - entry with dates [2026-04-14, 2026-04-15] where only the 15th conflicts → error.
- Editing X and saving unchanged → passes (own id ignored). Editing X to 13:00–17:00 while another entry Y(E1, 15/04, 14:00–15:00) exists → error; then removing E1 from X → passes.
- Eligibility: on create, selecting team T sets `is_eligible = true` (assertSchemaStateSet after `->fillForm(['team_id' => T->id])`); selecting team U (default false) then back to T → true again (roundtrip); user sets false then saves → stored false. On edit, changing team does not change is_eligible. `is_eligible = null` → required error.
- Location: dataset — "Marche", " marche-en-famenne ", "Villages", "Commune de Marche ( R-L_G-H )", "ensemble de la commune", "Divers" → error on `location_detail`; "Rue du Parc 12", "Église de Marloie" pass; "  Rue   du  Parc  " is stored as "Rue du Parc".
- `dates` repeater: zero items → error; duplicate date → distinct error (use `Repeater::fake()`).
- After-save warnings: E1 has existing 07:00–12:00 and 12:00–16:30 on the same day → saving the second sends a warning notification containing "9h30" (assert `assertNotified()` with title "Points d’attention"); an absence for E2 covering the date → warning contains "E2 … est absent".
- "Toute l'équipe" suffix action adds E1 and E2, not E3, keeping already selected E3.
- Policy: Planning user can create; Planning user cannot edit another user's entry (403), Admin can; Contributeur (no Planning) gets 403 on index.
- Filters: month filter 2026-04 shows entries with any date in April only (fixtures in March/April/May); employee filter E3 shows only entries with E3.

### 7.7 Exports (`ExportsTest`)
- `Pdf::fake()`; GET `exports.interventions.pdf?ids=i1,i3` as Contributeur C1 who can view neither → 404; as Admin → 200, `Pdf::assertViewIs('pdf.interventions')`, `Pdf::assertSee([i1->title, i3->title])`; as Redacteur with ids i1,i2 → 200 and `Pdf::assertRespondedWithPdf(fn (PdfBuilder $pdf): bool => $pdf->isDownload() && str_contains($pdf->html, $i1->title) && ! str_contains($pdf->html, $i2->title))` (`Spatie\LaravelPdf\PdfBuilder`).
- Planning PDF: mode=year → 422; missing team → 422; Contributeur → 403; Planning user mode=month → 200 with entries of that team/month only.
- Planning XLSX month: response is a download named `planning-{slug}-2026-04.xlsx`; open with `OpenSpout\Reader\XLSX\Reader` and assert header row contains employee names and an entry row has `1` under the assigned employee and `""` under the other; total row sums hours correctly (fixture: E1 in 2 entries of 4h and 3.5h, entry 1 on 2 dates → 11.5).
- Interventions exporter: `ExportAction` exists on ListInterventions (`->assertActionExists('export')`); `InterventionExporter::getColumns()` labels include 'Numéro', 'Intitulé', 'Bâtiment' (no queued-export run in tests).

### 7.8 Reference data & users
- Non-admin (Redacteur) → 403 on StatusResource / UserResource index; Planning user can view TeamResource and VillageResource lists but create action is hidden.
- `name` unique validation on Status (create duplicate → `unique` error; edit unchanged → passes).
- Deleting a Status used by an intervention → halted with danger notification, row still exists.
- UserResource: create with roles [] → error on `roles`; create without password → success and `password` is null; username unique.

---

## 8. Checklist for the implementing agent

- Read `.ai/rules` if it exists (per AGENTS.md) before coding; follow the `filament-development`, `laravel-best-practices`, `testing-best-practices` skills in `.agents/skills`.
- Use only `Filament\Actions\*` actions, `->schema()` for action modals, `->form()` for custom filters, `toolbarActions()` (never `bulkActions()`), `->live()` (never `->reactive()`), `Filament\Schemas\Components\Utilities\Get|Set`.
- Never trust client data for `user_id`, `workflow_state`, `validated_on`, `mime_type`, `size`.
- Authorization precedes writes and mails in every workflow method.
- Run `vendor/bin/pint --dirty --format agent` and the focused test files; then `composer phpstan` and fix new errors.
- Report any checks that could not be completed (e.g. Browsershot/Chrome missing locally — PDF tests use `Pdf::fake()`).
