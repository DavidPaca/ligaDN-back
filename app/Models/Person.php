<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

class Person extends Model
{
    protected $table = 'persons';
    protected $primaryKey = 'person_id';

    protected $fillable = [
        'document_type', 'ci', 'names', 'last_names', 'birthdate', 'gender',
        'phone1', 'phone2', 'email', 'address', 'photo', 'status',
    ];

    protected $casts = ['birthdate' => 'date:Y-m-d'];

    protected $appends = ['photo_url', 'age', 'full_name'];

    public function getPhotoUrlAttribute(): ?string
    {
        return $this->photo ? Storage::disk('public')->url($this->photo) : null;
    }

    // La edad no se guarda: se calcula desde la fecha de nacimiento
    public function getAgeAttribute(): ?int
    {
        return $this->birthdate ? Carbon::parse($this->birthdate)->age : null;
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->last_names . ' ' . $this->names);
    }

    public function players()
    {
        return $this->hasMany(player::class, 'person_id', 'person_id');
    }

    public function activePlayer()
    {
        return $this->hasOne(player::class, 'person_id', 'person_id')->where('status', 'V');
    }

    public function leaderships()
    {
        return $this->hasMany(TeamLeader::class, 'person_id', 'person_id');
    }

    public function teamHistory()
    {
        return $this->hasMany(PlayerTeamHistory::class, 'person_id', 'person_id')->orderByDesc('from_date');
    }
}
