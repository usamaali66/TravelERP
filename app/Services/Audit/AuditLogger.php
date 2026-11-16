<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * Writes the audit trail. One place for every entry, so the format never drifts.
 */
class AuditLogger
{
    /** Attributes that are never stored: only the word "changed" is written. */
    private const SECRET = ['password', 'remember_token', 'token', 'secret', 'api_key'];

    /** Noise that is not worth an audit line. */
    private const IGNORED = ['updated_at', 'created_at', 'last_seen_at', 'deleted_at'];

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function record(string $event, ?Model $model = null, ?array $old = null, ?array $new = null, ?string $label = null, ?int $bookingId = null): void
    {
        $request = app()->bound('request') ? request() : null;
        $user = Auth::user();

        try {
            AuditLog::query()->create([
                'user_id' => $user?->getAuthIdentifier(),
                'user_name' => $user instanceof User ? $user->name : null,
                'role_name' => $user instanceof User ? $user->role?->name : null,
                'event' => $event,
                'auditable_type' => $model ? $model->getMorphClass() : null,
                'auditable_id' => $model?->getKey(),
                'auditable_label' => $label ?? $this->labelFor($model),
                'booking_id' => $bookingId ?? $this->bookingIdFor($model),
                'old_values' => $old === null ? null : $this->clean($old),
                'new_values' => $new === null ? null : $this->clean($new),
                'ip_address' => $request?->ip(),
                'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 500) : null,
                'url' => $request ? mb_substr($request->fullUrl(), 0, 1000) : null,
            ]);
        } catch (Throwable $e) {
            // The audit trail must never break the action it describes.
            report($e);
        }
    }

    /**
     * Only the fields that changed (old => new), with secrets masked.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public function diff(Model $model): array
    {
        $old = [];
        $new = [];

        foreach ($model->getChanges() as $key => $value) {
            if (in_array($key, self::IGNORED, true)) {
                continue;
            }
            $old[$key] = $model->getOriginal($key);
            $new[$key] = $value;
        }

        return [$old, $new];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function clean(array $values): array
    {
        $clean = [];

        foreach ($values as $key => $value) {
            if (in_array($key, self::IGNORED, true)) {
                continue;
            }

            if ($this->isSecret((string) $key)) {
                $clean[$key] = 'changed';

                continue;
            }

            $clean[$key] = match (true) {
                $value instanceof BackedEnum => $value->value,
                $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
                is_string($value) && mb_strlen($value) > 2000 => mb_substr($value, 0, 2000).'…',
                default => $value,
            };
        }

        return $clean;
    }

    private function isSecret(string $key): bool
    {
        foreach (self::SECRET as $needle) {
            if (str_contains($key, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function labelFor(?Model $model): ?string
    {
        if ($model === null) {
            return null;
        }

        if (method_exists($model, 'auditLabel')) {
            return mb_substr((string) $model->auditLabel(), 0, 250);
        }

        foreach (['invoice_no', 'draft_no', 'name', 'label', 'key'] as $attribute) {
            if (! empty($model->getAttribute($attribute))) {
                return mb_substr((string) $model->getAttribute($attribute), 0, 250);
            }
        }

        return class_basename($model).' #'.$model->getKey();
    }

    private function bookingIdFor(?Model $model): ?int
    {
        if ($model === null) {
            return null;
        }

        if (method_exists($model, 'auditBookingId')) {
            return $model->auditBookingId();
        }

        $bookingId = $model->getAttribute('booking_id');

        return $bookingId === null ? null : (int) $bookingId;
    }
}
