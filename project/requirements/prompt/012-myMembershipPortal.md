# 012: My Membership portal implementation prompt

Implement [REQ-012](../features/012-myMembershipPortal.md) in incremental, reviewable changes. Do not start until main is integrated into release/0.7, declarations are verified, and the authentication ADR is agreed.

## Delivery sequence

- Authentication and mail boundary: criteria 1–5; isolate member sessions, exclude secret-bearing mail from BCC, and test failure paths.
- Read-only portal and virtual card: criterion 6.
- Self-service maintenance: criteria 7–10.
- Declarations and data protection: criteria 11–12.
- Staging and Google Form cutover: criterion 13.

## Constraints

Use existing PHP/SQLite architecture, shared layout and OMP naming rules. Keep business logic separate from presentation. Use synthetic data only. Do not reintroduce membership payment tracking or change kit ordering. Do not expose personal data or authentication secrets to logs, emails or public endpoints. Keep administrator permissions separate.

## Verification and handoff

Run PHP syntax checks, the existing HTTP suites listed in .github/additional-instructions.md, new production-path portal HTTP tests, OMP checks and staging acceptance. Record acceptance evidence, migrations, rollback instructions, known limitations and remaining work in project/currentIncrement.md. Do not mark Completed or deploy until verified and approved.
