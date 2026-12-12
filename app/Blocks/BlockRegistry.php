<?php

namespace App\Blocks;

use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use ReflectionClass;

/**
 * Every component pages can use: the non-abstract Block classes in app/Blocks.
 */
final class BlockRegistry
{
    /** @var array<string, Block> */
    private array $blocks = [];

    /** @param  iterable<Block>|null  $blocks  Defaults to the classes found in app/Blocks. */
    public function __construct(?iterable $blocks = null)
    {
        foreach ($blocks ?? self::discover() as $block) {
            $this->register($block);
        }

        uasort($this->blocks, fn (Block $a, Block $b) => [$a->position(), $a->name()] <=> [$b->position(), $b->name()]);
    }

    public function register(Block $block): void
    {
        $this->blocks[$block->type()] = $block;
    }

    public function has(string $type): bool
    {
        return isset($this->blocks[$type]);
    }

    public function get(string $type): Block
    {
        return $this->blocks[$type] ?? throw new InvalidArgumentException("Unknown block type [$type].");
    }

    /** @return array<string, Block> */
    public function all(): array
    {
        return $this->blocks;
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_keys($this->blocks);
    }

    /** @return list<Block> */
    private static function discover(): array
    {
        $blocks = [];
        foreach (File::glob(app_path('Blocks/*Block.php')) as $file) {
            $class = 'App\\Blocks\\'.basename($file, '.php');
            if (is_subclass_of($class, Block::class) && ! (new ReflectionClass($class))->isAbstract()) {
                $blocks[] = app($class);
            }
        }

        return $blocks;
    }
}
