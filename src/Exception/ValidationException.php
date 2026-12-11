<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Exception;

final class ValidationException extends \InvalidArgumentException
{
    /** @param array<string, string> $errors field path => message */
    public function __construct(private readonly array $errors)
    {
        parent::__construct('Some settings need attention: ' . implode(' ', $errors));
    }

    /** @return array<string, string> */
    public function getErrors(): array
    {
        return $this->errors;
    }
}
