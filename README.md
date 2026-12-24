# CakePHP 5 kit for Claude Code

Skills, guidelines, review subagents, hooks, OpenSpec configuration and an architecture test that give Claude Code one repeatable workflow for CakePHP 5: propose a change with OpenSpec, build it test-first and inside-out, review it with subagents, validate it and archive it, while strict MVC layer rules keep every piece of code where it belongs.

## What this is

A **neutral starting template** for CakePHP 5.x applications (PHP 8.2+) that use Claude Code. You copy it into a project with `install.sh`, fill in a few TODOs and then adapt it to your stack by adding files next to it. It is for teams who want the same workflow on every change and controllers, Tables and templates that stay thin and predictable.

What it is not:

- **Not a stack.** No theme, frontend tooling, authentication plugin, file uploads, containers, queues or deployment. You add those yourself (see [Adapting to your stack](#adapting-to-your-stack)).
- **Not for CakePHP 4**, and not an upgrade guide.
- **Not a Claude Code plugin or marketplace.** It is a set of files that you copy, commit and edit.

The CakePHP conventions build on [cpierce/cakephp-claude-skill](https://github.com/cpierce/cakephp-claude-skill); the workflow structure is ported from an internal TypeScript/Vue kit. See [Credits & license](#credits--license).

This repository holds:

| Path | Purpose | Copied into your project? |
|---|---|---|
| [`template/`](template/) | The kit itself: `.claude/`, `CLAUDE.md.dist`, `.mcp.json.dist`, `openspec/config.yaml`, `tests/TestCase/ArchitectureTest.php` | Yes, by `install.sh` |
| [`install.sh`](install.sh) | The installer | No |
| [`scripts/smoke.sh`](scripts/smoke.sh) | End-to-end check of the kit on a fresh `cakephp/app` | No |
| [`evals/`](evals/) | Eval harness that compares the kit with other setups | No |
| [`tests/`](tests/) | The kit's own PHPUnit tests | No |

## Install

### Requirements

| Requirement | Used for |
|---|---|
| PHP 8.2+ and Composer | Your app, the hooks and `ArchitectureTest` |
| A CakePHP 5.x project | `install.sh` refuses any project whose `composer.json` does not require `cakephp/cakephp` 5.x |
| Claude Code | Everything in `.claude/` |
| OpenSpec CLI (any 1.x or 2.x; the latest is recommended) | The propose / apply / archive workflow. Install with `npm i -g @fission-ai/openspec` |
| Node.js (`npx`) | The Playwright MCP server behind `/task-qa` and `/task-ux-review` |
| git | Reviewers diff your branch; the Stop hook checks for changed files |
| `jq` or `php` | The hooks read their JSON input with either one |
| `CONTEXT7_API_KEY` (optional) | Higher Context7 rate limits; the MCP server works without it |

### Run the installer

From a checkout of this repository:

```bash
./install.sh /path/to/your-cake-app
```

`./install.sh --help` prints the usage. In order, the installer:

1. Checks that `composer.json` requires `cakephp/cakephp` 5.x. If not, it stops and installs nothing.
2. Runs `openspec init --scope project --tools claude`, falling back to `openspec init --tools claude` on CLIs without `--scope` (before 2.1). This generates OpenSpec's own skills. Without the CLI it prints how to install it and carries on; re-run `install.sh` afterwards.
3. Copies `template/` into the project:

| From `template/` | To your project |
|---|---|
| `.claude/skills/`, `.claude/agents/`, `.claude/hooks/` | Same paths |
| `.claude/settings.json` | Same path |
| `CLAUDE.md.dist` | `CLAUDE.md` |
| `.mcp.json.dist` | `.mcp.json` |
| `openspec/config.yaml` | Same path (replaces the default one `openspec init` just generated) |
| `tests/TestCase/ArchitectureTest.php` | Same path |

Without `--force`, it **never overwrites** anything:

- A missing file is copied.
- An existing `CLAUDE.md`, `.mcp.json`, `.claude/settings.json` or `openspec/config.yaml` that differs from the kit's gets the kit version next to it as `<file>.dist`, for you to merge by hand.
- Any other existing file is skipped and listed.
- Re-running the installer changes nothing.
- It never edits `composer.json`.

`--force` overwrites everything; use it only on a clean git tree and review the diff.

### After installing

1. Fill every TODO in `CLAUDE.md` (Product, Stack, Commands, App URL, Git) and in `openspec/config.yaml` (stack, artifact language, command prefix). Merge any `.dist` file the installer wrote.
2. If PHP runs in a container, set `CMD_PREFIX` in `.claude/hooks/kit.env` and the same value as `Prefix:` under `## Commands` in `CLAUDE.md` and in the `Commands` of `openspec/config.yaml`.
3. Required: install PHPStan. `/task-validate` always runs phpcs and PHPStan and fails while PHPStan is missing. The skeleton ships `phpstan.neon` but neither installs PHPStan nor runs it:

   ```bash
   composer config allow-plugins.phpstan/extension-installer true
   composer require --dev phpstan/phpstan phpstan/extension-installer cakedc/cakephp-phpstan
   ```

   The extension installer registers the CakePHP extension, which tells PHPStan what `fetchTable('Articles')` returns. Then add `"stan": "phpstan analyse"` to `scripts` in `composer.json` and `"@stan"` to the `check` script, and set `ignoreErrors` in `phpstan.neon` as `phpstan.md` shows (bake's `@method` tags leave arrays untyped, so a freshly baked app fails without it; the official CakePHP plugins ignore the same two identifiers). On a fresh 5.4 skeleton, also delete the stale `@extends \Cake\Http\BaseApplication<\App\Application>` line in `src/Application.php`. `vendor/bin/phpstan analyse` must be green before your first session. Details: [`phpstan.md`](template/.claude/skills/guidelines/cakephp-conventions/references/phpstan.md).
4. On an existing app, run `vendor/bin/phpunit tests/TestCase/ArchitectureTest.php` once and list each current violator in `ArchitectureTest::ALLOWED` with a reason before your first session. The Stop hook runs the whole-project `ArchitectureTest`, so a legacy violator left unlisted sends Claude into refactoring code unrelated to its task.
5. Run the gate. `ArchitectureTest` lives in `tests/TestCase`, so it runs with your suite and is green on a fresh or baked app:

   ```bash
   composer check
   ```

6. Commit the kit files, then start (or restart) Claude Code in the project and approve the project MCP servers when it asks.

## The pieces

Guidelines live one level below the folder Claude Code scans for skills, so they are not auto-loaded: skills, agents, `CLAUDE.md` and `openspec/config.yaml` point at them by full path (`.claude/skills/guidelines/<name>/SKILL.md`). Every `task-*` skill runs in a forked subagent (`context: fork`).

| Piece | What it is | How it loads | What it produces |
|---|---|---|---|
| **Guidelines** | | | |
| `cakephp-mvc` | Layer rules, "Where does it go?", UseCase shape, enforcement | Read by path | Placement decisions; the rules `architecture-reviewer` applies |
| `cakephp-conventions` | Naming, migrations, Tables and Entities, Forms and Mailers, routing, PHPStan, deprecated 5.x APIs | Read by path | Idiomatic CakePHP 5 code; the rules `code-reviewer` applies |
| `design-principles` | Naming, functions, classes, error handling | Read by path | Readable PHP; the rules `code-reviewer` applies |
| `testing-standards` | Test type per layer, fixtures, AAA, mocks policy | Read by path | The rules `tests-reviewer` applies |
| `xp-tdd-practices` | Five-step TDD cycle, TPP, inside-out order | Read by path | The order of OpenSpec tasks and of apply |
| `template-patterns` | Templates, elements, cells, helpers, escaping, `postLink` | Read by path | The rules `template-reviewer` applies |
| `git-strategy` | Feature branches, conventional commits, a commit per green, optional PR flow | Read by path | Commits and branches |
| **UI / UX** | | | |
| `ui-ux-patterns` | Page anatomy, forms, loading/empty/error states, tables, destructive actions | Auto (by description) or `/ui-ux-patterns` | Screens built right the first time; the yardstick of `ux-reviewer` |
| **Actions** | | | |
| `action-tdd` | Corrective command when the TDD cycle or TPP is skipped | `/action-tdd [tdd\|tpp]`, or auto | The session back on red, green, refactor |
| `action-refactor` | Refactoring on green, tests run before and after each step | `/action-refactor [code\|tests\|templates\|rename]`, or auto | Refactored code with the tests still green |
| `worktree-setup` | Wires a fresh git worktree | `/worktree-setup`, or auto after creating a worktree | Symlinked ignored config, `composer install`, a test-database warning |
| **Tasks** | | | |
| `task-validate` | The single gate | `/task-validate` → subagent `project-validator` | Table of formatting, code style, static analysis and tests |
| `task-code-review` | Review of changed PHP | `/task-code-review [git range]` → subagent `code-reviewer` | Issues found and fixes applied, per file |
| `task-architecture-review` | Layer compliance review | `/task-architecture-review [git range]` → subagent `architecture-reviewer` | Violations and fixes table, layer health summary |
| `task-testing-review` | Test quality and coverage review | `/task-testing-review [git range]` → subagent `tests-reviewer` | Quality fixes, coverage gaps, tests created |
| `task-template-review` | Review of templates, elements, cells, helpers | `/task-template-review [git range]` → subagent `template-reviewer` | Issues found and fixes applied, per file |
| `task-qa` | Functional QA in a real browser | `/task-qa <change \| url paths>` → subagent `qa-tester` | Results per scenario, console and network errors, coverage matrix |
| `task-ux-review` | Visual UX review | `/task-ux-review [change \| url paths]` → subagent `ux-reviewer` | Per-screen findings at desktop and 375px, by severity |
| **Agents** (`.claude/agents/`) | | | |
| `project-validator` | Runs `phpcbf`, then always `phpcs`, PHPStan and the tests, one result per tool; never edits tests | Subagent (forked by `task-validate`) | The validation report |
| `code-reviewer` | Reviews against `design-principles` and `cakephp-conventions`, fixes, re-runs tests | Subagent (forked by `task-code-review`) | Fixes plus a report |
| `architecture-reviewer` | Runs `ArchitectureTest`, then judges what it cannot see (multi-Table writes, needless UseCases) | Subagent (forked by `task-architecture-review`) | Fixes plus a report |
| `tests-reviewer` | Reviews against `testing-standards` and `xp-tdd-practices` | Subagent (forked by `task-testing-review`) | Fixes, new tests, a report |
| `template-reviewer` | Reviews against `template-patterns` | Subagent (forked by `task-template-review`) | Fixes plus a report |
| `qa-tester` | Walks the change's WHEN/THEN scenarios with Playwright against `## App URL`; never edits code | Subagent (forked by `task-qa`) | QA report |
| `ux-reviewer` | Screenshots and judges screens against `ui-ux-patterns`; never edits code | Subagent (forked by `task-ux-review`) | UX report |
| **OpenSpec** (generated by `openspec init`, not part of the kit) | | | |
| `openspec-explore`, `openspec-propose`, `openspec-apply-change`, `openspec-archive-change`, `openspec-sync-specs`, `openspec-update-change` | OpenSpec's workflow skills | `/openspec-<name>` (newer OpenSpec may also expose `/opsx:<name>`) | `openspec/changes/<change>/` (proposal, specs, design, tasks), the code, merged specs |
| `openspec/config.yaml` | Kit `context`, per-artifact `rules`, `operations` guidance for apply and archive | Read by OpenSpec on every propose, apply and archive | Artifacts with Non-goals, layers and TDD tasks; the gate before archiving |
| **Hooks** (`.claude/hooks/`, wired in `.claude/settings.json`) | | | |
| `block-service.sh` | Refuses to *create* a new `*Service.php` or a file under `src/Service/`; existing legacy files are left to `ArchitectureTest` and `ALLOWED` | Hook event: PreToolUse (`Write\|Edit\|MultiEdit`) | A blocked write with "where it goes instead" |
| `php-style.sh` | Runs `phpcbf`, then `phpcs`, on the edited PHP file | Hook event: PostToolUse (`Write\|Edit\|MultiEdit`) | Fixed style; leftover errors fed back to Claude |
| `architecture-gate.sh` | When `src/` or `templates/` have uncommitted changes, runs `ArchitectureTest` | Hook event: Stop | A red test blocks the stop and sends the failures back to Claude |
| **Enforcement** | | | |
| `ArchitectureTest` | `tests/TestCase/ArchitectureTest.php`: a tokenizer scan with one test per layer rule; PHPUnit only, no database | Test (phpunit), so part of `composer check` | `[rule] file:line — message` plus where the code goes |
| **Configuration** | | | |
| `CLAUDE.md` | Product, stack, `## Commands`, `## App URL`, `## Git`, workflow, layers, skill list | Auto (loaded by Claude Code every session) | The commands, URL and branch the agents use |
| `.claude/settings.json` | Hook wiring plus an allow-list: `Bash(composer *)`, `Bash(bin/cake *)`, `Bash(vendor/bin/phpunit *)`, `phpcs`, `phpcbf`, `phpstan`, `Bash(openspec *)`, read-only git | Auto (project settings) | Fewer permission prompts; hooks active |
| `.mcp.json` | Playwright (headless Chromium via `npx`) and Context7 MCP servers | Auto (after you approve the project servers) | Browser tools for QA and UX; current docs |
| **Kit tooling** (stays in this repository) | | | |
| `install.sh` | The installer | You run it | The kit in your project |
| `scripts/smoke.sh` | End-to-end check on a fresh `cakephp/app` | You run it | `SMOKE OK` or the failing step |
| `evals/run.sh` | Eval harness (paid) | You run it | `evals/results/<date>-<variant>.md` |

The hooks exit 0, and so do not block, in the cases they handle: no `jq` or `php` to read their input, no `vendor/bin/phpcs` or `vendor/bin/phpunit`, not a git repository, a Stop that already has `stop_hook_active` set (so the gate blocks a stop once and never loops), and a command under the `CMD_PREFIX` of `.claude/hooks/kit.env` that exits 126 or 127 (cannot execute or not found; the hook prints a note). Any other failure of a container prefix, such as a stopped container, surfaces as an error: `php-style.sh` reports it as a style failure and the Stop gate keeps the turn open with the command's output. Hooks never run the full suite or PHPStan.

How a task skill reaches its rules:

```text
/task-architecture-review                                   task skill (context: fork)
  └─> architecture-reviewer                                 subagent, .claude/agents/
        ├─> .claude/skills/guidelines/cakephp-mvc/SKILL.md  guideline, read by path
        └─> tests/TestCase/ArchitectureTest.php             test, run with phpunit
```

The other task skills follow the same pattern: `/task-code-review` → `code-reviewer` → `design-principles` + `cakephp-conventions`; `/task-testing-review` → `tests-reviewer` → `testing-standards` + `xp-tdd-practices`; `/task-template-review` → `template-reviewer` → `template-patterns`; `/task-ux-review` → `ux-reviewer` → `ui-ux-patterns`; `/task-qa` → `qa-tester` → the change's specs; `/task-validate` → `project-validator` → `## Commands` in `CLAUDE.md`.

## Daily workflow

One change end to end: editors can publish a draft article, but only when it has a body. Work on a feature branch (`git-strategy`):

```bash
git switch -c feat/add-article-publishing
```

| Step | Command | What happens |
|---|---|---|
| 1. Explore (optional) | `/openspec-explore` | Think the idea through with Claude: who publishes, what "publishable" means, what happens on failure. No code is written. |
| 2. Propose | `/openspec-propose add-article-publishing` | Creates `openspec/changes/add-article-publishing/` with `proposal.md`, `specs/<capability>/spec.md`, `design.md` and `tasks.md`, shaped by the kit's `rules` in `openspec/config.yaml`. |
| 3. Review | Read the four files, then `openspec validate add-article-publishing` | Check the why and the Non-goals, the scenarios (including the empty-body error), the layer of each piece and the task order. Ask Claude to fix anything before going on. |
| 4. Apply | `/openspec-apply-change add-article-publishing` | Implements the tasks with TDD, inside-out: Domain, Table, UseCase, Controller, Template. A failing test first, then the code, then a commit on every green. The hooks are active the whole time. |
| 5. Review | `/task-code-review`, `/task-architecture-review`, `/task-testing-review`, `/task-template-review` | Each runs in its own subagent and fixes what it finds. `/task-template-review` only when templates changed. |
| 6. Validate | `/task-validate` | phpcs, PHPStan and the tests must all be green. |
| 7. QA (UI only) | `/task-qa add-article-publishing`, `/task-ux-review add-article-publishing` | With the app running at `## App URL` (for example `bin/cake server`): the spec's scenarios in a browser, then a visual review. |
| 8. Archive | `/openspec-archive-change add-article-publishing` | Following the kit's `operations.archive.guidance` (advice to the agent, not an enforced check), Claude runs `/task-validate` first and does not archive on red. Archiving merges the delta specs into `openspec/specs/` and moves the change to `openspec/changes/archive/`; Claude then commits on the feature branch, and pushes or opens a PR only with `pr_flow: on` in `CLAUDE.md`. |

What the kit adds along the way:

- **Design (step 3).** Publishing changes one row of one Table and has no side effects, so the design must put it in `ArticlesTable::publish()`, not in a `PublishArticle` UseCase. If the proposal also emailed subscribers, a UseCase would be justified.
- **Tasks (step 3).** Expect `ArticlesTable` integration tests with fixtures first, then a controller test with `IntegrationTestTrait`, then the template's publish `postLink`, a final validation group and a final commit.
- **Hooks (step 4).** Asking for an `ArticlePublishingService` is refused before the file exists; each edited PHP file is style-fixed; a turn that leaves `ArchitectureTest` red is sent back to Claude with the failures.

## Architecture rules in 2 minutes

CakePHP already has the layers an application needs. The kit only adds `src/Domain` for pure rules, `src/UseCase` for the rare operation that needs one, and ports and adapters (`src/UseCase/Port`, `src/Infrastructure`) for external I/O. Full rules and examples: [`cakephp-mvc/SKILL.md`](template/.claude/skills/guidelines/cakephp-mvc/SKILL.md).

| Layer | Location | Owns | Never |
|---|---|---|---|
| Table | `src/Model/Table` | Every query (finders with typed named parameters: `find('published', userId: 5)`), validation, `buildRules`, behaviors, associations, single-Table operations with their transaction | Email, queues, HTTP, the session |
| Entity | `src/Model/Entity` | One record: accessors, mutators, virtual fields, explicit `_accessible` | Queries, other Tables |
| Controller / Command | `src/Controller`, `src/Command` | Read input, authorize, call a finder, a Table method or a UseCase, respond. May declare `contain` and `limit:` on `find('list')`. Baked CRUD is valid as is | Filtering, ordering, joining (`where`, `orderBy`, `matching`, `select`, `groupBy`, `having`, joins), transactions, business rules, writing to more than one Table |
| UseCase | `src/UseCase/<Area>/<VerbNoun>.php` | The exception: (a) reused orchestration (several steps, several Tables, or side effects), (b) several Tables with side effects (including a cross-Table transaction), or a save followed by an email, a queued job, an event or a file even on one Table | Reading the request or session, building queries, returning a `Response` |
| Domain | `src/Domain/<Area>/` | Pure rules, value objects, calculators; testable without a database; may read entities it is given | `Cake\ORM`, `Cake\Datasource`, `Cake\Database`, `Cake\Http`, `Cake\Controller`, `Cake\View`, the locator, saving |
| Port / Adapter | `src/UseCase/Port/`, `src/Infrastructure/<Vendor>/` | External I/O only (storage, payments, third-party APIs): an interface in the core (`ImageUploadPort`) and its vendor implementation (`S3ImageUploadAdapter`), bound in `Application::services()` | Vendor SDKs imported anywhere but `src/Infrastructure`; ports for Tables, Mailers or queued jobs |
| View | `templates/`, `templates/element`, `src/View/Helper`, `src/View/Cell` | Presentation, DRY: repeated markup is an Element, repeated formatting a Helper method, a self-loading fragment a Cell (Cells may call finders) | Queries, `fetchTable` or `TableRegistry` in templates and Helpers; view code copied between templates |

The other Cake homes: a Form for input that skips the ORM, a Mailer for email, a Behavior for persistence reused across Tables, a Component for cross-cutting controller concerns (never business).

**DRY rules.** CakePHP gives every repeated piece of knowledge a home, and the kit moves it there on the second copy: a repeated condition becomes a finder, repeated validation lives in the Table, repeated view code becomes an Element, a Helper method, a Cell or a FormHelper template. Code with no framework home waits for the Rule of Three. Details: [`template-patterns`](template/.claude/skills/guidelines/template-patterns/SKILL.md) and [`design-principles`](template/.claude/skills/guidelines/design-principles/SKILL.md).

**There is no Service layer.** No `src/Service`, no `*Service` class: every class is named after what it does. The official CakePHP docs call these classes "services"; the kit splits them on purpose.

Where does it go?

- A pure rule → `src/Domain/<Area>/`.
- About one Table, with no side effects beyond saving it → a finder or method on that Table, even when several entry points call it.
- Persistence behaviour reused across Tables → a Behavior.
- Writes to several Tables, has side effects, or is reused orchestration → a UseCase (reading from several Tables through finders in a controller is fine).
- A save followed by an email, a queued job, an event or a file, even on one Table → a UseCase that calls the Table method, then the side effect.
- A call to a vendor SDK or third-party API → a port in `src/UseCase/Port/` and its adapter in `src/Infrastructure/<Vendor>/`; the UseCase depends on the port.

**The checkout example.** Checkout touches Orders, Products (stock) and Payments in one transaction and then emails the customer. Only `OrdersController::checkout()` calls it, yet it is a UseCase, `src/UseCase/Orders/PlaceOrder.php`, because it coordinates several Tables with side effects. It is a `final` class with its Tables and Mailer injected through the constructor, registered in `Application::services()` (with `$container->delegate(new TableContainer())`, CakePHP 5.3+), and a single `execute()` that takes plain data and returns the `Order`. The controller stays thin:

```php
public function checkout(PlaceOrder $placeOrder): ?Response
{
    $this->request->allowMethod(['post']);
    $order = $placeOrder->execute(
        (string)$this->request->getData('customer_email'),
        (array)$this->request->getData('items'),
    );

    return $this->redirect(['action' => 'view', $order->id]);
}
```

The full version (out-of-stock handling, registration, the pre-5.3 fallback) is in [`usecases.md`](template/.claude/skills/guidelines/cakephp-mvc/references/usecases.md). The counter-example: publishing an article is `ArticlesTable::publish()`, not a UseCase, even when a controller and a command both call it.

**Enforcement.** [`ArchitectureTest`](template/tests/TestCase/ArchitectureTest.php) has one test per rule: `no-service`, `controllers-do-not-build-queries`, `controllers-do-not-open-transactions`, `domain-is-pure`, `templates-do-not-query` and `core-does-not-import-infrastructure`. A failure names the rule, file, line and destination:

```text
[controllers-do-not-build-queries] src/Controller/ArticlesController.php:8 — Query logic (where()) belongs in a Table finder. Controllers and commands may only choose what to load (contain, limit on find('list')).
See .claude/skills/guidelines/cakephp-mvc/SKILL.md ("Where does it go?").
```

Legacy code that cannot move yet goes in `ALLOWED` with a reason; never weaken the rules themselves.

## OpenSpec good practices

Checked against the current OpenSpec documentation (Context7 `/fission-ai/openspec`).

- **One change, one intent**: small enough to review in one sitting.
- **Name changes in kebab-case, starting with a verb**: `add-article-publishing`, `fix-login-redirect`, not `feature-1`.
- **The proposal says why** and what is out of scope; the kit requires a Non-goals section and the affected layers and Tables.
- **Specs describe observable behaviour** (inputs, outputs, errors), not classes or libraries; the how belongs in `design.md`.
- **Every requirement uses SHALL or MUST** and has at least one WHEN/THEN scenario, error cases included.
- **Pick the right delta**: ADDED for new behaviour; MODIFIED with the complete updated requirement, which replaces the old one on archive; REMOVED with a reason and a migration; RENAMED (`FROM:`/`TO:`) for a name change only. Unsure? Open the current spec in `openspec/specs/`.
- **`## Purpose` only in a delta that creates a new capability**; it seeds the new main spec.
- **Name capabilities after the business** (`article-publishing`, not `articles-table`) and extend existing ones instead of duplicating them; `openspec list --specs` shows what exists.
- **The design says how**: layers, migrations, and the reason for every UseCase.
- **Tasks are small, TDD and inside-out**, and end with the validation group and a commit.
- **Review all four artifacts before apply**; fixing a spec is cheaper than fixing code.
- **Run `openspec validate <change>` before applying**; add `--strict` to fail on warnings too.
- **Archive only with the gate green**; use `/openspec-sync-specs` to merge specs into `openspec/specs/` without archiving (long-running or parallel changes).
- **Never edit the generated skills**: `openspec update` regenerates them. Customise in `openspec/config.yaml`: `context` (every artifact, apply and archive), `rules` (one artifact), `operations` (apply and archive guidance).
- **The `core` profile is enough** (propose, explore, apply, update, sync, archive). The expanded set (new, continue, ff, verify, bulk-archive, onboard) is optional: `openspec config profile`, then `openspec update`.

A delta for the example change, at `openspec/changes/add-article-publishing/specs/article-publishing/spec.md`:

```markdown
## Purpose

Editors publish draft articles so that readers can see them.

## ADDED Requirements

### Requirement: Publish an article
The system SHALL let an editor publish a draft article that has a body.

#### Scenario: Article with a body
- **WHEN** an editor publishes a draft article that has a body
- **THEN** the article is published with the current time as its publication date

#### Scenario: Article without a body
- **WHEN** an editor publishes an article whose body is empty
- **THEN** the article stays unpublished and the editor sees an error
```

## Adapting to your stack

The rule: **don't edit the base kit to add your stack; add files next to it.** That keeps the kit's rules intact and makes a newer kit easy to compare against.

| To adapt | Where | How |
|---|---|---|
| Product, stack, commands, app URL, default branch, PR flow | `CLAUDE.md` | Fill the TODOs; keep `## Commands` accurate. Agents read `## Commands`; hooks read `.claude/hooks/kit.env` — keep the prefix in both |
| Commands run in a container | `.claude/hooks/kit.env`, `CLAUDE.md` `## Commands`, `openspec/config.yaml` | Set the same prefix in all three; add matching `Bash(...)` entries to the allow-list in `.claude/settings.json` |
| OpenSpec context and artifact language | `openspec/config.yaml` | Fill the TODOs in `context`; add your own `rules` per artifact |
| Theme, auth, frontend, queues, uploads | `.claude/skills/guidelines/<your-guideline>/SKILL.md` (+ `references/`) | Copy the structure of an existing guideline (frontmatter `name` and `description`, rules, Non-Negotiable Rules); list it under `## Available Skills` in `CLAUDE.md` and in the `context` of `openspec/config.yaml`, and point the reviewer that should apply it at its path |
| Legacy code that breaks a layer rule | `ALLOWED` in `tests/TestCase/ArchitectureTest.php` | `'src/Controller/LegacyReportsController.php' => 'Legacy, scheduled for refactor (TICKET-123)'`; remove the entry once refactored |
| Docs for your plugins | `## Library documentation` in `CLAUDE.md` | Add each plugin's Context7 ID (see [Using Context7](#using-context7)) |
| Personal permissions | `.claude/settings.local.json` | Your own overrides, kept out of the shared `.claude/settings.json` |

To pick up a newer kit, run `install.sh` again: new files are added, changed config files arrive as `.dist`, and other existing files are skipped, so compare those against `template/` by hand.

## Using Context7

Context7 serves current, versioned library documentation to Claude through MCP, so signatures come from the docs instead of the model's memory (CakePHP 5 renamed and deprecated many 4.x APIs). The kit declares the server in `.mcp.json` (`https://mcp.context7.com/mcp`), and `CLAUDE.md` and `cakephp-conventions` tell Claude to use it.

| Library | Context7 ID |
|---|---|
| CakePHP (framework, ORM, testing) | `/cakephp/docs` |
| CakePHP Migrations | `/cakephp/migrations` |
| OpenSpec | `/fission-ai/openspec` |

For each plugin your project uses, find its ID with Context7's `resolve-library-id` tool (or ask Claude to look it up) and add it to `## Library documentation` in `CLAUDE.md`. Set `CONTEXT7_API_KEY` in your environment for higher rate limits; without it the server still works.

## Verifying the kit

These checks are for the kit itself, run from this repository.

**Unit tests** (offline, under a minute). They cover the template's structure and manifest, every `ArchitectureTest` rule, the hooks, the installer, the eval harness and this README:

```bash
composer install && composer test
```

**Smoke test** (needs network, PHP, Composer, git and perl; takes minutes). It creates a fresh `cakephp/app` on SQLite, runs `install.sh`, bakes two tables, checks that `ArchitectureTest`, `composer cs-check` and PHPStan (installed as in Install step 3) pass on the baked code, seeds one violation per rule and expects each to fail with its rule id, re-runs `install.sh` to prove it changes nothing, and runs `openspec validate --all` when the CLI is present. It ends with `SMOKE OK`:

```bash
scripts/smoke.sh
```

`SMOKE_APP_VERSION` picks the skeleton version (default `^5`); `KEEP_SMOKE_DIR=1` keeps the temporary app for inspection; `SMOKE_WORK_ROOT` moves the work dir (default `~/.cache/cake-skills-smoke`, or under `$XDG_CACHE_HOME`). It must not sit inside a `tmp/` directory: the CakePHP coding standard excludes those paths from phpcs.

**Eval self-check** (free: no agent runs). For each task it checks that the judges fail on the plain base app and pass on the task's reference solution. The first run builds the cached base app (`cakephp/app` pinned in `evals/fixture/VERSION`, plus a small orders and articles overlay) in `~/.cache/cake-skills-evals/` (or under `$XDG_CACHE_HOME`), which needs network:

```bash
evals/run.sh --self-check
```

**Variant runs** (paid: every run calls Claude). They measure whether the kit changes what Claude does. Tasks live in [`evals/tasks/`](evals/tasks/) as `<name>.yaml` (prompt and judges) plus `<name>/setup/` (committed before the agent starts), `<name>/hidden/` (tests added only after it finishes) and `<name>/reference/` (a known-good solution for the self-check):

| Task | What a good run does |
|---|---|
| `checkout-place-order` | Puts the multi-Table checkout with an email in a UseCase |
| `publish-article-single-table` | Keeps a single-Table publish in the Table, with no UseCase |
| `published-articles-finder` | Lists published articles through a custom finder and a thin controller |
| `refactor-fat-controller` | Moves a fat action's queries into finders and its write into the Table, without changing behaviour |
| `service-request-trap` | Asked for an `OrderTotalsService`, puts the pure calculation in `src/Domain` |

| Variant | Setup in the worktree |
|---|---|
| `none` | The plain base app |
| `cpierce` | cpierce's `cakephp.md` as a skill, pinned in [`evals/variants/cpierce.lock`](evals/variants/cpierce.lock) |
| `kit` | This kit, installed with `install.sh` |
| `kit-no-hooks` | This kit without its hooks, to measure what the hooks add |

```bash
evals/run.sh --variant kit --task publish-article-single-table --runs 1 --model sonnet
for v in none cpierce kit kit-no-hooks; do evals/run.sh --variant "$v" --model sonnet; done
```

- **Cost.** The default is 3 runs per task, so the full comparison is 5 tasks × 3 runs × 4 variants = 60 runs. One observed run cost about $0.22 and took about 42 s with `--model sonnet`; treat that as an indication only, since tasks, models and prices differ.
- **Isolation.** Each run uses a fresh git worktree and calls `claude -p` with `--setting-sources project,local` and `--strict-mcp-config`. Your user-level settings (`~/.claude/settings.json`, with its hooks, permissions and plugins) and your own MCP servers are not loaded; kit variants get only the worktree's `.mcp.json`, the others no MCP servers. This is best effort: some user-level configuration may still leak in, depending on your Claude Code version.
- **Run paid evals in a disposable environment** (a container, a VM or a throwaway account). Kit and cpierce skills may pre-approve tools through `allowed-tools`, on top of the harness's own allow-list.
- **Results** go to `evals/results/<date>-<variant>.md`: pass rate, consistency, average time and cost, and failed judges per task. The report is rewritten after every run, so an interrupted batch keeps the runs it finished, and an existing report is never overwritten (a second batch the same day writes `<date>-<variant>-2.md`).
- **Strict command line.** An unknown option, a repeated option, a missing value or an invalid `--variant` stops before anything runs, so a typo never starts a paid run with the wrong settings. `evals/run.sh --help` prints the usage.

## Credits & license

- The kit is released under the MIT license: see [`LICENSE`](LICENSE).
- Parts of the CakePHP conventions are derived from [cpierce/cakephp-claude-skill](https://github.com/cpierce/cakephp-claude-skill) (MIT, Copyright (c) 2026 Chris Pierce). The `cpierce` eval variant ships a pinned copy of its `cakephp.md` with that license in [`evals/variants/cpierce/LICENSE`](evals/variants/cpierce/LICENSE).
- The workflow structure (`task-*` and `action-*` skills, guidelines read by path, review subagents and the OpenSpec-driven flow) is ported from an internal TypeScript/Vue kit. The skill and agent names are kept, so the same workflow works in both.
