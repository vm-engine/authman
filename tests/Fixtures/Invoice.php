<?php

declare(strict_types=1);

namespace VmEngine\Authman\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A host model for the activity log tests (the test creates its table).
 */
class Invoice extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $hidden = ['secret'];
}
