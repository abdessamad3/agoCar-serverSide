<?php

declare(strict_types=1);
namespace App\Service;

final class ImageRenditionException extends \RuntimeException
{
    public function __construct(public readonly string $reason,?\Throwable $previous=null)
    {
        parent::__construct('A private display image could not be prepared.',0,$previous);
    }
}
