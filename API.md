# Task API for the Android app

Reference for the mobile app that shows the workers **all** their tasks, eligible or not. Eligible tasks also have a **Retour** button to send feedback. Planners can also manage tasks with it.

- [Quick start](#quick-start)
- [Conventions](#conventions)
- [Signing in](#signing-in)
- [The task object](#the-task-object)
- [Reading the tasks](#reading-the-tasks)
- [Sending feedback](#sending-feedback)
- [Managing tasks (planners)](#managing-tasks-planners)
- [Interventions (users)](#interventions-users)
- [Follow-ups and documents](#follow-ups-and-documents)
- [Errors](#errors)
- [Android setup](#android-setup)
- [Suggested screens](#suggested-screens)

## Quick start

| Method and path | Who | Purpose |
| --- | --- | --- |
| `POST /login/workers` | worker | Send the shared code, get the list of workers |
| `POST /login/worker` | worker | Sign in as the worker picked in the list |
| `POST /login/password` | planner | Sign in with username and password |
| `GET /me` | both | Current account |
| `POST /logout` | both | Revoke the token of this device |
| `GET /tasks` | both | List tasks |
| `GET /tasks/{id}` | both | One task |
| `PUT /tasks/{id}/feedback` | both | Send the real date and duration |
| `POST /tasks` | planner | Create a task |
| `PUT /tasks/{id}` | planner | Replace a task |
| `DELETE /tasks/{id}` | planner | Delete a task |
| `GET /task-options` | planner | Choices for the task form |
| `GET /interventions` | user | List interventions, with the filters of the panel |
| `GET /interventions/{id}` | user | One intervention |
| `GET /intervention-options` | user | Choices for the intervention filters |

All paths start with `/api/v1`. To try it with curl:

```bash
BASE=http://localhost:8000/api/v1

curl -X POST $BASE/login/workers \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"code":"depot-2027"}'

curl -X POST $BASE/login/worker \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"code":"depot-2027","employee_id":1,"device_name":"curl"}'

curl "$BASE/tasks?from=2026-04-13&to=2026-04-19" \
  -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN"
```

The shared code is the `WORKER_ACCESS_CODE` value of the server's `.env`. While it is empty, the worker login is closed.

## Conventions

- Requests and responses are JSON. Send `Accept: application/json` on every request.
- Every endpoint except the logins needs `Authorization: Bearer <token>`.
- Dates are `YYYY-MM-DD`, without a time or time zone. Map them to `LocalDate`.
- `expires_at` is the only timestamp. It is in UTC, for example `2027-06-15T08:59:11.000000Z`.
- Durations are whole minutes.
- Single objects and lists are wrapped in `data`. The login response is the exception.

There are two kinds of account:

| `type` | Signs in with | Sees | Can do |
| --- | --- | --- | --- |
| `worker` | Shared code, then their name | Only the tasks they are assigned to | Send feedback on eligible tasks |
| `user` | Username and password | Every task | Create tasks; change, delete and report on their own tasks (all tasks for an administrator) |

`id` is only unique within a type: worker 1 and user 1 are different people.

## Signing in

### Worker

All the workers share one code. The login has two steps:

1. The worker types the code. The app sends it to `POST /login/workers` and shows the list of workers.
2. The worker taps their name. The app sends the code again, with the chosen `employee_id`, to `POST /login/worker` and gets the token.

Keep the code in memory between the two steps only, never on disk.

#### `POST /login/workers`

```json
{ "code": "depot-2027" }
```

| Field | Rules |
| --- | --- |
| `code` | Required, up to 255 characters |

Response `200`, sorted by name:

```json
{ "data": [{ "id": 2, "name": "Bernard Marie" }, { "id": 1, "name": "Dupont Alain" }] }
```

A wrong code returns `422` with `errors.code`.

#### `POST /login/worker`

```json
{ "code": "depot-2027", "employee_id": 1, "device_name": "Samsung A54" }
```

| Field | Rules |
| --- | --- |
| `code` | Required, the same shared code |
| `employee_id` | Required, an `id` from the list |
| `device_name` | Required, up to 255 characters. `Build.MODEL` is a good value. |

Response `200`:

```json
{
  "token": "1|YaegTn7wkjj4...",
  "expires_at": "2027-06-15T08:59:11.000000Z",
  "account": {
    "type": "worker",
    "id": 1,
    "name": "Dupont Alain",
    "can_manage_tasks": false,
    "can_view_interventions": false,
    "can_create_interventions": false
  }
}
```

Store the whole token, including the number and the `|`. It lasts 180 days and cannot be refreshed: the person signs in again.

A wrong code returns `422` with `errors.code`. A worker removed in the meantime returns `422` with `errors.employee_id`: reload the list.

Anyone who has the code can sign in as any worker. Change the code if it leaks out of the team.

#### Personal PIN (kept aside)

`POST /login/pin` with `{ "pin": "04718263", "device_name": "Samsung A54" }` still works: the PIN alone identifies the worker. Its buttons are hidden in the admin panel for now (see `ViewEmployee`), so new PINs cannot be generated there. The app does not need it.

### Planner: `POST /login/password`

```json
{ "username": "mdupuis", "password": "...", "device_name": "Pixel 8", "code": "123456" }
```

`code` is only needed by users who enabled two-factor authentication, so use two steps:

1. Send the username and password without `code`.
2. If the response is `422` with `errors.code`, ask for the 6-digit code and send everything again.

The response is the same as for a worker, with `"type": "user"`. Wrong credentials return `422` with `errors.username`. A user with neither the task role nor an intervention role gets `403`.

### Login limits

Only failed attempts (`422`) count, including those with a missing or badly formatted field.

| Login | Limit |
| --- | --- |
| Shared code (both steps together) | 5 failures per minute and 30 per hour, per IP address |
| PIN | 5 failures per minute and 30 per hour, per IP address |
| Password | 5 failures per minute per username and IP address, 30 per minute per IP address |

Over the limit, the response is `429`, even with the right code. Wait for the number of seconds in the `Retry-After` header. Phones on the same Wi-Fi share the limit, so do not send an empty code.

### `GET /me`

Returns the account, here wrapped in `data`:

```json
{ "data": { "type": "worker", "id": 1, "name": "Dupont Alain", "can_manage_tasks": false, "can_view_interventions": false, "can_create_interventions": false } }
```

Call it when the app starts to check that the token still works.

### `POST /logout`

Returns `204` without a body. Only the token used for the request is revoked.

### When a token stops working

Any request returns `401` once the token has expired or been revoked. Changing the shared code does **not** sign out the devices already signed in. Generating a new PIN for a worker, or removing it, signs out all their devices. On `401`, delete the stored token and show the login screen.

## The task object

```json
{
  "id": 1,
  "date": "2026-04-15",
  "period": "morning",
  "period_label": "Matin",
  "description": "Taille des haies",
  "locations": ["Rue du Parc 12", "Dépôt"],
  "team": { "id": 1, "name": "Voirie" },
  "category": { "id": 1, "name": "Espaces verts" },
  "employees": [{ "id": 1, "name": "Dupont Alain" }],
  "is_eligible": true,
  "duration_minutes": null,
  "feedback_comment": null,
  "has_feedback": false,
  "feedback_by": null,
  "can": { "update": false, "delete": false, "give_feedback": true }
}
```

| Field | Type | Notes |
| --- | --- | --- |
| `id` | integer | |
| `date` | date | Planned day, then the actual day once feedback is sent |
| `period` | string | `morning`, `afternoon` or `full_day` |
| `period_label` | string | French label to display |
| `description` | string | |
| `locations` | list of strings | Can be empty |
| `team` | object or null | |
| `category` | object or null | Read-only in the API |
| `employees` | list | Assigned workers, sorted by name |
| `is_eligible` | boolean | Only eligible tasks accept feedback |
| `duration_minutes` | integer or null | Real duration, null until feedback is sent |
| `feedback_comment` | string or null | Comment sent with the feedback |
| `has_feedback` | boolean | |
| `feedback_by` | object or null | The worker who sent the latest feedback. Null if there is none or if a planner entered it |
| `can` | object | What the signed-in account may do with this task |

Show the **Retour** button when `can.give_feedback` is true. It is always false for a task that is not eligible: display that task without the button.

Use `can` to show or hide buttons instead of repeating the rules in the app. `can.give_feedback` stays true after feedback is sent, because it can be corrected, and is also true for future tasks. Use `has_feedback` and `date` to tell these cases apart.

## Reading the tasks

### `GET /tasks`

With `from` and `to`, returns all the tasks of the period that the account can see, **eligible or not**. This is the request for the main screen. Do not send `awaiting_feedback` there: it hides the tasks that are not eligible.

| Parameter | Rules |
| --- | --- |
| `from`, `to` | Dates, both included. Required unless `awaiting_feedback=1`. `to` cannot be before `from`. |
| `awaiting_feedback` | `1` returns only eligible tasks without feedback, dated today or earlier. |
| `per_page` | 1 to 100, default 50 |
| `page` | Default 1 |

> **Send `1` or `0` for `awaiting_feedback`, not `true` or `false`.** The text `true` in a URL is rejected with `422`. In Retrofit, declare the parameter as `Int`.

Tasks are sorted by date. Within a day, morning and full-day tasks come before afternoon ones.

```json
{
  "data": [ { "id": 1, "date": "2026-04-15", "...": "..." } ],
  "links": { "first": "...", "last": "...", "prev": null, "next": null },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 50, "total": 1, "...": "..." }
}
```

Load the next page while `meta.current_page < meta.last_page`. A worker's week usually fits on one page; a planner's may not.

"Today" is calculated in UTC on the server, so just after midnight in Belgium the new day's tasks are not yet in the `awaiting_feedback` list.

### `GET /tasks/{id}`

Returns `{ "data": { task } }`. A worker gets `404` for a task they are not assigned to, exactly as if it did not exist.

## Sending feedback

### `PUT /tasks/{id}/feedback`

```json
{ "date": "2026-04-15", "duration_minutes": 135, "feedback_comment": "Haie plus longue que prévu" }
```

| Field | Rules |
| --- | --- |
| `date` | Required. The day the work was really done. |
| `duration_minutes` | Required, 1 to 1440 |
| `feedback_comment` | Optional, up to 2000 characters. Leaving it out or sending `null` clears the previous comment. |

Returns `200` with the updated task in `data`. Planners also get `warnings` (see below).

Good to know for the form:

- `date` **replaces the date of the task**. Prefill it with the current `date` of the task, and tell the worker if they change it: the task moves to that day for everybody.
- The server accepts a future date, so block it in the app.
- There is one feedback per task, not one per worker. A coworker's feedback replaces the previous one and its `feedback_by`. Show the existing duration before letting someone overwrite it.
- Sending the same feedback twice is harmless, so the app can retry after a network error.
- Feedback can be corrected but not removed with the API.

| Error | Reason |
| --- | --- |
| `403` | The task is not eligible, or the planner did not create it |
| `404` | The worker is not assigned to the task, or it was deleted |
| `422` | Invalid date, duration or comment |

## Managing tasks (planners)

Only show these features when `account.can_manage_tasks` is true. Workers get `403`.

### `GET /task-options`

```json
{
  "data": {
    "periods": [{ "value": "morning", "label": "Matin" }],
    "teams": [{ "id": 1, "name": "Voirie", "default_eligible": false, "employee_ids": [1] }],
    "employees": [{ "id": 1, "name": "Dupont Alain" }],
    "locations": ["Dépôt"]
  }
}
```

When a team is chosen, the form can preselect its `employee_ids` and set `is_eligible` to its `default_eligible`. The server does not do it. `locations` are suggestions: other text is accepted and is suggested next time.

### `POST /tasks` and `PUT /tasks/{id}`

```json
{
  "date": "2026-05-15",
  "period": "morning",
  "is_eligible": true,
  "description": "Tonte du terrain",
  "locations": ["Dépôt"],
  "team_id": 1,
  "employee_ids": [1]
}
```

| Field | Rules |
| --- | --- |
| `date` | Required |
| `period` | Required: `morning`, `afternoon` or `full_day` |
| `is_eligible` | Required boolean |
| `description` | Required, at least 5 characters |
| `locations` | Optional list, up to 255 characters each |
| `team_id` | Optional |
| `employee_ids` | Required, at least one worker, no duplicates |

Creating returns `201`, updating returns `200`:

```json
{
  "data": { "id": 4, "...": "..." },
  "warnings": ["Dupont Alain est absent le 15/05/2026 (Congé)"]
}
```

- `PUT` replaces the task. Send every field: leaving out `locations` or `team_id` **clears** it. `PATCH` behaves the same way.
- `warnings` do not block: the task is saved. They report an absent worker or more than 9 hours in a day. Show them after saving.
- Overlaps do block. A worker cannot have two tasks in the same period of a day, and a full day overlaps both halves. The response is `422` with a message to display in `errors.period`:

```json
{
  "message": "Chevauchement : Dupont Alain avec la tâche n°4 (Matin)",
  "errors": { "period": ["Chevauchement : Dupont Alain avec la tâche n°4 (Matin)"] }
}
```

### `DELETE /tasks/{id}`

Returns `204` without a body.

The category of a task and its linked interventions can only be changed in the admin panel.

## Interventions (users)

Only for users signed in with `POST /login/password` who have an intervention role (administrator, rédacteur, auteur, contributeur or lecteur). Show these screens when `account.can_view_interventions` is true. Workers and users without such a role get `403`. Lecteurs can only read. The other roles can also create, update and delete, as in the panel. Show the "Nouvelle intervention" button only when `account.can_create_interventions` is true; for an existing intervention, use its `can_update` and `can_delete`. Validation decisions (accept, refuse, request information, postpone) and archiving stay in the admin panel.

Each user sees the same interventions as in the panel: everything for an administrator; the validated ones, plus their own and those awaiting an auteur, for the other roles.

### The intervention object

```json
{
  "id": 12,
  "title": "Fuite au toit",
  "description": "...",
  "assignment": null,
  "solution": null,
  "priority": { "id": 3, "name": "Urgent", "level": 3 },
  "status": { "id": 1, "name": "En cours" },
  "workflow_state": "published",
  "workflow_state_label": "Validé",
  "domain": { "id": 2, "name": "Toiture" },
  "category": { "id": 1, "name": "Travaux" },
  "building": { "id": 5, "name": "Hôtel de ville" },
  "service": null,
  "creator": { "id": 4, "name": "Marie Dupuis" },
  "introduced_on": "2026-03-10",
  "reminder_on": null,
  "execution_on": null,
  "submitted_on": null,
  "solved_on": null,
  "labour_cost": null,
  "material_cost": "45.00",
  "is_transmitted": false,
  "is_assigned_to_private": false,
  "needs_visit": false,
  "is_archived": false,
  "can_update": true,
  "can_delete": true
}
```

`domain`, `building`, `service`, the costs and the dates other than `introduced_on` can be null. The costs are strings with two decimals. Show the edit and delete buttons only when `can_update` and `can_delete` are true.

### `GET /interventions`

The same filters as the interventions table of the panel. Every parameter is optional and they combine.

**Without any filter, the defaults of the panel's main list apply**: the "Intervention" category, validated, not archived, not assigned to a private company, and without the postponed ones. Sending any filter turns all the defaults off, so send the ones you still want. To list everything the user can see, send one filter empty, for example `GET /interventions?keyword=`. `sort`, `per_page` and `page` are not filters: they keep the defaults.

| Parameter | Panel filter | Rules |
| --- | --- | --- |
| `id` | Numéro | Integer |
| `keyword` | Mot clef | Searched in the title, description and assignment |
| `status[]` | État | One or more status ids: `status[]=1&status[]=2` |
| `priority` | Priorité | Priority id |
| `introduced_from`, `introduced_until` | Introduite du / au | Dates, both included |
| `is_assigned_to_private` | Affectée à un privé | `1` or `0` |
| `domain` | Type | Domain id |
| `creator` | Encodé par | User id |
| `building` | Bâtiment | Building id |
| `workflow_state` | Validation | `auteur_checking`, `admin_checking`, `published` or `refused` |
| `category` | Catégorie | Category id |
| `is_archived` | Archivée | `1` or `0` |
| `postponed` | Afficher les reportées / tab Reportées | `1`: only the postponed ones (not archived, to do after today). `0`: without them |
| `awaiting_validation` | Tab À valider | `1`: only those waiting for the decision of this user |
| `sort` | Column sort | `id`, `title`, `priority`, `introduced_on` or `execution_on`; prefix with `-` for descending, e.g. `-introduced_on` |
| `per_page`, `page` | | 1 to 100, default 50 |

As for the tasks, send `1` or `0`, not `true` or `false`. Without `sort`, the list is sorted as in the panel: highest priority first, then the oldest. The response is paginated like `GET /tasks`, and the `links` keep the filters.

```bash
curl "$BASE/interventions?status[]=1&status[]=2&is_archived=0&keyword=toit" \
  -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN"
```

### `GET /interventions/{id}`

Returns `{ "data": { intervention } }`, or `403` if the user cannot see it.

### `GET /intervention-options`

The choices for the filters and the form: `statuses` (with `is_initial`), `priorities` (with `level`), `workflow_states` (`value` and `label`), `domains`, `categories`, `buildings`, `services` and `creators`, each with `id` and `name`.

`can_pick_any_status` tells the form which statuses to offer, the same way as the panel:

- `true` (administrators and rédacteurs): every status.
- `false` (the other roles): on create, only the statuses with `is_initial: true`. On update, those plus the intervention's current `status.id`, so the user can keep it.

Another status is refused with `422` and `errors.status_id`: "Vous ne pouvez choisir que l'état initial."

`defaults` gives the values the panel preselects in a new intervention: `category_id` ("Intervention"), `priority_id` ("Normal") and `status_id` (the initial status). Any of them can be null.

### `POST /interventions` and `PUT /interventions/{id}`

```json
{
  "title": "Fuite au toit de la salle",
  "description": "De l'eau coule dans la salle de réunion.",
  "category_id": 1,
  "priority_id": 2,
  "status_id": 1,
  "domain_id": null,
  "building_id": 5,
  "service_id": null,
  "introduced_on": "2026-03-10",
  "reminder_on": null,
  "assignment": "Équipe toiture",
  "execution_on": null,
  "submitted_on": null,
  "is_transmitted": false,
  "is_assigned_to_private": false,
  "needs_visit": true,
  "solution": null,
  "solved_on": null,
  "labour_cost": null,
  "material_cost": 45
}
```

| Field | Rules |
| --- | --- |
| `title` | Required, 5 to 255 characters |
| `description` | Required |
| `category_id`, `priority_id` | Required |
| `status_id` | Required. Administrators and rédacteurs can pick any status. The other roles can only pick an initial status (`is_initial`), or keep the current one on update |
| `domain_id`, `building_id`, `service_id` | Optional |
| `introduced_on` | Required date, `YYYY-MM-DD` |
| `reminder_on`, `execution_on`, `submitted_on`, `solved_on` | Optional dates, `YYYY-MM-DD` |
| `assignment`, `solution` | Optional text |
| `is_transmitted`, `is_assigned_to_private`, `needs_visit` | Optional booleans, false when left out |
| `labour_cost`, `material_cost` | Optional, 0 to 9999999.99, at most 2 decimals |

Creating returns `201`, updating returns `200`, both with `{ "data": { intervention } }`.

- The creator is the signed-in user. The validation step depends on the creator's role, as in the panel: an administrator's intervention is validated at once; a rédacteur's or an auteur's waits for an administrator; a contributeur's waits for an auteur. The same people get an email.
- `workflow_state` and `is_archived` cannot be sent: they change only through the panel's validation and archive actions.
- `PUT` replaces the intervention. Send every field: leaving one out **clears** it. `PATCH` behaves the same way.
- Administrators and rédacteurs can change every intervention they can see. Auteurs and contributeurs can change only their own. Otherwise the response is `403`.

### `DELETE /interventions/{id}`

Returns `204` without a body. The documents of the intervention are deleted with it. Same rights as for updating.

## Follow-ups and documents

The "Suivis" and "Pièces jointes" tabs of an intervention. The same users as in the panel:

- **Reading:** anyone who can see the intervention. Otherwise `403`, also for workers.
- **Adding:** a user with `account.can_create_interventions`, on any intervention they can see. Lecteurs get `403`.
- **Changing and deleting:** follow the `can_update` and `can_delete` of each item.

An id that belongs to another intervention returns `404`.

### The follow-up object

```json
{
  "id": 7,
  "content": "Matériel commandé",
  "author": { "id": 4, "name": "Marie Dupuis" },
  "created_at": "2026-03-10T10:30:00+01:00",
  "updated_at": "2026-03-10T10:30:00+01:00",
  "can_update": true,
  "can_delete": true
}
```

Administrators can change and delete every follow-up; the other users only their own.

### `GET /interventions/{id}/follow-ups`

Returns `{ "data": [ follow-up ] }`, newest first, without pagination.

### `POST /interventions/{id}/follow-ups` and `PUT /interventions/{id}/follow-ups/{followUpId}`

```json
{ "content": "Matériel commandé" }
```

`content` is required, up to 10000 characters. Creating returns `201`, updating `200`, both with `{ "data": { follow-up } }`. As in the panel, adding a follow-up sends an email to the administrators and rédacteurs.

### `DELETE /interventions/{id}/follow-ups/{followUpId}`

Returns `204` without a body.

### The document object

```json
{
  "id": 3,
  "original_name": "fuite.jpg",
  "mime_type": "image/jpeg",
  "size": 482113,
  "is_image": true,
  "is_pdf": false,
  "file_url": "https://example.org/api/v1/interventions/12/documents/3/file",
  "uploader": { "id": 4, "name": "Marie Dupuis" },
  "created_at": "2026-03-10T10:30:00+01:00",
  "can_delete": true
}
```

`size` is in bytes. Administrators can delete every document; the other users their own, and those of the interventions they can change.

### `GET /interventions/{id}/documents`

Returns `{ "data": [ document ] }`, newest first, without pagination.

### `GET /interventions/{id}/documents/{documentId}/file`

The file itself, at `file_url`. Send the `Authorization` header as for every other call, also when loading an image into an image view. Images (`is_image`) and PDFs (`is_pdf`) come with `Content-Disposition: inline` so the app can show them; the other files (Word, Excel) come as a download.

### `POST /interventions/{id}/documents`

Send the file as `multipart/form-data` in a field named `file`:

```bash
curl -X POST "$BASE/interventions/12/documents" \
  -H 'Accept: application/json' -H "Authorization: Bearer $TOKEN" \
  -F 'file=@fuite.jpg'
```

Accepted: PDF, JPEG, PNG, WebP, Word (`.doc`, `.docx`) and Excel (`.xls`, `.xlsx`), up to 7 MB. The type is read from the content of the file, not from its name. Another type or a larger file returns `422` with a message in `errors.file`. Returns `201` with `{ "data": { document } }`.

### `DELETE /interventions/{id}/documents/{documentId}`

Returns `204` without a body. The file is deleted from the server.

## Errors

Errors have a `message`. Validation errors also have `errors`, with a list of messages per field:

```json
{
  "message": "The date field is required. (and 1 more error)",
  "errors": {
    "date": ["The date field is required."],
    "duration_minutes": ["The duration minutes field is required."]
  }
}
```

| Status | Meaning | What the app should do |
| --- | --- | --- |
| `401` | Missing, expired or revoked token | Delete the token, show the login screen |
| `403` | Not allowed | Show a message and reload the task |
| `404` | Task deleted or no longer assigned to the worker | Remove it from the list |
| `422` | Invalid data | Show the error next to the field |
| `429` | Too many failed logins | Wait for `Retry-After` seconds |
| `5xx` | Server error | Offer to retry |

Use the status and the keys of `errors` in code, never the text. Messages specific to this application are in French (wrong code, overlap, ineligible task), but general ones such as "The date field is required." are in English, so write your own French text for those.

On a development server, some errors also contain `exception`, `file` and `trace`. Ignore them.

## Android setup

This example uses Retrofit, OkHttp and kotlinx.serialization. Use the latest stable versions.

```kotlin
// app/build.gradle.kts, with the plugin org.jetbrains.kotlin.plugin.serialization
dependencies {
    implementation("com.squareup.retrofit2:retrofit:<version>")
    implementation("com.squareup.retrofit2:converter-kotlinx-serialization:<version>")
    implementation("org.jetbrains.kotlinx:kotlinx-serialization-json:<version>")
}
```

```xml
<!-- AndroidManifest.xml -->
<uses-permission android:name="android.permission.INTERNET" />
```

### Models

```kotlin
@Serializable
data class WorkerCode(val code: String)

@Serializable
data class WorkerLogin(
    val code: String,
    @SerialName("employee_id") val employeeId: Long,
    @SerialName("device_name") val deviceName: String,
)

@Serializable
data class PasswordLogin(
    val username: String,
    val password: String,
    @SerialName("device_name") val deviceName: String,
    val code: String? = null,
)

@Serializable
data class Session(
    val token: String,
    @SerialName("expires_at") val expiresAt: String,
    val account: Account,
)

@Serializable
data class Account(
    val type: String,
    val id: Long,
    val name: String,
    @SerialName("can_manage_tasks") val canManageTasks: Boolean,
    @SerialName("can_view_interventions") val canViewInterventions: Boolean,
    @SerialName("can_create_interventions") val canCreateInterventions: Boolean,
)

@Serializable
enum class Period {
    @SerialName("morning") MORNING,
    @SerialName("afternoon") AFTERNOON,
    @SerialName("full_day") FULL_DAY,
}

@Serializable
data class NamedRef(val id: Long, val name: String)

@Serializable
data class Permissions(
    val update: Boolean,
    val delete: Boolean,
    @SerialName("give_feedback") val giveFeedback: Boolean,
)

@Serializable
data class Task(
    val id: Long,
    val date: String, // LocalDate.parse(date)
    val period: Period,
    @SerialName("period_label") val periodLabel: String,
    val description: String,
    val locations: List<String>,
    val team: NamedRef?,
    val category: NamedRef?,
    val employees: List<NamedRef>,
    @SerialName("is_eligible") val isEligible: Boolean,
    @SerialName("duration_minutes") val durationMinutes: Int?,
    @SerialName("has_feedback") val hasFeedback: Boolean,
    @SerialName("feedback_by") val feedbackBy: NamedRef?,
    val can: Permissions,
)

@Serializable
data class Feedback(val date: String, @SerialName("duration_minutes") val durationMinutes: Int)

@Serializable
data class SaveEntry(
    val date: String,
    val period: Period,
    @SerialName("is_eligible") val isEligible: Boolean,
    val description: String,
    val locations: List<String>,
    @SerialName("team_id") val teamId: Long?,
    @SerialName("employee_ids") val employeeIds: List<Long>,
)

@Serializable
data class TaskOptions(
    val periods: List<PeriodOption>,
    val teams: List<TeamOption>,
    val employees: List<NamedRef>,
    val locations: List<String>,
)

@Serializable
data class PeriodOption(val value: Period, val label: String)

@Serializable
data class TeamOption(
    val id: Long,
    val name: String,
    @SerialName("default_eligible") val defaultEligible: Boolean,
    @SerialName("employee_ids") val employeeIds: List<Long>,
)

@Serializable
data class Envelope<T>(val data: T, val warnings: List<String> = emptyList())

@Serializable
data class Page<T>(val data: List<T>, val meta: PageMeta)

@Serializable
data class PageMeta(
    @SerialName("current_page") val currentPage: Int,
    @SerialName("last_page") val lastPage: Int,
    val total: Int,
)

@Serializable
data class ApiError(val message: String = "", val errors: Map<String, List<String>> = emptyMap())
```

### Service

```kotlin
interface TaskApi {
    @POST("login/workers")
    suspend fun workers(@Body body: WorkerCode): Envelope<List<NamedRef>>

    @POST("login/worker")
    suspend fun loginAsWorker(@Body body: WorkerLogin): Session

    @POST("login/password")
    suspend fun loginWithPassword(@Body body: PasswordLogin): Session

    @GET("me")
    suspend fun me(): Envelope<Account>

    @POST("logout")
    suspend fun logout(): Response<Unit>

    @GET("tasks")
    suspend fun entries(
        @Query("from") from: String? = null,
        @Query("to") to: String? = null,
        @Query("awaiting_feedback") awaitingFeedback: Int? = null, // 1, not true
        @Query("page") page: Int = 1,
    ): Page<Task>

    @GET("tasks/{id}")
    suspend fun entry(@Path("id") id: Long): Envelope<Task>

    @PUT("tasks/{id}/feedback")
    suspend fun sendFeedback(@Path("id") id: Long, @Body body: Feedback): Envelope<Task>

    @GET("task-options")
    suspend fun options(): Envelope<TaskOptions>

    @POST("tasks")
    suspend fun create(@Body body: SaveEntry): Envelope<Task>

    @PUT("tasks/{id}")
    suspend fun update(@Path("id") id: Long, @Body body: SaveEntry): Envelope<Task>

    @DELETE("tasks/{id}")
    suspend fun delete(@Path("id") id: Long): Response<Unit>
}
```

### Client

`tokenStore` is yours to write: it keeps the token in the app's private storage.

```kotlin
// Responses can gain fields later: ignore the ones the app does not know.
val json = Json { ignoreUnknownKeys = true }

val client = OkHttpClient.Builder()
    .addInterceptor { chain ->
        val request = chain.request().newBuilder().header("Accept", "application/json")
        tokenStore.token?.let { request.header("Authorization", "Bearer $it") }
        val response = chain.proceed(request.build())
        if (response.code == 401) tokenStore.clear() // then show the login screen
        response
    }
    .build()

val api = Retrofit.Builder()
    .baseUrl(BuildConfig.API_URL) // must end with /: https://example.com/api/v1/
    .client(client)
    .addConverterFactory(json.asConverterFactory("application/json; charset=utf-8".toMediaType()))
    .build()
    .create(TaskApi::class.java)
```

Keep the token out of logs and out of Android backups, and never store the code or password.

### Handling errors

Methods that return the body directly throw `HttpException` for an error status, and `IOException` when there is no network. Methods that return `Response<Unit>` do not throw for an error status: check `isSuccessful`.

```kotlin
try {
    workers = api.workers(WorkerCode(code)).data
} catch (e: HttpException) {
    when (e.code()) {
        422 -> {
            val error = e.response()?.errorBody()?.string()
                ?.let { json.decodeFromString<ApiError>(it) }
            showCodeError(error?.errors?.get("code")?.firstOrNull())
        }
        429 -> showWait(e.response()?.headers()?.get("Retry-After")?.toIntOrNull() ?: 60)
        else -> showGenericError()
    }
} catch (e: IOException) {
    showOffline()
}
```

### Connecting to your development machine

1. Start the server so that other devices can reach it: `php artisan serve --host=0.0.0.0 --port=8000`
2. Set the API URL for debug builds:
   - Emulator: `http://10.0.2.2:8000/api/v1/` (`localhost` would be the emulator itself)
   - Phone on the same Wi-Fi: `http://<IP of your computer>:8000/api/v1/`
3. Android blocks plain HTTP by default. Allow it for debug builds only, in `app/src/debug/AndroidManifest.xml`:

```xml
<manifest xmlns:android="http://schemas.android.com/apk/res/android">
    <application android:usesCleartextTraffic="true" />
</manifest>
```

Use HTTPS in production: the code is sent at sign-in and the token with every request.

## Suggested screens

| Screen | Calls |
| --- | --- |
| Start | `GET /me` if a token is stored, otherwise the login screen |
| Login | Code field, `POST /login/workers`, with a link to the password login for planners |
| Pick your name | List from `POST /login/workers` (a search field helps with many workers), then `POST /login/worker` |
| My week (main screen) | `GET /tasks?from=<Monday>&to=<Sunday>`: all tasks, with a **Retour** button on those where `can.give_feedback` is true |
| To report (optional shortcut) | `GET /tasks?awaiting_feedback=1`: only the tasks still waiting for feedback; `meta.total` gives the badge number |
| Task | `GET /tasks/{id}`, with the same **Retour** button |
| Feedback | `PUT /tasks/{id}/feedback`, then refresh the lists |
| Task form (planners) | `GET /task-options`, then `POST` or `PUT /tasks` |
