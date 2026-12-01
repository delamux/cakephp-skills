---
name: task-validate
description: "Run the project gate: auto-fix code style, then tests, code style and static analysis. Triggers: 'validate', 'run checks', 'check project'."
context: fork
agent: project-validator
allowed-tools: Read, Glob, Bash, Edit
---

# Validate

Launch the validator subagent. It reads the command prefix and gate from `## Commands` in `CLAUDE.md`, then:

1. Auto-fixes code style with `vendor/bin/phpcbf`
2. Runs the gate: `composer check` when the project defines that script, otherwise `vendor/bin/phpunit` followed by `vendor/bin/phpcs`
3. Runs `vendor/bin/phpstan analyse` when PHPStan is installed and the gate does not already include it

There is a single gate; no mode argument. Failing tests are reported, never edited away.

## Output

A summary table (formatting, code style, static analysis, tests with wall time) followed by the errors that could not be auto-fixed.
