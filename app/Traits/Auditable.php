<?php

namespace App\Traits;

use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;

/**
 * Add to a model to record created / updated / deleted / restored in the audit trail.
 * Only changed fields are stored; secrets are never stored.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            $logger = app(AuditLogger::class);
            $logger->record('created', $model, null, $model->getAttributes());
        });

        static::updated(function (Model $model): void {
            $logger = app(AuditLogger::class);
            [$old, $new] = $logger->diff($model);

            if ($new !== []) {
                $logger->record('updated', $model, $old, $new);
            }
        });

        static::deleted(function (Model $model): void {
            app(AuditLogger::class)->record('deleted', $model, $model->getOriginal(), null);
        });

        if (method_exists(static::class, 'restored')) {
            static::restored(function (Model $model): void {
                app(AuditLogger::class)->record('restored', $model);
            });
        }
    }
}
