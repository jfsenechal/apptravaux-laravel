<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PlaceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Place typed in the planning that is neither a village, a building nor a street.
 */
final class Place extends Model
{
    /** @use HasFactory<PlaceFactory> */
    use HasFactory;
}
