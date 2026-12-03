<?php

namespace PhpModules\Lib\Domain;

/**
 * Something that another file might import, such as:
 *
 * use Sample/ClassA
 * use function Sample/helper
 * use const Sample/SOME_CONSTANT
 */
class Importable
{
    public const TYPE_CLASS = 'class';
    public const TYPE_FUNCTION = 'function';
    public const TYPE_CONSTANT = 'constant';

    /**
     * @var array|string[]
     */
    public array $parts;

    public ?int $line;
    public ?string $phpdoc;

    /**
     * One of the TYPE_* constants
     */
    public string $type;

    /**
     * @param string[]|string $name
     * @param int|null $line
     * @param string|null $phpdoc
     * @param string $type
     */
    private function __construct(array|string $name, ?int $line, ?string $phpdoc, string $type)
    {
        $this->parts = is_string($name) ? explode('\\', $name) : $name;
        $this->line = $line;
        $this->phpdoc = $phpdoc;
        $this->type = $type;
    }

    /**
     * @param string $name
     * @param int|null $line
     * @param string|null $phpdoc
     * @param string $type
     * @return Importable
     */
    public static function fromString(string $name, ?int $line, ?string $phpdoc, string $type = self::TYPE_CLASS): Importable
    {
        return new Importable($name, $line, $phpdoc, $type);
    }

    /**
     * @param string[] $parts
     * @param int|null $line
     * @param string|null $phpdoc
     * @param string $type
     * @return Importable
     */
    public static function fromArray(array $parts, ?int $line, ?string $phpdoc, string $type = self::TYPE_CLASS): Importable
    {
        return new Importable($parts, $line, $phpdoc, $type);
    }

    public function __toString()
    {
        return implode('\\', $this->parts);
    }
}