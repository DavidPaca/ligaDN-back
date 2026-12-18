<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompetitionRule extends Model
{
    protected $table = 'competition_rules';
    protected $primaryKey = 'competition_rule_id';
    protected $fillable = ['championship_id', 'championship_category_id', 'key', 'value', 'updated_by'];
}
