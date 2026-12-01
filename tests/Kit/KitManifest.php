<?php
declare(strict_types=1);

namespace CakeKit\Test\Kit;

/**
 * Single source of truth for what the kit template must contain.
 * Add a name here (red), then write the content (green).
 */
final class KitManifest
{
    /** @var list<string> Top-level skill directory names. */
    public const SKILLS = [
        'ui-ux-patterns',
        'task-architecture-review',
        'task-code-review',
        'task-testing-review',
        'task-template-review',
        'task-validate',
        'task-qa',
        'task-ux-review',
        'action-tdd',
        'action-refactor',
        'worktree-setup',
    ];

    /** @var list<string> */
    public const GUIDELINES = [
        'cakephp-mvc',
        'cakephp-conventions',
        'design-principles',
        'git-strategy',
        'testing-standards',
        'xp-tdd-practices',
        'template-patterns',
    ];

    /** @var array<string, list<string>> Guideline name => files expected in its references/ dir. */
    public const GUIDELINE_REFERENCES = [
        'cakephp-mvc' => [
            'tables-and-finders.md',
            'entities.md',
            'controllers.md',
            'usecases.md',
            'domain.md',
            'views.md',
            'where-does-it-go.md',
        ],
        'cakephp-conventions' => [
            'naming.md',
            'migrations.md',
            'tables-and-entities.md',
            'forms-and-mailers.md',
            'routing-and-middleware.md',
            'phpstan.md',
            'deprecated-apis.md',
        ],
        'design-principles' => [
            'naming.md',
            'functions.md',
            'classes-modules.md',
            'error-handling.md',
        ],
        'testing-standards' => ['testing-detail.md'],
        'xp-tdd-practices' => ['tdd-cycle.md', 'inside-out.md', 'workflow-detail.md'],
    ];

    /** @var list<string> */
    public const AGENTS = [
        'architecture-reviewer',
        'code-reviewer',
        'tests-reviewer',
        'template-reviewer',
        'project-validator',
        'qa-tester',
        'ux-reviewer',
    ];

    /** @var list<string> Whole-word, case-insensitive (except `Maybe`, case-sensitive). */
    public const FORBIDDEN_TERMS = [
        'basecoat', 'htmx', 'alpine', 'CakeDC', 'nuxt', 'vue', 'tailwind', 'bun',
        'vitest', 'drizzle', 'hono', 'Maybe', 'ultramo', 'crossfit', 'es_ES',
        'PostgreSQL', 'MySQL',
    ];
}
