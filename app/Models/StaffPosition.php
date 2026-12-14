<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Staff position (Courier, Dispatcher, Support Agent, Branch Manager,
 * Operations Admin). Position permissions are the capability fallback for
 * officers whose role-level permissions are intentionally minimal.
 */
class StaffPosition extends Model
{
    protected $table = 'positions';

    protected $fillable = ['name', 'slug', 'description', 'permissions', 'is_active'];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function staffDetails()
    {
        return $this->hasMany(StaffDetail::class, 'position_id');
    }

    /** @return string[] */
    public function permissionKeys(): array
    {
        $perms = $this->permissions;

        return is_array($perms) ? array_values(array_filter($perms, 'is_string')) : [];
    }

    /** @return array<string, array{0:string,1:string}> capability catalogue for the matrix UI */
    public static function permissionCatalogue(): array
    {
        return [
            'staff.clock' => ['Clock in / out', 'Time'],
            'staff.chat' => ['Team messages', 'Communication'],
            'staff.tasks' => ['Own tasks', 'Tasks'],
            'staff.tasks.assign' => ['Assign tasks to others', 'Tasks'],
            'staff.tasks.review' => ['Review submitted tasks', 'Tasks'],
            'staff.payouts.request' => ['Request payouts', 'Pay'],
            'staff.payouts.review' => ['Review payouts', 'Pay'],
            'staff.ledger.manage' => ['Manage ledger entries', 'Pay'],
            'staff.timesheets.view' => ['View timesheets', 'Time'],
            'staff.roster.manage' => ['Manage staff roster', 'Admin'],
        ];
    }
}
