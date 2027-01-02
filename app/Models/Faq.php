<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use App\Traits\Cacheable;

class Faq extends Model
{
    use Cacheable;

    protected $fillable = [
        'question',
        'answer',
        'page',
        'language',
        'scope',
        'source_id',
    ];
    public function limitanswer()
    {
        // Plain text: the answer is stored as editor HTML with entities (gef&uuml;hrten).
        return Str::limit(trim(html_entity_decode(strip_tags((string) $this->answer), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 50);
    }
}
