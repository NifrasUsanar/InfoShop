<?php

namespace App\Traits;

use Illuminate\Support\Facades\Auth;

trait Userstamps
{
    protected static function bootUserstamps()
    {
        static::creating(function ($model) {
            // Only stamp when a user is authenticated and the caller hasn't
            // set created_by explicitly (e.g. seeders, console commands).
            if (Auth::check() && !$model->isDirty('created_by')) {
                $model->created_by = Auth::id();
            }
        });
    }
}