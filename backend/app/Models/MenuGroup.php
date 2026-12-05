<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Grup dropdown di sidebar web (diatur lewat Manajemen Menu). */
class MenuGroup extends Model
{
    protected $fillable = ['platform', 'label', 'icon', 'sort_order'];

    public function menus(): HasMany
    {
        return $this->hasMany(Menu::class, 'group_id')->orderBy('sort_order');
    }
}
