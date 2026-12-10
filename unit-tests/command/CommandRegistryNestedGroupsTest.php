<?php

namespace Boctulus\Simplerest\Tests\Command;

use Boctulus\Simplerest\Core\Libs\CommandRegistry;
use PHPUnit\Framework\TestCase;

class CommandRegistryNestedGroupsTest extends TestCase
{
    private array $temporaryRoots = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryRoots as $root) {
            $this->removeDirectory($root);
        }

        parent::tearDown();
    }

    public function test_discovers_and_dispatches_nested_command_and_keeps_flat_commands(): void
    {
        $registry = $this->createRegistry($this->newRoot(), [
            'saas' => [
                'offer-show' => 'flat-offer',
            ],
            'saas/capacity' => [
                'show' => 'nested-show',
            ],
        ]);

        $this->assertTrue($registry->hasGroup('saas'));
        $this->assertTrue($registry->hasGroup('saas capacity'));
        $this->assertArrayHasKey('saas capacity:show', $this->registeredCommands($registry));

        // The trailing "capacity" is a positional argument of the command, not
        // a path segment: it must arrive untouched in _positional.
        $output = $this->capture(static fn() => $registry->dispatch('saas', ['capacity', 'show', '--condominium=6266', 'capacity']));
        $this->assertSame('nested-show|["capacity"]|6266', $output);

        $output = $this->capture(static fn() => $registry->dispatch('saas', ['offer-show']));
        $this->assertSame('flat-offer|[]|', $output);
    }

    public function test_nested_group_and_command_help(): void
    {
        $registry = $this->createRegistry($this->newRoot(), [
            'saas' => [
                'offer-show' => 'flat-offer',
            ],
            'saas/capacity' => [
                'show' => 'nested-show',
            ],
        ]);

        $output = $this->capture(static fn() => $registry->dispatch('saas', []));
        $this->assertStringContainsString("Subgrupos de 'saas':", $output);
        $this->assertStringContainsString('(1 comando)', $output);

        $output = $this->capture(static fn() => $registry->dispatch('saas', ['capacity']));
        $this->assertStringContainsString("Comandos del grupo 'saas capacity':", $output);
        $this->assertStringContainsString('show', $output);

        $output = $this->capture(static fn() => $registry->dispatch('saas', ['capacity', 'help']));
        $this->assertStringContainsString("Comandos del grupo 'saas capacity':", $output);

        $output = $this->capture(static fn() => $registry->dispatch('saas', ['capacity', 'show', '--help']));
        $this->assertStringContainsString('Comando: php com saas capacity show', $output);
        $this->assertStringNotContainsString('nested-show', $output);

        $output = $this->capture(static fn() => $registry->showHelp('saas', 'capacity show'));
        $this->assertStringContainsString('Comando: php com saas capacity show', $output);

        $output = $this->capture(static fn() => $registry->showHelp('saas', 'capacity'));
        $this->assertStringContainsString("Comandos del grupo 'saas capacity':", $output);

        $output = $this->capture(static fn() => $registry->showHelp('saas capacity', 'show'));
        $this->assertStringContainsString('Comando: php com saas capacity show', $output);
    }

    public function test_group_help_separates_command_lists_from_following_sections(): void
    {
        $registry = $this->createRegistry($this->newRoot(), [
            'saas' => ['offer-show' => 'flat-offer'],
            'saas/capacity' => ['show' => 'nested-show'],
        ]);

        $output = $this->capture(static fn() => $registry->dispatch('saas', []));
        $this->assertStringContainsString("\n\nSubgrupos de 'saas':", $output);

        $output = $this->capture(static fn() => $registry->dispatch('saas', ['capacity']));
        $this->assertStringContainsString("\n\nUsa 'php com saas capacity <comando> --help'", $output);

        $output = $this->capture(static fn() => $registry->dispatch('saas', ['capacity', 'help']));
        $this->assertStringContainsString("\n\nUsa 'php com saas capacity <comando> --help'", $output);
        $this->assertStringNotContainsString("\n\n\nUsa ", $output);
    }

    public function test_cross_alias_to_nested_target_and_alias_only_group(): void
    {
        $registry = $this->createRegistry($this->newRoot(), [
            'saas/capacity' => [
                'show' => 'nested-show',
            ],
        ], [
            'cross_aliases' => [
                'capacity show' => 'saas capacity show',
                'saas capacity-show' => 'saas capacity show',
            ],
        ]);

        $this->assertTrue($registry->hasGroup('capacity'));

        $output = $this->capture(static fn() => $registry->dispatch('capacity', ['show']));
        $this->assertSame('nested-show|[]|', $output);

        $output = $this->capture(static fn() => $registry->dispatch('saas', ['capacity-show']));
        $this->assertSame('nested-show|[]|', $output);

        $output = $this->capture(static fn() => $registry->showGroupHelp('capacity'));
        $this->assertStringNotContainsString('no encontrado', $output);
        $this->assertStringContainsString('saas capacity show', $output);
    }

    public function test_group_help_parameters_and_command_help_keyword(): void
    {
        $registry = $this->createRegistry($this->newRoot(), [
            'users' => [
                'list-users' => 'users-list',
            ],
        ], [
            'group_help_parameters' => [
                'users' => [
                    'options' => [
                        'to' => ['value' => '<connection>', 'describe' => 'Connection ID'],
                    ],
                    'flags' => [
                        'demo' => ['describe' => 'Demo connection'],
                    ],
                ],
            ],
        ]);

        $output = $this->capture(static fn() => $registry->dispatch('users', []));
        $this->assertStringContainsString("Parámetros comunes del grupo 'users':", $output);
        $this->assertStringContainsString('--to=<connection>', $output);
        $this->assertStringContainsString('--demo', $output);

        // "<command> help" must show command help, never execute the command.
        $output = $this->capture(static fn() => $registry->dispatch('users', ['list-users', 'help']));
        $this->assertStringContainsString('Comando: php com users list-users', $output);
        $this->assertStringNotContainsString('users-list|', $output);
    }

    public function test_command_subgroup_collision_is_rejected(): void
    {
        $root = $this->newRoot();
        $this->writeCommand($root . DIRECTORY_SEPARATOR . 'saas', 'capacity', 'parent-capacity');
        $this->writeCommand($root . DIRECTORY_SEPARATOR . 'saas' . DIRECTORY_SEPARATOR . 'capacity', 'show', 'nested-show');

        try {
            $registry = new CommandRegistry(false, ['application_path' => $root]);
            $registry->loadGroups();
            $this->fail('Expected a command/subgroup collision.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('collides with subgroup', $exception->getMessage());
        }
    }

    public function test_lib_directory_is_not_discovered_as_subgroup(): void
    {
        $registry = $this->createRegistry($this->newRoot(), [
            'skill' => [
                'list' => 'skill-list',
            ],
            'skill/lib' => [
                'inner' => 'lib-inner',
            ],
        ]);

        $this->assertTrue($registry->hasGroup('skill'));
        $this->assertFalse($registry->hasGroup('skill lib'));
    }

    private function createRegistry(string $root, array $commandsByGroup, array $extraConfig = []): CommandRegistry
    {
        foreach ($commandsByGroup as $group => $commands) {
            $path = $root;
            foreach (explode('/', $group) as $segment) {
                $path .= DIRECTORY_SEPARATOR . $segment;
            }
            foreach ($commands as $command => $output) {
                $this->writeCommand($path, $command, $output);
            }
        }

        $registry = new CommandRegistry(false, ['application_path' => $root] + $extraConfig);
        $registry->loadGroups();

        return $registry;
    }

    private function registeredCommands(CommandRegistry $registry): array
    {
        $property = new \ReflectionProperty(CommandRegistry::class, 'commands');

        return $property->getValue($registry);
    }

    private function capture(callable $callback): string
    {
        ob_start();
        try {
            $callback();
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }

    private function writeCommand(string $groupPath, string $commandName, string $output): string
    {
        if (!is_dir($groupPath) && !mkdir($groupPath, 0777, true) && !is_dir($groupPath)) {
            throw new \RuntimeException("Could not create command fixture path '{$groupPath}'.");
        }

        $className  = 'RegistryNestedFixture' . bin2hex(random_bytes(6)) . 'Command';
        $commandCode = var_export($commandName, true);
        $outputCode  = var_export($output, true);
        $source = "<?php\n"
            . "use Boctulus\\Simplerest\\Core\\Commands\\BaseCommand;\n\n"
            . "class {$className} extends BaseCommand\n{\n"
            . "    public function __construct()\n    {\n"
            . "        \$this->command = {$commandCode};\n"
            . "    }\n\n"
            . "    public function execute(array \$parsed): void\n    {\n"
            . "        echo {$outputCode} . '|' . json_encode(\$parsed['_positional'] ?? []) . '|' . (\$parsed['condominium'] ?? '');\n"
            . "    }\n"
            . "}\n";

        $path = $groupPath . DIRECTORY_SEPARATOR . $className . '.php';
        if (file_put_contents($path, $source) === false) {
            throw new \RuntimeException("Could not write command fixture '{$path}'.");
        }

        return $className;
    }

    private function newRoot(): string
    {
        $root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'simplerest-nested-cli-' . bin2hex(random_bytes(8));
        if (!mkdir($root, 0777, true) && !is_dir($root)) {
            throw new \RuntimeException("Could not create temporary test directory '{$root}'.");
        }
        $this->temporaryRoots[] = $root;

        return $root;
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
