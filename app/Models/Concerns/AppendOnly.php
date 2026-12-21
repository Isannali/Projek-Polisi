<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Catatan yang tidak boleh diubah atau dihapus setelah ditulis (A5 bagian 6–7).
 * Tidak ada jalur aplikasi untuk mengubah barisnya; percobaan melempar LogicException.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(function (): never {
            throw new LogicException(static::class.' bersifat append-only.');
        });

        static::deleting(function (): never {
            throw new LogicException(static::class.' bersifat append-only.');
        });
    }
}
