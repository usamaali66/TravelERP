<?php

use Illuminate\Database\Eloquent\Model;

/*
| Section 22: every model has a factory, and each factory creates a valid row.
*/

dataset('models', fn (): array => collect(glob(dirname(__DIR__, 3).'/app/Models/*.php') ?: [])
    ->map(fn (string $file): string => 'App\\Models\\'.basename($file, '.php'))
    ->reject(fn (string $class): bool => $class === 'App\\Models\\BaseModel')
    ->mapWithKeys(fn (string $class): array => [class_basename($class) => [$class]])
    ->all());

test('every model has a factory that creates a valid row', function (string $class) {
    expect(method_exists($class, 'factory'))->toBeTrue("{$class} has no HasFactory trait");

    /** @var Model $model */
    $model = $class::factory()->create();

    expect($model->exists)->toBeTrue()
        ->and($class::query()->whereKey($model->getKey())->exists())->toBeTrue();
})->with('models')->group('SEC-06');
