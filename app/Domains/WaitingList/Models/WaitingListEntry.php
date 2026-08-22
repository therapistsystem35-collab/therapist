<?php

declare(strict_types=1);

namespace App\Domains\WaitingList\Models;

use Illuminate\Database\Eloquent\Model;

class WaitingListEntry extends Model
{
    protected $fillable = [
        'full_name',
        'phone',
        'phone_digits',
        'email',
        'ip_address',
    ];
}
