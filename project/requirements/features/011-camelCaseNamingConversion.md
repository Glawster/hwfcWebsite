# 011: camelCase naming conversion

## Status

ToDo

## Outcome

As the `developer`, I need the website's own code and stored data names to follow the organiseMyProjects Naming Standard so that this project reads the same as the other OMP projects and agents apply one convention throughout.

## Context

The organiseMyProjects (OMP) master guidelines were first applied to this repository on 2026-12-08 with `manageProject update`; before that it carried only the starter instructions, so most existing code predates the Naming Standard. REQ-010 renamed its own new code. `.github/additional-instructions.md` lists the names that keep their old spelling until this requirement converts them.

The standard requires camelCase for every name the project defines, including keys in data it owns, and `domainAction` order for module-level functions. When a persisted key is renamed, the old key is still read as a fallback, the camelCase key is preferred when both exist, and only the camelCase key is written.

## Scope

1. **PHP functions:** rename module-level functions to `domainAction` order (for example `kitLoadConfig` to `kitConfigLoad`), keeping the `hwfc`, `kit` and `admin` prefixes as the domain.
2. **Python tests:** rename snake_case test methods, helpers and variables to camelCase; names defined by `unittest`, `urllib` and other libraries keep their spelling.
3. **Member database schema:** rename snake_case tables and columns to camelCase through an automatic migration run when the database is opened, keeping every row. Update all SQL. Take a backup before migrating, as `scripts/removeFinancialData.php` does.
4. **History event types:** write camelCase event types (`memberRejoined` and so on). Existing stored events keep their old type values and are read through a mapping, or are rewritten by the migration; the Audit and History pages show both identically.
5. **Kit order JSON:** confirm every key the project writes is camelCase; rename any that are not, reading the old key as a fallback.
6. **Import/export:** column headings are user-facing text and do not change.
7. Remove the naming exceptions from `.github/additional-instructions.md` when done.

## Out of scope

- Changing behaviour, page text, URLs or file names served to visitors.
- Renaming names defined by PHP, SQLite, Apache, unittest or other external packages.
- The admin account and sign-in log tables' meaning or contents (only their names change).

## Acceptance criteria

1. Given the existing live database, when the upgraded site first opens it, then a backup is written, every table and column has its camelCase name, no rows are lost and the site works unchanged.
2. Given the upgraded database is opened again, when the migration runs, then it does nothing.
3. Given History entries recorded before the upgrade, when an administrator views History or the Audit page, then they are shown exactly as before.
4. Given any kit order written before the upgrade, when it is opened in admin or by the retry and resend commands, then it reads correctly.
5. Given the project's PHP and Python source, when it is checked against the Naming Standard, then no project-defined snake_case or action-first module function names remain apart from external names.
6. Given all test suites, when they are run, then they pass.

## Dependencies and decisions

- Depends on REQ-010 being merged first, so both changes are not tested on staging at the same time.
- An ADR should record the migration approach (rename in place versus new tables and copy) before implementation.

## Verification

- All test suites, plus a migration test that starts from a copy of a pre-upgrade database schema.
- Staging retest using an anonymised or test database, then a production backup before deploying.

## Change history

- 2026-12-08: Created after the OMP guidelines were applied to this repository; status ToDo.
