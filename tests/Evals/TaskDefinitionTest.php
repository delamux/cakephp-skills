<?php
declare(strict_types=1);

namespace CakeKit\Test\Evals;

use CakeKit\Evals\TaskDefinition;
use CakeKit\Test\Support\TempProject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TaskDefinitionTest extends TestCase
{
    protected function tearDown(): void
    {
        TempProject::cleanup();
    }

    public function testParsesAllKeys(): void
    {
        $dir = TempProject::create([
            'task.yaml' => <<<'YAML'
name: demo
description: A demo task
prompt: |
  Do the thing.
setup: setup
hidden: hidden
reference: reference
judge:
  - type: phpunit
    command: vendor/bin/phpunit
  - type: architecture
YAML,
            'setup/a.txt' => 'x',
            'hidden/b.txt' => 'x',
            'reference/c.txt' => 'x',
        ]);

        $task = TaskDefinition::fromFile($dir . '/task.yaml');

        $this->assertSame('demo', $task->name);
        $this->assertSame('A demo task', $task->description);
        $this->assertSame("Do the thing.\n", $task->prompt);
        $this->assertSame($dir . '/setup', $task->setupDir);
        $this->assertSame($dir . '/hidden', $task->hiddenDir);
        $this->assertSame($dir . '/reference', $task->referenceDir);
        $this->assertCount(2, $task->judges);
        $this->assertSame('phpunit', $task->judges[0]['type']);
    }

    public function testOptionalKeysDefault(): void
    {
        $dir = TempProject::create([
            'task.yaml' => "name: n\nprompt: p\njudge:\n  - type: architecture\n",
        ]);

        $task = TaskDefinition::fromFile($dir . '/task.yaml');

        $this->assertSame('', $task->description);
        $this->assertNull($task->setupDir);
        $this->assertNull($task->hiddenDir);
        $this->assertNull($task->referenceDir);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidYaml(): array
    {
        return [
            'missing name' => ["prompt: p\njudge:\n  - type: architecture\n"],
            'missing prompt' => ["name: n\njudge:\n  - type: architecture\n"],
            'missing judge' => ["name: n\nprompt: p\n"],
            'empty judge' => ["name: n\nprompt: p\njudge: []\n"],
            'not a mapping' => ["- a\n- b\n"],
            'missing setup dir' => ["name: n\nprompt: p\nsetup: nope\njudge:\n  - type: architecture\n"],
            'missing hidden dir' => ["name: n\nprompt: p\nhidden: nope\njudge:\n  - type: architecture\n"],
            'missing reference dir' => ["name: n\nprompt: p\nreference: nope\njudge:\n  - type: architecture\n"],
        ];
    }

    /**
     */
    #[DataProvider('invalidYaml')]
    public function testInvalidDefinitionsThrow(string $yaml): void
    {
        $dir = TempProject::create(['task.yaml' => $yaml]);
        $this->expectException(\InvalidArgumentException::class);
        TaskDefinition::fromFile($dir . '/task.yaml');
    }

    public function testMissingFileThrows(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        TaskDefinition::fromFile('/nonexistent/task.yaml');
    }
}
