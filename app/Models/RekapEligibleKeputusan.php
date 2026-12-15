<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class RekapEligibleKeputusan extends Model
{
    use HasUuids;

    protected $table = 'rekap_eligible_keputusan';
    protected $primaryKey = 'rekap_eligible_keputusan_id';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $guarded = [];
}
