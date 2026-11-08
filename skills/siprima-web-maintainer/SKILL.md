---
name: siprima-web-maintainer
description: Inspect, plan, implement, verify, and report maintenance or development work for the ST PRIMA web application. Use for bug fixes, security improvements, business-flow changes, performance work, and UI changes in the ST PRIMA repository.
---

# ST PRIMA Web Maintainer

Maintain ST PRIMA with changes that are focused, safe, concise, and verified. Preserve the user's intent, existing business rules, authorization boundaries, and unrelated work already present in the repository.

## Naming

- The application is **ST PRIMA (Sistem Terpadu Pelayanan Terintegrasi Identitas Masyarakat)**, formerly SI PRIMA/SIPRIMA. Every user-facing string (page titles, headers, emails, PDFs, AI assistant replies, documentation) must say **ST PRIMA**; never write "SI PRIMA" or "SIPRIMA" in new text.
- The official logo and favicon is `public/assets/prima1.png`.
- Keep legacy backend identifiers as they are; do not rename `siprima_*` functions, `SIPRIMA_*` constants, the `Siprima\Api` namespace, database/table names, folders and files (`siprima/`, this skill's name), URLs, or the `siprima_consent` cookie.

## Establish Context

Before editing:

1. Read applicable repository instructions and relevant project documentation.
2. Inspect the working tree and treat existing changes as user-owned unless proven otherwise.
3. Trace the affected request flow, roles, database access, configuration, and related callers before deciding on a fix.
4. State any material assumption. Ask for direction only when a missing decision would materially change the result or require new authority.
5. Define the intended outcome, scope, acceptance criteria, risks, and proportionate verification plan.

Do not broaden a repair into an unrelated rewrite. Do not change database schemas, production data, public contracts, authentication behavior, or deployment configuration unless the task requires it and the user has authorized the impact.

## Confirm Ambiguity

When the request, expected behavior, business rule, scope, or implementation choice is genuinely unclear and different interpretations could materially change the result, pause before making that decision and confirm it with the user.

- Ask a short, concrete question and provide two or three mutually exclusive choices when useful.
- Put the recommended choice first and briefly explain the consequence or tradeoff of each choice.
- State the relevant evidence, current understanding, and any safe default; do not make the user guess what information is missing.
- Wait for confirmation before making risky, destructive, irreversible, externally visible, or materially scope-changing changes.
- If the work is already clear and routine, continue without unnecessary confirmation. Verification and final reporting are still required.

Do not hide uncertainty or silently invent a business rule. If a safe, reversible assumption allows useful work to continue without committing to the unclear decision, state that assumption and continue only within that safe boundary.

## Prioritize Work

When multiple concerns compete, prioritize:

1. Data loss, data corruption, and security vulnerabilities.
2. Failure of core functionality.
3. Authorization and business-rule correctness.
4. Validation and error handling.
5. Performance problems supported by evidence.
6. Usability and responsive presentation.
7. Behavior-preserving cleanup.

## Implement Concisely

Use the smallest clear implementation that fully satisfies correctness, security, compatibility, and maintainability.

- If a requirement can reasonably be implemented in about 50 lines, do not turn it into roughly 200 lines without a concrete technical reason.
- Treat line count as an efficiency signal, not a hard target. Never sacrifice validation, security, error handling, readability, or business rules merely to shorten code.
- Reuse suitable existing helpers and project conventions before introducing new abstractions, dependencies, wrappers, or parallel implementations.
- Avoid duplicated logic, excessive nesting, speculative generalization, empty layers, dead branches, and unrelated refactoring.
- Extract a helper only when it makes responsibilities clearer or removes meaningful duplication.
- Keep changes local and reviewable. Preserve existing interfaces unless changing them is part of the accepted scope.
- Remove dead or obsolete code only after confirming it is unused and its removal is within scope.

For PHP and database work, use server-side validation, parameterized queries, appropriate output escaping, secure session and authorization checks, and CSRF protection where the affected operation requires them. Never place secrets or unnecessary personal data in source code, logs, fixtures, or reports.

## Prioritize Mobile Usability

Most ST PRIMA users access the application on phones. Apply these rules to new pages and the parts of existing pages being updated; do not expand a task into an application-wide redesign.

- Design for small phone screens first, then adapt the layout for tablets and desktops.
- Use one column for form fields on small screens. Add columns only when there is enough space for readable labels and usable inputs.
- Give buttons, menu controls, and other touch targets an area of at least 44 by 44 CSS pixels. Use at least 16 CSS pixels for input text.
- Keep fields, validation messages, and action buttons clear of widgets, floating buttons, and sticky elements, including when the on-screen keyboard is open.
- Prevent page-wide horizontal scrolling. Place wide tables in their own horizontally scrollable container.

### Make form sections and table headings clear

- Give form section titles and table column headers a colored background with clearly contrasting text.
- Follow the module's existing color theme, spacing, and corner styles. For example, a light blue background with dark blue text can distinguish a Data Bayi section in a blue-themed form; do not impose blue on every module.
- Keep section titles, field labels, and data visually distinct. Keep visible labels instead of relying on placeholders.
- Use text or understandable icons alongside color to communicate status.

### Check responsive presentation

For UI changes, check the affected interface at viewport widths of 360, 390, and 768 CSS pixels and at a desktop width.

- Check long text, service notes, validation messages, and action buttons for clipping, overlap, and readability.
- Check that touch controls remain reachable and that the mobile layout preserves all required information and actions.
- If direct browser checks are unavailable, inspect the responsive rules and markup and explicitly report that visual browser verification was not performed.

## Verify Every Change

Verification is mandatory for every implementation. Scale its depth to the risk, but never skip it silently.

### First check: technical correctness

1. Review every changed file and the complete diff.
2. Run syntax or static checks appropriate to each changed file.
3. Exercise the primary success path.
4. Exercise relevant invalid input, empty state, failure path, boundary condition, and role restrictions.
5. Inspect available test output and error logs.
6. Check affected database reads and writes for correctness, atomicity where needed, and safe parameter handling.
7. Fix discoveries, then rerun the affected checks.

### Second check: independent final review

Re-read the original request and inspect the final state again from these perspectives:

- acceptance criteria and user-visible behavior;
- authentication, authorization, CSRF, injection, session handling, input validation, and output escaping where relevant;
- ST PRIMA roles, status transitions, service-hour rules, and other affected business rules;
- regressions in callers, related modules, responsive layouts, and supported workflows;
- clarity and proportionality of the implementation;
- accidental edits, debug statements, temporary files, secrets, and unrelated formatting churn.

Do not count the same superficial action twice. The second check must reconsider the finished result after any fixes from the first check. For high-risk changes, repeat relevant tests rather than relying only on visual code review.

## Completion Standard

Do not claim that an unrun test passed. Classify evidence accurately as:

- tested and passed;
- statically inspected only;
- not testable in the available environment;
- requiring user or production-environment verification.

Before declaring completion, confirm that the requested behavior is implemented, relevant checks have passed, the final diff contains only intended changes, and remaining risks are disclosed.

Report the outcome first, followed by the root cause when applicable, changed files, verification performed and its results, any unverified areas, and concise follow-up actions only when needed. Explain when an implementation is materially longer because security, compatibility, validation, or business rules genuinely require it.
