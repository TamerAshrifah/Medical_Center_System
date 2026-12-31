<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\HasStandardTimestamps;

class MonthlyReport extends Model
{
    use HasStandardTimestamps;

    protected $guarded = ['id'];

    public function madeByAdmin()
    {
        return $this->belongsTo(Admin::class, 'made_by_admin_id');
    }

    protected function casts(): array
    {
        return [
            // JSON columns: returned as arrays, not as JSON strings
            'peak_hours' => 'array',
            'busy_days' => 'array',
        ];
    }
}
