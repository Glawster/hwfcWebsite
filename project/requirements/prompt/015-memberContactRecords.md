# Implement REQ-015 member contact records

Implement [REQ-015](../features/015-memberContactRecords.md) on the current
release branch through a feature branch. Read the requirement and repository
instructions first. Deliver acceptance criteria 1-7, starting with criterion 1
(blank email matching), then 3 (identity-only edit), 5 (contacts export), 4
(shared telephone warnings), 2, 6 and 7.

Do not relax the validation for accepting a membership, for member
self-service or for spreadsheet import. Do not merge duplicate records
automatically. Do not implement Visiting Players, which belong to REQ-004.
Record administrator edits in History with old and new values, as Edit
Details does. Follow the Dry-Run Pattern
for command-line changes. Do not change the database schema. Use fictional
people in tests and examples.

Verify with the HTTP and command tests listed in the requirement, PHP lint and
PHP CS Fixer, and a staging import of the vCard file into a phone. Report any
check unavailable in the execution environment, map each acceptance criterion
to its evidence, and do not deploy to production without approval.
