# Timetable / Class Routine — Business-Logic Spec

> The reference system's routine is split between a denormalized `sm_class_routines`
> (monday/tuesday… columns) and the newer normalized `sm_class_routine_updates`,
> plus `sm_class_times` (period slots) and `sm_class_rooms`. EasySchool rebuilds
> the normalized model only.

## Entities & tables (all academic-year scoped)

| # | Table | Model | Purpose |
|---|---|---|---|
| 1 | `class_periods` | `ClassPeriod` | A daily time slot ("1st Period", 09:00–09:45). `is_break` marks tiffin/recess. |
| 2 | `classrooms` | `Classroom` | A physical room (room_no, capacity). |
| 3 | `timetable_entries` | `TimetableEntry` | One grid cell: class/section on a `day` at a `class_period` → subject (+ optional teacher, room). |

## The grid model

The weekly timetable is **rows = periods, columns = working days**
(`saturday…thursday`; Friday is the default weekend). Each cell is a
`TimetableEntry` uniquely keyed by **(class, section, day, period, year)**. The
service assembles a grid as `{periods, days, entries}` where `entries` is keyed
`"{periodId}|{day}"` for O(1) cell lookup in the view.

## Business rules

- **One entry per slot.** A class/section can hold at most one subject per (day,
  period) — enforced by a unique key. Saving the builder upserts each cell;
  **clearing a cell's subject deletes** that entry (`setEntry` with empty subject).
- **Break periods** (`is_break`) render as a spanning "Break" row with no subject.
- **Teacher clash detection.** A teacher booked by two *different* class/sections
  at the same (day, period) is a clash. `clashesFor(class, section)` reports them so
  the builder can warn — clashes are surfaced, **not hard-blocked** (matches the
  reference's permissive behavior; a school may knowingly want it).
- **Teacher timetable.** The same entries, filtered by teacher, give each teacher
  their personal weekly schedule (`teacherGrid`).

## Divergence from the reference (deliberate)

| Reference | EasySchool | Why |
|---|---|---|
| `sm_class_routines` with `monday`, `monday_start_from`, `monday_room_id`, … (7 days × 3 columns) | Normalized `timetable_entries` (one row per cell) | No wide denormalized table; add days/periods without schema changes. |
| Period slot + break in `sm_class_times` (has an unused `type` exam/class) | `class_periods` (+is_break) | Dropped the unused exam/class discriminator. |
| Time-of-day duplicated onto every routine row | Time lives once on the period; entries reference it | Single source of truth for slot times. |

## Service surface (`TimetableService`)

`periods()` · `days()` · `classGrid(class, section)` · `setEntry(class, section,
day, period, data)` · `clashesFor(class, section)` · `teacherGrid(teacher)`.

## Proxy (substitute) classes

`proxy_classes` / `ProxyClass` records that one teacher took another teacher's class for one
period on one date. Year-scoped, soft-deleted, activity-logged. The class, section, period and
subject are **copied** off the timetable slot so the history survives a later timetable edit.

- **Status** `assigned → taken` (or `cancelled`). *Cancel* keeps the row in the log; *Delete* sends
  it to the Trash (restore / delete forever / bulk like every list).
- **One live proxy per class + section + period + date**, enforced by the unique `active_slot`
  column the model fills while the proxy is assigned/taken and clears when it is cancelled/trashed.
  Restoring a trashed proxy is refused when another live one now covers the slot.
- **Who is "away"** on a date: approved leave covering it, staff attendance `A`, the teacher of an
  already-covered class, or a teacher the admin adds by hand on the board.
- **Who is "free"** for a period on a date: not away, no regular class at that weekday + period,
  and not already covering another class in that period that date. The board lists only these
  teachers (least-used this month first, with a free-periods / proxies-this-month hint) and the
  save re-checks every row; one bad row saves nothing.
- **Rules**: substitute ≠ the absent teacher; the slot must be scheduled on that weekday; the date
  must be inside the active academic year; reason ∈ leave/absent/training/official_duty/other;
  notes ≤ 500. A taken class is a record (changed from the log, not the board); a class that has
  not happened yet cannot be marked taken.
- **Permissions** (no new ones): board / assigning = `timetable.create` (changing or cancelling a
  saved row also needs `timetable.edit`); log, show, report, exports = `timetable.view`;
  edit / cancel = `timetable.edit`; delete, restore, force, bulk = `timetable.delete`.
  *Mark as taken* = `timetable.view` plus either `timetable.edit` or being that row's substitute.
- **Screens**: `timetable.proxy.board`, `.index` (log), `.show`, `.edit`, `.report` (+ `.report.print`,
  `.report.export`), `.export`. `timetable.teacher` and `timetable.routine` take `?date=` and show
  that week's *effective* routine ("Covered by X" / "Proxy for Y").
- **Notification**: the substitute's user gets one database notification per save (not per period),
  worded in their own `users.locale`.
- **Read API**: `ProxyClass::givenBy($staffId)`, `receivedBy($staffId)`, `between($from, $to)`,
  `live()`; `ProxyService::summaryFor($staffId, $from, $to, $limit)` → `given`, `taken`,
  `received`, `recent` rows.
