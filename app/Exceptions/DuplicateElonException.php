<?php

namespace App\Exceptions;

use App\Models\MoshinaElon;
use RuntimeException;

/** Foydalanuvchida shu mashina uchun faol e'lon allaqachon bor. */
class DuplicateElonException extends RuntimeException
{
    public function __construct(public readonly MoshinaElon $existing)
    {
        parent::__construct('Bu mashina uchun faol e\'loningiz allaqachon bor');
    }
}
