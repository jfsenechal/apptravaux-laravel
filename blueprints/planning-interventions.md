# Interventions attached to planning entries

A planning entry ("tâche planifiée") can be linked to the interventions it responds to.
The link is optional and many-to-many: an entry can have several interventions, and an
intervention can be attached to several entries.

## Usage

- **Create / edit form**: the "Interventions" section has a multiple select, searchable by
  number or title ("intitulé"). Nothing is listed until the user types.
- **View page**: the attached interventions are listed as `N°123 — Intitulé`, each linking to
  the intervention.

## Rules

| Case | Behaviour |
| --- | --- |
| Visibility | Users only find, attach and see the interventions allowed by `Intervention::visibleTo()`. Submitting any other id is a validation error. |
| Attached intervention the user may not see | Not shown to them, and kept when they save the entry. |
| Archived interventions | Not found by the search, but stay attached and can be removed. |
| User with the planning role only | The section is hidden, on the form and on the view page. |
| Who can change the links | Whoever can edit the entry: its creator or an admin (`PlanningEntryPolicy::update()`). |
| Deleting an entry or an intervention | Only the links are removed with it; the other record is kept. |

## Implementation

- **Table**: `intervention_planning_entry` (`intervention_id`, `planning_entry_id`), composite
  primary key, both foreign keys cascading on delete.
- **Relationship**: `PlanningEntry::interventions()`. There is no inverse on `Intervention`.
- **Label**: `Intervention::label()`.
- **Form**: `PlanningEntryForm::selectableInterventions()` holds the visibility and archive
  rules. The archive filter applies to searches only: applied everywhere, it would hide the
  archived interventions already attached.
- **View page**: `PlanningEntryInfolist::visibleInterventions()`.
- **Legacy import**: nothing is imported into this table, but `--purge` empties it.
- **Tests**: the `interventions` group in `tests/Feature/PlanningEntryTest.php`.

Deployment requires `php artisan migrate`.

## Not covered

- The PDF and XLSX exports and the planning list do not show the attached interventions.
- The intervention page does not show the planning entries it is attached to.
