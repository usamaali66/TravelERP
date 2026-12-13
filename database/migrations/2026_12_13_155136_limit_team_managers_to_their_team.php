<?php

use App\Services\Access\PermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A Team Manager now works with the people under them instead of everybody: every module gets scope "team",
 * and the role may add fines and targets for that team and view their salary slips and advances.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> feature => switches turned on */
    private const GRANTS = [
        'restriction' => ['can_view', 'can_create'],
        'target' => ['can_view', 'can_create'],
        'salary' => ['can_view'],
        'advance' => ['can_view'],
    ];

    public function up(): void
    {
        $this->apply('team', true);
    }

    public function down(): void
    {
        $this->apply('all', false);
    }

    private function apply(string $scope, bool $grant): void
    {
        $roleId = DB::table('roles')->where('slug', 'team-manager')->value('id');
        if ($roleId === null) {
            return;
        }

        DB::table('role_permissions')->where('role_id', $roleId)->update(['scope' => $scope]);

        foreach (self::GRANTS as $feature => $switches) {
            // Going back keeps View on fines and targets, which the role had before.
            $values = $grant ? array_fill_keys($switches, true) : array_fill_keys(in_array($feature, ['restriction', 'target'], true) ? ['can_create'] : $switches, false);
            $row = ['role_id' => $roleId, 'feature_key' => $feature];

            if (DB::table('role_permissions')->where($row)->exists()) {
                DB::table('role_permissions')->where($row)->update([...$values, 'updated_at' => now()]);
            } elseif ($grant) {
                DB::table('role_permissions')->insert([
                    ...$row, 'scope' => $scope, 'can_view' => false, 'can_create' => false, 'can_edit' => false, 'can_update' => false, 'can_delete' => false,
                    ...$values, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        app(PermissionService::class)->forget((int) $roleId);
    }
};
