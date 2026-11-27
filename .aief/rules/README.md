# Rules

Numbered rule sets consumed by AI agents. Each rule file is written in English, kept token-lean (agents load these into context), and carries YAML frontmatter so integrations and the future harness can filter them.

## Frontmatter schema (v1)

```yaml
---
id: "00_core"          # matches filename, stable identifier
title: "Core Principles"
scope: global           # global | language | domain
applies_to: all         # all | list of contexts, e.g. [python], [sql, data]
priority: 1             # 1 = always load | 2 = load when scope matches | 3 = optional
version: 0.1.0          # SemVer per rule file
---
```

## Conventions

- One concern per file. If a rule file grows past ~80 lines, split it.
- Rules are imperative and testable ("Do X", "Never Y"), not essays.
- Numbering groups: 00–09 general engineering, 10–19 languages/domains.
- Changes to a rule bump its `version`; breaking rewrites go to CHANGELOG.md.

## Current rules

| File | Scope | Priority |
| --- | --- | --- |
| `00_core.md` | global | 1 |
| `01_analysis.md` | global | 1 |
| `02_programming.md` | global | 1 |
| `03_architecture.md` | domain (architecture) | 2 |
| `06_testing.md` | domain (testing) | 2 |
| `07_debugging.md` | domain (debugging) | 2 |
| `08_security.md` | domain (security) | 2 |
| `10_data_science.md` | domain (data) | 2 |
| `11_sql.md` | language (sql) | 2 |
| `12_python.md` | language (python) | 2 |
