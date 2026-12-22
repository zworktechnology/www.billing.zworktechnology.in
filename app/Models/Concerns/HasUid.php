<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Gives a record a random code ("uid") that links and forms use instead of its id,
 * so nobody can guess other records or see how many there are. The id stays inside
 * the database. Every new model that people open or edit should use this.
 */
trait HasUid
{
    protected static function bootHasUid(): void
    {
        // Returning anything here would stop Laravel from running the model's other "creating" steps.
        static::creating(function (Model $model): void {
            $model->uid ??= self::newUid();
        });
    }

    /** 16 random lowercase letters and digits. */
    public static function newUid(): string
    {
        return Str::lower(Str::random(16));
    }

    public function getRouteKeyName(): string
    {
        return 'uid';
    }
}
