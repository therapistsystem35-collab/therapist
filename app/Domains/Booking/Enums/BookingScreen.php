<?php

declare(strict_types=1);

namespace App\Domains\Booking\Enums;

/**
 * One public booking screen. The value is the `screen` the React booking pages switch on.
 */
enum BookingScreen: string
{
    case Landing = 'landing';
    case Location = 'location';
    case Time = 'time';
    case Times = 'times';
    case Details = 'details';
    case Code = 'code';
    case Patient = 'patient';
    case Review = 'review';
    case Done = 'done';
    case Closed = 'closed';
    case Inactive = 'inactive';
    case Taken = 'taken';
    case Notice = 'notice';
    case Manage = 'manage';
    case ManageConfirm = 'manage-confirm';
    case ManageChange = 'manage-change';
    case ManageGone = 'manage-gone';
    case ManageLimited = 'manage-limited';
}
