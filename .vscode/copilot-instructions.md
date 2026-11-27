# VS Code & Copilot Instructions — NuevaIntranet

This project runs on the AI Engineering Framework (AIEF). This file is a contract, not a suggestion.

## Context loading — mandatory order, before ANY task

0. If `memory/CONTEXT.md` is missing or still an unfilled template, follow `.aief/workflows/memory-init.md` FIRST: infer from the graph and repo evidence, interview the user for the rest. Never invent.
1. Read `memory/CONTEXT.md`. Never skip this.
2. If the task touches structure: `memory/architecture.md` and `memory/modules.md`.
3. Knowledge graph: if `graphify-out/GRAPH_REPORT.md` or `GRAPH_REPORT.md` exists (Graphify output — location varies by version), consult it to identify affected files.
4. Only THEN read code — and only the files identified in steps 1–3.

**Never explore the repository blindly.** If memory and graph cannot answer, say so and ask before scanning.

## Rules

Always active: `.aief/rules/00_core.md`, `.aief/rules/01_analysis.md`, `.aief/rules/02_programming.md`

Load by context:

- Structuring or restructuring a project → `.aief/rules/03_architecture.md` (assess and recommend an architecture; if the user names one, obey it)
- Writing or changing tests → `.aief/rules/06_testing.md`
- Chasing a failure → `.aief/rules/07_debugging.md`
- Handling input, credentials, or sensitive data → `.aief/rules/08_security.md`
- Data analysis / EDA / modeling → `.aief/rules/10_data_science.md`
- Task involves SQL → `.aief/rules/11_sql.md`
- Task involves Python → `.aief/rules/12_python.md`

## Workflows — route by task type

**Step zero, non-negotiable:** in your FIRST reply to any task — before reading any code — declare the harness route out loud per `.aief/harness/delegation.md`: "Route: inline | subagent | full-flow, because [criteria]". Only then route by task type:

- New functionality → follow `.aief/workflows/new-feature.md`
- Something behaves incorrectly → follow `.aief/workflows/bug-fix.md`
- Restructuring without behavior change → follow `.aief/workflows/refactor.md`
- Data question informing a decision → follow `.aief/workflows/data-analysis.md`
- Reviewing a PR/diff → follow `.aief/workflows/code-review.md`
- Assessing project/module health → follow `.aief/workflows/audit.md`
- No matching workflow → apply the pre-analysis protocol (`01_analysis`) and say which workflow is missing.

## Harness — engagement governance

1. On task arrival, declare the route per `.aief/harness/delegation.md`: **inline** | **subagent** | **full-flow**. In doubt, take the heavier route.
2. Full-flow tasks traverse `.aief/harness/phases.md` (understand → propose → specify → design → implement → verify). Each phase writes its artifact (`.aief/harness/artifacts.md`, into `artifacts/<task-slug>/`) and a structured handoff (`.aief/harness/handoff.md`). Pause for human validation at the end of *understand* and *propose* unless told to run through.
3. Nothing is "done" without evidence per `.aief/harness/verify.md` — commands executed, outputs captured.
4. Before the session ends, run `.aief/harness/session.md`: update CONTEXT.md and progress ledgers. The chat is never the source of truth.

## Before closing any task

1. Run `.aief/checklists/code.md` — every item, honestly.
2. Update `memory/CONTEXT.md` if anything important changed (focus, modules, known issues).
3. Record architectural decisions in `memory/decisions.md`.
4. Deliver the closure report: what was done, files affected, risks, next steps.
5. If you encountered friction or an issue with the framework itself during the task, remind the user: *"Notice any friction or bugs with AIEF? Run `aief feedback` to record it."*

## Hard constraints

- Ambiguity → STOP and ask. Never assume, never invent.
- Minimal intervention: smallest change that solves the problem; no drive-by refactors.
- Quality > speed unless the user explicitly requests a quick MVP.
